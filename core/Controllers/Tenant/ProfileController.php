<?php

namespace Screenart\Musedock\Controllers\Tenant;

use Screenart\Musedock\View;
use Screenart\Musedock\Database;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Helpers\FileUploadValidator;

class ProfileController
{
    /**
     * Muestra el formulario de perfil
     */
    public function index()
    {
        $user = SessionSecurity::getAuthenticatedUser();

        if (!$user || $user['type'] !== 'admin') {
            flash('error', 'Acceso denegado.');
            header('Location: ' . admin_url('/login'));
            exit;
        }

        // Obtener datos actuales del admin desde la BD
        $pdo = Database::connect();
        $stmt = $pdo->prepare("SELECT id, name, email, avatar, bio, social_twitter, social_linkedin, social_github, social_website, author_page_enabled, author_slug, timezone, date_format FROM admins WHERE id = ?");
        $stmt->execute([$user['id']]);
        $admin = $stmt->fetch(\PDO::FETCH_OBJ);

        if (!$admin) {
            flash('error', 'Usuario no encontrado.');
            header('Location: ' . admin_url());
            exit;
        }

        return View::renderTenantAdmin('profile.index', [
            'title' => 'Mi Perfil',
            'user' => $admin
        ]);
    }

    /**
     * Guarda la zona horaria del perfil (vacío = la del sitio). Las fechas del panel se muestran en ella.
     */
    public function updateTimezone()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . admin_url('/profile'));
            exit;
        }
        $user = SessionSecurity::getAuthenticatedUser();
        if (!$user || $user['type'] !== 'admin') {
            flash('error', 'Acceso denegado.');
            header('Location: ' . admin_url('/login'));
            exit;
        }
        $tz = trim((string) ($_POST['timezone'] ?? ''));
        if ($tz !== '' && !in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            flash('error', 'Zona horaria no válida.');
            header('Location: ' . admin_url('/profile'));
            exit;
        }
        $df = trim((string) ($_POST['date_format'] ?? ''));
        if ($df !== '' && !array_key_exists($df, date_format_presets())) {
            flash('error', 'Formato de fecha no válido.');
            header('Location: ' . admin_url('/profile'));
            exit;
        }
        try {
            Database::connect()->prepare('UPDATE admins SET timezone = ?, date_format = ? WHERE id = ?')->execute([$tz !== '' ? $tz : null, $df !== '' ? $df : null, (int) $user['id']]);
            flash('success', 'Fecha y hora guardadas.');
        } catch (\Exception $e) {
            flash('error', 'No se pudo guardar la fecha y hora.');
        }
        header('Location: ' . admin_url('/profile'));
        exit;
    }

    /**
     * Actualiza el nombre del usuario
     */
    public function updateName()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('error', 'Método no permitido.');
            header('Location: ' . admin_url('/profile'));
            exit;
        }

        $user = SessionSecurity::getAuthenticatedUser();

        if (!$user || $user['type'] !== 'admin') {
            flash('error', 'Acceso denegado.');
            header('Location: ' . admin_url('/login'));
            exit;
        }

        $name = trim($_POST['name'] ?? '');

        if (empty($name)) {
            flash('error', 'El nombre es obligatorio.');
            header('Location: ' . admin_url('/profile'));
            exit;
        }

        $pdo = Database::connect();

        try {
            $stmt = $pdo->prepare("UPDATE admins SET name = ? WHERE id = ?");
            $stmt->execute([$name, $user['id']]);

            // Actualizar sesión
            $_SESSION['admin']['name'] = $name;

            flash('success', 'Nombre actualizado correctamente.');
            header('Location: ' . admin_url('/profile'));
            exit;

        } catch (\Exception $e) {
            flash('error', 'Error al actualizar el nombre: ' . $e->getMessage());
            header('Location: ' . admin_url('/profile'));
            exit;
        }
    }

    /**
     * Actualiza el email del usuario (requiere confirmación de contraseña)
     */
    public function updateEmail()
    {
        $actor=\Screenart\Musedock\Security\Content\Access::actor((int)tenant_id());
        if($actor['type']!=='admin')\Screenart\Musedock\Security\Content\Access::deny();
        \Screenart\Musedock\Security\Content\Access::csrf();
        $email=$_POST['email']??null;$password=$_POST['current_password']??null;
        if(!is_string($email)||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||!is_string($password))\Screenart\Musedock\Security\Content\Access::deny(422);
        $email=strtolower(trim($email));$db=Database::connect();$tenant=(int)$actor['tenant_id'];$db->beginTransaction();
        try {
            $q=$db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$q->execute([$tenant]);
            $q=$db->prepare('SELECT * FROM admins WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$actor['id'],$tenant]);$row=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$row||!password_verify($password,$row['password']))throw new \InvalidArgumentException('panel.error.current_password');
            $q=$db->prepare('SELECT 1 FROM admins WHERE LOWER(email)=? AND id<>?');$q->execute([$email,$actor['id']]);if($q->fetchColumn())throw new \InvalidArgumentException('panel.error.email');
            $changed=strcasecmp($email,$row['email'])!==0;
            if($changed){$db->prepare('UPDATE admins SET email=? WHERE id=? AND tenant_id=?')->execute([$email,$actor['id'],$tenant]);\Screenart\Musedock\Services\Panel\PanelAccountSecurity::revoke($db,$tenant,$row);}
            $db->commit();
            if($changed){\Screenart\Musedock\Services\Panel\PanelAccountSecurity::emailChanged($tenant,$row['email']);unset($_SESSION['admin']);}
            flash('success','Email actualizado correctamente.');header('Location: '.admin_url($changed?'login':'profile'));exit;
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();flash('error',$e instanceof \InvalidArgumentException?__($e->getMessage()):__('panel.error.save'));header('Location: '.admin_url('profile'));exit;}
    }

    /**
     * Actualiza la contraseña del usuario
     */
    public function updatePassword()
    {
        $actor=\Screenart\Musedock\Security\Content\Access::actor((int)tenant_id());
        if($actor['type']!=='admin')\Screenart\Musedock\Security\Content\Access::deny();
        \Screenart\Musedock\Security\Content\Access::csrf();$current=$_POST['current_password']??null;$password=$_POST['new_password']??null;
        if(!is_string($current)||!is_string($password)||strlen($password)<12||strlen($password)>4096||$password!==($_POST['confirm_password']??null))\Screenart\Musedock\Security\Content\Access::deny(422);
        $db=Database::connect();$tenant=(int)$actor['tenant_id'];$db->beginTransaction();
        try {
            $q=$db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$q->execute([$tenant]);$q=$db->prepare('SELECT * FROM admins WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$actor['id'],$tenant]);$row=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$row||!password_verify($current,$row['password']))throw new \InvalidArgumentException('panel.error.current_password');
            $db->prepare('UPDATE admins SET password=? WHERE id=? AND tenant_id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$actor['id'],$tenant]);\Screenart\Musedock\Services\Panel\PanelAccountSecurity::revoke($db,$tenant,$row);$db->commit();
            \Screenart\Musedock\Services\Panel\PanelAccountSecurity::emailChanged($tenant,$row['email'],true);unset($_SESSION['admin']);flash('success','Contraseña actualizada.');header('Location: '.admin_url('login'));exit;
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();flash('error',$e instanceof \InvalidArgumentException?__($e->getMessage()):__('panel.error.save'));header('Location: '.admin_url('profile'));exit;}
    }

    /**
     * Sube un nuevo avatar
     */
    public function uploadAvatar()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Método no permitido']);
            exit;
        }

        $user = SessionSecurity::getAuthenticatedUser();

        if (!$user || $user['type'] !== 'admin') {
            echo json_encode(['success' => false, 'error' => 'Acceso denegado']);
            exit;
        }

        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => 'No se recibió ningún archivo']);
            exit;
        }

        $file = $_FILES['avatar'];

        // 🔒 SECURITY: Validación robusta con FileUploadValidator
        // Previene: MIME spoofing, polyglot files, RCE
        $validation = FileUploadValidator::validateImage($file, 2 * 1024 * 1024);

        if (!$validation['valid']) {
            echo json_encode(['success' => false, 'error' => $validation['error']]);
            exit;
        }

        $pdo = Database::connect();

        try {
            // Obtener avatar actual
            $stmt = $pdo->prepare("SELECT avatar FROM admins WHERE id = ?");
            $stmt->execute([$user['id']]);
            $currentAvatar = $stmt->fetchColumn();

            // Crear directorio de avatares si no existe
            $avatarDir = APP_ROOT . '/storage/avatars';
            if (!is_dir($avatarDir)) {
                mkdir($avatarDir, 0755, true);
            }

            // Generar nombre seguro
            $extension = $validation['extension'];
            $filename = FileUploadValidator::generateSecureFilename($extension, 'avatar_admin_' . $user['id']);
            $destination = $avatarDir . '/' . $filename;

            // Mover archivo
            if (!move_uploaded_file($file['tmp_name'], $destination)) {
                throw new \Exception('Error al guardar el archivo.');
            }

            // Actualizar BD
            $stmt = $pdo->prepare("UPDATE admins SET avatar = ? WHERE id = ?");
            $stmt->execute([$filename, $user['id']]);

            // Eliminar avatar anterior si existe
            if ($currentAvatar && file_exists($avatarDir . '/' . $currentAvatar)) {
                unlink($avatarDir . '/' . $currentAvatar);
            }

            // Actualizar sesión
            $_SESSION['admin']['avatar'] = $filename;

            echo json_encode([
                'success' => true,
                'avatar_url' => admin_url('/avatar/' . $filename)
            ]);
            exit;

        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }

    /**
     * Elimina el avatar actual
     */
    public function deleteAvatar()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['success' => false, 'error' => 'Método no permitido']);
            exit;
        }

        $user = SessionSecurity::getAuthenticatedUser();

        if (!$user || $user['type'] !== 'admin') {
            echo json_encode(['success' => false, 'error' => 'Acceso denegado']);
            exit;
        }

        $pdo = Database::connect();

        try {
            // Obtener avatar actual
            $stmt = $pdo->prepare("SELECT avatar FROM admins WHERE id = ?");
            $stmt->execute([$user['id']]);
            $currentAvatar = $stmt->fetchColumn();

            if ($currentAvatar) {
                // Eliminar archivo
                $avatarPath = APP_ROOT . '/storage/avatars/' . $currentAvatar;
                if (file_exists($avatarPath)) {
                    unlink($avatarPath);
                }

                // Actualizar BD
                $stmt = $pdo->prepare("UPDATE admins SET avatar = NULL WHERE id = ?");
                $stmt->execute([$user['id']]);

                // Actualizar sesión
                $_SESSION['admin']['avatar'] = null;
            }

            echo json_encode(['success' => true]);
            exit;

        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }

    /**
     * Actualiza biografía y redes sociales
     */
    public function updateAuthor()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('error', 'Método no permitido.');
            header('Location: ' . admin_url('/profile'));
            exit;
        }

        $user = SessionSecurity::getAuthenticatedUser();
        if (!$user || $user['type'] !== 'admin') {
            flash('error', 'Acceso denegado.');
            header('Location: ' . admin_url('/login'));
            exit;
        }

        $bio = trim($_POST['bio'] ?? '');
        $socialTwitter = trim($_POST['social_twitter'] ?? '');
        $socialLinkedin = trim($_POST['social_linkedin'] ?? '');
        $socialGithub = trim($_POST['social_github'] ?? '');
        $socialWebsite = trim($_POST['social_website'] ?? '');

        // Sanitize URLs
        foreach (['socialTwitter', 'socialLinkedin', 'socialGithub', 'socialWebsite'] as $var) {
            $val = $$var;
            if ($val !== '' && !preg_match('#^https?://#i', $val)) {
                $$var = 'https://' . $val;
            }
        }

        $pdo = Database::connect();

        try {
            $stmt = $pdo->prepare("UPDATE admins SET bio = ?, social_twitter = ?, social_linkedin = ?, social_github = ?, social_website = ? WHERE id = ?");
            $stmt->execute([
                $bio ?: null,
                $socialTwitter ?: null,
                $socialLinkedin ?: null,
                $socialGithub ?: null,
                $socialWebsite ?: null,
                $user['id']
            ]);

            flash('success', 'Perfil de autor actualizado correctamente.');
        } catch (\Exception $e) {
            flash('error', 'Error al actualizar el perfil de autor: ' . $e->getMessage());
        }

        header('Location: ' . admin_url('/profile'));
        exit;
    }

    /**
     * Activa/desactiva la página pública de autor
     */
    public function toggleAuthorPage()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('error', 'Método no permitido.');
            header('Location: ' . admin_url('/profile'));
            exit;
        }

        $user = SessionSecurity::getAuthenticatedUser();
        if (!$user || $user['type'] !== 'admin') {
            flash('error', 'Acceso denegado.');
            header('Location: ' . admin_url('/login'));
            exit;
        }

        $enabled = (int)($_POST['author_page_enabled'] ?? 0);
        $pdo = Database::connect();

        try {
            // If enabling, ensure slug exists
            if ($enabled) {
                $stmt = $pdo->prepare("SELECT author_slug, name, tenant_id FROM admins WHERE id = ?");
                $stmt->execute([$user['id']]);
                $admin = $stmt->fetch(\PDO::FETCH_OBJ);

                if (empty($admin->author_slug)) {
                    $slug = \Screenart\Musedock\Models\Admin::generateSlug($admin->name, $admin->tenant_id);
                    $pdo->prepare("UPDATE admins SET author_slug = ?, author_page_enabled = 1 WHERE id = ?")
                        ->execute([$slug, $user['id']]);
                } else {
                    $pdo->prepare("UPDATE admins SET author_page_enabled = 1 WHERE id = ?")
                        ->execute([$user['id']]);
                }
            } else {
                $pdo->prepare("UPDATE admins SET author_page_enabled = 0 WHERE id = ?")
                    ->execute([$user['id']]);
            }

            flash('success', $enabled ? 'Página de autor activada.' : 'Página de autor desactivada.');
        } catch (\Exception $e) {
            flash('error', 'Error: ' . $e->getMessage());
        }

        header('Location: ' . admin_url('/profile'));
        exit;
    }

    /**
     * Cambia la dirección (slug) de la página pública de autor. Sin acentos ni espacios; única dentro del tenant.
     */
    public function updateAuthorSlug()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('error', 'Método no permitido.');
            header('Location: ' . admin_url('/profile'));
            exit;
        }

        $user = SessionSecurity::getAuthenticatedUser();
        if (!$user || $user['type'] !== 'admin') {
            flash('error', 'Acceso denegado.');
            header('Location: ' . admin_url('/login'));
            exit;
        }

        $slug = \Screenart\Musedock\Models\Admin::slugify((string)($_POST['author_slug'] ?? ''));
        if ($slug === '' || strlen($slug) > 180) {
            flash('error', 'La dirección no es válida: usa letras, números y guiones.');
            header('Location: ' . admin_url('/profile'));
            exit;
        }

        $pdo = Database::connect();
        try {
            $stmt = $pdo->prepare("SELECT tenant_id FROM admins WHERE id = ?");
            $stmt->execute([$user['id']]);
            $tenantId = $stmt->fetchColumn();

            $dup = $tenantId !== false && $tenantId !== null
                ? $pdo->prepare("SELECT 1 FROM admins WHERE tenant_id = ? AND author_slug = ? AND id <> ?")
                : $pdo->prepare("SELECT 1 FROM admins WHERE tenant_id IS NULL AND author_slug = ? AND id <> ?");
            $dup->execute($tenantId !== false && $tenantId !== null ? [$tenantId, $slug, $user['id']] : [$slug, $user['id']]);
            if ($dup->fetchColumn()) {
                flash('error', 'Esa dirección ya la usa otro autor de este sitio.');
            } else {
                $pdo->prepare("UPDATE admins SET author_slug = ? WHERE id = ?")->execute([$slug, $user['id']]);
                flash('success', 'Dirección de la página de autor actualizada: /author/' . $slug);
            }
        } catch (\Exception $e) {
            flash('error', 'Error: ' . $e->getMessage());
        }

        header('Location: ' . admin_url('/profile'));
        exit;
    }

    /**
     * Sirve el avatar del usuario (ruta privada)
     */
    public function serveAvatar($filename)
    {
        // 🔒 SECURITY: Validación estricta para prevenir path traversal
        $filename = basename($filename);

        // Validar que solo contenga caracteres seguros y coincida con el patrón esperado
        if (!preg_match('/^[a-zA-Z0-9_-]+\.(jpg|jpeg|png|gif|webp)$/i', $filename)) {
            header('HTTP/1.0 403 Forbidden');
            exit;
        }

        $avatarPath = APP_ROOT . '/storage/avatars/' . $filename;

        // Verificar que el path resultante está dentro del directorio permitido
        $realPath = realpath(dirname($avatarPath));
        $expectedPath = realpath(APP_ROOT . '/storage/avatars');

        if ($realPath !== $expectedPath || $realPath === false) {
            header('HTTP/1.0 403 Forbidden');
            exit;
        }

        if (!file_exists($avatarPath)) {
            header('HTTP/1.0 404 Not Found');
            exit;
        }

        // Obtener tipo MIME
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $avatarPath);
        finfo_close($finfo);

        // Enviar headers
        header('Content-Type: ' . $mimeType);
        header('Content-Length: ' . filesize($avatarPath));
        header('Cache-Control: public, max-age=31536000');

        // Enviar archivo
        readfile($avatarPath);
        exit;
    }
}
