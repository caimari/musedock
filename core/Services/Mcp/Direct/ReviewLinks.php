<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;
use Screenart\Musedock\Services\BlogPreview;

/**
 * Enlaces de vista previa de borradores por MCP (permiso opcional «Enlaces de vista previa de borradores»).
 *
 * No hay un mecanismo paralelo: se reutiliza BlogPreview, el mismo que usa la tarjeta «Vista previa» del editor.
 * - El enlace (/preview/{token}[/{idioma}]) enseña el artículo tal como se vería en la web, SIN publicarlo: el
 *   artículo no cambia de estado, la página sale con noindex y no entra en listados, RSS ni sitemaps.
 * - Solo borradores y pendientes. Al publicar o enviar a la papelera el enlace se desactiva solo.
 * - Crear/renovar y revocar son solicitudes que aprueba una persona en «Conexiones IA», salvo que el acceso tenga
 *   «Aprobar automáticamente enlaces de vista previa». Consultar el enlace es lectura.
 * - La URL lleva un secreto: solo la devuelve get_review_link. El resultado de la solicitud no la repite, para que
 *   no quede copiada en la cola ni en el historial de solicitudes.
 */
final class ReviewLinks
{
    public const READ = ['get_review_link'];
    public const WRITE = ['create_review_link', 'revoke_review_link'];
    public const MAP = [
        'get_review_link' => Policy::REVIEW,
        'create_review_link' => Policy::REVIEW,
        'revoke_review_link' => Policy::REVIEW,
    ];

    /** days=0 (o never=true): enlace sin caducidad, mediante BlogPreview::extend hasta NEVER_UNTIL. */
    public const NEVER = 0;
    public const NEVER_UNTIL = 4102444800; // 2100-01-01 UTC

    public function __construct(private Content $content) {}

    /** El enlace necesita su tabla y la clave de la aplicación; sin ellas la función no se ofrece. */
    public static function available(): bool
    {
        try {
            return BlogPreview::unavailableReason() === null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function schema(string $tool): array
    {
        $schema = ['post_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID del artículo en borrador o pendiente.']];
        if ($tool === 'create_review_link') {
            $schema['days'] = ['type' => 'integer', 'enum' => array_merge([self::NEVER], BlogPreview::DAYS), 'description' => 'Días de validez: 7, 15 o 30 (por defecto ' . BlogPreview::DEFAULT_DAYS . '). 0 = sin caducidad (lo mismo que never=true).'];
            $schema['never'] = ['type' => 'boolean', 'default' => false, 'description' => 'true = el enlace no caduca nunca (sigue pudiéndose revocar). Al publicar el artículo, el enlace redirige a la página publicada.'];
        }
        return $schema;
    }

    public static function required(string $tool): array
    {
        return ['post_id'];
    }

    public static function description(string $tool): string
    {
        return match ($tool) {
            'get_review_link' => 'Devuelve el enlace de vista previa de un artículo (una URL por idioma), su estado (none, active, expired o revoked), cuándo caduca y cuántas veces se ha abierto. La URL enseña el artículo tal como se verá en la web sin publicarlo, con noindex; se puede enviar al autor. No crea nada.',
            'create_review_link' => 'Crea (o renueva: el enlace anterior deja de funcionar) el enlace de vista previa de un artículo en borrador o pendiente, para enseñárselo a su autor antes de publicar. Validez: days 7, 15 o 30, o sin caducidad con never=true (o days=0); al publicarse el artículo, el enlace lleva a la página publicada. El artículo NO se publica ni cambia de estado. Actualizar el borrador después conserva el mismo enlace. apply=false prepara el plan; apply=true crea una solicitud (la aprueba una persona en (MCP) Conexiones IA, o sale sola si el acceso tiene la aprobación automática de enlaces). Después consulta la URL con get_review_link: la solicitud no la repite.',
            default => 'Desactiva ya el enlace de vista previa de un artículo (deja de abrirse). El artículo no cambia. apply=false prepara el plan; apply=true crea la solicitud de aprobación.',
        };
    }

    public function read(string $tool, array $r, array $c, array $args): array
    {
        if (!self::available()) throw new RuntimeException('Los enlaces de vista previa no están disponibles en este CMS.');
        $site = $this->content->siteArg($r, $c, $args);
        $post = $this->post($site, (int)($args['post_id'] ?? 0));
        $row = BlogPreview::find((int)$post['id']);
        $out = ['site_id' => $site, 'post_id' => (int)$post['id'], 'title' => $post['title'], 'article_status' => $post['status']];
        if (!$row) return $out + ['status' => 'none', 'note' => 'Este artículo no tiene enlace de vista previa. Crea uno con create_review_link.'];
        $status = !empty($row['revoked_at']) ? 'revoked' : (BlogPreview::validUntil($row) > time() ? 'active' : 'expired');
        $out += [
            'status' => $status,
            'expires_at' => gmdate('c', BlogPreview::validUntil($row)),
            'created_at' => $row['created_at'] ?? null,
            'last_opened_at' => $row['last_seen_at'] ?? null,
            'times_opened' => (int)($row['views'] ?? 0),
        ];
        if ($status === 'revoked') $out['revoked_reason'] = $row['revoked_reason'] ?? null;
        if ($status !== 'active') return $out + ['note' => 'El enlace ya no abre. Crea otro con create_review_link.'];
        if (!in_array($post['status'], BlogPreview::STATUSES, true)) return $out + ['status' => 'revoked', 'note' => 'El artículo ya no es un borrador.'];
        $base = 'https://' . BlogPreview::host($post['tenant_id'] === null ? null : (int)$post['tenant_id']);
        $token = BlogPreview::token($row);
        $urls = [];
        foreach (BlogPreview::locales(['id' => (int)$post['id'], 'base_locale' => $post['base_locale']]) as $i => $locale) {
            $urls[] = ['language' => $locale, 'url' => $base . BlogPreview::path($token, $i === 0 ? null : $locale)];
        }
        return $out + ['urls' => $urls, 'note' => 'Enlace privado: quien lo tenga ve el borrador hasta que caduque o se revoque. Está fuera de buscadores, listados, RSS y sitemaps.'];
    }

    public function plan(string $tool, array $r, array $c, array $args): array
    {
        if (!in_array($tool, self::WRITE, true)) throw new RuntimeException('Operación no autorizada.');
        if (!self::available()) throw new RuntimeException('Los enlaces de vista previa no están disponibles en este CMS.');
        $site = $this->content->siteArg($r, $c, $args);
        $post = $this->post($site, (int)($args['post_id'] ?? 0));
        $existing = BlogPreview::find((int)$post['id']);
        $active = BlogPreview::isActive($existing);
        if ($tool === 'create_review_link') {
            if (!in_array($post['status'], BlogPreview::STATUSES, true)) throw new RuntimeException('Solo un artículo en borrador o pendiente puede tener enlace de vista previa (este está «' . $post['status'] . '»).');
            $days = !empty($args['never']) ? self::NEVER : (int)($args['days'] ?? BlogPreview::DEFAULT_DAYS);
            if ($days !== self::NEVER && !in_array($days, BlogPreview::DAYS, true)) throw new RuntimeException('Los días de validez son 7, 15 o 30, o 0 (sin caducidad).');
            return ['tool' => $tool, 'site_id' => $site, 'post_id' => (int)$post['id'], 'title' => $post['title'], 'article_status' => $post['status'], 'days' => $days, 'never_expires' => $days === self::NEVER,
                'replaces_active_link' => $active, 'note' => 'No publica el artículo. ' . ($active ? 'El enlace activo anterior dejará de funcionar.' : 'Es el primer enlace de este artículo.'),
                'taxonomy' => [], 'result_status' => 'review_link_created'];
        }
        if (!$active) throw new RuntimeException('Este artículo no tiene un enlace de vista previa activo que revocar.');
        return ['tool' => $tool, 'site_id' => $site, 'post_id' => (int)$post['id'], 'title' => $post['title'], 'article_status' => $post['status'],
            'note' => 'El enlace actual dejará de abrirse. El artículo no cambia.', 'taxonomy' => [], 'result_status' => 'review_link_revoked'];
    }

    public function execute(array $plan, int $actor, ?array $auth = null, array $args = []): array
    {
        if (!$auth) throw new RuntimeException('Consentimiento requerido.');
        $site = (int)$plan['site_id'];
        if (!$this->content->actorActive($auth['resource']['id'], $actor, Policy::REVIEW)) throw new RuntimeException('Permiso revocado.');
        $post = $this->post($site, (int)$plan['post_id']);
        if ($plan['tool'] === 'revoke_review_link') {
            BlogPreview::revoke((int)$post['id'], 'mcp');
            return ['status' => 'review_link_revoked', 'site_id' => $site, 'post_id' => (int)$post['id'], 'note' => 'El enlace ya no abre.'];
        }
        if (!in_array($post['status'], BlogPreview::STATUSES, true)) throw new RuntimeException('El artículo ya no es un borrador; no se crea el enlace.');
        $never = (int)$plan['days'] === self::NEVER;
        $row = BlogPreview::issue((int)$post['id'], $never ? 30 : (int)$plan['days'], abs($actor) ?: null, 'mcp');
        if ($never) {
            if (!BlogPreview::extend((int)$post['id'], self::NEVER_UNTIL)) throw new RuntimeException('No se pudo dejar el enlace sin caducidad.');
            $row = BlogPreview::find((int)$post['id']) ?? $row;
        }
        return ['status' => 'review_link_created', 'site_id' => $site, 'post_id' => (int)$post['id'], 'expires_at' => gmdate('c', BlogPreview::validUntil($row)),
            'note' => 'Enlace creado. Consulta la URL con get_review_link (esta respuesta no la incluye).'];
    }

    /** Artículo del sitio indicado (aislamiento: nunca uno de otro sitio, aunque el id exista). */
    private function post(int $site, int $id): array
    {
        $row = $this->content->query('SELECT id,tenant_id,title,status,base_locale FROM blog_posts WHERE id=? AND deleted_at IS NULL', [$id])[0] ?? null;
        if (!$row || (int)($row['tenant_id'] ?? 0) !== $site) throw new RuntimeException('Artículo no encontrado en este sitio.');
        return $row;
    }
}
