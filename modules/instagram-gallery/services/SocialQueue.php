<?php

namespace Modules\InstagramGallery\Services;

use Modules\InstagramGallery\Models\InstagramConnection;
use PDO;

/**
 * Cola de publicaciones en redes. Nada sale sin que una persona lo apruebe.
 *
 *   proposed → approved → publishing → published
 *                  ↘ failed (se puede reintentar)   ↘ uncertain (Meta no confirmó: se revisa a mano, nunca se repite solo)
 *   proposed/approved/failed/uncertain → cancelled
 *
 * dedupe_key impide publicar dos veces el mismo artículo en la misma cuenta, red e idioma.
 */
final class SocialQueue
{
    public const LIVE = ['proposed', 'approved', 'publishing', 'published', 'failed', 'uncertain'];
    private const MAX_ATTEMPTS = 4;
    /** Minutos hasta cada reintento de un fallo en el que se sabe que no se publicó nada. */
    private const RETRY_MINUTES = [2, 10, 30];

    /** @param \Closure|null $api fn(InstagramConnection, string $network): InstagramApiService — solo para pruebas */
    public function __construct(private PDO $db, private SocialComposer $composer, private ?SocialCard $cards = null, private ?\Closure $api = null)
    {
        InstagramConnection::setPdo($db);
        $this->cards ??= new SocialCard($db, $composer);
    }

    public static function make(?PDO $db = null): self
    {
        $db ??= \Screenart\Musedock\Database::connect();

        return new self($db, new SocialComposer($db));
    }

    public function composer(): SocialComposer
    {
        return $this->composer;
    }

    public function find(int $id): ?array
    {
        $q = $this->db->prepare('SELECT * FROM social_posts WHERE id = ?');
        $q->execute([$id]);

        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ------------------------------------------------------------------ preparar

    /** Lo que falta para poder usar una cuenta con un artículo y una red. null = todo bien. */
    public function problem(array $post, ?InstagramConnection $account, string $network): ?string
    {
        if (!SocialComposer::publishable($post)) {
            return 'El artículo no está publicado y visible para todos.';
        }
        if (!in_array($network, SocialComposer::NETWORKS, true)) {
            return 'Red no válida.';
        }
        if (!$account || !$account->usableBy((int) $post['tenant_id'])) {
            return 'Este sitio no puede usar esa cuenta.';
        }
        if (!$account->networkAllowedFor((int) $post['tenant_id'], $network)) {
            return 'Este sitio no usa esa cuenta para ' . ($network === 'instagram' ? 'Instagram' : 'Facebook') . ' (mira «Sitios» de la cuenta).';
        }
        if ($network === 'instagram' && !$account->instagramReady()) {
            return 'La cuenta de Instagram está desconectada o su permiso ha caducado: hay que volver a autorizarla.';
        }
        if ($network === 'facebook' && !$account->facebookReady()) {
            return 'La cuenta no tiene una Página de Facebook vinculada.';
        }

        return null;
    }

    /**
     * Crea una propuesta (o actualiza la que ya hubiera sin publicar) de un artículo en una cuenta y red.
     *
     * @param array{locale?:string, caption?:string, headline?:string, images?:string[], cover?:bool, scheduled_at?:?string, skip_gap?:bool, again?:bool} $in
     * @param array{id:?int, type:string, source:string} $actor
     */
    public function propose(array $post, InstagramConnection $account, string $network, array $in, array $actor): array
    {
        if ($why = $this->problem($post, $account, $network)) {
            throw new \InvalidArgumentException($why);
        }
        $links = $this->composer->links($post);
        $locale = isset($in['locale']) && isset($links[$in['locale']]) ? $in['locale'] : (string) array_key_first($links);
        $key = $post['id'] . ':' . $account->id . ':' . $network . ':' . $locale;

        $q = $this->db->prepare('SELECT * FROM social_posts WHERE dedupe_key = ?');
        $q->execute([$key]);
        $current = $q->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($current && !in_array($current['status'], ['proposed', 'approved', 'failed'], true)) {
            if (empty($in['again']) || $current['status'] !== 'published') {
                throw new \DomainException($current['status'] === 'published'
                    ? 'Este artículo ya se publicó en esa cuenta, red e idioma. Marca «Publicar otra vez» si quieres repetirlo.'
                    : 'Hay una publicación de este artículo en curso o sin confirmar en esa cuenta. Revísala antes.');
            }
            // Se libera la clave de la ya publicada (queda en el historial) para poder repetirla a propósito
            $this->db->prepare('UPDATE social_posts SET dedupe_key = NULL WHERE id = ?')->execute([$current['id']]);
            $current = null;
        }

        $caption = trim(str_replace("\r\n", "\n", (string) ($in['caption'] ?? '')));
        if ($caption === '') {
            $caption = $this->composer->caption($post, $network, $locale, (string) $account->hashtags_preset, $account->username);
        }
        if ($why = SocialComposer::captionProblem($network, $caption)) {
            throw new \InvalidArgumentException($why);
        }
        $headline = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($in['headline'] ?? ''))), 0, 200);
        if ($headline === '') {
            $headline = $this->composer->text($post, $locale)['title'];
        }
        $media = null;
        $slides = [];
        $collaborators = null;
        if ($network === 'instagram') {
            // Colaboradores: si no se indican, se conservan los que ya tuviera la propuesta
            $collaborators = array_key_exists('collaborators', $in)
                ? (SocialComposer::collaborators($in['collaborators'], $account->username) ?: null)
                : self::collaboratorsOf($current);
            [$media, $slides] = $this->slides($post, $locale, $in['images'] ?? null, $headline, (bool) ($in['cover'] ?? true));
        }
        $row = [
            'caption' => $caption, 'headline' => $headline, 'link' => $links[$locale],
            'collaborators' => $collaborators ? json_encode(array_values($collaborators)) : null,
            'media' => $media === null ? null : json_encode($media, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'slides' => $slides ? json_encode($slides, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : null,
            'scheduled_at' => self::when($in['scheduled_at'] ?? null), 'skip_gap' => empty($in['skip_gap']) ? 0 : 1,
            'status' => 'proposed', 'last_error' => null, 'attempts' => 0, 'remote_container' => null,
            'approved_by' => null, 'approved_by_type' => null, 'approved_at' => null, 'updated_at' => gmdate('Y-m-d H:i:s'),
        ];
        if ($current) {
            // Solo si nadie la ha empezado a publicar entretanto
            $set = implode(', ', array_map(static fn ($k) => "$k = ?", array_keys($row)));
            $u = $this->db->prepare("UPDATE social_posts SET {$set} WHERE id = ? AND status IN ('proposed','approved','failed')");
            $u->execute([...array_values($row), $current['id']]);
            if ($u->rowCount() !== 1) {
                throw new \DomainException('La publicación ya ha empezado. Actualiza la página.');
            }

            return $this->find((int) $current['id']);
        }
        $row += [
            'tenant_id' => (int) $post['tenant_id'], 'post_id' => (int) $post['id'], 'connection_id' => $account->id, 'network' => $network, 'locale' => $locale,
            'dedupe_key' => $key, 'source' => $actor['source'], 'created_by' => $actor['id'], 'created_by_type' => $actor['type'], 'created_at' => gmdate('Y-m-d H:i:s'),
        ];
        $i = $this->db->prepare('INSERT INTO social_posts (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')');
        try {
            $i->execute(array_values($row));
        } catch (\PDOException $e) {
            if (in_array((string) $e->getCode(), ['23505', '23000'], true)) {
                throw new \DomainException('Ya hay una propuesta de este artículo para esa cuenta. Actualiza la página.');
            }
            throw $e;
        }
        $q->execute([$key]);

        return $q->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Dibuja las láminas de Instagram con las imágenes elegidas (o las primeras del artículo).
     * @param string[]|null $chosen direcciones de SocialComposer::images(); cualquier otra se rechaza
     */
    public function slides(array $post, string $locale, ?array $chosen, string $headline, bool $cover): array
    {
        $all = array_column($this->composer->images($post, $locale), null, 'url');
        if (!$all) {
            throw new \InvalidArgumentException('El artículo no tiene imágenes en la biblioteca: Instagram necesita al menos una.');
        }
        $images = [];
        foreach ($chosen ?? array_slice(array_keys($all), 0, 5) as $url) {
            if (!is_string($url) || !isset($all[$url])) {
                throw new \InvalidArgumentException('Una de las imágenes elegidas no es de este artículo.');
            }
            $images[$url] = $all[$url];
        }
        $images = array_slice(array_values($images), 0, SocialComposer::SLIDES_MAX);
        if (!$images) {
            throw new \InvalidArgumentException('Elige al menos una imagen.');
        }

        return [['images' => array_column($images, 'url'), 'cover' => $cover], $this->cards->render($post, $images, $headline, $cover, $locale)];
    }

    /** Colaboradores guardados en una fila de social_posts. @return string[] */
    public static function collaboratorsOf(?array $row): array
    {
        $list = json_decode((string) ($row['collaborators'] ?? ''), true);

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : [];
    }

    /**
     * Cambia los colaboradores de una publicación de Instagram que aún no ha empezado a salir.
     * No toca su estado: una programada sigue programada a su hora.
     * @param string|string[] $collaborators lista vacía = quitarlos
     */
    public function setCollaborators(int $id, string|array $collaborators): array
    {
        $row = $this->find($id);
        if (!$row || $row['network'] !== 'instagram') {
            throw new \DomainException('Los colaboradores solo existen en publicaciones de Instagram.');
        }
        $account = InstagramConnection::find((int) $row['connection_id']);
        $list = SocialComposer::collaborators($collaborators, $account ? $account->username : '');
        $u = $this->db->prepare("UPDATE social_posts SET collaborators = ?, updated_at = ? WHERE id = ? AND status IN ('proposed','approved','failed') AND (remote_container IS NULL OR remote_container = '')");
        $u->execute([$list ? json_encode($list) : null, gmdate('Y-m-d H:i:s'), $id]);
        if ($u->rowCount() !== 1) {
            throw new \DomainException('Esa publicación ya ha empezado a salir o ya no está pendiente: no se pueden cambiar sus colaboradores.');
        }

        return $this->find($id);
    }

    /** Fecha UTC para guardar, o null (= en cuanto toque). */
    private static function when(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }
        $t = strtotime($value);
        if ($t === false || $t > time() + 180 * 86400) {
            throw new \InvalidArgumentException('La fecha no es válida (como mucho, 180 días).');
        }

        return gmdate('Y-m-d H:i:s', max($t, time()));
    }

    // ------------------------------------------------------------------ decidir

    /** Una persona da el visto bueno: sale a su hora (o en cuanto toque). */
    public function approve(int $id, int $actor, string $actorType, ?string $scheduledAt = null, ?bool $skipGap = null): array
    {
        $row = $this->find($id);
        if (!$row || !in_array($row['status'], ['proposed', 'failed'], true)) {
            throw new \DomainException('Esa publicación ya no está pendiente.');
        }
        $post = $this->composer->post((int) $row['post_id']);
        $account = InstagramConnection::find((int) $row['connection_id']);
        if (!$post || ($why = $this->problem($post, $account, $row['network']))) {
            throw new \InvalidArgumentException($why ?? 'El artículo ya no existe.');
        }
        if ($why = SocialComposer::captionProblem($row['network'], $row['caption'])) {
            throw new \InvalidArgumentException($why);
        }
        if ($row['network'] === 'instagram') {
            $this->ensureSlides($row, $post);
        }
        $when = $scheduledAt !== null ? self::when($scheduledAt) : $row['scheduled_at'];
        $u = $this->db->prepare("UPDATE social_posts SET status = 'approved', approved_by = ?, approved_by_type = ?, approved_at = ?, scheduled_at = ?, skip_gap = ?, attempts = 0, last_error = NULL, remote_container = NULL, updated_at = ? WHERE id = ? AND status = ?");
        $now = gmdate('Y-m-d H:i:s');
        $u->execute([$actor, $actorType, $now, $when ?? $now, $skipGap === null ? (int) $row['skip_gap'] : (int) $skipGap, $now, $id, $row['status']]);
        if ($u->rowCount() !== 1) {
            throw new \DomainException('La publicación ha cambiado. Actualiza la página.');
        }
        self::audit('social_post.approved', $row, $actor);

        return $this->find($id);
    }

    /**
     * Forzar una programada (2026-12-07): sale en la próxima vuelta de la cola (cada minuto),
     * sin esperar su hora ni el hueco mínimo entre publicaciones de la cuenta.
     */
    public function publishNow(int $id, int $actor): array
    {
        $row = $this->find($id);
        if (!$row || $row['status'] !== 'approved') {
            throw new \DomainException('Esa publicación ya no está programada.');
        }
        $now = gmdate('Y-m-d H:i:s');
        $u = $this->db->prepare("UPDATE social_posts SET scheduled_at = ?, skip_gap = 1, updated_at = ? WHERE id = ? AND status = 'approved'");
        $u->execute([$now, $now, $id]);
        if ($u->rowCount() !== 1) {
            throw new \DomainException('La publicación ha cambiado. Actualiza la página.');
        }
        self::audit('social_post.forced', $row, $actor);

        return $this->find($id);
    }

    public function cancel(int $id, int $actor): void
    {
        $row = $this->find($id);
        $u = $this->db->prepare("UPDATE social_posts SET status = 'cancelled', dedupe_key = NULL, updated_at = ? WHERE id = ? AND status IN ('proposed','approved','failed','uncertain')");
        $u->execute([gmdate('Y-m-d H:i:s'), $id]);
        if (!$row || $u->rowCount() !== 1) {
            throw new \DomainException('Esa publicación ya no se puede descartar.');
        }
        self::audit('social_post.cancelled', $row, $actor);
    }

    /** Resuelve a mano una publicación sin confirmar: salió (con su dirección) o no salió (vuelve a pendiente). */
    public function resolve(int $id, int $actor, bool $published): void
    {
        $row = $this->find($id);
        $now = gmdate('Y-m-d H:i:s');
        $u = $this->db->prepare($published
            ? "UPDATE social_posts SET status = 'published', published_at = COALESCE(published_at, claimed_at, updated_at), updated_at = ? WHERE id = ? AND status = 'uncertain'"
            : "UPDATE social_posts SET status = 'proposed', remote_container = NULL, updated_at = ? WHERE id = ? AND status = 'uncertain'");
        $u->execute([$now, $id]);
        if (!$row || $u->rowCount() !== 1) {
            throw new \DomainException('Esa publicación ya no está sin confirmar.');
        }
        if ($published) {
            $this->track($row, (string) $row['remote_id'], (string) $row['permalink']);
        }
        self::audit($published ? 'social_post.resolved_published' : 'social_post.resolved_not_published', $row, $actor);
    }

    /** Las láminas se pueden haber limpiado si la propuesta lleva mucho esperando: se vuelven a dibujar. */
    private function ensureSlides(array $row, array $post): array
    {
        $slides = json_decode((string) $row['slides'], true) ?: [];
        foreach ($slides as $slide) {
            if (!is_file(APP_ROOT . '/public' . $slide['path'])) {
                $slides = [];
                break;
            }
        }
        if (!$slides) {
            $media = json_decode((string) $row['media'], true) ?: [];
            [, $slides] = $this->slides($post, $row['locale'], $media['images'] ?? null, (string) $row['headline'], (bool) ($media['cover'] ?? true));
            $this->db->prepare('UPDATE social_posts SET slides = ? WHERE id = ?')->execute([json_encode($slides, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), $row['id']]);
        }

        return $slides;
    }

    private static function audit(string $action, array $row, int $actor): void
    {
        try {
            \Screenart\Musedock\Services\AuditLogger::log($action, 'social_post', (int) $row['id'], ['tenant_id' => (int) $row['tenant_id'], 'post_id' => (int) $row['post_id'], 'network' => $row['network'], 'actor' => $actor]);
        } catch (\Throwable $e) {
            error_log('SocialQueue audit: ' . get_class($e));
        }
    }

    // ------------------------------------------------------------------ propuestas automáticas

    /** Prepara propuestas de los artículos recién publicados en los sitios que lo tengan activado. */
    public function autoPropose(int $limit = 3): int
    {
        $rows = $this->db->query("SELECT s.connection_id, s.tenant_id, s.locale, s.auto_since FROM social_account_sites s WHERE s.auto_propose = 1")->fetchAll(PDO::FETCH_ASSOC);
        $done = 0;
        foreach ($rows as $site) {
            $account = InstagramConnection::find((int) $site['connection_id']);
            if (!$account || !$account->isShared()) {
                continue;
            }
            $networks = array_filter(SocialComposer::NETWORKS, static fn ($n) => ($n === 'instagram' ? $account->instagramReady() : $account->facebookReady())
                && $account->networkAllowedFor((int) $site['tenant_id'], $n)); // redes limitadas por sitio (2026-12-07)
            foreach ($networks as $network) {
                if ($done >= $limit) {
                    return $done;
                }
                $q = $this->db->prepare("SELECT p.id FROM blog_posts p WHERE p.tenant_id = ? AND p.status = 'published' AND p.visibility = 'public' AND p.deleted_at IS NULL
                    AND COALESCE(p.post_type, 'post') = 'post' AND p.published_at >= ? AND p.published_at <= ?
                    AND NOT EXISTS (SELECT 1 FROM social_posts x WHERE x.post_id = p.id AND x.connection_id = ? AND x.network = ?) ORDER BY p.published_at LIMIT 1");
                $since = max((string) $site['auto_since'], gmdate('Y-m-d H:i:s', time() - 3 * 86400));
                $q->execute([$site['tenant_id'], $since, gmdate('Y-m-d H:i:s'), $account->id, $network]);
                if (!($id = $q->fetchColumn())) {
                    continue;
                }
                try {
                    $post = $this->composer->post((int) $id);
                    $opts = ['locale' => (string) $site['locale']];
                    if ($network === 'instagram') {
                        // Colaboradores automáticos: cuentas del artículo + la del festival de origen
                        $links = $this->composer->links($post);
                        $loc = isset($links[$opts['locale']]) ? $opts['locale'] : (string) array_key_first($links);
                        $opts['collaborators'] = $this->composer->suggestedCollaborators($post, $loc, $account->username);
                    }
                    $this->propose($post, $account, $network, $opts, ['id' => null, 'type' => 'system', 'source' => 'auto']);
                    $done++;
                } catch (\Throwable $e) {
                    // No insistir cada minuto con un artículo que no se puede preparar (p. ej. sin imágenes): queda descartado y a la vista
                    $this->db->prepare("INSERT INTO social_posts (tenant_id, post_id, connection_id, network, locale, caption, status, last_error, source, created_by_type, created_at, updated_at) VALUES (?, ?, ?, ?, ?, '', 'cancelled', ?, 'auto', 'system', ?, ?)")
                        ->execute([$site['tenant_id'], $id, $account->id, $network, (string) ($site['locale'] ?: 'es'), 'No se pudo preparar: ' . mb_substr($e->getMessage(), 0, 300), gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s')]);
                }
            }
        }

        return $done;
    }

    // ------------------------------------------------------------------ publicar

    /** Publica lo aprobado que ya toca. @return array<int, string> [id => resultado] */
    public function run(int $limit = 3): array
    {
        $this->recoverStale();
        $now = gmdate('Y-m-d H:i:s');
        $q = $this->db->prepare("SELECT * FROM social_posts WHERE status = 'approved' AND (scheduled_at IS NULL OR scheduled_at <= ?) ORDER BY scheduled_at, id LIMIT 40");
        $q->execute([$now]);
        $out = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (count($out) >= $limit) {
                break;
            }
            $account = InstagramConnection::find((int) $row['connection_id']);
            if ($account && !(int) $row['skip_gap'] && !$this->gapPassed($account, $row['network'])) {
                continue; // le toca más tarde: se reparten para que la cuenta no publique seguido
            }
            $u = $this->db->prepare("UPDATE social_posts SET status = 'publishing', claimed_at = ?, attempts = attempts + 1, updated_at = ? WHERE id = ? AND status = 'approved'");
            $u->execute([$now, $now, $row['id']]);
            if ($u->rowCount() === 1) {
                $out[(int) $row['id']] = $this->publish($this->find((int) $row['id']), $account);
            }
        }

        return $out;
    }

    private function gapPassed(InstagramConnection $account, string $network): bool
    {
        $q = $this->db->prepare("SELECT MAX(COALESCE(published_at, claimed_at)) FROM social_posts WHERE connection_id = ? AND network = ? AND status IN ('published','publishing','uncertain')");
        $q->execute([$account->id, $network]);
        $last = (string) $q->fetchColumn();

        return $last === '' || strtotime($last . ' UTC') + $account->min_gap_minutes * 60 <= time();
    }

    private function publish(array $row, ?InstagramConnection $account): string
    {
        $post = $this->composer->post((int) $row['post_id']);
        $why = !$post ? 'El artículo ya no existe.' : $this->problem($post, $account, $row['network']);
        if ($why) {
            return $this->finish($row, 'failed', $why);
        }
        try {
            $api = $this->api ? ($this->api)($account, $row['network']) : InstagramApiService::forConnection($account);

            return $row['network'] === 'instagram' ? $this->toInstagram($row, $post, $account, $api) : $this->toFacebook($row, $account, $api);
        } catch (MetaApiException $e) {
            // Facebook publica en una sola llamada: si no respondió, no se repite. Instagram solo publica en publishContainer()
            if ($e->uncertain && $row['network'] === 'facebook') {
                return $this->finish($row, 'uncertain', $e->getMessage());
            }

            return $this->retry($row, $e->getMessage(), $e->uncertain || in_array($e->apiCode, [1, 2, 4, 17, 32, 613, 9007], true));
        } catch (\Throwable $e) {
            return $this->retry($row, $e->getMessage(), false);
        }
    }

    private function toInstagram(array $row, array $post, InstagramConnection $account, InstagramApiService $api): string
    {
        $token = $account->access_token;
        $ig = $account->instagram_user_id;
        $limit = $api->publishingLimit($ig, $token);
        if ($limit && $limit['used'] >= $limit['total']) {
            return $this->retry($row, 'Instagram ha llegado a su máximo de publicaciones en 24 horas.', true);
        }
        $container = (string) $row['remote_container'];
        if ($container === '') {
            $slides = $this->ensureSlides($row, $post);
            $base = 'https://' . $this->composer->host((int) $row['tenant_id']);
            $collab = self::collaboratorsOf($row);
            $children = [];
            if (count($slides) > 1) {
                foreach (array_slice($slides, 0, SocialComposer::SLIDES_MAX) as $slide) {
                    $children[] = $api->createImage($ig, $base . $slide['path'], $token, '', true, (string) $slide['alt']);
                }
            }
            $make = fn (array $c) => count($slides) === 1
                ? $api->createImage($ig, $base . $slides[0]['path'], $token, $row['caption'], false, (string) $slides[0]['alt'], $c)
                : $api->createCarousel($ig, $children, $row['caption'], $token, $c);
            try {
                $container = $make($collab);
            } catch (MetaApiException $e) {
                // Un colaborador que Meta no reconoce (cuenta privada, cambiada o que no admite colaboraciones)
                // no debe tumbar la publicación: se reintenta una vez sin colaboradores y se deja constancia.
                if (!$collab || $e->uncertain) {
                    throw $e;
                }
                $container = $make([]);
                $note = 'Publicado sin colaboradores (@' . implode(', @', $collab) . '): ' . mb_substr($e->getMessage(), 0, 300);
                $this->db->prepare('UPDATE social_posts SET collaborators = NULL, last_error = ? WHERE id = ?')->execute([$note, $row['id']]);
            }
            $this->db->prepare('UPDATE social_posts SET remote_container = ? WHERE id = ?')->execute([$container, $row['id']]);
        }
        $status = $this->waitContainer($api, $container, $token);
        if ($status === 'PUBLISHED') {
            return $this->published($row, $account, $api, '');
        }
        if ($status === 'IN_PROGRESS') {
            return $this->retry($row, 'Instagram aún está preparando las imágenes.', true, true);
        }
        if ($status !== 'FINISHED') {
            return $this->retry($row, 'Instagram no pudo preparar las imágenes (' . ($status ?: 'sin estado') . ').', true);
        }
        try {
            $id = $api->publishContainer($ig, $container, $token);
        } catch (MetaApiException $e) {
            if (!$e->uncertain) {
                throw $e;
            }
            // La respuesta se perdió: el contenedor dice si llegó a publicarse
            try {
                $status = $api->containerStatus($container, $token);
            } catch (\Throwable $ignored) {
                $status = '';
            }
            if ($status === 'PUBLISHED') {
                return $this->published($row, $account, $api, '');
            }

            return $this->finish($row, 'uncertain', 'Instagram no confirmó la publicación: ' . $e->getMessage());
        }

        return $this->published($row, $account, $api, $id);
    }

    private function waitContainer(InstagramApiService $api, string $container, string $token): string
    {
        for ($i = 0; ; $i++) {
            $status = $api->containerStatus($container, $token);
            if ($status !== 'IN_PROGRESS' || $i >= 8 || $this->api) {
                return $status;
            }
            sleep(4);
        }
    }

    private function toFacebook(array $row, InstagramConnection $account, InstagramApiService $api): string
    {
        $r = $api->publishToFacebookPage((string) $account->facebook_page_id, (string) $account->facebook_page_token, $row['caption'], (string) $row['link']);

        return $this->done($row, (string) $r['id'], (string) ($r['permalink'] ?? ''));
    }

    private function published(array $row, InstagramConnection $account, InstagramApiService $api, string $id): string
    {
        $permalink = '';
        if ($id !== '') {
            try {
                $permalink = (string) ($api->getMedia($id, $account->access_token)['permalink'] ?? '');
            } catch (\Throwable $e) {
                // ya está publicado: sin la dirección no pasa nada
            }
        }

        return $this->done($row, $id, $permalink);
    }

    private function done(array $row, string $id, string $permalink): string
    {
        $now = gmdate('Y-m-d H:i:s');
        if (!preg_match('#^https://(www\.)?(instagram|facebook)\.com/#', $permalink)) {
            $permalink = '';
        }
        // Se conserva solo la nota de «publicado sin colaboradores»; cualquier otro error previo se limpia
        $this->db->prepare("UPDATE social_posts SET status = 'published', remote_id = ?, permalink = ?, published_at = ?, last_error = CASE WHEN last_error LIKE 'Publicado sin colaboradores%' THEN last_error ELSE NULL END, updated_at = ? WHERE id = ?")
            ->execute([$id ?: null, $permalink ?: null, $now, $now, $row['id']]);
        $this->track($row, $id, $permalink);
        self::audit('social_post.published', $row, (int) $row['approved_by']);
        if ($row['network'] === 'instagram') {
            $this->refreshGallery((int) $row['connection_id']);
        }

        return 'published';
    }

    /**
     * 2026-11-30: la galería web ([instagram connection=N]) solo se sincronizaba cada 6 h y la página
     * quedaba en la caché HTML: lo recién publicado tardaba horas en verse (pie de screenai.es).
     * Ahora, al publicar en Instagram, se trae la cuenta y se vacía la caché de los sitios que la muestran.
     * Nunca hace fallar la publicación.
     */
    private function refreshGallery(int $connectionId): void
    {
        try {
            if (function_exists('sync_instagram_posts')) {
                sync_instagram_posts($connectionId);
            }
            // Sitios con un widget [instagram connection=N] o con la franja de Instagram del tema (ajuste instagram_strip_connection)
            $k = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`key`' : 'key';
            $q = $this->db->prepare("SELECT DISTINCT tenant_id FROM widget_instances WHERE CAST(config AS TEXT) LIKE ?
                UNION SELECT tenant_id FROM tenant_settings WHERE {$k} = 'instagram_strip_connection' AND value = ?");
            $q->execute(['%connection=' . $connectionId . '%', (string) $connectionId]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $tenant) {
                if (class_exists(\Screenart\Musedock\Cache\HtmlCache::class)) {
                    \Screenart\Musedock\Cache\HtmlCache::purgeSite($tenant !== null ? (int) $tenant : null);
                }
            }
        } catch (\Throwable $e) {
            error_log('SocialQueue refreshGallery: ' . $e->getMessage());
        }
    }

    /** Marca el artículo (insignias IG/FB del listado del blog). */
    private function track(array $row, string $id, string $permalink): void
    {
        $n = $row['network'] === 'instagram' ? 'instagram' : 'facebook';
        try {
            $this->db->prepare("UPDATE blog_posts SET {$n}_posted_at = ?, {$n}_post_id = ?, {$n}_permalink = ? WHERE id = ?")
                ->execute([gmdate('Y-m-d H:i:s'), $id ?: null, $permalink ?: null, $row['post_id']]);
        } catch (\Throwable $e) {
            error_log('SocialQueue track: ' . $e->getMessage());
        }
    }

    /** Vuelve a intentarlo más tarde si se sabe que no se publicó; si no merece la pena, falla y avisa. */
    private function retry(array $row, string $why, bool $temporary, bool $keepContainer = false): string
    {
        $attempt = (int) $row['attempts'];
        if (!$temporary || $attempt >= self::MAX_ATTEMPTS) {
            return $this->finish($row, 'failed', $why);
        }
        $now = gmdate('Y-m-d H:i:s');
        $this->db->prepare("UPDATE social_posts SET status = 'approved', last_error = ?, scheduled_at = ?, skip_gap = 1, updated_at = ?" . ($keepContainer ? '' : ', remote_container = NULL') . " WHERE id = ? AND status = 'publishing'")
            ->execute([mb_substr($why, 0, 500), gmdate('Y-m-d H:i:s', time() + 60 * (self::RETRY_MINUTES[$attempt - 1] ?? 30)), $now, $row['id']]);

        return 'retry';
    }

    private function finish(array $row, string $status, string $why): string
    {
        $this->db->prepare('UPDATE social_posts SET status = ?, last_error = ?, updated_at = ? WHERE id = ?')
            ->execute([$status, mb_substr($why, 0, 500), gmdate('Y-m-d H:i:s'), $row['id']]);
        self::alert($status === 'uncertain' ? 'Una publicación en redes está sin confirmar' : 'No se pudo publicar en redes',
            $status === 'uncertain' ? 'A social post is unconfirmed' : 'A social post could not be published',
            ucfirst($row['network']) . ' · ' . $row['link'] . ' — ' . $why);

        return $status;
    }

    /** Un proceso cortado a mitad deja la fila en «publishing»: se aclara con Meta o pasa a «sin confirmar». */
    private function recoverStale(): void
    {
        $q = $this->db->prepare("SELECT * FROM social_posts WHERE status = 'publishing' AND claimed_at < ?");
        $q->execute([gmdate('Y-m-d H:i:s', time() - 900)]);
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ($row['network'] === 'instagram') {
                if ((string) $row['remote_container'] === '') {
                    $this->retry($row, 'El proceso se cortó antes de publicar.', true);
                    continue;
                }
                $account = InstagramConnection::find((int) $row['connection_id']);
                if ($account) {
                    try {
                        $api = $this->api ? ($this->api)($account, 'instagram') : InstagramApiService::forConnection($account);
                        if ($api->containerStatus((string) $row['remote_container'], $account->access_token) === 'PUBLISHED') {
                            $this->done($row, '', '');
                            continue;
                        }
                    } catch (\Throwable $e) {
                        // sin respuesta: se revisa a mano
                    }
                }
            }
            $this->finish($row, 'uncertain', 'El proceso se cortó mientras publicaba: comprueba si salió.');
        }
    }

    public static function alert(string $es, string $en, string $detail): void
    {
        try {
            $center = \Screenart\Musedock\Services\Notifications\NotificationCenter::class;
            $center::register('social_publisher', ['es' => 'Publicaciones en redes', 'en' => 'Social posts', 'group' => 'Blog',
                'desc_es' => 'Permisos de Instagram/Facebook a punto de caducar y publicaciones que fallan.', 'desc_en' => 'Instagram/Facebook permissions about to expire and posts that fail.']);
            $html = '<p>' . htmlspecialchars($detail, ENT_QUOTES, 'UTF-8') . '</p>';
            $center::send('social_publisher', ['es' => ['subject' => $es, 'html' => $html], 'en' => ['subject' => $en, 'html' => $html]]);
        } catch (\Throwable $e) {
            error_log('SocialQueue alert: ' . $e->getMessage());
        }
    }

    // ------------------------------------------------------------------ listados

    /** @param int[]|null $tenants null = todos (superadmin) */
    public function all(?array $tenants, string $view, int $limit = 100, string $network = ''): array
    {
        $views = ['pending' => ['proposed'], 'scheduled' => ['approved', 'publishing'], 'problems' => ['failed', 'uncertain'], 'done' => ['published'], 'discarded' => ['cancelled']];
        $statuses = $views[$view] ?? $views['pending'];
        $params = $statuses;
        $where = 's.status IN (' . implode(',', array_fill(0, count($statuses), '?')) . ')';
        if ($tenants !== null) {
            if (!$tenants) {
                return [];
            }
            $where .= ' AND s.tenant_id IN (' . implode(',', array_map('intval', $tenants)) . ')';
        }
        if (in_array($network, ['instagram', 'facebook'], true)) {
            $where .= ' AND s.network = ?';
            $params[] = $network;
        }
        $order = $view === 'scheduled' ? 's.scheduled_at, s.id' : 's.updated_at DESC';
        $q = $this->db->prepare("SELECT s.*, p.title AS post_title, t.domain, c.username, c.facebook_page_name, c.facebook_page_id FROM social_posts s
            LEFT JOIN blog_posts p ON p.id = s.post_id LEFT JOIN tenants t ON t.id = s.tenant_id LEFT JOIN instagram_connections c ON c.id = s.connection_id
            WHERE {$where} ORDER BY {$order} LIMIT " . (int) $limit);
        $q->execute($params);

        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string,int> */
    public function counts(?array $tenants, string $network = ''): array
    {
        $where = $tenants === null ? '1 = 1' : ($tenants ? 'tenant_id IN (' . implode(',', array_map('intval', $tenants)) . ')' : '1 = 0');
        if (in_array($network, ['instagram', 'facebook'], true)) {
            $where .= " AND network = '" . $network . "'";
        }
        $by = [];
        foreach ($this->db->query("SELECT status, COUNT(*) AS n FROM social_posts WHERE {$where} GROUP BY status")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $by[$r['status']] = (int) $r['n'];
        }

        return [
            'pending' => $by['proposed'] ?? 0, 'scheduled' => ($by['approved'] ?? 0) + ($by['publishing'] ?? 0),
            'problems' => ($by['failed'] ?? 0) + ($by['uncertain'] ?? 0), 'done' => $by['published'] ?? 0, 'discarded' => $by['cancelled'] ?? 0,
        ];
    }

    /** Publicaciones de un artículo (para el compositor, el editor y MCP). */
    public function forPost(int $postId): array
    {
        $q = $this->db->prepare("SELECT s.*, c.username, c.facebook_page_name FROM social_posts s LEFT JOIN instagram_connections c ON c.id = s.connection_id WHERE s.post_id = ? AND s.status <> 'cancelled' ORDER BY s.id DESC");
        $q->execute([$postId]);

        return $q->fetchAll(PDO::FETCH_ASSOC);
    }
}
