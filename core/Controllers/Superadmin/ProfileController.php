<?php

namespace Screenart\Musedock\Controllers\Superadmin;

use Screenart\Musedock\View;
use Screenart\Musedock\Database;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Services\Notifications\NotificationCenter;

class ProfileController
{
    /**
     * Obtiene la tabla de BD según el tipo de usuario
     */
    private function getTableByUserType($type)
    {
        switch ($type) {
            case 'super_admin':
                return 'super_admins';
            case 'admin':
                return 'admins';
            case 'user':
                return 'users';
            default:
                return null;
        }
    }

    /**
     * Obtiene la clave de sesión según el tipo de usuario
     */
    private function getSessionKeyByUserType($type)
    {
        switch ($type) {
            case 'super_admin':
                return 'super_admin';
            case 'admin':
                return 'admin';
            case 'user':
                return 'user';
            default:
                return null;
        }
    }
    /**
     * Muestra el formulario de perfil
     */
    public function index()
    {
        $user = SessionSecurity::getAuthenticatedUser();

        if (!$user) {
            flash('error', 'Debes iniciar sesión.');
            header('Location: /musedock/login');
            exit;
        }

        // Obtener datos del usuario según su tipo
        $pdo = Database::connect();
        $userData = null;

        switch ($user['type']) {
            case 'super_admin':
                $stmt = $pdo->prepare("SELECT id, name, email, avatar, timezone, date_format FROM super_admins WHERE id = ?");
                $stmt->execute([$user['id']]);
                $userData = $stmt->fetch(\PDO::FETCH_OBJ);
                break;

            case 'admin':
                $stmt = $pdo->prepare("SELECT id, name, email, avatar, timezone, date_format FROM admins WHERE id = ?");
                $stmt->execute([$user['id']]);
                $userData = $stmt->fetch(\PDO::FETCH_OBJ);
                break;

            case 'user':
                $stmt = $pdo->prepare("SELECT id, name, email, avatar FROM users WHERE id = ?");
                $stmt->execute([$user['id']]);
                $userData = $stmt->fetch(\PDO::FETCH_OBJ);
                break;

            default:
                flash('error', 'Tipo de usuario no válido.');
                header('Location: /musedock/login');
                exit;
        }

        if (!$userData) {
            flash('error', 'Usuario no encontrado.');
            header('Location: /musedock');
            exit;
        }

        return View::renderSuperadmin('profile.index', [
            'title' => 'Mi Perfil',
            'user' => $userData,
            'userType' => $user['type'],
            'noticeLocale' => $user['type'] === 'super_admin' ? NotificationCenter::superadminLocale((int) $user['id']) : null,
            'noticeLocales' => NotificationCenter::LOCALES,
        ]);
    }

    /** Idioma en que este superadmin recibe los avisos de la plataforma (Ajustes → Avisos). */
    public function updateLocale()
    {
        $user = SessionSecurity::getAuthenticatedUser();
        if (!$user || $user['type'] !== 'super_admin' || $_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('error', 'No permitido.');
            header('Location: /musedock/profile');
            exit;
        }
        NotificationCenter::setSuperadminLocale((int) $user['id'], (string) ($_POST['locale'] ?? 'es'));
        flash('success', 'Idioma de los avisos guardado.');
        header('Location: /musedock/profile');
        exit;
    }

    /**
     * Guarda la zona horaria del perfil (vacío = la del sitio). Las fechas del panel se muestran en ella.
     */
    public function updateTimezone()
    {
        $user = SessionSecurity::getAuthenticatedUser();
        $table = ['super_admin' => 'super_admins', 'admin' => 'admins'][$user['type'] ?? ''] ?? null;
        if (!$user || $_SERVER['REQUEST_METHOD'] !== 'POST' || $table === null) {
            flash('error', 'Acceso denegado.');
            header('Location: /musedock/profile');
            exit;
        }
        $tz = trim((string) ($_POST['timezone'] ?? ''));
        if ($tz !== '' && !in_array($tz, \DateTimeZone::listIdentifiers(), true)) {
            flash('error', 'Zona horaria no válida.');
            header('Location: /musedock/profile');
            exit;
        }
        $df = trim((string) ($_POST['date_format'] ?? ''));
        if ($df !== '' && !array_key_exists($df, date_format_presets())) {
            flash('error', 'Formato de fecha no válido.');
            header('Location: /musedock/profile');
            exit;
        }
        try {
            Database::connect()->prepare("UPDATE {$table} SET timezone = ?, date_format = ? WHERE id = ?")->execute([$tz !== '' ? $tz : null, $df !== '' ? $df : null, (int) $user['id']]);
            flash('success', 'Fecha y hora guardadas.');
        } catch (\Exception $e) {
            flash('error', 'No se pudo guardar la fecha y hora.');
        }
        header('Location: /musedock/profile');
        exit;
    }

    /**
     * Actualiza el nombre del usuario
     */
    public function updateName()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            flash('error', 'Método no permitido.');
            header('Location: /musedock/profile');
            exit;
        }

        $user = SessionSecurity::getAuthenticatedUser();

        if (!$user) {
            flash('error', 'Debes iniciar sesión.');
            header('Location: /musedock/login');
            exit;
        }

        $name = trim($_POST['name'] ?? '');

        if (empty($name)) {
            flash('error', 'El nombre es obligatorio.');
            header('Location: /musedock/profile');
            exit;
        }

        $table = $this->getTableByUserType($user['type']);
        $sessionKey = $this->getSessionKeyByUserType($user['type']);

        if (!$table || !$sessionKey) {
            flash('error', 'Tipo de usuario no válido.');
            header('Location: /musedock/login');
            exit;
        }

        $pdo = Database::connect();

        try {
            $stmt = $pdo->prepare("UPDATE {$table} SET name = ? WHERE id = ?");
            $stmt->execute([$name, $user['id']]);

            // Actualizar sesión
            $_SESSION[$sessionKey]['name'] = $name;

            flash('success', 'Nombre actualizado correctamente.');
            header('Location: /musedock/profile');
            exit;

        } catch (\Exception $e) {
            flash('error', 'Error al actualizar el nombre: ' . $e->getMessage());
            header('Location: /musedock/profile');
            exit;
        }
    }

    /**
     * Actualiza el email del usuario (requiere confirmación de contraseña)
     */
    public function updateEmail() { $this->credential(false); }
    public function updatePassword() { $this->credential(true); }
    private function credential(bool $passwordOnly): void
    {
        $actor=\Screenart\Musedock\Security\Content\Access::actor(null);\Screenart\Musedock\Security\Content\Access::csrf();$current=$_POST['current_password']??null;
        $value=$passwordOnly?($_POST['new_password']??null):($_POST['email']??null);
        if(!is_string($current)||!is_string($value)||($passwordOnly?(strlen($value)<12||strlen($value)>4096||$value!==($_POST['confirm_password']??null)):(strlen($value)>254||!filter_var($value,FILTER_VALIDATE_EMAIL))))\Screenart\Musedock\Security\Content\Access::deny(422);
        $db=Database::connect();$db->beginTransaction();
        try {
            $q=$db->prepare('SELECT * FROM super_admins WHERE id=? FOR UPDATE');$q->execute([$actor['id']]);$row=$q->fetch(\PDO::FETCH_ASSOC);if(!$row||!password_verify($current,$row['password']))throw new \InvalidArgumentException('panel.error.current_password');
            if(!$passwordOnly)foreach(['admins','users','super_admins'] as $table){$q=$db->prepare('SELECT 1 FROM '.$table.' WHERE LOWER(email)=? AND id<>?');$q->execute([strtolower(trim($value)),$table==='super_admins'?$actor['id']:0]);if($q->fetchColumn())throw new \InvalidArgumentException('panel.error.email');}
            $column=$passwordOnly?'password':'email';$value=$passwordOnly?password_hash($value,PASSWORD_DEFAULT):strtolower(trim($value));
            $db->prepare('UPDATE super_admins SET '.$column.'=? WHERE id=?')->execute([$value,$actor['id']]);\Screenart\Musedock\Services\Panel\PanelAccountSecurity::revoke($db,null,$row,'super_admin');$db->commit();
            \Screenart\Musedock\Services\Panel\PanelAccountSecurity::emailChanged(null,$row['email'],$passwordOnly);unset($_SESSION['super_admin']);flash('success','Cuenta actualizada.');header('Location: /musedock/login');exit;
        }catch(\Throwable $e){if($db->inTransaction())$db->rollBack();flash('error',$e instanceof \InvalidArgumentException?__($e->getMessage()):__('panel.error.save'));header('Location: /musedock/profile');exit;}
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

        if (!$user) {
            echo json_encode(['success' => false, 'error' => 'Debes iniciar sesión']);
            exit;
        }

        if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
            echo json_encode(['success' => false, 'error' => 'No se recibió ningún archivo']);
            exit;
        }

        $file = $_FILES['avatar'];
        $allowedTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
        $maxSize = 2 * 1024 * 1024; // 2MB

        // Validar tipo
        if (!in_array($file['type'], $allowedTypes)) {
            echo json_encode(['success' => false, 'error' => 'Tipo de archivo no permitido. Solo JPG, PNG o GIF.']);
            exit;
        }

        // Validar tamaño
        if ($file['size'] > $maxSize) {
            echo json_encode(['success' => false, 'error' => 'El archivo es muy grande. Máximo 2MB.']);
            exit;
        }

        $table = $this->getTableByUserType($user['type']);
        $sessionKey = $this->getSessionKeyByUserType($user['type']);

        if (!$table || !$sessionKey) {
            echo json_encode(['success' => false, 'error' => 'Tipo de usuario no válido']);
            exit;
        }

        $pdo = Database::connect();

        try {
            // Obtener avatar actual
            $stmt = $pdo->prepare("SELECT avatar FROM {$table} WHERE id = ?");
            $stmt->execute([$user['id']]);
            $currentAvatar = $stmt->fetchColumn();

            // Crear directorio de avatares si no existe
            $avatarDir = APP_ROOT . '/storage/avatars';
            if (!is_dir($avatarDir)) {
                mkdir($avatarDir, 0755, true);
            }

            // Generar nombre único
            $extension = pathinfo($file['name'], PATHINFO_EXTENSION);
            $filename = 'avatar_' . $user['type'] . '_' . $user['id'] . '_' . time() . '.' . $extension;
            $destination = $avatarDir . '/' . $filename;

            // Mover archivo
            if (!move_uploaded_file($file['tmp_name'], $destination)) {
                throw new \Exception('Error al guardar el archivo.');
            }

            // Actualizar BD
            $stmt = $pdo->prepare("UPDATE {$table} SET avatar = ? WHERE id = ?");
            $stmt->execute([$filename, $user['id']]);

            // Eliminar avatar anterior si existe
            if ($currentAvatar && file_exists($avatarDir . '/' . $currentAvatar)) {
                unlink($avatarDir . '/' . $currentAvatar);
            }

            // Actualizar sesión
            $_SESSION[$sessionKey]['avatar'] = $filename;

            echo json_encode([
                'success' => true,
                'avatar_url' => '/musedock/avatar/' . $filename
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

        if (!$user) {
            echo json_encode(['success' => false, 'error' => 'Debes iniciar sesión']);
            exit;
        }

        $table = $this->getTableByUserType($user['type']);
        $sessionKey = $this->getSessionKeyByUserType($user['type']);

        if (!$table || !$sessionKey) {
            echo json_encode(['success' => false, 'error' => 'Tipo de usuario no válido']);
            exit;
        }

        $pdo = Database::connect();

        try {
            // Obtener avatar actual
            $stmt = $pdo->prepare("SELECT avatar FROM {$table} WHERE id = ?");
            $stmt->execute([$user['id']]);
            $currentAvatar = $stmt->fetchColumn();

            if ($currentAvatar) {
                // Eliminar archivo
                $avatarPath = APP_ROOT . '/storage/avatars/' . $currentAvatar;
                if (file_exists($avatarPath)) {
                    unlink($avatarPath);
                }

                // Actualizar BD
                $stmt = $pdo->prepare("UPDATE {$table} SET avatar = NULL WHERE id = ?");
                $stmt->execute([$user['id']]);

                // Actualizar sesión
                $_SESSION[$sessionKey]['avatar'] = null;
            }

            echo json_encode(['success' => true]);
            exit;

        } catch (\Exception $e) {
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            exit;
        }
    }

    /**
     * Sirve el avatar del usuario (ruta privada)
     */
    public function serveAvatar($filename)
    {
        $avatarPath = APP_ROOT . '/storage/avatars/' . basename($filename);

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
