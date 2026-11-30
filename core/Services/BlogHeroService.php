<?php
namespace Screenart\Musedock\Services;

use Screenart\Musedock\Database;

/** One primary hero article per site; never changes the ordinary post listing. */
class BlogHeroService
{
    public const KEY = 'blog_hero_primary_post_id';

    public static function selectedId(?int $tenantId): int
    {
        $db = Database::connect();
        $table = $tenantId === null ? 'settings' : 'tenant_settings';
        $sql = 'SELECT value FROM '.$table.' WHERE '.Database::qi('key').' = ?';
        $params = [self::KEY];
        if ($tenantId !== null) { $sql .= ' AND tenant_id = ?'; $params[] = $tenantId; }
        $q = $db->prepare($sql); $q->execute($params);
        return max(0, (int) $q->fetchColumn());
    }

    public static function save(int $postId, ?int $tenantId, bool $selected): void
    {
        $db = Database::connect();
        $scope = $tenantId === null ? 'tenant_id IS NULL' : 'tenant_id = ?';
        $q = $db->prepare('SELECT id FROM blog_posts WHERE id = ? AND '.$scope);
        $q->execute($tenantId === null ? [$postId] : [$postId, $tenantId]);
        if (!$q->fetchColumn()) throw new \InvalidArgumentException('Hero post does not belong to this site');
        $table = $tenantId === null ? 'settings' : 'tenant_settings';
        $key = Database::qi('key');
        if (!$selected) {
            // Unchecking another post must not clear the currently selected primary.
            $sql = 'DELETE FROM '.$table.' WHERE '.$key.' = ? AND value = ?';
            $args = [self::KEY, (string)$postId];
            if ($tenantId !== null) { $sql .= ' AND tenant_id = ?'; $args[] = $tenantId; }
            $q = $db->prepare($sql); $q->execute($args);
            return;
        }
        $columns = $tenantId === null ? $key.', value' : 'tenant_id, '.$key.', value';
        $args = $tenantId === null ? [self::KEY, (string)$postId] : [$tenantId, self::KEY, (string)$postId];
        $sql = 'INSERT INTO '.$table.' ('.$columns.') VALUES ('.implode(',',array_fill(0,count($args),'?')).')';
        if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') $sql .= ' ON DUPLICATE KEY UPDATE value = VALUES(value)';
        else $sql .= ' ON CONFLICT ('.($tenantId === null ? $key : 'tenant_id, '.$key).') DO UPDATE SET value = EXCLUDED.value';
        $q = $db->prepare($sql); $q->execute($args);
    }

    public static function primary(?int $tenantId, ?string $locale = null): ?object
    {
        $id = self::selectedId($tenantId);
        if (!$id) return null;
        $db = Database::connect();
        $scope = $tenantId === null ? 'tenant_id IS NULL' : 'tenant_id = ?';
        $q = $db->prepare("SELECT * FROM blog_posts WHERE id = ? AND $scope AND status = 'published' AND deleted_at IS NULL AND (visibility = 'public' OR visibility IS NULL) AND (post_type = 'post' OR post_type IS NULL) AND (published_at IS NULL OR published_at <= CURRENT_TIMESTAMP)");
        $q->execute($tenantId === null ? [$id] : [$id,$tenantId]);
        $post = $q->fetch(\PDO::FETCH_OBJ);
        if (!$post) return null;
        $base = $post->base_locale ?: (function_exists('site_default_language') ? site_default_language() : 'es');
        if ($locale !== null && $locale !== $base) {
            $q = $db->prepare('SELECT * FROM blog_post_translations WHERE post_id = ? AND locale = ?');
            $q->execute([$id,$locale]); $translation = $q->fetch(\PDO::FETCH_ASSOC);
            if (!$translation || empty($translation['title'])) return null;
            // Translated slugs live in slugs, not blog_post_translations.
            $paths = LanguageUrl::postPaths($post);
            if (empty($paths[$locale])) return null;
            $post->public_url = $paths[$locale];
            foreach (['title','excerpt','content'] as $key) if (isset($translation[$key])) $post->$key = $translation[$key];
        }
        return $post;
    }

    public static function pin(array $posts, ?object $primary, int $limit = 5): array
    {
        if (!$primary) return array_slice($posts,0,$limit);
        $posts = array_values(array_filter($posts,static fn($post) => (int)(is_object($post) ? $post->id : $post['id']) !== (int)$primary->id));
        array_unshift($posts,$primary);
        return array_slice($posts,0,$limit);
    }

    public static function saveFromEditor(int $postId, ?int $tenantId, array $input): void
    {
        // Editors provide this marker. Other clients/imports preserve the existing choice.
        if (isset($input['hero_primary_control'])) self::save($postId,$tenantId,!empty($input['hero_primary']));
    }
}
