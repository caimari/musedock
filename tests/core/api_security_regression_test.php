<?php
// Isolated security regressions: SQLite memory, a temporary media tree, no CMS
// bootstrap, production environment, real tenants, providers or outbound calls.
define('APP_ROOT', dirname(__DIR__, 2));
spl_autoload_register(static function (string $class): void {
    $prefix = 'Screenart\\Musedock\\';
    if (str_starts_with($class, $prefix)) {
        $file = APP_ROOT . '/core/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) require $file;
    }
});
\Screenart\Musedock\Env::load('/nonexistent-musedock-security-test-env');

use Screenart\Musedock\Models\ApiKey;
use Screenart\Musedock\Middlewares\ApiKeyAuth;
use Screenart\Musedock\Controllers\Api\V1\StatsController;
use Screenart\Musedock\Controllers\Api\V1\CategoryController;
use Screenart\Musedock\Services\Mcp\ApiAbort;
use Screenart\Musedock\Services\Mcp\McpPermissions;
use Screenart\Musedock\Services\Mcp\OAuthServer;
use Screenart\Musedock\Services\AI\AIImageService;
use Screenart\Musedock\Services\AI\GeneratedImageDeletion;

$checks = 0;
function verify(bool $condition, string $message): void {
    global $checks;
    if (!$condition) throw new RuntimeException($message);
    $checks++;
}
function apiDenied(callable $fn, int $status, string $message): void {
    try { $fn(); } catch (ApiAbort $e) { verify($e->status === $status, $message . ': expected ' . $status . ', got ' . $e->status . ' (' . $e->getMessage() . ')'); return; }
    throw new RuntimeException($message . ': request was allowed');
}
function apiOutput(callable $fn): array {
    ob_start();
    try { $fn(); return json_decode(ob_get_contents(), true, 512, JSON_THROW_ON_ERROR); }
    finally { ob_end_clean(); }
}
function activeKey(array $extra = []): ApiKey {
    return new ApiKey($extra + ['id' => 90, 'tenant_id' => null, 'permissions' => ['*'], 'is_active' => 1]);
}

$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->sqliteCreateFunction('NOW', static fn() => date('Y-m-d H:i:s'));
$GLOBALS['__musedock_pdo'] = $db;
$db->exec("CREATE TABLE tenants(id INTEGER PRIMARY KEY, name TEXT, domain TEXT, group_id INTEGER, status TEXT, storage_used_bytes INTEGER DEFAULT 100, is_client_domain INTEGER NOT NULL DEFAULT 0);
    INSERT INTO tenants(id,name,domain,group_id,status,storage_used_bytes) VALUES(1,'Own','one.example',10,'active',100),(2,'Own two','two.example',10,'active',100),(3,'Private','private.example',20,'active',100);
    CREATE TABLE api_keys(id INTEGER PRIMARY KEY, tenant_id INTEGER, domain_group_id INTEGER, name TEXT, is_active INTEGER, rate_limit INTEGER, request_count_minute INTEGER, last_request_at TEXT, last_used_at TEXT, permissions TEXT);
    INSERT INTO api_keys(id,tenant_id,name,is_active,rate_limit,request_count_minute) VALUES(1,1,'Own key',1,2,0),(3,3,'Secret foreign key',1,2,0);
    CREATE TABLE api_tool_logs(api_key_id INTEGER,tenant_id INTEGER,tool_name TEXT,success INTEGER,duration_ms INTEGER,created_at TEXT);
    INSERT INTO api_tool_logs VALUES(1,1,'own_tool',1,2,NOW()),(1,2,'own_tool',1,2,NOW()),(3,3,'secret_foreign_tool',1,2,NOW()),(4,NULL,'main_tool',1,2,NOW());
    CREATE TABLE admins(id INTEGER PRIMARY KEY, tenant_id INTEGER, is_root_admin INTEGER); INSERT INTO admins VALUES(11,1,1),(12,1,0);
    CREATE TABLE roles(id INTEGER PRIMARY KEY, slug TEXT, tenant_id INTEGER);
    CREATE TABLE user_roles(user_id INTEGER,user_type TEXT,role_id INTEGER,tenant_id INTEGER);
    CREATE TABLE permissions(id INTEGER PRIMARY KEY,slug TEXT,tenant_id INTEGER,scope TEXT);
    CREATE TABLE role_permissions(role_id INTEGER,permission_id INTEGER,tenant_id INTEGER);
    CREATE TABLE user_permissions(id INTEGER PRIMARY KEY,user_id INTEGER,permission_slug TEXT,tenant_id INTEGER);
    CREATE TABLE blog_categories(id INTEGER PRIMARY KEY,tenant_id INTEGER,name TEXT,slug TEXT,parent_id INTEGER,description TEXT,updated_at TEXT);
    INSERT INTO blog_categories(id,tenant_id,name,slug,parent_id) VALUES(1,1,'Parent','parent',NULL),(2,1,'Child','child',1),(3,3,'Private','private',NULL);
    CREATE TABLE ai_image_providers(id INTEGER PRIMARY KEY,tenant_id INTEGER,system_wide INTEGER,active INTEGER,name TEXT,model TEXT,provider_type TEXT,api_key TEXT);
    INSERT INTO ai_image_providers VALUES(1,NULL,1,1,'Global shared','m','openai','fake-global'),(2,NULL,0,1,'Global private','m','openai','fake-private'),(3,1,1,1,'Tenant marked shared','m','openai','fake-one'),(4,3,0,1,'Other tenant','m','openai','fake-three');
    CREATE TABLE media(id INTEGER PRIMARY KEY,tenant_id INTEGER,disk TEXT,mime_type TEXT,path TEXT,public_token TEXT,metadata TEXT,size INTEGER);");

if (in_array($argv[1] ?? '', ['image-anonymous', 'image-missing-csrf'], true)) {
    function tenant_id(): ?int { return $GLOBALS['tenant']['id'] ?? null; }
    function userCan(string $permission): bool { return \Screenart\Musedock\Helpers\PermissionHelper::currentUserCan($permission); }
    ini_set('session.save_path', sys_get_temp_dir());
    session_id('musedock-api-test-' . bin2hex(random_bytes(8)));
    session_start();
    $GLOBALS['tenant'] = ['id' => 1, 'domain' => 'one.example'];
    $_SESSION = ($argv[1] === 'image-missing-csrf') ? ['admin' => ['id' => 11, 'tenant_id' => 1]] : [];
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/api/ai/image/' . ($argv[2] ?? 'generate');
    $status = $argv[1] === 'image-anonymous' ? 403 : 419;
    register_shutdown_function(static function () use ($status): void {
        if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
        if (http_response_code() !== $status) throw new RuntimeException('Unexpected image API authorization status.');
        echo "\nPASS image API authorization";
    });
    $method = $argv[2] ?? 'generate';
    (new \Screenart\Musedock\Controllers\Api\ApiAIImageController())->$method();
    throw new RuntimeException('Unauthorized image request continued.');
}

ApiKeyAuth::beginInternal(activeKey(['domain_group_id' => 10, 'permissions' => ['tenants.read']]));
$_GET = []; $GLOBALS['_JSON_INPUT'] = [];
$stats = apiOutput(fn() => (new StatsController())->index());
verify($stats['total_calls'] === 2, 'group stats include only authorized tenants');
verify(array_column($stats['by_tenant'], 'tenant_id') === [1, 2], 'group tenant names stay isolated');
verify(!str_contains(json_encode($stats), 'Secret foreign key') && !str_contains(json_encode($stats), 'secret_foreign_tool'), 'foreign tool and key names are not disclosed');
$_GET = ['tenant_id' => '3'];
apiDenied(fn() => (new StatsController())->index(), 403, 'explicit foreign stats are denied');
foreach (['0', '-1', '1garbage', ['1']] as $invalid) {
    $_GET = ['tenant_id' => $invalid];
    apiDenied(fn() => ApiKeyAuth::resolveTenantId(), 422, 'malformed tenant identifiers rejected');
}
$_GET = [];
ApiKeyAuth::beginInternal(activeKey(['domain_group_id' => 999, 'permissions' => ['tenants.read']]));
verify(apiOutput(fn() => (new StatsController())->index())['total_calls'] === 0, 'empty domain group gets no statistics');
ApiKeyAuth::beginInternal(activeKey(['permissions' => []]));
apiDenied(fn() => (new StatsController())->index(), 403, 'stats require a tenant metadata permission');
ApiKeyAuth::beginInternal(activeKey());
verify(apiOutput(fn() => (new StatsController())->index())['total_calls'] === 4, 'unrestricted system key retains system statistics');

verify(\Screenart\Musedock\Services\ApiToolLogger::checkToolRateLimit(3, 'generate_image', 60), 'per-tool limit permits an unused tool');
$log = $db->prepare("INSERT INTO api_tool_logs VALUES(3,3,'generate_image',1,2,NOW())");
for ($i = 0; $i < 5; $i++) $log->execute();
verify(!\Screenart\Musedock\Services\ApiToolLogger::checkToolRateLimit(3, 'generate_image', 60), 'image generation stops at the per-tool quota');
verify(\Screenart\Musedock\Services\ApiToolLogger::checkToolRateLimit(1, 'generate_image', 60), 'per-tool quota remains isolated to the key');
$db->exec('ALTER TABLE api_tool_logs RENAME TO unavailable_tool_logs');
verify(!\Screenart\Musedock\Services\ApiToolLogger::checkToolRateLimit(3, 'generate_image', 60), 'rate limiter fails closed when accounting is unavailable');
$db->exec('ALTER TABLE unavailable_tool_logs RENAME TO api_tool_logs');

ApiKeyAuth::beginInternal(activeKey(['tenant_id' => 1, 'permissions' => ['categories.create', 'categories.update']]));
$GLOBALS['_JSON_INPUT'] = ['name' => 'Forbidden parent', 'parent_id' => 3];
apiDenied(fn() => (new CategoryController())->store(), 404, 'category create rejects foreign parent');
verify((int) $db->query('SELECT COUNT(*) FROM blog_categories')->fetchColumn() === 3, 'foreign parent denied before insertion');
$GLOBALS['_JSON_INPUT'] = ['parent_id' => 3];
apiDenied(fn() => (new CategoryController())->update(1), 404, 'category update rejects foreign parent');
$GLOBALS['_JSON_INPUT'] = ['parent_id' => 2];
apiDenied(fn() => (new CategoryController())->update(1), 422, 'category cycles are rejected');
$GLOBALS['_JSON_INPUT'] = ['parent_id' => null];
verify(apiOutput(fn() => (new CategoryController())->update(2))['success'], 'same-tenant hierarchy can be updated');

// Register only known tools: this test must not discover/load production plugins.
$registry = new ReflectionClass(\Screenart\Musedock\Services\ApiToolsRegistry::class);
$registry->getProperty('coreRegistered')->setValue(null, true);
$registry->getProperty('tools')->setValue(null, [
    'read' => ['name' => 'read', 'permission' => 'posts.read'],
    'create' => ['name' => 'create', 'permission' => 'posts.create'],
    'update' => ['name' => 'update', 'permission' => 'posts.update'],
]);
$permissions = McpPermissions::capToUser(['posts.read', 'posts.create'], 11, 1);
verify($permissions === ['posts.read', 'posts.create'], 'permission cap cannot add update to create');
verify(McpPermissions::capToUser(['posts.read', 'posts.update'], 11, 1) === ['posts.read', 'posts.update'], 'permission cap cannot add create to update');

ApiKeyAuth::beginInternal(activeKey(['tenant_id' => 1, 'user_id' => 12, 'permissions' => ['pages.*', 'collections.*']]));
apiDenied(fn() => ApiKeyAuth::requirePermission('pages.read'), 403, 'page token loses access when owner has no page permission');
apiDenied(fn() => ApiKeyAuth::requirePermission('collections.read'), 403, 'collection token loses access when owner has no page permission');
$db->exec("INSERT INTO user_permissions VALUES(1,12,'pages.view',1)");
\Screenart\Musedock\Helpers\PermissionHelper::clearCache();
ApiKeyAuth::requirePermission('pages.read');
verify(true, 'page token retains permission currently granted to owner');
apiDenied(fn() => ApiKeyAuth::requirePermission('collections.read'), 403, 'collection token also requires current blog visibility permission');
$db->exec("INSERT INTO user_permissions VALUES(2,12,'blog.view',1)");
\Screenart\Musedock\Helpers\PermissionHelper::clearCache();
ApiKeyAuth::requirePermission('collections.read');
verify(true, 'collection token permits both currently granted content scopes');
apiDenied(fn() => ApiKeyAuth::requirePermission('pages.update'), 403, 'read grant does not let token mutate pages');

// Two stale models previously both saved count=1. The database now admits only
// the configured total and does not overwrite revocations or changed settings.
$staleA = activeKey(['id' => 1, 'tenant_id' => 1, 'rate_limit' => 999]);
$staleB = clone $staleA;
verify($staleA->checkRateLimit() && $staleB->checkRateLimit(), 'two permitted requests admitted');
verify(!$staleA->checkRateLimit(), 'stale objects cannot bypass database limit');
verify((int) $db->query('SELECT request_count_minute FROM api_keys WHERE id=1')->fetchColumn() === 2, 'counter is not lost between stale objects');
$db->exec("UPDATE api_keys SET last_request_at='2000-01-01 00:00:00',request_count_minute=99 WHERE id=1");
verify($staleA->checkRateLimit(), 'a new minute resets the counter');
$db->exec('UPDATE api_keys SET is_active=0 WHERE id=1');
verify(!$staleA->checkRateLimit(), 'stale model cannot reactivate a revoked key');

$_SERVER['HTTP_HOST'] = 'one.example'; $GLOBALS['tenant'] = ['id' => 1, 'domain' => 'one.example'];
verify(OAuthServer::resourceMatches('https://one.example/mcp') && OAuthServer::resourceMatches('https://one.example:443/mcp'), 'canonical OAuth audience accepted');
foreach (['https://one.example:444/mcp', 'https://user@one.example/mcp', 'https://one.example/mcp#x', 'https://one.example/mcp?x=1', 'https://private.example/mcp', "https://one.example\\@private.example/mcp"] as $bad) {
    verify(!OAuthServer::resourceMatches($bad), 'noncanonical OAuth audience denied');
}

verify(array_column(AIImageService::getProviders(3), 'id') === [1, 4], 'tenant cannot see provider another tenant marked system-wide');
verify(array_column(AIImageService::getProviders(null), 'id') === [2, 1], 'global provider list excludes tenant-owned providers');
verify((int) AIImageService::getDefaultProvider(3)['id'] === 4, 'tenant uses its own provider before shared global');
verify((int) AIImageService::getDefaultProvider(2)['id'] === 1, 'other tenants fall back to genuinely global shared provider');
try {
    AIImageService::generate(3, 'test', [], ['tenant_id' => 3]);
    throw new RuntimeException('foreign provider was allowed');
} catch (Exception $e) {
    verify(str_contains($e->getMessage(), 'Proveedor de imagen no encontrado'), 'foreign provider denied before credential lookup or outbound call');
}
$resolver = new ReflectionMethod(AIImageService::class, 'resolveApiKey');
try {
    $resolver->invoke(null, ['tenant_id' => 1, 'system_wide' => 1, 'provider_type' => 'openai', 'api_key' => 'never-used'], 3);
    throw new RuntimeException('foreign credential route was allowed');
} catch (RuntimeException $e) {
    verify(str_contains($e->getMessage(), 'no disponible'), 'credential resolution independently enforces provider tenant');
}

$tmp = sys_get_temp_dir() . '/musedock-ai-delete-' . bin2hex(random_bytes(8));
mkdir($tmp . '/tenant_1/2026/11', 0700, true); mkdir($tmp . '/tenant_3/2026/11', 0700, true);
$own = $tmp . '/tenant_1/2026/11/ai_own.png'; $foreign = $tmp . '/tenant_3/2026/11/ai_private.png';
$link = $tmp . '/tenant_1/2026/11/ai_link.png';
file_put_contents($own, 'fixture-own'); file_put_contents($foreign, 'fixture-private'); symlink($foreign, $link);
try {
    $db->exec("INSERT INTO media VALUES(1,1,'media','image/png','tenant_1/2026/11/ai_own.png','abcdefghijklmnop','{}',10),(2,3,'media','image/png','tenant_3/2026/11/ai_private.png','qrstuvwxyzABCDEF','{}',10),(3,1,'media','image/png','tenant_1/2026/11/ai_link.png','GHIJKLMNOPQRSTUV','{}',10)");
    $deletion = new GeneratedImageDeletion($db, $tmp);
    verify($deletion->resolve('/media/file/tenant_3/2026/11/ai_private.png', 1) === null, 'foreign media path cannot be resolved for deletion');
    verify($deletion->resolve('/media/t/qrstuvwxyzABCDEF', 1) === null, 'foreign media token cannot be resolved for deletion');
    verify($deletion->resolve('/media/file/tenant_1/ai_/../../tenant_3/2026/11/ai_private.png', 1) === null, 'traversal rejected before filesystem access');
    verify($deletion->resolve('/media/file/tenant_1/%2e%2e/ai_x.png', 1) === null, 'encoded traversal rejected');
    $linked = $deletion->resolve('/media/t/GHIJKLMNOPQRSTUV', 1);
    try { $deletion->delete($linked, 1); throw new RuntimeException('symlink deletion allowed'); }
    catch (RuntimeException $e) { verify($e->getMessage() === 'Ruta de imagen no válida.', 'symlink crossing tenant boundary rejected'); }
    verify(is_file($foreign), 'foreign file survives malicious deletion');
    $row = $deletion->resolve('/media/p/own-abcdefghijklmnop/png', 1);
    verify($row !== null, 'managed SEO URL resolves for legitimate deletion');
    $deletion->delete($row, 1);
    verify(!is_file($own) && is_file($foreign), 'legitimate deletion removes only the registered own image');
    verify((int) $db->query('SELECT COUNT(*) FROM media WHERE id=1')->fetchColumn() === 0, 'legitimate deletion removes matching media row');
    verify((int) $db->query('SELECT storage_used_bytes FROM tenants WHERE id=1')->fetchColumn() === 90, 'legitimate deletion updates storage quota');
} finally {
    foreach ([$link, $own, $foreign] as $file) if (is_file($file) || is_link($file)) unlink($file);
    foreach (['tenant_1/2026/11', 'tenant_1/2026', 'tenant_1', 'tenant_3/2026/11', 'tenant_3/2026', 'tenant_3', ''] as $dir) rmdir($tmp . ($dir !== '' ? '/' . $dir : ''));
}
ApiKeyAuth::endInternal();
verify(ApiKeyAuth::key() === null && !ApiKeyAuth::isInternal(), 'internal API principal is cleared after dispatch');
foreach ([['image-anonymous','generate'], ['image-anonymous','delete'], ['image-anonymous','providers'], ['image-missing-csrf','generate'], ['image-missing-csrf','delete']] as [$scenario, $method]) {
    $pipes = [];
    $child = proc_open([PHP_BINARY, __FILE__, $scenario, $method], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $output = stream_get_contents($pipes[1]); $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    verify(proc_close($child) === 0 && str_contains($output, 'PASS image API authorization'), $scenario . '/' . $method . ': ' . $errors);
}
echo "OK: {$checks} API/MCP security regression checks\n";
