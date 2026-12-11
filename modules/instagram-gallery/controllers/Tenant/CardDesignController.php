<?php

namespace Modules\InstagramGallery\Controllers\Tenant;

use Modules\InstagramGallery\Services\CardTemplates;
use Modules\InstagramGallery\Services\SocialCard;
use Modules\InstagramGallery\Services\SocialComposer;
use Screenart\Musedock\View;

/**
 * Diseño de las láminas de Instagram de cada medio (2026-12-08): elegir plantilla,
 * ajustar colores y textos, y ver una muestra con el último artículo antes de guardar.
 * El del superadmin hereda y deja elegir el medio.
 */
class CardDesignController
{
    protected \PDO $pdo;
    protected string $basePath;
    /** Medios que puede tocar (null = todos) */
    protected ?array $tenants;

    public function __construct()
    {
        require_once dirname(__DIR__, 2) . '/services/load.php';
        \Modules\InstagramGallery\Services\PanelScope::redirectMainDomainToSuperadmin();
        $this->pdo = \Screenart\Musedock\Database::connect();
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

    private static function en(): bool
    {
        return function_exists('detectLanguage') && detectLanguage() === 'en';
    }

    /** Medio pedido (superadmin: ?site=) o el propio. */
    protected function site(): int
    {
        if ($this->tenants !== null) {
            return (int) ($this->tenants[0] ?? 0);
        }
        $id = (int) ($_GET['site'] ?? $_POST['site'] ?? 0);
        $q = $this->pdo->prepare("SELECT id FROM tenants WHERE id = ? AND status = 'active'");
        $q->execute([$id]);

        return (int) $q->fetchColumn();
    }

    /** @return array<int, array{id:int, name:string, template:string}> */
    protected function sites(): array
    {
        if ($this->tenants !== null) {
            return [];
        }
        $rows = $this->pdo->query("SELECT t.id, t.name, s.value FROM tenants t LEFT JOIN tenant_settings s ON s.tenant_id = t.id AND s.key = '" . CardTemplates::SETTING . "' WHERE t.status = 'active' ORDER BY t.name")->fetchAll(\PDO::FETCH_ASSOC);

        return array_map(static fn ($r) => ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'template' => (string) (json_decode((string) $r['value'], true)['template'] ?? CardTemplates::DEFAULT)], $rows);
    }

    public function index()
    {
        $this->checkPermission('instagram.view');
        $site = $this->site();

        return View::renderModule('instagram-gallery', 'tenant.instagram.card-design', [
            'basePath' => $this->basePath,
            'isSuper' => $this->tenants === null,
            'en' => self::en(),
            'site' => $site,
            'sites' => $this->sites(),
            'siteName' => $site ? (new SocialComposer($this->pdo))->siteName($site) : '',
            'templates' => CardTemplates::all(),
            'config' => $site ? CardTemplates::forTenant($this->pdo, $site) : CardTemplates::resolve([]),
            'sample' => $site ? $this->samplePost($site) : null,
        ]);
    }

    public function save()
    {
        $this->checkPermission('instagram.edit');
        $site = $this->site();
        if (!$site) {
            $this->json(['ok' => false, 'message' => 'Elige un medio.'], 422);
        }
        $config = CardTemplates::save($this->pdo, $site, $this->input());

        $this->json(['ok' => true, 'template' => $config['template'], 'message' => self::en() ? 'Design saved. New posts will use it.' : 'Diseño guardado. Las publicaciones nuevas lo usarán.']);
    }

    /** Muestra con el último artículo publicado con imagen; no guarda nada. */
    public function preview()
    {
        $this->checkPermission('instagram.view');
        $site = $this->site();
        $post = $site ? $this->samplePost($site) : null;
        if (!$post) {
            $this->json(['ok' => false, 'message' => 'Este medio no tiene artículos publicados con imagen para la muestra.'], 422);
        }
        try {
            $composer = new SocialComposer($this->pdo);
            $locale = (string) ($post['base_locale'] ?: 'es');
            $images = array_slice($composer->images($post, $locale), 0, 3);
            $slides = (new SocialCard($this->pdo, $composer))->render($post, $images, (string) $post['title'], true, $locale, CardTemplates::resolve($this->input()));
            $out = [];
            foreach ($slides as $s) {
                $file = APP_ROOT . '/public' . $s['path'];
                $out[] = 'data:image/jpeg;base64,' . base64_encode((string) file_get_contents($file));
                @unlink($file);
            }
        } catch (\Throwable $e) {
            error_log('CardDesign preview: ' . $e->getMessage());
            $this->json(['ok' => false, 'message' => 'No se pudo dibujar la muestra.'], 500);
        }

        $this->json(['ok' => true, 'slides' => $out, 'title' => $post['title']]);
    }

    private function input(): array
    {
        $options = is_array($_POST['options'] ?? null) ? $_POST['options'] : [];

        return ['template' => (string) ($_POST['template'] ?? ''), 'options' => array_map(static fn ($v) => is_string($v) ? $v : '', $options)];
    }

    private function samplePost(int $site): ?array
    {
        $q = $this->pdo->prepare("SELECT id FROM blog_posts WHERE tenant_id = ? AND status = 'published' AND deleted_at IS NULL AND featured_image IS NOT NULL AND featured_image <> '' AND published_at <= NOW() ORDER BY published_at DESC LIMIT 1");
        $q->execute([$site]);
        $id = (int) $q->fetchColumn();

        return $id ? (new SocialComposer($this->pdo))->post($id) : null;
    }
}
