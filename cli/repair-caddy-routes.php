<?php
/**
 * Repair Caddy Routes — Recreates missing routes for all tenants with custom domains.
 *
 * IMPORTANT: This script collects ALL missing routes first, then applies them
 * in a SINGLE API call. This prevents Caddy from canceling certificate obtainment
 * due to repeated config changes (context canceled).
 *
 * Usage: php cli/repair-caddy-routes.php [--dry-run]
 */

define('APP_ROOT', realpath(__DIR__ . '/..'));

require_once APP_ROOT . '/vendor/autoload.php';

// Bootstrap env
$envFile = APP_ROOT . '/.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        if (str_contains($line, '=')) {
            [$key, $value] = explode('=', $line, 2);
            $_ENV[trim($key)] = trim($value);
            putenv(trim($key) . '=' . trim($value));
        }
    }
}

// Corriendo como el usuario caddy (ExecStartPost de Caddy, o el hook de relevo
// de MuseDock Panel), el .env de la app no es legible (640 del hosting), y con
// razón: lleva todas sus credenciales. Para ese caso, un fichero aparte solo con
// la conexión de un usuario de PostgreSQL de SOLO LECTURA sobre las tablas que
// este script consulta (tenants, domain_aliases, domain_redirects).
if (($_ENV['DB_USER'] ?? '') === '') {
    $repairEnv = getenv('CADDY_REPAIR_ENV') ?: '/etc/musedock/cms-caddy-repair.env';
    if (is_readable($repairEnv)) {
        foreach (file($repairEnv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
            [$key, $value] = explode('=', $line, 2);
            if (preg_match('/^DB_(HOST|PORT|NAME|USER|PASS)$/', trim($key))) {
                $_ENV[trim($key)] = trim($value);
            }
        }
    }
}

$dryRun = in_array('--dry-run', $argv ?? []);

echo "=== Caddy Routes Repair Tool ===\n";
echo $dryRun ? "[DRY-RUN MODE]\n\n" : "\n";

// Database connection
$dbHost = $_ENV['DB_HOST'] ?? 'localhost';
$dbPort = $_ENV['DB_PORT'] ?? '5432';
$dbName = $_ENV['DB_NAME'] ?? '';
$dbUser = $_ENV['DB_USER'] ?? '';
$dbPass = $_ENV['DB_PASS'] ?? '';

try {
    $pdo = new PDO("pgsql:host={$dbHost};port={$dbPort};dbname={$dbName}", $dbUser, $dbPass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    // exit 0 on purpose: as an ExecStartPost hook, exiting non-zero makes
    // systemd kill Caddy. A database that is down must never take the web
    // server down with it — Caddy keeps serving its resumed config.
    echo "AVISO: No se pudo conectar a la BD: {$e->getMessage()}\n";
    echo "       No se reparan rutas en este arranque. Caddy NO se detiene por esto.\n";
    exit(0);
}

// Caddy API
$caddyApi = $_ENV['CADDY_API_URL'] ?? 'http://localhost:2019';

// Helper: Caddy API request
/**
 * www.$d solo si se pide y tiene sentido: raíz del dominio (ejemplo.com, ejemplo.org.es)
 * o subdominio cuyo www existe en el DNS (misma regla que CaddyService::wwwAllowed y el
 * panel). Antes se añadía a subdominios sin DNS y Caddy intentaba sacarles certificado.
 */
function wwwOk(string $d, $requested = true): bool {
    if (!$requested) return false;
    $d = strtolower(rtrim($d, '.'));
    if ($d === '' || str_starts_with($d, 'www.')) return false;
    $parts = explode('.', $d);
    $second = ['com', 'org', 'net', 'edu', 'gob', 'gov', 'nom', 'co', 'ac', 'or', 'ne', 'go', 'ltd', 'plc', 'me'];
    if (count($parts) <= 2 || (count($parts) === 3 && in_array($parts[1], $second, true) && strlen($parts[2]) === 2)) return true;
    static $dns = [];
    return $dns[$d] ??= (bool)(@dns_get_record("www.{$d}", DNS_A) ?: @dns_get_record("www.{$d}", DNS_CNAME));
}

/**
 * Llamada a la API de Caddy. Devuelve code, body y etag (Caddy 2.x lo da en los GET de /config/).
 * Auditoría 2026-11-30: $ifMatch = ETag de una lectura previa; si la config cambió entretanto,
 * Caddy responde 412 y no se pisa lo que otro (panel, cluster-worker, web) acabe de escribir.
 */
function caddyRequest(string $method, string $path, $body = null, string $ifMatch = ''): array {
    global $caddyApi;
    $etag = '';
    $ch = curl_init("{$caddyApi}{$path}");
    $headers = [];
    $opts = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
        CURLOPT_HEADERFUNCTION => static function ($ch, string $line) use (&$etag): int {
            if (stripos($line, 'etag:') === 0) {
                $etag = trim(substr($line, 5));
            }
            return strlen($line);
        }];
    if ($method !== 'GET') {
        $opts[CURLOPT_CUSTOMREQUEST] = $method;
    }
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = is_string($body) ? $body : json_encode($body);
        $headers[] = 'Content-Type: application/json';
    }
    if ($ifMatch !== '') {
        $headers[] = 'If-Match: ' . $ifMatch;
    }
    if ($headers) {
        $opts[CURLOPT_HTTPHEADER] = $headers;
    }
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $resp, 'etag' => $etag];
}

/** Auditoría 2026-11-30: conjunto de hosts que sirve srv0 (para comprobar que no se pierde ninguno). */
function srv0HostSet(string $routesJson): array {
    $hosts = [];
    foreach (json_decode($routesJson, false) ?: [] as $r) {
        foreach (routeHostsObj($r) as $h) {
            $hosts[$h] = true;
        }
    }
    return $hosts;
}

/**
 * Merge existing routes (raw JSON) with new routes (PHP arrays) preserving
 * empty JSON objects ({}) that json_decode($str, true) turns into PHP [].
 * Strategy: keep existing routes as raw JSON fragments, encode new routes,
 * and concatenate them into a valid JSON array string.
 */
function buildMergedRoutesJson(string $existingRoutesJson, array $newRoutes): string {
    // Rutas marcadas '__before' (hosts que ya sirve otra ruta, p. ej. un hosting del panel): van justo delante de la
    // primera ruta existente que sirve alguno de esos hosts. Se decodifica como objetos para conservar los {} vacíos.
    $before = array_values(array_filter($newRoutes, fn ($r) => !empty($r['__before'])));
    if ($before) {
        $newRoutes = array_values(array_filter($newRoutes, fn ($r) => empty($r['__before'])));
        $existing = json_decode($existingRoutesJson, false);
        if (is_array($existing)) {
            foreach ($before as $route) {
                $wanted = array_flip($route['__before']);
                unset($route['__before']);
                $at = null;
                foreach ($existing as $i => $er) {
                    foreach (routeHostsObj($er) as $h) {
                        if (isset($wanted[$h]) && !isRedirectRouteObj($er)) {
                            $at = $i;
                            break 2;
                        }
                    }
                }
                $obj = json_decode(json_encode($route), false);
                if ($at === null) {
                    $existing[] = $obj;
                } else {
                    array_splice($existing, $at, 0, [$obj]);
                }
            }
            $existingRoutesJson = json_encode($existing, JSON_UNESCAPED_SLASHES);
        } else {
            foreach ($before as $route) {
                unset($route['__before']);
                $newRoutes[] = $route;
            }
        }
    }
    // Las rutas marcadas '__first' (redirects sobre hosts de tenants) van al principio de la lista
    $first = array_values(array_filter($newRoutes, fn ($r) => !empty($r['__first'])));
    $rest = array_values(array_filter($newRoutes, fn ($r) => empty($r['__first'])));
    $strip = static function (array $routes): array { foreach ($routes as &$r) { unset($r['__first'], $r['__before']); } return $routes; };
    $first = $strip($first);
    $newRoutes = $strip($rest);
    $existingRoutesJson = trim($existingRoutesJson);
    if ($first) {
        $firstInner = trim(substr(json_encode($first), 1, -1));
        $existingInner = trim(substr($existingRoutesJson, 1, -1));
        $existingRoutesJson = '[' . $firstInner . ($existingInner !== '' ? ',' . $existingInner : '') . ']';
    }
    // Strip outer brackets
    $inner = substr($existingRoutesJson, 1, -1);
    $inner = trim($inner);

    $newJson = json_encode($newRoutes);
    // Strip outer brackets from new routes
    $newInner = substr($newJson, 1, -1);
    $newInner = trim($newInner);

    if ($inner === '' && $newInner === '') return '[]';
    if ($inner === '') return "[{$newInner}]";
    if ($newInner === '') return "[{$inner}]";

    return "[{$inner},{$newInner}]";
}

/** Hosts exactos de una ruta decodificada como objeto. */
function routeHostsObj($route): array {
    $out = [];
    foreach ((array) ($route->match ?? []) as $m) {
        foreach ((array) ($m->host ?? []) as $h) {
            $out[] = strtolower((string) $h);
        }
    }
    return $out;
}

/** ¿Es una redirección (static_response con Location)? Esas deben seguir delante de la ruta del tenant. */
function isRedirectRouteObj($route): bool {
    $h = $route->handle[0] ?? null;
    return is_object($h) && ($h->handler ?? '') === 'static_response' && isset($h->headers->Location);
}

/** Destino y código de una redirección, sin esquema ni barra final, para comparar. '' si no es una redirección. */
function redirectSignature($route): string {
    if (!is_object($route) || !isRedirectRouteObj($route)) return '';
    $loc = (string) (((array) $route->handle[0]->headers->Location)[0] ?? '');
    return (string) ($route->handle[0]->status_code ?? 301) . ' ' . strtolower(rtrim(preg_replace('#^https?://#i', '', $loc), '/'));
}

/** La lista de rutas sin las de esos @id. Se decodifica como objetos para conservar los {} vacíos. */
function dropRoutesById(string $routesJson, array $ids): string {
    if (!$ids) return $routesJson;
    $list = json_decode($routesJson, false);
    if (!is_array($list)) return $routesJson;
    return json_encode(array_values(array_filter($list, static fn ($r) => !isset($ids[(string) ($r->{'@id'} ?? '')]))), JSON_UNESCAPED_SLASHES);
}

// Check Caddy API — wait for it to come up instead of giving up immediately.
// This script runs as an ExecStartPost hook, so it can start before Caddy has
// finished binding its admin endpoint. Retry for a bounded window first.
$check = ['code' => 0];
$maxWaitSeconds = 30;
for ($i = 0; $i < $maxWaitSeconds; $i++) {
    $check = caddyRequest('GET', '/config/');
    if ($check['code'] >= 200 && $check['code'] < 400) break;
    sleep(1);
}

if ($check['code'] < 200 || $check['code'] >= 400) {
    // IMPORTANT: exit 0, not 1.
    // systemd kills the whole service when a non-prefixed ExecStartPost fails.
    // A missing admin API means Caddy is not up — that is not this script's
    // fault, and killing Caddy over it creates a restart loop that takes every
    // site down (exactly what happened on 2026-07-17). Report and step aside.
    echo "AVISO: Caddy API no disponible en {$caddyApi} tras {$maxWaitSeconds}s (HTTP {$check['code']}).\n";
    echo "       No se reparan rutas en este arranque. Caddy NO se detiene por esto.\n";
    exit(0);
}
echo "Caddy API: OK ({$caddyApi})\n";

// Get existing routes — keep raw JSON to preserve empty objects ({})
$routesResp = caddyRequest('GET', '/config/apps/http/servers/srv0/routes');
// Auditoría 2026-11-30: si la lectura falla (timeout, 5xx, JSON roto) NO se sigue: antes quedaba
// '[]' y el PATCH final sustituía TODAS las rutas solo por las «que faltaban» (borraba el resto).
// Solo un srv0 confirmado vacío (200 con [] o null) se trata como vacío.
$routesBody = trim((string)($routesResp['body'] ?? ''));
$routesDecoded = json_decode($routesBody === '' ? 'null' : $routesBody, false);
if ($routesResp['code'] !== 200 || json_last_error() !== JSON_ERROR_NONE || !($routesDecoded === null || is_array($routesDecoded))) {
    echo "AVISO: no se pudieron leer las rutas de srv0 (HTTP {$routesResp['code']}). No se toca nada en esta pasada.\n";
    exit(0);
}
$existingRoutesRaw = is_array($routesDecoded) ? $routesBody : '[]';
$existingRoutesEtag = (string)($routesResp['etag'] ?? '');
$existingRoutes = json_decode($existingRoutesRaw, true) ?: [];

$existingRouteIds = [];
foreach ($existingRoutes as $route) {
    if (isset($route['@id'])) {
        $existingRouteIds[] = $route['@id'];
    }
}
echo "Rutas existentes en Caddy: " . count($existingRoutes) . " (" . count($existingRouteIds) . " con @id)\n";

// Rutas que existen pero ya no dicen lo mismo que la base de datos (@id => true): se quitan en el mismo cambio.
// 2026-12-30: Filemon guardaba «investigaciondeartesorientales.com → .net», retirada del CMS meses atrás, y la de
// «.net → .com» vigente: bucle al tomar el mando. Antes solo se miraba si la ruta existía.
$dropIds = [];
$existingById = [];
foreach (json_decode($existingRoutesRaw, false) ?: [] as $er) {
    if (isset($er->{'@id'})) $existingById[(string) $er->{'@id'}] ??= $er;
}

$servedByOthers = [];
foreach (json_decode($existingRoutesRaw, false) ?: [] as $er) {
    if (!isRedirectRouteObj($er)) {
        foreach (routeHostsObj($er) as $h) {
            $servedByOthers[$h] = true;
        }
    }
}

// ═══════════════════════════════════════════════════════
// PHASE 1: COLLECT all missing routes (no API calls yet)
// ═══════════════════════════════════════════════════════

$missingRoutes = []; // Routes to add in batch
$repaired = 0;
$skipped = 0;
$errors = 0;
$panelRepaired = 0;

// Document root for CMS tenants
$documentRoot = '/var/www/vhosts/musedock.com/httpdocs/public';
$phpFpmSocket = 'unix//run/php/php8.3-fpm-musedock.sock';

// --- CMS Tenants ---
$stmt = $pdo->query("SELECT id, name, domain, caddy_route_id, caddy_status, include_www FROM tenants WHERE status = 'active' AND is_subdomain = 0 ORDER BY id");
$tenants = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "Tenants con dominio propio: " . count($tenants) . "\n\n";

foreach ($tenants as $tenant) {
    $domain = $tenant['domain'];
    // Sin caddy_route_id (tenant creado sin pasar por el Domain Manager) se usa el nombre de siempre
    // (CaddyService::generateRouteId): con un @id vacío nunca se encontraba y se añadía otra copia en cada pasada.
    $routeId = trim((string) $tenant['caddy_route_id']) ?: 'route_' . preg_replace('/[^a-z0-9]/', '_', strtolower($domain));

    if (in_array($routeId, $existingRouteIds, true)) {
        echo "  [OK]  {$domain} — ruta '{$routeId}' existe\n";
        $skipped++;
        continue;
    }

    echo "  [MISS] {$domain} — ruta '{$routeId}' NO existe en Caddy\n";

    // Get aliases for this tenant
    $aliasStmt = $pdo->prepare("SELECT domain, include_www FROM domain_aliases WHERE tenant_id = :tid AND status IN ('active', 'pending')");
    $aliasStmt->execute(['tid' => $tenant['id']]);
    $aliases = $aliasStmt->fetchAll(PDO::FETCH_ASSOC);

    // Build host list
    $hosts = [$domain];
    if (wwwOk($domain, $tenant['include_www'])) $hosts[] = 'www.' . $domain;
    foreach ($aliases as $alias) {
        $hosts[] = $alias['domain'];
        if (wwwOk($alias['domain'], $alias['include_www'])) $hosts[] = 'www.' . $alias['domain'];
    }

    // Si otra ruta ya sirve alguno de estos nombres (p. ej. el hosting del panel con la web antigua), al final
    // quedaría tapada: se inserta delante de ella.
    $shadowed = array_values(array_filter($hosts, fn ($h) => isset($servedByOthers[strtolower($h)])));

    // Build route config (same as CaddyService::generateCaddyConfig)
    $missingRoutes[] = [
        '__before' => $shadowed,
        '@id' => $routeId,
        'match' => [['host' => $hosts]],
        'terminal' => true,
        'handle' => [[
            'handler' => 'subroute',
            'routes' => [
                ['handle' => [
                    ['handler' => 'vars', 'root' => $documentRoot],
                    ['handler' => 'headers', 'response' => [
                        'deferred' => true,
                        'delete' => ['Server', 'X-Powered-By'],
                        'set' => [
                            'Referrer-Policy' => ['strict-origin-when-cross-origin'],
                            'Strict-Transport-Security' => ['max-age=31536000; includeSubDomains; preload'],
                            'X-Content-Type-Options' => ['nosniff'],
                            'X-Frame-Options' => ['SAMEORIGIN'],
                            'X-Xss-Protection' => ['1; mode=block'],
                        ]
                    ]]
                ]],
                ['group' => 'group0', 'match' => [['file' => ['try_files' => ['{http.request.uri.path}', '{http.request.uri.path}/']]]], 'handle' => [['handler' => 'rewrite', 'uri' => '{http.matchers.file.relative}']]],
                ['group' => 'group0', 'match' => [['file' => ['try_files' => ['/index.php']]]], 'handle' => [['handler' => 'rewrite', 'uri' => '{http.matchers.file.relative}?{http.request.uri.query}']]],
                ['match' => [['path' => ['*.jpg','*.jpeg','*.png','*.gif','*.webp','*.svg','*.ico','*.woff','*.woff2','*.ttf','*.eot']]], 'handle' => [['handler' => 'headers', 'response' => ['set' => ['Cache-Control' => ['public, max-age=31536000, immutable']]]]]],
                ['match' => [['path' => ['*.css','*.js']]], 'handle' => [['handler' => 'headers', 'response' => ['set' => ['Cache-Control' => ['public, max-age=2592000']]]]]],
                ['handle' => [['handler' => 'encode', 'encodings' => ['gzip' => (object)[], 'zstd' => (object)[]], 'prefer' => ['gzip', 'zstd']]]],
                ['match' => [['path' => ['*.env','*.htaccess','*.htpasswd','*.log','*.ini','*.json','*.lock','*.sql','*.md','*.sh','*.bak','*.old','*.backup','*.swp','*.dist','*.yml','*.yaml','composer.json','composer.lock','package.json','package-lock.json'], 'path_regexp' => ['name' => 'git', 'pattern' => '/\\.git']]], 'handle' => [['handler' => 'static_response', 'status_code' => 403]]],
                ['match' => [['path_regexp' => ['name' => 'hidden', 'pattern' => '/\\..+']]], 'handle' => [['handler' => 'static_response', 'status_code' => 403]]],
                ['match' => [['file' => ['try_files' => ['{http.request.uri.path}/index.php']], 'not' => [['path' => ['*/']]]]], 'handle' => [['handler' => 'static_response', 'status_code' => 308, 'headers' => ['Location' => ['{http.request.orig_uri.path}/{http.request.orig_uri.prefixed_query}']]]]],
                ['match' => [['file' => ['split_path' => ['.php'], 'try_files' => ['{http.request.uri.path}', '{http.request.uri.path}/index.php', 'index.php'], 'try_policy' => 'first_exist_fallback']]], 'handle' => [['handler' => 'rewrite', 'uri' => '{http.matchers.file.relative}']]],
                ['match' => [['path' => ['*.php']]], 'handle' => [['handler' => 'reverse_proxy', 'transport' => ['protocol' => 'fastcgi', 'root' => $documentRoot, 'split_path' => ['.php'], 'env' => ['APP_ENV' => 'production']], 'upstreams' => [['dial' => $phpFpmSocket]]]]],
                ['handle' => [['handler' => 'file_server', 'hide' => ['.git', '.env', '.htaccess', '/etc/caddy/Caddyfile']]]],
            ],
            'errors' => ['routes' => [['handle' => [
                ['handler' => 'rewrite', 'uri' => '/index.php?_error={http.error.status_code}'],
                ['handler' => 'reverse_proxy', 'transport' => ['protocol' => 'fastcgi', 'root' => $documentRoot, 'split_path' => ['.php']], 'upstreams' => [['dial' => $phpFpmSocket]]]
            ]]]]
        ]],
    ];

    echo "         [QUEUED] Ruta preparada: {$routeId}" . (count($aliases) ? " + " . count($aliases) . " alias" : "") . "\n";
    $repaired++;
}

// --- CMS Subdomain tenants with custom domain aliases ---
// These are *.musedock.com tenants that have custom domain aliases (e.g. ejemplo.es → ejemplo.musedock.com)
// They get their own Caddy route when aliases are added via upsertDomainWithAliases()
echo "\n--- CMS Subdomain Tenants with Aliases ---\n";
try {
    $stmt = $pdo->query("
        SELECT t.id, t.name, t.domain AS tenant_domain, t.caddy_route_id, t.include_www
        FROM tenants t
        WHERE t.is_subdomain = 1 AND t.status = 'active'
        AND EXISTS (SELECT 1 FROM domain_aliases da WHERE da.tenant_id = t.id AND da.status IN ('active','pending') AND da.is_subdomain = 0)
        ORDER BY t.id
    ");
    $subTenantsWithAliases = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "Subdomain tenants con aliases: " . count($subTenantsWithAliases) . "\n";

    foreach ($subTenantsWithAliases as $st) {
        // Sin caddy_route_id no se reponía nunca su ruta: el nombre de siempre, como arriba.
        $stRouteId = trim((string) $st['caddy_route_id']) ?: 'route_' . preg_replace('/[^a-z0-9]/', '_', strtolower($st['tenant_domain']));

        if (in_array($stRouteId, $existingRouteIds)) {
            echo "  [OK]  {$st['tenant_domain']} — ruta '{$stRouteId}' existe\n";
            $skipped++;
            continue;
        }

        // Get all aliases for this tenant
        $aliasStmt = $pdo->prepare("SELECT domain, include_www FROM domain_aliases WHERE tenant_id = :tid AND status IN ('active', 'pending')");
        $aliasStmt->execute(['tid' => $st['id']]);
        $aliases = $aliasStmt->fetchAll(PDO::FETCH_ASSOC);

        // Build host list: tenant domain + www + all aliases + www
        $hosts = [$st['tenant_domain']];
        if (wwwOk($st['tenant_domain'], $st['include_www'])) $hosts[] = 'www.' . $st['tenant_domain'];
        foreach ($aliases as $alias) {
            $hosts[] = $alias['domain'];
            if (wwwOk($alias['domain'], $alias['include_www'])) $hosts[] = 'www.' . $alias['domain'];
        }

        $aliasNames = array_map(fn($a) => $a['domain'], $aliases);
        echo "  [MISS] {$st['tenant_domain']} + aliases: " . implode(', ', $aliasNames) . "\n";

        $missingRoutes[] = [
            // Un alias que aún sirve otra ruta (p. ej. el hosting del panel con la web antigua) quedaría tapado al final
            '__before' => array_values(array_filter($hosts, fn ($h) => isset($servedByOthers[strtolower($h)]))),
            '@id' => $stRouteId,
            'match' => [['host' => $hosts]],
            'terminal' => true,
            'handle' => [[
                'handler' => 'subroute',
                'routes' => [
                    ['handle' => [
                        ['handler' => 'vars', 'root' => $documentRoot],
                        ['handler' => 'headers', 'response' => [
                            'deferred' => true,
                            'delete' => ['Server', 'X-Powered-By'],
                            'set' => [
                                'Referrer-Policy' => ['strict-origin-when-cross-origin'],
                                'Strict-Transport-Security' => ['max-age=31536000; includeSubDomains; preload'],
                                'X-Content-Type-Options' => ['nosniff'],
                                'X-Frame-Options' => ['SAMEORIGIN'],
                                'X-Xss-Protection' => ['1; mode=block'],
                            ]
                        ]]
                    ]],
                    ['group' => 'group0', 'match' => [['file' => ['try_files' => ['{http.request.uri.path}', '{http.request.uri.path}/']]]], 'handle' => [['handler' => 'rewrite', 'uri' => '{http.matchers.file.relative}']]],
                    ['group' => 'group0', 'match' => [['file' => ['try_files' => ['/index.php']]]], 'handle' => [['handler' => 'rewrite', 'uri' => '{http.matchers.file.relative}?{http.request.uri.query}']]],
                    ['match' => [['path' => ['*.jpg','*.jpeg','*.png','*.gif','*.webp','*.svg','*.ico','*.woff','*.woff2','*.ttf','*.eot']]], 'handle' => [['handler' => 'headers', 'response' => ['set' => ['Cache-Control' => ['public, max-age=31536000, immutable']]]]]],
                    ['match' => [['path' => ['*.css','*.js']]], 'handle' => [['handler' => 'headers', 'response' => ['set' => ['Cache-Control' => ['public, max-age=2592000']]]]]],
                    ['handle' => [['handler' => 'encode', 'encodings' => ['gzip' => (object)[], 'zstd' => (object)[]], 'prefer' => ['gzip', 'zstd']]]],
                    ['match' => [['path' => ['*.env','*.htaccess','*.htpasswd','*.log','*.ini','*.json','*.lock','*.sql','*.md','*.sh','*.bak','*.old','*.backup','*.swp','*.dist','*.yml','*.yaml','composer.json','composer.lock','package.json','package-lock.json'], 'path_regexp' => ['name' => 'git', 'pattern' => '/\\.git']]], 'handle' => [['handler' => 'static_response', 'status_code' => 403]]],
                    ['match' => [['path_regexp' => ['name' => 'hidden', 'pattern' => '/\\..+']]], 'handle' => [['handler' => 'static_response', 'status_code' => 403]]],
                    ['match' => [['file' => ['try_files' => ['{http.request.uri.path}/index.php']], 'not' => [['path' => ['*/']]]]], 'handle' => [['handler' => 'static_response', 'status_code' => 308, 'headers' => ['Location' => ['{http.request.orig_uri.path}/{http.request.orig_uri.prefixed_query}']]]]],
                    ['match' => [['file' => ['split_path' => ['.php'], 'try_files' => ['{http.request.uri.path}', '{http.request.uri.path}/index.php', 'index.php'], 'try_policy' => 'first_exist_fallback']]], 'handle' => [['handler' => 'rewrite', 'uri' => '{http.matchers.file.relative}']]],
                    ['match' => [['path' => ['*.php']]], 'handle' => [['handler' => 'reverse_proxy', 'transport' => ['protocol' => 'fastcgi', 'root' => $documentRoot, 'split_path' => ['.php'], 'env' => ['APP_ENV' => 'production']], 'upstreams' => [['dial' => $phpFpmSocket]]]]],
                    ['handle' => [['handler' => 'file_server', 'hide' => ['.git', '.env', '.htaccess', '/etc/caddy/Caddyfile']]]],
                ],
                'errors' => ['routes' => [['handle' => [
                    ['handler' => 'rewrite', 'uri' => '/index.php?_error={http.error.status_code}'],
                    ['handler' => 'reverse_proxy', 'transport' => ['protocol' => 'fastcgi', 'root' => $documentRoot, 'split_path' => ['.php']], 'upstreams' => [['dial' => $phpFpmSocket]]]
                ]]]]
            ]],
        ];

        echo "         [QUEUED] Ruta preparada: {$stRouteId}\n";
        $repaired++;
    }
} catch (\Throwable $e) {
    echo "  [WARN] No se pudieron cargar subdomain tenants con aliases: {$e->getMessage()}\n";
}

// --- CMS Domain Redirects ---
echo "\n--- CMS Domain Redirects ---\n";
try {
    $stmt = $pdo->query("SELECT id, domain, redirect_to, redirect_type, include_www, preserve_path FROM domain_redirects WHERE status = 'active' AND caddy_configured = 1");
    $redirects = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "Redirects activos: " . count($redirects) . "\n";
    // Un redirect sobre un host que además sirve un tenant (o su alias, o un *.musedock.com) tiene que ir
    // ANTES en la lista de rutas; si no, la ruta del tenant casa primero y la redirección no se aplica.
    $tenantHosts = [];
    try {
        foreach ($pdo->query("SELECT domain FROM tenants") as $th) { $tenantHosts[strtolower($th['domain'])] = true; }
        foreach ($pdo->query("SELECT domain FROM domain_aliases") as $th) { $tenantHosts[strtolower($th['domain'])] = true; }
    } catch (\Throwable $e) { /* sin tabla de alias */ }

    foreach ($redirects as $redir) {
        $rDomain = $redir['domain'];
        $rRouteId = 'redirect-' . str_replace('.', '-', $rDomain);

        $redirectTo = rtrim($redir['redirect_to'], '/');
        if (!preg_match('#^https?://#i', $redirectTo)) $redirectTo = 'https://' . $redirectTo;
        $redirectUri = $redir['preserve_path'] ? $redirectTo . '{http.request.uri}' : $redirectTo . '/';

        if (in_array($rRouteId, $existingRouteIds)) {
            $want = (string) ($redir['redirect_type'] ?: 301) . ' ' . strtolower(rtrim(preg_replace('#^https?://#i', '', $redirectUri), '/'));
            $have = redirectSignature($existingById[$rRouteId] ?? null);
            if ($have === '' || $have === $want) {
                echo "  [OK]  {$rDomain} — ruta '{$rRouteId}' existe\n";
                continue;
            }
            echo "  [VIEJA] {$rDomain} — la ruta va a '{$have}' y debe ir a '{$want}'\n";
            $dropIds[$rRouteId] = true;
        }

        echo "  [MISS] {$rDomain} → {$redir['redirect_to']}\n";

        $rHosts = [$rDomain];
        if (wwwOk($rDomain, $redir['include_www'])) $rHosts[] = 'www.' . $rDomain;

        $redirRoute = [
            '@id' => $rRouteId,
            'match' => [['host' => $rHosts]],
            'handle' => [['handler' => 'static_response', 'status_code' => (string)($redir['redirect_type'] ?: 301), 'headers' => ['Location' => [$redirectUri]]]],
            'terminal' => true,
        ];
        if (isset($tenantHosts[strtolower($rDomain)])) {
            $redirRoute['__first'] = true;
        }
        $missingRoutes[] = $redirRoute;

        echo "         [QUEUED] Redirect preparado: {$rRouteId}\n";
        $repaired++;
    }
} catch (\Throwable $e) {
    echo "  [WARN] No se pudieron cargar redirects: {$e->getMessage()}\n";
}

// --- Panel hosting accounts ---
$panelDbFile = '/opt/musedock-panel/config/panel.php';
if (file_exists($panelDbFile)) {
    $panelEnv = '/opt/musedock-panel/app/Env.php';
    if (file_exists($panelEnv)) require_once $panelEnv;

    try {
        $panelConfig = require $panelDbFile;
    } catch (\Throwable $e) {
        echo "  [WARN] Could not load panel config: {$e->getMessage()}\n";
        $panelConfig = null;
    }
    if (!$panelConfig) { goto skipPanel; }

    try {
        $panelPdo = new PDO(
            "pgsql:host={$panelConfig['db']['host']};port={$panelConfig['db']['port']};dbname={$panelConfig['db']['database']}",
            $panelConfig['db']['username'],
            $panelConfig['db']['password']
        );
        $panelPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Hosting accounts
        $stmt = $panelPdo->query("SELECT id, domain, username, document_root, php_version, caddy_route_id FROM hosting_accounts WHERE status = 'active'");
        $hostings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($hostings as $hosting) {
            $hRouteId = $hosting['caddy_route_id'] ?? "hosting-{$hosting['username']}";

            if (in_array($hRouteId, $existingRouteIds)) {
                echo "  [OK]  hosting:{$hosting['domain']} — ruta '{$hRouteId}' existe\n";
                continue;
            }

            echo "  [MISS] hosting:{$hosting['domain']} — ruta '{$hRouteId}' NO existe\n";

            $docRoot = $hosting['document_root'];
            $phpVer = $hosting['php_version'] ?? '8.3';
            $socketPath = "/run/php/php{$phpVer}-fpm-{$hosting['username']}.sock";

            $missingRoutes[] = [
                '@id' => $hRouteId,
                'match' => [['host' => wwwOk($hosting['domain']) ? [$hosting['domain'], 'www.' . $hosting['domain']] : [$hosting['domain']]]],
                'handle' => [['handler' => 'subroute', 'routes' => [
                    ['handle' => [['handler' => 'vars', 'root' => $docRoot]]],
                    ['match' => [['path' => ['*.jpg','*.jpeg','*.png','*.gif','*.webp','*.svg','*.ico','*.css','*.js','*.woff','*.woff2']]], 'handle' => [['handler' => 'headers', 'response' => ['set' => ['Cache-Control' => ['public, max-age=2592000']]]]]],
                    ['match' => [['file' => ['try_files' => ['{http.request.uri.path}', '{http.request.uri.path}/index.php', '/index.php']]]], 'handle' => [['handler' => 'rewrite', 'uri' => '{http.matchers.file.relative}']]],
                    ['match' => [['path' => ['*.php']]], 'handle' => [['handler' => 'reverse_proxy', 'transport' => ['protocol' => 'fastcgi', 'root' => $docRoot, 'split_path' => ['.php']], 'upstreams' => [['dial' => "unix/{$socketPath}"]]]]],
                    ['handle' => [['handler' => 'file_server', 'root' => $docRoot, 'hide' => ['.git', '.env', '.htaccess']]]]
                ]]],
                'terminal' => true,
            ];

            echo "         [QUEUED] Hosting preparado: {$hRouteId}\n";
            $panelRepaired++;
        }

        // Panel domain aliases (redirects like musedock.org -> musedock.com)
        $aliasStmt = $panelPdo->query("SELECT hda.*, ha.domain AS parent_domain FROM hosting_domain_aliases hda JOIN hosting_accounts ha ON ha.id = hda.hosting_account_id");
        $panelAliases = $aliasStmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($panelAliases as $pa) {
            $paRouteId = $pa['caddy_route_id'] ?? "redirect-" . str_replace('.', '-', $pa['domain']);

            if (in_array($paRouteId, $existingRouteIds)) {
                echo "  [OK]  redirect:{$pa['domain']} — ruta '{$paRouteId}' existe\n";
                continue;
            }

            echo "  [MISS] redirect:{$pa['domain']} → {$pa['parent_domain']}\n";

            $redirectCode = $pa['redirect_code'] ?? 301;
            $target = "https://{$pa['parent_domain']}{http.request.uri}";

            $missingRoutes[] = [
                '@id' => $paRouteId,
                'match' => [['host' => wwwOk($pa['domain']) ? [$pa['domain'], 'www.' . $pa['domain']] : [$pa['domain']]]],
                'handle' => [['handler' => 'static_response', 'status_code' => (string)$redirectCode, 'headers' => ['Location' => [$target]]]],
                'terminal' => true,
            ];

            echo "         [QUEUED] Panel redirect preparado: {$paRouteId}\n";
            $panelRepaired++;
        }

        // Redirecciones que ya no están ni en el CMS ni en el panel y tapan el dominio de una web activa: sobran.
        $wanted = [];
        foreach ($pdo->query("SELECT domain FROM domain_redirects WHERE status = 'active'")->fetchAll(PDO::FETCH_COLUMN) as $d) $wanted[strtolower($d)] = true;
        foreach ($panelPdo->query("SELECT domain FROM hosting_domain_aliases")->fetchAll(PDO::FETCH_COLUMN) as $d) $wanted[strtolower($d)] = true;
        $live = [];
        foreach ($pdo->query("SELECT domain FROM tenants WHERE status = 'active' AND is_subdomain = 0
            UNION SELECT da.domain FROM domain_aliases da JOIN tenants t ON t.id = da.tenant_id WHERE t.status = 'active' AND da.status = 'active' AND da.is_subdomain = 0")->fetchAll(PDO::FETCH_COLUMN) as $d) $live[strtolower($d)] = true;
        $servedAfter = $servedByOthers;
        foreach ($missingRoutes as $mr) {
            if (($mr['handle'][0]['handler'] ?? '') !== 'static_response') foreach ($mr['match'][0]['host'] ?? [] as $h) $servedAfter[strtolower($h)] = true;
        }
        foreach ($existingById as $id => $er) {
            $h = routeHostsObj($er)[0] ?? '';
            if (str_starts_with($id, 'redirect-') && isRedirectRouteObj($er) && isset($live[$h], $servedAfter[$h]) && !isset($wanted[$h])) {
                echo "  [SOBRA] {$h} — redirección retirada que tapa su web: '" . redirectSignature($er) . "'\n";
                $dropIds[$id] = true;
            }
        }
    } catch (\Throwable $e) {
        echo "  [WARN] No se pudo conectar a la BD del panel: {$e->getMessage()}\n";
    }
}
skipPanel:

// ═══════════════════════════════════════════════════════
// PHASE 2: TLS catch-all policy (collect, don't apply yet)
// ═══════════════════════════════════════════════════════

$cfToken = trim(getenv('CLOUDFLARE_API_TOKEN') ?: '');
if (!$cfToken) {
    $caddyEnv = @file_get_contents('/etc/default/caddy');
    if ($caddyEnv && preg_match('/^CLOUDFLARE_API_TOKEN=(.+)$/m', $caddyEnv, $m)) {
        $cfToken = trim($m[1]);
    }
}

$tlsAction = null; // 'add', 'fix', or null
$tlsResp = caddyRequest('GET', '/config/apps/tls/automation/policies');
$tlsPolicies = json_decode($tlsResp['body'] ?: '[]', true) ?: [];
$tlsEtag = (string)($tlsResp['etag'] ?? '');
$tlsReadOk = $tlsResp['code'] === 200 || $tlsResp['code'] === 404;

if ($cfToken && $tlsReadOk) {
    $hasCatchAll = false;
    $catchAllIdx = null;
    $needsTokenFix = false;

    // Issuer DNS-01 de Cloudflare que este reparador garantiza en la política catch-all.
    $cmsDnsIssuer = [
        'module' => 'acme',
        'email' => 'admin@musedock.com',
        'challenges' => ['dns' => [
            'provider' => ['name' => 'cloudflare', 'api_token' => $cfToken],
            'resolvers' => ['1.1.1.1:53', '8.8.8.8:53']
        ]]
    ];

    // Auditoría 2026-11-30: antes solo se miraba issuers[0] y, si no era «nuestro» DNS-01, se
    // sustituía la política ENTERA por una solo DNS-01. El panel la monta con HTTP-01 primero
    // (dominios sin Cloudflare) + DNS-01: tras cada reload el CMS le quitaba el HTTP-01 y el
    // panel se lo devolvía después (una pelea que dejaba sin certificado a dominios fuera de
    // Cloudflare). Ahora: si algún issuer ya hace DNS-01 de Cloudflare con el token vigente, no
    // se toca; si lo hace con un token viejo, se corrige SOLO ese issuer; si no hay ninguno, se
    // AÑADE el nuestro al final conservando los existentes.
    $catchAllPolicy = null;
    foreach ($tlsPolicies as $idx => $p) {
        if (!isset($p['subjects']) || empty($p['subjects'])) {
            $hasCatchAll = true;
            $catchAllIdx = $idx;
            $issuers = is_array($p['issuers'] ?? null) ? $p['issuers'] : [];
            $dnsIdx = null;
            foreach ($issuers as $ii => $iss) {
                if (($iss['challenges']['dns']['provider']['name'] ?? '') === 'cloudflare') {
                    $dnsIdx = $ii;
                    break;
                }
            }
            if ($dnsIdx === null) {
                $issuers[] = $cmsDnsIssuer;
                $needsTokenFix = true;
            } else {
                $existingToken = (string)($issuers[$dnsIdx]['challenges']['dns']['provider']['api_token'] ?? '');
                $existingResolvers = $issuers[$dnsIdx]['challenges']['dns']['resolvers'] ?? [];
                if (str_contains($existingToken, '{env.') || $existingToken !== $cfToken || empty($existingResolvers)) {
                    $issuers[$dnsIdx]['challenges']['dns']['provider']['api_token'] = $cfToken;
                    if (empty($existingResolvers)) {
                        $issuers[$dnsIdx]['challenges']['dns']['resolvers'] = ['1.1.1.1:53', '8.8.8.8:53'];
                    }
                    $needsTokenFix = true;
                }
            }
            $p['issuers'] = $issuers;
            $catchAllPolicy = $p;
            break;
        }
    }
    if ($catchAllPolicy === null) {
        $catchAllPolicy = ['issuers' => [$cmsDnsIssuer]];
    }

    if (!$hasCatchAll) {
        $tlsAction = 'add';
    } elseif ($needsTokenFix) {
        $tlsAction = 'fix';
    }
} elseif ($cfToken && !$tlsReadOk) {
    echo "[TLS] AVISO: no se pudieron leer las políticas TLS (HTTP {$tlsResp['code']}); no se tocan.\n";
}

// ═══════════════════════════════════════════════════════
// PHASE 3: APPLY everything in minimal API calls
// ═══════════════════════════════════════════════════════

if ($dryRun) {
    echo "\n[DRY-RUN] " . count($missingRoutes) . " rutas se añadirían y " . count($dropIds) . " desfasadas se quitarían.\n";
    if ($tlsAction) echo "[DRY-RUN] TLS policy se " . ($tlsAction === 'add' ? 'añadiría' : 'corregiría') . ".\n";
} elseif (count($missingRoutes) > 0 || $dropIds || $tlsAction) {
    echo "\n--- Aplicando cambios ---\n";
    echo "Rutas a añadir: " . count($missingRoutes) . ($dropIds ? ' · desfasadas a quitar: ' . implode(', ', array_keys($dropIds)) : '') . "\n";

    // Strategy: merge existing routes (raw JSON) with new routes (PHP arrays)
    // into a single JSON string, preserving empty objects ({}) from Caddy config.
    // This way Caddy only does ONE config reload, not N.
    // Apply TLS policy FIRST (before routes, so certs can start immediately)
    // Auditoría 2026-11-30: con If-Match (ETag de la ruta exacta): si el panel la cambió
    // entretanto, Caddy responde 412 y se deja como está (el panel también la garantiza).
    if ($tlsAction === 'add') {
        $tlsPolicies[] = $catchAllPolicy;
        $r = caddyRequest('PATCH', '/config/apps/tls/automation/policies', $tlsPolicies, $tlsEtag);
        echo "[TLS] Catch-all DNS-01 policy añadida (HTTP {$r['code']})\n";
    } elseif ($tlsAction === 'fix') {
        $tlsPath = "/config/apps/tls/automation/policies/{$catchAllIdx}";
        $cur = caddyRequest('GET', $tlsPath);
        $r = $cur['code'] === 200
            ? caddyRequest('PATCH', $tlsPath, $catchAllPolicy, (string)$cur['etag'])
            : ['code' => $cur['code']];
        echo "[TLS] Catch-all policy: issuer DNS-01 de Cloudflare asegurado sin quitar los demás (HTTP {$r['code']})\n";
    } else {
        echo "[TLS] Catch-all policy OK\n";
    }

    // Apply ALL routes in a single PATCH (replaces entire routes array)
    // Caddy API: PUT = create new key (409 if exists), PATCH = replace existing key
    // Use raw JSON string to preserve empty objects ({}) from existing routes
    // Auditoría 2026-11-30: el PATCH lleva If-Match con el ETag de la lectura. Si otro escritor
    // (panel, cluster-worker, Domain Manager) cambió la lista entretanto, Caddy responde 412: se
    // relee, se quitan de $missingRoutes las que ya existan (por @id) y se reintenta. Después se
    // comprueba que ningún host que se servía antes ha desaparecido; si falta alguno, se
    // devuelve la lista a como estaba.
    $routesPath = '/config/apps/http/servers/srv0/routes';
    $hostsBefore = srv0HostSet($existingRoutesRaw);
    $r = ['code' => 0, 'body' => ''];
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $allRoutesJson = buildMergedRoutesJson(dropRoutesById($existingRoutesRaw, $dropIds), $missingRoutes);
        $r = caddyRequest('PATCH', $routesPath, $allRoutesJson, $existingRoutesEtag);
        if ($r['code'] !== 412) {
            break;
        }
        echo "[ROUTES] La lista de rutas cambió mientras se reparaba; se relee (intento " . ($attempt + 2) . ")\n";
        $re = caddyRequest('GET', $routesPath);
        $reBody = trim((string)$re['body']);
        $reDecoded = json_decode($reBody === '' ? 'null' : $reBody, false);
        if ($re['code'] !== 200 || !($reDecoded === null || is_array($reDecoded))) {
            $r = ['code' => $re['code'], 'body' => 'relectura fallida'];
            break;
        }
        $existingRoutesRaw = is_array($reDecoded) ? $reBody : '[]';
        $existingRoutesEtag = (string)$re['etag'];
        $hostsBefore = srv0HostSet($existingRoutesRaw);
        $nowIds = [];
        foreach ((array)$reDecoded as $er) {
            if (isset($er->{'@id'}) && !isset($dropIds[(string)$er->{'@id'}])) {
                $nowIds[(string)$er->{'@id'}] = true;
            }
        }
        $missingRoutes = array_values(array_filter($missingRoutes, static fn($mr) => !isset($nowIds[(string)($mr['@id'] ?? '')])));
        if (!$missingRoutes && !$dropIds) {
            $r = ['code' => 200, 'body' => 'otro escritor ya repuso las rutas'];
            break;
        }
    }
    if ($r['code'] >= 200 && $r['code'] < 300 && ($missingRoutes || $dropIds)) {
        $after = caddyRequest('GET', $routesPath);
        $lostHosts = $after['code'] === 200
            ? array_keys(array_diff_key($hostsBefore, srv0HostSet((string)$after['body'])))
            : ['(lista ilegible tras escribir)'];
        if ($lostHosts) {
            $rv = $after['code'] === 200 ? caddyRequest('PATCH', $routesPath, $existingRoutesRaw, (string)$after['etag']) : ['code' => 0];
            echo "[ROUTES] ERROR: tras reparar faltaban hosts (" . implode(', ', array_slice($lostHosts, 0, 10))
                . "); lista devuelta a como estaba (HTTP {$rv['code']})\n";
            $r = ['code' => 500, 'body' => 'revertido por hosts perdidos'];
        }
    }
    if ($r['code'] >= 200 && $r['code'] < 300) {
        echo "[ROUTES] " . count($missingRoutes) . " rutas añadidas en un solo PATCH (HTTP {$r['code']})\n";

        // Register all hosting domains for Fail2Ban access logging
        $allHostingDomains = [];
        foreach ($missingRoutes as $route) {
            $id = $route['@id'] ?? '';
            if (str_starts_with($id, 'hosting-') && !empty($route['match'][0]['host'])) {
                foreach ($route['match'][0]['host'] as $h) {
                    $allHostingDomains[] = $h;
                }
            }
        }
        if (!empty($allHostingDomains)) {
            require_once '/opt/musedock-panel/app/Services/SystemService.php';
            \MuseDockPanel\Services\SystemService::ensureHostingAccessLog($caddyApi, $allHostingDomains);
            echo "[LOGS] " . count($allHostingDomains) . " dominios registrados para access logging\n";
        }
    } else {
        echo "[ROUTES] ERROR al aplicar rutas (HTTP {$r['code']}): {$r['body']}\n";
        $errors += count($missingRoutes);
        $repaired = 0;
        $panelRepaired = 0;
    }
} else {
    echo "\n[OK] Todo correcto, nada que reparar.\n";
    if (!$cfToken) {
        echo "[TLS] WARNING: No CLOUDFLARE_API_TOKEN found, cannot ensure catch-all TLS policy\n";
    } else {
        echo "[TLS] Catch-all policy OK\n";
    }
}

// Auditoría 2026-11-30: ya no se escribe autosave.json a mano. Caddy lo guarda él mismo tras
// cada cambio por la API (config.persist por defecto), de forma atómica; escribirlo aquí (como
// usuario caddy, sin rename atómico y con una lectura que podía ser de un instante anterior)
// podía dejar en disco una foto vieja que el siguiente arranque con --resume cargaba.

// ═══════════════════════════════════════════════════════
// PHASE 4: imágenes servidas por Caddy sin PHP (Services\MediaStatic)
// ═══════════════════════════════════════════════════════
// La regla se repone sola si algo regeneró la ruta. Sin MEDIA_STATIC_TENANTS legible no se toca nada.
$mediaSetting = class_exists(\Screenart\Musedock\Services\MediaStatic::class) ? \Screenart\Musedock\Services\MediaStatic::setting() : null;
if ($mediaSetting !== null) {
    try {
        $mediaHosts = null;
        if ($mediaSetting !== 'all') {
            $mediaHosts = [];
            $ids = array_filter(array_map('intval', explode(',', $mediaSetting)));
            if ($ids) {
                $in = implode(',', $ids);
                foreach ($pdo->query("SELECT domain FROM tenants WHERE id IN ({$in}) UNION SELECT domain FROM domain_aliases WHERE tenant_id IN ({$in})")->fetchAll(PDO::FETCH_COLUMN) as $d) {
                    $mediaHosts[strtolower((string) $d)] = true;
                }
            }
        }
        $mediaPath = '/config/apps/http/servers/srv0/routes';
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $cur = caddyRequest('GET', $mediaPath);
            $list = json_decode((string) $cur['body'], false);
            if ($cur['code'] !== 200 || !is_array($list)) { echo "[IMAGENES] AVISO: rutas ilegibles; no se toca nada\n"; break; }
            [$new, $mAdd, $mDel] = \Screenart\Musedock\Services\MediaStatic::syncCaddyRoutes($list, $documentRoot, $mediaHosts);
            if ($mAdd + $mDel === 0) { echo "[IMAGENES] Reglas OK\n"; break; }
            if ($dryRun) { echo "[DRY-RUN] Imágenes: {$mAdd} reglas se pondrían, {$mDel} se quitarían.\n"; break; }
            $w = caddyRequest('PATCH', $mediaPath, json_encode($new, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), (string) $cur['etag']);
            if ($w['code'] === 412) continue;
            if ($w['code'] < 200 || $w['code'] >= 300) { echo "[IMAGENES] ERROR (HTTP {$w['code']}): {$w['body']}\n"; $errors++; break; }
            $chk = caddyRequest('GET', $mediaPath);
            $lost = $chk['code'] === 200 ? array_diff_key(srv0HostSet((string) $cur['body']), srv0HostSet((string) $chk['body'])) : ['?' => true];
            if ($lost && $chk['code'] === 200) {
                $rv = caddyRequest('PATCH', $mediaPath, (string) $cur['body'], (string) $chk['etag']);
                echo "[IMAGENES] ERROR: faltaban dominios; lista devuelta a como estaba (HTTP {$rv['code']})\n";
                $errors++;
            } else {
                echo "[IMAGENES] {$mAdd} reglas puestas, {$mDel} quitadas\n";
            }
            break;
        }
    } catch (\Throwable $e) {
        echo "[IMAGENES] AVISO: {$e->getMessage()}\n";
    }
}

echo "\n=== Resumen ===\n";
echo "Tenants OK: {$skipped}\n";
echo "Tenants/redirects reparados: {$repaired}\n";
echo "Hostings/panel reparados: {$panelRepaired}\n";
echo "Errores: {$errors}\n";

if ($dryRun) {
    echo "\n[DRY-RUN] Ningun cambio realizado. Ejecuta sin --dry-run para aplicar.\n";
}
