<?php

namespace Modules\InstagramGallery\Controllers\Tenant;

use Modules\InstagramGallery\Models\InstagramConnection;
use Modules\InstagramGallery\Services\SocialComposer;
use Modules\InstagramGallery\Services\SocialQueue;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\View;

/** Compositor y cola de publicaciones en redes. El del superadmin hereda y cambia el alcance (todos los sitios). */
class SocialPostController
{
    public const TIMEZONE = 'Europe/Madrid';

    protected \PDO $pdo;
    protected SocialQueue $queue;
    protected SocialComposer $composer;
    protected string $basePath;
    /** Sitios que puede ver (null = todos) */
    protected ?array $tenants;

    public function __construct()
    {
        require_once dirname(__DIR__, 2) . '/services/load.php';
        \Modules\InstagramGallery\Services\PanelScope::redirectMainDomainToSuperadmin();
        $this->pdo = \Screenart\Musedock\Database::connect();
        $this->queue = SocialQueue::make($this->pdo);
        $this->composer = $this->queue->composer();
        $this->basePath = function_exists('admin_path') ? admin_path() : 'admin';
        $tenant = function_exists('tenant_id') ? (int) (tenant_id() ?? 0) : 0;
        $this->tenants = $tenant > 0 ? [$tenant] : [];
    }

    protected function checkPermission(string $permission): void
    {
        if (userCan($permission)) {
            return;
        }
        if ($this->wantsJson()) {
            $this->json(['ok' => false, 'message' => 'No tienes permiso para hacer esto.'], 403);
        }
        flash('error', __instagram('errors.permission_denied'));
        header('Location: /' . $this->basePath . '/dashboard');
        exit;
    }

    private function wantsJson(): bool
    {
        return strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    private function json(array $data, int $code = 200): never
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    private function actor(): array
    {
        $user = SessionSecurity::getAuthenticatedUser();
        if (!$user) {
            $this->json(['ok' => false, 'message' => 'La sesión ha caducado. Vuelve a entrar.'], 401);
        }

        return ['id' => (int) $user['id'], 'type' => (string) $user['type'], 'source' => 'panel'];
    }

    private function canSee(int $tenant): bool
    {
        return $tenant > 0 && ($this->tenants === null || in_array($tenant, $this->tenants, true));
    }

    private function loadPost(int $id): ?array
    {
        $post = $id > 0 ? $this->composer->post($id) : null;

        return $post && $this->canSee((int) $post['tenant_id']) ? $post : null;
    }

    private function loadRow(int $id): array
    {
        $row = $this->queue->find($id);
        if (!$row || !$this->canSee((int) $row['tenant_id'])) {
            $this->json(['ok' => false, 'message' => 'Publicación no encontrada.'], 404);
        }

        return $row;
    }

    /** Fecha del formulario (hora de España) con su zona, o null. */
    private static function localDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new \DateTimeZone(self::TIMEZONE));
        if (!$d) {
            throw new \InvalidArgumentException('La fecha no es válida.');
        }

        return $d->format('c');
    }

    public static function show(?string $utc): string
    {
        return $utc ? (new \DateTimeImmutable($utc, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('d/m/Y H:i') : '';
    }

    protected function render(string $view, array $data)
    {
        return View::renderModule('instagram-gallery', 'tenant.instagram.' . $view, $data + ['basePath' => $this->basePath, 'isSuper' => $this->tenants === null]);
    }

    /** Acción AJAX con errores legibles. */
    private function attempt(callable $fn): never
    {
        try {
            $this->json(['ok' => true] + ($fn() ?? []));
        } catch (\InvalidArgumentException | \DomainException $e) {
            $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            error_log('SocialPost: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
            $this->json(['ok' => false, 'message' => $e instanceof \RuntimeException && !$e instanceof \PDOException ? $e->getMessage() : 'No se pudo completar. Inténtalo otra vez.'], 500);
        }
    }

    // ------------------------------------------------------------------ cola

    public function index()
    {
        $this->checkPermission('instagram.view');
        $view = in_array($_GET['view'] ?? '', ['pending', 'scheduled', 'problems', 'done', 'discarded'], true) ? $_GET['view'] : 'pending';
        $network = in_array($_GET['network'] ?? '', ['instagram', 'facebook'], true) ? $_GET['network'] : '';
        $rows = $this->queue->all($this->tenants, $view, 100, $network);
        foreach ($rows as &$row) {
            $row['slides'] = json_decode((string) $row['slides'], true) ?: [];
            $row['when'] = self::show($row['status'] === 'published' ? $row['published_at'] : $row['scheduled_at']);
            $row['made'] = self::show($row['created_at']);
            // En marcha: subiéndose, o forzada con «Publicar ahora» (hora ya cumplida y sin esperar turno) → botón con spinner
            $row['busy'] = $row['status'] === 'publishing'
                || ($row['status'] === 'approved' && (int) $row['skip_gap'] === 1 && !empty($row['scheduled_at']) && strtotime($row['scheduled_at'] . ' UTC') <= time());
        }

        return $this->render('queue', ['rows' => $rows, 'view' => $view, 'network' => $network, 'counts' => $this->queue->counts($this->tenants, $network), 'canApprove' => userCan('instagram.edit') && userCan('blog.publish')]);
    }

    /** Estado de una publicación para seguirla desde el modal de «Publicar ahora» (2026-12-07). */
    public function status($id)
    {
        $this->checkPermission('instagram.view');
        $row = $this->loadRow((int) $id);
        $this->json([
            'ok' => true, 'status' => $row['status'], 'last_error' => (string) ($row['last_error'] ?? ''),
            'permalink' => (string) ($row['permalink'] ?? ''), 'network' => $row['network'], 'attempts' => (int) ($row['attempts'] ?? 0),
        ]);
    }

    /** Programada → sale ya (en la próxima vuelta de la cola, sin esperar su hora ni el hueco de la cuenta). */
    public function now($id)
    {
        $this->checkPermission('instagram.edit');
        $this->checkPermission('blog.publish');
        $row = $this->loadRow((int) $id);
        $actor = $this->actor();
        $this->attempt(function () use ($row, $actor) {
            $done = $this->queue->publishNow((int) $row['id'], $actor['id']);

            return ['message' => 'Saldrá en un minuto.', 'attempts' => (int) ($done['attempts'] ?? 0)];
        });
    }

    public function approve($id)
    {
        $this->checkPermission('instagram.edit');
        $this->checkPermission('blog.publish');
        $row = $this->loadRow((int) $id);
        $actor = $this->actor();
        $this->attempt(function () use ($row, $actor) {
            $now = ($_POST['mode'] ?? '') === 'now';
            $done = $this->queue->approve((int) $row['id'], $actor['id'], $actor['type'], $now ? gmdate('c') : self::localDate((string) ($_POST['scheduled_at'] ?? '')), $now ? true : null);

            return ['message' => $now ? 'Aprobada: saldrá en un minuto.' : 'Aprobada: saldrá el ' . self::show($done['scheduled_at']) . ' o en cuanto le toque.'];
        });
    }

    public function cancel($id)
    {
        $this->checkPermission('instagram.edit');
        $row = $this->loadRow((int) $id);
        $actor = $this->actor();
        $this->attempt(function () use ($row, $actor) {
            $this->queue->cancel((int) $row['id'], $actor['id']);

            return ['message' => 'Descartada.'];
        });
    }

    /** Cambia los colaboradores de Instagram de una publicación pendiente o programada (no toca su estado). */
    public function collaborators($id)
    {
        $this->checkPermission('instagram.edit');
        $row = $this->loadRow((int) $id);
        $this->attempt(function () use ($row) {
            $done = $this->queue->setCollaborators((int) $row['id'], (string) ($_POST['collaborators'] ?? ''));
            $list = SocialQueue::collaboratorsOf($done);

            return ['message' => $list ? 'Colaboradores: @' . implode(', @', $list) . '. Recibirán la invitación al publicarse.' : 'Sin colaboradores.'];
        });
    }

    public function resolve($id)
    {
        $this->checkPermission('instagram.edit');
        $this->checkPermission('blog.publish');
        $row = $this->loadRow((int) $id);
        $actor = $this->actor();
        $this->attempt(function () use ($row, $actor) {
            $this->queue->resolve((int) $row['id'], $actor['id'], ($_POST['published'] ?? '') === '1');

            return ['message' => 'Hecho.'];
        });
    }

    // ------------------------------------------------------------------ compositor

    public function compose()
    {
        $this->checkPermission('instagram.view');
        $post = $this->loadPost((int) ($_GET['post_id'] ?? 0));
        if (!$post) {
            flash('error', 'Artículo no encontrado.');
            header('Location: /' . $this->basePath . '/social-publisher/queue');
            exit;
        }
        $links = $this->composer->links($post);
        $locale = isset($links[$_GET['locale'] ?? '']) ? $_GET['locale'] : (string) array_key_first($links);
        $accounts = [];
        foreach (InstagramConnection::getByTenant((int) $post['tenant_id']) as $c) {
            if (str_starts_with($c->instagram_user_id, 'draft-')) {
                continue;
            }
            $accounts[] = ['id' => $c->id, 'username' => $c->username, 'shared' => $c->isShared(), 'gap' => $c->min_gap_minutes,
                'instagram' => $c->instagramReady() && $c->networkAllowedFor((int) $post['tenant_id'], 'instagram'),
                'facebook' => $c->facebookReady() && $c->networkAllowedFor((int) $post['tenant_id'], 'facebook'), 'page' => (string) $c->facebook_page_name];
        }
        $q = $this->pdo->prepare('SELECT connection_id, locale FROM social_account_sites WHERE tenant_id = ?');
        $q->execute([$post['tenant_id']]);
        $first = $accounts[0] ?? null;
        $conn = $first ? InstagramConnection::find($first['id']) : null;
        $pendingCollab = [];
        foreach ($this->queue->forPost((int) $post['id']) as $r) {
            if ($r['network'] === 'instagram' && in_array($r['status'], ['proposed', 'approved', 'failed'], true) && ($list = SocialQueue::collaboratorsOf($r))) {
                $pendingCollab = $list;
                break;
            }
        }
        if (!$pendingCollab && $conn) {
            // Sin propuesta previa: se rellenan las cuentas del artículo y la del festival de origen (editable)
            $pendingCollab = $this->composer->suggestedCollaborators($post, $locale, $conn->username);
        }

        return $this->render('compose', [
            'collaborators' => $pendingCollab ? '@' . implode(', @', $pendingCollab) : '',
            'mentionsIg' => $this->composer->mentions($this->composer->text($post, $locale)['content'], $conn ? $conn->username : ''),
            'post' => $post, 'publishable' => SocialComposer::publishable($post), 'title' => $this->composer->text($post, $locale)['title'],
            'links' => $links, 'locale' => $locale, 'accounts' => $accounts, 'images' => $this->composer->images($post, $locale),
            'captionIg' => $conn ? $this->composer->caption($post, 'instagram', $locale, (string) $conn->hashtags_preset, $conn->username) : '',
            'captionFb' => $conn ? $this->composer->caption($post, 'facebook', $locale, (string) $conn->hashtags_preset) : '',
            'history' => array_map(fn ($r) => $r + ['when' => self::show($r['published_at'] ?: $r['scheduled_at'])], $this->queue->forPost((int) $post['id'])),
            'site' => $this->composer->siteName((int) $post['tenant_id']),
            'canApprove' => userCan('instagram.edit') && userCan('blog.publish'), 'canPropose' => userCan('instagram.edit'),
        ]);
    }

    /** AJAX: textos para otra cuenta, o láminas con las imágenes elegidas. */
    public function preview()
    {
        $this->checkPermission('instagram.edit');
        $post = $this->loadPost((int) ($_POST['post_id'] ?? 0));
        if (!$post) {
            $this->json(['ok' => false, 'message' => 'Artículo no encontrado.'], 404);
        }
        $this->attempt(function () use ($post) {
            $links = $this->composer->links($post);
            $locale = isset($links[$_POST['locale'] ?? '']) ? $_POST['locale'] : (string) array_key_first($links);
            if (($_POST['what'] ?? '') === 'captions') {
                $c = InstagramConnection::find((int) ($_POST['connection_id'] ?? 0));
                if (!$c || !$c->usableBy((int) $post['tenant_id'])) {
                    throw new \InvalidArgumentException('Este sitio no puede usar esa cuenta.');
                }

                return ['instagram' => $this->composer->caption($post, 'instagram', $locale, (string) $c->hashtags_preset, $c->username),
                    'facebook' => $this->composer->caption($post, 'facebook', $locale, (string) $c->hashtags_preset)];
            }
            $headline = trim((string) ($_POST['headline'] ?? '')) ?: $this->composer->text($post, $locale)['title'];
            [, $slides] = $this->queue->slides($post, $locale, (array) ($_POST['images'] ?? []), mb_substr($headline, 0, 200), ($_POST['cover'] ?? '1') === '1');

            return ['slides' => $slides];
        });
    }

    /** AJAX: guarda la propuesta o, además, la aprueba. */
    public function save()
    {
        $this->checkPermission('instagram.edit');
        $approve = in_array($_POST['mode'] ?? '', ['schedule', 'now'], true);
        if ($approve) {
            $this->checkPermission('blog.publish');
        }
        $post = $this->loadPost((int) ($_POST['post_id'] ?? 0));
        if (!$post) {
            $this->json(['ok' => false, 'message' => 'Artículo no encontrado.'], 404);
        }
        $actor = $this->actor();
        $this->attempt(function () use ($post, $actor, $approve) {
            $account = InstagramConnection::find((int) ($_POST['connection_id'] ?? 0));
            $networks = array_values(array_intersect(SocialComposer::NETWORKS, (array) ($_POST['networks'] ?? [])));
            if (!$networks || !$account) {
                throw new \InvalidArgumentException('Elige la cuenta y al menos una red.');
            }
            $now = ($_POST['mode'] ?? '') === 'now';
            $when = $now ? null : self::localDate((string) ($_POST['scheduled_at'] ?? ''));
            foreach ($networks as $network) {                     // primero se comprueba todo: o salen todas o ninguna
                if ($why = $this->queue->problem($post, $account, $network)) {
                    throw new \InvalidArgumentException($why);
                }
                if ($why = SocialComposer::captionProblem($network, (string) ($_POST['caption_' . $network] ?? ''))) {
                    throw new \InvalidArgumentException(ucfirst($network) . ': ' . $why);
                }
                if ($network === 'instagram') {
                    SocialComposer::collaborators((string) ($_POST['collaborators'] ?? ''));
                }
            }
            $messages = [];
            foreach ($networks as $network) {
                $row = $this->queue->propose($post, $account, $network, [
                    'locale' => (string) ($_POST['locale'] ?? ''), 'caption' => (string) ($_POST['caption_' . $network] ?? ''), 'headline' => (string) ($_POST['headline'] ?? ''),
                    'images' => (array) ($_POST['images'] ?? []), 'cover' => ($_POST['cover'] ?? '1') === '1', 'scheduled_at' => $when, 'skip_gap' => $now, 'again' => ($_POST['again'] ?? '') === '1',
                ] + ($network === 'instagram' ? ['collaborators' => (string) ($_POST['collaborators'] ?? '')] : []), $actor);
                if ($approve) {
                    $row = $this->queue->approve((int) $row['id'], $actor['id'], $actor['type'], $now ? gmdate('c') : $when, $now ? true : null);
                }
                $messages[] = ucfirst($network) . ': ' . (!$approve ? 'propuesta guardada, pendiente de aprobar' : ($now ? 'sale en un minuto' : 'programada para el ' . self::show($row['scheduled_at'])));
            }

            return ['message' => implode('. ', $messages) . '.', 'redirect' => '/' . $this->basePath . '/social-publisher/queue?view=' . ($approve ? 'scheduled' : 'pending')];
        });
    }

    public function guide()
    {
        $this->checkPermission('instagram.view');

        return $this->render('guide', ['en' => function_exists('detectLanguage') && detectLanguage() === 'en']);
    }
}
