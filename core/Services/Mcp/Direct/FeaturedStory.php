<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;
use Screenart\Musedock\Services\BlogHeroService;

/**
 * Historia de portada («Principal del hero») de un sitio por MCP: la misma elección que la casilla del editor
 * (BlogHeroService). Cambia lo que ve todo el público en la portada, así que pide el permiso de publicar y la
 * conexión debe permitir publicar; nunca se aprueba sola.
 * - on=true: el artículo (publicado) pasa a ser la historia de portada; la anterior deja de serlo.
 * - on=false: quita la elección si ese artículo es el actual (la portada vuelve a mostrar la última historia).
 * Devuelve qué historia había antes (previous_post_id) para poder volver atrás.
 */
final class FeaturedStory
{
    public const READ = [];
    public const WRITE = ['set_featured_story'];
    public const MAP = ['set_featured_story' => Policy::POSTS];

    public function __construct(private Content $content) {}

    public static function schema(string $tool): array
    {
        return [
            'post_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Artículo PUBLICADO del sitio.'],
            'on' => ['type' => 'boolean', 'default' => true, 'description' => 'true = ponerlo como historia de portada; false = quitarlo (solo si es el actual).'],
        ];
    }

    public static function required(string $tool): array
    {
        return ['post_id'];
    }

    public static function description(string $tool): string
    {
        return 'Pone (on=true) o quita (on=false) un artículo publicado como historia de portada del sitio, la misma opción que «Principal del hero» del editor. No cambia el artículo ni el orden de los listados. Cambia la portada pública: pide permiso de publicar y siempre la aprueba una persona (o approve_request si la conexión lo permite). apply=false enseña qué historia hay ahora y cuál quedará; el resultado devuelve previous_post_id para volver atrás.';
    }

    public function plan(string $tool, array $r, array $c, array $args): array
    {
        if ($tool !== 'set_featured_story') throw new RuntimeException('Operación no autorizada.');
        $site = $this->content->siteArg($r, $c, $args);
        $post = $this->post($site, (int)($args['post_id'] ?? 0));
        $on = !array_key_exists('on', $args) || !empty($args['on']);
        if ($on && $post['status'] !== 'published') throw new RuntimeException('Solo un artículo publicado puede ser la historia de portada (este está «' . $post['status'] . '»).');
        $current = BlogHeroService::selectedId($site ?: null);
        if (!$on && $current !== (int)$post['id']) throw new RuntimeException('Ese artículo no es la historia de portada actual; no hay nada que quitar.');
        if ($on && $current === (int)$post['id']) throw new RuntimeException('Ese artículo ya es la historia de portada.');
        return ['tool' => $tool, 'site_id' => $site, 'post_id' => (int)$post['id'], 'title' => $post['title'], 'on' => $on,
            'previous_post_id' => $current ?: null, 'previous_title' => $current ? ($this->title($site, $current)) : null,
            'note' => $on ? 'La portada pública mostrará este artículo como historia principal.' : 'La portada volverá a mostrar la última historia publicada.',
            'taxonomy' => [], 'result_status' => 'featured_story_set'];
    }

    public function execute(array $plan, int $actor, ?array $auth = null, array $args = []): array
    {
        if (!$auth || !$this->content->actorActive($auth['resource']['id'], $actor, Policy::POSTS)) throw new RuntimeException('Permiso de publicación revocado.');
        $current = $this->plan('set_featured_story', $auth['resource'], $auth['client'], $args);
        if (!hash_equals(Policy::fingerprint($plan), Policy::fingerprint($current))) throw new RuntimeException('La portada ha cambiado. Solicita un plan nuevo.');
        $site = (int)$plan['site_id'];
        BlogHeroService::save((int)$plan['post_id'], $site ?: null, (bool)$plan['on']);
        try {
            \Screenart\Musedock\Cache\HtmlCache::invalidate('/', $site ?: null);
            \Screenart\Musedock\Cache\HtmlCache::invalidateByTag('blog-list', $site ?: null);
        } catch (\Throwable $e) {
            // la caché se renueva sola; la elección ya está guardada
        }
        return ['status' => 'featured_story_set', 'site_id' => $site, 'post_id' => (int)$plan['post_id'], 'on' => (bool)$plan['on'],
            'previous_post_id' => $plan['previous_post_id'], 'current_post_id' => BlogHeroService::selectedId($site ?: null) ?: null,
            'note' => $plan['previous_post_id'] ? 'Para volver atrás: set_featured_story con post_id=' . $plan['previous_post_id'] . ' y on=true.' : 'Antes no había historia de portada elegida.'];
    }

    private function post(int $site, int $id): array
    {
        $row = $this->content->query('SELECT id,tenant_id,title,status FROM blog_posts WHERE id=? AND deleted_at IS NULL', [$id])[0] ?? null;
        if (!$row || (int)($row['tenant_id'] ?? 0) !== $site) throw new RuntimeException('Artículo no encontrado en este sitio.');
        return $row;
    }

    private function title(int $site, int $id): ?string
    {
        $row = $this->content->query('SELECT title,tenant_id FROM blog_posts WHERE id=?', [$id])[0] ?? null;
        return $row && (int)($row['tenant_id'] ?? 0) === $site ? $row['title'] : null;
    }
}
