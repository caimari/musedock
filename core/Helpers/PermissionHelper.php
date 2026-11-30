<?php

namespace Screenart\Musedock\Helpers;

use Screenart\Musedock\Database;

/**
 * Helper simplificado para verificar permisos de usuarios
 *
 * Sistema híbrido:
 * 1. Verifica permisos directos del usuario (user_permissions)
 * 2. Si no tiene permisos directos, verifica permisos heredados de roles
 * 3. Super admins tienen acceso total
 *
 * Uso:
 * - PermissionHelper::userCan($userId, 'pages.edit', $tenantId)
 * - PermissionHelper::currentUserCan('blog.create')
 *
 * @package Screenart\Musedock\Helpers
 */
class PermissionHelper
{
    /**
     * Cache de permisos para evitar consultas repetidas
     * @var array
     */
    private static $permissionCache = [];

    /**
     * Verificar si un usuario tiene un permiso específico
     *
     * @param int $userId ID del usuario
     * @param string $permissionSlug Slug del permiso (ej: 'pages.edit')
     * @param int|null $tenantId ID del tenant (null = global)
     * @param string $userType 'admin' o 'user': admins, users y super_admins son tablas
     *                         distintas y sus IDs se repiten, así que el tipo es obligatorio
     *                         para no mezclar identidades. Los super admins se resuelven
     *                         por tipo de sesión en currentUserCan(), nunca por ID.
     * @return bool
     */
    public static function userCan(int $userId, string $permissionSlug, ?int $tenantId = null, string $userType = 'admin'): bool
    {
        // Cache key
        $cacheKey = "{$userType}:{$userId}:{$permissionSlug}:{$tenantId}";
        if (isset(self::$permissionCache[$cacheKey])) {
            return self::$permissionCache[$cacheKey];
        }

        try {
            $pdo = Database::connect();
            if (!in_array($userType,['admin','user'],true)) return false;
            // Catalog definitions are global; the actual identity still belongs to one site.
            $identityKey='identity:'.$userType.':'.$userId.':'.($tenantId??'global');
            if(!array_key_exists($identityKey,self::$permissionCache)) {
                $table=$userType==='admin'?'admins':'users';
                $q=$pdo->prepare('SELECT 1 FROM '.$table.' WHERE id=? AND '.($tenantId===null?'tenant_id IS NULL':'tenant_id=?'));
                $q->execute($tenantId===null?[$userId]:[$userId,$tenantId]);self::$permissionCache[$identityKey]=(bool)$q->fetchColumn();
            }
            if(!self::$permissionCache[$identityKey])return self::$permissionCache[$cacheKey]=false;

            if ($userType==='admin' && $tenantId!==null && self::isTenantAdministrator($userId,$tenantId)) {
                $q=$pdo->prepare('SELECT scope FROM permissions WHERE slug=? AND tenant_id IS NULL ORDER BY id LIMIT 1');$q->execute([$permissionSlug]);
                if (\Screenart\Musedock\Services\Panel\PermissionCatalog::scope($permissionSlug)==='tenant' && $q->fetchColumn()!=='superadmin') return self::$permissionCache[$cacheKey]=true;
            }


            // SEGURIDAD: antes se buscaba "SELECT id FROM super_admins WHERE id = ?", lo que
            // daba todos los permisos a cualquier admin/user cuyo ID coincidiera con el de un
            // super admin (p. ej. el admin id=1 de un tenant). Eliminado.

            // 1. Permisos directos (user_permissions): solo existen para admins
            if ($userType === 'admin' && $tenantId === null) {
                $stmt = $pdo->prepare("
                    SELECT id FROM user_permissions
                    WHERE user_id = ?
                    AND permission_slug = ?
                    AND tenant_id IS NULL
                    LIMIT 1
                ");
                $stmt->execute([$userId, $permissionSlug]);
            } elseif ($userType === 'admin') {
                $stmt = $pdo->prepare("
                    SELECT id FROM user_permissions
                    WHERE user_id = ?
                    AND permission_slug = ?
                    AND (tenant_id = ? OR tenant_id IS NULL)
                    LIMIT 1
                ");
                $stmt->execute([$userId, $permissionSlug, $tenantId]);
            }

            if ($userType === 'admin' && $stmt->fetch()) {
                self::$permissionCache[$cacheKey] = true;
                return true;
            }

            // 2. Permisos heredados de roles (del mismo tipo de usuario)
            // Compatible con MySQL y PostgreSQL
            if ($tenantId === null) {
                $stmt = $pdo->prepare("
                    SELECT p.id
                    FROM permissions p
                    INNER JOIN role_permissions rp ON rp.permission_id = p.id
                    INNER JOIN user_roles ur ON ur.role_id = rp.role_id
                    WHERE ur.user_id = ?
                    AND (ur.user_type = ? OR (ur.user_type IS NULL AND ? = 'admin'))
                    AND ur.tenant_id IS NULL
                    AND EXISTS(SELECT 1 FROM roles r WHERE r.id=ur.role_id AND r.tenant_id IS NULL)
                    AND p.slug = ?
                    AND p.tenant_id IS NULL
                    LIMIT 1
                ");
                $stmt->execute([$userId, $userType, $userType, $permissionSlug]);
            } else {
                $stmt = $pdo->prepare("
                    SELECT p.id
                    FROM permissions p
                    INNER JOIN role_permissions rp ON rp.permission_id = p.id
                    INNER JOIN user_roles ur ON ur.role_id = rp.role_id
                    WHERE ur.user_id = ?
                    AND (ur.user_type = ? OR (ur.user_type IS NULL AND ? = 'admin'))
                    AND (ur.tenant_id = ? OR ur.tenant_id IS NULL)
                    AND EXISTS (SELECT 1 FROM roles r WHERE r.id=ur.role_id AND (r.tenant_id=? OR r.tenant_id IS NULL))
                    AND p.slug = ?
                    AND (p.tenant_id = ? OR p.tenant_id IS NULL)
                    LIMIT 1
                ");
                $stmt->execute([$userId, $userType, $userType, $tenantId, $tenantId, $permissionSlug, $tenantId]);
            }

            $result = (bool) $stmt->fetch();
            self::$permissionCache[$cacheKey] = $result;

            return $result;

        } catch (\Exception $e) {
            error_log("PermissionHelper::userCan error: " . $e->getMessage());
            return false;
        }
    }

    /** Administrative authority is bound to the actual panel identity and its site. */
    public static function isTenantAdministrator(int $id,int $tenant): bool
    {
        $key='administrator:'.$id.':'.$tenant;
        if(array_key_exists($key,self::$permissionCache))return self::$permissionCache[$key];
        return self::$permissionCache[$key]=\Screenart\Musedock\Services\Panel\PermissionCatalog::administrator($id,$tenant);
    }

    /**
     * Verificar si el usuario actual (en sesión) tiene un permiso
     *
     * @param string $permissionSlug Slug del permiso
     * @return bool
     */
    public static function currentUserCan(string $permissionSlug): bool
    {
        $auth = \Screenart\Musedock\Security\SessionSecurity::getAuthenticatedUser();

        if (!$auth) {
            return false;
        }

        $userId = $auth['id'] ?? null;
        $tenantId = $auth['tenant_id'] ?? null;

        // Super admin con is_root=1 tiene acceso total
        if (($auth['type'] ?? '') === 'super_admin') {
            if (self::isSuperAdminRoot($userId)) {
                return true;
            }
            return self::superAdminCan($userId, $permissionSlug);
        }

        if (!$userId) {
            return false;
        }

        // Admin root del tenant (is_root_admin = 1) tiene acceso total a su tenant
        if (($auth['type'] ?? '') === 'admin') {
            $effectiveTenantId = $tenantId ?: self::getAdminTenantId($userId);
            if ($effectiveTenantId && self::isTenantRootAdmin($userId, (int)$effectiveTenantId)) {
                return true;
            }
        }

        $type = $auth['type'] ?? '';
        if (!in_array($type, ['admin', 'user'], true)) {
            return false; // tipos de sesión sin permisos de panel
        }

        return self::userCan((int) $userId, $permissionSlug, $tenantId, $type);
    }

    /**
     * Verificar si un super_admin tiene is_root=1
     *
     * @param int $userId
     * @return bool
     */
    public static function isSuperAdminRoot(int $userId): bool
    {
        static $cache = [];

        if (isset($cache[$userId])) {
            return $cache[$userId];
        }

        try {
            $pdo = Database::connect();
            $stmt = $pdo->prepare("SELECT is_root FROM super_admins WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);

            $isRoot = $result && (bool) ($result['is_root'] ?? false);
            $cache[$userId] = $isRoot;

            return $isRoot;
        } catch (\Exception $e) {
            error_log("PermissionHelper::isSuperAdminRoot error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener el tenant_id de un admin desde la BD (fallback si no está en sesión)
     */
    private static function getAdminTenantId(int $userId): ?int
    {
        static $cache = [];
        if (isset($cache[$userId])) return $cache[$userId];

        try {
            $pdo = Database::connect();
            $stmt = $pdo->prepare("SELECT tenant_id FROM admins WHERE id = ? LIMIT 1");
            $stmt->execute([$userId]);
            $tid = $stmt->fetchColumn();
            $cache[$userId] = $tid ? (int)$tid : null;
            return $cache[$userId];
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Verificar si un admin de tenant es root (is_root_admin = 1)
     * El admin root tiene acceso total a su tenant.
     */
    public static function isTenantRootAdmin(int $userId, int $tenantId): bool
    {
        static $cache = [];
        $key = "{$userId}:{$tenantId}";

        if (isset($cache[$key])) {
            return $cache[$key];
        }

        try {
            $pdo = Database::connect();
            $stmt = $pdo->prepare("SELECT is_root_admin FROM admins WHERE id = ? AND tenant_id = ? LIMIT 1");
            $stmt->execute([$userId, $tenantId]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);

            $isRoot = $result && (bool) ($result['is_root_admin'] ?? false);
            $cache[$key] = $isRoot;

            return $isRoot;
        } catch (\Exception $e) {
            error_log("PermissionHelper::isTenantRootAdmin error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Verificar permisos de un super_admin NO root via sus roles asignados
     *
     * @param int $userId ID del super_admin
     * @param string $permissionSlug Slug del permiso
     * @return bool
     */
    public static function superAdminCan(int $userId, string $permissionSlug): bool
    {
        $cacheKey = "sa:{$userId}:{$permissionSlug}";
        if (isset(self::$permissionCache[$cacheKey])) {
            return self::$permissionCache[$cacheKey];
        }

        try {
            $pdo = Database::connect();

            // Verificar permisos via roles (roles globales, tenant_id = NULL)
            $stmt = $pdo->prepare("
                SELECT p.id
                FROM permissions p
                INNER JOIN role_permissions rp ON rp.permission_id = p.id
                INNER JOIN user_roles ur ON ur.role_id = rp.role_id
                WHERE ur.user_id = ?
                AND ur.user_type IN ('super_admin','superadmin')
                AND ur.tenant_id IS NULL
                AND EXISTS(SELECT 1 FROM roles r WHERE r.id=ur.role_id AND r.tenant_id IS NULL)
                AND p.slug = ?
                AND p.tenant_id IS NULL
                LIMIT 1
            ");
            $stmt->execute([$userId, $permissionSlug]);

            $result = (bool) $stmt->fetch();
            self::$permissionCache[$cacheKey] = $result;

            return $result;

        } catch (\Exception $e) {
            error_log("PermissionHelper::superAdminCan error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Obtener todos los permisos de un usuario
     *
     * @param int $userId
     * @param int|null $tenantId
     * @return array Array de permission slugs
     */
    public static function getUserPermissions(int $userId, ?int $tenantId = null,string $userType='admin'): array
    {
        if($userType==='super_admin' && self::isSuperAdminRoot($userId))return ['*'];
        $out=[];
        $slugs=Database::connect()->query('SELECT DISTINCT slug FROM permissions WHERE slug IS NOT NULL ORDER BY slug')->fetchAll(\PDO::FETCH_COLUMN);
        if($userType==='admin') {
            $q=Database::connect()->prepare('SELECT permission_slug FROM user_permissions WHERE user_id=? AND '.($tenantId===null?'tenant_id IS NULL':'(tenant_id=? OR tenant_id IS NULL)'));$q->execute($tenantId===null?[$userId]:[$userId,$tenantId]);
            $slugs=array_unique(array_merge($slugs,$q->fetchAll(\PDO::FETCH_COLUMN)));
        }
        foreach($slugs as $slug)if($userType==='super_admin'?self::superAdminCan($userId,$slug):self::userCan($userId,$slug,$tenantId,$userType))$out[]=$slug;
        sort($out);return $out;
    }

    /**
     * Asignar permisos directos a un usuario
     *
     * @param int $userId
     * @param array $permissionSlugs Array de permission slugs
     * @param int|null $tenantId
     * @param int|null $grantedBy ID del admin que otorga los permisos
     * @return bool
     */
    public static function assignPermissionsToUser(int $userId, array $permissionSlugs, ?int $tenantId = null, ?int $grantedBy = null): bool
    {
        try {
            $pdo = Database::connect();

            // Eliminar permisos anteriores del usuario
            // Compatible con MySQL y PostgreSQL
            if ($tenantId === null) {
                $stmt = $pdo->prepare("
                    DELETE FROM user_permissions
                    WHERE user_id = ?
                    AND tenant_id IS NULL
                ");
                $stmt->execute([$userId]);
            } else {
                $stmt = $pdo->prepare("
                    DELETE FROM user_permissions
                    WHERE user_id = ?
                    AND tenant_id = ?
                ");
                $stmt->execute([$userId, $tenantId]);
            }

            // Insertar nuevos permisos
            if (!empty($permissionSlugs)) {
                $stmt = $pdo->prepare("
                    INSERT INTO user_permissions (user_id, permission_slug, tenant_id, granted_by)
                    VALUES (?, ?, ?, ?)
                ");

                foreach ($permissionSlugs as $slug) {
                    $stmt->execute([$userId, $slug, $tenantId, $grantedBy]);
                }
            }

            // Limpiar cache
            self::clearCache();

            return true;

        } catch (\Exception $e) {
            error_log("PermissionHelper::assignPermissionsToUser error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Verificar si usuario tiene alguno de los permisos listados
     *
     * @param int $userId
     * @param array $permissionSlugs
     * @param int|null $tenantId
     * @return bool
     */
    public static function userHasAny(int $userId, array $permissionSlugs, ?int $tenantId = null): bool
    {
        foreach ($permissionSlugs as $slug) {
            if (self::userCan($userId, $slug, $tenantId)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Verificar si usuario tiene todos los permisos listados
     *
     * @param int $userId
     * @param array $permissionSlugs
     * @param int|null $tenantId
     * @return bool
     */
    public static function userHasAll(int $userId, array $permissionSlugs, ?int $tenantId = null): bool
    {
        foreach ($permissionSlugs as $slug) {
            if (!self::userCan($userId, $slug, $tenantId)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Limpiar cache de permisos
     */
    public static function clearCache(): void
    {
        self::$permissionCache = [];
    }

    /**
     * Obtener permisos agrupados por categoría
     *
     * @param string|null $scope Filtrar por scope: 'superadmin', 'tenant', o null para todos
     * @return array
     */
    public static function getPermissionsGroupedByCategory(?string $scope = null): array
    {
        try {
            $pdo = Database::connect();

            if ($scope !== null) {
                $stmt = $pdo->prepare("
                    SELECT slug, name, description, category, scope
                    FROM permissions
                    WHERE tenant_id IS NULL AND scope = ?
                    ORDER BY category, slug
                ");
                $stmt->execute([$scope]);
            } else {
                $stmt = $pdo->query("
                    SELECT slug, name, description, category, scope
                    FROM permissions
                    WHERE tenant_id IS NULL
                    ORDER BY category, slug
                ");
            }

            $permissions = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $grouped = [];

            foreach ($permissions as $perm) {
                $category = $perm['category'] ?? 'General';
                $grouped[$category][] = $perm;
            }

            return $grouped;

        } catch (\Exception $e) {
            error_log("PermissionHelper::getPermissionsGroupedByCategory error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Obtener permisos para panel de superadmin (scope = 'superadmin')
     *
     * @return array Permisos agrupados por categoría
     */
    public static function getSuperadminPermissions(): array
    {
        return self::getPermissionsGroupedByCategory('superadmin');
    }

    /**
     * Obtener permisos para paneles de tenant (scope = 'tenant')
     *
     * @return array Permisos agrupados por categoría
     */
    public static function getTenantPermissions(): array
    {
        return self::getPermissionsGroupedByCategory('tenant');
    }

    /**
     * Contar permisos por scope
     *
     * @return array ['superadmin' => int, 'tenant' => int, 'total' => int]
     */
    public static function countPermissionsByScope(): array
    {
        try {
            $pdo = Database::connect();
            $result = [
                'superadmin' => 0,
                'tenant' => 0,
                'total' => 0,
            ];

            $stmt = $pdo->query("
                SELECT scope, COUNT(*) as count
                FROM permissions
                WHERE tenant_id IS NULL
                GROUP BY scope
            ");

            while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
                $scope = $row['scope'] ?? 'tenant';
                if (isset($result[$scope])) {
                    $result[$scope] = (int) $row['count'];
                }
                $result['total'] += (int) $row['count'];
            }

            return $result;

        } catch (\Exception $e) {
            error_log("PermissionHelper::countPermissionsByScope error: " . $e->getMessage());
            return ['superadmin' => 0, 'tenant' => 0, 'total' => 0];
        }
    }
}

