<?php
namespace Screenart\Musedock\Controllers\Superadmin;

use Screenart\Musedock\View;
use Screenart\Musedock\Database;
use Screenart\Musedock\Mail\Mailer;
use Screenart\Musedock\Security\Content\Access;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Services\Panel\PasswordRecovery;

class PasswordResetController
{
    public function showForgotForm()
    {
        SessionSecurity::startSession();csrf_token();
        return View::renderSuperadmin('auth.forgot-password');
    }

    public function sendResetLinkEmail()
    {
        Access::csrf();
        $email = trim($_POST['email'] ?? '');
        if (filter_var($email, FILTER_VALIDATE_EMAIL) && \Screenart\Musedock\Security\RateLimiter::allowPasswordReset($email, 'superadmin')) {
            try {
                $db = Database::connect();
                $q = $db->prepare('SELECT id,email,name FROM super_admins WHERE email=? LIMIT 1');
                $q->execute([$email]);$account = $q->fetch(\PDO::FETCH_ASSOC);
                if ($account) {
                    $token = (new PasswordRecovery($db))->issue(null, $account, 'super_admin');
                    $domain = \Screenart\Musedock\Env::get('MAIN_DOMAIN') ?: setting('main_domain', config('main_domain'));
                    if (!is_string($domain) || !preg_match('/^[a-z0-9.-]+(?::[0-9]+)?$/iD', $domain)) throw new \RuntimeException('Invalid recovery origin');
                    $url = 'https://' . $domain . '/musedock/password/reset?token=' . $token;
                    $expiry = PasswordRecovery::minutes() . ' minutos';
                    if (!Mailer::send($account['email'], 'Recuperación de Contraseña - MuseDock CMS', Mailer::passwordResetTemplate($url, htmlspecialchars($account['name'] ?? 'Usuario', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), $expiry), Mailer::passwordResetTextTemplate($url, $account['name'] ?? 'Usuario', $expiry))) {
                        error_log('Superadmin recovery email delivery failed');
                    }
                }
            } catch (\Throwable $e) {
                error_log('Superadmin password recovery failed: ' . get_class($e));
            }
        }
        return View::renderSuperadmin('auth.forgot-password', ['success'=>'Si el correo existe en nuestra base de datos, recibirás un enlace de recuperación.']);
    }

    public function showResetForm()
    {
        SessionSecurity::startSession();csrf_token();
        header('Referrer-Policy: no-referrer');header('Cache-Control: private, no-store');
        $token = (string)($_GET['token'] ?? '');
        try {
            $reset = (new PasswordRecovery(Database::connect()))->find(null, $token);
            if ($reset) return View::renderSuperadmin('auth.reset-password', ['token'=>$token, 'email'=>$reset['email']]);
        } catch (\Throwable $e) {
            error_log('Superadmin password reset form failed: ' . get_class($e));
        }
        return View::renderSuperadmin('auth.forgot-password', ['error'=>'El enlace de recuperación ha expirado o es inválido.']);
    }

    public function resetPassword()
    {
        Access::csrf();
        $token = (string)($_POST['token'] ?? '');$email = (string)($_POST['email'] ?? '');
        $password = (string)($_POST['password'] ?? '');$confirm = (string)($_POST['password_confirmation'] ?? '');
        if (!$token || !$email || strlen($password)<8 || $password!==$confirm) {
            return View::renderSuperadmin('auth.reset-password', ['token'=>$token, 'email'=>$email, 'error'=>'Las contraseñas deben coincidir y tener al menos 8 caracteres.']);
        }
        try {
            (new PasswordRecovery(Database::connect()))->consume(null, $token, $password, $email);
            $_SESSION['password_reset_success'] = 'Tu contraseña ha sido restablecida correctamente. Ya puedes iniciar sesión.';
            header('Location: /musedock/login');exit;
        } catch (\Throwable $e) {
            error_log('Superadmin password reset rejected: ' . get_class($e));
            return View::renderSuperadmin('auth.forgot-password', ['error'=>'El enlace de recuperación ha expirado o es inválido.']);
        }
    }
}
