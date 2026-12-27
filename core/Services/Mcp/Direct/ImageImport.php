<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;
use Screenart\Musedock\Security\UrlGuard;

/**
 * Importación de una imagen por URL para upload_image (p. ej. la URL temporal de un adjunto de MuseRelay).
 *
 * La URL puede ser un secreto mientras dura, así que:
 * - Se descarga UNA sola vez, al crear la solicitud (apply=true), a un fichero de preparación privado
 *   (storage/mcp-staging, 0700). La solicitud guarda solo un identificador interno: la URL no queda en la cola,
 *   ni en el historial, ni en los mensajes de error.
 * - Solo HTTPS, sin credenciales; el host debe resolver a IPs públicas (protección SSRF con IP fijada).
 * - Redirecciones: solo dentro del mismo host y también HTTPS; una a otro dominio se rechaza.
 * - Tope de tamaño configurable (ajuste mcp_image_max_mb, 40 MB por defecto; entre 1 y 200) y de resolución
 *   (mcp_image_max_megapixels, 40 por defecto). Se corta la descarga al pasarse.
 * - El tipo se toma del contenido (JPEG, PNG, WebP o GIF), nunca de lo que diga el servidor.
 * - SHA-256 esperado opcional: si no coincide con lo descargado, se rechaza y se borra.
 * El fichero preparado se borra al ejecutar o rechazar la solicitud (o a las 26 horas).
 */
final class ImageImport
{
    public const DEFAULT_MAX_MB = 40;
    public const DEFAULT_MAX_MEGAPIXELS = 40;
    private const TTL = Tools::REQUEST_TTL + 7200; // debe vivir más que la solicitud que la espera (y su turno en la cola)
    private const MIMES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public static function maxBytes(): int
    {
        return max(1, min(200, (int) self::setting('mcp_image_max_mb', (string) self::DEFAULT_MAX_MB))) * 1048576;
    }

    public static function maxPixels(): int
    {
        return max(4, min(100, (int) self::setting('mcp_image_max_megapixels', (string) self::DEFAULT_MAX_MEGAPIXELS))) * 1000000;
    }

    private static function setting(string $key, string $default): string
    {
        try {
            if (function_exists('setting')) {
                $v = setting($key, $default);
                return is_scalar($v) && $v !== '' ? (string) $v : $default;
            }
        } catch (\Throwable $e) {
        }
        return $default;
    }

    /** Forma de la URL: https, sin credenciales ni caracteres raros. Los mensajes no la repiten. */
    public static function checkUrl(string $url): array
    {
        $parts = parse_url($url);
        if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || strlen($url) > 2000 || preg_match('/[\\\\\x00-\x20]/', $url)) {
            throw new RuntimeException('La URL de la imagen debe ser HTTPS, sin credenciales ni espacios.');
        }
        $host = trim($parts['host'], '[]');
        if (filter_var($host, FILTER_VALIDATE_IP) && !UrlGuard::isPublicIp($host)) {
            throw new RuntimeException('No se permiten imágenes de redes internas.');
        }
        return $parts;
    }

    /**
     * Descarga y prepara la imagen. Devuelve su ficha (sin la URL).
     * @return array{id:string,site:int,sha256:string,bytes:int,mime:string,width:int,height:int,host:string,created:int}
     */
    public static function stage(string $url, int $site, ?string $expectedSha256): array
    {
        self::purge();
        $parts = self::checkUrl($url);
        $host = strtolower(trim($parts['host'], '[]'));
        $expected = $expectedSha256 !== null && $expectedSha256 !== '' ? strtolower($expectedSha256) : null;
        if ($expected !== null && !preg_match('/^[a-f0-9]{64}$/D', $expected)) {
            throw new RuntimeException('El sha256 esperado debe tener 64 caracteres hexadecimales.');
        }
        $id = bin2hex(random_bytes(16));
        $file = self::dir() . '/' . $id . '.bin';
        $max = self::maxBytes();
        try {
            self::download($url, $host, $file, $max);
            $size = (int) @filesize($file);
            if ($size <= 0) throw new RuntimeException('No se pudo descargar la imagen.');
            $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file);
            $dim = @getimagesize($file);
            if (!in_array($mime, self::MIMES, true) || !$dim || $dim[0] < 1 || $dim[1] < 1) {
                throw new RuntimeException('El archivo no es una imagen válida. Usa JPEG, PNG, WebP o GIF.');
            }
            if ($dim[0] * $dim[1] > self::maxPixels()) {
                throw new RuntimeException('La imagen supera la resolución permitida (' . (int) (self::maxPixels() / 1000000) . ' megapíxeles).');
            }
            $sha = hash_file('sha256', $file);
            if ($expected !== null && !hash_equals($expected, $sha)) {
                throw new RuntimeException('La huella SHA-256 de lo descargado no coincide con la esperada: no se importa.');
            }
            $meta = ['id' => $id, 'site' => $site, 'sha256' => $sha, 'bytes' => $size, 'mime' => $mime, 'width' => (int) $dim[0], 'height' => (int) $dim[1],
                'host' => $host, 'created' => time()];
            file_put_contents(self::dir() . '/' . $id . '.json', json_encode($meta), LOCK_EX);
            @chmod(self::dir() . '/' . $id . '.json', 0600);
            return $meta;
        } catch (\Throwable $e) {
            self::discard($id);
            throw $e;
        }
    }

    /** Descarga a un fichero con HTTPS, IP pública fijada, tope de tamaño y redirecciones solo al mismo host. */
    private static function download(string $url, string $host, string $file, int $max): void
    {
        for ($hop = 0; $hop <= 2; $hop++) {
            $ip = UrlGuard::resolvePublicIp($url);
            if ($ip === null) throw new RuntimeException('La dirección de la imagen no es accesible o no es pública.');
            $parts = parse_url($url);
            $port = $parts['port'] ?? 443;
            $out = fopen($file, 'wb');
            if (!$out) throw new RuntimeException('No se pudo preparar la descarga.');
            @chmod($file, 0600);
            $written = 0;
            $tooBig = false;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY => '',
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_CONNECTTIMEOUT => 8,
                CURLOPT_TIMEOUT => 180,
                CURLOPT_USERAGENT => 'MuseDock CMS',
                CURLOPT_RESOLVE => [$parts['host'] . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],
                CURLOPT_HEADER => false,
                CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use ($out, &$written, &$tooBig, $max) {
                    if ($written + strlen($chunk) > $max) { $tooBig = true; return 0; }
                    $written += strlen($chunk);
                    return fwrite($out, $chunk) === false ? 0 : strlen($chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $location = (string) curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);
            fclose($out);
            if ($tooBig) throw new RuntimeException('La imagen supera el tamaño permitido (' . (int) ($max / 1048576) . ' MB).');
            if ($ok === false) throw new RuntimeException('No se pudo descargar la imagen (conexión o certificado).');
            if ($status >= 300 && $status < 400 && $location !== '') {
                $next = parse_url($location);
                if (!$next || strtolower($next['scheme'] ?? '') !== 'https' || strtolower(trim($next['host'] ?? '', '[]')) !== $host || isset($next['user']) || isset($next['pass'])) {
                    throw new RuntimeException('La imagen redirige a otro dominio: no se sigue.');
                }
                $url = $location;
                continue;
            }
            if ($status < 200 || $status >= 300) throw new RuntimeException('El servidor de la imagen respondió con un error (HTTP ' . $status . ').');
            return;
        }
        throw new RuntimeException('Demasiadas redirecciones.');
    }

    private static function valid(string $id): bool
    {
        return (bool) preg_match('/^[a-f0-9]{32}$/D', $id);
    }

    public static function meta(string $id): ?array
    {
        if (!self::valid($id)) return null;
        $raw = @file_get_contents(self::dir() . '/' . $id . '.json');
        $m = $raw === false ? null : json_decode($raw, true);
        return is_array($m) && is_file(self::dir() . '/' . $id . '.bin') ? $m : null;
    }

    public static function path(string $id): ?string
    {
        return self::valid($id) && is_file(self::dir() . '/' . $id . '.bin') ? self::dir() . '/' . $id . '.bin' : null;
    }

    public static function discard(string $id): void
    {
        if (!self::valid($id)) return;
        @unlink(self::dir() . '/' . $id . '.bin');
        @unlink(self::dir() . '/' . $id . '.json');
        @unlink(self::dir() . '/' . $id . '.prev.webp');
    }

    /**
     * Miniatura (data: URI, 480 px) de la imagen preparada para enseñarla en la pantalla de aprobación, o null si
     * no se puede (no coincide con la huella del plan o es tan grande que no cabe en memoria).
     */
    public static function preview(string $id, string $expectedSha256): ?string
    {
        $m = self::meta($id);
        $src = self::path($id);
        if (!$m || !$src || !hash_equals($expectedSha256, (string) $m['sha256'])) return null;
        $prev = self::dir() . '/' . $id . '.prev.webp';
        if (!is_file($prev)) {
            $info = @getimagesize($src);
            if (!$info) return null;
            if ($info[0] <= 480) {
                // Ya es pequeña: se enseña tal cual (solo formatos que el navegador pinta).
                return in_array($m['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) && $m['bytes'] <= 1048576
                    ? 'data:' . $m['mime'] . ';base64,' . base64_encode((string) file_get_contents($src)) : null;
            }
            if (!\Screenart\Musedock\Services\ImageOptimizer::variant($src, $prev, 480, 80)) return null;
        }
        $data = @file_get_contents($prev);
        return $data === false ? null : 'data:image/webp;base64,' . base64_encode($data);
    }

    /** Borra lo que lleve más de 30 minutos (solicitudes caducadas o rechazadas). */
    public static function purge(): void
    {
        foreach (glob(self::dir() . '/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - self::TTL) @unlink($f);
        }
    }

    private static function dir(): string
    {
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 5);
        $dir = $root . '/storage/mcp-staging';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('No se pudo preparar el almacenamiento temporal.');
        return $dir;
    }
}
