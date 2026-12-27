<?php

namespace Screenart\Musedock\Services;

use Screenart\Musedock\Database;

/**
 * Posición de la imagen destacada en las tarjetas.
 *
 * Cada entrada puede guardar un punto focal («X% Y%») en blog_posts.featured_image_position.
 * En lugar de tocar cada plantilla de cada tema, se aplica al HTML final: a las <img> cuya
 * src es la imagen destacada de esa entrada se les añade object-position, y a los fondos
 * background-image con esa URL, background-position. Sin punto guardado no cambia nada.
 */
class CardImagePosition
{
    /** @var array<string, array<string,string>> mapa por tenant: clave de imagen => "X% Y%" */
    private static array $maps = [];

    /** Normaliza un valor del formulario. Devuelve null si no es válido («50% 50%» = centrada a propósito). */
    public static function sanitize($value): ?string
    {
        if (!is_string($value)) return null;
        if (!preg_match('/^\s*(\d{1,3}(?:\.\d+)?)%\s+(\d{1,3}(?:\.\d+)?)%\s*$/', $value, $m)) return null;
        $x = max(0, min(100, (int) round((float) $m[1])));
        $y = max(0, min(100, (int) round((float) $m[2])));
        return "{$x}% {$y}%";
    }

    /**
     * Posición que se aplica a una entrada: la elegida a mano o, si no hay, la automática
     * (Services\CardAutoFocus) siempre que sea de la portada actual. Null = centrada.
     */
    public static function effective($row): ?string
    {
        $row = (array) $row;
        $manual = self::sanitize($row['featured_image_position'] ?? null);
        if ($manual) return $manual;
        $auto = $row['featured_image_autofocus'] ?? null;
        if ($auto && $auto !== 'none' && ($row['featured_image_autofocus_src'] ?? null) === ($row['featured_image'] ?? null)) {
            return self::sanitize($auto);
        }
        return null;
    }

    /** Clave estable de una URL de imagen: el identificador de /media/p/… o la ruta sin dominio ni query. */
    public static function key(string $url): string
    {
        $url = html_entity_decode(trim($url), ENT_QUOTES);
        if (preg_match('~/media/p/([^/?#"\']+)~', $url, $m)) return 'm:' . rawurldecode($m[1]);
        $path = parse_url($url, PHP_URL_PATH) ?: $url;
        return 'p:' . $path;
    }

    private static function map(?int $tenantId): array
    {
        $k = (string) ($tenantId ?? 'main');
        if (isset(self::$maps[$k])) return self::$maps[$k];
        $map = [];
        try {
            $pdo = Database::connect();
            $where = ' AND featured_image IS NOT NULL AND deleted_at IS NULL AND ' . ($tenantId ? 'tenant_id = ?' : 'tenant_id IS NULL');
            $args = $tenantId ? [$tenantId] : [];
            try {
                // Con encuadre automático (migración 2026_12_27_100000).
                $st = $pdo->prepare("SELECT featured_image, featured_image_position, featured_image_autofocus, featured_image_autofocus_src FROM blog_posts
                    WHERE (featured_image_position IS NOT NULL OR (featured_image_autofocus IS NOT NULL AND featured_image_autofocus <> 'none'))" . $where);
                $st->execute($args);
            } catch (\Throwable $e) {
                $st = $pdo->prepare('SELECT featured_image, featured_image_position FROM blog_posts WHERE featured_image_position IS NOT NULL' . $where);
                $st->execute($args);
            }
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $pos = self::effective($r);
                if ($pos && $r['featured_image'] !== '') $map[self::key($r['featured_image'])] = $pos;
            }
        } catch (\Throwable $e) {
            // Sin la columna (migración pendiente) o sin BD: no se toca el HTML.
            $map = [];
        }
        return self::$maps[$k] = $map;
    }

    /** Aplica las posiciones guardadas al HTML de una página del tema. */
    public static function apply(string $html, ?int $tenantId): string
    {
        if ($html === '' || stripos($html, '<img') === false && stripos($html, 'background-image') === false) return $html;
        $map = self::map($tenantId);
        if (!$map) return $html;

        // <img ... src="…">
        $html = preg_replace_callback('~<img\b[^>]*>~i', function ($m) use ($map) {
            $tag = $m[0];
            if (!preg_match('~\ssrc\s*=\s*("|\')(.*?)\1~is', $tag, $s)) return $tag;
            $pos = $map[self::key($s[2])] ?? null;
            if (!$pos || stripos($tag, 'object-position') !== false) return $tag;
            if (preg_match('~\sstyle\s*=\s*("|\')(.*?)\1~is', $tag, $st)) {
                $style = rtrim(trim($st[2]), ';');
                return str_replace($st[0], ' style=' . $st[1] . ($style !== '' ? $style . ';' : '') . 'object-position:' . $pos . $st[1], $tag);
            }
            return preg_replace('~^<img\b~i', '<img style="object-position:' . $pos . '"', $tag, 1);
        }, $html) ?? $html;

        // style="… background-image:url(…) …"
        $html = preg_replace_callback('~\sstyle\s*=\s*(?:"([^"]*)"|\'([^\']*)\')~i', function ($m) use ($map) {
            $q = isset($m[2]) && $m[2] !== '' && ($m[1] ?? '') === '' ? "'" : '"';
            $style = $q === '"' ? $m[1] : $m[2];
            if (stripos($style, 'url(') === false || stripos($style, 'background-position') !== false) return $m[0];
            if (!preg_match('~background(?:-image)?\s*:[^;]*url\(\s*(?:&quot;|[\'"])?([^\'")&]+)~i', $style, $u)) return $m[0];
            $pos = $map[self::key($u[1])] ?? null;
            if (!$pos) return $m[0];
            return ' style=' . $q . rtrim(trim($style), ';') . ';background-position:' . $pos . $q;
        }, $html) ?? $html;

        return $html;
    }
}
