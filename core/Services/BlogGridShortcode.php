<?php

namespace Screenart\Musedock\Services;

use Screenart\Musedock\Database;

/**
 * Shortcode [blog_grid per_page="6" offset="0"]: rejilla de los últimos artículos del sitio con foto redonda
 * (mismo aspecto que las tarjetas del diseño «fashion» del blog) y paginador propio (?pagina=N).
 *
 * Pensado para portadas que son una página fija: deja la página como está y añade debajo los
 * artículos nuevos. Respeta el idioma de la visita: en /es/… solo salen los artículos que existen
 * en castellano (originales o traducidos), con su título, entradilla y ruta en ese idioma.
 */
class BlogGridShortcode
{
    public static function process($content): string
    {
        $content = (string) $content;
        if (stripos($content, '[blog_grid') === false) {
            return $content;
        }

        return (string) preg_replace_callback('/\[blog_grid([^\]]*)\]/i', function ($m) {
            $per = 6;
            if (preg_match('/per_page\s*=\s*["\']?(\d{1,2})["\']?/i', $m[1], $p)) {
                $per = max(1, min(24, (int) $p[1]));
            }
            // offset="1": salta los primeros (p. ej. el que ya enseña [blog_lead] encima)
            $skip = preg_match('/offset\s*=\s*["\']?(\d{1,2})["\']?/i', $m[1], $o) ? min(24, (int) $o[1]) : 0;
            return self::render($per, $skip);
        }, $content);
    }

    private static function e($v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    }

    private static function render(int $per, int $skip = 0): string
    {
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        if (!$tenantId) {
            return '';
        }
        $lang = function_exists('detectLanguage') ? (string) detectLanguage() : '';
        $default = function_exists('site_default_language') ? (string) site_default_language() : $lang;
        $page = max(1, (int) ($_GET['pagina'] ?? 1));

        try {
            $pdo = Database::connect();
            // Disponible en el idioma de la visita: escrito en él o con traducción a él
            $where = "p.tenant_id = ? AND p.status = 'published' AND p.deleted_at IS NULL
                      AND (p.visibility = 'public' OR p.visibility IS NULL)
                      AND COALESCE(p.post_type, 'post') = 'post' AND p.published_at <= NOW()
                      AND (COALESCE(NULLIF(p.base_locale, ''), ?) = ? OR t.id IS NOT NULL)";
            $params = [$lang, $tenantId, $default, $lang];

            $c = $pdo->prepare("SELECT COUNT(*) FROM blog_posts p LEFT JOIN blog_post_translations t ON t.post_id = p.id AND t.locale = ? WHERE {$where}");
            $c->execute($params);
            $total = max(0, (int) $c->fetchColumn() - $skip);
            if ($total === 0) {
                return '';
            }
            $pages = (int) ceil($total / $per);
            $page = min($page, $pages);

            $q = $pdo->prepare("SELECT p.id, p.tenant_id, p.slug, p.base_locale, p.title, p.excerpt, p.content, p.featured_image,
                                       p.hide_featured_image, p.published_at, t.title AS tr_title, t.excerpt AS tr_excerpt, t.content AS tr_content
                                  FROM blog_posts p
                                  LEFT JOIN blog_post_translations t ON t.post_id = p.id AND t.locale = ?
                                 WHERE {$where}
                                 ORDER BY p.published_at DESC, p.id DESC
                                 LIMIT " . (int) $per . ' OFFSET ' . (int) ($skip + ($page - 1) * $per));
            $q->execute($params);
            $posts = $q->fetchAll(\PDO::FETCH_OBJ);
        } catch (\Throwable $e) {
            error_log('blog_grid: ' . $e->getMessage());
            return '';
        }

        $paths = LanguageUrl::postPathsBatch($posts);
        $readMore = function_exists('__') ? __('blog.read_more') : 'Read more';
        if (!is_string($readMore) || $readMore === '' || $readMore === 'blog.read_more') {
            $readMore = $lang === 'es' ? 'Leer más' : 'Read more';
        }

        $html = '<section class="blog-grid-sc" id="blog-grid"><div class="row">';
        foreach ($posts as $p) {
            $base = (string) ($p->base_locale ?: $default);
            $tr = $lang !== $base && !empty($p->tr_title);
            $title = $tr ? $p->tr_title : $p->title;
            $excerpt = $tr ? ($p->tr_excerpt ?: strip_tags((string) $p->tr_content)) : ($p->excerpt ?: strip_tags((string) $p->content));
            $excerpt = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode((string) $excerpt, ENT_QUOTES, 'UTF-8')));
            if (mb_strlen($excerpt) > 150) {
                $excerpt = mb_substr($excerpt, 0, 150) . '…';
            }
            $own = $paths[(int) $p->id] ?? [];
            $url = $own[$lang] ?? ($own[$base] ?? blog_url($p->slug));

            if ($p->featured_image && !$p->hide_featured_image) {
                $img = (str_starts_with($p->featured_image, '/') || str_starts_with($p->featured_image, 'http')) ? $p->featured_image : asset($p->featured_image);
            } else {
                $img = '/assets/themes/default/img/blog-default.svg';
            }
            $img = function_exists('media_thumb_url') ? media_thumb_url($img, 'medium') : $img;
            $date = $p->published_at ? date('d/m/Y', strtotime((string) $p->published_at)) : '';

            $html .= '<div class="col-md-6 col-lg-4 mb-5"><article class="fashion-card text-center">'
                . '<a href="' . self::e($url) . '" class="fashion-circle-link mb-3"><div class="fashion-circle fashion-circle-sm"><img src="' . self::e($img) . '" alt="' . self::e($title) . '" loading="lazy"></div></a>'
                . ($date !== '' ? '<div class="post-meta mb-2 text-muted small"><span><i class="far fa-calendar"></i> ' . self::e($date) . '</span></div>' : '')
                . '<h3 class="fashion-card-title mb-2"><a href="' . self::e($url) . '" class="text-decoration-none">' . self::e($title) . '</a></h3>'
                . ($excerpt !== '' ? '<p class="fashion-card-excerpt text-muted mb-3">' . self::e($excerpt) . '</p>' : '')
                . '<a href="' . self::e($url) . '" class="btn-read-more">' . self::e($readMore) . '</a>'
                . '</article></div>';
        }
        $html .= '</div>';

        if ($pages > 1) {
            $link = function (int $n) {
                $qs = $_GET;
                unset($qs['pagina']);
                if ($n > 1) {
                    $qs['pagina'] = $n;
                }
                return '?' . http_build_query($qs) . '#blog-grid';
            };
            $prevL = $lang === 'es' ? 'Anterior' : 'Previous';
            $nextL = $lang === 'es' ? 'Siguiente' : 'Next';
            $html .= '<nav class="blog-grid-pager" aria-label="' . self::e($lang === 'es' ? 'Páginas' : 'Pages') . '">';
            $html .= $page > 1 ? '<a href="' . self::e($link($page - 1)) . '" aria-label="' . self::e($prevL) . '">‹</a>' : '<span class="is-off">‹</span>';
            for ($i = 1; $i <= $pages; $i++) {
                if ($pages > 7 && $i !== 1 && $i !== $pages && abs($i - $page) > 1) {
                    if (!str_ends_with($html, '<span class="gap">…</span>')) {
                        $html .= '<span class="gap">…</span>';
                    }
                    continue;
                }
                $html .= $i === $page ? '<span class="is-on" aria-current="page">' . $i . '</span>' : '<a href="' . self::e($link($i)) . '">' . $i . '</a>';
            }
            $html .= $page < $pages ? '<a href="' . self::e($link($page + 1)) . '" aria-label="' . self::e($nextL) . '">›</a>' : '<span class="is-off">›</span>';
            $html .= '</nav><p class="blog-grid-count">' . self::e(($lang === 'es' ? 'Página ' : 'Page ') . $page . ($lang === 'es' ? ' de ' : ' of ') . $pages) . '</p>';
        }

        return self::css() . $html . '</section>';
    }

    /** Estilos de las tarjetas «fashion» (las mismas reglas del diseño del blog) y del paginador. */
    private static function css(): string
    {
        return '<style>'
            . '.blog-grid-sc{margin-top:3rem}'
            . '.blog-grid-sc .fashion-circle-link{display:inline-block;text-decoration:none}'
            . '.blog-grid-sc .fashion-circle{border-radius:50%;overflow:hidden;margin:0 auto;border:3px solid #fff;box-shadow:0 0 0 1px rgba(0,0,0,.08);transition:box-shadow .3s}'
            . '.blog-grid-sc .fashion-circle-sm{width:200px;height:200px}'
            . '.blog-grid-sc .fashion-circle img{width:100%!important;height:100%!important;object-fit:cover;transition:transform .5s;display:block}'
            . '.blog-grid-sc .fashion-circle-link:hover .fashion-circle{box-shadow:0 0 0 2px rgba(0,0,0,.18)}'
            . '.blog-grid-sc .fashion-circle-link:hover .fashion-circle img{transform:scale(1.06)}'
            . '.blog-grid-sc .fashion-card{padding:20px 10px;border-top:1px solid rgba(0,0,0,.08);border-bottom:1px solid rgba(0,0,0,.08);height:100%}'
            . 'html body .blog-grid-sc .fashion-card-title{font-family:Georgia,"Times New Roman",serif!important;font-size:1.35rem!important;font-weight:400!important;line-height:1.3!important;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}'
            . 'html body .blog-grid-sc .fashion-card-title a,html body .blog-grid-sc .fashion-card-title a:visited{color:inherit!important;text-decoration:none!important}'
            . 'html body .blog-grid-sc .fashion-card-title a:hover{opacity:.75}'
            . '.blog-grid-sc .fashion-card-excerpt{font-size:.88rem;line-height:1.6;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden}'
            . '.blog-grid-sc .btn-read-more{display:inline-block;font-size:.75rem;letter-spacing:.08em;text-transform:uppercase;text-decoration:none;color:inherit;border-bottom:1px solid currentColor;padding-bottom:3px}'
            . '.blog-grid-pager{display:flex;justify-content:center;gap:.35rem;margin:1rem 0 .4rem;flex-wrap:wrap}'
            . '.blog-grid-pager a,.blog-grid-pager span{min-width:2.2rem;height:2.2rem;display:inline-flex;align-items:center;justify-content:center;border-radius:4px;text-decoration:none;color:inherit;font-size:.95rem}'
            . '.blog-grid-pager a:hover{background:rgba(0,0,0,.06)}'
            . '.blog-grid-pager .is-on{font-weight:700;border-bottom:2px solid currentColor;border-radius:0}'
            . '.blog-grid-pager .is-off{opacity:.3}'
            . '.blog-grid-count{text-align:center;font-size:.82rem;opacity:.65;margin:0}'
            . '@media(max-width:767.98px){.blog-grid-sc .fashion-circle-sm{width:160px;height:160px}}'
            . '</style>';
    }
}
