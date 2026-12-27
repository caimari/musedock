<?php

namespace Screenart\Musedock\Controllers\Tenant;

use Screenart\Musedock\View;
use Screenart\Musedock\Database;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Security\TwoFactorAuth;
use Screenart\Musedock\Models\User;
use Screenart\Musedock\Models\Admin;
use Screenart\Musedock\Mail\Mailer;

class AuthController
{
    public function loginForm()
    {
        SessionSecurity::startSession();

        // Si el usuario ya está autenticado, redirigir al dashboard
        if (isset($_SESSION['admin']) || isset($_SESSION['user'])) {
            header("Location: " . self::consumeReturnTo("/" . admin_path() . "/dashboard"));
            exit;
        }

        // Intentar restaurar sesión desde token "recordarme" si no hay sesión activa
        if (SessionSecurity::checkRemembered()) {
            // Verificar que la sesión restaurada sea de admin o user (no customer ni super_admin)
            if (isset($_SESSION['admin']) || isset($_SESSION['user'])) {
                header("Location: /" . admin_path() . "/dashboard");
                exit;
            }
        }

        return View::renderTenantAdmin('auth.login', [
            'title' => __('login_title'),
            'flash' => consume_flash('logout_success'),
        ]);
    }

    /**
     * Destino tras el login: solo rutas internas permitidas (hoy, la autorización
     * OAuth de una conexión MCP). Evita open redirects.
     */
    private static function consumeReturnTo(string $default): string
    {
        $target = $_SESSION['auth_return_to'] ?? null;
        unset($_SESSION['auth_return_to']);

        if ($target === '/organizer/festivals' || $target === '/') {
            return $target; // el administrador entra por el login de socios: portal de organizador o portada de la web
        }
        if (is_string($target) && (str_starts_with($target, '/oauth/authorize?') || str_starts_with($target, '/mcp-auth/cms/authorize?')) && !preg_match('/[\r\n]/', $target)) {
            return $target;
        }
        return $default;
    }

    // =========================================================================
    // Verificación en dos pasos (TOTP) en el login del panel
    // =========================================================================

    private const TWO_FACTOR_TTL = 300;
    private const TWO_FACTOR_MAX_ATTEMPTS = 5;

    /**
     * Contraseña correcta y 2FA activo: se guarda un reto pendiente (sin iniciar
     * sesión) y se pide el código.
     */
    private function startTwoFactorChallenge(string $type, int $id, array $sessionData, bool $remember, string $adminPath): never
    {
        unset($_SESSION['admin'], $_SESSION['user']);
        $_SESSION['tenant_2fa_pending'] = [
            'type'      => $type,
            'id'        => $id,
            'data'      => $sessionData,
            'tenant_id' => tenant_id(),
            'remember'  => $remember,
            'expires'   => time() + self::TWO_FACTOR_TTL,
            'attempts'  => 0,
        ];
        SessionSecurity::regenerate();

        header("Location: {$adminPath}/login/2fa");
        exit;
    }

    private function pendingTwoFactor(): ?array
    {
        $pending = $_SESSION['tenant_2fa_pending'] ?? null;
        if (!is_array($pending) || ($pending['expires'] ?? 0) < time() || (int) ($pending['tenant_id'] ?? 0) !== (int) tenant_id()) {
            unset($_SESSION['tenant_2fa_pending']);
            return null;
        }
        return $pending;
    }

    public function twoFactorForm()
    {
        SessionSecurity::startSession();

        if (!$this->pendingTwoFactor()) {
            flash('error', 'La verificación ha caducado. Vuelve a iniciar sesión.');
            header("Location: /" . admin_path() . "/login");
            exit;
        }

        return View::renderTenantAdmin('auth.two-factor', [
            'title' => 'Verificación en dos pasos',
        ]);
    }

    public function twoFactorVerify()
    {
        SessionSecurity::startSession();
        $adminPath = '/' . admin_path();

        $pending = $this->pendingTwoFactor();
        if (!$pending) {
            flash('error', 'La verificación ha caducado. Vuelve a iniciar sesión.');
            header("Location: {$adminPath}/login");
            exit;
        }

        $_SESSION['tenant_2fa_pending']['attempts'] = ++$pending['attempts'];
        if ($pending['attempts'] > self::TWO_FACTOR_MAX_ATTEMPTS) {
            unset($_SESSION['tenant_2fa_pending']);
            error_log("2FA: demasiados intentos para {$pending['type']} {$pending['id']} (tenant " . tenant_id() . ")");
            flash('error', 'Demasiados códigos incorrectos. Vuelve a iniciar sesión.');
            header("Location: {$adminPath}/login");
            exit;
        }

        $identifier = '2fa|' . $pending['type'] . '|' . $pending['id'] . '|' . \Screenart\Musedock\Security\IPHelper::getRealIP();
        $accountKey = '2fa|' . $pending['type'] . '|' . $pending['id'];
        $limit = \Screenart\Musedock\Security\RateLimiter::checkDual($identifier, $accountKey);
        if (!$limit['allowed']) {
            unset($_SESSION['tenant_2fa_pending']);
            header("Location: {$adminPath}/login");
            exit;
        }
        $code = preg_replace('/\s+/', '', (string) ($_POST['code'] ?? ''));
        $useRecovery = ($_POST['use_recovery'] ?? '') === '1';

        $verified = false;
        if ($useRecovery) {
            $verified = $code !== '' && TwoFactorAuth::verifyRecoveryCode($pending['id'], $code, $pending['type']);
        } elseif (preg_match('/^\d{6}$/', $code)) {
            $secret = TwoFactorAuth::getSecret($pending['id'], $pending['type']);
            $verified = $secret && TwoFactorAuth::verifyCode($secret, $code);
        }

        if (!$verified) {
            \Screenart\Musedock\Security\RateLimiter::incrementDual($identifier, $accountKey);
            \Screenart\Musedock\Security\SecurityEventLog::log('twofa_failed');
            $left = self::TWO_FACTOR_MAX_ATTEMPTS - $pending['attempts'];
            flash('error', "Código incorrecto. Te quedan {$left} intentos.");
            header("Location: {$adminPath}/login/2fa");
            exit;
        }

        $table = $pending['type'] === 'admin' ? 'admins' : 'users';
        $q = Database::connect()->prepare('SELECT * FROM ' . $table . ' WHERE tenant_id=? AND id=?');
        $q->execute([(int)tenant_id(), (int)$pending['id']]);
        $row = $q->fetch(\PDO::FETCH_ASSOC);
        if (!$row || empty($row['two_factor_enabled'])
            || (int)($row['auth_version'] ?? 0) !== (int)($pending['data']['auth_version'] ?? 0)
            || !hash_equals((string)($pending['data']['credential_stamp'] ?? ''), hash('sha256', (string)($row['password'] ?? '')))
            || ($pending['type'] === 'admin' && !\Screenart\Musedock\Services\Panel\PanelAccounts::active($row))) {
            unset($_SESSION['tenant_2fa_pending']);
            \Screenart\Musedock\Security\Content\Access::deny();
        }
        \Screenart\Musedock\Security\RateLimiter::clearDual($identifier, $accountKey);
        unset($_SESSION['tenant_2fa_pending']);
        $_SESSION[$pending['type']] = $pending['data'];
        $_SESSION['last_active'] = time();
        SessionSecurity::regenerate();

        if (!empty($pending['remember'])) {
            $this->removeOldTokens($pending['id'], $pending['type']);
            SessionSecurity::rememberMe($pending['id'], $pending['type']);
        }
        $this->updateUserActivity($pending['id'], $pending['type']);

        try {
            $table = $pending['type'] === 'admin' ? 'admins' : 'users';
            Database::connect()->prepare("UPDATE {$table} SET two_factor_last_used_at = NOW() WHERE id = ?")->execute([$pending['id']]);
        } catch (\Throwable $e) {
            error_log('2FA last_used update: ' . $e->getMessage());
        }

        header("Location: " . self::consumeReturnTo("{$adminPath}/dashboard"));
        exit;
    }

    public function login()
    {
        SessionSecurity::startSession();

        error_log("Estado inicial de sesión: " . json_encode(array_keys($_SESSION))); /* Auditoría 2026-10-05: sin secretos de sesión en logs */

        $email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $tenantId = tenant_id();
        $adminPath = '/' . admin_path();
        // Auditoría 2026-11-30: IP real (Cloudflare / proxy de confianza), como el login de superadmin
        $ip = \Screenart\Musedock\Security\IPHelper::getRealIP();

        // --- RATE LIMITING CON DOBLE BLOQUEO ---
        $identifier = $email . '|' . $tenantId . '|' . $ip;
        $rateCheck = \Screenart\Musedock\Security\RateLimiter::checkDual($identifier, $email);

        if (!$rateCheck['allowed']) {
            flash('error', $rateCheck['message']);
            header("Location: {$adminPath}/login");
            exit;
        }

        // Si detectamos ataque distribuido, mostrar advertencia pero permitir login
        if ($rateCheck['reason'] === 'under_attack') {
            flash('warning', __('auth.account_under_attack'));
        }
        // ----------------------

        try {
            $db = Database::connect();

            // 🔒 SECURITY: Hash email antes de loguear para prevenir information disclosure
            $emailHash = substr(hash('sha256', $email), 0, 8);
            error_log("Intento de login (email hash: {$emailHash}, tenant: $tenantId)");

            // Primero intentamos con admin
            $stmt = $db->prepare("SELECT * FROM admins WHERE LOWER(email) = LOWER(:email) AND tenant_id = :tenant_id LIMIT 1");
            $stmt->execute(['email' => $email, 'tenant_id' => $tenantId]);
            $admin = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($admin) {
                // Es un admin, verificamos tenant y contraseña
                if ((int)$admin['tenant_id'] !== (int)$tenantId) {
                    error_log("Tenant ID incorrecto. Admin: {$admin['tenant_id']}, Solicitado: $tenantId");
                    flash('error', __('auth.access_denied_wrong_tenant') ?? 'Tu cuenta no está asociada a este panel.');
                    header("Location: {$adminPath}/login");
                    exit;
                }

                // Verificar contraseña
                $passwordValid = password_verify($password, $admin['password']);
                // 🔒 SECURITY: No loguear email completo
                error_log("Verificación de contraseña para admin (hash: {$emailHash}): " . ($passwordValid ? 'OK' : 'FALLO'));

                if ($passwordValid && \Screenart\Musedock\Services\Panel\PanelAccounts::active($admin)) {
                    // Limpiar intentos fallidos (específico + global)
                    \Screenart\Musedock\Security\RateLimiter::clearDual($identifier, $email);
                    $adminSession = [
                        'id'         => $admin['id'],
                        'email'      => $admin['email'],
                        'auth_version'=>(int)($admin['auth_version']??0),
                        'credential_stamp'=>hash('sha256', $admin['password']),
                        'name'       => $admin['name'] ?? 'Admin',
                        'tenant_id'  => $tenantId,
                        'role'       => $admin['role'] ?? 'admin',
                        'avatar'     => $admin['avatar'] ?? null
                    ];

                    // Segundo factor: la sesión no se completa hasta verificar el código
                    if (!empty($admin['two_factor_enabled'])) {
                        $this->startTwoFactorChallenge('admin', (int) $admin['id'], $adminSession, !empty($_POST['remember']), $adminPath);
                    }

                    // Guardar datos en sesión antes de regenerar
                    $_SESSION['admin'] = $adminSession;
                    
                    // Actualizar tiempo de actividad
                    $_SESSION['last_active'] = time();

                    // 🔒 SECURITY: Solo loguear session ID, no el contenido completo
                    error_log("Sesión antes de regenerar (admin): " . '[oculto]'); /* Auditoría 2026-10-05: sin secretos de sesión en logs */

                    // Regenerar ID de sesión para mayor seguridad
                    SessionSecurity::regenerate();

                    // 🔒 SECURITY: Solo loguear session ID, no el contenido completo
                    error_log("Sesión después de regenerar (admin): " . '[oculto]'); /* Auditoría 2026-10-05: sin secretos de sesión en logs */

                    if (!empty($_POST['remember'])) {
                        // Eliminar tokens antiguos para prevenir duplicados
                        $this->removeOldTokens($admin['id'], 'admin');
                        
                        // Crear nuevo token de recordarme
                        SessionSecurity::rememberMe($admin['id'], 'admin');
                    }
                    
                    // Registrar o actualizar la actividad del usuario en user_activity
                    $activityStored = $this->updateUserActivity($admin['id'], 'admin');
                    
                    if (!$activityStored) {
                        error_log("ADVERTENCIA: No se pudo actualizar la actividad del admin en user_activity");
                    }

                    // 🔒 SECURITY: No loguear contenido de sesión
                    error_log("Login exitoso de admin, redirigiendo a dashboard");

                    header("Location: " . self::consumeReturnTo("{$adminPath}/dashboard"));
                    exit;
                }
            } else {
                // No es admin, intentamos con usuario regular
                $stmt = $db->prepare("SELECT * FROM users WHERE email = :email AND tenant_id = :tenant_id LIMIT 1");
                $stmt->execute(['email' => $email, 'tenant_id' => $tenantId]);
                $user = $stmt->fetch(\PDO::FETCH_ASSOC);

                if (!$user) {
                    // Auditoría 2026-11-30: mismo coste y mismo camino que una contraseña errónea
                    // (contador, mensaje y redirección comunes más abajo), para no delatar qué
                    // correos existen ni por el texto ni por el tiempo de respuesta.
                    password_verify($password, '$2y$10$Swe.3eTTy2p8qFw.l9h/yekoCBaFHqhakG46QgRNdWicw9jtY2s/e');
                    // 🔒 SECURITY: No loguear email completo
                    error_log("Usuario no encontrado (hash: {$emailHash}, tenant: $tenantId)");
                }

                // Verificar contraseña
                $passwordValid = $user ? password_verify($password, $user['password']) : false;
                // 🔒 SECURITY: No loguear email completo
                error_log("Verificación de contraseña para usuario (hash: {$emailHash}): " . ($passwordValid ? 'OK' : 'FALLO'));

                if ($passwordValid) {
                    // Limpiar intentos fallidos (específico + global)
                    \Screenart\Musedock\Security\RateLimiter::clearDual($identifier, $email);
                    $userSession = [
                        'id'         => $user['id'],
                        'email'      => $user['email'],
                        'auth_version'=>(int)($user['auth_version']??0),
                        'credential_stamp'=>hash('sha256', $user['password']),
                        'name'       => $user['name'] ?? 'Usuario',
                        'tenant_id'  => $tenantId,
                        'role'       => $user['role'] ?? 'user'
                    ];

                    // Segundo factor: la sesión no se completa hasta verificar el código
                    if (!empty($user['two_factor_enabled'])) {
                        $this->startTwoFactorChallenge('user', (int) $user['id'], $userSession, !empty($_POST['remember']), $adminPath);
                    }

                    // Guardar datos en sesión antes de regenerar
                    $_SESSION['user'] = $userSession;

                    // Actualizar tiempo de actividad
                    $_SESSION['last_active'] = time();

                    // 🔒 SECURITY: Solo loguear session ID, no el contenido completo
                    error_log("Sesión antes de regenerar (usuario): " . '[oculto]'); /* Auditoría 2026-10-05: sin secretos de sesión en logs */

                    // Regenerar ID de sesión para mayor seguridad
                    SessionSecurity::regenerate();

                    // 🔒 SECURITY: Solo loguear session ID, no el contenido completo
                    error_log("Sesión después de regenerar (usuario): " . '[oculto]'); /* Auditoría 2026-10-05: sin secretos de sesión en logs */

                    if (!empty($_POST['remember'])) {
                        // Eliminar tokens antiguos para prevenir duplicados
                        $this->removeOldTokens($user['id'], 'user');
                        
                        // Crear nuevo token de recordarme
                        SessionSecurity::rememberMe($user['id'], 'user');
                    }
                    
                    // Registrar o actualizar la actividad del usuario en user_activity
                    $activityStored = $this->updateUserActivity($user['id'], 'user');
                    
                    if (!$activityStored) {
                        error_log("ADVERTENCIA: No se pudo actualizar la actividad del usuario en user_activity");
                    }

                    // 🔒 SECURITY: No loguear contenido de sesión
                    error_log("Login exitoso de usuario, redirigiendo a dashboard");

                    header("Location: " . self::consumeReturnTo("{$adminPath}/dashboard"));
                    exit;
                }
            }

        } catch (\Exception $e) {
            error_log("Error al autenticar usuario/admin: " . $e->getMessage());
            // 🔒 SECURITY: No loguear trace completo en producción
            if (getenv('APP_ENV') === 'development') {
                error_log("Traza de error: " . $e->getTraceAsString());
            }
        }

        // Fallo de autenticación - Incrementar contador (específico + global)
        $attempts = \Screenart\Musedock\Security\RateLimiter::incrementDual($identifier, $email);
        $remaining = \Screenart\Musedock\Security\RateLimiter::remaining($identifier);

        // 🔒 SECURITY: No loguear email completo
        error_log("Login fallido (hash: {$emailHash}). Intentos restantes: {$remaining}, Global: {$attempts['global_attempts']}");

        // Auditoría 2026-11-30: el aviso de intentos solo aparece cuando quedan 2 o menos; el
        // contador por email|tenant|IP avanza igual exista o no la cuenta, así que no la delata.
        if ($remaining > 0 && $remaining <= 2) {
            flash('error', __('auth.invalid_credentials_attempts', ['attempts' => $remaining]) ?? "Credenciales incorrectas. Te quedan {$remaining} intentos.");
        } else {
            flash('error', __('auth.invalid_credentials') ?? 'Credenciales incorrectas');
        }

        header("Location: {$adminPath}/login");
        exit;
    }

 /** $to: ruta interna de vuelta cuando se sale desde la web pública; vacío = login del panel. */
 public function logout(string $to = '')
{
    SessionSecurity::startSession();

    $userId = $_SESSION['admin']['id'] ?? $_SESSION['user']['id'] ?? null;
    $userType = isset($_SESSION['admin']) ? 'admin' : 'user';

    if ($userId) {
        try {
            $db = Database::connect();

            // Eliminar registros de actividad
            if ($userType === 'admin') {
                $db->prepare("DELETE FROM admin_activity WHERE admin_id = :id")
                   ->execute(['id' => $userId]);
            } elseif ($userType === 'user') {
                $db->prepare("DELETE FROM user_activity WHERE user_id = :id")
                   ->execute(['id' => $userId]);
            }

            error_log("Actividad eliminada para $userType $userId");

        } catch (\Exception $e) {
            error_log("Error al cerrar sesión: " . $e->getMessage());
        }
    }

    // Usar logout selectivo - solo cierra sesión del tipo actual
    if ($userType) {
        SessionSecurity::logoutUserType($userType);
    }

    // Nueva sesión para flash message (la sesión PHP sigue activa)
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (preg_match('#^/(?!/)[a-z0-9/_-]*$#iD', $to)) {
        header('Location: ' . $to, true, 303);
        exit;
    }
    flash('logout_success', 'Has cerrado sesión correctamente.');
    header("Location: /" . admin_path() . "/login");
    exit;
}


    private function removeOldTokens($userId, $type)
    {
        try {
            $db = Database::connect();
            $stmt = $db->prepare("DELETE FROM session_tokens WHERE user_id = :id AND user_type = :type");
            $stmt->execute(['id' => $userId, 'type' => $type]);
            
            return true;
        } catch (\Exception $e) {
            error_log("Error al eliminar tokens antiguos: " . $e->getMessage());
            return false;
        }
    }

    private function updateUserActivity($userId, $type)
    {
        if (!in_array($type, ['admin','user','super_admin'], true)) return false;
        $db = Database::connect();
        $table = $type === 'super_admin' ? 'super_admin_activity' : $type . '_activity';
        $column = $type === 'super_admin' ? 'super_admin_id' : $type . '_id';
        $data = [$column => (int)$userId, 'ip'=>$_SERVER['REMOTE_ADDR'] ?? '0.0.0.0', 'user_agent'=>$_SERVER['HTTP_USER_AGENT'] ?? ''];
        if ($type !== 'super_admin') $data['tenant_id'] = (int)tenant_id();
        $columns = array_keys($data);
        $pg = $db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql';
        $updates = [];
        foreach (array_diff($columns, [$column]) as $key) $updates[] = $key . ($pg ? '=EXCLUDED.'.$key : '=VALUES('.$key.')');
        $updates[] = 'last_active=CURRENT_TIMESTAMP';
        $sql = 'INSERT INTO '.$table.'('.implode(',',$columns).',last_active,created_at) VALUES('.implode(',',array_fill(0,count($data),'?')).',CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)';
        $sql .= $pg ? ' ON CONFLICT ('.$column.') DO UPDATE SET ' : ' ON DUPLICATE KEY UPDATE ';
        return $db->prepare($sql.implode(',',$updates))->execute(array_values($data));
    }

    public function forgotPasswordForm()
    {
        return View::renderTenantAdmin('auth.password', [
            'title' => __('auth.forgot_password_title')
        ]);
    }

    public function sendResetLink()
    {
        \Screenart\Musedock\Security\Content\Access::csrf();
        $email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
        $tenantId = (int)tenant_id();
        $adminPath = '/' . admin_path();
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && \Screenart\Musedock\Security\RateLimiter::allowPasswordReset($email, 'tenant_' . $tenantId)) {
            try {
                $db = Database::connect();
                $type = 'admin';
                $q = $db->prepare('SELECT id,email,name FROM admins WHERE email=? AND tenant_id=? LIMIT 1');
                $q->execute([$email, $tenantId]);$account = $q->fetch(\PDO::FETCH_ASSOC);
                if (!$account) {
                    $type = 'user';
                    $q = $db->prepare('SELECT id,email,name FROM users WHERE email=? AND tenant_id=? LIMIT 1');
                    $q->execute([$email, $tenantId]);$account = $q->fetch(\PDO::FETCH_ASSOC);
                }
                if ($account) {
                    $recovery = new \Screenart\Musedock\Services\Panel\PasswordRecovery($db);
                    $token = $recovery->issue($tenantId, $account, $type);
                    $baseUrl = 'https://' . $GLOBALS['tenant']['domain'];
                    $url = $baseUrl . $adminPath . '/password/reset/' . $token;
                    $expiry = \Screenart\Musedock\Services\Panel\PasswordRecovery::minutes() . ' minutos';
                    if (!Mailer::send($account['email'], 'Recuperación de Contraseña - MuseDock CMS', Mailer::passwordResetTemplate($url, htmlspecialchars($account['name'] ?? 'Usuario', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $expiry), Mailer::passwordResetTextTemplate($url, $account['name'] ?? 'Usuario', $expiry), null, null, $tenantId)) {
                        error_log('Tenant recovery email delivery failed');
                    }
                }
            } catch (\Throwable $e) {
                error_log('Tenant password recovery failed: ' . get_class($e));
            }
        }
        flash('success', 'Si el correo existe en nuestro sistema, recibirás un enlace de recuperación.');
        header("Location: {$adminPath}/password/forgot");
        exit;
    }

    public function resetPasswordForm($token)
    {
        $adminPath = '/' . admin_path();

        // Guardar token en sesión de forma segura
        $_SESSION['password_reset_token'] = $token;
        $_SESSION['password_reset_token_time'] = time();

        // Redirigir a URL sin token
        header("Location: {$adminPath}/password/reset");
        exit;
    }

    /**
     * 🔒 SECURITY: Mostrar formulario sin token en URL
     */
    public function resetPasswordFormSecure()
    {
        $adminPath = '/' . admin_path();

        // Verificar que hay token en sesión
        if (!isset($_SESSION['password_reset_token'])) {
            flash('error', 'Token no válido. Por favor, solicita un nuevo enlace.');
            header("Location: {$adminPath}/password/forgot");
            exit;
        }

        // Verificar que el token no sea muy antiguo (máximo 5 minutos en sesión)
        $tokenAge = time() - ($_SESSION['password_reset_token_time'] ?? 0);
        if ($tokenAge > 300) { // 5 minutos
            unset($_SESSION['password_reset_token']);
            unset($_SESSION['password_reset_token_time']);
            flash('error', 'La sesión ha expirado. Por favor, usa el enlace del email nuevamente.');
            header("Location: {$adminPath}/password/forgot");
            exit;
        }

        return View::renderTenantAdmin('auth.reset', [
            'title' => 'Nueva contraseña'
        ]);
    }

    /**
     * 🔒 SECURITY: Procesar reset usando token de sesión (no de URL)
     */
    public function processPasswordReset()
    {
        \Screenart\Musedock\Security\Content\Access::csrf();
        $adminPath = '/' . admin_path();
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['password_confirmation'] ?? '');
        $token = $_SESSION['password_reset_token'] ?? '';
        if (!$token || time() - ($_SESSION['password_reset_token_time'] ?? 0) > 300) {
            unset($_SESSION['password_reset_token'], $_SESSION['password_reset_token_time']);
            flash('error', 'El enlace ha expirado o no es válido. Solicita uno nuevo.');
            header("Location: {$adminPath}/password/forgot");exit;
        }
        // Auditoría 2026-11-30: mínimo 12 caracteres, como PanelAccounts (invitaciones y cuentas del panel)
        if (strlen($password) < 12 || strlen($password) > 4096 || $password !== $confirm) {
            flash('error', 'Las contraseñas deben coincidir y tener al menos 12 caracteres.');
            header("Location: {$adminPath}/password/reset");exit;
        }
        try {
            (new \Screenart\Musedock\Services\Panel\PasswordRecovery(Database::connect()))->consume((int)tenant_id(), $token, $password);
            unset($_SESSION['password_reset_token'], $_SESSION['password_reset_token_time']);
            flash('success', 'Contraseña actualizada correctamente. Ahora puedes iniciar sesión.');
            header("Location: {$adminPath}/login");exit;
        } catch (\Throwable $e) {
            error_log('Tenant password reset rejected: ' . get_class($e));
            flash('error', 'El enlace ha expirado o no es válido. Solicita uno nuevo.');
            header("Location: {$adminPath}/password/forgot");exit;
        }
    }

    public function registerForm()
    {
        SessionSecurity::startSession();
        return View::renderTenantAdmin('auth.register', [
            'title' => __('register_title')
        ]);
    }

    public function register()
    {
        SessionSecurity::startSession();

        // Recibir los datos del formulario
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
        $password = $_POST['password'] ?? '';
        $password_confirmation = $_POST['password_confirmation'] ?? '';
        $terms = isset($_POST['terms']);
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $tenantId = tenant_id();
        $adminPath = '/' . admin_path();

        // 🔒 SECURITY: Hash email antes de loguear para prevenir information disclosure
        $emailHash = substr(hash('sha256', $email), 0, 8);
        error_log("Intento de registro (tenant: $tenantId, email hash: {$emailHash})");

        // Validaciones
        if (!$name || !$email || !$password || !$password_confirmation || !$terms) {
            // 🔒 SECURITY: NUNCA loguear passwords, incluso si están vacíos
            error_log("Registro fallido: campos incompletos (email hash: {$emailHash})");
            flash('error', 'Todos los campos son obligatorios.');
            header("Location: {$adminPath}/register");
            exit;
        }

        // Validar correo electrónico
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            // 🔒 SECURITY: No loguear email completo
            error_log("Registro fallido: email no válido (hash: {$emailHash})");
            flash('error', 'El correo electrónico no es válido.');
            header("Location: {$adminPath}/register");
            exit;
        }

        // Validar contraseñas
        if ($password !== $password_confirmation) {
            // 🔒 SECURITY: No loguear email completo
            error_log("Registro fallido: contraseñas no coinciden (hash: {$emailHash})");
            flash('error', 'Las contraseñas no coinciden.');
            header("Location: {$adminPath}/register");
            exit;
        }

        // Verificar si el correo ya está registrado usando el QueryBuilder de Database
        $existing = Database::table('users')  // Usamos el QueryBuilder de Database
            ->where('email', '=', $email)
            ->where('tenant_id', '=', $tenantId)
            ->first();

        if ($existing) {
            // 🔒 SECURITY: No loguear email completo
            error_log("Registro fallido: email ya registrado (hash: {$emailHash}, tenant: $tenantId)");
            flash('error', 'Ya existe un usuario con ese correo.');
            header("Location: {$adminPath}/register");
            exit;
        }

        try {
            // Registrar el nuevo usuario
            $success = User::createUser([
                'name'         => $name,
                'email'        => $email,
                'password'     => password_hash($password, PASSWORD_DEFAULT),
                'tenant_id'    => $tenantId,
                'registered_ip'=> $ip,
                'created_at'   => date('Y-m-d H:i:s'),
            ]);

            // Verificación de éxito
            if ($success) {
                // 🔒 SECURITY: No loguear email completo
                error_log("Usuario registrado exitosamente (hash: {$emailHash})");
                flash('success', 'Usuario creado correctamente. Ahora puedes iniciar sesión.');
                header("Location: {$adminPath}/login");
            } else {
                // 🔒 SECURITY: No loguear email completo
                error_log("No se pudo crear el usuario (hash: {$emailHash})");
                throw new \Exception("No se pudo crear el usuario");
            }
            exit;

        } catch (\Exception $e) {
            error_log("Error al registrar usuario: " . $e->getMessage());
            flash('error', 'Hubo un problema al crear tu cuenta.');
            header("Location: {$adminPath}/register");
            exit;
        }
    }
}
