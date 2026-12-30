<?php
namespace Screenart\Musedock\Security;

use Screenart\Musedock\Database;

class SessionSecurity
{
    private static array $authenticationCache = [];

    public static function clearAuthenticationCache(): void { self::$authenticationCache = []; }

    const TIMEOUT = 1800; // 30 minutos (solo para sesiones normales)
    const TIMEOUT_PERSISTENT = 86400; // 24 horas (para sesiones "recordarme")
    const PERSISTENT_DAYS = 30;
    
    /**
     * Obtiene la conexión a la base de datos
     *
     * @return \PDO
     */
    private static function getDatabase()
    {
        return Database::connect();
    }

    /**
     * Detecta si el driver de base de datos es PostgreSQL
     *
     * @return bool
     */
    private static function isPostgreSQL(): bool
    {
        try {
            $db = self::getDatabase();
            return $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql';
        } catch (\Exception $e) {
            return false;
        }
    }

    /** Open the session securely before tenant resolution, without authenticating an account. */
    public static function openSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        if (defined('MUSEDOCK_STATELESS_REQUEST') && MUSEDOCK_STATELESS_REQUEST) {
            session_start();
            return;
        }
        $config = require __DIR__ . '/../../config/config.php';
        $security = $config['security'] ?? [];
        ini_set('session.gc_maxlifetime', self::TIMEOUT_PERSISTENT);
        ini_set('session.cookie_httponly', $security['session_httponly'] ?? 1);
        ini_set('session.cookie_secure', $security['session_secure'] ?? 1);
        ini_set('session.cookie_samesite', $security['session_samesite'] ?? 'Lax');
        ini_set('session.use_strict_mode', 1);
        ini_set('session.use_only_cookies', 1);
        ini_set('session.use_trans_sid', 0);
        ini_set('session.sid_length', 48);
        ini_set('session.sid_bits_per_character', 6);
        session_set_cookie_params([
            'lifetime' => $security['session_lifetime'] ?? 7200,
            'path' => '/',
            'domain' => '',
            'secure' => $security['session_secure'] ?? true,
            'httponly' => $security['session_httponly'] ?? true,
            'samesite' => $security['session_samesite'] ?? 'Lax',
        ]);
        session_start();
    }

    /**
     * Inicia o recupera la sesión y verifica la inactividad
     */
    public static function startSession()
    {
        static $sessionStarted = false;

        // Peticiones sin estado (MCP / OAuth máquina-a-máquina): sesión solo en memoria,
        // sin parámetros de cookie (ver MUSEDOCK_STATELESS_REQUEST en public/index.php)
        if (defined('MUSEDOCK_STATELESS_REQUEST') && MUSEDOCK_STATELESS_REQUEST) {
            if (session_status() !== PHP_SESSION_ACTIVE) {
                session_start();
            }
            return;
        }

        $firstCheck = !$sessionStarted;
        self::openSession();
        $sessionStarted = true;
        if ($firstCheck) {
            if (!isset($_SESSION['created'])) {
                $_SESSION['created'] = time();
            } elseif (time() - $_SESSION['created'] > 1800) {
                self::regenerate();
                $_SESSION['created'] = time();
            }
        }

        // Sesión identificada: nunca cachear la respuesta (ni el navegador ni la caché
        // HTML). En páginas públicas PHP ya no manda su «no-store» automático (ver
        // session_cache_limiter en public/index.php), así que se envía aquí.
        if (!headers_sent() && (isset($_SESSION['admin']) || isset($_SESSION['super_admin']) || isset($_SESSION['user']) || isset($_SESSION['customer']))) {
            header('Cache-Control: no-store, no-cache, must-revalidate, private');
            header('Pragma: no-cache');
        }

        // Expiración por inactividad
        // Usar timeout extendido si la sesión es persistente (remember me)
        $isPersistent = isset($_SESSION['persistent']) && $_SESSION['persistent'] === true;
        $timeout = $isPersistent ? self::TIMEOUT_PERSISTENT : self::TIMEOUT;

        if (isset($_SESSION['last_active']) && time() - $_SESSION['last_active'] > $timeout) {
            // Si la sesión expiró, intentar restaurar desde token "remember me" antes de destruir
            if (isset($_COOKIE['remember_token'])) {
                error_log("SessionSecurity - Sesión expirada, intentando restaurar desde token remember me");

                // NO destruir la sesión completamente, solo limpiar datos de usuario
                // Esto preserva el ID de sesión y el token CSRF
                $csrfToken = $_SESSION['_csrf_token'] ?? null;
                $created = $_SESSION['created'] ?? null;

                unset($_SESSION['super_admin']);
                unset($_SESSION['admin']);
                unset($_SESSION['user']);
                unset($_SESSION['customer']);
                unset($_SESSION['persistent']);
                unset($_SESSION['last_active']);

                // Intentar restaurar (pasar true para no llamar startSession() de nuevo)
                if (self::checkRemembered(true)) {
                    error_log("SessionSecurity - Sesión restaurada exitosamente desde token");
                    $_SESSION['last_active'] = time();

                    // Restaurar CSRF token si existía
                    if ($csrfToken) {
                        $_SESSION['_csrf_token'] = $csrfToken;
                    }
                    if ($created) {
                        $_SESSION['created'] = $created;
                    }
                    return;
                }

                error_log("SessionSecurity - No se pudo restaurar sesión desde token, destruyendo completamente");
                self::destroy();
            } else {
                self::destroy();
            }
            return;
        }

        $_SESSION['last_active'] = time();
		
		
        // Prueba directa para registrar actividad
        if (isset($_SESSION['super_admin'])) {
            try {
                $db = self::getDatabase();
                $superAdminId = (int)$_SESSION['super_admin']['id'];
                $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
                $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';

                if (self::isPostgreSQL()) {
                    $stmt = $db->prepare("
                        INSERT INTO super_admin_activity
                        (super_admin_id, last_active, ip, user_agent)
                        VALUES (:id, NOW(), :ip, :user_agent)
                        ON CONFLICT (super_admin_id) DO UPDATE SET
                            last_active = NOW(),
                            ip = EXCLUDED.ip,
                            user_agent = EXCLUDED.user_agent
                    ");
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO super_admin_activity
                        (super_admin_id, last_active, ip, user_agent)
                        VALUES (:id, NOW(), :ip, :user_agent)
                        ON DUPLICATE KEY UPDATE
                            last_active = NOW(),
                            ip = VALUES(ip),
                            user_agent = VALUES(user_agent)
                    ");
                }

                $stmt->execute([
                    'id' => $superAdminId,
                    'ip' => $ip,
                    'user_agent' => $userAgent
                ]);

                error_log("Actividad de super_admin {$superAdminId} registrada directamente");
            } catch (\Exception $e) {
                error_log("Error al registrar actividad directamente: " . $e->getMessage());
            }
        }
        
        // Actualizar registro de actividad solo la primera vez que se llama a startSession()
        if ($firstCheck) {
            self::updateUserActivity();
        }
    }

    /**
     * Obtiene información del usuario autenticado actualmente
     * 
     * @return array|null Datos del usuario o null si no está autenticado
     */
    public static function getAuthenticatedUser(): ?array
    {
        foreach (['super_admin' => 'super_admins', 'admin' => 'admins', 'user' => 'users'] as $type => $table) {
            if (!isset($_SESSION[$type])) continue;
            $session = $_SESSION[$type];
            if (!is_array($session) || empty($session['id'])) {
                unset($_SESSION[$type]);
                return null;
            }
            $tenant = $session['tenant_id'] ?? null;
            $currentTenant = $GLOBALS['tenant']['id'] ?? null;
            if ($type !== 'super_admin' && (int)($tenant ?? 0) !== (int)($currentTenant ?? 0)) {
                unset($_SESSION[$type]);
                return null;
            }
            $key = $type . ':' . (string)$currentTenant . ':' . json_encode($session);
            if (array_key_exists($key, self::$authenticationCache)) {
                if (self::$authenticationCache[$key] === null) unset($_SESSION[$type]);
                return self::$authenticationCache[$key];
            }
            $sql = 'SELECT * FROM ' . $table . ' WHERE id=?';
            $params = [(int)$session['id']];
            if ($type !== 'super_admin') {
                $sql .= $tenant === null ? ' AND tenant_id IS NULL' : ' AND tenant_id=?';
                if ($tenant !== null) $params[] = (int)$tenant;
            }
            $q = self::getDatabase()->prepare($sql);
            $q->execute($params);
            $row = $q->fetch(\PDO::FETCH_ASSOC);
            if (!$row
                || ($type === 'super_admin' && !empty($row['two_factor_enabled']) && empty($session['two_factor_verified']))
                || (int)($row['auth_version'] ?? 0) !== (int)($session['auth_version'] ?? 0)
                || ($type === 'admin' && !\Screenart\Musedock\Services\Panel\PanelAccounts::active($row))
                || (isset($session['email'], $row['email']) && strcasecmp($session['email'], $row['email']) !== 0)
                || (isset($session['credential_stamp']) && !hash_equals($session['credential_stamp'], hash('sha256', (string)($row['password'] ?? ''))))) {
                unset($_SESSION[$type]);
                return self::$authenticationCache[$key] = null;
            }
            return self::$authenticationCache[$key] = [
                'id' => (int)$row['id'],
                'tenant_id' => $type === 'super_admin' ? null : $tenant,
                'type' => $type,
                'role' => $row['role'] ?? ($type === 'super_admin' ? 'superadmin' : $type),
                'name' => $row['name'] ?? $session['name'] ?? null,
                'email' => $row['email'] ?? $session['email'] ?? null,
                'avatar' => $row['avatar'] ?? $session['avatar'] ?? null,
            ];
        }
        return null;
    }

    /**
     * Actualiza el registro de actividad del usuario en la base de datos
     * Utiliza tablas específicas según el tipo de usuario
     * Compatible con MySQL y PostgreSQL
     */
    private static function updateUserActivity()
    {
        // Verificar si hay un usuario autenticado
        if (!isset($_SESSION['super_admin']) && !isset($_SESSION['admin']) && !isset($_SESSION['user'])) {
            return;
        }

        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
        $db = self::getDatabase();
        $isPgsql = self::isPostgreSQL();

        try {
            // Super Admin
            if (isset($_SESSION['super_admin'])) {
                $superAdminId = (int)$_SESSION['super_admin']['id'];

                if ($isPgsql) {
                    $stmt = $db->prepare("
                        INSERT INTO super_admin_activity
                        (super_admin_id, last_active, ip, user_agent)
                        VALUES (:id, NOW(), :ip, :user_agent)
                        ON CONFLICT (super_admin_id) DO UPDATE SET
                            last_active = NOW(),
                            ip = EXCLUDED.ip,
                            user_agent = EXCLUDED.user_agent
                    ");
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO super_admin_activity
                        (super_admin_id, last_active, ip, user_agent)
                        VALUES (:id, NOW(), :ip, :user_agent)
                        ON DUPLICATE KEY UPDATE
                            last_active = NOW(),
                            ip = VALUES(ip),
                            user_agent = VALUES(user_agent)
                    ");
                }

                $stmt->execute([
                    'id' => $superAdminId,
                    'ip' => $ip,
                    'user_agent' => $userAgent
                ]);

                error_log("SessionSecurity - Actividad actualizada para super_admin {$superAdminId}");
            }

            // Admin
            elseif (isset($_SESSION['admin'])) {
                $adminId = (int)$_SESSION['admin']['id'];
                $tenantId = $_SESSION['admin']['tenant_id'] ?? null;

                if ($isPgsql) {
                    $stmt = $db->prepare("
                        INSERT INTO admin_activity
                        (admin_id, tenant_id, last_active, ip, user_agent)
                        VALUES (:id, :tenant_id, NOW(), :ip, :user_agent)
                        ON CONFLICT (admin_id) DO UPDATE SET
                            last_active = NOW(),
                            tenant_id = EXCLUDED.tenant_id,
                            ip = EXCLUDED.ip,
                            user_agent = EXCLUDED.user_agent
                    ");
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO admin_activity
                        (admin_id, tenant_id, last_active, ip, user_agent)
                        VALUES (:id, :tenant_id, NOW(), :ip, :user_agent)
                        ON DUPLICATE KEY UPDATE
                            last_active = NOW(),
                            tenant_id = VALUES(tenant_id),
                            ip = VALUES(ip),
                            user_agent = VALUES(user_agent)
                    ");
                }

                $stmt->execute([
                    'id' => $adminId,
                    'tenant_id' => $tenantId,
                    'ip' => $ip,
                    'user_agent' => $userAgent
                ]);

                error_log("SessionSecurity - Actividad actualizada para admin {$adminId}");
            }

            // Usuario normal
            elseif (isset($_SESSION['user'])) {
                $userId = (int)$_SESSION['user']['id'];
                $tenantId = $_SESSION['user']['tenant_id'] ?? null;

                if ($isPgsql) {
                    $stmt = $db->prepare("
                        INSERT INTO user_activity
                        (user_id, tenant_id, last_active, ip, user_agent)
                        VALUES (:id, :tenant_id, NOW(), :ip, :user_agent)
                        ON CONFLICT (user_id) DO UPDATE SET
                            last_active = NOW(),
                            tenant_id = EXCLUDED.tenant_id,
                            ip = EXCLUDED.ip,
                            user_agent = EXCLUDED.user_agent
                    ");
                } else {
                    $stmt = $db->prepare("
                        INSERT INTO user_activity
                        (user_id, tenant_id, last_active, ip, user_agent)
                        VALUES (:id, :tenant_id, NOW(), :ip, :user_agent)
                        ON DUPLICATE KEY UPDATE
                            last_active = NOW(),
                            tenant_id = VALUES(tenant_id),
                            ip = VALUES(ip),
                            user_agent = VALUES(user_agent)
                    ");
                }

                $stmt->execute([
                    'id' => $userId,
                    'tenant_id' => $tenantId,
                    'ip' => $ip,
                    'user_agent' => $userAgent
                ]);

                error_log("SessionSecurity - Actividad actualizada para user {$userId}");
            }
        } catch (\Exception $e) {
            $userType = isset($_SESSION['super_admin']) ? 'super_admin' :
                       (isset($_SESSION['admin']) ? 'admin' :
                       (isset($_SESSION['user']) ? 'user' : 'unknown'));
            $userId = isset($_SESSION['super_admin']) ? $_SESSION['super_admin']['id'] :
                    (isset($_SESSION['admin']) ? $_SESSION['admin']['id'] :
                    (isset($_SESSION['user']) ? $_SESSION['user']['id'] : 0));

            error_log("Error al actualizar actividad de {$userType} {$userId}: " . $e->getMessage());
        }
    }
    /**
     * Regenera el ID de sesión, manteniendo los datos
     */
    public static function regenerate()
    {
        self::clearAuthenticationCache();
        $oldSessionId = session_id();
        session_regenerate_id(true);
        $newSessionId = session_id();
        
        // Auditoría 2026-10-05: no escribir ids de sesión en los registros
        error_log("SessionSecurity - Sesión regenerada");
    }

    /**
     * Destruye la sesión actual y elimina cookies relacionadas
     */
    public static function destroy()
    {
        // Obtener información del usuario antes de limpiar la sesión
        $user = null;
        foreach (['super_admin', 'admin', 'user'] as $type) {
            if (isset($_SESSION[$type])) { $user = ['type' => $type]; break; }
        }
        self::clearAuthenticationCache();
        
        // Eliminar el token remember me de la base de datos si existe
        if ($user && isset($_COOKIE['remember_token'])) {
            try {
                $token = $_COOKIE['remember_token'];
                $tokenHash = is_string($token) ? hash('sha256', $token) : '';
                $db = self::getDatabase();
                
                switch ($user['type']) {
                    case 'super_admin':
                        $sql = "DELETE FROM super_admin_session_tokens WHERE token = :token";
                        break;
                    case 'admin':
                        $sql = "DELETE FROM admin_session_tokens WHERE token = :token";
                        break;
                    case 'user':
                        $sql = "DELETE FROM user_session_tokens WHERE token = :token";
                        break;
                    default:
                        $sql = null;
                }
                
                if ($sql) {
                    $stmt = $db->prepare($sql);
                    $stmt->execute(['token' => $tokenHash]);
                    
                    $rowsAffected = $stmt->rowCount();
                    error_log("Token remember eliminado para {$user['type']}: " . ($rowsAffected > 0 ? 'Sí' : 'No'));
                }
            } catch (\Exception $e) {
                error_log("Error al eliminar token de la base de datos: " . $e->getMessage());
            }
        }
        
        $_SESSION = [];

        if (ini_get("session.use_cookies")) {
            setcookie(session_name(), '', time() - 3600, "/");
        }

        setcookie('remember_token', '', time() - 3600, '/', '', true, true);
        session_destroy();
        
        error_log("SessionSecurity - Sesión destruida");
    }

    /**
     * Crea un token "recordarme" para un super_admin
     *
     * @param int $userId ID del super_admin
     * @return bool
     */
    public static function rememberSuperAdmin($userId)
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);

        try {
            $db = self::getDatabase();
            $isPgsql = self::isPostgreSQL();

            // Eliminar tokens antiguos primero
            self::pruneRememberTokens($db, 'super_admin_session_tokens', 'super_admin_id', (int)$userId);

            // Crear nuevo token - sintaxis diferente para MySQL vs PostgreSQL
            if ($isPgsql) {
                $days = self::PERSISTENT_DAYS;
                $stmt = $db->prepare("
                    INSERT INTO super_admin_session_tokens
                    (super_admin_id, token, ip, user_agent, persistent, created_at, expires_at, last_used_at)
                    VALUES
                    (:id, :token, :ip, :agent, 1, NOW(), NOW() + INTERVAL '{$days} days', NOW())
                ");
                $stmt->execute([
                    'id' => $userId,
                    'token' => $hash,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                ]);
            } else {
                $stmt = $db->prepare("
                    INSERT INTO super_admin_session_tokens
                    (super_admin_id, token, ip, user_agent, persistent, created_at, expires_at, last_used_at)
                    VALUES
                    (:id, :token, :ip, :agent, 1, NOW(), DATE_ADD(NOW(), INTERVAL :days DAY), NOW())
                ");
                $stmt->execute([
                    'id' => $userId,
                    'token' => $hash,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                    'days' => self::PERSISTENT_DAYS
                ]);
            }

            setcookie(
                'remember_token',
                $token,
                [
                    'expires' => time() + (86400 * self::PERSISTENT_DAYS),
                    'path' => '/',
                    'secure' => true,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]
            );

            error_log("Token remember creado para super_admin {$userId}");
            return true;
        } catch (\Exception $e) {
            error_log("Error al crear token remember para super_admin: " . $e->getMessage());
            return false;
        }
    }
    
    /** Máximo de navegadores/equipos «recordados» a la vez por cuenta. */
    const MAX_REMEMBER_TOKENS = 10;

    /**
     * Antes de crear un token «recordarme» nuevo: borra los caducados y deja solo los más
     * recientes (así entrar desde otro navegador no cierra la sesión recordada de los demás).
     */
    private static function pruneRememberTokens($db, string $table, string $fk, int $id): void
    {
        $keep = self::MAX_REMEMBER_TOKENS - 1;
        $db->prepare("DELETE FROM {$table} WHERE {$fk} = ? AND expires_at < NOW()")->execute([$id]);
        $db->prepare(
            "DELETE FROM {$table} WHERE {$fk} = ? AND id NOT IN (
                SELECT id FROM (SELECT id FROM {$table} WHERE {$fk} = ? ORDER BY created_at DESC, id DESC LIMIT {$keep}) keepers
            )"
        )->execute([$id, $id]);
    }

    /**
     * Crea un token "recordarme" para un admin
     *
     * @param int $userId ID del admin
     * @return bool
     */
    public static function rememberAdmin($userId)
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);

        try {
            $db = self::getDatabase();
            $isPgsql = self::isPostgreSQL();

            // Eliminar tokens antiguos primero
            self::pruneRememberTokens($db, 'admin_session_tokens', 'admin_id', (int)$userId);

            // Crear nuevo token - sintaxis diferente para MySQL vs PostgreSQL
            if ($isPgsql) {
                $days = self::PERSISTENT_DAYS;
                $stmt = $db->prepare("
                    INSERT INTO admin_session_tokens
                    (admin_id, token, ip, user_agent, persistent, created_at, expires_at, last_used_at)
                    VALUES
                    (:id, :token, :ip, :agent, 1, NOW(), NOW() + INTERVAL '{$days} days', NOW())
                ");
                $stmt->execute([
                    'id' => $userId,
                    'token' => $hash,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                ]);
            } else {
                $stmt = $db->prepare("
                    INSERT INTO admin_session_tokens
                    (admin_id, token, ip, user_agent, persistent, created_at, expires_at, last_used_at)
                    VALUES
                    (:id, :token, :ip, :agent, 1, NOW(), DATE_ADD(NOW(), INTERVAL :days DAY), NOW())
                ");
                $stmt->execute([
                    'id' => $userId,
                    'token' => $hash,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                    'days' => self::PERSISTENT_DAYS
                ]);
            }

            setcookie(
                'remember_token',
                $token,
                [
                    'expires' => time() + (86400 * self::PERSISTENT_DAYS),
                    'path' => '/',
                    'secure' => true,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]
            );

            error_log("Token remember creado para admin {$userId}");
            return true;
        } catch (\Exception $e) {
            error_log("Error al crear token remember para admin: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Crea un token "recordarme" para un usuario normal
     *
     * @param int $userId ID del usuario
     * @return bool
     */
    public static function rememberUser($userId)
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);

        try {
            $db = self::getDatabase();
            $isPgsql = self::isPostgreSQL();

            // Eliminar tokens antiguos primero
            self::pruneRememberTokens($db, 'user_session_tokens', 'user_id', (int)$userId);

            // Crear nuevo token - sintaxis diferente para MySQL vs PostgreSQL
            if ($isPgsql) {
                $days = self::PERSISTENT_DAYS;
                $stmt = $db->prepare("
                    INSERT INTO user_session_tokens
                    (user_id, token, ip, user_agent, persistent, created_at, expires_at, last_used_at)
                    VALUES
                    (:id, :token, :ip, :agent, 1, NOW(), NOW() + INTERVAL '{$days} days', NOW())
                ");
                $stmt->execute([
                    'id' => $userId,
                    'token' => $hash,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                ]);
            } else {
                $stmt = $db->prepare("
                    INSERT INTO user_session_tokens
                    (user_id, token, ip, user_agent, persistent, created_at, expires_at, last_used_at)
                    VALUES
                    (:id, :token, :ip, :agent, 1, NOW(), DATE_ADD(NOW(), INTERVAL :days DAY), NOW())
                ");
                $stmt->execute([
                    'id' => $userId,
                    'token' => $hash,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                    'days' => self::PERSISTENT_DAYS
                ]);
            }

            setcookie(
                'remember_token',
                $token,
                [
                    'expires' => time() + (86400 * self::PERSISTENT_DAYS),
                    'path' => '/',
                    'secure' => true,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]
            );

            error_log("Token remember creado para user {$userId}");
            return true;
        } catch (\Exception $e) {
            error_log("Error al crear token remember para user: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Método general para crear un token "recordarme" basado en el tipo de usuario
     * 
     * @param int $userId ID del usuario
     * @param string $userType Tipo de usuario
     * @return bool
     */
    public static function rememberMe($userId, $userType)
    {
        switch ($userType) {
            case 'super_admin':
                return self::rememberSuperAdmin($userId);
            case 'admin':
                return self::rememberAdmin($userId);
            case 'user':
                return self::rememberUser($userId);
            case 'customer':
                return self::rememberCustomer($userId);
            default:
                error_log("Tipo de usuario no válido para remember: {$userType}");
                return false;
        }
    }

    /**
     * Auditoría 2026-10-05: borra los tokens "recordarme" de las cuentas que cumplan $where
     * (se llama tras cambiar o restablecer la contraseña, para cerrar sesiones robadas).
     * $where es siempre una condición fija del código; los valores van en $params.
     */
    public static function forgetRememberTokens(string $kind, string $where, array $params): void
    {
        $map = [
            'super_admin' => ['super_admin_session_tokens', 'super_admin_id', 'super_admins'],
            'admin'       => ['admin_session_tokens', 'admin_id', 'admins'],
            'user'        => ['user_session_tokens', 'user_id', 'users'],
            'customer'    => ['customer_session_tokens', 'customer_id', 'customers'],
        ];
        if (!isset($map[$kind])) {
            return;
        }
        [$tokens, $fk, $owner] = $map[$kind];
        try {
            \Screenart\Musedock\Database::connect()
                ->prepare("DELETE FROM {$tokens} WHERE {$fk} IN (SELECT id FROM {$owner} WHERE {$where})")
                ->execute(array_values($params));
        } catch (\Throwable $e) {
            error_log('forgetRememberTokens: ' . $e->getMessage());
        }
    }

    /**
     * Verifica si hay un token "recordarme" válido y restaura la sesión para cualquier tipo de usuario
     *
     * @param bool $skipSessionStart Si es true, no llama a startSession() (usado internamente)
     * @return bool
     */
    public static function checkRemembered($skipSessionStart = false)
    {
        if (!isset($_COOKIE['remember_token'])) {
            return false;
        }
        
        $token = $_COOKIE['remember_token'];
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/D', $token)) return false;
        $tokenHash = hash('sha256', $token);
        $db = self::getDatabase();
        
        try {
            // 1. Verificar si es un super_admin
            $stmt = $db->prepare("
                SELECT st.*, sa.* 
                FROM super_admin_session_tokens st
                JOIN super_admins sa ON st.super_admin_id = sa.id
                WHERE st.token = :token 
                AND st.expires_at > NOW()
            ");
            
            $stmt->execute(['token' => $tokenHash]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($result) {
                if (!empty($result['two_factor_enabled'])) return false;
                // Es un super_admin
                if (!$skipSessionStart) {
                    self::startSession();
                }
                self::regenerate();

                $_SESSION['super_admin'] = [
                    'id' => $result['super_admin_id'],
                    'email' => $result['email'],
                    'auth_version' => (int)($result['auth_version']??0),
                    'credential_stamp' => hash('sha256', (string)($result['password'] ?? '')),
                    'name' => $result['name'] ?? 'Super Admin',
                    'role' => $result['role'] ?? 'superadmin',
                    'avatar' => $result['avatar'] ?? null
                ];

                // Marcar sesión como persistente
                $_SESSION['persistent'] = true;

                // Actualizar la fecha de último uso del token
                $db->prepare("
                    UPDATE super_admin_session_tokens 
                    SET last_used_at = NOW()
                    WHERE token = :token
                ")->execute(['token' => $tokenHash]);
                
                // Refrescar token si está próximo a expirar
                self::refreshSuperAdminToken($result['super_admin_id']);
                
                error_log("Sesión restaurada desde token para super_admin: {$result['super_admin_id']}");
                return true;
            }
            
            // 2. Verificar si es un admin
            $stmt = $db->prepare("
                SELECT st.*, a.* 
                FROM admin_session_tokens st
                JOIN admins a ON st.admin_id = a.id
                WHERE st.token = :token 
                AND st.expires_at > NOW()
            ");
            
            $stmt->execute(['token' => $tokenHash]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($result) {
                // Auditoría 2026-10-05: el token "recordarme" solo vale en el tenant de su dueño
                $currentTenantId = function_exists('tenant_id') ? (int) (tenant_id() ?? 0) : 0;
                if ((int) ($result['tenant_id'] ?? 0) !== $currentTenantId) {
                    return false;
                }

                if (!\Screenart\Musedock\Services\Panel\PanelAccounts::active($result)) return false;

                // Es un admin
                if (!$skipSessionStart) {
                    self::startSession();
                }
                self::regenerate();

                $_SESSION['admin'] = [
                    'id' => $result['admin_id'],
                    'email' => $result['email'],
                    'auth_version' => (int)($result['auth_version']??0),
                    'credential_stamp' => hash('sha256', (string)($result['password'] ?? '')),
                    'name' => $result['name'] ?? 'Admin',
                    'tenant_id' => $result['tenant_id'],
                    'role' => 'admin',
                    'avatar' => $result['avatar'] ?? null
                ];

                // Marcar sesión como persistente
                $_SESSION['persistent'] = true;

                // Actualizar la fecha de último uso del token
                $db->prepare("
                    UPDATE admin_session_tokens 
                    SET last_used_at = NOW()
                    WHERE token = :token
                ")->execute(['token' => $tokenHash]);
                
                // Refrescar token si está próximo a expirar
                self::refreshAdminToken($result['admin_id']);
                
                error_log("Sesión restaurada desde token para admin: {$result['admin_id']}");
                return true;
            }
            
            // 3. Verificar si es un usuario normal
            $stmt = $db->prepare("
                SELECT st.*, u.* 
                FROM user_session_tokens st
                JOIN users u ON st.user_id = u.id
                WHERE st.token = :token 
                AND st.expires_at > NOW()
            ");
            
            $stmt->execute(['token' => $tokenHash]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            
            if ($result) {
                // Auditoría 2026-10-05: el token "recordarme" solo vale en el tenant de su dueño
                $currentTenantId = function_exists('tenant_id') ? (int) (tenant_id() ?? 0) : 0;
                if ((int) ($result['tenant_id'] ?? 0) !== $currentTenantId) {
                    return false;
                }

                // Es un usuario normal
                if (!$skipSessionStart) {
                    self::startSession();
                }
                self::regenerate();

                $_SESSION['user'] = [
                    'id' => $result['user_id'],
                    'email' => $result['email'],
                    'auth_version' => (int)($result['auth_version']??0),
                    'credential_stamp' => hash('sha256', (string)($result['password'] ?? '')),
                    'name' => $result['name'] ?? 'Usuario',
                    'tenant_id' => $result['tenant_id'],
                    'avatar' => $result['avatar'] ?? null
                ];

                // Marcar sesión como persistente
                $_SESSION['persistent'] = true;

                // Actualizar la fecha de último uso del token
                $db->prepare("
                    UPDATE user_session_tokens 
                    SET last_used_at = NOW()
                    WHERE token = :token
                ")->execute(['token' => $tokenHash]);
                
                // Refrescar token si está próximo a expirar
                self::refreshUserToken($result['user_id']);
                
                error_log("Sesión restaurada desde token para user: {$result['user_id']}");
                return true;
            }
            
            // 4. Verificar si es un customer
            $stmt = $db->prepare("
                SELECT st.*, c.*
                FROM customer_session_tokens st
                JOIN customers c ON st.customer_id = c.id
                WHERE st.token = :token
                AND st.expires_at > NOW()
            ");

            $stmt->execute(['token' => $tokenHash]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($result) {
                // Es un customer
                if (!$skipSessionStart) {
                    self::startSession();
                }
                self::regenerate();

                $_SESSION['customer'] = [
                    'id' => $result['customer_id'],
                    'email' => $result['email'],
                    'auth_version' => (int)($result['auth_version']??0),
                    'credential_stamp' => hash('sha256', (string)($result['password'] ?? '')),
                    'name' => $result['name'] ?? 'Customer',
                    'company' => $result['company'] ?? null,
                    'status' => $result['status']
                ];

                // Marcar sesión como persistente
                $_SESSION['persistent'] = true;

                // Actualizar la fecha de último uso del token
                $db->prepare("
                    UPDATE customer_session_tokens
                    SET last_used_at = NOW()
                    WHERE token = :token
                ")->execute(['token' => $tokenHash]);

                // Refrescar token si está próximo a expirar
                self::refreshCustomerToken($result['customer_id']);

                error_log("Sesión restaurada desde token para customer: {$result['customer_id']}");
                return true;
            }

            // Si llegamos aquí, el token no es válido para ningún tipo de usuario
            error_log("Token remember no válido para ningún tipo de usuario");
            return false;

        } catch (\Exception $e) {
            error_log("Error al verificar token remember: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Refresca el token de super_admin si está próximo a expirar
     *
     * @param int $userId ID del super_admin
     */
    private static function refreshSuperAdminToken($userId)
    {
        try {
            $db = self::getDatabase();
            $days = self::PERSISTENT_DAYS;

            if (self::isPostgreSQL()) {
                $stmt = $db->prepare("
                    UPDATE super_admin_session_tokens
                    SET expires_at = NOW() + INTERVAL '{$days} days'
                    WHERE super_admin_id = :id
                    AND expires_at < NOW() + INTERVAL '7 days'
                ");
                $stmt->execute(['id' => $userId]);
            } else {
                $stmt = $db->prepare("
                    UPDATE super_admin_session_tokens
                    SET expires_at = DATE_ADD(NOW(), INTERVAL :days DAY)
                    WHERE super_admin_id = :id
                    AND expires_at < DATE_ADD(NOW(), INTERVAL 7 DAY)
                ");
                $stmt->execute([
                    'id' => $userId,
                    'days' => $days
                ]);
            }

            if ($stmt->rowCount() > 0) {
                error_log("Token remember refrescado para super_admin {$userId}");
            }
        } catch (\Exception $e) {
            error_log("Error al refrescar token remember de super_admin: " . $e->getMessage());
        }
    }

    /**
     * Refresca el token de admin si está próximo a expirar
     *
     * @param int $userId ID del admin
     */
    private static function refreshAdminToken($userId)
    {
        try {
            $db = self::getDatabase();
            $days = self::PERSISTENT_DAYS;

            if (self::isPostgreSQL()) {
                $stmt = $db->prepare("
                    UPDATE admin_session_tokens
                    SET expires_at = NOW() + INTERVAL '{$days} days'
                    WHERE admin_id = :id
                    AND expires_at < NOW() + INTERVAL '7 days'
                ");
                $stmt->execute(['id' => $userId]);
            } else {
                $stmt = $db->prepare("
                    UPDATE admin_session_tokens
                    SET expires_at = DATE_ADD(NOW(), INTERVAL :days DAY)
                    WHERE admin_id = :id
                    AND expires_at < DATE_ADD(NOW(), INTERVAL 7 DAY)
                ");
                $stmt->execute([
                    'id' => $userId,
                    'days' => $days
                ]);
            }

            if ($stmt->rowCount() > 0) {
                error_log("Token remember refrescado para admin {$userId}");
            }
        } catch (\Exception $e) {
            error_log("Error al refrescar token remember de admin: " . $e->getMessage());
        }
    }

    /**
     * Refresca el token de usuario si está próximo a expirar
     *
     * @param int $userId ID del usuario
     */
    private static function refreshUserToken($userId)
    {
        try {
            $db = self::getDatabase();
            $days = self::PERSISTENT_DAYS;

            if (self::isPostgreSQL()) {
                $stmt = $db->prepare("
                    UPDATE user_session_tokens
                    SET expires_at = NOW() + INTERVAL '{$days} days'
                    WHERE user_id = :id
                    AND expires_at < NOW() + INTERVAL '7 days'
                ");
                $stmt->execute(['id' => $userId]);
            } else {
                $stmt = $db->prepare("
                    UPDATE user_session_tokens
                    SET expires_at = DATE_ADD(NOW(), INTERVAL :days DAY)
                    WHERE user_id = :id
                    AND expires_at < DATE_ADD(NOW(), INTERVAL 7 DAY)
                ");
                $stmt->execute([
                    'id' => $userId,
                    'days' => $days
                ]);
            }

            if ($stmt->rowCount() > 0) {
                error_log("Token remember refrescado para user {$userId}");
            }
        } catch (\Exception $e) {
            error_log("Error al refrescar token remember de user: " . $e->getMessage());
        }
    }

    /**
     * Crea un token "recordarme" para un customer
     *
     * @param int $userId ID del customer
     * @return bool
     */
    public static function rememberCustomer($userId)
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);

        try {
            $db = self::getDatabase();
            $isPgsql = self::isPostgreSQL();

            // Eliminar tokens antiguos primero
            self::pruneRememberTokens($db, 'customer_session_tokens', 'customer_id', (int)$userId);

            // Crear nuevo token - sintaxis diferente para MySQL vs PostgreSQL
            if ($isPgsql) {
                $days = self::PERSISTENT_DAYS;
                $stmt = $db->prepare("
                    INSERT INTO customer_session_tokens
                    (customer_id, token, ip, user_agent, persistent, created_at, expires_at, last_used_at)
                    VALUES
                    (:id, :token, :ip, :agent, TRUE, NOW(), NOW() + INTERVAL '{$days} days', NOW())
                ");
                $stmt->execute([
                    'id' => $userId,
                    'token' => $hash,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
                ]);
            } else {
                $stmt = $db->prepare("
                    INSERT INTO customer_session_tokens
                    (customer_id, token, ip, user_agent, persistent, created_at, expires_at, last_used_at)
                    VALUES
                    (:id, :token, :ip, :agent, 1, NOW(), DATE_ADD(NOW(), INTERVAL :days DAY), NOW())
                ");
                $stmt->execute([
                    'id' => $userId,
                    'token' => $hash,
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0',
                    'agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
                    'days' => self::PERSISTENT_DAYS
                ]);
            }

            setcookie(
                'remember_token',
                $token,
                [
                    'expires' => time() + (86400 * self::PERSISTENT_DAYS),
                    'path' => '/',
                    'secure' => true,
                    'httponly' => true,
                    'samesite' => 'Lax'
                ]
            );

            error_log("Token remember creado para customer {$userId}");
            return true;
        } catch (\Exception $e) {
            error_log("Error al crear token remember para customer: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Refresca el token de customer si está próximo a expirar (< 7 días)
     * MEJORA #4: Rotación de tokens cada 7 días para seguridad mejorada
     *
     * @param int $userId ID del customer
     */
    private static function refreshCustomerToken($userId)
    {
        try {
            $db = self::getDatabase();
            $days = self::PERSISTENT_DAYS;

            if (self::isPostgreSQL()) {
                $stmt = $db->prepare("
                    UPDATE customer_session_tokens
                    SET expires_at = NOW() + INTERVAL '{$days} days'
                    WHERE customer_id = :id
                    AND expires_at < NOW() + INTERVAL '7 days'
                ");
                $stmt->execute(['id' => $userId]);
            } else {
                $stmt = $db->prepare("
                    UPDATE customer_session_tokens
                    SET expires_at = DATE_ADD(NOW(), INTERVAL :days DAY)
                    WHERE customer_id = :id
                    AND expires_at < DATE_ADD(NOW(), INTERVAL 7 DAY)
                ");
                $stmt->execute([
                    'id' => $userId,
                    'days' => $days
                ]);
            }

            if ($stmt->rowCount() > 0) {
                error_log("Token remember refrescado para customer {$userId} (rotación de seguridad)");
            }
        } catch (\Exception $e) {
            error_log("Error al refrescar token remember de customer: " . $e->getMessage());
        }
    }

    /**
     * Cierra la sesión de un tipo de usuario específico sin afectar otros tipos
     *
     * @param string $userType Tipo de usuario: 'super_admin', 'admin', 'user', 'customer'
     * @return void
     */
    public static function logoutUserType(string $userType): void
    {
        // Obtener información del usuario antes de limpiar
        $userId = null;

        switch ($userType) {
            case 'super_admin':
                $userId = $_SESSION['super_admin']['id'] ?? null;
                unset($_SESSION['super_admin']);
                break;
            case 'admin':
                $userId = $_SESSION['admin']['id'] ?? null;
                unset($_SESSION['admin']);
                break;
            case 'user':
                $userId = $_SESSION['user']['id'] ?? null;
                unset($_SESSION['user']);
                break;
            case 'customer':
                $userId = $_SESSION['customer']['id'] ?? null;
                unset($_SESSION['customer']);
                break;
            default:
                error_log("Tipo de usuario no válido para logout: {$userType}");
                return;
        }

        // Eliminar flag de sesión persistente solo si es del mismo tipo
        if (isset($_SESSION['persistent'])) {
            unset($_SESSION['persistent']);
        }

        // Eliminar token remember me de la base de datos si existe
        // IMPORTANTE: Solo eliminar de BD, NO eliminar la cookie compartida
        // Esto permite que otros tipos de usuario sigan usando su remember token
        if ($userId && isset($_COOKIE['remember_token'])) {
            try {
                $token = $_COOKIE['remember_token'];
                $tokenHash = is_string($token) ? hash('sha256', $token) : '';
                $db = self::getDatabase();

                switch ($userType) {
                    case 'super_admin':
                        $sql = "DELETE FROM super_admin_session_tokens WHERE super_admin_id = :user_id";
                        break;
                    case 'admin':
                        $sql = "DELETE FROM admin_session_tokens WHERE admin_id = :user_id";
                        break;
                    case 'user':
                        $sql = "DELETE FROM user_session_tokens WHERE user_id = :user_id";
                        break;
                    case 'customer':
                        $sql = "DELETE FROM customer_session_tokens WHERE customer_id = :user_id";
                        break;
                    default:
                        $sql = null;
                }

                if ($sql) {
                    $stmt = $db->prepare($sql);
                    $stmt->execute(['user_id' => $userId]);

                    $rowsAffected = $stmt->rowCount();
                    error_log("Token(s) remember eliminado(s) para {$userType} ID {$userId}: {$rowsAffected} registro(s)");
                }
            } catch (\Exception $e) {
                error_log("Error al eliminar token de {$userType}: " . $e->getMessage());
            }
        }

        // NO eliminar la cookie compartida 'remember_token'
        // Esto permite que otros tipos de usuario (admin, super_admin, etc.)
        // mantengan su sesión activa incluso después del logout de este tipo

        // Auditoría 2026-11-30: id de sesión nuevo tras cerrar sesión. Se conserva el
        // contenido ($_SESSION de otros tipos de usuario sigue intacto), pero el id antiguo
        // queda inservible por si se había filtrado o fijado.
        self::clearAuthenticationCache();
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
            $_SESSION['created'] = time();
        }

        error_log("SessionSecurity - Logout selectivo para {$userType} (sesión eliminada, otros tipos no afectados)");
    }
}