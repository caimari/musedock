<?php

namespace Modules\InstagramGallery\Services;

use PDO;

/**
 * Dibuja las imágenes de un carrusel de Instagram: JPEG vertical de 1080 × 1350.
 * Portada: foto, titular y logotipo del medio con sus colores. Resto: la foto entera, sin recortar.
 * Se guardan en public/assets/social/{mes}/ con nombre aleatorio (Meta las descarga de ahí) y se borran pasados 30 días.
 */
final class SocialCard
{
    public const W = 1080;
    public const H = 1350;
    private const MARGIN = 72;

    public function __construct(private PDO $db, private SocialComposer $composer)
    {
    }

    /**
     * @param array<int, array{url:string, alt:string}> $images ya comprobadas con SocialComposer::images()
     * @return array<int, array{path:string, alt:string}> rutas públicas /assets/social/…
     */
    public function render(array $post, array $images, string $headline, bool $cover): array
    {
        if (!$images) {
            return [];
        }
        $tenant = (int) $post['tenant_id'];
        $brand = $this->brand($tenant);
        $out = [];
        if ($cover) {
            $out[] = ['path' => $this->save($this->cover($this->load($images[0]['url'], $tenant), $headline, $brand)), 'alt' => $headline];
        }
        // Con portada, la primera foto ya se ve en ella: solo se repite entera si es la única
        foreach (array_values($cover && count($images) > 1 ? array_slice($images, 1) : ($cover ? [] : $images)) as $image) {
            if (count($out) >= SocialComposer::SLIDES_MAX) {
                break;
            }
            $out[] = ['path' => $this->save($this->photo($this->load($image['url'], $tenant), $brand)), 'alt' => $image['alt']];
        }

        return $out;
    }

    // ------------------------------------------------------------------ marca

    /** Colores y logotipo del medio, sacados de su tema. */
    private function brand(int $tenant): array
    {
        $q = $this->db->prepare('SELECT value FROM theme_options WHERE tenant_id = ? ORDER BY updated_at DESC LIMIT 1');
        $q->execute([$tenant]);
        $o = json_decode((string) $q->fetchColumn(), true) ?: [];
        $hex = static fn ($v, string $default): string => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? $v : $default;
        $paper = $hex($o['header']['header_bg_color'] ?? null, '#ffffff');
        $ink = $hex($o['header']['header_logo_text_color'] ?? null, '#1c1c1a');
        if (abs(self::luma($paper) - self::luma($ink)) < 90) {
            $ink = self::luma($paper) > 128 ? '#1c1c1a' : '#f7f5ee';
        }
        $accent = $hex($o['typography']['content_link_color'] ?? null, $ink);
        if (abs(self::luma($paper) - self::luma($accent)) < 60) {
            $accent = $ink;
        }
        $k = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`key`' : 'key';
        $q = $this->db->prepare("SELECT {$k} AS k, value FROM tenant_settings WHERE tenant_id = ? AND {$k} IN ('site_logo', 'show_logo', 'social_card_accent')");
        $q->execute([$tenant]);
        $set = array_column($q->fetchAll(PDO::FETCH_ASSOC), 'value', 'k');
        // Color de acento propio de las tarjetas (p. ej. el amarillo de NYCultura), si el medio lo fija.
        $own = $hex($set['social_card_accent'] ?? null, '');
        if ($own !== '' && abs(self::luma($paper) - self::luma($own)) >= 60) {
            $accent = $own;
        }
        $logo = null;
        if (($set['show_logo'] ?? '1') !== '0' && !empty($set['site_logo'])) {
            $path = (string) parse_url((string) $set['site_logo'], PHP_URL_PATH);
            $root = realpath(APP_ROOT . '/public/assets');
            $file = str_starts_with($path, '/assets/') ? realpath(APP_ROOT . '/public' . rawurldecode($path)) : $this->composer->localFile($path, $tenant);
            if ($file && (!str_starts_with($path, '/assets/') || ($root && str_starts_with($file, $root . '/')))) {
                $logo = $file;
            }
        }

        return ['paper' => $paper, 'ink' => $ink, 'accent' => $accent, 'logo' => $logo, 'name' => $this->composer->siteName($tenant), 'host' => $this->composer->host($tenant)];
    }

    private static function luma(string $hex): float
    {
        [$r, $g, $b] = self::rgb($hex);

        return 0.299 * $r + 0.587 * $g + 0.114 * $b;
    }

    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    // ------------------------------------------------------------------ láminas

    private function cover(\GdImage $photo, string $headline, array $brand): \GdImage
    {
        $im = $this->canvas($brand['paper']);
        $ink = imagecolorallocate($im, ...self::rgb($brand['ink']));
        $accent = imagecolorallocate($im, ...self::rgb($brand['accent']));
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        $width = self::W - 2 * self::MARGIN;

        $headline = self::printable($headline);
        $footer = self::H - 78;                                  // línea del nombre o el logotipo
        $aspect = imagesx($photo) / imagesy($photo);
        // Apaisada: a todo el ancho y entera. Vertical o cuadrada: entera sobre ella misma desenfocada
        $photoBottom = $aspect >= 1.2 ? (int) round(max(430, self::W / $aspect)) : 880;

        // Titular: el tamaño mayor que quepa en el hueco que deja la foto
        $room = $footer - 96 - ($photoBottom + 70);
        $lines = [];
        for ($size = 74; $size >= 26; $size -= 2) {
            $lines = $this->wrap($headline, $serif, $size, $width);
            if (count($lines) * (int) round($size * 1.55) <= $room && count($lines) <= 6) {
                break;
            }
        }
        $lineHeight = (int) round($size * 1.55);

        if ($aspect >= 1.2) {
            $this->cropTo($im, $photo, 0, 0, self::W, $photoBottom);
        } else {
            $this->fitWithBackdrop($im, $photo, 0, 0, self::W, $photoBottom);
        }
        imagefilledrectangle($im, self::MARGIN, $photoBottom + 40, self::MARGIN + 96, $photoBottom + 44, $accent);
        $y = $photoBottom + 70 + (int) round($size * 1.25) + intdiv(max(0, $room - $lineHeight * count($lines)), 4);
        foreach ($lines as $line) {
            imagettftext($im, $size, 0, self::MARGIN, $y, $ink, $serif, $line);
            $y += $lineHeight;
        }
        $this->signature($im, $brand, $footer, $ink, $accent, $sans, $serif);

        return $im;
    }

    private function photo(\GdImage $photo, array $brand): \GdImage
    {
        $im = $this->canvas($brand['paper']);
        $ink = imagecolorallocate($im, ...self::rgb($brand['ink']));
        $accent = imagecolorallocate($im, ...self::rgb($brand['accent']));
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $this->fit($im, $photo, 40, 40, self::W - 80, self::H - 200);
        $this->signature($im, $brand, self::H - 70, $ink, $accent, $sans, $serif);

        return $im;
    }

    /** Pie: logotipo (o nombre) a la izquierda y dominio a la derecha. */
    private function signature(\GdImage $im, array $brand, int $baseline, int $ink, int $accent, string $sans, string $serif): void
    {
        $host = self::printable($brand['host']);
        $box = imagettfbbox(17, 0, $sans, $host);
        $hostWidth = $box[2] - $box[0];
        imagettftext($im, 17, 0, self::W - self::MARGIN - $hostWidth, $baseline, $accent, $sans, $host);

        $max = self::W - 2 * self::MARGIN - $hostWidth - 40;
        $logo = $brand['logo'] ? $this->open($brand['logo']) : null;
        if ($logo) {
            $h = 64;
            $w = (int) round(imagesx($logo) * $h / imagesy($logo));
            if ($w > min($max, 420)) {
                $w = min($max, 420);
                $h = (int) round(imagesy($logo) * $w / imagesx($logo));
            }
            imagecopyresampled($im, $logo, self::MARGIN, $baseline - (int) round($h * 0.72), 0, 0, $w, $h, imagesx($logo), imagesy($logo));

            return;
        }
        $name = self::printable($brand['name']);
        for ($size = 30; $size > 14; $size -= 2) {
            $box = imagettfbbox($size, 0, $serif, $name);
            if ($box[2] - $box[0] <= $max) {
                break;
            }
        }
        imagettftext($im, $size, 0, self::MARGIN, $baseline, $ink, $serif, $name);
    }

    // ------------------------------------------------------------------ dibujo

    private function canvas(string $paper): \GdImage
    {
        $im = imagecreatetruecolor(self::W, self::H);
        imagealphablending($im, true);
        imagefill($im, 0, 0, imagecolorallocate($im, ...self::rgb($paper)));

        return $im;
    }

    /** Foto entera dentro de un hueco, centrada. */
    private function fit(\GdImage $im, \GdImage $src, int $x, int $y, int $w, int $h): void
    {
        $scale = min($w / imagesx($src), $h / imagesy($src));
        $dw = (int) round(imagesx($src) * $scale);
        $dh = (int) round(imagesy($src) * $scale);
        imagecopyresampled($im, $src, $x + intdiv($w - $dw, 2), $y + intdiv($h - $dh, 2), 0, 0, $dw, $dh, imagesx($src), imagesy($src));
    }

    /** Foto que llena el hueco (aquí solo se usa cuando ya tiene casi su misma proporción). */
    private function cropTo(\GdImage $im, \GdImage $src, int $x, int $y, int $w, int $h): void
    {
        $scale = max($w / imagesx($src), $h / imagesy($src));
        $cw = (int) round($w / $scale);
        $ch = (int) round($h / $scale);
        imagecopyresampled($im, $src, $x, $y, intdiv(imagesx($src) - $cw, 2), intdiv(imagesy($src) - $ch, 2), $w, $h, $cw, $ch);
    }

    /** Foto entera; si no llena el hueco, detrás va ella misma ampliada y desenfocada. */
    private function fitWithBackdrop(\GdImage $im, \GdImage $src, int $x, int $y, int $w, int $h): void
    {
        $ratio = ($w / imagesx($src)) / ($h / imagesy($src));
        if (max($ratio, 1 / $ratio) < 1.12) {                    // casi la misma proporción: recorte mínimo
            $this->cropTo($im, $src, $x, $y, $w, $h);

            return;
        }
        // Se reduce y se amplía por pasos, desenfocando en cada uno, para que no se vean cuadros
        $back = imagecreatetruecolor(54, (int) round(54 * $h / $w));
        $this->cropTo($back, $src, 0, 0, imagesx($back), imagesy($back));
        imagefilter($back, IMG_FILTER_BRIGHTNESS, -30);
        foreach ([108, 270, 540] as $size) {
            $bigger = imagecreatetruecolor($size, (int) round($size * $h / $w));
            imagecopyresampled($bigger, $back, 0, 0, 0, 0, imagesx($bigger), imagesy($bigger), imagesx($back), imagesy($back));
            for ($i = 0; $i < 10; $i++) {
                imagefilter($bigger, IMG_FILTER_GAUSSIAN_BLUR);
            }
            $back = $bigger;
        }
        imagecopyresampled($im, $back, $x, $y, 0, 0, $w, $h, imagesx($back), imagesy($back));
        $this->fit($im, $src, $x, $y, $w, $h);
    }

    /** @return string[] */
    private function wrap(string $text, string $font, int $size, int $width): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            $box = imagettfbbox($size, 0, $font, $try);
            if ($line !== '' && $box[2] - $box[0] > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }

    /** Quita lo que las tipografías no dibujan (emojis y símbolos). */
    private static function printable(string $s): string
    {
        return trim((string) preg_replace('/[\x{2190}-\x{2BFF}\x{E000}-\x{F8FF}\x{FE00}-\x{FE0F}\x{1F000}-\x{1FFFF}]/u', '', $s));
    }

    private function load(string $url, int $tenant): \GdImage
    {
        $file = $this->composer->localFile($url, $tenant);
        $im = $file ? $this->open($file) : null;
        if (!$im) {
            throw new \RuntimeException('No se pudo leer una de las imágenes del artículo.');
        }

        return $im;
    }

    private function open(string $file): ?\GdImage
    {
        $info = @getimagesize($file);
        if (!$info || $info[0] * $info[1] > 40_000_000) {
            return null;                                         // no es una imagen, o es demasiado grande para dibujarla
        }
        $im = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file),
            IMAGETYPE_GIF => @imagecreatefromgif($file),
            default => false,
        };
        if (!$im) {
            return null;
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($file))['Orientation'] ?? 0)] ?? 0;
            if ($turn) {
                $im = imagerotate($im, $turn, 0);
            }
        }
        if (!imageistruecolor($im)) {
            imagepalettetotruecolor($im);
        }

        return $im;
    }

    private function save(\GdImage $im): string
    {
        $folder = '/assets/social/' . gmdate('Y-m');
        $dir = APP_ROOT . '/public' . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se puede escribir en la carpeta de imágenes de redes.');
        }
        $name = bin2hex(random_bytes(16)) . '.jpg';
        imageinterlace($im, false);
        if (!imagejpeg($im, "$dir/$name", 88)) {
            throw new \RuntimeException('No se pudo guardar la imagen.');
        }

        return "$folder/$name";
    }

    /** Borra imágenes generadas que ya no usa ninguna publicación viva. */
    public static function cleanup(PDO $db, int $days = 30): int
    {
        $n = 0;
        foreach (glob(APP_ROOT . '/public/assets/social/*/*.jpg') ?: [] as $file) {
            if (filemtime($file) > time() - $days * 86400 || !preg_match('#/assets/social/\d{4}-\d{2}/[a-f0-9]{32}\.jpg$#', $file)) {
                continue;
            }
            $q = $db->prepare("SELECT 1 FROM social_posts WHERE status IN ('proposed','approved','publishing','failed','uncertain') AND slides LIKE ? LIMIT 1");
            $q->execute(['%' . basename($file) . '%']);
            if (!$q->fetchColumn() && @unlink($file)) {
                $n++;
            }
        }

        return $n;
    }
}
