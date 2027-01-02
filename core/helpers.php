<?php

use Screenart\Musedock\Database;
use Screenart\Musedock\Models\Language;
use Screenart\Musedock\Helpers\SliderHelper;

if (!function_exists('debug_log')) {
    /**
     * Log de debug que solo escribe cuando APP_DEBUG=true
     * Usar en lugar de error_log() para mensajes informativos
     *
     * @param string $message
     * @return void
     */
    function debug_log(string $message): void {
        static $debug = null;
        if ($debug === null) {
            $debug = \Screenart\Musedock\Env::get('APP_DEBUG', false);
        }
        if ($debug) {
            error_log($message);
        }
    }
}

if (!function_exists('env')) {
    /**
     * Get environment variable value
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    function env($key, $default = null) {
        return \Screenart\Musedock\Env::get($key, $default);
    }
}

if (!function_exists('dd')) {
    function dd($var) {
        echo "<pre>";
        var_dump($var);
        echo "</pre>";
        die;
    }
}

if (!function_exists('csrf_token')) {
    function csrf_token() {
        try {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                error_log("csrf_token(): Sesión no activa, iniciando sesión...");
                session_start();
            }

            if (empty($_SESSION['_csrf_token'])) {
                $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
                // Auditoría 2026-10-05: nunca escribir el token (ni parte) en los logs; solo aviso en depuración
                if (filter_var(\Screenart\Musedock\Env::get('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN)) { error_log("csrf_token(): Token CSRF generado"); }
            }

            $token = $_SESSION['_csrf_token'] ?? '';

            if (empty($token)) {
                error_log("csrf_token(): WARNING - Token está vacío después de generación!");
            }

            return $token;
        } catch (\Exception $e) {
            error_log("csrf_token(): ERROR - " . $e->getMessage());
            return '';
        }
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field() {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(csrf_token()) . '">';
    }
}

if (!function_exists('validate_csrf')) {
    function validate_csrf($token) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // Un token enviado como array (p. ej. _csrf[]=x) daba TypeError en hash_equals → 500
        return isset($_SESSION['_csrf_token']) && is_string($_SESSION['_csrf_token'])
            && is_string($token) && hash_equals($_SESSION['_csrf_token'], $token);
    }
}

if (!function_exists('validate')) {
    function validate(array $rules, array $data = null) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $data = $data ?? $_POST;
        $errors = [];

        foreach ($rules as $field => $ruleString) {
            $value = $data[$field] ?? null;
            $rulesList = explode('|', $ruleString);

            foreach ($rulesList as $rule) {
                if ($rule === 'required' && (!$value || trim($value) === '')) {
                    $errors[$field][] = 'Este campo es obligatorio.';
                }

                if ($rule === 'email' && !filter_var($value, FILTER_VALIDATE_EMAIL)) {
                    $errors[$field][] = 'Debe ser un correo electrónico válido.';
                }

                if (str_starts_with($rule, 'min:')) {
                    $min = (int) explode(':', $rule)[1];
                    if (strlen($value) < $min) {
                        $errors[$field][] = "Debe tener al menos $min caracteres.";
                    }
                }

                if (str_starts_with($rule, 'max:')) {
                    $max = (int) explode(':', $rule)[1];
                    if (strlen($value) > $max) {
                        $errors[$field][] = "No puede superar los $max caracteres.";
                    }
                }
            }
        }

        $_SESSION['errors'] = $errors;
        $_SESSION['old'] = $data;

        return empty($errors);
    }
}

if (!function_exists('errors')) {
    function errors($field = null) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        $all = $_SESSION['errors'] ?? [];

        return $field ? ($all[$field] ?? []) : $all;
    }
}

if (!function_exists('form_error')) {
    function form_error($field) {
        $messages = errors($field);
        if (!empty($messages)) {
            $html = '<div class="text-danger small mt-1">';
            foreach ($messages as $msg) {
                $html .= htmlspecialchars($msg) . '<br>';
            }
            $html .= '</div>';
            return $html;
        }
        return '';
    }
}

if (!function_exists('validate_password_strength')) {
    /**
     * Valida la robustez de una contraseña según los requisitos de seguridad
     *
     * @param string $password Contraseña a validar
     * @return bool True si la contraseña es válida
     */
    function validate_password_strength($password) {
        $config = require __DIR__ . '/../config/config.php';
        $security = $config['security'] ?? [];

        $minLength = $security['password_min_length'] ?? 12;
        $requireUppercase = $security['password_require_uppercase'] ?? true;
        $requireLowercase = $security['password_require_lowercase'] ?? true;
        $requireNumbers = $security['password_require_numbers'] ?? true;
        $requireSpecial = $security['password_require_special'] ?? true;

        // Verificar longitud mínima
        if (strlen($password) < $minLength) {
            return false;
        }

        // Verificar mayúsculas
        if ($requireUppercase && !preg_match('/[A-Z]/', $password)) {
            return false;
        }

        // Verificar minúsculas
        if ($requireLowercase && !preg_match('/[a-z]/', $password)) {
            return false;
        }

        // Verificar números
        if ($requireNumbers && !preg_match('/[0-9]/', $password)) {
            return false;
        }

        // Verificar caracteres especiales
        if ($requireSpecial && !preg_match('/[^A-Za-z0-9]/', $password)) {
            return false;
        }

        // Verificar contra contraseñas comunes
        $commonPasswords = [
            'password', '123456', '12345678', 'qwerty', 'abc123',
            'monkey', '1234567', 'letmein', 'trustno1', 'dragon',
            'baseball', 'iloveyou', 'master', 'sunshine', 'ashley',
            'bailey', 'passw0rd', 'shadow', '123123', '654321'
        ];

        if (in_array(strtolower($password), $commonPasswords)) {
            return false;
        }

        return true;
    }
}

if (!function_exists('password_requirements_text')) {
    /**
     * Devuelve el texto de requisitos de contraseña
     *
     * @return string
     */
    function password_requirements_text() {
        $config = require __DIR__ . '/../config/config.php';
        $security = $config['security'] ?? [];

        $minLength = $security['password_min_length'] ?? 12;

        $requirements = [];
        $requirements[] = "Al menos {$minLength} caracteres";

        if ($security['password_require_uppercase'] ?? true) {
            $requirements[] = "una letra mayúscula";
        }

        if ($security['password_require_lowercase'] ?? true) {
            $requirements[] = "una letra minúscula";
        }

        if ($security['password_require_numbers'] ?? true) {
            $requirements[] = "un número";
        }

        if ($security['password_require_special'] ?? true) {
            $requirements[] = "un carácter especial";
        }

        return implode(', ', $requirements);
    }
}

if (!function_exists('old')) {
    /**
     * Recupera un valor de entrada "antiguo" flasheado a la sesión.
     *
     * @param string|null $key La clave del valor a recuperar.
     * @param mixed $default El valor por defecto si no se encuentra el antiguo.
     * @return mixed
     */
    function old(?string $key = null, $default = null)
    {
        // Asegurarse que la sesión está iniciada
        if (session_status() !== PHP_SESSION_ACTIVE) {
            // Considera loggear un warning si la sesión no está iniciada aquí,
            // pero iniciarla podría tener efectos secundarios si se llama muy tarde.
            // Idealmente, session_start() debe estar al principio de tu script bootstrap.
             session_start();
        }

        // Usamos la clave '_old_input' para los datos del formulario anterior
        $oldInput = $_SESSION['_old_input'] ?? null;

        // Si no hay datos antiguos en la sesión, devuelve el valor por defecto
        if (!is_array($oldInput)) {
            return $default;
        }

        // Si no se especifica una clave, devuelve todos los datos antiguos
        if (is_null($key)) {
            return $oldInput;
        }

        // Busca la clave específica en los datos antiguos
        // Usamos array_key_exists para manejar correctamente claves con valor null o false
        if (array_key_exists($key, $oldInput)) {
            // Devuelve el valor encontrado en la sesión
            // Blade escapará esto con {{ }}, así que no necesitamos e() aquí generalmente.
            return $oldInput[$key];
        }

        // Si la clave no se encontró, devuelve el valor por defecto
        return $default;
    }
}

if (!function_exists('clear_old_input')) {
    function clear_old_input() {
         if (session_status() !== PHP_SESSION_ACTIVE) {
             session_start();
         }
         unset($_SESSION['_old_input']);
    }
}


// Old __ function removed - now using TranslationService (see line 1667)

function flash($key, $value = null)
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (!isset($_SESSION['_flash'])) {
        $_SESSION['_flash'] = [];
    }
    if (!isset($_SESSION['_flash_timestamps'])) {
        $_SESSION['_flash_timestamps'] = [];
    }

    if ($value !== null) {
        $_SESSION['_flash'][$key] = $value;
        $_SESSION['_flash_timestamps'][$key] = time(); // Guardar timestamp para TTL
        return null;
    }

    // Purgar flashes caducados (TTL 120s) para que no queden "atascados"
    // si nadie llega a consumirlos en la petición donde se generaron.
    $now = time();
    foreach (($_SESSION['_flash_timestamps'] ?? []) as $fk => $ts) {
        if ($now - $ts > 120) {
            unset($_SESSION['_flash'][$fk], $_SESSION['_flash_timestamps'][$fk]);
        }
    }

    // Si no hay $value, consumir y devolver
    if (isset($_SESSION['_flash'][$key])) {
        $message = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        unset($_SESSION['_flash_timestamps'][$key]);

        // Evita que el navegador guarde en bfcache una página con un flash ya
        // consumido y lo muestre "congelado" al volver con atrás/adelante.
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate');
        }

        return $message;
    }

    return null;
}


if (!function_exists('consume_flash')) {
    function consume_flash($key) {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // Primero limpiar flashes expirados (más de 60 segundos)
        if (isset($_SESSION['_flash_timestamps'])) {
            $now = time();
            foreach ($_SESSION['_flash_timestamps'] as $flashKey => $timestamp) {
                if ($now - $timestamp > 60) { // 60 segundos de TTL
                    unset($_SESSION['_flash'][$flashKey]);
                    unset($_SESSION['_flash_timestamps'][$flashKey]);
                }
            }
        }

        if (isset($_SESSION['_flash'][$key])) {
            $value = $_SESSION['_flash'][$key];
            unset($_SESSION['_flash'][$key]);
            unset($_SESSION['_flash_timestamps'][$key]);
            return $value;
        }

        return null;
    }
}

if (!function_exists('clear_all_flashes')) {
    function clear_all_flashes() {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        unset($_SESSION['_flash']);
        unset($_SESSION['_flash_timestamps']);
    }
}


// Tenant helpers
if (!function_exists('tenant')) {
    function tenant() {
        return $GLOBALS['tenant'] ?? null;
    }
}

if (!function_exists('tenant_id')) {
    function tenant_id() {
        return tenant()['id'] ?? null;
    }
}

if (!function_exists('menu_has_items')) {
    function menu_has_items(string $location = 'nav', ?string $locale = null): bool {
        return \Screenart\Musedock\Helpers\MenuHelper::hasMenuItems($location, $locale);
    }
}

// Shortcut de sesión
if (!function_exists('session')) {
    function session(string $key, $default = null) {
        return $_SESSION[$key] ?? $default;
    }
}

if (!function_exists('admin_path')) {
    function admin_path() {
        return $GLOBALS['tenant']['admin_path'] ?? 'admin';
    }
}

if (!function_exists('theme_path')) {
    function theme_path(): string {
        $config = require __DIR__ . '/../config/config.php';

		if (!($config['multi_tenant_enabled'] ?? false)) {
    return __DIR__ . '/../themes/' . ($config['default_theme'] ?? 'default');
}

		// Evita error si no hay tenant cargado (modo CMS clásico con tenant activado)
		$tenant = $GLOBALS['tenant'] ?? null;
		$tenantId = $tenant['id'] ?? null;
		$themeName = $tenant['theme'] ?? get_active_theme_slug(); // fallback si no hay tenant

		if ($tenantId === null) {
			return __DIR__ . '/../themes/' . $themeName;
		}

		return __DIR__ . "/../themes/tenant_{$tenantId}/{$themeName}";
    }
}

if (!function_exists('getAvailableThemes')) {
    function getAvailableThemes() {
        $themes = [];
        $basePath = realpath(__DIR__ . '/../themes/shared');

        if (!$basePath || !is_dir($basePath)) {
            return [];
        }

        foreach (scandir($basePath) as $dir) {
            if ($dir === '.' || $dir === '..') continue;

            $themePath = $basePath . '/' . $dir;
            if (!is_dir($themePath)) continue;

            $metaFile = $themePath . '/theme.json';
            $meta = [
                'slug' => $dir,
                'name' => ucfirst($dir),
                'description' => 'Tema disponible',
                'author' => 'Desconocido',
                'version' => null,
                'type' => 'unknown',
            ];

            if (file_exists($metaFile)) {
                $content = json_decode(file_get_contents($metaFile), true);
                $meta = array_merge($meta, $content ?? []);
            }

            $themes[] = $meta;
        }

        return $themes;
    }
}

if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string {
        $admin = $GLOBALS['tenant']['admin_path'] ?? 'admin';

        $prefix = '/' . trim($admin, '/');
        $suffix = trim($path, '/');

        return $suffix ? "$prefix/$suffix" : $prefix;
    }
}

if (!function_exists('redirect')) {
    function redirect(string $url): void {
        header("Location: {$url}");
        exit;
    }
}

if (!function_exists('config')) {
    function config($key, $default = null) {
        static $config;

        if (!$config) {
            $config = require __DIR__ . '/../config/config.php';
        }

        return $config[$key] ?? $default;
    }
}

// ----------------------------------------------------------------
// Nuevas funciones para el sistema de roles y permisos
// ----------------------------------------------------------------

/**
 * Verifica si el usuario actual tiene un rol específico
 */
if (!function_exists('has_role')) {
    function has_role(string $roleName): bool {
        // Necesitamos una sesión activa
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        
        // Verificar si hay una sesión de admin o usuario
        $isAdmin = isset($_SESSION['admin']);
        $isUser = isset($_SESSION['user']);
        
        if (!$isAdmin && !$isUser) {
            return false;
        }
        
        // Los administradores tienen todos los roles
        if ($isAdmin && $_SESSION['admin']['role'] === 'admin') {
            return true;
        }
        
        // Obtener datos del usuario
        $userId = $isAdmin ? $_SESSION['admin']['id'] : $_SESSION['user']['id'];
        $tenantId = $isAdmin ? $_SESSION['admin']['tenant_id'] : $_SESSION['user']['tenant_id'];
        
        // Usar PermissionManager para verificar el rol
        return \Screenart\Musedock\Security\PermissionManager::userHasRole($userId, $roleName, $tenantId);
    }
}

/**
 * Verifica si el usuario actual tiene un permiso específico
 */
if (!function_exists('has_permission')) {
    /**
     * Verifica si el usuario actual tiene un permiso específico.
     * El Superadmin siempre tiene todos los permisos.
     */
    function has_permission(string $permissionName): bool {
        // Necesitamos una sesión activa
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // --- Identificar usuario actual ---
        $currentUser = null;
        $userType = null;
        if (isset($_SESSION['super_admin'])) {
            $currentUser = $_SESSION['super_admin'];
            $userType = 'super_admin';
        } elseif (isset($_SESSION['admin'])) {
            $currentUser = $_SESSION['admin'];
            $userType = 'admin';
        } elseif (isset($_SESSION['user'])) {
            $currentUser = $_SESSION['user'];
            $userType = 'user';
        }

        // --- Si no hay usuario logueado ---
        if ($currentUser === null) {
            return false;
        }

        // --- Caso especial: Superadmin siempre tiene permiso ---
        if ($userType === 'super_admin') {
            return true;
        }

        // --- Caso especial (si lo mantienes): Admin normal tiene todos los permisos ---
        // Ojo: Considera si esto es deseable o si el admin debería tener permisos explícitos
        if ($userType === 'admin' && ($currentUser['role'] ?? null) === 'admin') {
             // Puedes decidir quitar esta línea si quieres que los admins normales
             // dependan de los roles/permisos asignados en la BD.
             // return true;
        }

        // --- Obtener datos para usuarios 'admin' o 'user' ---
        $userId = $currentUser['id'] ?? null;
        // El Superadmin NO tiene tenant_id, los otros sí (o debería ser null si es admin global)
        $tenantId = ($userType === 'admin' || $userType === 'user') ? ($currentUser['tenant_id'] ?? null) : null;

        // Validar que tenemos un ID de usuario para continuar
        if ($userId === null) {
             // Loguear esto podría ser útil
             // Logger::warning("Intento de verificar permiso sin ID de usuario válido.", ['userType' => $userType]);
             return false;
        }

        // --- Delegar al PermissionManager ---
        // Asegúrate que PermissionManager exista y el namespace sea correcto
        try {
             // Pasar el userType también podría ser útil para PermissionManager
             return \Screenart\Musedock\Security\PermissionManager::userHasPermission((int) $userId, $permissionName, $tenantId, $userType);
        } catch (\Throwable $e) {
             // Loguear error si PermissionManager falla
             Logger::exception($e, 'ERROR', ['helper' => 'has_permission', 'userId' => $userId, 'permission' => $permissionName]);
             return false; // Asumir no tiene permiso si hay error
        }
    }
}

/**
 * Obtiene todos los permisos del usuario actual
 */
if (!function_exists('user_permissions')) {
    function user_permissions(): array {
        // Necesitamos una sesión activa
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        
        // Verificar si hay una sesión de admin o usuario
        $isAdmin = isset($_SESSION['admin']);
        $isUser = isset($_SESSION['user']);
        
        if (!$isAdmin && !$isUser) {
            return [];
        }
        
        // Obtener datos del usuario
        $userId = $isAdmin ? $_SESSION['admin']['id'] : $_SESSION['user']['id'];
        $tenantId = $isAdmin ? $_SESSION['admin']['tenant_id'] : $_SESSION['user']['tenant_id'];
        
        // Si es admin, devolver todos los permisos
        if ($isAdmin && $_SESSION['admin']['role'] === 'admin') {
            // Obtener todos los permisos del sistema
            $db = \Screenart\Musedock\Database::connect();
            $stmt = $db->query("SELECT name FROM permissions");
            return $stmt->fetchAll(\PDO::FETCH_COLUMN);
        }
        
        // Obtener permisos del usuario
        return \Screenart\Musedock\Security\PermissionManager::getUserPermissions($userId, $tenantId);
    }
}

/**
 * Obtiene todos los roles del usuario actual
 */
if (!function_exists('user_roles')) {
    function user_roles(): array {
        // Necesitamos una sesión activa
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        
        // Verificar si hay una sesión de admin o usuario
        $isAdmin = isset($_SESSION['admin']);
        $isUser = isset($_SESSION['user']);
        
        if (!$isAdmin && !$isUser) {
            return [];
        }
        
        // Obtener datos del usuario
        $userId = $isAdmin ? $_SESSION['admin']['id'] : $_SESSION['user']['id'];
        $tenantId = $isAdmin ? $_SESSION['admin']['tenant_id'] : $_SESSION['user']['tenant_id'];
        
        // Si es admin, incluir el rol de admin
        if ($isAdmin && $_SESSION['admin']['role'] === 'admin') {
            return [['id' => 0, 'name' => 'admin', 'description' => 'Administrador del sistema']];
        }
        
        // Obtener roles del usuario
        return \Screenart\Musedock\Security\PermissionManager::getUserRoles($userId, $tenantId);
    }
}

/**
 * Verifica si un elemento debe ser mostrado según los permisos del usuario
 */
if (!function_exists('should_show')) {
    function should_show(string $permission): bool {
        return has_permission($permission);
    }
}


if (!function_exists('route')) {
    function route(string $name, array|string|int $params = []): string
    {
        // Si es escalar, lo convertimos a array con clave 'id' por defecto
        if (!is_array($params)) {
            $params = ['id' => $params];
        }

        $path = \Screenart\Musedock\Route::getPathByName($name, $params);

        return $path ?: '#ruta-no-encontrada';
    }
}



if (!function_exists('get_active_theme_slug')) {
    function get_active_theme_slug(): string
    {
        // Si multi-tenant está habilitado Y hay un tenant configurado
        if (config('multi_tenant_enabled')) {
            $tenantData = tenant();

            // Si hay tenant activo, usar su tema
            if (!empty($tenantData) && isset($tenantData['theme'])) {
                return $tenantData['theme'];
            }

            // Si no hay tenant (dominio master), usar la tabla themes
        }

        // Buscar tema activo en la tabla themes
        $row = \Screenart\Musedock\Database::table('themes')
            ->where('active', 1)
            ->first();

        // El método first() puede devolver un objeto o un array
        if (is_object($row)) {
            return $row->slug ?? config('default_theme', 'default');
        }

        return $row['slug'] ?? config('default_theme', 'default');
    }
}

// Utilizamos la versión mejorada de setting() que unifica todo
if (!function_exists('setting')) {
    function setting($key, $default = null) {
        static $settings = null;

        // Si se pasa null como key, limpiar caché
        if ($key === null) {
            $settings = null;
            return null;
        }

        // Cargar todos los settings una sola vez
        if ($settings === null) {
            try {
                $pdo = \Screenart\Musedock\Database::connect();
                $keyCol = \Screenart\Musedock\Database::qi('key');
                $stmt = $pdo->query("SELECT {$keyCol}, value FROM settings");
                $settings = $stmt->fetchAll(\PDO::FETCH_KEY_PAIR);
            } catch (\Exception $e) {
                \Screenart\Musedock\Logger::log("Error cargando settings: " . $e->getMessage(), 'ERROR');
                $settings = [];
            }
        }

        return $settings[$key] ?? $default;
    }
}

if (!function_exists('clear_settings_cache')) {
    /**
     * Limpia la caché de settings para forzar recarga desde BD
     */
    function clear_settings_cache() {
        setting(null); // Esto limpia el static $settings
    }
}

if (!function_exists('translatable_setting')) {
    /**
     * Obtiene un setting traducible según el idioma actual
     * Busca primero {key}_{locale}, luego {key} como fallback
     *
     * @param string $key Clave base del setting (ej: 'footer_short_description')
     * @param mixed $default Valor por defecto si no existe
     * @return mixed
     */
    function translatable_setting(string $key, $default = null) {
        // Obtener idioma actual (respeta force_lang)
        $locale = function_exists('detectLanguage') ? detectLanguage() : 'es';

        // 1. Intentar obtener la versión en el idioma actual
        $translatedKey = $key . '_' . $locale;
        $value = setting($translatedKey);

        if (!empty($value)) {
            return $value;
        }

        // 2. Fallback a otros idiomas disponibles
        $fallbackLocales = ['es', 'en', 'ca', 'de', 'fr', 'it', 'pt'];
        foreach ($fallbackLocales as $fallbackLocale) {
            if ($fallbackLocale === $locale) continue; // Ya lo intentamos

            $fallbackKey = $key . '_' . $fallbackLocale;
            $fallbackValue = setting($fallbackKey);

            if (!empty($fallbackValue)) {
                return $fallbackValue;
            }
        }

        // 3. Fallback al valor base (sin sufijo de idioma)
        $baseValue = setting($key);
        if (!empty($baseValue)) {
            return $baseValue;
        }

        return $default;
    }
}

if (!function_exists('tenant_setting')) {
    /**
     * Obtiene un setting específico del tenant actual.
     * NO hace fallback a settings globales - los tenants son independientes.
     *
     * @param string|null $key Clave del setting (null para limpiar caché)
     * @param mixed $default Valor por defecto si no existe
     * @return mixed
     */
    function tenant_setting($key, $default = null) {
        static $tenantSettings = [];

        // Si se pasa null como key, limpiar caché
        if ($key === null) {
            $tenantSettings = [];
            return null;
        }

        // Obtener el tenant_id actual
        $tenantId = tenant_id();

        // Si no hay tenant activo, devolver el default
        if ($tenantId === null) {
            return $default;
        }

        // Cargar settings del tenant si no están en caché
        if (!isset($tenantSettings[$tenantId])) {
            try {
                $pdo = \Screenart\Musedock\Database::connect();
                $keyCol = \Screenart\Musedock\Database::qi('key');
                $stmt = $pdo->prepare("SELECT {$keyCol}, value FROM tenant_settings WHERE tenant_id = ?");
                $stmt->execute([$tenantId]);
                $tenantSettings[$tenantId] = $stmt->fetchAll(\PDO::FETCH_KEY_PAIR);
            } catch (\Exception $e) {
                \Screenart\Musedock\Logger::log("Error cargando tenant_settings para tenant {$tenantId}: " . $e->getMessage(), 'ERROR');
                $tenantSettings[$tenantId] = [];
            }
        }

        return $tenantSettings[$tenantId][$key] ?? $default;
    }
}

if (!function_exists('clear_tenant_settings_cache')) {
    /**
     * Limpia la caché de tenant settings
     */
    function clear_tenant_settings_cache() {
        tenant_setting(null);
    }
}

if (!function_exists('set_tenant_setting')) {
    /**
     * Guarda un setting para el tenant actual.
     *
     * @param string $key Clave del setting
     * @param mixed $value Valor a guardar
     * @return bool
     */
    function set_tenant_setting(string $key, $value): bool {
        $tenantId = tenant_id();

        if ($tenantId === null) {
            return false;
        }

        try {
            $pdo = \Screenart\Musedock\Database::connect();
            $keyCol = \Screenart\Musedock\Database::qi('key');

            // Usar INSERT ... ON DUPLICATE KEY UPDATE (MySQL) / ON CONFLICT (PostgreSQL)
            $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

            if ($driver === 'mysql') {
                $stmt = $pdo->prepare("
                    INSERT INTO tenant_settings (tenant_id, {$keyCol}, value)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE value = VALUES(value)
                ");
            } else {
                // PostgreSQL
                $stmt = $pdo->prepare("
                    INSERT INTO tenant_settings (tenant_id, {$keyCol}, value)
                    VALUES (?, ?, ?)
                    ON CONFLICT (tenant_id, {$keyCol}) DO UPDATE SET value = EXCLUDED.value
                ");
            }

            $result = $stmt->execute([$tenantId, $key, $value]);

            // Limpiar caché para forzar recarga
            clear_tenant_settings_cache();

            return $result;
        } catch (\Exception $e) {
            \Screenart\Musedock\Logger::log("Error guardando tenant_setting {$key} para tenant {$tenantId}: " . $e->getMessage(), 'ERROR');
            return false;
        }
    }
}

if (!function_exists('translatable_tenant_setting')) {
    /**
     * Obtiene un setting traducible del tenant según el idioma actual.
     * NO hace fallback a settings globales.
     *
     * @param string $key Clave base del setting
     * @param mixed $default Valor por defecto si no existe
     * @return mixed
     */
    function translatable_tenant_setting(string $key, $default = null) {
        $locale = function_exists('detectLanguage') ? detectLanguage() : 'es';

        // 1. Intentar obtener la versión en el idioma actual
        $translatedKey = $key . '_' . $locale;
        $value = tenant_setting($translatedKey);

        if (!empty($value)) {
            return $value;
        }

        // 2. Fallback a otros idiomas disponibles
        $fallbackLocales = ['es', 'en', 'ca', 'de', 'fr', 'it', 'pt'];
        foreach ($fallbackLocales as $fallbackLocale) {
            if ($fallbackLocale === $locale) continue; // Ya lo intentamos

            $fallbackKey = $key . '_' . $fallbackLocale;
            $fallbackValue = tenant_setting($fallbackKey);

            if (!empty($fallbackValue)) {
                return $fallbackValue;
            }
        }

        // 3. Fallback al valor base del tenant (sin sufijo de idioma)
        $baseValue = tenant_setting($key);
        if (!empty($baseValue)) {
            return $baseValue;
        }

        return $default;
    }
}

if (!function_exists('copyright_current_year')) {
    /**
     * Pone el año en curso en un pie de copyright («© 2025 X» → «© 2027 X»; «© 2019-2025 X» → «© 2019-2027 X»).
     * Solo cambia el primer año que se lee tras © o «Copyright», nunca direcciones ni atributos HTML, y nunca
     * hacia atrás. Se aplica al pintar (site_setting): el texto guardado en los ajustes no se toca.
     */
    function copyright_current_year(string $html): string
    {
        $year = (int) date('Y');
        $marked = false;
        $parts = preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $html;
        }
        foreach ($parts as $n => $part) {
            if ($part === '' || $part[0] === '<') {
                continue;
            }
            $from = 0;
            if (!$marked) {
                if (!preg_match('/©|&copy;|&#169;|copyright/iu', $part, $m, PREG_OFFSET_CAPTURE)) {
                    continue;
                }
                $marked = true;
                $from = $m[0][1];
            }
            if (preg_match('/(?<!\d)(?:(?:19|20)\d{2}\s*(?:-|–|—|&ndash;)\s*)?(20\d{2})(?!\d)/u', $part, $m, PREG_OFFSET_CAPTURE, $from)) {
                if ((int) $m[1][0] < $year) {
                    $parts[$n] = substr_replace($part, (string) $year, $m[1][1], 4);
                }
                break;
            }
        }

        return implode('', $parts);
    }
}

if (!function_exists('site_setting')) {
    /**
     * Obtiene un setting del sitio, usando tenant_setting si hay tenant activo,
     * o setting global si no hay tenant.
     * Esta es la funcion recomendada para usar en los temas.
     *
     * @param string $key Clave del setting
     * @param mixed $default Valor por defecto si no existe
     * @return mixed
     */
    function site_setting($key, $default = null) {
        $tenantId = tenant_id();

        // Si hay tenant activo, usar tenant_setting (sin fallback)
        if ($tenantId !== null) {
            // Subtítulo y descripción del sitio por idioma: si existe «site_subtitle_en», «site_description_es»…
            // para el idioma de la visita, se usa esa versión (sitios bilingües); si no, la de siempre.
            // También el pie («footer_copyright») y el nombre del listado del blog («blog_section_title»).
            if (in_array($key, ['site_subtitle', 'site_description', 'footer_copyright', 'blog_section_title'], true) && function_exists('detectLanguage')) {
                $localized = tenant_setting($key . '_' . detectLanguage(), null);
                if (is_string($localized) && trim($localized) !== '') {
                    return $key === 'footer_copyright' ? copyright_current_year($localized) : $localized;
                }
            }
            $value = tenant_setting($key, $default);
            return $key === 'footer_copyright' && is_string($value) ? copyright_current_year($value) : $value;
        }

        // Si no hay tenant, usar setting global
        $value = setting($key, $default);
        return $key === 'footer_copyright' && is_string($value) ? copyright_current_year($value) : $value;
    }
}

if (!function_exists('translatable_site_setting')) {
    /**
     * Obtiene un setting traducible del sitio, usando tenant o global segun contexto.
     * Esta es la funcion recomendada para usar en los temas para textos traducibles.
     *
     * @param string $key Clave base del setting
     * @param mixed $default Valor por defecto si no existe
     * @return mixed
     */
    function translatable_site_setting(string $key, $default = null) {
        $tenantId = tenant_id();

        // Si hay tenant activo, usar translatable_tenant_setting
        if ($tenantId !== null) {
            return translatable_tenant_setting($key, $default);
        }

        // Si no hay tenant, usar translatable_setting global
        return translatable_setting($key, $default);
    }
}

if (!function_exists('hasComponentPermission')) {
    function hasComponentPermission($componentId, $userId = null, $userType = null, $tenantId = null)
    {
        $userId = $userId ?? $_SESSION['user_id'] ?? null;
        $userType = $userType ?? $_SESSION['user_type'] ?? null;
        $tenantId = $tenantId ?? $_SESSION['tenant_id'] ?? null;
        
        // Si es superadmin, siempre permitir
        if ($userType === 'superadmin') {
            return true;
        }
        
        // Buscar el permiso requerido para este componente
        $query = \Screenart\Musedock\Database::table('resource_permissions')
            ->where('resource_type', 'component')
            ->where('resource_identifier', $componentId);

        // QueryBuilder no soporta when() ni closures - usar if + whereRaw
        if ($tenantId) {
            $query->whereRaw("(tenant_id IS NULL OR tenant_id = ?)", [$tenantId]);
        }

        $permissionSlug = $query->value('permission_slug');
        
        // Si no hay permiso definido, permitir por defecto
        if (!$permissionSlug) {
            return true;
        }
        
        // Verificar si el usuario tiene el permiso requerido
        return \Screenart\Musedock\Security\PermissionManager::has($userId, $permissionSlug, $tenantId, $userType);
    }
}

if (!function_exists('url')) {
    function url(string $path = ''): string
    {
        $scheme = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');

        // Elimina /public si está incluido por error
        $base = preg_replace('#/public$#', '', $base);

        return $scheme . '://' . $host . $base . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    function asset(string $assetPath): string
    {
        return url('assets/' . ltrim($assetPath, '/'));
    }
}

if (!function_exists('public_file_url')) {
    /**
     * Resuelve una URL pública para un path guardado en BD.
     *
     * Soporta:
     * - URLs absolutas: https://...
     * - Rutas absolutas públicas: /media/file/..., /storage/..., /assets/..., /uploads/...
     * - Paths legacy: assets/..., uploads/...
     * - Paths relativos al helper asset(): themes/default/..., etc.
     */
    function public_file_url(?string $path, ?string $defaultAsset = null): string
    {
        $path = trim((string)$path);

        if ($path === '' || $path === '0') {
            return $defaultAsset ? asset($defaultAsset) : '';
        }

        if (preg_match('#^https?://#i', $path)) {
            return $path;
        }

        // Absolutas (ya incluyen /)
        if (str_starts_with($path, '/media/') || str_starts_with($path, '/storage/') || str_starts_with($path, '/uploads/') || str_starts_with($path, '/assets/')) {
            return $path;
        }

        // Legacy: guardado como assets/... o uploads/... sin slash inicial
        if (str_starts_with($path, 'assets/') || str_starts_with($path, 'uploads/')) {
            return url($path);
        }

        // Fallback: tratar como asset() del sistema (/assets/{path})
        return asset($path);
    }
}

if (!function_exists('e')) {
    function e($value) {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('themeConfig')) {
    function themeConfig($key = null, $default = null)
    {
        $slug = setting('default_theme', 'default');
        $path = __DIR__ . "/../themes/{$slug}/theme.json";

        if (!file_exists($path)) {
            return $default;
        }

        static $config = null;

        if ($config === null) {
            $json = file_get_contents($path);
            $config = json_decode($json, true) ?? [];
        }

        if ($key === null) {
            return $config;
        }

        return $config[$key] ?? $default;
    }
}

if (!function_exists('safe_internal_path')) {
    /**
     * Auditoría 2026-11-30: valida una ruta de retorno (redirect/return/next/back) para que solo pueda ser
     * interna del propio sitio. Rechaza caracteres de control y espacios (\x00-\x20, p. ej. "/%09/evil.com"
     * una vez decodificado), la barra invertida, el "//" inicial (URL relativa a protocolo) y cualquier valor
     * que parse_url interprete con esquema o host. Devuelve $fallback si no es válida.
     */
    function safe_internal_path($path, string $fallback = '/'): string {
        if (!is_string($path) || $path === '' || strlen($path) > 2048) {
            return $fallback;
        }
        if (preg_match('/[\x00-\x20\x7f\\\\]/', $path)) {
            return $fallback;
        }
        if (!preg_match('#^/(?!/)#', $path)) {
            return $fallback;
        }
        $parts = parse_url($path);
        if ($parts === false || isset($parts['scheme']) || isset($parts['host']) || isset($parts['user']) || isset($parts['port'])) {
            return $fallback;
        }
        return $path;
    }
}

if (!function_exists('pagination_links')) {
    function pagination_links(array $pagination, string $extraQuery = '', string $size = ''): string {
        if ($pagination['last_page'] <= 1) return '';

        // Determinar la clase de tamaño si se especifica (lg o sm)
        $sizeClass = '';
        if ($size === 'lg') {
            $sizeClass = ' pagination-lg';
        } elseif ($size === 'sm') {
            $sizeClass = ' pagination-sm';
        }

        $html = '<nav aria-label="Page navigation">';
        $html .= '<ul class="pagination' . $sizeClass . ' justify-content-center">';

        // Auditoría 2026-11-30: la URL ya no se pega tal cual desde REQUEST_URI (XSS reflejado en href).
        // Se toma solo la ruta (sin host ni esquema), se reconstruye la query con http_build_query y todo se escapa con e().
        $rawBase = (string)($pagination['base_url'] ?? ($_SERVER['REQUEST_URI'] ?? '/'));
        $basePath = (string)(parse_url($rawBase, PHP_URL_PATH) ?? '');
        if ($basePath === '' || $basePath[0] !== '/' || preg_match('#^/[/\\\\]#', $basePath)) {
            $basePath = '/';
        }
        $baseParams = [];
        parse_str((string)(parse_url($rawBase, PHP_URL_QUERY) ?? ''), $baseParams);
        $extraParams = [];
        if ($extraQuery !== '') {
            parse_str(ltrim($extraQuery, '&?'), $extraParams);
        }
        $queryParams = array_merge($baseParams, $extraParams);
        unset($queryParams['page']);

        // Devuelve el href ya escapado para la página indicada
        $pageHref = static function (int $page) use ($basePath, $queryParams): string {
            $params = $queryParams;
            $params['page'] = $page;
            return e($basePath . '?' . http_build_query($params));
        };

        $current = (int)$pagination['current'];
        $last = (int)$pagination['last_page'];

        // Botón "<<"
        $html .= '<li class="page-item' . ($current == 1 ? ' disabled' : '') . '">';
        $html .= '<a class="page-link" href="' . $pageHref(1) . '" aria-label="First">';
        $html .= '<span aria-hidden="true">&laquo;</span></a></li>';

        // Botón "<"
        $html .= '<li class="page-item' . ($current == 1 ? ' disabled' : '') . '">';
        $html .= '<a class="page-link" href="' . $pageHref(max(1, $current - 1)) . '" aria-label="Previous">';
        $html .= '<span aria-hidden="true">&lsaquo;</span></a></li>';

        // Números (limitamos a mostrar máximo 5 páginas alrededor de la actual)
        $startPage = max(1, $current - 2);
        $endPage = min($last, $current + 2);
        
        // Ajustar si estamos cerca del inicio o final
        if ($startPage <= 3) {
            $endPage = min($last, 5);
            $startPage = 1;
        }
        
        if ($endPage >= $last - 2) {
            $startPage = max(1, $last - 4);
            $endPage = $last;
        }
        
        // Primera página si no es visible
        if ($startPage > 1) {
            $html .= "<li class='page-item'>";
            $html .= "<a class='page-link' href='" . $pageHref(1) . "'>1</a></li>";
            
            if ($startPage > 2) {
                $html .= "<li class='page-item disabled'><span class='page-link'>...</span></li>";
            }
        }
        
        // Páginas numeradas
        for ($i = $startPage; $i <= $endPage; $i++) {
            if ($current == $i) {
                // Página actual - solo mostrar el número sin "(current)"
                $html .= "<li class='page-item active' aria-current='page'>";
                $html .= "<span class='page-link'>{$i}</span></li>";
            } else {
                // Otras páginas
                $html .= "<li class='page-item'>";
                $html .= "<a class='page-link' href='" . $pageHref($i) . "'>{$i}</a></li>";
            }
        }
        
        // Última página si no es visible
        if ($endPage < $last) {
            if ($endPage < $last - 1) {
                $html .= "<li class='page-item disabled'><span class='page-link'>...</span></li>";
            }
            
            $html .= "<li class='page-item'>";
            $html .= "<a class='page-link' href='" . $pageHref($last) . "'>{$last}</a></li>";
        }

        // Botón ">"
        $html .= '<li class="page-item' . ($current == $last ? ' disabled' : '') . '">';
        $html .= '<a class="page-link" href="' . $pageHref(min($last, $current + 1)) . '" aria-label="Next">';
        $html .= '<span aria-hidden="true">&rsaquo;</span></a></li>';

        // Botón ">>"
        $html .= '<li class="page-item' . ($current == $last ? ' disabled' : '') . '">';
        $html .= '<a class="page-link" href="' . $pageHref($last) . '" aria-label="Last">';
        $html .= '<span aria-hidden="true">&raquo;</span></a></li>';

        $html .= '</ul></nav>';
        return $html;
    }
}
if (!function_exists('getActiveModuleSlugsForContext')) {
    function getActiveModuleSlugsForContext($multiTenant, $tenantId) {
        if ($multiTenant) {
            if (!$tenantId) {
                return \Screenart\Musedock\Database::query("
                    SELECT slug FROM modules 
                    WHERE active = 1 AND cms_enabled = 1
                ")->fetchAll();
            } else {
                return \Screenart\Musedock\Database::query("
                    SELECT m.slug
                    FROM modules m
                    JOIN tenant_modules tm ON tm.module_id = m.id
                    WHERE tm.tenant_id = :tenant AND tm.enabled = 1 AND m.active = 1
                ", ['tenant' => $tenantId])->fetchAll();
            }
        } else {
            return \Screenart\Musedock\Database::query("
                SELECT slug FROM modules 
                WHERE active = 1 AND cms_enabled = 1
            ")->fetchAll();
        }
    }
}

if (!function_exists('getAvailableLocales')) {
    function getAvailableLocales(): array {
        $tenantId = tenant_id();
        $locales = \Screenart\Musedock\Models\Language::getActiveLanguages($tenantId);

        $output = [];
        foreach ($locales as $lang) {
            $output[$lang->code] = $lang->name;
        }

        return $output;
    }
}

if (!function_exists('detectLanguage')) {
    /**
     * Detecta el idioma actual del sitio
     * Prioridad: force_lang > ?lang= URL > sesión > navegador > default
     *
     * @param bool $reset Si es true, resetea la caché interna
     * @return string Código de idioma (ej: 'es', 'en')
     */
    function detectLanguage(bool $reset = false): string
    {
        static $lang = null;

        // Permitir resetear la caché
        if ($reset) {
            $lang = null;
        }

        if ($lang !== null) return $lang;

        // Idioma fijado por la URL (/en/...) o por la página (una URL = un idioma)
        if (!empty($GLOBALS['__request_lang'])) {
            return $lang = (string) $GLOBALS['__request_lang'];
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        // Los idiomas deben ser independientes por site:
        // - Dominio master: settings
        // - Tenant: tenant_settings (sin fallback a global)
        $tenantId = tenant_id();
        $forcedLang = $tenantId !== null ? tenant_setting('force_lang') : setting('force_lang');

        // Si existe 'force_lang', forzamos idioma y limpiamos cualquier preferencia anterior
        if (!empty($forcedLang)) {

            // Limpiar sesión si tiene un idioma diferente al forzado
            if (isset($_SESSION['lang']) && $_SESSION['lang'] !== $forcedLang) {
                unset($_SESSION['lang']);
            }
            if (isset($_SESSION['locale']) && $_SESSION['locale'] !== $forcedLang) {
                unset($_SESSION['locale']);
            }

            // Limpiar cookies si tienen un idioma diferente (solo si headers no enviados)
            if (!headers_sent()) {
                if (isset($_COOKIE['lang']) && $_COOKIE['lang'] !== $forcedLang) {
                    setcookie('lang', '', time() - 3600, '/');
                    unset($_COOKIE['lang']);
                }
                if (isset($_COOKIE['locale']) && $_COOKIE['locale'] !== $forcedLang) {
                    setcookie('locale', '', time() - 3600, '/');
                    unset($_COOKIE['locale']);
                }
            }

            return $lang = $forcedLang;
        }

        // Cargamos idiomas activos del site actual (tenant o global).
        // No mezclar tenant + global en el selector.
        if ($tenantId !== null) {
            $available = \Screenart\Musedock\Database::table('languages')
                ->where('active', 1)
                ->where('tenant_id', $tenantId)
                ->pluck('code');

            // Fallback: si el tenant no tiene idiomas, usar globales
            if (empty($available)) {
                $available = \Screenart\Musedock\Database::table('languages')
                    ->where('active', 1)
                    ->whereNull('tenant_id')
                    ->pluck('code');
            }
        } else {
            $available = \Screenart\Musedock\Database::table('languages')
                ->where('active', 1)
                ->whereNull('tenant_id')
                ->pluck('code');
        }

        // Si hay ?lang= en la URL
        if (!empty($_GET['lang'])) {
            if (in_array($_GET['lang'], $available)) {
                $_SESSION['lang'] = $_GET['lang'];
                // Cookie (legible sin sesión) para que la caché HTML respete la elección
                if (!headers_sent() && ($_COOKIE['lang'] ?? '') !== $_GET['lang']) {
                    setcookie('lang', $_GET['lang'], ['expires' => time() + 31536000, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
                    $_COOKIE['lang'] = $_GET['lang'];
                }
                return $lang = $_GET['lang'];
            }
        }

        // Si ya tenemos idioma en sesión
        if (!empty($_SESSION['lang'])) {
            if (in_array($_SESSION['lang'], $available)) {
                return $lang = $_SESSION['lang'];
            }
        }

        // Elección guardada en cookie (sesión caducada)
        if (!empty($_COOKIE['lang']) && in_array($_COOKIE['lang'], $available)) {
            $_SESSION['lang'] = $_COOKIE['lang'];
            return $lang = $_COOKIE['lang'];
        }

        // Detectar idioma del navegador
        $browserLang = substr($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '', 0, 2);
        if (in_array($browserLang, $available)) {
            return $lang = $browserLang;
        }

        // Idioma por defecto configurado por site
        if ($tenantId !== null) {
            return $lang = tenant_setting('default_lang', tenant_setting('language', 'es'));
        }

        return $lang = setting('language', 'es');
    }
}

if (!function_exists('seo_set_language_urls')) {
    /**
     * Registra las URLs de la página actual en cada idioma (SEO multi-idioma):
     * [locale => ruta], p. ej. ['es' => '/docs/guia', 'en' => '/en/docs/guide'].
     * Los layouts pintan <link rel="alternate" hreflang>, x-default (idioma por
     * defecto) y el canonical del idioma que se está viendo.
     */
    function seo_set_language_urls(array $paths): void
    {
        $urls = [];
        foreach ($paths as $locale => $path) {
            if (is_string($locale) && preg_match('/^[a-z]{2}$/', $locale) && is_string($path) && $path !== '') {
                $urls[$locale] = url($path);
            }
        }
        if (count($urls) < 2) {
            return; // una sola versión: canonical normal, sin hreflang
        }
        $default = site_default_language();
        $GLOBALS['__seo_language_alternates'] = $urls;
        $GLOBALS['__seo_language_default'] = $urls[$default] ?? reset($urls);
    }
}

if (!function_exists('seo_language_alternates')) {
    /** @return array<string,string> idioma => URL (vacío si la página no tiene traducciones) */
    function seo_language_alternates(): array
    {
        return $GLOBALS['__seo_language_alternates'] ?? [];
    }
}

if (!function_exists('language_switch_url')) {
    /**
     * Enlace del selector de idioma hacia $code.
     * - Si la página tiene versión en ese idioma y no es el idioma por defecto: su URL directa
     *   (/es/...), sin ?lang= ni redirección. Así Google no descubre cientos de URL que redirigen.
     * - Idioma por defecto o página sin versión: «?lang=xx», que guarda la elección del visitante
     *   (sin ella, la cookie de otro idioma lo devolvería a ese idioma). Ver language_switch_rel().
     */
    function language_switch_url(string $code): string
    {
        $alts = seo_language_alternates();
        if (isset($alts[$code]) && $code !== site_default_language()) {
            return $alts[$code];
        }

        return '?lang=' . rawurlencode($code);
    }
}

if (!function_exists('language_switch_rel')) {
    /**
     * Atributos extra del enlace del selector:
     * - «?lang=xx» (solo redirige): rel="nofollow", para que Google no lo rastree.
     * - Enlace directo: guarda la elección en la cookie «lang» al pulsarlo, como hacía ?lang=
     *   (así los enlaces sin prefijo del sitio siguen en ese idioma).
     */
    function language_switch_rel(string $code): string
    {
        if (str_starts_with(language_switch_url($code), '?')) {
            return ' rel="nofollow"';
        }
        if (!preg_match('/^[a-z]{2}$/', $code)) {
            return '';
        }
        $secure = !empty($_SERVER['HTTPS']) ? ';Secure' : '';

        return ' onclick="document.cookie=\'lang=' . $code . ';path=/;max-age=31536000;SameSite=Lax' . $secure . '\'"';
    }
}

if (!function_exists('seo_language_tags')) {
    /** HTML de hreflang + x-default para el <head> (vacío si no hay traducciones). */
    function seo_language_tags(): string
    {
        $urls = seo_language_alternates();
        if (!$urls) {
            return '';
        }
        $html = '';
        foreach ($urls as $locale => $href) {
            $html .= '<link rel="alternate" hreflang="' . e($locale) . '" href="' . e($href) . '">' . "\n";
        }

        return $html . '<link rel="alternate" hreflang="x-default" href="' . e($GLOBALS['__seo_language_default']) . '">' . "\n";
    }
}

if (!function_exists('seo_language_canonical')) {
    /** Canonical de la versión que se está viendo (null si la página no tiene traducciones). */
    function seo_language_canonical(): ?string
    {
        $urls = seo_language_alternates();

        return $urls[detectLanguage()] ?? null;
    }
}

if (!function_exists('seo_self_url')) {
    /**
     * URL de la página actual para canonical/og:url: sin parámetros de consulta (?utm_*, ?fbclid,
     * ?x=1… crearían duplicados en Google), conservando solo ?page=N de la paginación (N > 1).
     */
    function seo_self_url(): string
    {
        $path = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
        // Sin barra final (salvo la portada): «/films/x/» y «/films/x» son la misma página y
        // deben declarar la misma canónica, si no Google las trata como duplicadas
        if ($path !== '/') {
            $path = rtrim($path, '/') ?: '/';
        }
        $page = (int) ($_GET['page'] ?? 1);

        return url($path) . ($page > 1 ? '?page=' . $page : '');
    }
}

if (!function_exists('site_default_language')) {
    /**
     * Idioma que ve un visitante sin preferencias (sin ?lang, cookie ni idioma de
     * navegador reconocido): el forzado si lo hay, si no el idioma por defecto del sitio.
     * Misma lógica que el final de detectLanguage().
     */
    function site_default_language(): string
    {
        $tenantId = tenant_id();
        $forced = $tenantId !== null ? tenant_setting('force_lang') : setting('force_lang');
        if (!empty($forced)) {
            return (string) $forced;
        }

        return (string) ($tenantId !== null
            ? tenant_setting('default_lang', tenant_setting('language', 'es'))
            : setting('language', 'es'));
    }
}

if (!function_exists('seo_title_with_suffix')) {
    /**
     * Título de la página con el nombre del sitio detrás («Título | Sitio») sin pasar de $max caracteres:
     * Google corta los títulos a unos 60. Prueba los sufijos por orden de preferencia y usa el primero que
     * cabe; si ninguno cabe, el título propio va solo (manda más que el nombre del sitio).
     *
     * @param string[] $suffixes p. ej. ['Docs | MuseDock', 'MuseDock']
     */
    function seo_title_with_suffix(string $title, array $suffixes, int $max = 60): string
    {
        $title = trim($title);
        foreach ($suffixes as $suffix) {
            $suffix = trim((string) $suffix);
            if ($suffix !== '' && mb_strlen($title . ' | ' . $suffix) <= $max) {
                return $title . ' | ' . $suffix;
            }
        }

        return $title;
    }
}

if (!function_exists('blog_language_lists_enabled')) {
    /**
     * ¿Los listados del blog (/blog, categoría, etiqueta, autor) van por idioma?
     * Con el ajuste blog_language_lists=1 cada idioma tiene su listado (/blog en el idioma por defecto,
     * /en/blog en inglés…) con solo los artículos de ese idioma, títulos traducidos y hreflang.
     * Apagado por defecto: cada sitio lo activa por su cuenta y sin él el listado es el de siempre.
     */
    function blog_language_lists_enabled(): bool
    {
        // '1' = cada idioma lista solo lo que existe en él; '2' = lista todo, traducido si hay traducción
        return in_array((string) site_setting('blog_language_lists', '0'), ['1', '2'], true);
    }
}

if (!function_exists('blog_language_lists_fallback')) {
    /**
     * Listados por idioma «con respaldo» (blog_language_lists = 2): cada idioma muestra todos los
     * artículos, con su traducción a ese idioma si la tienen y si no en su idioma original.
     */
    function blog_language_lists_fallback(): bool
    {
        return (string) site_setting('blog_language_lists', '0') === '2';
    }
}

if (!function_exists('display_timezone')) {
    /**
     * Zona horaria con la que se muestran las fechas: la del perfil del usuario conectado al panel
     * (admins.timezone / super_admins.timezone); si no tiene, la del sitio (ajuste timezone); si no, UTC.
     * Las fechas se guardan en UTC.
     */
    function display_timezone(): string
    {
        static $cache = [];
        $who = isset($_SESSION['super_admin']['id']) ? 'super_admins:' . (int) $_SESSION['super_admin']['id']
            : (isset($_SESSION['admin']['id']) ? 'admins:' . (int) $_SESSION['admin']['id'] : '');
        if (array_key_exists($who, $cache)) {
            return $cache[$who];
        }
        $tz = null;
        if ($who !== '') {
            try {
                [$table, $id] = explode(':', $who);
                $st = \Screenart\Musedock\Database::connect()->prepare("SELECT timezone FROM {$table} WHERE id = ?");
                $st->execute([(int) $id]);
                $tz = $st->fetchColumn() ?: null;
            } catch (\Throwable $e) {
                $tz = null; // columna aún no creada o sin base de datos
            }
        }
        if (!$tz) {
            // La del sitio: la de la web (tenant) si tiene, si no la global
            $tz = (string) (function_exists('site_setting') ? (site_setting('timezone', null) ?: setting('timezone', 'UTC')) : setting('timezone', 'UTC'));
        }
        if (!in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            $tz = 'UTC';
        }
        return $cache[$who] = $tz;
    }
}

if (!function_exists('user_datetime')) {
    /**
     * Fecha/hora (guardada en UTC: texto o DateTimeInterface) en la zona del usuario, con el formato indicado.
     */
    function user_datetime($value, string $format = 'd/m/Y H:i'): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        try {
            $dt = $value instanceof \DateTimeInterface
                ? \DateTimeImmutable::createFromInterface($value)
                : new \DateTimeImmutable((string) $value, new \DateTimeZone('UTC'));
            return $dt->setTimezone(new \DateTimeZone(display_timezone()))->format($format);
        } catch (\Throwable $e) {
            return (string) (is_scalar($value) ? $value : '');
        }
    }
}

if (!function_exists('date_format_presets')) {
    /**
     * Formatos de fecha que cada usuario puede elegir en su perfil (admins.date_format / super_admins.date_format).
     * [formato de fecha, formato de hora] para DateTime::format; 'long' usa el idioma del panel (IntlDateFormatter).
     */
    function date_format_presets(): array
    {
        return [
            'es' => ['d/m/Y', 'H:i'],
            'us' => ['m/d/Y', 'g:i A'],
            'iso' => ['Y-m-d', 'H:i'],
            'de' => ['d.m.Y', 'H:i'],
            'long' => null,
        ];
    }
}

if (!function_exists('display_date_format')) {
    /**
     * Clave del formato de fecha del perfil del usuario conectado al panel, o '' si usa el del sitio.
     */
    function display_date_format(): string
    {
        static $cache = [];
        $who = isset($_SESSION['super_admin']['id']) ? 'super_admins:' . (int) $_SESSION['super_admin']['id']
            : (isset($_SESSION['admin']['id']) ? 'admins:' . (int) $_SESSION['admin']['id'] : '');
        if ($who === '') {
            return '';
        }
        if (array_key_exists($who, $cache)) {
            return $cache[$who];
        }
        $key = '';
        try {
            [$table, $id] = explode(':', $who);
            $st = \Screenart\Musedock\Database::connect()->prepare("SELECT date_format FROM {$table} WHERE id = ?");
            $st->execute([(int) $id]);
            $key = (string) ($st->fetchColumn() ?: '');
        } catch (\Throwable $e) {
            $key = ''; // columna aún no creada o sin base de datos
        }
        if (!array_key_exists($key, date_format_presets())) {
            $key = '';
        }
        return $cache[$who] = $key;
    }
}

if (!function_exists('panel_format_datetime')) {
    /**
     * Fecha (texto o DateTimeInterface; texto sin zona = zona de PHP) en la zona y el formato del usuario.
     * $part: 'date', 'time' o 'datetime'. $preset fuerza un formato (para mostrar ejemplos en el perfil).
     */
    function panel_format_datetime($value, string $part = 'datetime', ?string $preset = null): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        try {
            $dt = $value instanceof \DateTimeInterface ? \DateTimeImmutable::createFromInterface($value) : new \DateTimeImmutable((string) $value);
            $dt = $dt->setTimezone(new \DateTimeZone(display_timezone()));
            $key = $preset ?? display_date_format();
            $presets = date_format_presets();
            if ($key === 'long' && class_exists(\IntlDateFormatter::class)) {
                $locale = function_exists('app_locale') ? (string) app_locale() : 'es';
                $pattern = ['date' => 'd MMM y', 'time' => 'HH:mm', 'datetime' => 'd MMM y, HH:mm'][$part] ?? 'd MMM y, HH:mm';
                $fmt = new \IntlDateFormatter($locale ?: 'es', \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, $dt->getTimezone()->getName(), null, $pattern);
                $out = $fmt->format($dt);
                if ($out !== false) {
                    return $out;
                }
                $key = 'es';
            }
            [$dateFormat, $timeFormat] = isset($presets[$key]) && is_array($presets[$key])
                ? $presets[$key]
                : [setting('date_format', 'd/m/Y'), setting('time_format', 'H:i')];
            $format = ['date' => $dateFormat, 'time' => $timeFormat][$part] ?? "{$dateFormat} {$timeFormat}";
            return $dt->format($format);
        } catch (\Throwable $e) {
            return is_scalar($value) ? (string) $value : '';
        }
    }
}

if (!function_exists('format_date')) {
    /**
     * Formatea una fecha según las preferencias del sistema (date_format y timezone)
     *
     * @param string|DateTime $dateTime Fecha a formatear
     * @return string Fecha formateada
     */
    function format_date($dateTime)
    {
        try {
            // Zona y formato del perfil del usuario; si no tiene, los del sitio
            return panel_format_datetime($dateTime, 'date');
        } catch (Exception $e) {
            return $dateTime;
        }
    }
}

if (!function_exists('format_time')) {
    /**
     * Formatea una hora según las preferencias del sistema (time_format y timezone)
     *
     * @param string|DateTime $dateTime Fecha/hora a formatear
     * @return string Hora formateada
     */
    function format_time($dateTime)
    {
        try {
            // Zona y formato del perfil del usuario; si no tiene, los del sitio
            return panel_format_datetime($dateTime, 'time');
        } catch (Exception $e) {
            return $dateTime;
        }
    }
}

if (!function_exists('format_datetime')) {
    /**
     * Formatea fecha y hora según las preferencias del sistema (date_format, time_format y timezone)
     *
     * @param string|DateTime $dateTime Fecha/hora a formatear
     * @return string Fecha y hora formateadas
     */
    function format_datetime($dateTime)
    {
        try {
            // Zona y formato del perfil del usuario; si no tiene, los del sitio
            return panel_format_datetime($dateTime, 'datetime');
        } catch (Exception $e) {
            return $dateTime;
        }
    }
}

if (!function_exists('date_format_setting')) {
    /**
     * Devuelve la fecha formateada usando la configuración del sistema o tenant.
     *
     * @param int|null $timestamp Si se pasa, se usa ese timestamp. Si no, se usa la hora actual.
     * @return string Fecha formateada según 'date_format' de settings.
     */
    function date_format_setting(?int $timestamp = null): string
    {
        $format = setting('date_format', 'd/m/Y'); // formato por defecto día/mes/año
        $timestamp = $timestamp ?? time();
        return date($format, $timestamp);
    }
}

if (!function_exists('time_format_setting')) {
    /**
     * Devuelve la hora formateada usando la configuración del sistema o tenant.
     *
     * @param int|null $timestamp Si se pasa, se usa ese timestamp. Si no, se usa la hora actual.
     * @return string Hora formateada según 'time_format' de settings.
     */
    function time_format_setting(?int $timestamp = null): string
    {
        $format = setting('time_format', 'H:i'); // formato por defecto 24h
        $timestamp = $timestamp ?? time();
        return date($format, $timestamp);
    }
}

/**
 * Renderiza un menú por su ubicación
 *
 * @param string $location Ubicación del menú (nav, footer, sidebar)
 * @param string|null $locale Idioma (es, en, fr, etc.)
 * @return string HTML del menú
 */
function render_menu($location, $locale = null) {
    require_once __DIR__ . '/Helpers/MenuHelper.php';
    return \Screenart\Musedock\Helpers\MenuHelper::renderMenu($location, $locale);
}

/**
 * Renderiza un menú con clases personalizadas
 *
 * @param string $location Ubicación del menú (nav, footer, sidebar)
 * @param string|null $locale Idioma (es, en, fr, etc.)
 * @param array $classes Clases CSS personalizadas
 * @return string HTML del menú
 */
function render_custom_menu($location, $locale = null, $classes = []) {
    require_once __DIR__ . '/Helpers/MenuHelper.php';
    return \Screenart\Musedock\Helpers\MenuHelper::renderCustomMenu($location, $locale, $classes);
}

/**
 * Renderiza metadatos SEO
 *
 * @param string|null $pageTitle Título de la página
 * @param string|null $pageDescription Descripción de la página
 * @return string HTML con metadatos SEO
 */
function seo_meta($pageTitle = null, $pageDescription = null) {
    require_once __DIR__ . '/Helpers/SiteHelper.php';
    return \Screenart\Musedock\Helpers\SiteHelper::renderSeoMeta($pageTitle, $pageDescription);
}

/**
 * Renderiza iconos de redes sociales
 *
 * @param string $class Clase CSS para la lista de iconos
 * @return string HTML con iconos de redes sociales
 */
function social_icons($class = 'header__social') {
    require_once __DIR__ . '/Helpers/SiteHelper.php';
    return \Screenart\Musedock\Helpers\SiteHelper::renderSocialIcons($class);
}

/**
 * Obtiene un valor de configuración del sistema
 *
 * @param string $key Clave del setting
 * @param mixed $default Valor por defecto si no existe
 * @return mixed Valor del setting
 */
function get_setting($key, $default = null) {
    require_once __DIR__ . '/Helpers/SiteHelper.php';
    return \Screenart\Musedock\Helpers\SiteHelper::getSetting($key, $default);
}

/**
 * Renderiza banner de cookies
 *
 * @return string HTML con el banner de cookies
 */
function cookie_banner() {
    require_once __DIR__ . '/Helpers/SiteHelper.php';
    return \Screenart\Musedock\Helpers\SiteHelper::renderCookieBanner();
}

if (!function_exists('public_path')) {
    function public_path(string $path = ''): string {
        $documentRoot = rtrim($_SERVER['DOCUMENT_ROOT'], '/');

        // Si el document root no termina en /public, lo añadimos manualmente
        if (basename($documentRoot) !== 'public') {
            $documentRoot .= '/public';
        }

        return $path ? $documentRoot . '/' . ltrim($path, '/') : $documentRoot;
    }
}

if (!function_exists('get_page_templates')) {
    /**
     * Obtiene las plantillas de página disponibles en el tema activo.
     * Busca archivos .blade.php en el directorio de vistas del tema.
     * Prioriza tenant > tema base.
     *
     * @return array ['nombre_archivo.blade.php' => 'Nombre Descriptivo']
     */
    function get_page_templates(): array
    {
        $templates = [];
        $themeSlug = setting('default_theme', 'default'); // Tema por defecto global
        $viewDir = 'views'; // Subdirectorio estándar para vistas dentro del tema

        // Plantillas excluidas (especiales, no para páginas normales)
        $excludedTemplates = ['home.blade.php', 'search.blade.php', '403.blade.php', '404.blade.php', 'index.blade.php', 'category.blade.php', 'single.blade.php'];

        // Resolver el directorio de vistas del tema
        $tenant = tenant();
        $themeBasePath = null;

        if ($tenant && isset($tenant['id']) && isset($tenant['theme'])) {
            $tenantId = $tenant['id'];
            $themeSlug = $tenant['theme'];
            // Intentar ruta personalizada del tenant
            $themeBasePath = realpath(__DIR__ . "/../themes/tenant_{$tenantId}/{$themeSlug}/{$viewDir}");
        }

        // Si no hay ruta de tenant, usar el tema base
        if (!$themeBasePath || !is_dir($themeBasePath)) {
            $themeBasePath = realpath(__DIR__ . "/../themes/{$themeSlug}/{$viewDir}");
        }

        // Fallback: tema default
        if (!$themeBasePath || !is_dir($themeBasePath)) {
            $themeBasePath = realpath(__DIR__ . "/../themes/default/{$viewDir}");
        }

        // Si ni siquiera la ruta base existe, retornar al menos las plantillas básicas
        if (!$themeBasePath || !is_dir($themeBasePath)) {
            error_log("Directorio de vistas no encontrado para el tema: {$themeSlug}");
            return [
                'page.blade.php' => 'Plantilla Predeterminada'
            ];
        }

        // Añadir siempre la plantilla predeterminada
        $templates['page.blade.php'] = 'Plantilla Predeterminada';

        // Buscar tanto los archivos template-*.blade.php como los page-*.blade.php generales
        $templateFiles = glob("{$themeBasePath}/template-*.blade.php");
        $pageFiles = glob("{$themeBasePath}/page-*.blade.php");
        $regularFiles = glob("{$themeBasePath}/*.blade.php");

        // Combinar todos los resultados
        $files = array_merge($templateFiles ?: [], $pageFiles ?: [], $regularFiles ?: []);
        $files = array_unique($files);

        if ($files) {
            foreach ($files as $file) {
                $filename = basename($file);

                // Saltarse las plantillas excluidas (especiales)
                if (in_array($filename, $excludedTemplates)) {
                    continue;
                }

                // Saltarse las plantillas ya añadidas (como page.blade.php)
                if (isset($templates[$filename])) {
                    continue;
                }
                
                // Intentar obtener un nombre "amigable" de un comentario (opcional)
                $fileContent = @file_get_contents($file, false, null, 0, 200); // Leer solo inicio
                $friendlyName = $filename; // Nombre por defecto es el filename
                
                if ($fileContent !== false && preg_match('/\{\{--\s*Template Name:\s*(.*?)\s*--\}\}/', $fileContent, $matches)) {
                    $friendlyName = trim($matches[1]);
                } else {
                    // Generar nombre desde el filename si no hay comentario
                    $friendlyName = ucwords(str_replace(
                        ['template-', '.blade.php', '-', '_'], 
                        ['', '', ' ', ' '], 
                        $filename
                    ));
                }
                
                $templates[$filename] = $friendlyName;
            }
        }
        
        // Si por alguna razón no se encontraron plantillas, asegurar que al menos devolvemos la predeterminada
        if (empty($templates)) {
            $templates['page.blade.php'] = 'Plantilla Predeterminada';
        }
        
        return $templates;
    }
}
if (!function_exists('process_shortcodes')) {
    /**
     * Procesa shortcodes conocidos dentro de un contenido de texto.
     * Esta versión delega a SliderHelper para que se encargue.
     *
     * @param string|null $content
     * @return string
     */
    function process_shortcodes(?string $content): string
    {
        // Procesar shortcodes de sliders originales
        $content = \Screenart\Musedock\Helpers\SliderHelper::processShortcodes($content);

        // Procesar shortcodes de React Sliders si la función existe
        if (function_exists('process_react_slider_shortcodes')) {
            $content = process_react_slider_shortcodes($content);
        }

        // Procesar shortcodes de Image Gallery si la función existe
        if (function_exists('process_gallery_shortcodes')) {
            $content = process_gallery_shortcodes($content);
        }

        // Galería de Instagram ([instagram …] e [instagram-post …]) si el módulo está cargado
        if (function_exists('apply_instagram_shortcodes')) {
            $content = apply_instagram_shortcodes($content);
        }

        // Apartado de privacidad de la newsletter compartida, para políticas de privacidad escritas a mano
        // [business-transfer lang="xx" kind="privacy|terms"]: cláusula de traspaso de actividad en políticas propias
        if ($content !== null && str_contains($content, '[business-transfer')) {
            $content = preg_replace_callback('/(?:<p>\s*)?\[business-transfer(?:\s+lang="([a-z]{2})")?(?:\s+kind="(privacy|terms)")?\s*\](?:\s*<\/p>)?/', fn ($m) => \Screenart\Musedock\Services\DefaultLegalPagesService::businessTransferSection(($m[1] ?? '') !== '' ? $m[1] : (function_exists('detectLanguage') ? detectLanguage() : 'es'), ($m[2] ?? '') !== '' ? $m[2] : 'privacy'), $content);
        }
        if ($content !== null && str_contains($content, '[newsletter-privacy')) {
            $content = preg_replace_callback('/(?:<p>\s*)?\[newsletter-privacy(?:\s+lang="([a-z]{2})")?\s*\](?:\s*<\/p>)?/', fn ($m) => \Screenart\Musedock\Services\DefaultLegalPagesService::newsletterNetworkSection(($m[1] ?? '') !== '' ? $m[1] : (function_exists('detectLanguage') ? detectLanguage() : 'es')), $content);
        }

        // Solo el formulario de newsletter, con las clases del sitio ([newsletter_form prefix="ao-news" name="1"])
        if ($content !== null && str_contains($content, '[newsletter_form')) {
            $content = preg_replace_callback('/(?:<p>\s*)?\[newsletter_form((?:\s+[a-z_]+="[^"]*")*)\s*\](?:\s*<\/p>)?/i', function ($m) {
                preg_match_all('/([a-z_]+)="([^"]*)"/i', $m[1], $pairs, PREG_SET_ORDER);
                $atts = ['prefix' => 'md-nl'];
                foreach ($pairs as $p) {
                    $atts[strtolower($p[1])] = html_entity_decode($p[2], ENT_QUOTES, 'UTF-8');
                }
                return render_newsletter_box($atts);
            }, $content);
        }

        // Caja de newsletter ([newsletter] o [newsletter title="…" text="…" lang="de"])
        if ($content !== null && str_contains($content, '[newsletter')) {
            $content = preg_replace_callback('/(?:<p>\s*)?\[newsletter((?:\s+[a-z_]+="[^"]*")*)\s*\](?:\s*<\/p>)?/i', function ($m) {
                preg_match_all('/([a-z_]+)="([^"]*)"/i', $m[1], $pairs, PREG_SET_ORDER);
                $atts = [];
                foreach ($pairs as $p) {
                    $atts[strtolower($p[1])] = html_entity_decode($p[2], ENT_QUOTES, 'UTF-8');
                }
                return render_newsletter_box($atts);
            }, $content);
        }

        return (string) $content;
    }
}

if (!function_exists('newsletter_consent_parts')) {
    /**
     * Texto ÚNICO de la casilla de consentimiento de la newsletter (todas las webs, todos los formularios y la
     * prueba guardada en newsletter_subscribers.consent_text). Cubre noticias, convocatorias, ofertas e
     * invitaciones de festivales, eventos, plataformas y servicios colaboradores (decisión del usuario 2026-12-13; versión v4)
     * y, desde 2027-01-02 (v6), otros productos y servicios del titular legal de cada web (newsletter_consent_owner_topics).
     * 'lead' lleva %s = nombre del sitio. 'privacy_lead' + enlace 'privacy'. 'more' = «conocer los otros medios».
     */
    function newsletter_consent_parts(string $lang): array
    {
        $T = [
            'es' => ['lead' => 'Quiero recibir la newsletter de %s: noticias, convocatorias, ofertas e invitaciones de festivales, eventos, plataformas y servicios colaboradores.', 'privacy_lead' => 'Cómo tratamos tus datos:', 'privacy' => 'política de privacidad', 'more' => 'Quiero conocer también los otros medios de la red (los elegiré después).'],
            'en' => ['lead' => 'I want to receive the %s newsletter: news, calls for entries, offers and invitations from partner festivals, events, platforms and services.', 'privacy_lead' => 'How we handle your data:', 'privacy' => 'privacy policy', 'more' => 'I also want to discover the other outlets of the network (I will choose them later).'],
            'de' => ['lead' => 'Ich möchte den Newsletter von %s erhalten: Neuigkeiten, Ausschreibungen, Angebote und Einladungen von Partnerfestivals, -veranstaltungen, -plattformen und -diensten.', 'privacy_lead' => 'Wie wir deine Daten verarbeiten:', 'privacy' => 'Datenschutzerklärung', 'more' => 'Ich möchte auch die anderen Medien des Netzwerks kennenlernen (Auswahl später).'],
            'ca' => ['lead' => 'Vull rebre la newsletter de %s: notícies, convocatòries, ofertes i invitacions de festivals, esdeveniments, plataformes i serveis col·laboradors.', 'privacy_lead' => 'Com tractam les teves dades:', 'privacy' => 'política de privacitat', 'more' => 'Vull conèixer també els altres mitjans de la xarxa (els triaré després).'],
            'fr' => ['lead' => 'Je souhaite recevoir la newsletter de %s : actualités, appels à candidatures, offres et invitations de festivals, d’événements, de plateformes et de services partenaires.', 'privacy_lead' => 'Comment nous traitons vos données :', 'privacy' => 'politique de confidentialité', 'more' => 'Je souhaite aussi découvrir les autres médias du réseau (je les choisirai plus tard).'],
            'it' => ['lead' => 'Voglio ricevere la newsletter di %s: notizie, bandi, offerte e inviti di festival, eventi, piattaforme e servizi partner.', 'privacy_lead' => 'Come trattiamo i tuoi dati:', 'privacy' => 'informativa sulla privacy', 'more' => 'Voglio scoprire anche le altre testate della rete (le sceglierò più tardi).'],
            'el' => ['lead' => 'Θέλω να λαμβάνω το newsletter του %s: ειδήσεις, προκηρύξεις, προσφορές και προσκλήσεις από συνεργαζόμενα φεστιβάλ, εκδηλώσεις, πλατφόρμες και υπηρεσίες.', 'privacy_lead' => 'Πώς χειριζόμαστε τα δεδομένα σας:', 'privacy' => 'πολιτική απορρήτου', 'more' => 'Θέλω να γνωρίσω και τα άλλα μέσα του δικτύου (θα τα επιλέξω αργότερα).'],
        ];
        $lang = strtolower(substr($lang, 0, 2));
        $parts = $T[$lang] ?? $T['en'];

        // Contenido propio del sitio (ajuste newsletter_consent_topics_{idioma}): sustituye lo que va tras «newsletter de X:»
        $own = newsletter_consent_own_topics($lang);
        if ($own !== '' && ($pos = strpos($parts['lead'], ': ')) !== false) {
            $parts['lead'] = substr($parts['lead'], 0, $pos + 2) . str_replace('%', '%%', $own) . '.';
        } elseif ($own === '') {
            $parts['lead'] = rtrim($parts['lead'], '.') . str_replace('%', '%%', newsletter_consent_owner_topics($lang)) . '.';
        }

        return $parts;
    }
}

if (!function_exists('newsletter_consent_owner_topics')) {
    /**
     * Coletilla común «, e información de otros productos y servicios de {titular legal}, responsable de esta web»
     * (sin punto final), o '' si el sitio no tiene titular legal rellenado. Solo cubre productos del propio titular.
     */
    function newsletter_consent_owner_topics(string $lang): string
    {
        $legal = function_exists('site_setting') ? trim(str_replace(['<', '>'], '', (string) site_setting('legal_name', ''))) : '';
        if ($legal === '') {
            return '';
        }
        $T = [
            'es' => ', así como información de otros productos y servicios de %s, responsable de esta web',
            'en' => ', as well as information about other products and services from %s, which runs this website',
            'de' => ' sowie Informationen über weitere Produkte und Dienste von %s, Betreiber dieser Website',
            'ca' => ', així com informació d’altres productes i serveis de %s, responsable d’aquest web',
            'fr' => ', ainsi que des informations sur d’autres produits et services de %s, responsable de ce site',
            'it' => ', oltre a informazioni su altri prodotti e servizi di %s, responsabile di questo sito',
            'el' => ', καθώς και πληροφορίες για άλλα προϊόντα και υπηρεσίες της %s, υπεύθυνης για αυτόν τον ιστότοπο',
        ];
        $lang = strtolower(substr($lang, 0, 2));

        return sprintf($T[$lang] ?? $T['en'], $legal);
    }
}

if (!function_exists('newsletter_consent_own_topics')) {
    /**
     * Contenido de la newsletter propio del sitio actual para un idioma, o '' si usa el texto común. Lo leen la
     * casilla, la prueba guardada (consent_text) y la política de privacidad, para que los tres digan lo mismo.
     */
    function newsletter_consent_own_topics(string $lang): string
    {
        $lang = strtolower(substr($lang, 0, 2));
        $own = function_exists('site_setting') ? (string) site_setting('newsletter_consent_topics_' . $lang, '') : '';

        return rtrim(trim(str_replace(['<', '>'], '', $own)), '.');
    }
}

if (!function_exists('newsletter_consent_text')) {
    /** Texto completo, sin HTML, tal como lo lee la persona: se guarda como prueba del consentimiento. */
    function newsletter_consent_text(string $lang, string $site, bool $wantsMore = false): string
    {
        $p = newsletter_consent_parts($lang);

        return sprintf($p['lead'], $site) . ' ' . $p['privacy_lead'] . ' ' . $p['privacy'] . '.' . ($wantsMore ? ' ' . $p['more'] : '');
    }
}

if (!function_exists('render_newsletter_box')) {
    /**
     * Caja de alta a la newsletter para páginas (contacto, /medios…). Si el sitio pertenece a una red
     * (NewsletterNetwork), el alta va a la lista única del dueño y se ofrece «conocer los otros medios»;
     * en el sitio dueño se explica que luego se eligen los medios. HTML estático apto para html-cache:
     * el script del layout refresca _csrf y _ft y envía por fetch mostrando la respuesta en la caja.
     */
    function render_newsletter_box(array $atts = []): string
    {
        $lang = strtolower((string) ($atts['lang'] ?? (function_exists('detectLanguage') ? detectLanguage() : 'es')));
        $lang = in_array($lang, ['es', 'en', 'de', 'ca', 'fr', 'it', 'el'], true) ? $lang : 'es';
        $site = function_exists('site_setting') ? (string) site_setting('site_name', 'Newsletter') : 'Newsletter';
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        $owner = $tenantId ? \Screenart\Musedock\Services\NewsletterNetwork::ownerFor((int) $tenantId) : null;
        $isOwner = $owner !== null && $owner === (int) $tenantId;
        $netName = '';
        $netUrl = '';
        if ($owner !== null) {
            foreach (\Screenart\Musedock\Services\NewsletterNetwork::sites($owner) as $s) {
                if ($s['owner']) {
                    $netName = $s['name'];
                    $netUrl = 'https://' . $s['domain'];
                }
            }
            try {
                $st = \Screenart\Musedock\Database::connect()->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'newsletter_network_url'");
                $st->execute([$owner]);
                $netUrl = (string) ($st->fetchColumn() ?: $netUrl);
                $st = \Screenart\Musedock\Database::connect()->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'newsletter_network_name'");
                $st->execute([$owner]);
                $netName = trim((string) $st->fetchColumn()) ?: $netName;
            } catch (\Throwable $e) {
            }
        }
        $t = [
            'es' => ['title' => 'Newsletter de %s', 'text' => 'Lo mejor de %s en tu correo, sin ruido. Te das de baja cuando quieras.',
                'owner_text' => 'Lo mejor de todos los medios de %s en tu correo. Al confirmar podrás elegir qué medios quieres recibir.',
                'ph' => 'Tu email', 'btn' => 'Suscribirme', 'consent' => 'Quiero recibir la newsletter de %s. Confirmarás tu email antes de quedar suscrito. Cómo tratamos tus datos: <a href="%s" target="_blank" rel="noopener">política de privacidad</a>.',
                'more' => 'Quiero conocer también los otros medios de la red <a href="%s" target="_blank" rel="noopener">%s</a> (podrás elegirlos después).'],
            'en' => ['title' => '%s newsletter', 'text' => 'The best of %s in your inbox, no noise. Unsubscribe whenever you want.',
                'owner_text' => 'The best of every %s outlet in your inbox. When you confirm, you can choose which outlets you want.',
                'ph' => 'Your email', 'btn' => 'Subscribe', 'consent' => 'I want to receive the %s newsletter. You will confirm your email first. How we handle your data: <a href="%s" target="_blank" rel="noopener">privacy policy</a>.',
                'more' => 'I also want to discover the other outlets of the <a href="%s" target="_blank" rel="noopener">%s</a> network (I will choose them later).'],
            'de' => ['title' => 'Newsletter von %s', 'text' => 'Das Beste von %s in Ihrem Postfach, ohne Lärm. Abmeldung jederzeit möglich.',
                'owner_text' => 'Das Beste aller Medien von %s in Ihrem Postfach. Nach der Bestätigung wählen Sie Ihre Medien aus.',
                'ph' => 'Ihre E-Mail', 'btn' => 'Abonnieren', 'consent' => 'Ich möchte den Newsletter von %s erhalten. Sie bestätigen zuerst Ihre E-Mail. Wie wir Ihre Daten verarbeiten: <a href="%s" target="_blank" rel="noopener">Datenschutzerklärung</a>.',
                'more' => 'Ich möchte auch die anderen Medien des Netzwerks <a href="%s" target="_blank" rel="noopener">%s</a> kennenlernen (Auswahl später).'],
            'ca' => ['title' => 'Newsletter de %s', 'text' => 'El millor de %s al teu correu, sense renou. Te pots donar de baixa quan vulguis.',
                'owner_text' => 'El millor de tots els mitjans de %s al teu correu. En confirmar podràs triar quins mitjans vols rebre.',
                'ph' => 'El teu email', 'btn' => 'Subscriure\'m', 'consent' => 'Vull rebre la newsletter de %s. Confirmaràs el teu email abans de quedar subscrit. Com tractam les teves dades: <a href="%s" target="_blank" rel="noopener">política de privacitat</a>.',
                'more' => 'Vull conèixer també els altres mitjans de la xarxa <a href="%s" target="_blank" rel="noopener">%s</a> (els triaré després).'],
            'fr' => ['title' => 'Newsletter de %s', 'text' => 'Le meilleur de %s dans votre boîte mail, sans superflu. Désabonnez-vous quand vous voulez.',
                'owner_text' => 'Le meilleur de tous les médias de %s dans votre boîte mail. Après confirmation, vous pourrez choisir les médias que vous souhaitez recevoir.',
                'ph' => 'Votre e-mail', 'btn' => 'S’abonner', 'consent' => '',
                'more' => 'Je souhaite aussi découvrir les autres médias du réseau <a href="%s" target="_blank" rel="noopener">%s</a> (je les choisirai plus tard).'],
            'it' => ['title' => 'Newsletter di %s', 'text' => 'Il meglio di %s nella tua casella di posta, senza rumore. Puoi annullare l’iscrizione quando vuoi.',
                'owner_text' => 'Il meglio di tutte le testate di %s nella tua casella di posta. Dopo la conferma potrai scegliere quali ricevere.',
                'ph' => 'La tua e-mail', 'btn' => 'Iscriviti', 'consent' => '',
                'more' => 'Voglio scoprire anche le altre testate della rete <a href="%s" target="_blank" rel="noopener">%s</a> (le sceglierò più tardi).'],
            'el' => ['title' => 'Newsletter του %s', 'text' => 'Τα καλύτερα του %s στο e-mail σας, χωρίς θόρυβο. Μπορείτε να διαγραφείτε όποτε θέλετε.',
                'owner_text' => 'Τα καλύτερα από όλα τα μέσα του %s στο e-mail σας. Μετά την επιβεβαίωση θα μπορείτε να επιλέξετε ποια θέλετε να λαμβάνετε.',
                'ph' => 'Το e-mail σας', 'btn' => 'Εγγραφή', 'consent' => '',
                'more' => 'Θέλω να γνωρίσω και τα άλλα μέσα του δικτύου <a href="%s" target="_blank" rel="noopener">%s</a> (θα τα επιλέξω αργότερα).'],
        ][$lang];
        // Texto de consentimiento único (v4): noticias, convocatorias, ofertas e invitaciones de colaboradores
        $nc = newsletter_consent_parts($lang);
        $t['consent'] = $nc['lead'] . ' ' . $nc['privacy_lead'] . ' <a href="%s" target="_blank" rel="noopener">' . $nc['privacy'] . '</a>.';
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $privacy = function_exists('page_url') ? page_url('privacy') : '/privacy';
        $title = $atts['title'] ?? sprintf($t['title'], $site);
        $text = $atts['text'] ?? sprintf($isOwner ? $t['owner_text'] : $t['text'], $site);
        $csrf = function_exists('csrf_token') ? csrf_token() : '';
        $ft = function_exists('form_time_token') ? form_time_token() : '';
        $page = $_SERVER['REQUEST_URI'] ?? '/';
        $id = 'nlbox-' . substr(md5((string) mt_rand()), 0, 6);
        $hidden = '<input type="hidden" name="_csrf" value="' . $e($csrf) . '"><input type="hidden" name="_ft" value="' . $e($ft) . '">'
            . '<input type="hidden" name="_page_url" value="' . $e($page) . '"><input type="hidden" name="lang" value="' . $lang . '">'
            . '<div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true"><input type="text" name="_hp_web" value="" tabindex="-1" autocomplete="off"></div>';

        // Solo el formulario, con las clases del diseño de cada sitio ([newsletter_form prefix="ao-news" name="1"]).
        // Para widgets de texto: SafeHtml quita <form>/<input> del HTML que escribe el usuario, así que el
        // formulario lo genera el sistema (siempre hacia /newsletter/subscribe del propio sitio).
        if (isset($atts['prefix'])) {
            $p = preg_replace('/[^a-z0-9_-]/i', '', (string) $atts['prefix']) ?: 'md-nl';
            $namePh = ['es' => 'Tu nombre', 'en' => 'Your name', 'de' => 'Ihr Name', 'ca' => 'El teu nom', 'fr' => 'Votre nom', 'it' => 'Il tuo nome', 'el' => 'Το όνομά σας'][$lang];
            $html = '<form action="/newsletter/subscribe" method="POST" class="' . $p . '-form">' . $hidden;
            if (!empty($atts['name'])) {
                $html .= '<input type="text" name="name" placeholder="' . $e($namePh) . '" aria-label="' . $e($namePh) . '" autocomplete="given-name" maxlength="100" class="' . $p . '-name">';
            }
            $html .= '<div class="' . $p . '-row"><input type="email" name="email" required placeholder="' . $e($atts['placeholder'] ?? $t['ph']) . '" aria-label="Email" autocomplete="email" maxlength="254">'
                . '<button type="submit">' . $e($atts['button'] ?? $t['btn']) . '</button></div>'
                . '<label class="' . $p . '-consent" style="display:flex;align-items:center;gap:10px"><input type="checkbox" name="newsletter_consent" value="1" required style="margin:0;flex:0 0 auto"><span>' . sprintf($t['consent'], $e($site), $e($privacy)) . '</span></label>';
            if ($owner !== null && !$isOwner && $netName !== '') {
                $html .= '<label class="' . $p . '-consent" style="display:flex;align-items:center;gap:10px"><input type="checkbox" name="newsletter_more" value="1" style="margin:0;flex:0 0 auto"><span>' . sprintf($t['more'], $e($netUrl), $e($netName)) . '</span></label>';
            }
            return $html . '</form>';
        }

        $html = '<section class="md-nl-box" id="' . $id . '" style="margin:2.5rem 0;border:1px solid rgba(127,127,127,.25);border-top:4px solid currentColor;border-radius:12px;padding:1.6rem 1.5rem;background:rgba(127,127,127,.04)">'
            . '<h2 style="font-size:1.3rem;line-height:1.3;margin:0 0 .5rem">' . $e($title) . '</h2>'
            . '<p style="margin:0 0 1rem">' . $e($text) . '</p>'
            . '<form method="POST" action="/newsletter/subscribe" style="margin:0">'
            . '<input type="hidden" name="_csrf" value="' . $e($csrf) . '"><input type="hidden" name="_ft" value="' . $e($ft) . '">'
            . '<input type="hidden" name="_page_url" value="' . $e($page) . '"><input type="hidden" name="lang" value="' . $lang . '">'
            . '<div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden" aria-hidden="true"><input type="text" name="_hp_web" value="" tabindex="-1" autocomplete="off"></div>'
            . '<div style="display:flex;gap:.5rem;flex-wrap:wrap;max-width:520px"><input type="email" name="email" required maxlength="254" autocomplete="email" placeholder="' . $e($t['ph']) . '" aria-label="Email" style="flex:1 1 220px;min-width:0;height:44px;padding:0 .8rem;border:1px solid rgba(127,127,127,.45);border-radius:8px;font:inherit;background:#fff;color:#111">'
            . '<button type="submit" style="height:44px;padding:0 1.2rem;border:1px solid currentColor;border-radius:999px;background:transparent;color:inherit;font:inherit;font-weight:600;cursor:pointer">' . $e($t['btn']) . ' &rarr;</button></div>'
            . '<label style="display:flex;gap:.55rem;align-items:center;margin:.9rem 0 0;font-size:.85rem;line-height:1.45;cursor:pointer"><input type="checkbox" name="newsletter_consent" value="1" required style="margin:0;flex:0 0 auto"><span>' . sprintf($t['consent'], $e($site), $e($privacy)) . '</span></label>';
        if ($owner !== null && !$isOwner && $netName !== '') {
            $html .= '<label style="display:flex;gap:.55rem;align-items:center;margin:.5rem 0 0;font-size:.85rem;line-height:1.45;cursor:pointer"><input type="checkbox" name="newsletter_more" value="1" style="margin:0;flex:0 0 auto"><span>' . sprintf($t['more'], $e($netUrl), $e($netName)) . '</span></label>';
        }
        return $html . '</form></section>';
    }
}

if (!function_exists('array_get_nested')) {
    function array_get_nested($array, $keys, $default = null)
    {
        if (!is_array($keys)) {
            $keys = explode('.', $keys);
        }

        $current = $array;
        foreach ($keys as $key) {
            if (!is_array($current) || !isset($current[$key])) {
                return $default;
            }
            $current = $current[$key];
        }

        return $current;
    }
}
if (!function_exists('array_check_dependency')) {
    /**
     * Verifica si una opción depende de otra opción y si está activa/visible.
     *
     * @param array $options Opciones actuales guardadas
     * @param string|null $dependsOn Ruta de la opción de la que depende en formato "seccion.opcion"
     * @return bool
     */
    function array_check_dependency(array $options, ?string $dependsOn): bool
    {
        if (!$dependsOn) {
            return true; // No depende de nada => visible
        }

        // Soporte para depends_on con valor específico: "seccion.opcion=valor"
        if (str_contains($dependsOn, '=')) {
            [$key, $expectedValue] = explode('=', $dependsOn, 2);
            $value = array_get_nested($options, $key);
            // If value is null (not saved yet), check if the expected value is the default
            // For page_structure, default is "classic", so sections depending on classic should show
            if ($value === null) {
                // Assume default values for common keys
                $defaults = ['structure.page_structure' => 'classic'];
                $value = $defaults[$key] ?? null;
            }
            return (string)$value === $expectedValue;
        }

        // Obtener el valor de la opción de la que depende
        $value = array_get_nested($options, $dependsOn);

        // Si el valor es "verdadero", se muestra
        return !empty($value) && $value !== "0" && $value !== "false";
    }
}
if (!function_exists('request')) {
    function request(?string $key = null, $default = null)
    {
        // request('campo') devuelve el valor (GET o POST), como en Laravel. Las vistas lo usaban así y
        // recibían el objeto: error 500 en htmlentities() (p. ej. los filtros de envíos de formularios)
        if ($key !== null) {
            $value = $_GET[$key] ?? $_POST[$key] ?? $default;
            return is_array($value) ? $value : ($value === null ? null : (string) $value);
        }
        return new class {
            protected $query;

            public function __construct()
            {
                $this->query = $_GET ?? [];
            }

            public function all(): array
            {
                return $this->query;
            }

            public function input(string $key, $default = null)
            {
                return $this->query[$key] ?? $default;
            }

            public function has(string $key): bool
            {
                return isset($this->query[$key]);
            }

            public function except(string|array $keys): array
            {
                $data = $this->query;

                foreach ((array)$keys as $key) {
                    unset($data[$key]);
                }

                return $data;
            }

            public function path(): string
            {
                $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
                $path = '/' . ltrim($path, '/');

                return $path === '//' ? '/' : $path;
            }

            /**
             * Compatibilidad tipo Laravel: request()->is('home'), request()->is('admin/*'), request()->is('/')
             */
            public function is(string $pattern): bool
            {
                $pattern = trim($pattern);
                $path = ltrim($this->path(), '/'); // '' para la home

                if ($pattern === '' || $pattern === '/') {
                    return $path === '';
                }

                $pattern = ltrim($pattern, '/');

                // fnmatch soporta '*' y '?' (similar a Request::is en Laravel)
                return fnmatch($pattern, $path);
            }
        };
    }
}
/**
 * Comprueba si existe un menú para una ubicación específica
 * 
 * @param string $location Ubicación del menú
 * @return bool
 */
function menu_exists($location)
{
    $pdo = \Screenart\Musedock\Database::connect();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM site_menus WHERE location = ?");
    $stmt->execute([$location]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * Obtiene el título de un menú por su ubicación
 * 
 * @param string $location Ubicación del menú
 * @param string|null $locale Idioma (si es null, usa el idioma actual)
 * @return string|null
 */
function get_menu_title($location, $locale = null)
{
    if (!$locale) {
        $locale = setting('language', 'es');
    }
    
    $pdo = \Screenart\Musedock\Database::connect();
    $stmt = $pdo->prepare("
        SELECT mt.title
        FROM site_menus m
        LEFT JOIN site_menu_translations mt ON m.id = mt.menu_id AND mt.locale = ?
        WHERE m.location = ?
        ORDER BY m.id DESC
        LIMIT 1
    ");
    $stmt->execute([$locale, $location]);
    return $stmt->fetchColumn();
}
// -------------------------------------------------
// Sistema de stacks para simular @push y @stack
// -------------------------------------------------

if (!function_exists('push_to_stack')) {
    /**
     * Añade contenido a una pila (stack).
     *
     * @param string $stack Nombre de la pila.
     * @param string $content Contenido a añadir.
     * @return void
     */
    function push_to_stack(string $stack, string $content): void
    {
        if (!isset($GLOBALS['_stacks'])) {
            $GLOBALS['_stacks'] = [];
        }

        if (!isset($GLOBALS['_stacks'][$stack])) {
            $GLOBALS['_stacks'][$stack] = [];
        }

        $GLOBALS['_stacks'][$stack][] = $content;
    }
}

if (!function_exists('render_stack')) {
    /**
     * Renderiza (imprime) todo el contenido de una pila (stack).
     *
     * @param string $stack Nombre de la pila.
     * @param string $glue Opcional. Si quieres unir con salto de línea u otro separador.
     * @return string
     */
    function render_stack(string $stack, string $glue = "\n"): string
    {
        if (!isset($GLOBALS['_stacks'][$stack])) {
            return '';
        }

        return implode($glue, $GLOBALS['_stacks'][$stack]);
    }
}
if (!function_exists('slugToPascalCase')) {
    /**
     * Convierte un slug estilo 'mi-modulo', 'modulo.controlador' o 'modulo_controlador' en 'MiModuloControlador'.
     * Útil para construir namespaces o nombres de clases.
     *
     * Ejemplos:
     * - super-admin → SuperAdmin
     * - blog → Blog
     * - user.profile → UserProfile
     *
     * @param string $slug El slug que quieres convertir.
     * @return string El texto convertido a PascalCase.
     */
    function slugToPascalCase(string $slug): string
    {
        // Reemplazar guiones, puntos y guiones bajos por espacios
        $slug = str_replace(['-', '.', '_'], ' ', $slug);

        // Capitalizar cada palabra y quitar los espacios
        return str_replace(' ', '', ucwords($slug));
    }
}
function media_manager_available() {
    return class_exists(\MediaManager\Controllers\MediaController::class);
}

/**
 * Obtiene una opción del tema activo
 * Prioriza opciones del tenant, luego fallback a opciones globales
 *
 * @param string $key Clave de la opción (soporta notación de puntos: "topbar.topbar_enabled")
 * @param mixed $default Valor por defecto si no existe
 * @return mixed Valor de la opción o el default
 */
if (!function_exists('themeOption')) {
    function themeOption(string $key, $default = null)
    {
        static $optionsCache = [];

        try {
            $themeSlug = get_active_theme_slug();
            $pdo = \Screenart\Musedock\Database::connect();

            // Obtener tenant_id actual (null para superadmin/global)
            $tenantData = function_exists('tenant') ? tenant() : null;
            $tenantId = $tenantData['id'] ?? null;

            // Cache key para evitar múltiples consultas
            $cacheKey = "{$themeSlug}_{$tenantId}";

            if (!isset($optionsCache[$cacheKey])) {
                $allOptions = null;

                // 1. Primero intentar obtener opciones específicas del tenant
                if ($tenantId !== null) {
                    $stmt = $pdo->prepare('
                        SELECT value
                        FROM theme_options
                        WHERE theme_slug = :theme_slug AND tenant_id = :tenant_id
                        LIMIT 1
                    ');
                    $stmt->execute([':theme_slug' => $themeSlug, ':tenant_id' => $tenantId]);
                    $result = $stmt->fetch(\PDO::FETCH_ASSOC);

                    if ($result && isset($result['value'])) {
                        $allOptions = json_decode($result['value'], true);
                    }
                }

                // 2. Si no hay opciones del tenant, buscar opciones globales (tenant_id IS NULL)
                if ($allOptions === null) {
                    $stmt = $pdo->prepare('
                        SELECT value
                        FROM theme_options
                        WHERE theme_slug = :theme_slug AND tenant_id IS NULL
                        LIMIT 1
                    ');
                    $stmt->execute([':theme_slug' => $themeSlug]);
                    $result = $stmt->fetch(\PDO::FETCH_ASSOC);

                    if ($result && isset($result['value'])) {
                        $allOptions = json_decode($result['value'], true);
                    }
                }

                $optionsCache[$cacheKey] = is_array($allOptions) ? $allOptions : [];
            }

            $allOptions = $optionsCache[$cacheKey];

            if (!empty($allOptions)) {
                // Soportar notación de puntos (ej: "topbar.topbar_enabled")
                $keys = explode('.', $key);
                $current = $allOptions;

                foreach ($keys as $k) {
                    if (!is_array($current) || !isset($current[$k])) {
                        return $default;
                    }
                    $current = $current[$k];
                }

                // Convertir valores de toggle ("0", "1") a booleanos
                if ($current === "0" || $current === 0) {
                    return false;
                } elseif ($current === "1" || $current === 1) {
                    return true;
                }

                return $current;
            }

            return $default;

        } catch (\Exception $e) {
            error_log("Error obteniendo themeOption '{$key}': " . $e->getMessage());
            return $default;
        }
    }
}

// ----------------------------------------------------------------
// Sistema de normalización de slugs de módulos (kebab-case)
// ----------------------------------------------------------------

if (!function_exists('normalize_module_slug')) {
    /**
     * Normaliza un slug de módulo a formato kebab-case estricto
     *
     * Conversiones:
     * - PascalCase/camelCase → kebab-case: "MediaManager" → "media-manager"
     * - snake_case → kebab-case: "ai_writer" → "ai-writer"
     * - Minúsculas forzadas: "Blog" → "blog"
     * - Caracteres no válidos eliminados
     * - Guiones múltiples colapsados
     *
     * @param string $input Slug original (puede estar en cualquier formato)
     * @return string Slug normalizado en kebab-case
     */
    function normalize_module_slug(string $input): string
    {
        // PascalCase/camelCase → kebab-case
        // Inserta un guion antes de cada letra mayúscula precedida por una minúscula
        $slug = preg_replace('/([a-z])([A-Z])/', '$1-$2', $input);

        // snake_case → kebab-case
        $slug = str_replace('_', '-', $slug);

        // Todo a minúsculas
        $slug = strtolower($slug);

        // Limpiar caracteres no válidos (solo permitir a-z, 0-9, -)
        $slug = preg_replace('/[^a-z0-9-]/', '', $slug);

        // Eliminar guiones múltiples
        $slug = preg_replace('/-+/', '-', $slug);

        // Eliminar guiones al inicio y final
        return trim($slug, '-');
    }
}

if (!function_exists('slug_to_namespace')) {
    /**
     * Convierte un slug kebab-case a PascalCase para namespaces PSR-4
     *
     * Ejemplos:
     * - "media-manager" → "MediaManager"
     * - "ai-writer" → "AiWriter"
     * - "blog" → "Blog"
     *
     * @param string $slug Slug en formato kebab-case
     * @return string Nombre en PascalCase para namespace
     */
    function slug_to_namespace(string $slug): string
    {
        // Reemplazar guiones por espacios, capitalizar cada palabra, eliminar espacios
        return str_replace(' ', '', ucwords(str_replace('-', ' ', $slug)));
    }
}

if (!function_exists('validate_module_slug_format')) {
    /**
     * Valida si un slug cumple con el formato kebab-case estricto
     *
     * Reglas:
     * - Solo letras minúsculas (a-z)
     * - Números permitidos (0-9)
     * - Solo guiones como separadores (-)
     * - No puede empezar ni terminar con guion
     * - No puede tener guiones consecutivos
     *
     * @param string $slug Slug a validar
     * @return bool True si es válido, false si no
     */
    function validate_module_slug_format(string $slug): bool
    {
        // Debe coincidir con el patrón: letras minúsculas, números y guiones simples
        // No puede empezar ni terminar con guion
        return preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug) === 1;
    }
}

// ============================================================================
// SISTEMA DE PERMISOS SIMPLIFICADO
// ============================================================================

if (!function_exists('userCan')) {
    /**
     * Verificar si el usuario actual tiene un permiso específico
     *
     * Uso en controladores:
     *   if (!userCan('pages.edit')) {
     *       flash('error', 'No tienes permiso');
     *       redirect('/dashboard');
     *   }
     *
     * Uso en vistas Blade:
     *   @if(userCan('pages.create'))
     *       <a href="/pages/create">Crear página</a>
     *   @endif
     *
     * @param string $permissionSlug Slug del permiso (ej: 'pages.edit', 'blog.delete')
     * @return bool True si tiene permiso, false si no
     */
    function userCan(string $permissionSlug): bool
    {
        return \Screenart\Musedock\Helpers\PermissionHelper::currentUserCan($permissionSlug);
    }
}

if (!function_exists('userHasAnyPermission')) {
    /**
     * Verificar si el usuario actual tiene al menos uno de los permisos listados
     *
     * @param array $permissionSlugs Array de slugs de permisos
     * @return bool
     */
    function userHasAnyPermission(array $permissionSlugs): bool
    {
        foreach ($permissionSlugs as $slug) {
            if (userCan($slug)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('userHasAllPermissions')) {
    /**
     * Verificar si el usuario actual tiene todos los permisos listados
     *
     * @param array $permissionSlugs Array de slugs de permisos
     * @return bool
     */
    function userHasAllPermissions(array $permissionSlugs): bool
    {
        foreach ($permissionSlugs as $slug) {
            if (!userCan($slug)) {
                return false;
            }
        }
        return true;
    }
}
// ============================================
// TRANSLATION HELPERS
// ============================================

if (!function_exists('__')) {
    /**
     * Traducir una clave
     * 
     * @param string $key Clave de traducción (ej: 'dashboard.welcome')
     * @param array $replace Valores para reemplazar (ej: ['name' => 'John'])
     * @param string|null $locale Idioma específico (null = actual)
     * @return string
     */
    function __(string $key, array $replace = [], ?string $locale = null): string
    {
        return \Screenart\Musedock\Services\TranslationService::get($key, $replace, $locale);
    }
}

if (!function_exists('trans')) {
    /**
     * Alias de __ para traducción
     */
    function trans(string $key, array $replace = [], ?string $locale = null): string
    {
        return __($key, $replace, $locale);
    }
}

if (!function_exists('trans_choice')) {
    /**
     * Traducción con pluralización
     * 
     * @param string $key Clave de traducción
     * @param int $count Cantidad para pluralización
     * @param array $replace Valores para reemplazar
     * @param string|null $locale Idioma específico
     * @return string
     */
    function trans_choice(string $key, int $count, array $replace = [], ?string $locale = null): string
    {
        return \Screenart\Musedock\Services\TranslationService::choice($key, $count, $replace, $locale);
    }
}

if (!function_exists('app_locale')) {
    /**
     * Obtener idioma actual de la aplicación
     * 
     * @return string
     */
    function app_locale(): string
    {
        return \Screenart\Musedock\Services\TranslationService::getCurrentLocale();
    }
}

if (!function_exists('set_locale')) {
    /**
     * Establecer idioma de la aplicación
     * 
     * @param string $locale Código de idioma (es, en)
     * @return void
     */
    function set_locale(string $locale): void
    {
        \Screenart\Musedock\Services\TranslationService::setLocale($locale);
    }
}

if (!function_exists('available_locales')) {
    /**
     * Obtener idiomas disponibles
     *
     * @return array ['es' => 'Español', 'en' => 'English']
     */
    function available_locales(): array
    {
        return \Screenart\Musedock\Services\TranslationService::getAvailableLocales();
    }
}

if (!function_exists('is_module_active')) {
    /**
     * Verificar si un módulo está activo
     *
     * @param string $slug Slug del módulo (ej: 'media-manager')
     * @return bool
     */
    function is_module_active(string $slug): bool
    {
        static $cache = [];

        if (isset($cache[$slug])) {
            return $cache[$slug];
        }

        try {
            $result = Database::query(
                "SELECT active, cms_enabled FROM modules WHERE slug = :slug LIMIT 1",
                ['slug' => $slug]
            )->fetch();

            $cache[$slug] = $result && $result['active'] == 1 && $result['cms_enabled'] == 1;
        } catch (\Exception $e) {
            $cache[$slug] = false;
        }

        return $cache[$slug];
    }
}

/**
 * Get CMS version from composer.json
 */
if (!function_exists('cms_version')) {
    function cms_version($key = 'version') {
        static $versionData = null;

        if ($versionData === null) {
            $composerFile = __DIR__ . '/../composer.json';
            if (file_exists($composerFile)) {
                $composer = json_decode(file_get_contents($composerFile), true);
                $versionData = [
                    'version' => $composer['version'] ?? '1.0.0',
                    'name' => 'MuseDock CMS',
                    'package' => $composer['name'] ?? 'caimari/musedock',
                    'description' => $composer['description'] ?? '',
                    'created_year' => 2024,
                    'homepage' => $composer['homepage'] ?? 'https://musedock.org'
                ];
            } else {
                $versionData = [
                    'version' => '1.0.0',
                    'name' => 'MuseDock CMS',
                    'package' => 'caimari/musedock',
                    'created_year' => 2024,
                    'homepage' => 'https://musedock.org'
                ];
            }
        }

        return $versionData[$key] ?? null;
    }
}

/**
 * Get CMS copyright string
 */
if (!function_exists('cms_copyright')) {
    function cms_copyright() {
        $createdYear = cms_version('created_year');
        $currentYear = date('Y');
        $yearRange = $createdYear == $currentYear ? $currentYear : "{$createdYear}-{$currentYear}";

        return "© {$yearRange}";
    }
}

/**
 * Limita la longitud de una cadena de texto y añade '...' si es necesario
 * Compatible con Str::limit() de Laravel
 *
 * @param string|null $value Texto a limitar
 * @param int $limit Longitud máxima (default: 100)
 * @param string $end Sufijo a añadir si se trunca (default: '...')
 * @return string
 */
if (!function_exists('str_limit')) {
    function str_limit(?string $value, int $limit = 100, string $end = '...'): string
    {
        if (empty($value)) {
            return '';
        }

        if (mb_strlen($value) <= $limit) {
            return $value;
        }

        return mb_substr($value, 0, $limit) . $end;
    }
}

/**
 * Obtiene las plantillas disponibles para blog posts del tema actual
 *
 * @return array Asociativo ['filename' => 'Display Name']
 */
if (!function_exists('get_blog_templates')) {
    /**
     * Check if sidebar page structure forces full-width content.
     */
    function is_sidebar_structure(): bool
    {
        $ps = themeOption('structure.page_structure', 'classic');
        $hl = themeOption('header.header_layout', 'default');
        return ($ps === 'sidebar' || ($ps === 'classic' && $hl === 'sidebar'));
    }
}

if (!function_exists('multi_tenant_enabled')) {
    /**
     * ¿Está activo el modo multi-tenant (sitios con su propio panel)? Prioridad: .env
     * MULTI_TENANT_ENABLED → ajuste multi_tenant_enabled de la BD → desactivado.
     * filter_var y no (bool): el texto "false" del .env es «desactivado».
     */
    function multi_tenant_enabled(): bool
    {
        $env = \Screenart\Musedock\Env::get('MULTI_TENANT_ENABLED', null);
        if ($env !== null && $env !== '') {
            return filter_var($env, FILTER_VALIDATE_BOOLEAN);
        }
        try {
            return function_exists('setting') && filter_var(setting('multi_tenant_enabled', false), FILTER_VALIDATE_BOOLEAN);
        } catch (\Throwable $e) {
            return false;
        }
    }
}

if (!function_exists('is_safe_template_name')) {
    /**
     * ¿Es un nombre de plantilla simple (sin rutas)? Admite el sufijo .blade.php.
     * Las plantillas de página y de post se guardan desde formularios: nunca deben poder
     * apuntar a otro fichero del disco.
     */
    function is_safe_template_name(?string $template): bool
    {
        if ($template === null || $template === '') {
            return false;
        }
        $name = preg_replace('/\.blade\.php$/D', '', $template);
        return (bool) preg_match('/^[A-Za-z0-9_-]{1,100}$/D', (string) $name);
    }
}

if (!function_exists('resolve_page_template')) {
    /**
     * Resolve page template name, forcing full-width if sidebar structure.
     */
    function resolve_page_template(string $template): string
    {
        $template = str_replace('.blade.php', '', $template);
        // 🔒 Solo nombres simples de plantilla del tema (nada de rutas): ver BladeExtended::getTemplateFile
        if (!is_safe_template_name($template)) {
            $template = 'page';
        }
        // Allow special templates to bypass sidebar override
        if (in_array($template, ['product', 'docs', 'doc'])) {
            return $template;
        }
        if (is_sidebar_structure()) {
            return 'page';
        }
        return $template ?: 'page';
    }
}

if (!function_exists('get_blog_templates')) {
    function get_blog_templates(): array
    {
        // Blog post templates are handled by single.blade.php which reads $post->template
        // These are layout variants, not separate view files
        return [
            'template-sidebar-right' => 'Con Sidebar Derecha (predeterminada)',
            'page' => 'Ancho Completo (sin sidebar)',
            'template-sidebar-left' => 'Con Sidebar Izquierda',
        ];
    }
}

// ─── Blog URL prefix helpers ────────────────────────────────────────

if (!function_exists('blog_prefix')) {
    /**
     * Retorna el prefijo de URL del blog para el tenant actual.
     * Vacío = sin prefijo (posts directamente en /slug).
     */
    function blog_prefix(): string
    {
        // Igual que page_prefix(): en el sitio principal lee settings, no tenant_settings
        $prefix = site_setting('blog_url_prefix', 'blog');
        return ($prefix === null || $prefix === false) ? 'blog' : (string) $prefix;
    }
}

if (!function_exists('blog_section_title')) {
    /**
     * Nombre de la sección del blog en migas de pan y títulos («Blog» por defecto).
     * Un sitio que publica otra cosa (p. ej. entrevistas) lo cambia con el ajuste «blog_section_title».
     */
    function blog_section_title(): string
    {
        $t = trim((string) site_setting('blog_section_title', ''));
        return $t !== '' ? $t : (string) __('blog.title');
    }
}

if (!function_exists('blog_list_path')) {
    /**
     * Dirección propia del listado del blog cuando el sitio no usa prefijo (ajuste «blog_list_path», p. ej. «articulos»).
     * Los posts siguen en la raíz; /blog redirige con 301 a esta dirección. Vacío = sin cambio (/blog).
     */
    function blog_list_path(): string
    {
        $p = strtolower(trim((string) site_setting('blog_list_path', ''), '/ '));
        return ($p !== '' && $p !== 'blog' && preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/', $p)) ? $p : '';
    }
}

if (!function_exists('blog_sections')) {
    /**
     * Categorías con dirección propia (ajuste «blog_sections», slugs separados por comas, p. ej. «guides»): su listado
     * vive en /guides en vez de /category/guides y sus artículos no salen en el listado principal ni en la portada.
     * Los artículos conservan su dirección. Solo sin prefijo de artículos. Vacío = sin cambios.
     *
     * @return string[]
     */
    function blog_sections(): array
    {
        $raw = (string) site_setting('blog_sections', '');
        if ($raw === '' || blog_prefix() !== '') {
            return [];
        }
        $slugs = array_map(static fn ($s) => strtolower(trim($s, "/ \t\n\r")), explode(',', $raw));
        return array_values(array_unique(array_filter($slugs, static fn ($s) => $s !== 'blog' && $s !== blog_list_path() && preg_match('/^[a-z0-9][a-z0-9-]{0,40}$/D', $s) === 1)));
    }
}

if (!function_exists('blog_sections_exclude_sql')) {
    /** Condición SQL (« AND …») que deja fuera los artículos de las secciones con dirección propia; '' si no hay. */
    function blog_sections_exclude_sql(string $table = 'blog_posts'): string
    {
        $slugs = blog_sections(); // validados: solo a-z, 0-9 y guion
        return $slugs === [] ? '' : " AND NOT EXISTS (SELECT 1 FROM blog_post_categories bsx INNER JOIN blog_categories bsc ON bsc.id = bsx.category_id WHERE bsx.post_id = {$table}.id AND bsc.deleted_at IS NULL AND bsc.slug IN ('" . implode("','", $slugs) . "'))";
    }
}

if (!function_exists('blog_author_admin_id')) {
    /**
     * Id del administrador que firma un post (el que ve el lector): el propio autor si es un admin; si el post lo
     * publicó el superadmin dentro de un tenant, el administrador raíz de ese tenant. null si no hay ficha de admin.
     * Sirve para enlazar la firma a su página de autor cuando está activada.
     *
     * @param object|array $post
     */
    function blog_author_admin_id($post): ?int
    {
        $get = static fn (string $k) => is_array($post) ? ($post[$k] ?? null) : ($post->$k ?? null);
        $type = (string) ($get('user_type') ?: 'admin');
        if ($type === 'admin' && !empty($get('user_id'))) {
            return (int) $get('user_id');
        }
        if ($type === 'superadmin' && !empty($get('tenant_id'))) {
            static $roots = [];
            $tid = (int) $get('tenant_id');
            if (!array_key_exists($tid, $roots)) {
                try {
                    $id = \Screenart\Musedock\Database::connect()->prepare('SELECT id FROM admins WHERE tenant_id = ? AND is_root_admin = 1 LIMIT 1');
                    $id->execute([$tid]);
                    $roots[$tid] = $id->fetchColumn() ?: null;
                } catch (\Throwable $e) {
                    $roots[$tid] = null;
                }
            }
            return $roots[$tid] !== null ? (int) $roots[$tid] : null;
        }
        return null;
    }
}

if (!function_exists('blog_url')) {
    /**
     * Genera una URL de blog con el prefijo correcto.
     *
     * @param string $slug  Slug del post/categoría/tag
     * @param string $type  'post', 'category', 'tag', 'index'
     * @return string       URL relativa (e.g. /blog/my-post, /noticias/category/tech, /my-post)
     */
    function blog_url(string $slug = '', string $type = 'post'): string
    {
        $prefix = blog_prefix();
        $path = '';

        if ($prefix !== '') {
            $path .= '/' . $prefix;
        }

        if ($type === 'category' && $slug !== '' && in_array($slug, blog_sections(), true)) {
            // Categoría con dirección propia: /guides
        } elseif ($type === 'category') {
            $path .= '/category';
        } elseif ($type === 'tag') {
            $path .= '/tag';
        } elseif ($type === 'author') {
            $path .= '/author';
        }

        if ($slug !== '') {
            $path .= '/' . $slug;
        }

        // Listados por idioma (blog_language_lists=1): en una página en otro idioma, las categorías, etiquetas y
        // autores enlazan a su listado en ese idioma (/en/category/x), no al del idioma por defecto
        if ($slug !== '' && in_array($type, ['category', 'tag', 'author'], true) && blog_language_lists_enabled()) {
            $lang = detectLanguage();
            if ($lang !== site_default_language() && \Screenart\Musedock\Services\LanguageUrl::siteHasPostsIn($lang)) {
                $path = '/' . $lang . $path;
            }
        }

        return $path ?: '/';
    }
}

if (!function_exists('page_prefix')) {
    /**
     * Retorna el prefijo de URL de páginas para el tenant actual.
     * Vacío = sin prefijo (páginas directamente en /slug).
     */
    function page_prefix(): string
    {
        // site_setting: en un tenant lee tenant_settings; en el sitio principal, settings.
        // (tenant_setting() sin tenant devolvía siempre el valor por defecto y el sitio
        // principal salía con /p/ aunque lo tuviera vacío.) Por defecto, sin prefijo.
        $prefix = site_setting('page_url_prefix', '');
        return ($prefix === null || $prefix === false) ? '' : (string) $prefix;
    }
}

if (!function_exists('page_url')) {
    /**
     * Genera una URL de página con el prefijo correcto.
     *
     * @param string $slug  Slug de la página
     * @return string       URL relativa (e.g. /p/nosotros, /paginas/nosotros, /nosotros)
     */
    function page_url(string $slug = ''): string
    {
        $prefix = page_prefix();
        $path = '';

        if ($prefix !== '') {
            $path .= '/' . $prefix;
        }

        if ($slug !== '') {
            $path .= '/' . $slug;
        }

        return $path ?: '/';
    }
}

if (!function_exists('legal_page_url')) {
    /**
     * Resuelve la URL de una página legal:
     * - Prioriza una página publicada real del tenant/global con alguno de los slugs candidatos
     * - Si no existe, devuelve fallback dinámico usando page_url($defaultSlug)
     *
     * @param array $slugCandidates Lista ordenada de slugs candidatos
     * @param string $defaultSlug Slug de fallback
     * @return string URL absoluta
     */
    function legal_page_url(array $slugCandidates, string $defaultSlug): string
    {
        $slugCandidates = array_values(array_filter(array_unique(array_map(static function ($slug) {
            return trim((string) $slug);
        }, $slugCandidates))));

        if (empty($slugCandidates)) {
            return url(page_url($defaultSlug));
        }

        try {
            $pdo = \Screenart\Musedock\Database::connect();
            $tenantId = tenant_id();
            $placeholders = implode(',', array_fill(0, count($slugCandidates), '?'));

            if ($tenantId) {
                $stmt = $pdo->prepare("
                    SELECT s.slug, s.prefix
                    FROM slugs s
                    INNER JOIN pages p ON p.id = s.reference_id
                    WHERE s.module = 'pages'
                      AND s.slug IN ({$placeholders})
                      AND s.tenant_id = ?
                      AND p.status = 'published'
                ");
                $stmt->execute(array_merge($slugCandidates, [(int) $tenantId]));
            } else {
                $stmt = $pdo->prepare("
                    SELECT s.slug, s.prefix
                    FROM slugs s
                    INNER JOIN pages p ON p.id = s.reference_id
                    WHERE s.module = 'pages'
                      AND s.slug IN ({$placeholders})
                      AND s.tenant_id IS NULL
                      AND p.status = 'published'
                ");
                $stmt->execute($slugCandidates);
            }

            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC) ?: [];
            foreach ($slugCandidates as $candidate) {
                foreach ($rows as $row) {
                    if (($row['slug'] ?? '') === $candidate) {
                        $prefix = !empty($row['prefix']) ? '/' . trim((string) $row['prefix'], '/') . '/' : '/';
                        return url($prefix . ltrim((string) $row['slug'], '/'));
                    }
                }
            }
        } catch (\Throwable $e) {
            // Fallback below
        }

        return url(page_url($defaultSlug));
    }
}

if (!function_exists('is_cross_publisher_active')) {
    /**
     * Verifica si el plugin cross-publisher esta activo e instalado.
     * Resultado cacheado en memoria para evitar queries repetidas.
     */
    function is_cross_publisher_active(): bool
    {
        static $result = null;
        if ($result !== null) return $result;
        try {
            $plugin = \Screenart\Musedock\Models\SuperadminPlugin::findBySlug('cross-publisher');
            $result = ($plugin && $plugin->is_active && $plugin->is_installed);
        } catch (\Exception $e) {
            $result = false;
        }
        return $result;
    }
}

if (!function_exists('logo_variant_url')) {
    /**
     * URL de un logo en WebP redimensionado (2× la altura máxima mostrada) en vez del
     * PNG original, que a menudo pesa cientos de KB para verse a 40 px. Si no es una
     * imagen local procesable, devuelve la URL original.
     */
    function logo_variant_url(string $url, int $maxDisplayHeight = 80): string
    {
        if ($url === '') {
            return $url;
        }
        // Logos del Media Manager: su variante WebP de 800 px (nítida en retina)
        $path = (string) parse_url($url, PHP_URL_PATH);
        if (str_starts_with($path, '/media/p/') || str_starts_with($path, '/media/t/')) {
            return media_thumb_url($path, 'medium');
        }
        try {
            return \Screenart\Musedock\Helpers\ImageVariant::forHeight($url, max(30, $maxDisplayHeight))['url'];
        } catch (\Throwable $e) {
            return $url;
        }
    }
}

if (!function_exists('media_srcset')) {
    /**
     * Atributo srcset para imágenes del Media Manager: variantes WebP thumb (420px)
     * y medium (800px), para que el navegador descargue la que necesita según el
     * ancho real en pantalla. Devuelve '' si la URL no es del Media Manager
     * (externas, SVG por defecto...): en ese caso basta con src.
     */
    function media_srcset(string $url): string
    {
        if ($url === '') {
            return '';
        }
        $base = preg_replace('/[?&]size=[a-z]+/i', '', $url);
        // Solo /media/p/ y /media/t/: si falta una variante, el servidor sirve el original.
        // /media/file/ (branding, etc.) puede no tener miniaturas → no se arriesga un 404.
        if (!str_starts_with($base, '/media/p/') && !str_starts_with($base, '/media/t/')) {
            return '';
        }
        $thumb = media_thumb_url($base, 'thumb');
        $medium = media_thumb_url($base, 'medium');
        if ($thumb === $base || $medium === $base) {
            return '';
        }
        return htmlspecialchars($thumb, ENT_QUOTES) . ' 420w, ' . htmlspecialchars($medium, ENT_QUOTES) . ' 800w';
    }
}

if (!function_exists('media_thumb_url')) {
    /**
     * Convierte una URL de imagen del Media Manager a su versión thumbnail.
     * Funciona con URLs /media/p/, /media/t/ y /media/file/.
     * Para URLs externas (http) o de /storage/ devuelve la original sin cambios.
     *
     * @param string $url URL original de la imagen
     * @param string $size Tamaño deseado: 'thumb' (420px) o 'medium' (800px)
     * @return string URL de la variante solicitada
     */
    function media_thumb_url(string $url, string $size = 'thumb'): string
    {
        if (empty($url)) return $url;

        // Solo procesar URLs del Media Manager local
        if (str_starts_with($url, '/media/p/') || str_starts_with($url, '/media/t/')) {
            $separator = str_contains($url, '?') ? '&' : '?';
            return $url . $separator . 'size=' . $size;
        }

        // Para /media/file/ usar las rutas dedicadas /media/thumb/ o /media/medium/
        if (str_starts_with($url, '/media/file/')) {
            $path = substr($url, strlen('/media/file/'));
            if ($size === 'thumb') {
                return '/media/thumb/' . $path;
            }
            if ($size === 'medium') {
                return '/media/medium/' . $path;
            }
        }

        // URLs externas o de /storage/ — devolver sin cambios
        return $url;
    }
}

if (!function_exists('extract_google_fonts_from_content')) {
    /**
     * Scans HTML content for inline font-family styles and returns
     * an array of Google Font names that need to be loaded.
     * Only returns fonts from the curated list (not system fonts).
     */
    function extract_google_fonts_from_content(string $html): array
    {
        if (empty($html)) return [];

        // Curated Google Fonts — must match the TinyMCE selector list
        static $knownGoogleFonts = [
            'Roboto', 'Open Sans', 'Lato', 'Montserrat', 'Raleway',
            'Nunito', 'Inter', 'Work Sans', 'Source Sans 3', 'DM Sans',
            'Poppins', 'Quicksand',
            'Playfair Display', 'Lora', 'Merriweather', 'PT Serif',
            'Libre Baskerville', 'Crimson Text',
            'JetBrains Mono', 'Fira Code', 'Source Code Pro',
            'Oswald', 'Bebas Neue', 'Special Elite',
        ];

        // Extract font-family values from inline styles
        if (!preg_match_all('/font-family:\s*([^;"]+)/i', $html, $matches)) {
            return [];
        }

        $fontsNeeded = [];
        foreach ($matches[1] as $fontStack) {
            // Font stack: "'Montserrat', sans-serif" → extract first name
            $parts = explode(',', $fontStack);
            $fontName = trim($parts[0], " \t\n\r\0\x0B'\"");

            if (in_array($fontName, $knownGoogleFonts, true) && !in_array($fontName, $fontsNeeded, true)) {
                $fontsNeeded[] = $fontName;
            }
        }

        return $fontsNeeded;
    }
}

if (!function_exists('google_fonts_link_for_content')) {
    /**
     * Generates a <link> tag for loading Google Fonts detected in content HTML.
     * Excludes fonts already loaded by the theme (to avoid duplicates).
     */
    function google_fonts_link_for_content(string $html, array $alreadyLoadedFonts = []): string
    {
        $fonts = extract_google_fonts_from_content($html);
        if (empty($fonts)) return '';

        // Font name → Google Fonts URL parameter
        $fontUrlMap = [
            'Roboto' => 'Roboto:wght@400;700', 'Open Sans' => 'Open+Sans:wght@400;700',
            'Lato' => 'Lato:wght@400;700', 'Montserrat' => 'Montserrat:wght@400;700',
            'Raleway' => 'Raleway:wght@400;700', 'Nunito' => 'Nunito:wght@400;700',
            'Inter' => 'Inter:wght@400;700', 'Work Sans' => 'Work+Sans:wght@400;700',
            'Source Sans 3' => 'Source+Sans+3:wght@400;700', 'DM Sans' => 'DM+Sans:wght@400;700',
            'Poppins' => 'Poppins:wght@400;700', 'Quicksand' => 'Quicksand:wght@400;700',
            'Playfair Display' => 'Playfair+Display:wght@400;700', 'Lora' => 'Lora:wght@400;700',
            'Merriweather' => 'Merriweather:wght@400;700', 'PT Serif' => 'PT+Serif:wght@400;700',
            'Libre Baskerville' => 'Libre+Baskerville:wght@400;700', 'Crimson Text' => 'Crimson+Text:wght@400;700',
            'JetBrains Mono' => 'JetBrains+Mono:wght@400;700', 'Fira Code' => 'Fira+Code:wght@400;700',
            'Source Code Pro' => 'Source+Code+Pro:wght@400;700',
            'Oswald' => 'Oswald:wght@400;700', 'Bebas Neue' => 'Bebas+Neue',
            'Special Elite' => 'Special+Elite',
        ];

        $families = [];
        foreach ($fonts as $fontName) {
            // Skip if already loaded by theme options
            if (in_array($fontName, $alreadyLoadedFonts, true)) continue;
            if (isset($fontUrlMap[$fontName])) {
                $families[] = 'family=' . $fontUrlMap[$fontName];
            }
        }

        if (empty($families)) return '';

        return '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?' . implode('&', $families) . '&display=swap">';
    }
}

// ── Ad Rendering ────────────────────────────────────────────────────────
if (!function_exists('render_ad_slot')) {
    /**
     * Render an ad slot. Returns empty string if no ad is configured.
     * Usage in Blade: {!! render_ad_slot('header-below') !!}
     */
    function render_ad_slot(string $slug, array $options = []): string
    {
        return \Screenart\Musedock\Helpers\AdHelper::renderSlot($slug, $options);
    }
}

if (!function_exists('form_time_token')) {
    /**
     * Hora de carga firmada para el antispam de formularios (contacto y newsletter): campo oculto _ft.
     * Carga SpamGuard aunque el módulo custom-forms no esté inicializado en esta petición.
     */
    function form_time_token(): string
    {
        if (!class_exists(\CustomForms\Models\SpamGuard::class, false)) {
            $file = dirname(__DIR__) . '/modules/custom-forms/models/SpamGuard.php';
            if (!is_file($file)) {
                return '';
            }
            require_once $file;
        }

        return \CustomForms\Models\SpamGuard::timeToken();
    }
}

if (!function_exists('turnstile_newsletter_script')) {
    /**
     * Cloudflare Turnstile en los formularios de alta de la newsletter (2026-12-23). Devuelve '' si el dominio no
     * está en storage/turnstile.json. El script de Cloudflare solo se carga cuando alguien empieza a rellenar un
     * formulario de alta; el widget es invisible salvo que Cloudflare dude, y entonces pide una casilla.
     */
    function turnstile_newsletter_script(): string
    {
        $key = \Screenart\Musedock\Services\Turnstile::siteKey();
        if ($key === '') {
            return '';
        }
        $k = json_encode($key);
        return <<<HTML
<script>
(function () {
  var KEY = {$k}, loading = false, ready = false, queue = [];
  var SEL = 'form[action$="/newsletter/subscribe"]';
  function load(cb) {
    if (ready) { cb(); return; }
    queue.push(cb);
    if (loading) return;
    loading = true;
    window.__mdTsReady = function () { ready = true; queue.splice(0).forEach(function (f) { f(); }); };
    var s = document.createElement('script');
    s.src = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit&onload=__mdTsReady';
    s.async = true; s.defer = true;
    document.head.appendChild(s);
  }
  function mount(f) {
    if (!f || f.__mdTs) return;
    f.__mdTs = { token: '', waiting: false };
    load(function () {
      var box = document.createElement('div');
      box.className = 'md-turnstile';
      box.style.margin = '.5rem 0 0';
      f.appendChild(box);
      window.turnstile.render(box, {
        sitekey: KEY,
        appearance: 'interaction-only',
        callback: function (t) {
          f.__mdTs.token = t;
          if (f.__mdTs.waiting) { f.__mdTs.waiting = false; if (f.requestSubmit) f.requestSubmit(); else f.submit(); }
        },
        'expired-callback': function () { f.__mdTs.token = ''; },
        'error-callback': function () { f.__mdTs.token = ''; }
      });
    });
  }
  function formOf(el) { return el && el.closest ? el.closest(SEL) : null; }
  document.addEventListener('focusin', function (ev) { mount(formOf(ev.target)); }, true);
  document.addEventListener('input', function (ev) { mount(formOf(ev.target)); }, true);
  document.addEventListener('submit', function (ev) {
    var f = ev.target;
    if (!f || !f.matches || !f.matches(SEL)) return;
    mount(f);
    if (f.__mdTs && !f.__mdTs.token) {
      ev.preventDefault();
      ev.stopImmediatePropagation();
      f.__mdTs.waiting = true;
    }
  }, true);
})();
</script>
HTML;
    }
}
