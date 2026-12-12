<?php

namespace Screenart\Musedock\Services;

use Screenart\Musedock\Database;

/**
 * Shortcode [blog_lead class="..." copy_class="..." eyebrow_class="..." label_es="..." label_en="..."]: el último artículo publicado del sitio
 * como tarjeta grande (foto de portada + antetítulo + título + entradilla), para portadas que son una
 * página fija. Respeta el idioma de la visita como [blog_grid] y el punto focal de la portada.
 *
 * Genera <div class="{class}"><img …><div class="{copy_class}"><span class="{eyebrow_class}">…</span><h1>…</h1><p>…</p></div></div>;
 * por defecto «blog-lead», «blog-lead-copy» y «blog-lead-eyebrow» (así cada tema reutiliza sus propias clases). La tarjeta entera es un enlace (capa transparente con el título como etiqueta accesible).
 * Para no repetirlo debajo, usa [blog_grid per_page="6" offset="1"].
 */
class BlogLeadShortcode
{
    public static function process($content): string
    {
        $content = (string) $content;
        if (stripos($content, '[blog_lead') === false) {
            return $content;
        }

        return (string) preg_replace_callback('/\[blog_lead([^\]]*)\]/i', function ($m) {
            $attr = [];
            if (preg_match_all('/(\w+)\s*=\s*"([^"]*)"/', $m[1], $all, PREG_SET_ORDER)) {
                foreach ($all as $a) {
                    $attr[strtolower($a[1])] = $a[2];
                }
            }
            return self::render($attr);
        }, $content);
    }

    private static function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    private static function render(array $attr): string
    {
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        if (!$tenantId) {
            return '';
        }
        $lang = function_exists('detectLanguage') ? (string) detectLanguage() : '';
        $default = function_exists('site_default_language') ? (string) site_default_language() : $lang;
        $ok = fn ($v) => is_string($v) && preg_match('/^[a-z][a-z0-9_-]{0,40}$/i', $v);
        $class = $ok($attr['class'] ?? null) ? $attr['class'] : 'blog-lead';
        $copyClass = $ok($attr['copy_class'] ?? null) ? $attr['copy_class'] : $class . '-copy';
        $eyebrowClass = $ok($attr['eyebrow_class'] ?? null) ? $attr['eyebrow_class'] : $class . '-eyebrow';

        try {
            $pdo = Database::connect();
            $q = $pdo->prepare("SELECT p.id, p.tenant_id, p.slug, p.base_locale, p.title, p.excerpt, p.content, p.featured_image,
                                       p.featured_image_position, p.hide_featured_image, p.published_at,
                                       t.title AS tr_title, t.excerpt AS tr_excerpt, t.content AS tr_content
                                  FROM blog_posts p
                                  LEFT JOIN blog_post_translations t ON t.post_id = p.id AND t.locale = ?
                                 WHERE p.tenant_id = ? AND p.status = 'published' AND p.deleted_at IS NULL
                                   AND (p.visibility = 'public' OR p.visibility IS NULL)
                                   AND COALESCE(p.post_type, 'post') = 'post' AND p.published_at <= NOW()
                                   AND p.featured_image IS NOT NULL AND p.featured_image <> '' AND COALESCE(p.hide_featured_image, 0) = 0
                                   AND (COALESCE(NULLIF(p.base_locale, ''), ?) = ? OR t.id IS NOT NULL)
                                 ORDER BY p.published_at DESC, p.id DESC
                                 LIMIT 1");
            $q->execute([$lang, $tenantId, $default, $lang]);
            $p = $q->fetch(\PDO::FETCH_OBJ);
        } catch (\Throwable $e) {
            error_log('blog_lead: ' . $e->getMessage());
            return '';
        }
        if (!$p) {
            return '';
        }

        $base = (string) ($p->base_locale ?: $default);
        $tr = $lang !== $base && !empty($p->tr_title);
        $title = $tr ? $p->tr_title : $p->title;
        $excerpt = $tr ? ($p->tr_excerpt ?: strip_tags((string) $p->tr_content)) : ($p->excerpt ?: strip_tags((string) $p->content));
        $excerpt = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) $excerpt, ENT_QUOTES, 'UTF-8')));
        if (mb_strlen($excerpt) > 220) {
            $excerpt = rtrim(mb_substr($excerpt, 0, 220)) . '…';
        }
        $paths = LanguageUrl::postPathsBatch([$p]);
        $own = $paths[(int) $p->id] ?? [];
        $url = $own[$lang] ?? ($own[$base] ?? blog_url($p->slug));

        $img = (str_starts_with($p->featured_image, '/') || str_starts_with($p->featured_image, 'http')) ? $p->featured_image : asset($p->featured_image);
        $pos = preg_match('/^\d{1,3}% \d{1,3}%$/', (string) $p->featured_image_position) ? $p->featured_image_position : '50% 50%';
        $label = $lang === 'es' ? ($attr['label_es'] ?? 'Lo último') : ($attr['label_en'] ?? 'Latest story');

        return '<div class="' . $class . '" style="position:relative">'
            . '<img src="' . self::e($img) . '" alt="' . self::e($title) . '" style="object-position:' . self::e($pos) . '">'
            . '<div class="' . $copyClass . '">'
            . '<span class="' . $eyebrowClass . '">' . self::e($label) . '</span>'
            . '<h1>' . self::e($title) . '</h1>'
            . ($excerpt !== '' ? '<p>' . self::e($excerpt) . '</p>' : '')
            . '</div>'
            . '<a href="' . self::e($url) . '" aria-label="' . self::e($title) . '" style="position:absolute;inset:0;z-index:1"></a>'
            . '</div>';
    }
}
