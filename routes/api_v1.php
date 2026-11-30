<?php
/**
 * MuseDock CMS — REST API v1 Routes
 *
 * All endpoints require Bearer API key authentication.
 * Prefix: /api/v1/
 *
 * CORE routes (always loaded): tenants, pages, stats, tools, openapi
 * MODULE routes (conditional): posts, categories, tags (require blog module)
 */

use Screenart\Musedock\Route;
use Screenart\Musedock\Middlewares\ApiKeyAuth;

// ============================================================================
// CORS preflight
// ============================================================================
Route::options('/api/v1/{path:.*}', function () {
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Authorization, Content-Type, Accept');
    http_response_code(204);
    exit;
});

// ============================================================================
// Helper: auth + per-tool rate limit + confirmation + logging
// ============================================================================
function api_v1_auth(string $toolName = ''): void
{
    $auth = new ApiKeyAuth();
    $auth->handle();

    if ($toolName === '') return;

    $key = ApiKeyAuth::key();
    if (!$key) return;

    // Per-tool rate limit
    if (!\Screenart\Musedock\Services\ApiToolLogger::checkToolRateLimit(
        (int)$key->id, $toolName, (int)$key->rate_limit
    )) {
        $limit = \Screenart\Musedock\Services\ApiToolLogger::getToolRateLimit($toolName, (int)$key->rate_limit);
        $retryAfter = 60 - (int)date('s');
        $payload = [
            'success'     => false,
            'error'       => ['code' => 'TOOL_RATE_LIMITED', 'message' => "Rate limit for '{$toolName}': max {$limit}/min."],
            'retry_after' => $retryAfter,
            'tool'        => $toolName,
            'limit'       => $limit,
        ];
        if (ApiKeyAuth::isInternal()) {
            throw new \Screenart\Musedock\Services\Mcp\ApiAbort(429, $payload);
        }
        header("Retry-After: {$retryAfter}");
        http_response_code(429);
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Confirmation for dangerous actions
    $confirmation = \Screenart\Musedock\Services\ApiToolLogger::requiresConfirmation($toolName);
    if ($confirmation !== null) {
        if (ApiKeyAuth::isInternal()) {
            throw new \Screenart\Musedock\Services\Mcp\ApiAbort(428, array_merge(['success' => false], $confirmation));
        }
        http_response_code(428);
        echo json_encode(array_merge(['success' => false], $confirmation), JSON_UNESCAPED_UNICODE);
        exit;
    }

    // In internal (MCP) mode the MCP server logs the call itself
    if (ApiKeyAuth::isInternal()) return;

    // Logging (via shutdown so it captures the final status code)
    $GLOBALS['_api_tool_start'] = microtime(true);
    register_shutdown_function(function () use ($key, $toolName) {
        $startTime = $GLOBALS['_api_tool_start'] ?? null;
        $statusCode = http_response_code() ?: 200;
        $success = $statusCode >= 200 && $statusCode < 400;
        $tenantId = ApiKeyAuth::resolveTenantId();
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $path = $_SERVER['REQUEST_URI'] ?? '';
        $input = ApiKeyAuth::getJsonInput();

        \Screenart\Musedock\Services\ApiToolLogger::log(
            (int)$key->id, $tenantId, $toolName, $method, $path,
            $input, $statusCode, $success, $startTime
        );
    });
}

// ============================================================================
// CORE ROUTES — Always available
// ============================================================================

// ---------- Sondas del escudo ante bloqueos de Cloudflare (token de sonda propio, no API key) ----------
Route::get('/api/v1/edge-guard/targets', function () {
    \Screenart\Musedock\Controllers\Api\EdgeGuardProbeController::targets();
});
Route::post('/api/v1/edge-guard/report', function () {
    \Screenart\Musedock\Controllers\Api\EdgeGuardProbeController::report();
});
// Script de la sonda (código público, sin secretos) para instalarlo con curl
Route::get('/api/v1/edge-guard/probe.py', function () {
    header('Content-Type: text/x-python; charset=utf-8');
    readfile(APP_ROOT . '/cli/edge-guard-probe.py');
});

// ---------- Tenants ----------
Route::get('/api/v1/tenants', function () {
    api_v1_auth('list_tenants');
    (new \Screenart\Musedock\Controllers\Api\V1\TenantController())->index();
});

// Explicit editorial routes are registered before the generic page ID route.
foreach (\Screenart\Musedock\Services\Editorial\ApiRegistration::definitions() as $tool => $def) {
    $method=strtolower($def['method']);
    Route::$method($def['path'], function ($id=null) use ($tool) {
        api_v1_auth($tool);
        (new \Screenart\Musedock\Controllers\Api\V1\EditorialController())->handle($tool,$id===null?null:(int)$id);
    });
}

// ---------- Pages (CRUD) — Core ----------
Route::get('/api/v1/pages', function () {
    api_v1_auth('list_pages');
    (new \Screenart\Musedock\Controllers\Api\V1\PageController())->index();
});

Route::get('/api/v1/pages/{id}', function ($id) {
    api_v1_auth('get_page');
    (new \Screenart\Musedock\Controllers\Api\V1\PageController())->show((int) $id);
});

Route::post('/api/v1/pages', function () {
    api_v1_auth('create_page');
    (new \Screenart\Musedock\Controllers\Api\V1\PageController())->store();
});

Route::put('/api/v1/pages/{id}', function ($id) {
    api_v1_auth('update_page');
    (new \Screenart\Musedock\Controllers\Api\V1\PageController())->update((int) $id);
});

Route::delete('/api/v1/pages/{id}', function ($id) {
    api_v1_auth('delete_page');
    (new \Screenart\Musedock\Controllers\Api\V1\PageController())->destroy((int) $id);
});

// ---------- Stats / Metrics — Core ----------
Route::get('/api/v1/stats', function () {
    api_v1_auth();
    (new \Screenart\Musedock\Controllers\Api\V1\StatsController())->index();
});

// ---------- Tools Discovery — Core ----------
Route::get('/api/v1/tools', function () {
    api_v1_auth();
    $key = \Screenart\Musedock\Middlewares\ApiKeyAuth::key();
    $permissions = $key ? $key->getPermissions() : [];
    $tools = \Screenart\Musedock\Services\ApiToolsRegistry::all($permissions);

    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'success' => true,
        'tools'   => $tools,
        'count'   => count($tools),
    ], JSON_UNESCAPED_UNICODE);
});

// ---------- OpenAPI Schema — Core ----------
Route::get('/api/v1/openapi.yaml', function () {
    header('Content-Type: text/yaml; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    readfile(APP_ROOT . '/core/Controllers/Api/V1/openapi.yaml');
    exit;
});

// ============================================================================
// BLOG MODULE ROUTES — Only loaded if blog module is active
// ============================================================================
if (function_exists('is_module_active') && is_module_active('blog')) {

    // ---------- Categories (CRUD) ----------
    Route::get('/api/v1/categories', function () {
        api_v1_auth('list_categories');
        (new \Screenart\Musedock\Controllers\Api\V1\CategoryController())->index();
    });

    Route::get('/api/v1/categories/{id}', function ($id) {
        api_v1_auth('get_category');
        (new \Screenart\Musedock\Controllers\Api\V1\CategoryController())->show((int) $id);
    });

    Route::post('/api/v1/categories', function () {
        api_v1_auth('create_category');
        (new \Screenart\Musedock\Controllers\Api\V1\CategoryController())->store();
    });

    Route::put('/api/v1/categories/{id}', function ($id) {
        api_v1_auth('update_category');
        (new \Screenart\Musedock\Controllers\Api\V1\CategoryController())->update((int) $id);
    });

    Route::delete('/api/v1/categories/{id}', function ($id) {
        api_v1_auth('delete_category');
        (new \Screenart\Musedock\Controllers\Api\V1\CategoryController())->destroy((int) $id);
    });

    // ---------- Tags (CRUD) ----------
    Route::get('/api/v1/tags', function () {
        api_v1_auth('list_tags');
        (new \Screenart\Musedock\Controllers\Api\V1\TagController())->index();
    });

    Route::get('/api/v1/tags/{id}', function ($id) {
        api_v1_auth('get_tag');
        (new \Screenart\Musedock\Controllers\Api\V1\TagController())->show((int) $id);
    });

    Route::post('/api/v1/tags', function () {
        api_v1_auth('create_tag');
        (new \Screenart\Musedock\Controllers\Api\V1\TagController())->store();
    });

    Route::put('/api/v1/tags/{id}', function ($id) {
        api_v1_auth('update_tag');
        (new \Screenart\Musedock\Controllers\Api\V1\TagController())->update((int) $id);
    });

    Route::delete('/api/v1/tags/{id}', function ($id) {
        api_v1_auth('delete_tag');
        (new \Screenart\Musedock\Controllers\Api\V1\TagController())->destroy((int) $id);
    });

    // ---------- Posts (CRUD) ----------
    Route::get('/api/v1/posts', function () {
        api_v1_auth('list_posts');
        (new \Screenart\Musedock\Controllers\Api\V1\PostController())->index();
    });

    Route::get('/api/v1/posts/{id}', function ($id) {
        api_v1_auth('get_post');
        (new \Screenart\Musedock\Controllers\Api\V1\PostController())->show((int) $id);
    });

    Route::post('/api/v1/posts', function () {
        api_v1_auth('create_post');
        (new \Screenart\Musedock\Controllers\Api\V1\PostController())->store();
    });

    Route::put('/api/v1/posts/{id}', function ($id) {
        api_v1_auth('update_post');
        (new \Screenart\Musedock\Controllers\Api\V1\PostController())->update((int) $id);
    });

    Route::delete('/api/v1/posts/{id}', function ($id) {
        api_v1_auth('delete_post');
        (new \Screenart\Musedock\Controllers\Api\V1\PostController())->destroy((int) $id);
    });

    // ---------- Cross-publish (requires blog + cross-publisher plugin) ----------
    Route::post('/api/v1/posts/{id}/cross-publish', function ($id) {
        api_v1_auth('cross_publish');
        (new \Screenart\Musedock\Controllers\Api\V1\PostController())->crossPublish((int) $id);
    });

} // end blog module check

// ============================================================================
// MEDIA ROUTES — biblioteca de imágenes (requiere el módulo media-manager)
// ============================================================================
if (function_exists('is_module_active') && is_module_active('media-manager')) {

    Route::get('/api/v1/media', function () {
        api_v1_auth('list_media');
        (new \Screenart\Musedock\Controllers\Api\V1\MediaApiController())->index();
    });

    Route::post('/api/v1/media/generate', function () {
        api_v1_auth('generate_image');
        (new \Screenart\Musedock\Controllers\Api\V1\MediaApiController())->generate();
    });

    Route::post('/api/v1/media/upload', function () {
        api_v1_auth('upload_image');
        (new \Screenart\Musedock\Controllers\Api\V1\MediaApiController())->upload();
    });
}
