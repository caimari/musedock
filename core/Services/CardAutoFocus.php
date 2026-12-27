<?php

namespace Screenart\Musedock\Services;

use Screenart\Musedock\Database;

/**
 * Encuadre automático de las tarjetas.
 *
 * Cuando una entrada estrena imagen destacada, busca las caras (FaceFocus) y guarda un punto
 * focal en blog_posts.featured_image_autofocus: la cabeza entera con un poco de aire encima
 * (unos 14 % del alto de la tarjeta) en una tarjeta 3:2. Sin caras claras (conciertos, grupos
 * pequeños, paisajes) guarda «none» y la tarjeta sigue centrada.
 *
 * El punto elegido a mano (featured_image_position) manda siempre; el automático solo se usa
 * cuando no hay uno manual. featured_image_autofocus_src recuerda qué imagen se analizó: si la
 * portada cambia, se vuelve a calcular. Lo procesa cli/cron-card-autofocus.php cada minuto.
 */
class CardAutoFocus
{
    /** Proporción de referencia de las tarjetas (ancho/alto). */
    private const CARD_RATIO = 1.5;
    /** Aire sobre la cabeza, en fracción del alto visible. */
    private const HEAD_AIR = 0.14;
    /** La coronilla queda, de media, un cuarto de la caja por encima de la caja de la cara. */
    private const CROWN = 0.25;
    private const MAX_BYTES = 25 * 1024 * 1024;

    public static function available(): bool
    {
        try {
            $pdo = Database::connect();
            if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql') {
                $st = $pdo->query("SELECT 1 FROM information_schema.columns WHERE table_name = 'blog_posts' AND column_name = 'featured_image_autofocus_src'");
            } else {
                $st = $pdo->query("SHOW COLUMNS FROM blog_posts LIKE 'featured_image_autofocus_src'");
            }
            return (bool) $st->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Punto focal para una imagen GD, o null si no hay una cara clara.
     * @return array{pos: ?string, faces: array}
     */
    public static function analyze(\GdImage $img): array
    {
        $faces = FaceFocus::detect($img);
        return ['pos' => self::position($faces, imagesx($img), imagesy($img)), 'faces' => $faces];
    }

    /** Calcula «X% Y%» a partir de las caras (en fracciones de la imagen). */
    public static function position(array $faces, int $w, int $h): ?string
    {
        $faces = array_values(array_filter($faces, fn($f) => $f['n'] >= 4));
        if (!$faces || $w <= 0 || $h <= 0) return null;
        $big = $faces[0];
        // Caras de tamaño parecido a la mayor (una pareja, un dúo); las pequeñas del fondo no cuentan.
        $group = array_filter($faces, fn($f) => $f['w'] >= 0.6 * $big['w']);
        $top = min(array_map(fn($f) => $f['y'], $group));
        $bottom = max(array_map(fn($f) => $f['y'] + $f['h'], $group));
        $left = min(array_map(fn($f) => $f['x'], $group));
        $right = max(array_map(fn($f) => $f['x'] + $f['w'], $group));

        $ratio = $w / $h;
        $x = 50; $y = 50;
        if ($ratio < self::CARD_RATIO - 0.01) {
            // Más alta que la tarjeta: se elige qué franja horizontal se ve.
            $f = $ratio / self::CARD_RATIO;            // fracción del alto que cabe
            if ($big['h'] / $f >= 0.25) {
                // Retrato: la coronilla con un poco de aire encima.
                $crown = $top - self::CROWN * $big['h'];
                $wantTop = $crown - self::HEAD_AIR * $f;
            } else {
                // Caras pequeñas (cuerpo entero, grupo): los ojos hacia el tercio superior.
                $eyes = $top + 0.4 * $big['h'];
                $wantTop = $eyes - 0.38 * $f;
            }
            // Si así se perdiera la barbilla, se baja lo justo.
            $wantTop = max($wantTop, $bottom + 0.05 * $big['h'] - $f);
            $y = (int) round(max(0, min(1, $wantTop / (1 - $f))) * 100);
        } elseif ($ratio > self::CARD_RATIO + 0.01) {
            // Más ancha: se centra el grupo de caras en horizontal.
            $f = self::CARD_RATIO / $ratio;
            $cx = ($left + $right) / 2;
            $x = (int) round(max(0, min(1, ($cx - $f / 2) / (1 - $f))) * 100);
        } else {
            return null;
        }
        return "{$x}% {$y}%";
    }

    /** Abre la imagen de una URL de imagen destacada (biblioteca de medios, ruta pública o URL externa). */
    public static function load(string $url): ?\GdImage
    {
        $bytes = self::bytes($url);
        if ($bytes === null || $bytes === '') return null;
        $img = @imagecreatefromstring($bytes);
        return $img instanceof \GdImage ? $img : null;
    }

    private static function bytes(string $url): ?string
    {
        $url = trim(html_entity_decode($url, ENT_QUOTES));
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 2);

        if (preg_match('~/media/p/(?:[^/?#]*/)*?[^/?#]*?-([A-Za-z0-9]{16,64})(?:/[A-Za-z0-9]+|\.[A-Za-z0-9]+)?(?:[?#].*)?$~', $url, $m)) {
            $st = Database::connect()->prepare('SELECT disk, path FROM media WHERE public_token = ? LIMIT 1');
            $st->execute([$m[1]]);
            $row = $st->fetch(\PDO::FETCH_ASSOC);
            if (!$row) return null;
            if ($row['disk'] === 'media') return self::localFile($root . '/storage/app/media', $row['path']);
            if ($row['disk'] === 'local') return self::localFile($root . '/public/assets/uploads', $row['path']);
            if (in_array($row['disk'], ['r2', 's3'], true) && class_exists('\\MediaManager\\Models\\Media')) {
                $media = \MediaManager\Models\Media::findByToken($m[1]);
                return $media ? self::fetch($media->getPublicUrl(false)) : null;
            }
            return null;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return self::localFile($root . '/public', parse_url($url, PHP_URL_PATH) ?: '');
        }
        return self::fetch($url);
    }

    private static function localFile(string $base, string $rel): ?string
    {
        $base = realpath($base);
        $file = $base ? realpath($base . '/' . ltrim(rawurldecode($rel), '/')) : false;
        if (!$file || !str_starts_with($file, $base . '/') || !is_file($file) || filesize($file) > self::MAX_BYTES) return null;
        return file_get_contents($file) ?: null;
    }

    /** Descarga una imagen pública (http/https, sin direcciones internas). */
    private static function fetch(string $url): ?string
    {
        $p = parse_url($url);
        if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) return null;
        $ip = gethostbyname($p['host']);
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
        $ch = curl_init($url);
        $buf = '';
        curl_setopt_array($ch, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 3,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => 'MuseDock-CardAutoFocus/1.0',
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$buf) {
                $buf .= $chunk;
                return strlen($buf) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return ($code >= 200 && $code < 300 && $buf !== '') ? $buf : null;
    }

    /**
     * Procesa las entradas con portada nueva o cambiada.
     * @return array{done:int, found:int, tenants:int[]}
     */
    public static function run(int $limit = 20, int $maxSeconds = 50, bool $verbose = false): array
    {
        $pdo = Database::connect();
        $st = $pdo->prepare("SELECT id, tenant_id, featured_image, featured_image_position
            FROM blog_posts
            WHERE featured_image IS NOT NULL AND featured_image <> '' AND deleted_at IS NULL
              AND (featured_image_autofocus_src IS NULL OR featured_image_autofocus_src <> featured_image)
            ORDER BY updated_at DESC
            LIMIT " . max(1, $limit));
        $st->execute();
        $rows = $st->fetchAll(\PDO::FETCH_ASSOC);

        $upd = $pdo->prepare('UPDATE blog_posts SET featured_image_autofocus = ?, featured_image_autofocus_src = ? WHERE id = ? AND featured_image = ?');
        $start = microtime(true);
        $done = 0; $found = 0; $tenants = [];
        foreach ($rows as $r) {
            if (microtime(true) - $start > $maxSeconds) break;
            $pos = null;
            try {
                $img = self::load($r['featured_image']);
                if ($img) {
                    $pos = self::analyze($img)['pos'];
                    imagedestroy($img);
                }
            } catch (\Throwable $e) {
                $pos = null;
            }
            $upd->execute([$pos ?? 'none', $r['featured_image'], $r['id'], $r['featured_image']]);
            $done++;
            if ($pos) {
                $found++;
                // Solo cambia lo que se ve si no hay un encuadre puesto a mano.
                if ($r['featured_image_position'] === null || $r['featured_image_position'] === '') {
                    $tenants[$r['tenant_id'] === null ? 'main' : (int) $r['tenant_id']] = true;
                }
            }
            if ($verbose) echo "  #{$r['id']} (tenant {$r['tenant_id']}): " . ($pos ?? 'sin cara') . "\n";
        }
        $tenants = array_keys($tenants);
        if ($tenants && class_exists('\\Screenart\\Musedock\\Cache\\HtmlCache')) {
            foreach ($tenants as $t) {
                // purgeSite: solo esa web (purge(null) vaciaría todas).
                try { \Screenart\Musedock\Cache\HtmlCache::purgeSite($t === 'main' ? null : (int) $t); } catch (\Throwable $e) {}
            }
        }
        return ['done' => $done, 'found' => $found, 'tenants' => $tenants];
    }
}
