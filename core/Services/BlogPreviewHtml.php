<?php

namespace Screenart\Musedock\Services;

/**
 * Convierte el HTML normal de un artículo en vista previa privada. Se hace sobre la página ya pintada para
 * que valga con cualquier tema y cabecera: sin canonical, hreflang, datos estructurados ni medición, con
 * noindex, enlaces de idioma a la propia vista previa y la franja de aviso.
 */
final class BlogPreviewHtml
{
    private const NOTICE = [
        'es' => 'Vista previa privada. Este artículo todavía no está publicado.',
        'en' => 'Private preview. This article has not been published yet.',
        'ca' => 'Vista prèvia privada. Aquest article encara no està publicat.',
        'fr' => 'Aperçu privé. Cet article n’est pas encore publié.',
        'it' => 'Anteprima privata. Questo articolo non è ancora pubblicato.',
        'pt' => 'Pré-visualização privada. Este artigo ainda não foi publicado.',
        'de' => 'Private Vorschau. Dieser Artikel ist noch nicht veröffentlicht.',
        'el' => 'Ιδιωτική προεπισκόπηση. Αυτό το άρθρο δεν έχει δημοσιευτεί ακόμη.',
    ];

    /** Scripts de medición y publicidad (dirección o código en línea). */
    private const TRACKERS = '#googletagmanager\.com|google-analytics\.com|googlesyndication\.com|doubleclick\.net|connect\.facebook\.net|clarity\.ms|hotjar\.com|matomo\.|plausible\.io|analytics\.tiktok\.com|snap\.licdn\.com|/js/analytics\.js|\bgtag\s*\(|\bfbq\s*\(|\b_paq\b|\bttq\.|adsbygoogle#i';

    /**
     * @param array<string,string> $previewPaths idioma => ruta de la vista previa
     * @param array<string,string> $publicPaths  idioma => ruta pública que tendrá el artículo
     */
    public static function transform(string $html, string $locale, array $previewPaths, array $publicPaths, string $host): string
    {
        $html = self::clean($html);

        // Enlaces a la dirección pública del borrador (todavía da 404) → la vista previa en ese idioma
        foreach ($publicPaths as $code => $path) {
            $target = $previewPaths[$code] ?? null;
            if ($target === null || $path === '' || $path === '/') {
                continue;
            }
            $pattern = '#(\shref=)(["\'])(?:https?://' . preg_quote($host, '#') . ')?' . preg_quote(htmlspecialchars($path, ENT_QUOTES, 'UTF-8'), '#') . '/?(?:\?lang=[a-z]{2})?\2#i';
            $html = self::replace($pattern, '$1$2' . $target . '$2', $html);
        }
        // Selectores de idioma del tema: href="?lang=xx"
        foreach ($previewPaths as $code => $target) {
            $html = self::replace('#(\shref=)(["\'])\?lang=' . preg_quote($code, '#') . '\2#', '$1$2' . $target . '$2', $html);
        }

        $notice = htmlspecialchars(self::NOTICE[$locale] ?? self::NOTICE['en'], ENT_QUOTES, 'UTF-8');
        $band = '<div role="status" class="md-preview-notice" style="position:relative;z-index:2147483000;background:#1f2937;color:#fff;font:500 14px/1.4 system-ui,-apple-system,Segoe UI,sans-serif;text-align:center;padding:8px 16px">' . $notice . '</div>';
        $count = 0;
        $withBand = preg_replace_callback('#<body\b[^>]*>#i', static fn (array $m): string => $m[0] . $band, $html, 1, $count);

        return $count === 1 && $withBand !== null ? $withBand : $band . $html;
    }

    /** Quita todo lo que mide o anuncia la página a buscadores (también se usa en el 404 de un enlace no válido). */
    public static function clean(string $html): string
    {
        $html = self::replace('#<link\b(?=[^>]*\brel=["\']?canonical\b)[^>]*>\s*#i', '', $html);
        $html = self::replace('#<link\b(?=[^>]*\brel=["\']?alternate\b)(?=[^>]*\bhreflang=)[^>]*>\s*#i', '', $html);
        $html = self::replace('#<meta\b(?=[^>]*\bproperty=["\']?og:(?:url|locale)\b)[^>]*>\s*#i', '', $html);
        $html = self::replace('#<meta\b(?=[^>]*\bname=["\']?(?:robots|googlebot)\b)[^>]*>\s*#i', '', $html);
        $html = self::replace('#<script\b(?=[^>]*\btype=["\']?application/ld\+json\b)[^>]*>.*?</script>\s*#is', '', $html);
        $scripts = preg_replace_callback('#<script\b[^>]*>.*?</script>\s*#is', static fn (array $m): string => preg_match(self::TRACKERS, $m[0]) === 1 ? '' : $m[0], $html);
        $html = $scripts ?? $html;
        $noscripts = preg_replace_callback('#<noscript\b[^>]*>.*?</noscript>\s*#is', static fn (array $m): string => preg_match('#googletagmanager|facebook\.com/tr|matomo|clarity|hotjar#i', $m[0]) === 1 ? '' : $m[0], $html);
        $html = $noscripts ?? $html;
        // El servidor web fija su propia cabecera Referrer-Policy: la etiqueta manda en la página y evita que el
        // token llegue como procedencia (YouTube y Vimeo siguen recibiendo el origen)
        $robots = '<meta name="robots" content="noindex,nofollow,noarchive">' . "\n    " . '<meta name="referrer" content="strict-origin">';
        $count = 0;
        $withRobots = preg_replace_callback('#<head\b[^>]*>#i', static fn (array $m): string => $m[0] . "\n    " . $robots, $html, 1, $count);

        return $count === 1 && $withRobots !== null ? $withRobots : $html;
    }

    private static function replace(string $pattern, string $replacement, string $html): string
    {
        return preg_replace($pattern, $replacement, $html) ?? $html;
    }
}
