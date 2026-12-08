<?php

namespace Screenart\Musedock\Services;

/**
 * Redirecciones por URL (301/302/308) y contenido retirado (410), por tenant.
 *
 * Fuente de verdad: tabla `url_redirects` (tenant_id, source_path, target_url, status_code).
 * En cada petición NO se consulta la BD: se lee un mapa compilado por host en
 * storage/redirects/{host}.php (lo regenera rebuild() tras cada cambio). Un sitio sin
 * redirecciones no tiene fichero y el coste es un solo file_exists().
 *
 * Va en public/index.php antes de la caché HTML y del router, para que una página
 * antigua en caché o un post todavía resoluble no tape la redirección.
 * storage/redirects se replica a los nodos con lsyncd (storage/cache no).
 */
class UrlRedirects
{
    public const CODES = [301, 302, 308, 410];

    public static function dir(): string
    {
        return dirname(__DIR__, 2) . '/storage/redirects';
    }

    public static function normalizeHost(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/:\d+$/', '', $host) ?? '';
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }
        return preg_match('/^[a-z0-9.-]{1,253}$/', $host) ? $host : '';
    }

    public static function normalizePath(string $path): string
    {
        $path = (string) parse_url($path, PHP_URL_PATH);
        $path = rawurldecode($path);
        if ($path === '' || $path[0] !== '/') {
            $path = '/' . $path;
        }
        $path = preg_replace('#/{2,}#', '/', $path) ?? $path;
        return $path === '/' ? '/' : rtrim($path, '/');
    }

    /**
     * Solo un destino terminado en ?{query} conserva la query original, sin recodificarla.
     * Ejemplo: /?{query} → /?lang=en; sin query, queda /. Los demás destinos no cambian.
     * Se omite la query si contiene CR/LF reales para no introducir saltos en Location.
     */
    public static function resolveTarget(string $target, string $query = ''): string
    {
        $suffix = '?{query}';
        if (!str_ends_with($target, $suffix)) {
            return $target;
        }
        $base = substr($target, 0, -strlen($suffix));
        if ($query === '' || strpbrk($query, "\r\n") !== false) {
            return $base;
        }
        return $base . '?' . $query;
    }

    /** Llamado en cada petición web, antes de la caché HTML. */
    public static function handle(): void
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($method !== 'GET' && $method !== 'HEAD') {
            return;
        }
        $host = self::normalizeHost((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') {
            return;
        }
        $file = self::dir() . '/' . $host . '.php';
        if (!is_file($file)) {
            return;
        }
        $map = @include $file;
        if (!is_array($map)) {
            return;
        }
        $path = self::normalizePath((string) ($_SERVER['REQUEST_URI'] ?? '/'));
        if (!isset($map[$path])) {
            return;
        }
        [$code, $target] = $map[$path];
        $code = (int) $code;

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        if ($code === 410) {
            http_response_code(410);
            header('Content-Type: text/html; charset=UTF-8');
            header('X-Robots-Tag: noindex');
            header('Cache-Control: public, max-age=3600');
            echo '<!doctype html><html><head><meta charset="utf-8"><meta name="robots" content="noindex">'
                . '<title>410 Gone</title></head><body><h1>410 Gone</h1><p>This content is no longer available.</p></body></html>';
            exit;
        }
        if (!in_array($code, [301, 302, 308], true) || !is_string($target) || $target === '') {
            return;
        }
        $target = self::resolveTarget($target, (string) ($_SERVER['QUERY_STRING'] ?? ''));
        header('Cache-Control: public, max-age=3600');
        header('Location: ' . $target, true, $code);
        exit;
    }

    /**
     * Redirección 301 puesta desde el editor de un contenido ($ref = 'post:12', 'page:7').
     * Las filas se marcan en `note` con 'editor:{ref}' para poder cambiarlas o quitarlas al guardar.
     */
    public static function editorTarget(int $tenantId, string $ref): string
    {
        try {
            $stmt = \Screenart\Musedock\Database::connect()->prepare('SELECT target_url FROM url_redirects WHERE tenant_id = ? AND note = ? ORDER BY id LIMIT 1');
            $stmt->execute([$tenantId, 'editor:' . $ref]);
            return (string) ($stmt->fetchColumn() ?: '');
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** Destino válido: URL http(s) absoluta o ruta del propio sitio que empiece por «/». */
    public static function cleanTarget(string $target): string
    {
        $target = trim($target);
        if ($target === '' || strlen($target) > 1000) {
            return '';
        }
        if (preg_match('#^https?://#i', $target)) {
            return filter_var($target, FILTER_VALIDATE_URL) ? $target : '';
        }
        return ($target[0] === '/' && !str_starts_with($target, '//') && !preg_match('/\s/', $target)) ? $target : '';
    }

    /**
     * Sustituye las redirecciones del editor de $ref por $paths → $target (301) y regenera el mapa.
     * $target vacío las quita. Ignora las rutas que apuntarían a sí mismas.
     */
    public static function syncEditor(\PDO $pdo, int $tenantId, string $ref, array $paths, string $target): void
    {
        $note = 'editor:' . $ref;
        $target = self::cleanTarget($target);
        $targetPath = $target !== '' ? self::normalizePath($target) : '';
        $hosts = self::hostsForTenant($pdo, $tenantId);
        $targetHost = $target !== '' ? self::normalizeHost((string) parse_url($target, PHP_URL_HOST)) : '';
        $sameSite = $target !== '' && ($target[0] === '/' || in_array($targetHost, $hosts, true));

        $pdo->prepare('DELETE FROM url_redirects WHERE tenant_id = ? AND note = ?')->execute([$tenantId, $note]);
        if ($target !== '') {
            $ins = $pdo->prepare("INSERT INTO url_redirects (tenant_id, source_path, target_url, status_code, note, created_at, updated_at)
                VALUES (?, ?, ?, 301, ?, NOW(), NOW())
                ON CONFLICT (tenant_id, source_path) DO UPDATE SET target_url = EXCLUDED.target_url, status_code = 301, note = EXCLUDED.note, updated_at = NOW()");
            foreach (array_unique(array_map([self::class, 'normalizePath'], $paths)) as $path) {
                if ($path === '/' || ($sameSite && $path === $targetPath)) {
                    continue;
                }
                $ins->execute([$tenantId, $path, $target, $note]);
            }
        }
        self::rebuild($pdo, $tenantId);
    }

    /** Hosts que sirven a un tenant: su dominio y sus alias activos. */
    public static function hostsForTenant(\PDO $pdo, int $tenantId): array
    {
        $hosts = [];
        $stmt = $pdo->prepare('SELECT domain FROM tenants WHERE id = ?');
        $stmt->execute([$tenantId]);
        if ($d = $stmt->fetchColumn()) {
            $hosts[] = (string) $d;
        }
        $stmt = $pdo->prepare("SELECT domain FROM domain_aliases WHERE tenant_id = ? AND status = 'active'");
        $stmt->execute([$tenantId]);
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $d) {
            $hosts[] = (string) $d;
        }
        return array_values(array_unique(array_filter(array_map([self::class, 'normalizeHost'], $hosts))));
    }

    /** Regenera los mapas de un tenant (uno por host). Sin redirecciones, borra los ficheros. */
    public static function rebuild(\PDO $pdo, int $tenantId): array
    {
        $stmt = $pdo->prepare('SELECT source_path, target_url, status_code FROM url_redirects WHERE tenant_id = ? ORDER BY id');
        $stmt->execute([$tenantId]);
        $map = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $map[self::normalizePath($r['source_path'])] = [(int) $r['status_code'], (string) ($r['target_url'] ?? '')];
        }

        $dir = self::dir();
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("No se pudo crear {$dir}");
        }
        $written = [];
        foreach (self::hostsForTenant($pdo, $tenantId) as $host) {
            $file = $dir . '/' . $host . '.php';
            if (!$map) {
                if (is_file($file)) {
                    unlink($file);
                }
                continue;
            }
            $tmp = $file . '.tmp.' . getmypid();
            $php = "<?php\n// Generado por UrlRedirects::rebuild() para el tenant {$tenantId}. No editar: usar cli/url-redirects.php\nreturn "
                . var_export($map, true) . ";\n";
            if (file_put_contents($tmp, $php, LOCK_EX) === false || !rename($tmp, $file)) {
                @unlink($tmp);
                throw new \RuntimeException("No se pudo escribir {$file}");
            }
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($file, true);
            }
            $written[] = $host;
        }
        return $written;
    }
}
