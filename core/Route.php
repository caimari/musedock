<?php
namespace Screenart\Musedock;

class Route {
    private static $routes = [];
    private static $middlewares = [];
	private static $namedRoutes = [];
	private static $groupStack = [];
    private static $lastRoute;

	 public static function get($path, $handler) {
		// Verificar si hay grupo activo
		$prefix = '';
		$middlewares = [];

		if (!empty(self::$groupStack)) {
			$group = end(self::$groupStack);
			$prefix = $group['prefix'] ?? '';
			$middlewares = $group['middleware'] ?? [];
		}

		// Concatenar prefijo
		$fullPath = rtrim($prefix . '/' . ltrim($path, '/'), '/');
		$fullPath = $fullPath === '' ? '/' : $fullPath;

		self::$routes['GET'][$fullPath] = $handler;
		self::$middlewares['GET'][$fullPath] = $middlewares;
		self::$lastRoute = ['method' => 'GET', 'path' => $fullPath];

		return new static;
	}

	public static function post($path, $handler) {
		// Verificar si hay grupo activo
		$prefix = '';
		$middlewares = [];

		if (!empty(self::$groupStack)) {
			$group = end(self::$groupStack);
			$prefix = $group['prefix'] ?? '';
			$middlewares = $group['middleware'] ?? [];
		}

		// Concatenar prefijo
		$fullPath = rtrim($prefix . '/' . ltrim($path, '/'), '/');
		$fullPath = $fullPath === '' ? '/' : $fullPath;

		self::$routes['POST'][$fullPath] = $handler;
		self::$middlewares['POST'][$fullPath] = $middlewares;
		self::$lastRoute = ['method' => 'POST', 'path' => $fullPath];

		return new static;
	}

	public static function put($path, $handler) {
    // Verificar si hay grupo activo
    $prefix = '';
    $middlewares = [];

    if (!empty(self::$groupStack)) {
        $group = end(self::$groupStack);
        $prefix = $group['prefix'] ?? '';
        $middlewares = $group['middleware'] ?? [];
    }

    // Concatenar prefijo
    $fullPath = rtrim($prefix . '/' . ltrim($path, '/'), '/');
    $fullPath = $fullPath === '' ? '/' : $fullPath;

    self::$routes['PUT'][$fullPath] = $handler;
    self::$middlewares['PUT'][$fullPath] = $middlewares;
    self::$lastRoute = ['method' => 'PUT', 'path' => $fullPath];

    return new static;
	}

	public static function delete($path, $handler) {
		// Verificar si hay grupo activo
		$prefix = '';
		$middlewares = [];

		if (!empty(self::$groupStack)) {
			$group = end(self::$groupStack);
			$prefix = $group['prefix'] ?? '';
			$middlewares = $group['middleware'] ?? [];
		}

		// Concatenar prefijo
		$fullPath = rtrim($prefix . '/' . ltrim($path, '/'), '/');
		$fullPath = $fullPath === '' ? '/' : $fullPath;

		self::$routes['DELETE'][$fullPath] = $handler;
		self::$middlewares['DELETE'][$fullPath] = $middlewares;
		self::$lastRoute = ['method' => 'DELETE', 'path' => $fullPath];

		return new static;
	}
	
		public static function patch($path, $handler) {
		// Verificar si hay grupo activo
		$prefix = '';
		$middlewares = [];

		if (!empty(self::$groupStack)) {
			$group = end(self::$groupStack);
			$prefix = $group['prefix'] ?? '';
			$middlewares = $group['middleware'] ?? [];
		}

		// Concatenar prefijo
		$fullPath = rtrim($prefix . '/' . ltrim($path, '/'), '/');
		$fullPath = $fullPath === '' ? '/' : $fullPath;

		self::$routes['PATCH'][$fullPath] = $handler;
		self::$middlewares['PATCH'][$fullPath] = $middlewares;
		self::$lastRoute = ['method' => 'PATCH', 'path' => $fullPath];

		return new static;
	}

	public static function options($path, $handler) {
		// Verificar si hay grupo activo
		$prefix = '';
		$middlewares = [];

		if (!empty(self::$groupStack)) {
			$group = end(self::$groupStack);
			$prefix = $group['prefix'] ?? '';
			$middlewares = $group['middleware'] ?? [];
		}

		// Concatenar prefijo
		$fullPath = rtrim($prefix . '/' . ltrim($path, '/'), '/');
		$fullPath = $fullPath === '' ? '/' : $fullPath;

		self::$routes['OPTIONS'][$fullPath] = $handler;
		self::$middlewares['OPTIONS'][$fullPath] = $middlewares;
		self::$lastRoute = ['method' => 'OPTIONS', 'path' => $fullPath];

		return new static;
	}

    public static function head($path, $handler) {
    $prefix = '';
    $middlewares = [];

    if (!empty(self::$groupStack)) {
        $group = end(self::$groupStack);
        $prefix = $group['prefix'] ?? '';
        $middlewares = $group['middleware'] ?? [];
    }

    $fullPath = rtrim($prefix . '/' . ltrim($path, '/'), '/');
    $fullPath = $fullPath === '' ? '/' : $fullPath;

    self::$routes['HEAD'][$fullPath] = $handler;
    self::$middlewares['HEAD'][$fullPath] = $middlewares;
    self::$lastRoute = ['method' => 'HEAD', 'path' => $fullPath];

    return new static;
}  
	
	public static function any($path, $handler) {
    $prefix = '';
    $middlewares = [];

    if (!empty(self::$groupStack)) {
        $group = end(self::$groupStack);
        $prefix = $group['prefix'] ?? '';
        $middlewares = $group['middleware'] ?? [];
    }

    $fullPath = rtrim($prefix . '/' . ltrim($path, '/'), '/');
    $fullPath = $fullPath === '' ? '/' : $fullPath;

    // Registrar para todos los métodos posibles
    $methods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'];

    foreach ($methods as $method) {
        self::$routes[$method][$fullPath] = $handler;
        self::$middlewares[$method][$fullPath] = $middlewares;
    }

    self::$lastRoute = ['method' => 'ANY', 'path' => $fullPath];

    return new static;
}
	
    public function middleware($middlewares) {
        $middlewares = is_array($middlewares) ? $middlewares : [$middlewares];
        $method = self::$lastRoute['method'];
        $path = self::$lastRoute['path'];
        self::$middlewares[$method][$path] = $middlewares;
        return $this;
    }
	
	public static function group(array $attributes, callable $callback)
	{
		// Añadir grupo al stack
		self::$groupStack[] = $attributes;

		// Ejecutar las rutas del grupo
		$callback();

		// Quitar grupo del stack después
		array_pop(self::$groupStack);
	}

	
	public function name(string $name) {
    $method = self::$lastRoute['method'];
    $path = self::$lastRoute['path'];
    self::$namedRoutes[$name] = ['method' => $method, 'path' => $path];
    return $this;
	}


public static function resolve() {
    // Usar SessionSecurity para iniciar sesión correctamente
    // Esto maneja expiración, regeneración de ID, y restauración desde "remember me"
    if (!(defined('MUSEDOCK_STATELESS_REQUEST') && MUSEDOCK_STATELESS_REQUEST)) {
        \Screenart\Musedock\Security\SessionSecurity::startSession();
    }

    // DEBUG: Log estado de sesión para diagnóstico de AJAX
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    if (strpos($uri, '/musedock/run-seeders') !== false) {
        error_log("=== DEBUG run-seeders ===");
        error_log("Session ID: " . '[oculto]'); /* Auditoría 2026-10-05: sin secretos de sesión en logs */
        error_log("PHPSESSID cookie: " . (isset($_COOKIE['PHPSESSID']) ? 'SET' : 'NOT SET')); /* Auditoría 2026-10-05: sin secretos de sesión en logs */
        error_log("Session keys: " . json_encode(array_keys($_SESSION)));
        error_log("Has _csrf_token: " . (isset($_SESSION['_csrf_token']) ? 'YES' : 'NO'));
        error_log("Has super_admin: " . (isset($_SESSION['super_admin']) ? 'YES' : 'NO'));
        error_log("POST _token: " . (isset($_POST['_token']) ? 'SET' : 'NOT SET')); /* Auditoría 2026-10-05: sin secretos de sesión en logs */
        error_log("=========================");
    }

    // Detectar si nos mandan ?lang=xx en la URL
    // Auditoría 2026-11-30: antes se guardaba sin validar (arrays o "../x" acababan en lang/{ctx}/{locale}.json).
    // Solo códigos con formato de idioma y, si se pueden leer, que estén entre los idiomas activos del sitio.
    if (isset($_GET['lang'])) {
        $reqLang = $_GET['lang'];
        if (is_string($reqLang) && preg_match('/^[a-z]{2}(?:[-_][A-Za-z]{2})?$/D', $reqLang)) {
            $activeLangs = [];
            try {
                $activeLangs = \Screenart\Musedock\Services\LanguageUrl::activeLanguages();
            } catch (\Throwable $e) {
                $activeLangs = [];
            }
            if (empty($activeLangs) || in_array($reqLang, $activeLangs, true)) {
                $_SESSION['lang'] = $reqLang;
            }
        }
    }

    // --- PROTECCIÓN CSRF GLOBAL ---
    // Verificar CSRF en todas las peticiones que modifiquen datos
    $method = $_SERVER['REQUEST_METHOD'];

    // Soporte para method spoofing (como Laravel)
    // Los formularios HTML solo soportan GET y POST, pero podemos simular PUT/PATCH/DELETE
    if ($method === 'POST' && isset($_POST['_method'])) {
        error_log("ROUTE: Method spoofing detectado - _method=" . $_POST['_method']);
        $spoofedMethod = strtoupper($_POST['_method']);
        if (in_array($spoofedMethod, ['PUT', 'PATCH', 'DELETE'])) {
            $method = $spoofedMethod;
            error_log("ROUTE: Método cambiado de POST a {$method}");
        }
    }

    if (filter_var(\Screenart\Musedock\Env::get('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN)) { error_log("ROUTE: Método final para routing: {$method}"); } // Auditoría 2026-10-05: solo en depuración

    if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'])) {
        // Rutas excluidas de CSRF (APIs públicas y rutas internas seguras)
        // Auditoría 2026-11-30: antes se comparaba también por SUFIJO (cualquier URI terminada en /clear-flashes,
        // /api/v1/ o /api/webhooks/ se saltaba el CSRF). Ahora: prefijos solo para APIs sin sesión y rutas exactas.
        $csrfExcludedPrefixes = [
            // '/api/ai/' quitado (Auditoría 2026-10-05): usa la sesión del admin, así que necesita CSRF; los JS envían X-CSRF-TOKEN
            '/api/v1/',         // API REST v1 (autenticación por API key / Bearer, no sesión)
            '/api/webhooks/',   // Webhooks (firmados por el emisor)
            '/shop/webhook/',   // Stripe webhooks (verificados por firma)
        ];
        $csrfExcludedExact = [
            '/api/analytics/track',               // beacon público de analítica
            '/musedock/clear-flashes',            // limpieza de flashes (verifica sesión admin internamente)
            '/musedock/settings/clear-flashes',
        ];

        $currentUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
        if (!is_string($currentUri) || $currentUri === '') {
            $currentUri = '/';
        }
        // Servidor MCP y endpoints OAuth máquina-a-máquina: autenticación por token/cliente,
        // sin sesión (coincidencia exacta). /oauth/authorize (consentimiento) SÍ lleva CSRF.
        $skipCsrf = (bool) preg_match('#^/mcp/(cross-publisher|news-aggregator)/?$#D', $currentUri)
            || (bool) preg_match('#^/mcp-auth/(cms|cross-publisher|news-aggregator)/(token|revoke)/?$#D', $currentUri)
            || in_array(rtrim($currentUri, '/'), ['/mcp', '/oauth/register', '/oauth/token', '/oauth/revoke'], true);

        $uriNoSlash = rtrim($currentUri, '/');
        if (in_array($uriNoSlash, $csrfExcludedExact, true)) {
            $skipCsrf = true;
        }
        // Limpieza de flashes del panel del tenant: exactamente /{admin_path}/clear-flashes
        if (!$skipCsrf && isset($GLOBALS['tenant']['admin_path']) && is_string($GLOBALS['tenant']['admin_path'])) {
            $tenantAdminPath = '/' . trim($GLOBALS['tenant']['admin_path'], '/');
            if ($uriNoSlash === $tenantAdminPath . '/clear-flashes') {
                $skipCsrf = true;
            }
        }
        if (!$skipCsrf) {
            foreach ($csrfExcludedPrefixes as $excludedPrefix) {
                if (strpos($currentUri, $excludedPrefix) === 0) {
                    $skipCsrf = true;
                    break;
                }
            }
        }

        if (!$skipCsrf) {
            $middlewareRegistry = require __DIR__ . '/MiddlewareRegistry.php';
            if (isset($middlewareRegistry['csrf'])) {
                $csrfMiddleware = new $middlewareRegistry['csrf']();
                if (!$csrfMiddleware->handle()) {
                    return; // CSRF falló, el middleware ya manejó la respuesta
                }
            }
        }
    }
    // --------------------------------------------------------

    // --- Ejecutar siempre el middleware de idioma ---
    $middlewareRegistry = require __DIR__ . '/MiddlewareRegistry.php';
    if (isset($middlewareRegistry['language'])) {
        $languageMiddlewareClass = $middlewareRegistry['language'];
        $languageMiddleware = new $languageMiddlewareClass();
        $languageMiddleware->handle();
    }
    // --------------------------------------------------------

    $uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';
    $uri = rtrim($uri, '/');
    $uri = $uri === '' ? '/' : $uri;

    // HEAD requests deben resolverse como GET (RFC 7231 §4.3.2)
    // Esto es crítico para SEO: Google usa HEAD para verificar URLs del sitemap
    if ($method === 'HEAD') {
        $method = 'GET';
    }

    // Solo loguear en modo debug
    $isDebug = \Screenart\Musedock\Env::get('APP_DEBUG', false);
    if ($isDebug) {
        error_log("ROUTE: Buscando ruta - Método: {$method}, URI: {$uri}");
        error_log("ROUTE: Rutas disponibles para {$method}: " . (isset(self::$routes[$method]) ? implode(', ', array_keys(self::$routes[$method])) : 'ninguna'));
    }

    // Buscar coincidencias exactas primero
    if (isset(self::$routes[$method][$uri])) {
        if ($isDebug) {
            error_log("ROUTE: Coincidencia exacta encontrada para {$method} {$uri}");
        }
        $handler = self::$routes[$method][$uri];
        $middlewares = self::$middlewares[$method][$uri] ?? [];
        if (!self::enforceSuperadminAuth($uri, $middlewares)) return;
        if (!self::enforceTenantAdminAuth($uri, $middlewares)) return;
        if (!self::runMiddlewares($middlewares)) return;
        return self::callHandler($handler);
    }

    // Buscar coincidencias con parámetros dinámicos
    if (isset(self::$routes[$method]) && is_array(self::$routes[$method])) {
        foreach (self::$routes[$method] as $route => $handler) {
            // Soporte para parámetros wildcard {param:.*} que capturan todo (incluyendo /)
            // y parámetros normales {param} que capturan hasta el siguiente /
            $routePattern = preg_replace_callback('#\{([^\}:]+)(:([^\}]+))?\}#', function($matches) {
                $paramName = $matches[1];
                $pattern = $matches[3] ?? null;

                // Si hay un patrón personalizado como {path:.*}, usar ese patrón
                if ($pattern) {
                    return '(' . $pattern . ')';
                }

                // Por defecto, capturar hasta el siguiente /
                return '([^/]+)';
            }, $route);

            $routeRegex = "#^" . $routePattern . "$#";

            if (preg_match($routeRegex, $uri, $matches)) {
                if ($isDebug) {
                    error_log("ROUTE: Coincidencia dinámica encontrada - Ruta: {$route}, URI: {$uri}");
                }
                array_shift($matches); // Quitamos el match completo
                $middlewares = self::$middlewares[$method][$route] ?? [];
                if (!self::enforceSuperadminAuth($uri, $middlewares)) return;
                if (!self::enforceTenantAdminAuth($uri, $middlewares)) return;
                if (!self::runMiddlewares($middlewares)) return;
                return self::callHandler($handler, $matches);
            }
        }
    }

    // Si no se encuentra la ruta -> error 404 bonito
    error_log("ROUTE 404: No se encontró ninguna ruta para {$method} {$uri} - Host: " . ($_SERVER['HTTP_HOST'] ?? 'unknown'));
    http_response_code(404);

    self::render404Page();
}

private static function enforceTenantAdminAuth(string $uri, array $middlewares): bool
{
    if (!isset($GLOBALS['tenant'])) {
        return true;
    }

    $adminBase = '/' . trim(($GLOBALS['tenant']['admin_path'] ?? 'admin'), '/');
    $isAdminArea = ($uri === $adminBase) || (strpos($uri, $adminBase . '/') === 0);
    if (!$isAdminArea) {
        return true;
    }

    // Rutas públicas del panel (sin sesión): login y reset de contraseña
    if ($uri === $adminBase . '/invitation' || preg_match('#^' . preg_quote($adminBase, '#') . '/invitation/[a-f0-9]{64}$#D', $uri)) {
        return true; // The invitation controller binds a one-use token to this tenant and requires CSRF.
    }
    $publicAdminPrefixes = [
        $adminBase . '/login',
        $adminBase . '/password/forgot',
        $adminBase . '/password/reset',
    ];

    foreach ($publicAdminPrefixes as $prefix) {
        if ($uri === $prefix || strpos($uri, $prefix . '/') === 0) {
            return true;
        }
    }

    // Si la ruta ya declara auth, no repetir (evita doble trabajo/logs)
    foreach ($middlewares as $entry) {
        if (is_string($entry)) {
            [$name] = array_pad(explode(':', $entry, 2), 2, null);
            if ($name === 'auth' || $name === 'AuthMiddleware') {
                return true;
            }
        } elseif (is_object($entry)) {
            $class = get_class($entry);
            if ($class === \Screenart\Musedock\Middlewares\AuthMiddleware::class) {
                return true;
            }
        }
    }

    $middlewareRegistry = require __DIR__ . '/MiddlewareRegistry.php';
    if (!isset($middlewareRegistry['auth'])) {
        return false;
    }

    $authMiddlewareClass = $middlewareRegistry['auth'];
    $authMiddleware = new $authMiddlewareClass();
    $result = $authMiddleware->handle();

    return $result !== false;
}

private static function enforceSuperadminAuth(string $uri, array $middlewares): bool
{
    $configured = \Screenart\Musedock\Env::get('ADMIN_PATH_MUSEDOCK', 'musedock');
    $configuredBase = '/' . trim((string)$configured, '/');
    $legacyBase = '/musedock';

    $bases = array_values(array_unique(array_filter([$configuredBase, $legacyBase])));

    $matchedBase = null;
    foreach ($bases as $base) {
        if ($uri === $base || strpos($uri, $base . '/') === 0) {
            $matchedBase = $base;
            break;
        }
    }

    if ($matchedBase === null) {
        return true;
    }

    // Rutas públicas del superadmin (sin sesión)
    $publicPrefixes = [
        $matchedBase . '/login',
        $matchedBase . '/password/forgot',
        $matchedBase . '/password/email',
        $matchedBase . '/password/reset',
        $matchedBase . '/captcha',
        $matchedBase . '/language/switch',
    ];

    foreach ($publicPrefixes as $prefix) {
        if ($uri === $prefix || strpos($uri, $prefix . '/') === 0) {
            return true;
        }
    }

    // Si la ruta ya declara superadmin, no repetir
    foreach ($middlewares as $entry) {
        if (is_string($entry)) {
            [$name] = array_pad(explode(':', $entry, 2), 2, null);
            if ($name === 'superadmin') {
                return true;
            }
        } elseif (is_object($entry)) {
            $class = get_class($entry);
            if ($class === \Screenart\Musedock\Middlewares\SuperAdminMiddleware::class) {
                return true;
            }
        }
    }

    $middlewareRegistry = require __DIR__ . '/MiddlewareRegistry.php';
    if (!isset($middlewareRegistry['superadmin'])) {
        return false;
    }

    $superadminMiddlewareClass = $middlewareRegistry['superadmin'];
    $superadminMiddleware = new $superadminMiddlewareClass();
    $result = $superadminMiddleware->handle();

    return $result !== false;
}

/**
 * Renderiza una página 404 atractiva.
 * Intenta usar la plantilla del tema, si falla usa un HTML genérico.
 */
private static function render404Page(): void
{
    // Limpiar TODOS los buffers de output para evitar interferencias
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    // Para peticiones AJAX devolver JSON en vez de HTML
    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
              strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
              (!empty($_SERVER['HTTP_ACCEPT']) &&
              strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

    if ($isAjax) {
        if (!headers_sent()) {
            http_response_code(404);
            header('Content-Type: application/json; charset=UTF-8');
            header('Cache-Control: no-cache, no-store, must-revalidate');
        }
        echo json_encode([
            'success' => false,
            'error' => 'Ruta no encontrada',
            'message' => 'La ruta solicitada no existe: ' . ($_SERVER['REQUEST_URI'] ?? ''),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Asegurar headers correctos
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-cache, no-store, must-revalidate');
    }

    // Usar directamente el HTML genérico que SIEMPRE funciona (sin dependencias)
    // Esto garantiza que siempre se muestre una página 404 bonita
    try {
        echo \Screenart\Musedock\View::renderTheme('404');
    } catch (\Throwable $e) {
        self::renderGeneric404Html();
    }

    // Forzar el envío del output y terminar la ejecución
    if (ob_get_level() > 0) {
        ob_end_flush();
    }
    flush();
    exit;
}

/**
 * Renderiza un HTML 404 genérico y atractivo sin dependencias externas.
 */
private static function renderGeneric404Html(): void
{
    $requestUri = htmlspecialchars($_SERVER['REQUEST_URI'] ?? '/', ENT_QUOTES, 'UTF-8');
    $homeUrl = '/';

    // Detectar si hay un tenant para obtener el nombre del sitio
    $siteName = 'Este sitio';
    if (isset($GLOBALS['tenant']['name'])) {
        $siteName = htmlspecialchars($GLOBALS['tenant']['name'], ENT_QUOTES, 'UTF-8');
    }

    // Textos en el idioma del sitio (inglés si es «en»; español en cualquier otro caso, como hasta ahora)
    $en = function_exists('detectLanguage') && detectLanguage() === 'en';
    $lang = $en ? 'en' : 'es';
    $tTitle = $en ? 'Page not found' : 'Página no encontrada';
    $tMsg1 = $en ? 'Sorry, the page you are looking for does not exist or has been moved.' : 'Lo sentimos, la página que buscas no existe o ha sido movida.';
    $tMsg2 = $en ? 'The link may be broken or the address may be wrong.' : 'Puede que el enlace esté roto o la dirección sea incorrecta.';
    $tHome = $en ? 'Back to home' : 'Ir al inicio';
    $tBack = $en ? 'Go back' : 'Volver atrás';

    echo <<<HTML
<!DOCTYPE html>
<html lang="{$lang}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>404 - {$tTitle}</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: #fff;
            padding: 20px;
        }

        .container {
            text-align: center;
            max-width: 600px;
            animation: fadeIn 0.6s ease-out;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .error-code {
            font-size: clamp(100px, 20vw, 180px);
            font-weight: 800;
            line-height: 1;
            text-shadow: 4px 4px 0 rgba(0,0,0,0.1);
            margin-bottom: 20px;
            background: linear-gradient(180deg, #fff 0%, rgba(255,255,255,0.7) 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .error-title {
            font-size: clamp(24px, 5vw, 36px);
            font-weight: 600;
            margin-bottom: 15px;
            text-shadow: 1px 1px 2px rgba(0,0,0,0.1);
        }

        .error-message {
            font-size: 18px;
            opacity: 0.9;
            margin-bottom: 40px;
            line-height: 1.6;
        }

        .buttons {
            display: flex;
            gap: 15px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 14px 28px;
            border-radius: 50px;
            font-size: 16px;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s ease;
            cursor: pointer;
            border: none;
        }

        .btn-primary {
            background: #fff;
            color: #667eea;
            box-shadow: 0 4px 15px rgba(0,0,0,0.2);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0,0,0,0.3);
        }

        .btn-secondary {
            background: rgba(255,255,255,0.15);
            color: #fff;
            border: 2px solid rgba(255,255,255,0.3);
        }

        .btn-secondary:hover {
            background: rgba(255,255,255,0.25);
            border-color: rgba(255,255,255,0.5);
        }

        .illustration {
            margin-bottom: 30px;
        }

        .illustration svg {
            width: 120px;
            height: 120px;
            opacity: 0.9;
        }

        .site-name {
            margin-top: 50px;
            font-size: 14px;
            opacity: 0.7;
        }

        @media (max-width: 480px) {
            .buttons {
                flex-direction: column;
                align-items: center;
            }

            .btn {
                width: 100%;
                justify-content: center;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="illustration">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="10"/>
                <path d="M16 16s-1.5-2-4-2-4 2-4 2"/>
                <line x1="9" y1="9" x2="9.01" y2="9"/>
                <line x1="15" y1="9" x2="15.01" y2="9"/>
            </svg>
        </div>

        <div class="error-code">404</div>

        <h1 class="error-title">{$tTitle}</h1>

        <p class="error-message">
            {$tMsg1}<br>
            {$tMsg2}
        </p>

        <div class="buttons">
            <a href="{$homeUrl}" class="btn btn-primary">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/>
                    <polyline points="9 22 9 12 15 12 15 22"/>
                </svg>
                {$tHome}
            </a>
            <button onclick="history.back()" class="btn btn-secondary">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <line x1="19" y1="12" x2="5" y2="12"/>
                    <polyline points="12 19 5 12 12 5"/>
                </svg>
                {$tBack}
            </button>
        </div>

        <p class="site-name">{$siteName}</p>
    </div>
</body>
</html>
HTML;
}



private static function callHandler($handler, $params = [])
{
    if (is_callable($handler)) {
        echo call_user_func_array($handler, $params);
        return;
    }

    if (is_string($handler) && str_contains($handler, '@')) {
        list($controllerPart, $method) = explode('@', $handler, 2);

        $fullClassName = null;
        $controllerInstance = null;

        // === Intento 0: Namespace completo (nuevo) ===
        if (str_contains($controllerPart, '\\')) {
            $fullClassName = $controllerPart;
            
            Logger::debug("Intento cargar controlador con namespace completo: {$fullClassName}");
            
            if (class_exists($fullClassName)) {
                try {
                    $controllerInstance = new $fullClassName();
                    Logger::debug("Se instanció correctamente el controlador con namespace completo: {$fullClassName}");
                } catch (\Throwable $e) {
                    Logger::exception($e, 'ERROR', [
                        'source' => 'Route::callHandler',
                        'handler' => $handler,
                        'message' => 'Error instanciando controlador con namespace completo'
                    ]);
                }
            } else {
                Logger::error("La clase '{$fullClassName}' no existe o no se puede cargar automáticamente.");
                
                // Intento adicional - buscar el archivo manualmente
                $namespaceSegments = explode('\\', $controllerPart);
                $className = array_pop($namespaceSegments);
                
                // Buscar si estamos en un módulo
                if (count($namespaceSegments) >= 2 && $namespaceSegments[0] !== 'Screenart') {
                    $moduleDir = APP_ROOT . '/modules/' . $namespaceSegments[0];
                    $possiblePath = $moduleDir . '/' . strtolower($namespaceSegments[1]) . '/' . $className . '.php';
                    
                    Logger::debug("Intentando cargar manualmente: {$possiblePath}");
                    
                    if (file_exists($possiblePath)) {
                        require_once $possiblePath;
                        if (class_exists($fullClassName)) {
                            try {
                                $controllerInstance = new $fullClassName();
                                Logger::debug("Se cargó e instanció manualmente: {$fullClassName}");
                            } catch (\Throwable $e) {
                                Logger::exception($e, 'ERROR', [
                                    'source' => 'Route::callHandler',
                                    'handler' => $handler,
                                    'message' => 'Error instanciando controlador cargado manualmente'
                                ]);
                            }
                        }
                    }
                }
            }
        }

        // === Intento 1: Módulos ===
        if ($controllerInstance === null && str_contains($controllerPart, '.')) {
            list($moduleSlug, $controllerName) = explode('.', $controllerPart, 2);
            $moduleNamespace = slugToPascalCase($moduleSlug);
            $controllerClass = slugToPascalCase($controllerName);

            $fullClassName = "Screenart\\Musedock\\Modules\\{$moduleNamespace}\\Controllers\\{$controllerClass}";
            
            Logger::debug("Intento cargar controlador de módulo: {$fullClassName}");

            if (class_exists($fullClassName)) {
                try {
                    $controllerInstance = new $fullClassName();
                    Logger::debug("Se instanció correctamente el controlador de módulo: {$fullClassName}");
                } catch (\Throwable $e) {
                    Logger::exception($e, 'ERROR', [
                        'source' => 'Route::callHandler',
                        'handler' => $handler,
                        'message' => 'Error instanciando controlador de módulo'
                    ]);
                }
            }
        }

        // === Intento 2: Core ===
        if ($controllerInstance === null && str_contains($controllerPart, '.')) {
            list($prefix, $controllerName) = explode('.', $controllerPart, 2);
            $prefixNamespace = slugToPascalCase($prefix);
            $controllerClass = slugToPascalCase($controllerName);

            $fullClassName = "Screenart\\Musedock\\Controllers\\{$prefixNamespace}\\{$controllerClass}";
            
            Logger::debug("Intento cargar controlador de core: {$fullClassName}");

            if (class_exists($fullClassName)) {
                try {
                    $controllerInstance = new $fullClassName();
                    Logger::debug("Se instanció correctamente el controlador de core: {$fullClassName}");
                } catch (\Throwable $e) {
                    Logger::exception($e, 'ERROR', [
                        'source' => 'Route::callHandler',
                        'handler' => $handler,
                        'message' => 'Error instanciando controlador de core'
                    ]);
                    http_response_code(500);
                    echo "Error interno: No se pudo instanciar el controlador.";
                    return;
                }
            }
        }

        // === Ejecución del método ===
        if ($controllerInstance !== null) {
            try {
                // === SEGURIDAD: Verificar que el método tiene checkPermission() ===
                // Solo aplicar a controladores de Superadmin
                if (str_contains($fullClassName, 'Controllers\\Superadmin\\')) {
                    if (!Middlewares\EnforcePermissionMiddleware::handle($fullClassName, $method)) {
                        return; // Acceso denegado - el middleware ya redirigió
                    }
                }

                $refMethod = new \ReflectionMethod($controllerInstance, $method);

                if (!$refMethod->isPublic()) {
                    throw new \RuntimeException("Método '{$method}' no es público.");
                }

                // Ejecutar método y capturar el resultado
                $result = $refMethod->invokeArgs($controllerInstance, $params);

                // Si el método devuelve algo → imprimirlo automáticamente
                if ($result !== null) {
                    echo $result;
                }

                return;

            } catch (\ReflectionException $e) {
                Logger::error("Método '{$method}' no encontrado en la clase '" . get_class($controllerInstance) . "'.");
                \Screenart\Musedock\ErrorHandler::http(500, "Método '{$method}' no encontrado.");
                return;

            } catch (\Throwable $e) {
                Logger::exception($e, 'ERROR', [
                    'source' => 'Route::callHandler',
                    'handler' => $handler,
                    'message' => 'Error al ejecutar el método del controlador'
                ]);
                \Screenart\Musedock\ErrorHandler::render($e, 500, 'Error en la Aplicación');
                return;
            }
        }

        Logger::error("Error: Controlador o clase '{$controllerPart}' no encontrado en core ni en módulos.");
        \Screenart\Musedock\ErrorHandler::http(500, "Controlador o clase '{$controllerPart}' no encontrado.");
        return;
    }

    Logger::error("Handler inválido proporcionado a la ruta.", ['handler' => $handler]);
    \Screenart\Musedock\ErrorHandler::http(500, "Handler inválido.");
}
	
/** Read-only route descriptions for extensions reserving public URLs; includes module routes. */
public static function definitions(string $method = 'GET'): array
{
    $result = [];
    $names = [];
    $method = strtoupper($method);
    foreach (self::$namedRoutes as $routeName => $definition) {
        if (($definition['method'] ?? '') === $method) $names[$definition['path']] = $routeName;
    }
    foreach (self::$routes[$method] ?? [] as $path => $handler) {
        $result[] = ['path' => $path, 'name' => $names[$path] ?? ''];
    }
    return $result;
}

public static function getPathByName(string $name, array $params = []): ?string
{
    if (!isset(self::$namedRoutes[$name])) {
        return null;
    }

    $path = self::$namedRoutes[$name]['path'];

    // route('x', 39) llega como ['id' => 39]: si la ruta no tiene {id} pero sí un único parámetro
    // (p. ej. /admin/custom-forms/{formId}/submissions), el valor va a ese parámetro.
    // Antes quedaba vacío (/admin/custom-forms//submissions → 404).
    if (count($params) === 1 && array_key_exists('id', $params) && strpos($path, '{id}') === false
        && preg_match_all('/\{([^\}]+)\}/', $path, $placeholders) === 1) {
        $params = [$placeholders[1][0] => $params['id']];
    }

    // Reemplazar los {parametros} por valores reales si existen
    foreach ($params as $key => $value) {
        if ($value !== null) {
            $path = preg_replace('/\{' . preg_quote($key, '/') . '\}/', (string)$value, $path);
        }
    }

    // Eliminar cualquier parámetro sin reemplazar (opcional)
    // Aquí está la corrección para evitar el problema con null
    $path = preg_replace('/\{[^\}]+\}/', '', $path);
    
    // También podemos hacer el reemplazo más explícito:
    // $path = preg_replace('/\{[^\}]+\}/', (string)'', $path);
    
    $path = rtrim($path, '/');

    return $path ?: '/';
}

/**
 * Ejecuta una ruta registrada dentro del proceso actual (sin HTTP) y devuelve
 * lo que haya impreso. Solo para rutas de /api/v1/, que se autentican dentro
 * de su handler; la usa el servidor MCP para reutilizar la API REST.
 *
 * @return string|null Salida capturada, o null si no hay ruta que coincida
 */
public static function dispatchInternal(string $method, string $uri): ?string
{
    $method = strtoupper($method);
    $uri = rtrim($uri, '/');

    if (!str_starts_with($uri, '/api/v1/')) {
        throw new \InvalidArgumentException('dispatchInternal solo admite rutas /api/v1/');
    }

    $handler = null;
    $params = [];

    if (isset(self::$routes[$method][$uri])) {
        $handler = self::$routes[$method][$uri];
    } else {
        foreach (self::$routes[$method] ?? [] as $route => $candidate) {
            $routePattern = preg_replace_callback('#\{([^\}:]+)(:([^\}]+))?\}#', function ($matches) {
                return isset($matches[3]) ? '(' . $matches[3] . ')' : '([^/]+)';
            }, $route);

            if (preg_match('#^' . $routePattern . '$#', $uri, $matches)) {
                array_shift($matches);
                $handler = $candidate;
                $params = $matches;
                break;
            }
        }
    }

    if ($handler === null) {
        return null;
    }

    ob_start();
    try {
        self::callHandler($handler, $params);
    } finally {
        $output = ob_get_clean();
    }

    return $output;
}

private static function runMiddlewares(array $middlewares): bool
{
    $middlewareRegistry = require __DIR__ . '/MiddlewareRegistry.php';
    $isDebug = \Screenart\Musedock\Env::get('APP_DEBUG', false);

    // Iniciar registro de ejecución de middlewares (solo en debug)
    if ($isDebug) {
        $requestUri = $_SERVER['REQUEST_URI'] ?? 'unknown';
        $middlewareChain = [];
        $startTime = microtime(true);

        error_log("==================== INICIO EJECUCIÓN MIDDLEWARES ====================");
        error_log("URL: $requestUri");
        error_log("Middleware chain: " . json_encode($middlewares));

        // Detectar tipo de usuario para diagnóstico
        $userType = 'guest';
        if (isset($_SESSION['super_admin'])) $userType = 'super_admin';
        elseif (isset($_SESSION['admin'])) $userType = 'admin';
        elseif (isset($_SESSION['user'])) $userType = 'user';
        error_log("Tipo de usuario: $userType");

        // Información adicional para admins (detectar bucles)
        if ($userType === 'admin') {
            $referer = $_SERVER['HTTP_REFERER'] ?? 'none';
            error_log("Referrer: $referer");

            // Verificar posibles bucles de redirección
            if (strpos($referer, $requestUri) !== false) {
                error_log("⚠️ POSIBLE BUCLE DE REDIRECCIÓN DETECTADO ($referer -> $requestUri)");
            }
        }
    }

    foreach ($middlewares as $index => $entry) {
        $middlewareName = is_string($entry) ? $entry : get_class($entry);

        if ($isDebug) {
            $middlewareStart = microtime(true);
            error_log("[$index] Ejecutando middleware: $middlewareName");
        }

        // Si la entrada es string, puede llevar parámetro tras ":"
        if (is_string($entry)) {
            // Separa nombre y parámetro (si lo hay)
            list($name, $param) = array_pad(explode(':', $entry, 2), 2, null);

            if (!isset($middlewareRegistry[$name])) {
                if ($isDebug) {
                    error_log("[$index] Error: Middleware '{$name}' no registrado");
                }
                return false;
            }

            $class = $middlewareRegistry[$name];

            if ($isDebug) {
                error_log("[$index] Clase a instanciar: $class" . ($param ? " con parámetro: $param" : ""));
            }

            // Instancia con o sin parámetro
            $instance = $param
                ? new $class($param)
                : new $class();
        }
        // Si hubiera objetos, podrías cogerlos directamente (opcional)
        elseif (is_object($entry)) {
            $instance = $entry;
            if ($isDebug) {
                error_log("[$index] Instancia directa de: " . get_class($instance));
            }
        }
        else {
            if ($isDebug) {
                error_log("[$index] Error: Middleware inválido");
            }
            return false;
        }

        // Comprobación de método handle()
        if (!method_exists($instance, 'handle')) {
            if ($isDebug) {
                error_log("[$index] Error: El middleware '". get_class($instance) ."' no tiene método handle()");
            }
            return false;
        }

        // Ejecución del middleware con registro de tiempo
        $result = null;
        try {
            if ($isDebug) {
                error_log("[$index] Iniciando ejecución del middleware");
            }

            $result = $instance->handle();

            if ($isDebug) {
                $middlewareEnd = microtime(true);
                $executionTime = round(($middlewareEnd - $middlewareStart) * 1000, 2);
            }

            if ($result === false) {
                if ($isDebug) {
                    error_log("[$index] Middleware interrumpido con resultado FALSE ($executionTime ms)");
                    error_log("==================== FIN EJECUCIÓN MIDDLEWARES (INTERRUMPIDO) ====================");
                }
                return false;
            }

            if ($isDebug) {
                error_log("[$index] Middleware completado con éxito ($executionTime ms)");
                $middlewareChain[] = $middlewareName;
            }

        } catch (\Exception $e) {
            // Los errores críticos siempre se loguean
            error_log("[$index] EXCEPCIÓN en middleware: " . $e->getMessage());
            if ($isDebug) {
                error_log("[$index] Traza: " . $e->getTraceAsString());
                error_log("==================== FIN EJECUCIÓN MIDDLEWARES (EXCEPCIÓN) ====================");
            }
            return false;
        }
    }

    if ($isDebug) {
        $totalTime = round((microtime(true) - $startTime) * 1000, 2);
        error_log("Cadena completa de middlewares ejecutados: " . implode(' -> ', $middlewareChain));
        error_log("Tiempo total de ejecución: $totalTime ms");
        error_log("==================== FIN EJECUCIÓN MIDDLEWARES (ÉXITO) ====================");
    }

    return true;
}


}
