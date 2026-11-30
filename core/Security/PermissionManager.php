<?php
namespace Screenart\Musedock\Security;

use Screenart\Musedock\Database;

class PermissionManager
{
    public static function userHasRole(int $userId, string $roleName, ?int $tenantId, string $userType = 'admin'): bool
    {
        foreach (self::getUserRolesWithType($userId, $userType, $tenantId) as $role) {
            if ($role['name'] === $roleName) return true;
        }
        return false;
    }

public static function userHasPermission(?int $userId,string $permissionSlug,?int $tenantId,?string $userType=null): bool
{
    return $userId!==null && self::userHasPermissionWithType($userId,$userType??'admin',$permissionSlug,$tenantId);
}

    public static function getUserPermissions(int $userId,?int $tenantId): array
    {
        return \Screenart\Musedock\Helpers\PermissionHelper::getUserPermissions($userId,$tenantId,'admin');
    }

    public static function getUserRoles(int $userId, ?int $tenantId): array
    {
        return self::getUserRolesWithType($userId, 'admin', $tenantId);
    }

    // Los siguientes métodos no necesitan modificaciones
    public static function assignRoleToUser(int $userId, int $roleId): bool
    {
        try {
            $db = Database::connect();
            $stmt = $db->prepare("
                INSERT INTO user_roles (user_id, role_id)
                VALUES (:user_id, :role_id)
                ON DUPLICATE KEY UPDATE user_id = user_id
            ");

            return $stmt->execute([
                'user_id' => $userId,
                'role_id' => $roleId
            ]);
        } catch (\Exception $e) {
            error_log("Error al asignar rol: " . $e->getMessage());
            return false;
        }
    }

    public static function revokeRoleFromUser(int $userId, int $roleId): bool
    {
        try {
            $db = Database::connect();
            $stmt = $db->prepare("
                DELETE FROM user_roles
                WHERE user_id = :user_id AND role_id = :role_id
            ");

            return $stmt->execute([
                'user_id' => $userId,
                'role_id' => $roleId
            ]);
        } catch (\Exception $e) {
            error_log("Error al revocar rol: " . $e->getMessage());
            return false;
        }
    }

    public static function roleExists(string $roleName, int $tenantId): bool
    {
        $db = Database::connect();
        $stmt = $db->prepare("
            SELECT COUNT(*) FROM roles
            WHERE name = :name
            AND tenant_id = :tenant_id
        ");

        $stmt->execute([
            'name' => $roleName,
            'tenant_id' => $tenantId
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    public static function createRole(string $name, string $description, int $tenantId): int
    {
        $db = Database::connect();
        $stmt = $db->prepare("
            INSERT INTO roles (name, description, tenant_id, is_system)
            VALUES (:name, :description, :tenant_id, 0)
        ");

        $stmt->execute([
            'name' => $name,
            'description' => $description,
            'tenant_id' => $tenantId
        ]);

        return (int)$db->lastInsertId();
    }

    public static function assignPermissionsToRole(int $roleId,array $permissionIds): bool
    {
        $db=Database::connect();$db->beginTransaction();
        try {
            $q=$db->prepare('SELECT * FROM roles WHERE id=? FOR UPDATE');$q->execute([$roleId]);$role=$q->fetch(\PDO::FETCH_ASSOC);
            if(!$role || ($role['tenant_id']!==null && $role['slug']==='admin'))throw new \InvalidArgumentException('Protected role');
            $ids=[];foreach($permissionIds as$id){if(!is_scalar($id)||!ctype_digit((string)$id)||(int)$id<1)throw new \InvalidArgumentException('Invalid permission');$ids[]=(int)$id;}$ids=array_unique($ids);
            foreach($ids as$id){$q=$db->prepare('SELECT scope FROM permissions WHERE id=? AND tenant_id IS NULL');$q->execute([$id]);$scope=$q->fetchColumn();if(!$scope||($role['tenant_id']!==null&&$scope!=='tenant'))throw new \InvalidArgumentException('Invalid scope');}
            if($role['tenant_id']!==null){$q=$db->prepare("SELECT rp.permission_id FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.scope='superadmin'");$q->execute([$roleId]);$ids=array_unique(array_merge($ids,$q->fetchAll(\PDO::FETCH_COLUMN)));}
            $db->prepare('DELETE FROM role_permissions WHERE role_id=?')->execute([$roleId]);
            foreach($ids as$id)$db->prepare('INSERT INTO role_permissions(role_id,permission_id,tenant_id) VALUES(?,?,?)')->execute([$roleId,$id,$role['tenant_id']]);
            $db->commit();\Screenart\Musedock\Helpers\PermissionHelper::clearCache();return true;
        }catch(\Throwable$e){if($db->inTransaction())$db->rollBack();error_log('Role permissions rejected: '.get_class($e));return false;}
    }

    public static function getAllPermissions(): array
    {
        $db = Database::connect();
        $stmt = $db->query("
            SELECT id, name, description, category 
            FROM permissions 
            ORDER BY category, name
        ");

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    public static function getRolePermissions(int $roleId): array
    {
        $db = Database::connect();
        $stmt = $db->prepare("
            SELECT p.id, p.name, p.description 
            FROM permissions p
            JOIN role_permissions rp ON p.id = rp.permission_id
            WHERE rp.role_id = :role_id
        ");

        $stmt->execute(['role_id' => $roleId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
    public static function getUserRolesWithType(int $userId, string $userType, ?int $tenantId): array
    {
        if ($userType === 'superadmin') $userType = 'super_admin';
        $tables = ['admin' => 'admins', 'user' => 'users', 'super_admin' => 'super_admins'];
        if (!isset($tables[$userType])) return [];
        if ($userType === 'super_admin' && $tenantId !== null) return [];
        $db = Database::connect();
        $identitySql = 'SELECT 1 FROM ' . $tables[$userType] . ' WHERE id=?';
        $params = [$userId];
        if ($userType !== 'super_admin') {
            $identitySql .= $tenantId === null ? ' AND tenant_id IS NULL' : ' AND tenant_id=?';
            if ($tenantId !== null) $params[] = $tenantId;
        }
        $q = $db->prepare($identitySql);
        $q->execute($params);
        if (!$q->fetchColumn()) return [];

        // Numeric IDs overlap between admins, users and super_admins. Legacy untyped
        // role assignments belong only to admins, never to every matching identity.
        $typeSql = $userType === 'admin'
            ? "(ur.user_type='admin' OR ur.user_type IS NULL)"
            : ($userType === 'super_admin' ? "ur.user_type IN ('super_admin','superadmin')" : "ur.user_type='user'");
        $scopeSql = $tenantId === null
            ? 'ur.tenant_id IS NULL AND r.tenant_id IS NULL'
            : '(ur.tenant_id=? OR ur.tenant_id IS NULL) AND (r.tenant_id=? OR r.tenant_id IS NULL)';
        $stmt = $db->prepare('SELECT r.id,r.name,r.description FROM roles r JOIN user_roles ur ON r.id=ur.role_id WHERE ur.user_id=? AND ' . $typeSql . ' AND ' . $scopeSql);
        $stmt->execute($tenantId === null ? [$userId] : [$userId, $tenantId, $tenantId]);
        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }
public static function getUserPermissionsWithType(int $id,string $type,?int $tenant): array
{
    return \Screenart\Musedock\Helpers\PermissionHelper::getUserPermissions($id,$tenant,$type==='superadmin'?'super_admin':$type);
}
public static function userHasPermissionWithType(int $userId, string $userType, string $permissionSlug, ?int $tenantId): bool
{
    // Super admins: sus propios permisos (nunca buscar su ID en tablas de admins/users)
    if ($userType === 'super_admin' || $userType === 'superadmin') {
        return \Screenart\Musedock\Helpers\PermissionHelper::isSuperAdminRoot($userId)
            || \Screenart\Musedock\Helpers\PermissionHelper::superAdminCan($userId, $permissionSlug);
    }

    if (!in_array($userType, ['admin', 'user'], true)) {
        return false;
    }

    if($userType==='admin'&&$tenantId!==null&&\Screenart\Musedock\Helpers\PermissionHelper::isTenantRootAdmin($userId,$tenantId))return true;
    return \Screenart\Musedock\Helpers\PermissionHelper::userCan($userId,$permissionSlug,$tenantId,$userType);
}

/**
 * Permiso heredado de roles asignados a ese usuario y ese tipo de usuario.
 */
private static function roleGrants(int $userId, string $userType, string $permissionSlug, ?int $tenantId): bool
{
    $db = Database::connect();
    $stmt = $db->prepare("
        SELECT COUNT(*)
        FROM user_roles ur
        JOIN roles r ON ur.role_id = r.id
        JOIN role_permissions rp ON rp.role_id = r.id
        JOIN permissions p ON rp.permission_id = p.id
        WHERE ur.user_id = :user_id
        AND ur.user_type = :user_type
        AND p.slug = :permission_slug
        AND (r.tenant_id = :tenant_id OR r.tenant_id IS NULL)
    ");

    $stmt->execute([
        'user_id' => $userId,
        'user_type' => $userType,
        'permission_slug' => $permissionSlug,
        'tenant_id' => $tenantId
    ]);

    return (int)$stmt->fetchColumn() > 0;
}
public static function emailExistsInAnyUserTable(string $email, ?string $excludeType = null, ?int $excludeId = null): bool
{
    $db = \Screenart\Musedock\Database::connect();

    $tables = [
        'admins'        => 'admin',
        'users'         => 'user',
        'super_admins'  => 'superadmin',
    ];

    foreach ($tables as $table => $type) {
        // Si se indica un tipo a excluir, saltar
        if ($excludeType === $type) continue;

        $query = "SELECT COUNT(*) FROM {$table} WHERE email = :email";
        $params = ['email' => $email];

        if ($excludeType === $type && $excludeId !== null) {
            $query .= " AND id != :id";
            $params['id'] = $excludeId;
        }

        $stmt = $db->prepare($query);
        $stmt->execute($params);

        if ((int) $stmt->fetchColumn() > 0) {
            return true;
        }
    }

    return false;
}
public static function has($userId, $permissionSlug, $tenantId = null, $userType = null): bool
{
    if (!$userId || !is_string($permissionSlug) || $permissionSlug === '') return false;
    return self::userHasPermissionWithType((int)$userId, $userType ?? 'admin', $permissionSlug, $tenantId === null ? null : (int)$tenantId);
}

}
