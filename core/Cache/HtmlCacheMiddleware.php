<?php

namespace Screenart\Musedock\Cache;

/**
 * HTML Cache Middleware — Two-phase integration with public/index.php
 *
 * Phase 1 (EARLY): Called after Env::load(), before session/tenant/modules.
 *   → If cached HTML exists on disk for this URL, serve it and exit immediately.
 *   → Skips ALL PHP bootstrap (session, DB, modules, routes) = ~0ms PHP.
 *
 * Phase 2 (LATE): Called after Route::resolve() completes.
 *   → Captures the output buffer, writes it to disk cache, then flushes.
 *
 * The middleware resolves tenant_id from domain using a lightweight DB query
 * (only when needed), avoiding the full TenantResolver bootstrap.
 */
class HtmlCacheMiddleware
{
    /** @var bool Whether output buffering was started for caching */
    private static bool $capturing = false;

    /** @var string|null The URI being processed */
    private static ?string $uri = null;

    /** @var int|null Resolved tenant ID */
    private static ?int $tenantId = null;

    /** @var bool Whether tenant was resolved */
    private static bool $tenantResolved = false;

    /** A null tenant ID only means master after the host has been authorized. */
    private static bool $tenantAllowed = false;

    // =========================================================================
    // Phase 1: Early exit — serve cached HTML before bootstrap
    // =========================================================================

    /**
     * Try to serve a cached HTML file. Call this VERY early in index.php,
     * right after Env::load() and before session_start().
     *
     * If cache hit: sends HTML and calls exit() — nothing else runs.
     * If cache miss: starts output buffering for Phase 2 capture.
     */
    public static function tryServeFromCache(): void
    {
        // Only cache GET/HEAD requests
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            return;
        }

        // Check if cache is enabled (fast: reads from env, no DB)
        if (!self::isEnabledFast()) {
            return;
        }

        // Parse and validate URI
        $uri = self::parseUri();
        if ($uri === null || !HtmlCache::shouldCache($uri)) {
            return;
        }

        // ?page=2, ?q=... cambian el contenido: la caché (indexada por ruta) no vale
        if (!HtmlCache::isCacheableQuery($_GET)) {
            return;
        }

        // Visitante identificado (admin, usuario, cliente, carrito...): página dinámica
        if (self::hasPersonalSession()) {
            return;
        }

        // A cached response must obey the same active-domain policy as TenantResolver.
        $tenantId = self::resolveTenantFast();
        if (!self::$tenantAllowed) {
            return;
        }

        // Skip if this is a cache-warm request (should bypass and regenerate)
        if (isset($_SERVER['HTTP_X_CACHE_BYPASS']) && $_SERVER['HTTP_X_CACHE_BYPASS'] === '1') {
            // Start capturing for warm request
            self::startCapture($uri);
            return;
        }

        // Try to read cache from disk
        $cachePath = HtmlCache::uriToPath($uri, $tenantId, HtmlCache::requestHost());

        if (file_exists($cachePath)) {
            $meta = null;
            // Check TTL from meta file
            $metaPath = $cachePath . '.meta.json';
            if (file_exists($metaPath)) {
                $meta = @json_decode(@file_get_contents($metaPath), true);
                if ($meta && isset($meta['created_at'], $meta['ttl'])) {
                    if (time() > ($meta['created_at'] + $meta['ttl'])) {
                        // Expired — don't serve, fall through to generate
                        @unlink($cachePath);
                        @unlink($metaPath);
                        self::startCapture($uri);
                        return;
                    }
                }
            }

            // Fail closed on missing metadata and on filesystem-key collisions.
            if (!is_array($meta) || ($meta['format_version'] ?? null) !== HtmlCache::FORMAT_VERSION
                || ($meta['uri'] ?? null) !== $uri
                || ($meta['tenant_id'] ?? null) !== $tenantId
                || !isset($meta['created_at'], $meta['ttl'])) {
                self::startCapture($uri);
                return;
            }

            // Idioma: la página cacheada está en el idioma por defecto del sitio; si el
            // visitante pide otro (?lang, cookie o navegador), se genera al momento.
            $wantLang = self::requestedLanguage();
            $cachedLang = isset($meta) && is_array($meta) ? ($meta['lang'] ?? null) : null;
            if ($wantLang !== null && $wantLang !== $cachedLang) {
                self::startCapture($uri);
                return;
            }

            // Copia generada para otro host (www/sin www, alias): sus URLs absolutas
            // apuntan a ese host y las fuentes fallarían por CORS → regenerar
            $cachedHost = isset($meta) && is_array($meta) ? ($meta['host'] ?? null) : null;
            if ($cachedHost !== HtmlCache::requestHost()) {
                self::startCapture($uri);
                return;
            }

            // CACHE HIT — serve directly and exit
            // Analítica: la página vista la registra el navegador (analytics.js, con consentimiento si el RGPD
            // está activo), también en las páginas de la caché. Aquí solo el contador de la entrada del blog,
            // después de entregar la página y solo si cuenta como persona.
            require_once dirname(__DIR__) . '/Analytics/RequestTracker.php';
            $trackVisit = \Screenart\Musedock\Analytics\RequestTracker::shouldTrack();
            $size = filesize($cachePath);
            http_response_code(200);
            header('Content-Type: text/html; charset=UTF-8');
            header('Content-Length: ' . $size);
            foreach (($meta['security_headers'] ?? []) as $securityHeader) {
                if (is_string($securityHeader) && !preg_match('/[\r\n]/', $securityHeader)
                    && preg_match('/\A(?:Content-Security-Policy|X-Frame-Options|X-Content-Type-Options|Referrer-Policy|Permissions-Policy):/i', $securityHeader)) {
                    header($securityHeader);
                }
            }
            if (class_exists(\Screenart\Musedock\Observability\RequestProfiler::class, false)) {
                \Screenart\Musedock\Observability\RequestProfiler::cache('hit', $tenantId);
            }
            header('X-Cache: HIT');
            header('X-Cache-Date: ' . gmdate('D, d M Y H:i:s', filemtime($cachePath)) . ' GMT');

            readfile($cachePath);
            if ($trackVisit) {
                self::trackCachedVisit($tenantId, '');
            }
            exit; // No further PHP execution
        }

        // CACHE MISS — start output buffering for Phase 2
        self::startCapture($uri);
    }

    // =========================================================================
    // Phase 2: Capture output after rendering and cache it
    // =========================================================================

    /**
     * Call this after Route::resolve() completes.
     * Captures the output buffer and writes it to the cache.
     */
    public static function captureAndCache(): void
    {
        if (!self::$capturing) {
            return;
        }

        self::$capturing = false;

        $privateResponse = self::isPrivateResponse(headers_list());
        $html = ob_get_flush();
        if ($privateResponse) return; // Send output to browser AND capture it

        if (empty($html)) {
            return;
        }

        // Only cache successful responses (200 OK)
        $responseCode = http_response_code();
        if ($responseCode !== 200) {
            return;
        }

        // Nada personal: solo se guarda si la sesión sigue siendo de visitante anónimo
        if (!HtmlCache::isAnonymousSession($_SESSION ?? []) || !HtmlCache::isCacheableQuery($_GET)) {
            return;
        }

        // Panel de un tenant con ruta de administración propia (p. ej. /gestion)
        if (function_exists('admin_path')) {
            $adminBase = '/' . trim((string) admin_path(), '/');
            if ($adminBase !== '/' && (self::$uri === $adminBase || str_starts_with(self::$uri, $adminBase . '/'))) {
                return;
            }
        }

        // Don't cache error pages or redirects
        if (headers_sent()) {
            // Check if a Location header was sent (redirect)
            foreach (headers_list() as $header) {
                if (stripos($header, 'Location:') === 0) {
                    return;
                }
            }
        }

        // Don't cache non-HTML responses
        $contentType = null;
        foreach (headers_list() as $header) {
            if (stripos($header, 'Content-Type:') === 0) {
                $contentType = strtolower(trim(substr($header, 13)));
                break;
            }
        }
        if ($contentType && !str_contains($contentType, 'text/html')) {
            return;
        }

        // La copia en caché no conserva cabeceras: una respuesta con X-Robots-Tag (p. ej. noindex de un listado
        // vacío) se serviría luego sin ella, así que no se guarda
        foreach (headers_list() as $header) {
            if (stripos($header, 'X-Robots-Tag:') === 0) {
                return;
            }
        }

        // Resolve tenant ID (may already be resolved by now via globals)
        $tenantId = self::$tenantId;
        if ($tenantId === null && isset($GLOBALS['tenant']['id'])) {
            $tenantId = (int) $GLOBALS['tenant']['id'];
        }

        // Determine tags based on URI
        $tags = self::guessTags(self::$uri, $tenantId);

        // Add cache generation comment to HTML
        $cacheComment = "\n<!-- Cached by MuseDock HtmlCache | " . gmdate('Y-m-d H:i:s') . " UTC -->";
        $htmlWithComment = self::withoutSessionSecrets($html) . $cacheComment;

        // Solo se cachea la versión en el idioma por defecto (la que ve quien no pide
        // otro idioma). Las demás se generan siempre, así nunca se mezclan idiomas.
        $lang = function_exists('detectLanguage') ? detectLanguage() : null;
        $urlLang = \Screenart\Musedock\Services\LanguageUrl::prefixLanguage();
        if ($lang !== null && function_exists('site_default_language') && $lang !== ($urlLang ?? site_default_language())) {
            return;
        }

        // Write to cache (HtmlCache handles locks and atomic writes)
        HtmlCache::put(self::$uri, $htmlWithComment, $tenantId, $tags, 0, $lang, HtmlCache::requestHost());

        // Add cache MISS header (already sent via ob_get_flush, but useful for logs)
        if (!headers_sent()) {
            header('X-Cache: MISS');
        }
    }

    // =========================================================================
    // Internal helpers
    // =========================================================================

    /**
     * Start output buffering to capture the page output.
     */
    private static function startCapture(string $uri): void
    {
        self::$uri = $uri;
        self::$capturing = true;
        if (class_exists(\Screenart\Musedock\Observability\RequestProfiler::class, false)) {
            \Screenart\Musedock\Observability\RequestProfiler::cache('miss');
        }
        ob_start();
    }

    private static function isPrivateResponse(array $headers): bool
    {
        foreach ($headers as $header) {
            if (preg_match('/^Cache-Control:.*(?:private|no-store|no-cache)/i', $header)
                || stripos($header, 'Location:') === 0) {
                return true;
            }
            // A fresh anonymous PHP session is not shared: the cache stores HTML
            // only, never Set-Cookie. Other cookies may carry personalized state.
            if (stripos($header, 'Set-Cookie:') === 0
                && !preg_match('/\ASet-Cookie:\s*' . preg_quote(session_name() ?: 'PHPSESSID', '/') . '=/i', $header)) {
                return true;
            }
        }
        return false;
    }

    private static function withoutSessionSecrets(string $html): string
    {
        // A cache entry must never publish its originating visitor's token/ID.
        // The shared script refreshes forms on every theme before submission.
        $removed = false;
        foreach ([$_SESSION['_csrf_token'] ?? null, session_id()] as $secret) {
            if (is_string($secret) && strlen($secret) >= 24 && str_contains($html, $secret)) {
                $html = str_replace($secret, '', $html);
                $removed = true;
            }
        }
        if ($removed) {
            $script = '<script src="/assets/js/csrf-cache.js?v=20261130" defer></script>';
            $end = strripos($html, '</body>');
            $html = $end === false ? $html . $script : substr_replace($html, $script, $end, 0);
        }
        return $html;
    }

    /**
     * Idioma que pide el visitante, sin abrir sesión: ?lang, cookie «lang» o el
     * idioma principal del navegador. null si no indica ninguno.
     */
    private static function requestedLanguage(): ?string
    {
        // /en/...: el idioma lo fija la URL
        if (preg_match('#^/([a-z]{2})(/|$)#', (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), $m)) {
            return $m[1];
        }
        foreach ([$_GET['lang'] ?? null, $_COOKIE['lang'] ?? null] as $value) {
            if (is_string($value) && preg_match('/^[a-z]{2}$/', $value)) {
                return $value;
            }
        }
        $browser = strtolower(substr((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 2));

        return preg_match('/^[a-z]{2}$/', $browser) ? $browser : null;
    }

    /**
     * Fast check if HTML cache is enabled (env-only, no DB hit).
     */
    private static function isEnabledFast(): bool
    {
        $val = getenv('HTML_CACHE_ENABLED');
        if ($val !== false) {
            return filter_var($val, FILTER_VALIDATE_BOOLEAN);
        }

        if (isset($_ENV['HTML_CACHE_ENABLED'])) {
            return filter_var($_ENV['HTML_CACHE_ENABLED'], FILTER_VALIDATE_BOOLEAN);
        }

        // If not set in env, we can't know without DB — assume disabled
        // (The setting() function isn't available this early)
        return false;
    }

    /**
     * Parse and clean the request URI.
     */
    private static function parseUri(): ?string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        // Only an origin-form request target is cacheable. parse_url('//host')
        // treats it as an authority, whereas trimming slashes would cache '/host'.
        if (!str_starts_with($uri, '/') || str_starts_with($uri, '//')
            || preg_match('/[\\\\\x00-\x20\x7f]/', $uri)) {
            return null;
        }

        // Strip query string
        $pos = strpos($uri, '?');
        if ($pos !== false) {
            $uri = substr($uri, 0, $pos);
        }

        // Normalize
        $uri = '/' . trim($uri, '/');
        if ($uri !== '/') {
            $uri = rtrim($uri, '/');
        }

        // Basic security: no path traversal
        if (strpos(rawurldecode($uri), '..') !== false
            || preg_match('/[\\\\\x00-\x20\x7f]/', rawurldecode($uri))) {
            return null;
        }

        return $uri;
    }

    /**
     * Check if the request has admin session cookies (without starting a session).
     */
    private static function hasPersonalSession(): bool
    {
        // «Recordarme» u otras cookies de acceso: visitante identificado
        foreach (array_keys($_COOKIE) as $cookie) {
            if (stripos((string) $cookie, 'remember') !== false) {
                return true;
            }
        }

        // Do not open a session before SessionSecurity configures strict mode and
        // secure cookies. Any session or Authorization header requires full bootstrap.
        $sessionName = session_name() ?: 'PHPSESSID';
        return array_key_exists($sessionName, $_COOKIE)
            || !empty($_SERVER['HTTP_AUTHORIZATION'])
            || !empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])
            || !HtmlCache::isAnonymousSession($_SESSION ?? []);
    }

    /**
     * Registra en la analítica una visita servida desde caché, ya entregada la página
     * (fastcgi_finish_request): no añade espera al visitante.
     */
    private static function trackCachedVisit(?int $tenantId, string $visitorId): void
    {
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            require_once dirname(__DIR__, 2) . '/vendor/autoload.php';
            if (\Screenart\Musedock\Analytics\RequestTracker::countsAsHuman()) {
                \Screenart\Musedock\Analytics\RequestTracker::countBlogView($tenantId, $_SERVER['REQUEST_URI'] ?? '/');
            }
        } catch (\Throwable $e) {
            error_log('HtmlCache analytics: ' . $e->getMessage());
        }
    }

    /**
     * Resolve tenant ID from the current domain using a lightweight DB query.
     * Does NOT use TenantResolver or TenantService — minimal overhead.
     */
    private static function resolveTenantFast(): ?int
    {
        if (self::$tenantResolved) {
            return self::$tenantId;
        }

        self::$tenantResolved = true;

        $host = HtmlCache::requestHost();
        if ($host === '' || !preg_match('/\A[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?\z/D', $host)) {
            return null;
        }

        // Check if multi-tenant is enabled
        $multiTenant = getenv('MULTI_TENANT_ENABLED');
        if ($multiTenant === false) {
            $multiTenant = $_ENV['MULTI_TENANT_ENABLED'] ?? null;
        }
        if ($multiTenant === null || $multiTenant === false) {
            return null; // DB-only configuration cannot be authorized before bootstrap.
        }
        if (!filter_var($multiTenant, FILTER_VALIDATE_BOOLEAN)) {
            self::$tenantId = null;
            self::$tenantAllowed = true;
            return null;
        }

        // Normalize www: strip www. prefix for consistent matching
        $normalizedHost = preg_replace('/^www\./i', '', $host);

        // Check if this is the main domain (= master, no tenant)
        $mainDomain = getenv('MAIN_DOMAIN');
        if ($mainDomain === false) {
            $mainDomain = $_ENV['MAIN_DOMAIN'] ?? '';
        }
        $normalizedMain = preg_replace('/^www\./i', '', strtolower((string) $mainDomain));

        // Lightweight DB query to resolve tenant from domain
        try {
            $config = require dirname(__DIR__, 2) . '/config/config.php';
            $db = $config['db'] ?? [];

            $driver = strtolower($db['driver'] ?? 'mysql');
            $dbHost = $db['host'] ?? 'localhost';
            $dbName = $db['name'] ?? '';
            $dbUser = $db['user'] ?? '';
            $dbPass = $db['pass'] ?? '';
            $dbPort = $db['port'] ?? null;

            if ($driver === 'pgsql' || $driver === 'postgresql' || $driver === 'postgres') {
                $dsn = "pgsql:host={$dbHost};dbname={$dbName}" . ($dbPort ? ";port={$dbPort}" : '');
            } else {
                $dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4" . ($dbPort ? ";port={$dbPort}" : '');
            }

            // Conexión compartida con el resto de la petición (Database::connect() la adopta)
            if (!(($GLOBALS['__musedock_pdo'] ?? null) instanceof \PDO)) {
                $GLOBALS['__musedock_pdo'] = new \PDO($dsn, $dbUser, $dbPass, [
                    \PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION,
                    \PDO::ATTR_TIMEOUT => 2,
                ]);
            }
            $pdo = $GLOBALS['__musedock_pdo'];
            if (class_exists(\Screenart\Musedock\Observability\RequestProfiler::class, false)) {
                \Screenart\Musedock\Observability\RequestProfiler::attach($pdo);
            }

            // Try tenants table first (exact match or without www)
            $alternateHost = str_starts_with($host, 'www.') ? $normalizedHost : 'www.' . $host;
            $stmt = $pdo->prepare("SELECT id, status FROM tenants WHERE domain IN (?, ?) ORDER BY CASE WHEN domain = ? THEN 0 ELSE 1 END LIMIT 1");
            $stmt->execute([$host, $alternateHost, $host]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($row) {
                self::$tenantId = (int) $row['id'];
                self::$tenantAllowed = $row['status'] === 'active';
                return self::$tenantId;
            }

            // Try domain_aliases table
            try {
                $stmt = $pdo->prepare("SELECT t.id AS tenant_id, t.status FROM domain_aliases a JOIN tenants t ON t.id = a.tenant_id WHERE a.status = 'active' AND a.domain IN (?, ?) LIMIT 1");
                $stmt->execute([$host, $normalizedHost]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            } catch (\PDOException $e) {
                // Aliases are optional in older schemas; other failures bypass cache.
                $state = (string) $e->getCode();
                if ($state !== '42S02' && $state !== '42P01'
                    && !($state === 'HY000' && str_contains($e->getMessage(), 'no such table'))) {
                    throw $e;
                }
                $row = false;
            }

            if ($row) {
                self::$tenantId = (int) $row['tenant_id'];
                self::$tenantAllowed = $row['status'] === 'active';
                return self::$tenantId;
            }

            self::$tenantAllowed = $normalizedMain !== '' && $normalizedHost === $normalizedMain;

        } catch (\Throwable $e) {
            // If DB fails, we can't resolve tenant — skip caching
            error_log("HtmlCacheMiddleware: tenant resolution failed: " . $e->getMessage());
        }

        self::$tenantId = null;
        return null;
    }

    /**
     * Guess cache tags based on the URI pattern.
     */
    private static function guessTags(string $uri, ?int $tenantId): array
    {
        $tags = [];

        if ($uri === '/') {
            $tags[] = 'home';
        }

        // Detect blog prefix for this tenant
        $blogPrefix = null;
        $pagePrefix = null;

        if (function_exists('blog_prefix')) {
            $blogPrefix = blog_prefix();
        }
        if (function_exists('page_prefix')) {
            $pagePrefix = page_prefix();
        }

        // Match against blog prefix
        if ($blogPrefix && str_starts_with(ltrim($uri, '/'), $blogPrefix)) {
            $tags[] = 'blog';
            $rest = trim(substr($uri, strlen($blogPrefix) + 1), '/');
            if (empty($rest) || preg_match('#^page/\d+$#', $rest)) {
                $tags[] = 'blog-list';
            }
        }

        // Match against page prefix
        if ($pagePrefix && str_starts_with(ltrim($uri, '/'), $pagePrefix)) {
            $tags[] = 'pages';
        }

        if (HtmlCache::isBlogArchive($uri)) {
            $tags[] = 'blog';
            $tags[] = 'blog-list';
        }

        // Sin prefijo de blog, /blog (y /en/blog) sigue siendo el listado de entradas
        if ($blogPrefix === '' && preg_match('#^(?:/[a-z]{2})?/blog/?$#', (string) parse_url($uri, PHP_URL_PATH))) {
            $tags[] = 'blog';
            $tags[] = 'blog-list';
        }

        // If no prefix matched and not homepage, it could be either
        if (empty($tags) && $uri !== '/') {
            $tags[] = 'content';
        }

        return $tags;
    }
}
