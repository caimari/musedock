<?php

namespace Screenart\Musedock\Controllers\Frontend;

/**
 * Manifiesto web (site.webmanifest) generado para cada sitio.
 *
 * Permite que, en Android, «Añadir a pantalla de inicio» o «Instalar» muestre el sitio con su
 * nombre, su icono y su color. No influye en el SEO.
 *
 * Rutas:
 * - /site.webmanifest          → JSON del manifiesto
 * - /site-icon-{size}.png      → icono cuadrado (192 o 512) generado a partir del favicon o del logo
 *
 * Los iconos se generan con GD a partir de un PNG/JPG/WebP del sitio y se guardan en
 * storage/cache/manifest/. Un SVG se declara tal cual («sizes: any»). Un .ico no se puede leer
 * con GD: en ese caso se usa el logo.
 */
class ManifestController
{
    private const SIZES = [192, 512];

    public function manifest()
    {
        $name = trim((string) site_setting('site_name', '')) ?: $this->host();
        $short = trim((string) site_setting('site_short_name', '')) ?: $name;
        if (mb_strlen($short) > 15) {
            $short = mb_substr($short, 0, 15);
        }
        $color = $this->themeColor();

        $icons = [];
        $source = $this->iconSource();
        if ($source !== null && $source['type'] === 'svg') {
            $icons[] = ['src' => $source['url'], 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'];
        } elseif ($source !== null) {
            foreach (self::SIZES as $s) {
                $icons[] = ['src' => '/site-icon-' . $s . '.png', 'sizes' => $s . 'x' . $s, 'type' => 'image/png', 'purpose' => 'any'];
            }
        }

        $data = [
            'name' => $name,
            'short_name' => $short,
            'description' => trim((string) site_setting('site_description', '')),
            'start_url' => '/',
            'scope' => '/',
            'display' => 'standalone',
            'background_color' => '#ffffff',
            'theme_color' => $color,
            'lang' => function_exists('detectLanguage') ? detectLanguage() : 'es',
            'icons' => $icons,
        ];
        if ($data['description'] === '') {
            unset($data['description']);
        }

        header('Content-Type: application/manifest+json; charset=utf-8');
        header('Cache-Control: public, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        exit;
    }

    public function icon($size)
    {
        $size = (int) $size;
        $source = in_array($size, self::SIZES, true) ? $this->iconSource() : null;
        if ($source === null || $source['type'] === 'svg') {
            http_response_code(404);
            exit;
        }

        $dir = APP_ROOT . '/storage/cache/manifest';
        $tenant = function_exists('tenant_id') ? (int) tenant_id() : 0;
        $file = $dir . '/t' . $tenant . '-' . $size . '-' . substr(sha1($source['path'] . '|' . filemtime($source['path'])), 0, 12) . '.png';

        if (!is_file($file)) {
            $png = $this->renderIcon($source['path'], $size);
            if ($png === null) {
                http_response_code(404);
                exit;
            }
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }
            foreach (glob($dir . '/t' . $tenant . '-' . $size . '-*.png') ?: [] as $old) {
                @unlink($old);
            }
            @file_put_contents($file, $png);
            if (!is_file($file)) {
                $this->sendPng($png);
            }
        }

        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=604800');
        readfile($file);
        exit;
    }

    private function sendPng(string $png): void
    {
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=3600');
        echo $png;
        exit;
    }

    /** Icono cuadrado: la imagen centrada y entera sobre fondo blanco (los logos apaisados quedan con margen). */
    private function renderIcon(string $path, int $size): ?string
    {
        if (!function_exists('imagecreatefromstring')) {
            return null;
        }
        $src = @imagecreatefromstring((string) @file_get_contents($path));
        if (!$src) {
            return null;
        }
        $w = imagesx($src);
        $h = imagesy($src);
        $canvas = imagecreatetruecolor($size, $size);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagealphablending($canvas, true);
        $inner = (int) round($size * 0.84); // margen de seguridad para las máscaras redondas de Android
        $scale = min($inner / $w, $inner / $h);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        imagecopyresampled($canvas, $src, (int) (($size - $nw) / 2), (int) (($size - $nh) / 2), 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagepng($canvas, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($canvas);
        imagedestroy($src);

        return $png !== '' ? $png : null;
    }

    /** Favicon si es una imagen legible; si no, el logo. Devuelve null si no hay ninguna utilizable. */
    private function iconSource(): ?array
    {
        foreach (['site_favicon', 'site_logo'] as $key) {
            $url = trim((string) site_setting($key, ''));
            if ($url === '') {
                continue;
            }
            $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?: '', PATHINFO_EXTENSION));
            if ($ext === 'svg') {
                return ['type' => 'svg', 'url' => $url, 'path' => null];
            }
            if (!in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true)) {
                continue; // .ico, .gif…: GD no los lee bien
            }
            $path = $this->localPath($url);
            if ($path !== null) {
                return ['type' => 'raster', 'url' => $url, 'path' => $path];
            }
        }

        return null;
    }

    /** Ruta en disco de /media/file/… o /assets/…; null para URLs externas o rutas no válidas. */
    private function localPath(string $url): ?string
    {
        $p = parse_url($url, PHP_URL_PATH) ?: '';
        if (str_contains($p, '..')) {
            return null;
        }
        $candidates = [];
        if (str_starts_with($p, '/media/file/')) {
            $candidates[] = APP_ROOT . '/storage/app/media/' . substr($p, strlen('/media/file/'));
        } elseif (str_starts_with($p, '/assets/') || str_starts_with($p, '/uploads/')) {
            $candidates[] = APP_ROOT . '/public' . $p;
        }
        foreach ($candidates as $c) {
            if (is_file($c) && is_readable($c)) {
                return $c;
            }
        }

        return null;
    }

    private function themeColor(): string
    {
        foreach (['topbar.topbar_bg_color', 'header.header_bg_color'] as $k) {
            $c = function_exists('themeOption') ? (string) themeOption($k, '') : '';
            if (preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', $c)) {
                return $c;
            }
        }

        return '#ffffff';
    }

    private function host(): string
    {
        return preg_replace('/^www\./', '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')));
    }
}
