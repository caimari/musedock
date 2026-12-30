<?php

namespace Screenart\Musedock\Services;

/**
 * Copias públicas de las imágenes para que Caddy las entregue sin pasar por PHP.
 *
 * PHP sirve la imagen la primera vez y deja aquí su copia: public/_media/{token}/{tamaño}.{ext}
 * Caddy mira esa carpeta antes de llamar a PHP; si no hay copia, todo funciona como siempre.
 * Es una caché: se puede borrar entera, se vuelve a crear sola (o con cli/media-static.php).
 *
 * MEDIA_STATIC_TENANTS en .env: ids separados por comas, o "all". Vacío = apagado.
 */
final class MediaStatic
{
    private const EXT = [IMAGETYPE_WEBP => 'webp', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif'];
    private const SIZES = '/^(original|thumb|medium|large|w(320|480|640|800|960|1280|1600))$/D';

    public static function enabled(?int $tenantId): bool
    {
        $v = getenv('MEDIA_STATIC_TENANTS');
        if ($v === false) $v = $_ENV['MEDIA_STATIC_TENANTS'] ?? '';
        $v = trim((string) $v);
        if ($v === '') return false;
        return $v === 'all' || ($tenantId !== null && in_array((string) $tenantId, array_map('trim', explode(',', $v)), true));
    }

    public static function root(): string
    {
        return APP_ROOT . '/public/_media';
    }

    /**
     * Guarda la copia pública de $file. $originalPath es la ruta del original: si se pidió un tamaño y lo que se
     * sirvió fue el original, no se guarda (la variante podía estar generándose), salvo GIF animados, que nunca tienen variantes.
     */
    public static function publish(string $token, ?int $tenantId, string $size, string $file, string $originalPath): bool
    {
        $size = $size === '' ? 'original' : $size;
        if (!self::enabled($tenantId) || !preg_match('/^[A-Za-z0-9]{16,32}$/D', $token) || !preg_match(self::SIZES, $size)) return false;
        $src = realpath($file);
        $mediaRoot = realpath(APP_ROOT . '/storage/app/media');
        if ($src === false || $mediaRoot === false || !str_starts_with($src, $mediaRoot . '/') || !is_file($src)) return false;
        $ext = strtolower(pathinfo($src, PATHINFO_EXTENSION));
        if ($ext === 'jpeg') $ext = 'jpg';
        if (!in_array($ext, self::EXT, true)) return false; // SVG, documentos, vídeo…: siempre por PHP
        $isOriginal = $src === realpath($mediaRoot . '/' . ltrim($originalPath, '/'));
        if (($size === 'original') !== $isOriginal && !($isOriginal && $ext === 'gif' && self::isAnimatedGif($src))) return false;

        $dir = self::root() . '/' . $token;
        $target = $dir . '/' . $size . '.' . $ext;
        if (is_file($target)) return true;
        $info = @getimagesize($src);
        if (!$info || !isset(self::EXT[$info[2]])) return false;
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) return false;

        // Copia propia, no enlace: el original puede tener una ACL que impida leerlo a Caddy aunque parezca 644.
        $tmp = $dir . '/' . $size . '.tmp.' . bin2hex(random_bytes(4));
        if (@copy($src, $tmp) && @chmod($tmp, 0644) && @touch($tmp, (int) filemtime($src)) && @rename($tmp, $target)) return true;
        @unlink($tmp);
        return is_file($target);
    }

    /** Un GIF con más de un fotograma (o preparado para repetirse) no se puede convertir sin perder la animación. */
    public static function isAnimatedGif(string $file): bool
    {
        $data = (string) @file_get_contents($file);
        return $data === '' || substr_count($data, "\x21\xF9\x04") > 1 || str_contains($data, 'NETSCAPE2.0');
    }

    /** Quita las copias públicas de una imagen borrada. */
    public static function forget(?string $token): void
    {
        if (!is_string($token) || !preg_match('/^[A-Za-z0-9]{16,32}$/D', $token)) return;
        $dir = self::root() . '/' . $token;
        if (!is_dir($dir)) return;
        foreach (glob($dir . '/*') ?: [] as $f) @unlink($f);
        @rmdir($dir);
    }

    /** Valor de MEDIA_STATIC_TENANTS, o null si no se puede saber (p. ej. .env ilegible para este usuario). */
    public static function setting(): ?string
    {
        $v = getenv('MEDIA_STATIC_TENANTS');
        if ($v === false) $v = $_ENV['MEDIA_STATIC_TENANTS'] ?? null;
        return $v === null ? null : trim((string) $v);
    }

    /**
     * Regla de Caddy: si existe la copia pública de la imagen pedida, la entrega; si no, sigue hacia PHP.
     * Va por pasos (ruta, tamaño, archivo) porque Caddy no garantiza el orden dentro de un mismo matcher.
     */
    public static function caddyRule(string $documentRoot, string $id): array
    {
        $base = '/_media/{http.vars.mtok}/{mtam}.';
        return [
            '@id' => 'media-static-' . $id,
            'match' => [[
                'method' => ['GET', 'HEAD'],
                'path_regexp' => ['name' => 'm', 'pattern' => '^/media/(?:p/(?:[^/]+/)*(?:[^/]+-)?|t/)([A-Za-z0-9]{16,32})(?:[./][A-Za-z]{3,4})?$'],
            ]],
            'handle' => [['handler' => 'subroute', 'routes' => [
                ['handle' => [
                    ['handler' => 'vars', 'mtok' => '{http.regexp.m.1}'],
                    ['handler' => 'map', 'source' => '{http.request.uri.query.size}', 'destinations' => ['{mtam}'], 'defaults' => ['_no'], 'mappings' => [
                        ['outputs' => ['original']],
                        ['input_regexp' => '^(thumb|medium|large|w320|w480|w640|w800|w960|w1280|w1600)$', 'outputs' => ['${1}']],
                    ]],
                ]],
                [
                    'match' => [['file' => ['root' => $documentRoot, 'try_files' => [$base . 'webp', $base . 'jpg', $base . 'png', $base . 'gif']]]],
                    'handle' => [['handler' => 'subroute', 'routes' => [
                        ['handle' => [['handler' => 'rewrite', 'uri' => '{http.matchers.file.relative}']]],
                        ['handle' => [
                            ['handler' => 'headers', 'response' => ['set' => [
                                'Cache-Control' => ['public, max-age=31536000, immutable'],
                                'Content-Security-Policy' => ["sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:"],
                                'X-Media-Static' => ['1'],
                            ]]],
                            ['handler' => 'file_server', 'root' => $documentRoot],
                        ]],
                    ]]],
                ],
            ]]],
        ];
    }

    /** Añade la regla a una ruta de dominio recién generada (con MEDIA_STATIC_TENANTS=all). */
    public static function withCaddyRule(array $route, string $documentRoot): array
    {
        if (self::setting() === 'all' && isset($route['handle'][0]['routes'][0])) {
            array_splice($route['handle'][0]['routes'], 1, 0, [self::caddyRule($documentRoot, (string) ($route['@id'] ?? ''))]);
        }
        return $route;
    }

    /**
     * Deja la regla en las rutas de Caddy que la necesitan y la quita de las demás.
     * $routes viene de json_decode(…, false) para conservar los {} vacíos.
     * $hosts: dominios activos (minúscula => true), o null para todas las rutas del CMS.
     * @return array{0:array,1:int,2:int} rutas, reglas puestas o corregidas, reglas quitadas
     */
    public static function syncCaddyRoutes(array $routes, string $documentRoot, ?array $hosts): array
    {
        $added = $removed = 0;
        foreach ($routes as $i => $route) {
            $h = $route->handle[0] ?? null;
            if (($h->handler ?? '') !== 'subroute' || count((array) $route->handle) !== 1 || !is_array($h->routes ?? null)) continue;
            $root = null; $php = false; $have = []; $at = null;
            foreach ($h->routes as $k => $r) {
                if (str_starts_with((string) ($r->{'@id'} ?? ''), 'media-static-')) { $have[] = $k; continue; }
                foreach ((array) ($r->handle ?? []) as $x) {
                    if (($x->handler ?? '') === 'vars' && isset($x->root) && $root === null) $root = $x->root;
                    if (($x->handler ?? '') === 'rewrite' && $at === null) $at = $k;
                    if (($x->handler ?? '') === 'reverse_proxy' && ($x->transport->protocol ?? '') === 'fastcgi') $php = true;
                }
            }
            if ($root !== $documentRoot || !$php || $at === null) continue;
            $want = $hosts === null;
            $names = [];
            foreach ((array) ($route->match ?? []) as $m) foreach ((array) ($m->host ?? []) as $n) {
                $names[] = $n = strtolower((string) $n);
                if ($hosts !== null && isset($hosts[$n])) $want = true;
            }
            $id = (string) ($route->{'@id'} ?? '');
            $rule = self::caddyRule($documentRoot, $id !== '' ? $id : substr(md5(implode(',', $names)), 0, 12));
            if ($want && count($have) === 1 && json_decode(json_encode($h->routes[$have[0]]), true) == $rule) continue;
            if (!$want && !$have) continue;
            $clean = [];
            foreach ($h->routes as $k => $r) {
                if ($k === $at && $want) $clean[] = json_decode(json_encode($rule), false);
                if (!in_array($k, $have, true)) $clean[] = $r;
            }
            $h->routes = $clean;
            $want ? $added++ : $removed++;
        }
        return [$routes, $added, $removed];
    }
}
