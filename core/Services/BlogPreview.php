<?php

namespace Screenart\Musedock\Services;

use PDO;
use Screenart\Musedock\Database;
use Screenart\Musedock\Env;

/**
 * Enlace privado de vista previa de un artículo en borrador o pendiente.
 *
 * El artículo no cambia de estado: no hay nada «publicado pero oculto» que pueda escaparse en un listado.
 * Dirección: /preview/{identificador de 32 hex}{HMAC-SHA256 de 64 hex}[/{idioma}]
 * El HMAC se calcula con el nonce guardado y una clave derivada de APP_KEY, así que el panel puede volver a
 * mostrar el enlace y «renovar» es cambiar identificador y nonce. El token nunca se registra.
 */
final class BlogPreview
{
    public const DAYS = [7, 15, 30];
    public const DEFAULT_DAYS = 15;
    public const STATUSES = ['draft', 'pending'];
    private const CONTEXT = 'blog-preview-v1';

    /** true mientras se pinta una vista previa: sin anuncios ni cajas que dependan del artículo publicado */
    public static bool $rendering = false;
    private static ?bool $table = null;

    private static function key(): ?string
    {
        $appKey = (string) Env::get('APP_KEY', '');

        return strlen($appKey) >= 16 ? hash_hmac('sha256', self::CONTEXT, $appKey, true) : null;
    }

    /** Motivo por el que la función no está disponible (null si lo está): «key» o «table». */
    public static function unavailableReason(): ?string
    {
        if (self::key() === null) {
            return 'key';
        }

        return self::hasTable() ? null : 'table';
    }

    /** Se pregunta al catálogo (sin provocar un error que anule la transacción en curso). */
    private static function hasTable(): bool
    {
        if (self::$table !== null) {
            return self::$table;
        }
        $db = Database::connect();
        $schema = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'DATABASE()' : 'ANY (current_schemas(true))';
        $q = $db->query("SELECT 1 FROM information_schema.tables WHERE table_schema = {$schema} AND table_name = 'blog_post_previews'");

        return self::$table = (bool) $q->fetchColumn();
    }

    /** Fila del enlace de un artículo (activo o no). */
    public static function find(int $postId): ?array
    {
        if (!self::hasTable()) {
            return null;
        }
        $q = Database::connect()->prepare('SELECT * FROM blog_post_previews WHERE post_id = ?');
        $q->execute([$postId]);

        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public static function isActive(?array $row): bool
    {
        return $row !== null && empty($row['revoked_at']) && self::validUntil($row) > time();
    }

    /** Momento en que deja de funcionar: la caducidad firmada o, si se prorrogó, la prórroga. */
    public static function validUntil(array $row): int
    {
        return max((int) $row['expires_at'], (int) ($row['extended_until'] ?? 0));
    }

    /**
     * Alarga la validez de un enlace (también si ya caducó) sin cambiar su dirección: expires_at forma parte de
     * la firma y no se toca. No revive un enlace desactivado ni el de un artículo que ya no es borrador.
     */
    public static function extend(int $postId, int $until): bool
    {
        $q = Database::connect()->prepare("UPDATE blog_post_previews SET extended_until = ? WHERE post_id = ? AND revoked_at IS NULL AND EXISTS (SELECT 1 FROM blog_posts p WHERE p.id = blog_post_previews.post_id AND p.deleted_at IS NULL AND p.status IN ('draft', 'pending'))");
        $q->execute([$until, $postId]);

        return $q->rowCount() === 1;
    }

    /** Crea el enlace del artículo o lo renueva (el anterior deja de funcionar). */
    public static function issue(int $postId, int $days, ?int $actorId, ?string $actorType): array
    {
        if (self::unavailableReason() !== null) {
            throw new \RuntimeException('Preview links are not available');
        }
        if (!in_array($days, self::DAYS, true)) {
            throw new \InvalidArgumentException('Invalid expiry');
        }
        $db = Database::connect();
        $q = $db->prepare('SELECT tenant_id, status, deleted_at FROM blog_posts WHERE id = ?');
        $q->execute([$postId]);
        $post = $q->fetch(PDO::FETCH_ASSOC);
        if (!$post || $post['deleted_at'] !== null || !in_array($post['status'], self::STATUSES, true)) {
            throw new \InvalidArgumentException('The article is not a draft');
        }
        // Un enlace nuevo no hereda la prórroga del anterior
        if (!empty(self::find($postId)['extended_until'])) {
            $db->prepare('UPDATE blog_post_previews SET extended_until = NULL WHERE post_id = ?')->execute([$postId]);
        }
        $values = [
            $post['tenant_id'] === null ? null : (int) $post['tenant_id'],
            bin2hex(random_bytes(16)),
            bin2hex(random_bytes(32)),
            time() + $days * 86400,
            $actorId,
            $actorType,
            date('Y-m-d H:i:s'),
        ];
        $update = $db->prepare('UPDATE blog_post_previews SET tenant_id = ?, public_id = ?, nonce = ?, expires_at = ?, created_by = ?, created_by_type = ?, created_at = ?, revoked_at = NULL, revoked_reason = NULL, last_seen_at = NULL, views = 0 WHERE post_id = ?');
        $update->execute([...$values, $postId]);
        if ($update->rowCount() === 0) {
            $db->prepare('INSERT INTO blog_post_previews (tenant_id, public_id, nonce, expires_at, created_by, created_by_type, created_at, post_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([...$values, $postId]);
        }

        return (array) self::find($postId);
    }

    public static function revoke(int $postId, string $reason = 'manual'): void
    {
        if (!self::hasTable()) {
            return;
        }
        Database::connect()->prepare('UPDATE blog_post_previews SET revoked_at = ?, revoked_reason = ? WHERE post_id = ? AND revoked_at IS NULL')
            ->execute([date('Y-m-d H:i:s'), $reason, $postId]);
    }

    /**
     * Tras guardar un artículo: al publicarlo o enviarlo a la papelera el enlace queda desactivado y no revive
     * si después vuelve a borrador. Nunca interrumpe el guardado.
     */
    public static function statusChanged(int $postId, ?string $status): void
    {
        if ($status === null || in_array($status, self::STATUSES, true)) {
            return;
        }
        try {
            self::revoke($postId, $status === 'published' ? 'published' : 'trash');
        } catch (\Throwable $e) {
            error_log('BlogPreview: ' . get_class($e));
        }
    }

    public static function token(array $row): string
    {
        $key = self::key();
        if ($key === null) {
            throw new \RuntimeException('Preview links are not available');
        }
        $data = implode('|', [(int) ($row['tenant_id'] ?? 0), (int) $row['post_id'], $row['public_id'], $row['nonce'], (int) $row['expires_at']]);

        return $row['public_id'] . hash_hmac('sha256', $data, $key);
    }

    /**
     * Artículo al que da acceso un token en el sitio indicado, o null sin distinguir el motivo.
     * @return array{post: array, published: bool}|null
     */
    public static function resolve(string $token, ?int $tenantId): ?array
    {
        if (preg_match('/^[a-f0-9]{96}$/D', $token) !== 1 || self::unavailableReason() !== null) {
            return null;
        }
        $db = Database::connect();
        $q = $db->prepare('SELECT * FROM blog_post_previews WHERE public_id = ?');
        $q->execute([substr($token, 0, 32)]);
        $row = $q->fetch(PDO::FETCH_ASSOC);
        if (!$row || !hash_equals(self::token($row), $token)) {
            return null;
        }
        /* Caducado: ya no enseña borradores, pero si el artículo se publicó sigue llevando a él (2026-12-22):
           el artículo ya es público y así ningún enlace que se haya mandado acaba en un error */
        $expired = self::validUntil($row) <= time();
        $q = $db->prepare('SELECT * FROM blog_posts WHERE id = ? AND deleted_at IS NULL');
        $q->execute([(int) $row['post_id']]);
        $post = $q->fetch(PDO::FETCH_ASSOC);
        if (!$post
            || (int) ($post['tenant_id'] ?? 0) !== (int) ($row['tenant_id'] ?? 0)
            || (int) ($post['tenant_id'] ?? 0) !== (int) ($tenantId ?? 0)) {
            return null;
        }
        if ($post['status'] === 'published' && in_array($row['revoked_reason'], [null, 'published'], true)) {
            return ['post' => $post, 'published' => true];
        }
        if ($expired || !empty($row['revoked_at']) || !in_array($post['status'], self::STATUSES, true)) {
            return null;
        }

        return ['post' => $post, 'published' => false];
    }

    /** Última apertura y número de aperturas (única huella que deja una vista previa). */
    public static function touch(int $postId): void
    {
        Database::connect()->prepare('UPDATE blog_post_previews SET last_seen_at = ?, views = views + 1 WHERE post_id = ?')
            ->execute([date('Y-m-d H:i:s'), $postId]);
    }

    public static function path(string $token, ?string $locale = null): string
    {
        return '/preview/' . $token . ($locale !== null ? '/' . $locale : '');
    }

    /** ¿La ruta pedida es una vista previa? (fuera de caché, analítica y redirecciones de idioma) */
    public static function isPreviewPath(string $path): bool
    {
        return str_starts_with($path, '/preview/');
    }

    /** Idiomas del artículo para un sitio cualquiera (el panel del superadmin no corre en el dominio del tenant). */
    public static function locales(array $post): array
    {
        $db = Database::connect();
        $base = (string) ($post['base_locale'] ?: 'es');
        $q = $db->prepare('SELECT locale FROM blog_post_translations WHERE post_id = ? ORDER BY id');
        $q->execute([(int) $post['id']]);

        return array_values(array_unique([$base, ...array_filter($q->fetchAll(PDO::FETCH_COLUMN), fn ($l) => preg_match('/^[a-z]{2}$/D', (string) $l) === 1)]));
    }

    /** Dominio público del sitio del artículo. */
    public static function host(?int $tenantId): string
    {
        if ($tenantId) {
            $q = Database::connect()->prepare('SELECT domain FROM tenants WHERE id = ?');
            $q->execute([$tenantId]);
            $domain = (string) $q->fetchColumn();
            if ($domain !== '') {
                return $domain;
            }
        }

        return (string) (parse_url((string) Env::get('APP_URL', ''), PHP_URL_HOST) ?: ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    }
}
