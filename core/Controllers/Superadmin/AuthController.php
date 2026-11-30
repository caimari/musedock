<?php
namespace Screenart\Musedock\Controllers\Superadmin;
use Screenart\Musedock\View;
use Screenart\Musedock\Database;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Security\IPHelper;

class AuthController
{
    public function login()
    {
        SessionSecurity::startSession();
        
        // Verificar si ya hay una sesión activa y redirigir al dashboard
        if ((SessionSecurity::getAuthenticatedUser()['type'] ?? '') === 'super_admin') {
            header('Location: ' . self::consumeMcpReturn());
            exit;
        }
        
        // Intentar restaurar sesión desde token "recordarme" si no hay sesión activa
        if (SessionSecurity::checkRemembered() && (SessionSecurity::getAuthenticatedUser()['type'] ?? '') === 'super_admin') {
            header('Location: ' . self::consumeMcpReturn());
            exit;
        }
        
        return View::renderSuperadmin('auth.login', [
            'title' => __('login_title') ?? 'Iniciar sesión'
        ]);
    }

    public function authenticate()
    {
        SessionSecurity::startSession();
        $email = strtolower(trim(is_string($_POST['email'] ?? null) ? $_POST['email'] : ''));
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $rememberMe = isset($_POST['remember']); // Verificar si se marcó "Recordarme"
        $ip = IPHelper::getRealIP(); // Obtener IP real (compatible con Cloudflare)

        // Validar que se hayan enviado credenciales
        if (empty($email) || empty($password)) {
            flash('error', __('auth.please_enter_credentials'));
            header('Location: /musedock/login');
            exit;
        }

        // --- RATE LIMITING CON DOBLE BLOQUEO ---
        $identifier = $email . '|' . $ip;
        $rateCheck = \Screenart\Musedock\Security\RateLimiter::checkDual($identifier, $email);

        if (!$rateCheck['allowed']) {
            flash('error', $rateCheck['message']);
            header('Location: /musedock/login');
            exit;
        }

        // Si detectamos ataque distribuido, mostrar advertencia pero permitir login
        if ($rateCheck['reason'] === 'under_attack') {
            flash('warning', __('auth.account_under_attack'));
        }

        // Verificar si quedan pocos intentos y activar CAPTCHA
        $remaining = \Screenart\Musedock\Security\RateLimiter::remaining($identifier);
        if ($remaining <= 2 && $remaining > 0) {
            \Screenart\Musedock\Security\Captcha::enable();

            // Verificar CAPTCHA si está activado
            if (isset($_POST['captcha'])) {
                if (!\Screenart\Musedock\Security\Captcha::verify($_POST['captcha'])) {
                    flash('error', __('auth.captcha_invalid') ?? 'Código de verificación incorrecto');
                    header('Location: /musedock/login');
                    exit;
                }
            } else {
                flash('error', __('auth.captcha_required') ?? 'Por favor completa el código de verificación');
                header('Location: /musedock/login');
                exit;
            }
        }
        // ----------------------

        // 🔒 SECURITY: Hash email antes de loguear para prevenir information disclosure
        $emailHash = substr(hash('sha256', $email), 0, 8);
        error_log("Intento de login en Superadmin (email hash: {$emailHash})");

        $db = Database::connect();

        // 1. Verificar Superadmin
        $stmt = $db->prepare("SELECT * FROM super_admins WHERE LOWER(email) = LOWER(:email) LIMIT 1");
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($user && password_verify($password, $user['password'])) {
            // 🔒 SECURITY: No loguear email completo
            error_log("Autenticación OK para SUPERADMIN (hash: {$emailHash})");

            // Limpiar intentos fallidos (específico + global)
            \Screenart\Musedock\Security\RateLimiter::clearDual($identifier, $email);

            SessionSecurity::regenerate();
            $sessionData = [
                'id' => $user['id'],
                'email' => $user['email'],
                'auth_version'=>(int)($user['auth_version']??0),
                'credential_stamp'=>hash('sha256', $user['password']),
                'name' => $user['name'] ?? $email,
                'role' => $user['role'] ?? 'superadmin',
                'avatar' => $user['avatar'] ?? null
            ];
            if (!empty($user['two_factor_enabled'])) {
                $this->startTwoFactorChallenge('super_admin', $sessionData, $rememberMe);
            }
            $_SESSION['super_admin'] = $sessionData;
            $_SESSION['last_active'] = time();

            // Si se marcó "Recordarme", crear token y marcar sesión como persistente
            if ($rememberMe) {
                SessionSecurity::rememberSuperAdmin($user['id']);
                $_SESSION['persistent'] = true;
            }

            header('Location: ' . self::consumeMcpReturn());
            exit;
        }
        
        // 2. Verificar Admin global (tenant_id NULL)
        $stmt = $db->prepare("SELECT * FROM admins WHERE LOWER(email) = LOWER(:email) AND tenant_id IS NULL LIMIT 1");
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($user && password_verify($password, $user['password'])) {
            // 🔒 SECURITY: No loguear email completo
            error_log("Autenticación OK para ADMIN (hash: {$emailHash})");

            // Limpiar intentos fallidos (específico + global)
            \Screenart\Musedock\Security\RateLimiter::clearDual($identifier, $email);

            SessionSecurity::regenerate();
            $sessionData = [
                'id' => $user['id'],
                'email' => $user['email'],
                'auth_version'=>(int)($user['auth_version']??0),
                'credential_stamp'=>hash('sha256', $user['password']),
                'name' => $user['name'] ?? $email,
                'tenant_id' => null,
                'role' => 'admin',
                'avatar' => $user['avatar'] ?? null
            ];
            if (!empty($user['two_factor_enabled'])) {
                $this->startTwoFactorChallenge('admin', $sessionData, $rememberMe);
            }
            $_SESSION['admin'] = $sessionData;
            $_SESSION['last_active'] = time();

            // Si se marcó "Recordarme", crear token y marcar sesión como persistente
            if ($rememberMe) {
                SessionSecurity::rememberAdmin($user['id']);
                $_SESSION['persistent'] = true;
            }

            header('Location: /musedock/dashboard');
            exit;
        }

        // 3. Verificar Usuario CMS global (tenant_id NULL)
        $stmt = $db->prepare("SELECT * FROM users WHERE LOWER(email) = LOWER(:email) AND tenant_id IS NULL LIMIT 1");
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($user && password_verify($password, $user['password'])) {
            // 🔒 SECURITY: No loguear email completo
            error_log("Autenticación OK para USER (hash: {$emailHash})");

            // Limpiar intentos fallidos (específico + global)
            \Screenart\Musedock\Security\RateLimiter::clearDual($identifier, $email);

            SessionSecurity::regenerate();
            $sessionData = [
                'id' => $user['id'],
                'email' => $user['email'],
                'auth_version'=>(int)($user['auth_version']??0),
                'credential_stamp'=>hash('sha256', $user['password']),
                'name' => $user['name'] ?? $email,
                'tenant_id' => null,
                'avatar' => $user['avatar'] ?? null
            ];
            if (!empty($user['two_factor_enabled'])) {
                $this->startTwoFactorChallenge('user', $sessionData, $rememberMe);
            }
            $_SESSION['user'] = $sessionData;
            $_SESSION['last_active'] = time();

            // Si se marcó "Recordarme", crear token y marcar sesión como persistente
            if ($rememberMe) {
                SessionSecurity::rememberUser($user['id']);
                $_SESSION['persistent'] = true;
            }

            header('Location: /musedock/dashboard');
            exit;
        }

        // Fallo de autenticación - Incrementar contador (específico + global)
        $attempts = \Screenart\Musedock\Security\RateLimiter::incrementDual($identifier, $email);
        $remaining = \Screenart\Musedock\Security\RateLimiter::remaining($identifier);

        // 🔒 SECURITY: No loguear email completo
        error_log("Login fallido en Superadmin (hash: {$emailHash}). Intentos restantes: {$remaining}, Global: {$attempts['global_attempts']}");

        if ($remaining > 0) {
            flash('error', __('auth.invalid_credentials_attempts', ['attempts' => $remaining]));
        } else {
            flash('error', __('auth.invalid_credentials'));
        }

        header('Location: /musedock/login');
        exit;
    }

    private function startTwoFactorChallenge(string $type, array $sessionData, bool $remember): never
    {
        unset($_SESSION['super_admin'], $_SESSION['admin'], $_SESSION['user'], $_SESSION['persistent']);
        $_SESSION['2fa_pending_user_id'] = $sessionData['id'];
        $_SESSION['2fa_pending_user_type'] = $type;
        $_SESSION['2fa_pending_user_data'] = $sessionData;
        $_SESSION['2fa_pending_expires'] = time() + 300;
        $_SESSION['2fa_pending_attempts'] = 0;
        $_SESSION['2fa_pending_remember'] = $remember;
        SessionSecurity::regenerate();
        header('Location: /musedock/login/2fa');
        exit;
    }

    private static function consumeMcpReturn(): string
    {
        $target = $_SESSION['auth_return_to'] ?? null;
        unset($_SESSION['auth_return_to']);
        if (is_string($target) && preg_match('#^/mcp-auth/(cms|cross-publisher|news-aggregator)/authorize\?#', $target)
            && !preg_match('/[\x00-\x20\x7f\\\\]/', $target)) return $target;
        return '/musedock/dashboard';
    }

    public function logout()
    {
        SessionSecurity::startSession();

        // Determinar tipo de usuario y hacer logout selectivo
        $userType = null;
        if (isset($_SESSION['super_admin'])) {
            $userType = 'super_admin';
        } elseif (isset($_SESSION['admin'])) {
            $userType = 'admin';
        } elseif (isset($_SESSION['user'])) {
            $userType = 'user';
        }

        if ($userType) {
            // Logout selectivo - solo cierra sesión del tipo actual
            SessionSecurity::logoutUserType($userType);
        }

        // Nueva sesión para flash message (la sesión PHP sigue activa)
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        flash('logout_success', __('auth.logout_success'));
        header("Location: /musedock/login");
        exit;
    }
}