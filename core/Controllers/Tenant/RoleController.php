<?php
namespace Screenart\Musedock\Controllers\Tenant;

use Screenart\Musedock\View;
use Screenart\Musedock\Database;
use Screenart\Musedock\Security\SessionSecurity;

use Screenart\Musedock\Traits\RequiresPermission;
class RoleController
{
    use RequiresPermission;

    private function describeRoles(array $roles): array
    {
        $db=Database::connect();$tenant=(int)tenant_id();
        $q=$db->prepare("SELECT DISTINCT rp.role_id,p.slug FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id JOIN roles r ON r.id=rp.role_id WHERE r.tenant_id=?");$q->execute([$tenant]);$slugs=[];
        foreach($q->fetchAll(\PDO::FETCH_ASSOC)as$row)$slugs[(int)$row['role_id']][]=$row['slug'];
        $q=$db->prepare("SELECT ur.role_id,COUNT(DISTINCT a.id) AS n FROM user_roles ur JOIN admins a ON a.id=ur.user_id JOIN roles r ON r.id=ur.role_id WHERE a.tenant_id=? AND r.tenant_id=? AND (ur.user_type='admin' OR ur.user_type IS NULL) AND (ur.tenant_id=? OR ur.tenant_id IS NULL) GROUP BY ur.role_id");$q->execute([$tenant,$tenant,$tenant]);$counts=$q->fetchAll(\PDO::FETCH_KEY_PAIR);
        foreach($roles as &$role){$role['permission_slugs']=$slugs[(int)$role['id']]??[];$role['summary']=\Screenart\Musedock\Services\Panel\PermissionCatalog::summary($role,$role['permission_slugs']);$role['account_count']=(int)($counts[$role['id']]??0);}unset($role);
        return $roles;
    }
    private function canEdit(array $role,array $actor): bool
    {
        if(($role['slug']??'')==='admin'||!userCan('roles.assign'))return false;
        try{(new \Screenart\Musedock\Services\Panel\RolePermissions(Database::connect()))->editable((int)tenant_id(),(int)$role['id'],$actor);return true;}catch(\InvalidArgumentException $e){return false;}
    }

	/**
 * Muestra el listado de roles del tenant actual
 */
public function index()
{
    SessionSecurity::startSession();
        $this->checkPermission('users.manage');
    $db = Database::connect();
    $tenantId = tenant_id();

    // Obtener todos los roles del tenant
    $stmt = $db->prepare("SELECT * FROM roles WHERE tenant_id = :tenant_id ORDER BY name");
    $stmt->execute(['tenant_id' => $tenantId]);
    $roles = $this->describeRoles($stmt->fetchAll(\PDO::FETCH_ASSOC));

    return View::renderTenant('roles.index', ['roles' => $roles]);
}

    /**
     * Muestra el formulario de asignación de permisos a un rol
     */
    public function permissions($id)
    {
        SessionSecurity::startSession();
        $this->checkPermission('users.manage');

        $db = Database::connect();
        $tenantId = tenant_id();

        // Obtener el rol
        $stmt = $db->prepare("SELECT * FROM roles WHERE id = :id AND tenant_id = :tenant_id");
        $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $role = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$role) {
            flash('error', 'Rol no encontrado.');
            header("Location: " . admin_url('users'));
            exit;
        }

        // Obtener todos los permisos
        $permissions=\Screenart\Musedock\Services\Panel\PermissionCatalog::tenantRows($db,(int)$tenantId);

        // Obtener los permisos ya asignados a este rol
        $stmt = $db->prepare("SELECT permission_id FROM role_permissions WHERE role_id = :role_id");
        $stmt->execute(['role_id' => $id]);
        $assigned = array_column($stmt->fetchAll(), 'permission_id');

        $actor=SessionSecurity::getAuthenticatedUser();$role=$this->describeRoles([$role])[0];$canEdit=$this->canEdit($role,$actor);
        return View::renderTenant('roles.permissions', [
            'role' => $role,
            'permissions' => $permissions,
            'assigned' => $assigned,
            'canEdit' => $canEdit,
        ]);
    }

    /**
     * Guarda los permisos seleccionados para un rol
     */
    public function savePermissions($id)
    {
        $actor=\Screenart\Musedock\Security\Content\Access::permission('roles.assign',(int)tenant_id(),true);
        $this->checkPermission('users.manage');
        try { (new \Screenart\Musedock\Services\Panel\RolePermissions(Database::connect()))->save((int)tenant_id(),[(string)$id=>$_POST['permissions']??[]],$actor); }
        catch(\InvalidArgumentException $e) { if($e->getMessage()==='panel.error.admin_role'){flash('error',__('panel.error.admin_role'));header('Location: '.admin_url('roles/'.(int)$id.'/permissions'));exit;} \Screenart\Musedock\Security\Content\Access::deny(); }
        flash('success','Permisos actualizados correctamente.');header('Location: '.admin_url('roles/'.$id.'/permissions'));exit;
    }

	public function permissionsPanel()
{
    SessionSecurity::startSession();
        $this->checkPermission('users.manage');
    $db = Database::connect();
    $tenantId = tenant_id();

    // Obtener todos los roles del tenant
    $roles = $db->prepare("SELECT * FROM roles WHERE tenant_id = :tenant_id ORDER BY name");
    $roles->execute(['tenant_id' => $tenantId]);
    $roles = $this->describeRoles($roles->fetchAll(\PDO::FETCH_ASSOC));

    // Obtener todos los permisos
    $permissions=\Screenart\Musedock\Services\Panel\PermissionCatalog::tenantRows($db,(int)$tenantId);

    // Obtener todos los role_permissions
    // Auditoría 2026-10-05: solo los permisos de los roles de este tenant
    $rolePermsStmt = $db->prepare("SELECT rp.* FROM role_permissions rp JOIN roles r ON r.id = rp.role_id WHERE r.tenant_id = :tenant_id");
    $rolePermsStmt->execute(['tenant_id' => $tenantId]);
    $rolePermsRaw = $rolePermsStmt->fetchAll(\PDO::FETCH_ASSOC);

    // Agrupar permisos por rol_id
    $rolePermissions = [];
    foreach ($rolePermsRaw as $row) {
        $rolePermissions[$row['role_id']][] = $row['permission_id'];
    }

    $actor=SessionSecurity::getAuthenticatedUser();$editableRoles=[];$service=new \Screenart\Musedock\Services\Panel\RolePermissions($db);
    foreach($roles as $role)if($this->canEdit($role,$actor))$editableRoles[]=(int)$role['id'];
    return View::renderTenant('roles.permissions-matrix', [
        'editableRoles'=>$editableRoles,
        'roles' => $roles,
        'permissions' => $permissions,
        'rolePermissions' => $rolePermissions,
    ]);
}
	
    public function savePermissionsPanel()
    {
        $actor=\Screenart\Musedock\Security\Content\Access::permission('roles.assign',(int)tenant_id(),true);
        $this->checkPermission('users.manage');
        $submitted=$_POST['permissions']??[];$roles=$_POST['role_ids']??[];
        if(!is_array($submitted)||!is_array($roles)||count($roles)>500) \Screenart\Musedock\Security\Content\Access::deny();
        foreach($roles as $id) { if(!is_scalar($id)||!ctype_digit((string)$id)) \Screenart\Musedock\Security\Content\Access::deny();$submitted[$id]=$submitted[$id]??[]; }
        try { (new \Screenart\Musedock\Services\Panel\RolePermissions(Database::connect()))->save((int)tenant_id(),$submitted,$actor); }
        catch(\InvalidArgumentException $e) { if($e->getMessage()==='panel.error.admin_role'){flash('error',__('panel.error.admin_role'));header('Location: '.admin_url('roles/permissions'));exit;} \Screenart\Musedock\Security\Content\Access::deny(); }
        flash('success','Permisos actualizados correctamente.');header('Location: '.admin_url('roles/permissions'));exit;
    }

	/**
 * Muestra el formulario para crear un nuevo rol
 */
public function create()
{
    SessionSecurity::startSession();
        $this->checkPermission('users.manage');
    return View::renderTenant('roles.create');
}

/**
 * Almacena un nuevo rol en la base de datos
 */
public function store()
{
    $actor=\Screenart\Musedock\Security\Content\Access::permission('roles.create',(int)tenant_id(),true);$this->checkPermission('users.manage');
    try { (new \Screenart\Musedock\Services\Panel\RolePermissions(Database::connect()))->metadata((int)tenant_id(),null,$_POST,$actor); }
    catch(\InvalidArgumentException $e) { \Screenart\Musedock\Security\Content\Access::deny(); }
    header('Location: '.admin_url('roles'));exit;
}

	/**
 * Muestra el formulario para editar un rol existente
 */
public function edit($id)
{
    SessionSecurity::startSession();
        $this->checkPermission('users.manage');
    $db = Database::connect();
    $tenantId = tenant_id();

    // Obtener el rol
    $stmt = $db->prepare("SELECT * FROM roles WHERE id = :id AND tenant_id = :tenant_id");
    $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);
    $role = $stmt->fetch(\PDO::FETCH_ASSOC);

    if (!$role) {
        flash('error', 'Rol no encontrado.');
        header("Location: " . admin_url('roles'));
        exit;
    }

    // Obtener todos los permisos
    $permissions=\Screenart\Musedock\Services\Panel\PermissionCatalog::tenantRows($db,(int)$tenantId);

    // Obtener los permisos ya asignados a este rol
    $stmt = $db->prepare("SELECT permission_id FROM role_permissions WHERE role_id = :role_id");
    $stmt->execute(['role_id' => $id]);
    $assigned = array_column($stmt->fetchAll(), 'permission_id');

    $role=$this->describeRoles([$role])[0];
    return View::renderTenant('roles.edit', [
        'role' => $role,
        'permissions' => $permissions,
        'assigned' => $assigned,
    ]);
}

/**
 * Actualiza un rol existente en la base de datos
 */
public function update($id)
{
    $actor=\Screenart\Musedock\Security\Content\Access::permission('roles.edit',(int)tenant_id(),true);$this->checkPermission('users.manage');
    try { (new \Screenart\Musedock\Services\Panel\RolePermissions(Database::connect()))->metadata((int)tenant_id(),(int)$id,$_POST,$actor); }
    catch(\InvalidArgumentException $e) { if($e->getMessage()==='panel.error.admin_role'){flash('error',__('panel.error.admin_role'));header('Location: '.admin_url('roles'));exit;} \Screenart\Musedock\Security\Content\Access::deny(); }
    header('Location: '.admin_url('roles'));exit;
}
}
