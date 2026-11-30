<?php

namespace Screenart\Musedock\Controllers\Superadmin;

use Screenart\Musedock\View;
use Screenart\Musedock\Database;
use Screenart\Musedock\Security\PermissionManager;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Logger;
use Screenart\Musedock\Traits\RequiresPermission;

class UsersController
{
    use RequiresPermission;

    public function index()
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');
        $auth = SessionSecurity::getAuthenticatedUser();

        if (!$auth) {
            header('Location: /musedock/login');
            exit;
        }

        $userId = $auth['id'];
        $tenantId = $auth['tenant_id'];
        $isSuperadmin = $auth['type'] === 'super_admin' && ($_SESSION['super_admin']['role'] ?? '') === 'superadmin';

        if (!$isSuperadmin && !PermissionManager::userHasPermission($userId, 'users.view', $tenantId, $auth['type'] ?? null)) {
            flash('error', 'No tienes permisos para ver usuarios.');
            header('Location: /musedock/dashboard');
            exit;
        }

        // Obteniendo tenants para añadir información a los usuarios
        $tenantsData = Database::table('tenants')->get();
        $tenants = [];
        foreach ($tenantsData as $tenant) {
            $tenant = (array) $tenant;
            $tenants[$tenant['id']] = $tenant;
        }

        // Obteniendo usuarios
        $superAdmins = Database::table('super_admins')->get();
        $admins = Database::table('admins')->get();
        $users = Database::table('users')->get();

        // Convertir a arrays y añadir información de tenant
        $superAdmins = array_map(function($item) {
            return (array) $item;
        }, $superAdmins);
        
        $admins = array_map(function($item) use ($tenants) {
            $item = (array) $item;
            if (!empty($item['tenant_id']) && isset($tenants[$item['tenant_id']])) {
                $item['tenant_name'] = $tenants[$item['tenant_id']]['name'] ?? null;
                $item['tenant_domain'] = $tenants[$item['tenant_id']]['domain'] ?? null;
            }
            return $item;
        }, $admins);
        
        $users = array_map(function($item) use ($tenants) {
            $item = (array) $item;
            if (!empty($item['tenant_id']) && isset($tenants[$item['tenant_id']])) {
                $item['tenant_name'] = $tenants[$item['tenant_id']]['name'] ?? null;
                $item['tenant_domain'] = $tenants[$item['tenant_id']]['domain'] ?? null;
            }
            return $item;
        }, $users);

        // Obtener formatos de fecha y hora de las preferencias del sistema
        $dateFormat = setting('date_format', 'd/m/Y');
        $timeFormat = setting('time_format', 'H:i');

        return View::renderSuperadmin('users.index', [
            'title' => 'Usuarios del sistema',
            'superAdmins' => $superAdmins,
            'admins' => $admins,
            'users' => $users,
            'dateFormat' => $dateFormat,
            'timeFormat' => $timeFormat
        ]);
    }
   public function edit($id)
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');
        $auth = SessionSecurity::getAuthenticatedUser();

        if (!$auth) {
            header('Location: /musedock/login');
            exit;
        }

        $userId = $auth['id'];
        $tenantId = $auth['tenant_id'];
        $isSuperadmin = $auth['type'] === 'super_admin' && ($_SESSION['super_admin']['role'] ?? '') === 'superadmin';

        if (!$isSuperadmin && !PermissionManager::userHasPermission($userId, 'users.edit', $tenantId, $auth['type'] ?? null)) {
            flash('error', 'No tienes permisos para editar usuarios.');
            header('Location: /musedock/dashboard');
            exit;
        }

        $type = $_GET['type'] ?? 'admin';
        $table = match ($type) {
            'superadmin' => 'super_admins',
            'user'       => 'users',
            default      => 'admins'
        };

        $user = Database::table($table)->where('id', $id)->first();
        if (!$user) {
            flash('error', 'Usuario no encontrado.');
            header('Location: /musedock/users');
            exit;
        }

        // Mantener como objeto para compatibilidad con la vista de edición

        $roles = [];
        $userRoles = [];
        $tenants = [];
        $userRoleIds = [];
        $isRoot = false;

        // Para superadmin, verificar si tiene is_root
        if ($type === 'superadmin') {
            $isRoot = !empty($user->is_root ?? ($user['is_root'] ?? false));
            // Solo cargar roles si NO es root (is_root=0)
            if (!$isRoot) {
                $roles = Database::table('roles')->whereRaw('tenant_id IS NULL')->get();
                $userRoles = PermissionManager::getUserRolesWithType($id, 'super_admin', null);

                if (!empty($userRoles)) {
                    foreach ($userRoles as $role) {
                        $userRoleIds[] = $role->id ?? (is_array($role) ? $role['id'] : null);
                    }
                }
            }
        } else {
            $roles = Database::table('roles')->whereRaw('tenant_id IS NULL')->get();
            $userRoles = PermissionManager::getUserRolesWithType($id, $type, null);
            $tenants = Database::table('tenants')->get();

            // No convertimos a arrays aquí para mantener como objetos
            // Pero sí necesitamos los IDs de los roles como array
            if (!empty($userRoles)) {
                foreach ($userRoles as $role) {
                    $userRoleIds[] = $role->id ?? (is_array($role) ? $role['id'] : null);
                }
            }
        }

        // Obtener permisos disponibles agrupados por categoría según el tipo de usuario
        // - Superadmin: permisos con scope = 'superadmin'
        // - Admin/User: permisos con scope = 'tenant'
        if ($type === 'superadmin') {
            $groupedPermissions = \Screenart\Musedock\Helpers\PermissionHelper::getSuperadminPermissions();
        } else {
            $groupedPermissions = \Screenart\Musedock\Helpers\PermissionHelper::getTenantPermissions();
        }

        // Obtener permisos actuales del usuario
        // Asegurar tipos correctos para PostgreSQL compatibility
        $userTenantId = is_object($user) ? ($user->tenant_id ?? null) : ($user['tenant_id'] ?? null);
        $userTenantId = ($userTenantId !== null && $userTenantId !== '') ? (int)$userTenantId : null;
        $userPermissions = \Screenart\Musedock\Helpers\PermissionHelper::getUserPermissions((int)$id, $userTenantId, $type==='superadmin'?'super_admin':$type);

        return View::renderSuperadmin('users.edit', [
            'user'       => $user,
            'roles'      => $roles,
            'userRoles'  => $userRoleIds ?? [],
            'tenants'    => $tenants,
            'type'       => $type,
            'isRoot'     => $isRoot,
            'groupedPermissions' => $groupedPermissions,
            'userPermissions' => $userPermissions,
        ]);
    }
 public function update($id)
    {
        SessionSecurity::startSession();$this->checkPermission('users.manage');
        $actor=\Screenart\Musedock\Security\Content\Access::permission('users.manage',null,true);
        $type=$_GET['type']??'admin';if(!is_string($type))\Screenart\Musedock\Security\Content\Access::deny();
        try{(new \Screenart\Musedock\Services\Panel\ManagedAccounts(Database::connect()))->update((int)$id,$type,$_POST,$actor);}
        catch(\InvalidArgumentException $e){\Screenart\Musedock\Security\Content\Access::deny();}
        flash('success','Usuario actualizado correctamente.');header('Location: /musedock/users');exit;
    }

    /**
     * GET /musedock/users/invite — Invitar a alguien al panel de un sitio (tenant) con los roles de
     * ESE sitio (Colaborador, Redactor, Editor, Administrador…), sin entrar en su panel.
     * Usa el mismo flujo que el panel del sitio (PanelAccounts::invite): la cuenta nace con una
     * contraseña aleatoria que nadie conoce y la persona elige la suya desde un enlace de un solo
     * uso que caduca a las 72 h. El superadmin nunca ve ni escribe la contraseña.
     */
    /**
     * Invitar a un sitio solo existe con multi-tenant activo: sin él no hay sitios con panel propio.
     * Con $json responde 404 en JSON; si no, vuelve a la lista con un aviso.
     */
    private function requireMultiTenant(bool $json = false): void
    {
        if (multi_tenant_enabled()) {
            return;
        }
        if ($json) {
            http_response_code(404);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Multi-tenant desactivado']);
            exit;
        }
        flash('error', 'Invitar a un sitio solo está disponible con el modo multi-tenant activo.');
        header('Location: /musedock/users');
        exit;
    }

    public function invite()
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');
        $this->requireMultiTenant();
        $tenants = array_map(fn($t) => (array)$t, Database::table('tenants')->get());
        usort($tenants, fn($a, $b) => strcasecmp((string)($a['name'] ?? ''), (string)($b['name'] ?? '')));
        $selected = isset($_GET['tenant']) && is_scalar($_GET['tenant']) && ctype_digit((string)$_GET['tenant']) ? (int)$_GET['tenant'] : 0;
        return View::renderSuperadmin('users.invite', [
            'title' => 'Invitar al panel de un sitio',
            'tenants' => $tenants,
            'selectedTenant' => $selected,
        ]);
    }

    /** GET /musedock/users/tenant-roles/{tenant} — roles del sitio para el formulario de invitación (JSON). */
    public function tenantRoles($tenant)
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');
        $this->requireMultiTenant(true);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (!is_scalar($tenant) || !ctype_digit((string)$tenant) || !Database::table('tenants')->where('id', (int)$tenant)->exists()) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Sitio no encontrado']);
            exit;
        }
        $accounts = new \Screenart\Musedock\Services\Panel\PanelAccounts(Database::connect());
        $out = [];
        foreach ($accounts->roles((int)$tenant) as $r) {
            $label = (string)$r['name'];
            if (str_starts_with($label, 'panel.')) {
                $label = __($label);
            }
            $out[] = ['id' => (int)$r['id'], 'slug' => (string)$r['slug'], 'name' => $label, 'system' => (bool)$r['is_system']];
        }
        echo json_encode(['ok' => true, 'roles' => $out], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /** POST /musedock/users/invite — envía la invitación (CSRF + users.manage; reglas de PanelAccounts). */
    public function sendInvite()
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');
        $this->requireMultiTenant();
        $actor = \Screenart\Musedock\Security\Content\Access::permission('users.manage', null, true);
        $tenant = $_POST['tenant_id'] ?? '';
        if (!is_scalar($tenant) || !ctype_digit((string)$tenant) || !Database::table('tenants')->where('id', (int)$tenant)->exists()) {
            flash('error', 'Elige un sitio válido.');
            header('Location: /musedock/users/invite');
            exit;
        }
        $tenant = (int)$tenant;
        $roleIds = $_POST['role_ids'] ?? [];
        try {
            $result = (new \Screenart\Musedock\Services\Panel\PanelAccounts(Database::connect()))->invite($tenant, [
                'name' => $_POST['name'] ?? null,
                'email' => $_POST['email'] ?? null,
                'role_ids' => is_array($roleIds) ? $roleIds : [],
            ], $actor);
        } catch (\InvalidArgumentException $e) {
            $msg = $e->getMessage();
            flash('error', str_starts_with($msg, 'panel.') ? __($msg) : 'No se pudo crear la invitación.');
            header('Location: /musedock/users/invite?tenant=' . $tenant);
            exit;
        } catch (\Throwable $e) {
            Logger::error('Invitación de panel desde superadmin: ' . $e->getMessage());
            flash('error', 'No se pudo crear la invitación.');
            header('Location: /musedock/users/invite?tenant=' . $tenant);
            exit;
        }
        \Screenart\Musedock\Security\AuditLogger::log('panel.user.invited', 'INFO', ['tenant_id' => $tenant, 'admin_id' => $result['id'], 'by' => 'super_admin:' . ($actor['id'] ?? '?')]);
        flash($result['sent'] ? 'success' : 'warning', $result['sent']
            ? 'Invitación enviada. La persona elegirá su contraseña desde el enlace del correo (caduca en 72 h).'
            : 'Cuenta creada, pero el correo de invitación no se pudo enviar (revisa el SMTP del sitio). Puedes reenviarla desde la lista.');
        header('Location: /musedock/users');
        exit;
    }

    /** POST /musedock/users/{id}/resend-invitation — reenvía la invitación de una cuenta de sitio pendiente. */
    public function resendInvitation($id)
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');
        $this->requireMultiTenant();
        \Screenart\Musedock\Security\Content\Access::permission('users.manage', null, true);
        $row = is_scalar($id) && ctype_digit((string)$id) ? Database::table('admins')->where('id', (int)$id)->first() : null;
        $row = $row ? (array)$row : null;
        if (!$row || empty($row['tenant_id']) || ($row['panel_status'] ?? '') !== 'invited') {
            flash('error', 'Esa cuenta no tiene una invitación pendiente.');
            header('Location: /musedock/users');
            exit;
        }
        try {
            $sent = (new \Screenart\Musedock\Services\Panel\PanelAccounts(Database::connect()))->resend((int)$row['tenant_id'], (int)$row['id']);
        } catch (\Throwable $e) {
            $sent = false;
        }
        flash($sent ? 'success' : 'error', $sent ? 'Invitación reenviada (el enlace anterior deja de valer).' : 'No se pudo reenviar la invitación.');
        header('Location: /musedock/users');
        exit;
    }

       public function create()
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');
        $auth = SessionSecurity::getAuthenticatedUser();

        // Verificar si multi-tenant está habilitado
        $config = require APP_ROOT . '/config/config.php';
        $multiTenantEnabled = $config['multi_tenant_enabled'] ?? false;

        $tenants = [];
        if ($multiTenantEnabled) {
            $tenants = Database::table('tenants')->get();
            $tenants = array_map(function($item) {
                return (array) $item;
            }, $tenants);
        }

        $roles = Database::table('roles')->whereNull('tenant_id')->get();
        $roles = array_map(function($item) {
            return (array) $item;
        }, $roles);

        return View::renderSuperadmin('users.create', [
            'title' => 'Crear nuevo usuario',
            'tenants' => $tenants,
            'roles' => $roles,
            'multi_tenant_enabled' => $multiTenantEnabled
        ]);
    }

    /**
     * Almacena un nuevo usuario (admin o user)
     *
     * NOTA IMPORTANTE sobre permisos por defecto:
     * --------------------------------------------
     * Este método NO aplica automáticamente los permisos de /musedock/settings/tenant-defaults
     * cuando se crea un usuario aquí. Los permisos por defecto (tenant_default_settings)
     * SOLO se aplican cuando:
     *   - Se crea un NUEVO TENANT desde /musedock/tenants/create
     *   - Se crea un NUEVO TENANT desde /musedock/domain-manager/create
     *
     * Razón: Un usuario creado aquí puede ser:
     *   - Usuario global (sin tenant) → No aplican defaults de tenant
     *   - Usuario de tipo 'user' (no admin) → Permisos más limitados
     *   - Admin adicional de un tenant existente → El superadmin decide qué permisos darle
     *
     * Si se desea aplicar permisos por defecto a admins de tenant, se podría usar:
     *   TenantCreationService::setupExistingTenant($tenantId, $adminId)
     *
     * @see TenantCreationService para la lógica de permisos por defecto
     * @see /musedock/settings/tenant-defaults para configurar los defaults
     */
    public function store()
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');

        $name = $_POST['name'] ?? null;
        $email = $_POST['email'] ?? null;
        $password = $_POST['password'] ?? null;
        $type = $_POST['type'] ?? 'user';
        $tenant_id = $_POST['tenant_id'] ?? null;
        $roleIds = $_POST['roles'] ?? [];
        $actor=\Screenart\Musedock\Security\Content\Access::permission('users.manage',null,true);
        if(!is_array($roleIds)||count($roleIds)>20)\Screenart\Musedock\Security\Content\Access::deny();
        foreach($roleIds as $rid) {
            if(!is_scalar($rid)||!ctype_digit((string)$rid))\Screenart\Musedock\Security\Content\Access::deny();
            $q=Database::connect()->prepare('SELECT 1 FROM roles WHERE id=? AND tenant_id=?');$q->execute([$rid,$tenant_id]);if(!$q->fetchColumn())\Screenart\Musedock\Security\Content\Access::deny();
            $q=Database::connect()->prepare('SELECT p.slug FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?');$q->execute([$rid]);
            foreach($q->fetchAll(\PDO::FETCH_COLUMN) as $slug)if(!\Screenart\Musedock\Helpers\PermissionHelper::isSuperAdminRoot((int)$actor['id'])&&!\Screenart\Musedock\Helpers\PermissionHelper::superAdminCan((int)$actor['id'],$slug))\Screenart\Musedock\Security\Content\Access::deny();
        }

        if (!$name || !$email || !$password || !in_array($type, ['admin', 'user'])) {
            flash('error', 'Datos incompletos o inválidos.');
            header('Location: /musedock/users/create');
            exit;
        }

        // Comprobación de duplicado de email en ambas tablas
        $emailExistsInAdmins = Database::table('admins')->where('email', $email)->exists();
        $emailExistsInUsers  = Database::table('users')->where('email', $email)->exists();

        if ($emailExistsInAdmins || $emailExistsInUsers) {
            flash('error', 'El correo electrónico ya está en uso por otro usuario.');
            header('Location: /musedock/users/create');
            exit;
        }

        $data = [
            'name' => $name,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_BCRYPT),
            'tenant_id' => $tenant_id !== '' ? $tenant_id : null,
            'created_at' => date('Y-m-d H:i:s')
        ];

        // Los admins creados manualmente desde aquí NO son root del tenant
        // Solo el admin creado al crear el tenant es root (is_root_admin = 1)
        if ($type === 'admin') {
            $data['is_root_admin'] = 0;
        }

        try {
            $table = $type === 'admin' ? 'admins' : 'users';
            $userId = Database::table($table)->insertGetId($data);

            foreach ($roleIds as $roleId) {
                Database::table('user_roles')->insert([
                    'user_id' => $userId,
                    'user_type' => $type,
                    'role_id' => $roleId,
                    'tenant_id' => $tenant_id !== '' ? $tenant_id : null,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            }

            flash('success', 'Usuario creado correctamente.');
            header('Location: /musedock/users');
            exit;
        } catch (\Exception $e) {
            Logger::error("Error al crear usuario: " . $e->getMessage());
            flash('error', 'Error al crear usuario: ' . $e->getMessage());
            header('Location: /musedock/users/create');
            exit;
        }
    }
public function destroy($id)
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');
        $actor=\Screenart\Musedock\Security\Content\Access::permission('users.manage',null,true);if(!\Screenart\Musedock\Helpers\PermissionHelper::isSuperAdminRoot((int)$actor['id']))\Screenart\Musedock\Security\Content\Access::deny();

        $type = $_POST['type'] ?? 'user';

        if ($type === 'superadmin') {
            flash('error', 'No puedes eliminar superadmins desde el panel.');
            header('Location: /musedock/users');
            exit;
        }

        $table = $type === 'admin' ? 'admins' : 'users';
        $user = Database::table($table)->where('id', $id)->first();

        if (!$user) {
            flash('error', 'Usuario no encontrado.');
            header('Location: /musedock/users');
            exit;
        }

        if($type==='admin'&&!empty($user->is_root_admin??$user['is_root_admin']??false))\Screenart\Musedock\Security\Content\Access::deny();
        Database::table($table)->where('id', $id)->delete();
        Database::table('user_roles')->where('user_id', $id)->where('user_type', $type)->delete();

        flash('success', 'Usuario eliminado correctamente.');
        header('Location: /musedock/users');
        exit;
    }

    /**
     * Eliminar usuario con verificación de contraseña (AJAX)
     */
    public function destroyWithPassword($id)
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');
        $actor=\Screenart\Musedock\Security\Content\Access::permission('users.manage',null,true);if(!\Screenart\Musedock\Helpers\PermissionHelper::isSuperAdminRoot((int)$actor['id']))\Screenart\Musedock\Security\Content\Access::deny();

        header('Content-Type: application/json');

        // Obtener input JSON (puede venir del middleware CSRF o leerlo directamente)
        $input = $GLOBALS['_JSON_INPUT'] ?? json_decode(file_get_contents('php://input'), true) ?? [];

        // Validar CSRF
        $csrfToken = $input['_csrf'] ?? $_POST['_csrf'] ?? '';

        if (!validate_csrf($csrfToken)) {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'Token CSRF inválido']);
            exit;
        }

        $password = $input['password'] ?? '';
        $type = $input['type'] ?? 'user';

        if (empty($password)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'message' => 'La contraseña es requerida']);
            exit;
        }

        if ($type === 'superadmin') {
            http_response_code(403);
            echo json_encode(['success' => false, 'message' => 'No puedes eliminar superadmins desde el panel']);
            exit;
        }

        // Verificar contraseña del superadmin actual
        $auth = $_SESSION['super_admin'] ?? null;
        if (!$auth || empty($auth['id'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Sesión no válida']);
            exit;
        }

        // Obtener el hash de contraseña de la BD
        $pdo = Database::connect();
        $stmt = $pdo->prepare("SELECT password FROM super_admins WHERE id = ?");
        $stmt->execute([$auth['id']]);
        $superadmin = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$superadmin || !password_verify($password, $superadmin['password'])) {
            http_response_code(401);
            echo json_encode(['success' => false, 'message' => 'Contraseña incorrecta']);
            exit;
        }

        // Buscar el usuario a eliminar
        $table = $type === 'admin' ? 'admins' : 'users';
        $user = Database::table($table)->where('id', $id)->first();

        if (!$user) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Usuario no encontrado']);
            exit;
        }

        $userName = is_object($user) ? $user->name : $user['name'];

        try {
            if($type==='admin'&&!empty($user->is_root_admin??$user['is_root_admin']??false))\Screenart\Musedock\Security\Content\Access::deny();
        Database::table($table)->where('id', $id)->delete();
            Database::table('user_roles')->where('user_id', $id)->where('user_type', $type)->delete();

            Logger::log("Usuario eliminado: {$userName} (ID: {$id}, tipo: {$type})", 'INFO');

            echo json_encode([
                'success' => true,
                'message' => "Usuario '{$userName}' eliminado correctamente."
            ]);
            exit;

        } catch (\Exception $e) {
            Logger::log("Error al eliminar usuario: " . $e->getMessage(), 'ERROR');
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Error al eliminar el usuario']);
            exit;
        }
    }
}