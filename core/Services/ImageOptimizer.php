<?php
namespace Screenart\Musedock\Services;

/**
 * Optimización de fotografías para publicar (GD; no hace falta Imagick).
 *
 * - Corrige la orientación EXIF (las fotos de móvil no salen giradas).
 * - Reduce a un ancho máximo (por defecto 1920 px) SIN ampliar nunca una imagen pequeña.
 * - Guarda en WebP (calidad configurable, 82 por defecto), conservando la transparencia.
 * - Si no mejora nada (ya es pequeña y ligera, y no hay que girarla), devuelve null y se conserva el archivo recibido.
 * - GIF (puede ser animado), SVG y WebP animado no se tocan.
 * - GD no entiende los perfiles de color ICC: se avisa si el original traía uno distinto de sRGB.
 * El original no se conserva (lo custodia quien lo envió); solo queda la versión de publicación.
 */
final class ImageOptimizer
{
    public const DEFAULTS = ['enabled' => true, 'max_width' => 1920, 'quality' => 82, 'variants' => [320, 640, 960]];
    /** Anchos que se pueden servir como variante (?size=w640). */
    public const VARIANT_WIDTHS = [320, 480, 640, 800, 960, 1280, 1600];
    private const MAX_PIXELS = 120000000; // tope duro; el límite real lo marca ImageImport (hasta 100 MP) y la memoria disponible

    /**
     * Política de un sitio a partir de sus ajustes en bruto (img_opt_enabled, img_max_width, img_webp_quality,
     * img_variant_widths); lo que falte o no sea válido se queda en el valor por defecto.
     * @param array<string,mixed> $raw
     * @return array{enabled:bool,max_width:int,quality:int,variants:int[]}
     */
    public static function policy(array $raw): array
    {
        $p = self::DEFAULTS;
        if (isset($raw['img_opt_enabled']) && $raw['img_opt_enabled'] !== '') {
            $p['enabled'] = !in_array(strtolower((string) $raw['img_opt_enabled']), ['0', 'false', 'off', 'no'], true);
        }
        if (isset($raw['img_max_width']) && is_numeric($raw['img_max_width'])) {
            $p['max_width'] = max(640, min(4096, (int) $raw['img_max_width']));
        }
        if (isset($raw['img_webp_quality']) && is_numeric($raw['img_webp_quality'])) {
            $p['quality'] = max(60, min(95, (int) $raw['img_webp_quality']));
        }
        if (isset($raw['img_variant_widths']) && trim((string) $raw['img_variant_widths']) !== '') {
            $w = array_values(array_unique(array_filter(
                array_map('intval', preg_split('/[\s,;]+/', (string) $raw['img_variant_widths'], -1, PREG_SPLIT_NO_EMPTY) ?: []),
                static fn (int $n): bool => in_array($n, self::VARIANT_WIDTHS, true)
            )));
            sort($w);
            $p['variants'] = $w;
        }
        return $p;
    }

    /** Orientación EXIF (1 a 8); 1 si no hay o no es un JPEG. */
    public static function orientation(string $file): int
    {
        if (!function_exists('exif_read_data') || !is_file($file)) return 1;
        $info = @getimagesize($file);
        if (!$info || $info[2] !== IMAGETYPE_JPEG) return 1;
        $exif = @exif_read_data($file, 'IFD0');
        $o = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
        return $o >= 1 && $o <= 8 ? $o : 1;
    }

    /** Perfil ICC del JPEG: 'srgb', 'other' o null (sin perfil). */
    public static function iccProfile(string $file): ?string
    {
        $head = @file_get_contents($file, false, null, 0, 262144);
        if ($head === false || strncmp($head, "\xFF\xD8", 2) !== 0) return null;
        $pos = strpos($head, "ICC_PROFILE\0");
        if ($pos === false) return null;
        $chunk = substr($head, $pos, 4096);
        return stripos($chunk, 'srgb') !== false ? 'srgb' : 'other';
    }

    /**
     * Genera la versión de publicación en un fichero temporal WebP.
     * @param array{enabled:bool,max_width:int,quality:int,variants:int[]} $policy
     * @return array{path:string,mime:string,width:int,height:int,bytes:int,original_width:int,original_height:int,original_bytes:int,orientation:int,has_alpha:bool,icc:?string}|null
     *         null = no procede optimizar (se conserva el archivo recibido)
     */
    public static function optimize(string $src, string $mime, array $policy): ?array
    {
        if (empty($policy['enabled']) || !function_exists('imagewebp') || !is_file($src)) return null;
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) return null;
        $info = @getimagesize($src);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) return null;
        [$w, $h] = $info;
        if ($w < 1 || $h < 1 || $w * $h > self::MAX_PIXELS) return null;
        if (!self::memoryFor($w, $h)) return null;

        $orientation = self::orientation($src);
        $icc = $info[2] === IMAGETYPE_JPEG ? self::iccProfile($src) : null;
        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
            IMAGETYPE_PNG => @imagecreatefrompng($src),
            default => @imagecreatefromwebp($src), // WebP animado: falla y se conserva el original
        };
        if (!$img) return null;

        try {
            $img = self::applyOrientation($img, $orientation);
            $ow = imagesx($img);
            $oh = imagesy($img);
            $targetW = min((int) $policy['max_width'], $ow); // nunca se amplía
            $targetH = max(1, (int) round($oh * $targetW / $ow));
            $hasAlpha = $info[2] !== IMAGETYPE_JPEG && self::hasAlpha($img);
            if ($targetW !== $ow) {
                $dst = imagecreatetruecolor($targetW, $targetH);
                if ($hasAlpha) {
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);
                    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
                }
                imagecopyresampled($dst, $img, 0, 0, 0, 0, $targetW, $targetH, $ow, $oh);
                imagedestroy($img);
                $img = $dst;
            } elseif ($hasAlpha) {
                imagealphablending($img, false);
                imagesavealpha($img, true);
            }
            $tmp = tempnam(sys_get_temp_dir(), 'md_opt_');
            if ($tmp === false) return null;
            if (!@imagewebp($img, $tmp, (int) $policy['quality']) || !is_file($tmp) || filesize($tmp) === 0) {
                @unlink($tmp);
                return null;
            }
            $bytes = (int) filesize($tmp);
            $originalBytes = (int) filesize($src);
            // Si la versión de publicación no pesa menos y no hay que girarla, se conserva lo recibido (nunca se engorda una foto).
            if ($bytes >= $originalBytes && $orientation === 1) {
                @unlink($tmp);
                return null;
            }
            return ['path' => $tmp, 'mime' => 'image/webp', 'width' => $targetW, 'height' => $targetH, 'bytes' => $bytes,
                'original_width' => $w, 'original_height' => $h, 'original_bytes' => $originalBytes,
                'orientation' => $orientation, 'has_alpha' => $hasAlpha, 'icc' => $icc];
        } finally {
            if ($img instanceof \GdImage) imagedestroy($img);
        }
    }

    /**
     * Variante responsiva a un ancho dado (WebP). No amplía: si la imagen no es más ancha que $width, no se genera.
     * @return array{width:int,height:int,bytes:int}|null
     */
    public static function variant(string $src, string $dst, int $width, int $quality): ?array
    {
        $info = @getimagesize($src);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $width < 1 || $info[0] <= $width) return null;
        if (!function_exists('imagewebp') || !self::memoryFor($info[0], $info[1])) return null;
        $img = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
            IMAGETYPE_PNG => @imagecreatefrompng($src),
            default => @imagecreatefromwebp($src),
        };
        if (!$img) return null;
        $h = max(1, (int) round($info[1] * $width / $info[0]));
        $out = imagecreatetruecolor($width, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopyresampled($out, $img, 0, 0, 0, 0, $width, $h, $info[0], $info[1]);
        imagedestroy($img);
        $dir = dirname($dst);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            imagedestroy($out);
            return null;
        }
        $tmp = $dst . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $ok = @imagewebp($out, $tmp, $quality) && @rename($tmp, $dst);
        imagedestroy($out);
        @unlink($tmp);
        if (!$ok) return null;
        @chmod($dst, 0644);
        return ['width' => $width, 'height' => $h, 'bytes' => (int) filesize($dst)];
    }

    /** ¿Hay memoria para decodificar w×h (≈5 bytes por píxel entre la imagen y su copia)? */
    private static function memoryFor(int $w, int $h): bool
    {
        $limit = ini_get('memory_limit');
        if ($limit === '-1' || $limit === false || $limit === '') return true;
        $bytes = (int) $limit;
        $unit = strtolower(substr((string) $limit, -1));
        $bytes *= match ($unit) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
        return $bytes - memory_get_usage(true) > $w * $h * 5 + 8388608;
    }

    private static function applyOrientation(\GdImage $img, int $o): \GdImage
    {
        switch ($o) {
            case 2: imageflip($img, IMG_FLIP_HORIZONTAL); break;
            case 3: $img = imagerotate($img, 180, 0) ?: $img; break;
            case 4: imageflip($img, IMG_FLIP_VERTICAL); break;
            case 5: $img = imagerotate($img, -90, 0) ?: $img; imageflip($img, IMG_FLIP_HORIZONTAL); break;
            case 6: $img = imagerotate($img, -90, 0) ?: $img; break;
            case 7: $img = imagerotate($img, 90, 0) ?: $img; imageflip($img, IMG_FLIP_HORIZONTAL); break;
            case 8: $img = imagerotate($img, 90, 0) ?: $img; break;
        }
        return $img;
    }

    /** Transparencia real: alguna muestra con alfa distinto de opaco (se mira una rejilla, no cada píxel). */
    private static function hasAlpha(\GdImage $img): bool
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $stepX = max(1, intdiv($w, 64));
        $stepY = max(1, intdiv($h, 64));
        for ($y = 0; $y < $h; $y += $stepY) {
            for ($x = 0; $x < $w; $x += $stepX) {
                if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) > 0) return true;
            }
        }
        return false;
    }
}
