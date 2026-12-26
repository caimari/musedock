<?php

namespace Screenart\Musedock\Services;

use PDO;
use Screenart\Musedock\Database;

/**
 * TenantCreationService
 *
 * Servicio centralizado para la creación de tenants.
 * Única fuente de verdad para:
 * - Crear tenant en la base de datos
 * - Crear administrador del tenant
 * - Crear permisos y roles por defecto
 * - Asignar permisos a roles (role_permissions)
 * - Asignar rol admin al creador (user_roles)
 * - Copiar menús desde admin_menus a tenant_menus
 */
class TenantCreationService
{
    private PDO $pdo;
    private string $driver;
    private array $defaultSettings = [];

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? Database::connect();
        $this->driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->loadDefaultSettings();
    }

    /**
     * Cargar configuración por defecto desde la base de datos
     */
    private function loadDefaultSettings(): void
    {
        try {
            $stmt = $this->pdo->query("SELECT setting_key, setting_value, setting_type FROM tenant_default_settings");
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $value = $row['setting_value'];

                switch ($row['setting_type']) {
                    case 'json':
                        $value = json_decode($value, true) ?? [];
                        break;
                    case 'boolean':
                        $value = (bool) $value;
                        break;
                    case 'integer':
                        $value = (int) $value;
                        break;
                }

                $this->defaultSettings[$row['setting_key']] = $value;
            }
        } catch (\PDOException $e) {
            // Si la tabla no existe aún, usar valores por defecto
            $this->setFallbackSettings();
        }
    }

    /**
     * Valores por defecto si la tabla no existe
     * IMPORTANTE: Los slugs deben coincidir con los de la tabla permissions (tenant_id IS NULL)
     */
    private function setFallbackSettings(): void
    {
        $this->defaultSettings = [
            'default_permissions' => [
                // Páginas
                'pages.view', 'pages.create', 'pages.edit', 'pages.delete',
                // Blog
                'blog.view', 'blog.create', 'blog.edit', 'blog.delete', 'blog.edit.all',
                // Usuarios y configuración
                'users.manage', 'settings.view', 'settings.edit',
                // Apariencia
                'appearance.menus', 'appearance.themes',
                // Módulos y media
                'modules.manage', 'media.manage', 'languages.manage',
                // Logs y tickets
                'logs.view', 'tickets.manage',
                // Formularios
                'custom_forms.view', 'custom_forms.create', 'custom_forms.edit', 'custom_forms.delete',
                'custom_forms.submissions.view', 'custom_forms.submissions.export', 'custom_forms.submissions.delete',
                // Galería de imágenes
                'image_gallery.view', 'image_gallery.create', 'image_gallery.edit', 'image_gallery.delete',
                // Instagram
                'instagram.view', 'instagram.create', 'instagram.edit', 'instagram.delete', 'instagram.settings',
                // Sliders React
                'react_sliders.view', 'react_sliders.create', 'react_sliders.edit', 'react_sliders.delete',
                // Avanzado
                'advanced.ai', 'advanced.cron', 'analytics-view', 'analytics-export'
            ],
            'default_roles' => [
                ['name' => 'Admin', 'slug' => 'admin', 'description' => 'Administrador del tenant con acceso completo'],
                ['name' => 'Editor', 'slug' => 'editor', 'description' => 'Editor de contenido'],
                ['name' => 'Viewer', 'slug' => 'viewer', 'description' => 'Solo lectura']
            ],
            'copy_menus_from_admin' => true,
            'default_theme' => 'default',
            'assign_admin_role_to_creator' => true
        ];
    }

    /**
     * Obtener configuración
     */
    public function getSetting(string $key, $default = null)
    {
        return $this->defaultSettings[$key] ?? $default;
    }

    /**
     * Crear un tenant completo con todo su setup
     *
     * @param array $tenantData Datos del tenant (name, domain, admin_path, etc.)
     * @param array $adminData Datos del administrador (email, name, password)
     * @return array ['success' => bool, 'tenant_id' => int|null, 'admin_id' => int|null, 'error' => string|null]
     */
    public function createTenant(array $tenantData, array $adminData, ?array $editorData = null): array
    {
        try {
            $this->pdo->beginTransaction();

            // 1. Crear el tenant
            $tenantId = $this->insertTenant($tenantData);
            if (!$tenantId) {
                throw new \Exception('No se pudo crear el tenant');
            }

            // 2. Crear el administrador del tenant
            $adminId = $this->createTenantAdmin($tenantId, $adminData);
            if (!$adminId) {
                throw new \Exception('No se pudo crear el administrador del tenant');
            }

            // 3. Crear permisos y roles por defecto
            $adminRoleId = $this->createDefaultPermissionsAndRoles($tenantId);

            (new \Screenart\Musedock\Services\Panel\EditorialRoles($this->pdo))->seed($tenantId);

            // 4. Asignar rol admin al creador
            if ($this->getSetting('assign_admin_role_to_creator', true)) {
                $this->assignRoleToUser($adminId, $adminRoleId, $tenantId);
            }

            // 5. Copiar menús desde admin_menus
            if ($this->getSetting('copy_menus_from_admin', true)) {
                $this->createDefaultTenantMenus($tenantId);
            }

            // 6. Crear configuración de módulos para el tenant
            $this->createDefaultTenantModules($tenantId);

            // 7. Crear idiomas por defecto para el tenant
            $this->createDefaultTenantLanguages($tenantId);

            // 8. Crear ajustes de lectura por defecto (sin prefijo de página)
            $this->createDefaultReadingSettings($tenantId);

            // 9. Opciones de tema por defecto: cabecera y pie alineados con el contenido (boxed)
            $this->createDefaultThemeOptions($tenantId);

            // Optional additional non-root account; legacy tenant creation is unchanged.
            $editorId = $editorData === null ? null : (new RestrictedEditorProvisioner($this->pdo))->create($tenantId, $editorData);
            $this->pdo->commit();

            return [
                'success' => true,
                'tenant_id' => $tenantId,
                'admin_id' => $adminId,
                'editor_id' => $editorId,
                'admin_role_id' => $adminRoleId,
                'error' => null
            ];

        } catch (\Exception $e) {
            $this->pdo->rollBack();
            return [
                'success' => false,
                'tenant_id' => null,
                'admin_id' => null,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Setup completo para un tenant existente (útil para reparar tenants)
     */
    public function setupExistingTenant(int $tenantId, int $adminId): array
    {
        try {
            $this->pdo->beginTransaction();

            // Verificar si ya tiene configuración
            $hasRoles = $this->tenantHasRoles($tenantId);
            $hasMenus = $this->tenantHasMenus($tenantId);

            $adminRoleId = null;

            // Crear permisos y roles si no existen
            if (!$hasRoles) {
                $adminRoleId = $this->createDefaultPermissionsAndRoles($tenantId);

                // Asignar rol admin al usuario
                if ($this->getSetting('assign_admin_role_to_creator', true)) {
                    $this->assignRoleToUser($adminId, $adminRoleId, $tenantId);
                }
            }

            // Crear menús si no existen
            if (!$hasMenus && $this->getSetting('copy_menus_from_admin', true)) {
                $this->createDefaultTenantMenus($tenantId);
            }

            // Crear/actualizar módulos del tenant
            $hasModules = $this->tenantHasModules($tenantId);
            if (!$hasModules) {
                $this->createDefaultTenantModules($tenantId);
            }

            $this->pdo->commit();

            return [
                'success' => true,
                'roles_created' => !$hasRoles,
                'menus_created' => !$hasMenus,
                'modules_created' => !$hasModules,
                'error' => null
            ];

        } catch (\Exception $e) {
            $this->pdo->rollBack();
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Insertar tenant en la base de datos
     */
    private function insertTenant(array $data): ?int
    {
        $theme = $data['theme'] ?? $this->getSetting('default_theme', 'default');

        // Cuota de almacenamiento por defecto desde .env (1024 MB = 1GB)
        $defaultStorageQuota = (int) \Screenart\Musedock\Env::get('TENANT_DEFAULT_STORAGE_QUOTA_MB', 1024);

        $sql = "INSERT INTO tenants (name, domain, admin_path, theme, status, storage_quota_mb, storage_used_bytes, created_at, updated_at)
                VALUES (:name, :domain, :admin_path, :theme, :status, :storage_quota_mb, 0, NOW(), NOW())";

        $stmt = $this->pdo->prepare($sql);

        // Convertir is_active (boolean/int) a status (string) para compatibilidad
        $status = 'active';
        if (isset($data['status'])) {
            $status = $data['status'];
        } elseif (isset($data['is_active'])) {
            $status = $data['is_active'] ? 'active' : 'inactive';
        }

        $stmt->execute([
            'name' => $data['name'],
            'domain' => $data['domain'],
            'admin_path' => $data['admin_path'] ?? 'admin',
            'theme' => $theme,
            'status' => $status,
            'storage_quota_mb' => $data['storage_quota_mb'] ?? $defaultStorageQuota
        ]);

        return (int) $this->pdo->lastInsertId() ?: null;
    }

    /**
     * Crear administrador del tenant
     *
     * @param int $tenantId ID del tenant
     * @param array $adminData Datos del admin (email, name, password)
     * @param bool $isRootAdmin Si es el admin root del tenant (true) o adicional (false)
     */
    private function createTenantAdmin(int $tenantId, array $adminData, bool $isRootAdmin = true): ?int
    {
        $sql = "INSERT INTO admins (tenant_id, is_root_admin, email, name, password, created_at, updated_at)
                VALUES (:tenant_id, :is_root_admin, :email, :name, :password, NOW(), NOW())";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'tenant_id' => $tenantId,
            'is_root_admin' => $isRootAdmin ? 1 : 0,
            'email' => $adminData['email'],
            'name' => $adminData['name'],
            'password' => password_hash($adminData['password'], PASSWORD_DEFAULT)
        ]);

        return (int) $this->pdo->lastInsertId() ?: null;
    }

    /**
     * Crear permisos y roles por defecto
     * @return int ID del rol admin
     */
    private function createDefaultPermissionsAndRoles(int $tenantId): int
    {
        $permissions = $this->getSetting('default_permissions', []);
        $roles = $this->getSetting('default_roles', []);

        // Definitions are shared; only the role and its assignments belong to this tenant.
        $permissionIds = [];
        foreach ($permissions as $slug) if (\Screenart\Musedock\Services\Panel\PermissionCatalog::scope($slug)==='tenant') {
            $permissionIds[$slug]=\Screenart\Musedock\Services\Panel\PermissionCatalog::ensure($this->pdo,$slug);
        }

        // Crear roles
        $adminRoleId = null;
        $stmtRole = $this->pdo->prepare(
            "INSERT INTO roles (name, slug, description, tenant_id, created_at) VALUES (:name, :slug, :description, :tenant_id, NOW())"
        );

        foreach ($roles as $role) {
            $stmtRole->execute([
                'name' => $role['name'],
                'slug' => $role['slug'],
                'description' => $role['description'] ?? '',
                'tenant_id' => $tenantId
            ]);

            $roleId = (int) $this->pdo->lastInsertId();

            if ($role['slug'] === 'admin') {
                $adminRoleId = $roleId;
            }
        }

        // Asignar TODOS los permisos al rol Admin
        if ($adminRoleId && !empty($permissionIds)) {
            $stmtRolePerm = $this->pdo->prepare(
                "INSERT INTO role_permissions (role_id, permission_id, tenant_id, created_at) VALUES (:role_id, :permission_id, :tenant_id, NOW())"
            );

            foreach ($permissionIds as $permId) {
                $stmtRolePerm->execute([
                    'role_id' => $adminRoleId,
                    'permission_id' => $permId,
                    'tenant_id' => $tenantId
                ]);
            }
        }

        return $adminRoleId;
    }

    /**
     * Asignar rol a usuario
     */
    private function assignRoleToUser(int $userId, int $roleId, int $tenantId): void
    {
        // Verificar si ya tiene el rol asignado
        $checkSql = "SELECT COUNT(*) FROM user_roles WHERE user_id = :user_id AND role_id = :role_id AND tenant_id = :tenant_id";
        $checkStmt = $this->pdo->prepare($checkSql);
        $checkStmt->execute([
            'user_id' => $userId,
            'role_id' => $roleId,
            'tenant_id' => $tenantId
        ]);

        if ($checkStmt->fetchColumn() > 0) {
            return; // Ya tiene el rol
        }

        $sql = "INSERT INTO user_roles (user_id, user_type, role_id, tenant_id, created_at)
                VALUES (:user_id, 'admin', :role_id, :tenant_id, NOW())";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([
            'user_id' => $userId,
            'role_id' => $roleId,
            'tenant_id' => $tenantId
        ]);
    }

    /**
     * Crear menús por defecto para el tenant copiando desde admin_menus
     * Solo copia los menús marcados con show_in_tenant = 1
     * y cuyos slugs estén en la configuración default_menu_slugs (si está configurado)
     */
    private function createDefaultTenantMenus(int $tenantId): void
    {
        // Obtener los slugs permitidos de la configuración
        $allowedSlugs = $this->getSetting('default_menu_slugs', []);

        // Obtener todos los menús de admin_menus marcados para tenant, ordenados por parent_id (padres primero)
        $sql = "SELECT id, parent_id, module_id, title, slug, url, icon, icon_type, order_position, permission, is_active
                FROM admin_menus
                WHERE is_active = 1 AND show_in_tenant = 1
                ORDER BY parent_id IS NULL DESC, parent_id ASC, order_position ASC";

        $stmt = $this->pdo->query($sql);
        $adminMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($adminMenus)) {
            return;
        }

        // Si no hay slugs permitidos configurados, copiar todos (comportamiento por defecto)
        $hasFilter = !empty($allowedSlugs);

        // Mapeo de IDs antiguos a nuevos
        $idMap = [];
        // Mapeo de slug a ID en admin_menus
        $slugToOldId = [];

        foreach ($adminMenus as $menu) {
            $slugToOldId[$menu['slug']] = $menu['id'];
        }

        $insertSql = "INSERT INTO tenant_menus
            (tenant_id, parent_id, module_id, title, slug, url, icon, icon_type, order_position, permission, is_active, created_at, updated_at)
            VALUES
            (:tenant_id, :parent_id, :module_id, :title, :slug, :url, :icon, :icon_type, :order_position, :permission, :is_active, NOW(), NOW())";

        $insertStmt = $this->pdo->prepare($insertSql);

        foreach ($adminMenus as $menu) {
            // Filtrar por slugs permitidos si hay filtro configurado
            if ($hasFilter && !in_array($menu['slug'], $allowedSlugs)) {
                continue;
            }

            $oldId = $menu['id'];
            $newParentId = null;

            // Si tiene parent_id, buscar el nuevo ID
            if ($menu['parent_id'] && isset($idMap[$menu['parent_id']])) {
                $newParentId = $idMap[$menu['parent_id']];
            }

            // Si el padre no fue creado (porque fue filtrado), saltamos este menú hijo
            if ($menu['parent_id'] && !isset($idMap[$menu['parent_id']])) {
                continue;
            }

            // Convertir {musedock_path} a {admin_path} para menús de tenant
            $tenantUrl = str_replace('{musedock_path}', '{admin_path}', $menu['url']);

            $insertStmt->execute([
                'tenant_id' => $tenantId,
                'parent_id' => $newParentId,
                'module_id' => $menu['module_id'],
                'title' => $menu['title'],
                'slug' => $menu['slug'],
                'url' => $tenantUrl,
                'icon' => $menu['icon'],
                'icon_type' => $menu['icon_type'] ?? 'bi',
                'order_position' => $menu['order_position'],
                'permission' => $menu['permission'],
                'is_active' => $menu['is_active']
            ]);

            $idMap[$oldId] = (int) $this->pdo->lastInsertId();
        }
    }

    /**
     * Verificar si el tenant ya tiene roles
     */
    private function tenantHasRoles(int $tenantId): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM roles WHERE tenant_id = :tenant_id");
        $stmt->execute(['tenant_id' => $tenantId]);
        return $stmt->fetchColumn() > 0;
    }

    /**
     * Verificar si el tenant ya tiene menús
     */
    private function tenantHasMenus(int $tenantId): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM tenant_menus WHERE tenant_id = :tenant_id");
        $stmt->execute(['tenant_id' => $tenantId]);
        return $stmt->fetchColumn() > 0;
    }

    /**
     * Verificar si el tenant ya tiene módulos configurados
     */
    private function tenantHasModules(int $tenantId): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM tenant_modules WHERE tenant_id = :tenant_id");
        $stmt->execute(['tenant_id' => $tenantId]);
        return $stmt->fetchColumn() > 0;
    }

    /**
     * Crear configuración de módulos por defecto para el tenant
     *
     * Inserta registros en tenant_modules basándose en:
     * 1. Los módulos seleccionados en tenant_default_settings.default_modules
     * 2. O si no existe esa configuración, usa modules.tenant_enabled_default
     */
    private function createDefaultTenantModules(int $tenantId): void
    {
        // Obtener módulos seleccionados en defaults
        $defaultModules = $this->getSetting('default_modules', null);

        if ($defaultModules !== null && is_array($defaultModules)) {
            // Usar la configuración de tenant_default_settings
            // Obtener todos los módulos activos globalmente
            $stmt = $this->pdo->query("SELECT id FROM modules WHERE active = 1");
            $allModuleIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

            $insertStmt = $this->pdo->prepare("
                INSERT INTO tenant_modules (tenant_id, module_id, enabled, installed_at)
                VALUES (:tenant_id, :module_id, :enabled, NOW())
            ");

            foreach ($allModuleIds as $moduleId) {
                // Activar solo si está en la lista de defaults
                $enabled = in_array((int)$moduleId, $defaultModules) ? 1 : 0;
                $insertStmt->execute([
                    'tenant_id' => $tenantId,
                    'module_id' => $moduleId,
                    'enabled' => $enabled
                ]);
            }
        } else {
            // Fallback: usar tenant_enabled_default de cada módulo
            $stmt = $this->pdo->query("SELECT id, tenant_enabled_default FROM modules WHERE active = 1");
            $modules = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $insertStmt = $this->pdo->prepare("
                INSERT INTO tenant_modules (tenant_id, module_id, enabled, installed_at)
                VALUES (:tenant_id, :module_id, :enabled, NOW())
            ");

            foreach ($modules as $module) {
                $insertStmt->execute([
                    'tenant_id' => $tenantId,
                    'module_id' => $module['id'],
                    'enabled' => $module['tenant_enabled_default'] ?? 1
                ]);
            }
        }
    }

    /**
     * Obtener todos los permisos disponibles (para el UI de configuración)
     *
     * Lee de la tabla permissions (tenant_id IS NULL) como única fuente de verdad.
     * Esto asegura que tenant-defaults y users/edit muestren los mismos permisos.
     *
     * @return array [slug => name]
     */
    public static function getAllAvailablePermissions(): array
    {
        try {
            $pdo = Database::connect();
            $stmt = $pdo->query("
                SELECT slug, name
                FROM permissions
                WHERE tenant_id IS NULL AND scope='tenant'
                ORDER BY slug
            ");

            $permissions = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $permissions[$row['slug']] = $row['name'];
            }

            return $permissions;

        } catch (\PDOException $e) {
            error_log("TenantCreationService::getAllAvailablePermissions error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Regenerar permisos para un tenant
     *
     * Completa las referencias globales del rol Admin sin borrar definiciones ni asignaciones.
     * NO afecta a los usuarios ni a sus contraseñas.
     *
     * @param int $tenantId ID del tenant
     * @return array ['success' => bool, 'permissions_count' => int, 'error' => string|null]
     */
    public function regeneratePermissions(int $tenantId): array
    {
        try {
            $this->pdo->beginTransaction();

            // 1. Obtener el rol Admin del tenant (buscar por slug o name)
            $stmt = $this->pdo->prepare("SELECT id FROM roles WHERE tenant_id = :tenant_id AND (slug = 'admin' OR name = 'Admin')");
            $stmt->execute(['tenant_id' => $tenantId]);
            $adminRole = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$adminRole) {
                throw new \Exception('No se encontró el rol Admin para este tenant');
            }

            $adminRoleId = $adminRole['id'];

            // Administrator access is implicit. Never delete catalog definitions used by other roles.
            $permissionIds=[];
            foreach($this->getSetting('default_permissions',[]) as $slug) if(\Screenart\Musedock\Services\Panel\PermissionCatalog::scope($slug)==='tenant') {
                $pid=\Screenart\Musedock\Services\Panel\PermissionCatalog::ensure($this->pdo,$slug);$permissionIds[]=$pid;
                $q=$this->pdo->prepare('SELECT 1 FROM role_permissions WHERE role_id=? AND permission_id=?');$q->execute([$adminRoleId,$pid]);
                if(!$q->fetchColumn())$this->pdo->prepare('INSERT INTO role_permissions(role_id,permission_id,tenant_id,created_at) VALUES(?,?,?,CURRENT_TIMESTAMP)')->execute([$adminRoleId,$pid,$tenantId]);
            }

            $this->pdo->commit();

            return [
                'success' => true,
                'permissions_count' => count($permissionIds),
                'error' => null
            ];

        } catch (\Exception $e) {
            $this->pdo->rollBack();
            return [
                'success' => false,
                'permissions_count' => 0,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Regenerar menús para un tenant
     *
     * Elimina todos los menús actuales del tenant y los recrea
     * copiando desde admin_menus según la configuración actual.
     *
     * @param int $tenantId ID del tenant
     * @return array ['success' => bool, 'menus_count' => int, 'error' => string|null]
     */
    public function regenerateMenus(int $tenantId): array
    {
        try {
            $this->pdo->beginTransaction();

            // 1. Eliminar menús actuales del tenant
            $stmt = $this->pdo->prepare("DELETE FROM tenant_menus WHERE tenant_id = :tenant_id");
            $stmt->execute(['tenant_id' => $tenantId]);

            // 2. Copiar menús frescos desde admin_menus
            $this->createDefaultTenantMenus($tenantId);

            // 3. Contar menús creados
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM tenant_menus WHERE tenant_id = :tenant_id");
            $stmt->execute(['tenant_id' => $tenantId]);
            $menusCount = (int) $stmt->fetchColumn();

            $this->pdo->commit();

            return [
                'success' => true,
                'menus_count' => $menusCount,
                'error' => null
            ];

        } catch (\Exception $e) {
            $this->pdo->rollBack();
            return [
                'success' => false,
                'menus_count' => 0,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Regenerar módulos para un tenant
     *
     * Elimina la configuración de módulos actual y la recrea
     * según la configuración de tenant_default_settings.
     *
     * @param int $tenantId ID del tenant
     * @return array ['success' => bool, 'enabled_count' => int, 'total_count' => int, 'error' => string|null]
     */
    public function regenerateModules(int $tenantId): array
    {
        try {
            $this->pdo->beginTransaction();

            // 1. Eliminar módulos actuales del tenant
            $stmt = $this->pdo->prepare("DELETE FROM tenant_modules WHERE tenant_id = :tenant_id");
            $stmt->execute(['tenant_id' => $tenantId]);

            // 2. Crear módulos frescos desde defaults
            $this->createDefaultTenantModules($tenantId);

            // 3. Contar módulos creados
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM tenant_modules WHERE tenant_id = :tenant_id");
            $stmt->execute(['tenant_id' => $tenantId]);
            $totalCount = (int) $stmt->fetchColumn();

            // 4. Contar módulos activos
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM tenant_modules WHERE tenant_id = :tenant_id AND enabled = 1");
            $stmt->execute(['tenant_id' => $tenantId]);
            $enabledCount = (int) $stmt->fetchColumn();

            $this->pdo->commit();

            return [
                'success' => true,
                'enabled_count' => $enabledCount,
                'total_count' => $totalCount,
                'error' => null
            ];

        } catch (\Exception $e) {
            $this->pdo->rollBack();
            return [
                'success' => false,
                'enabled_count' => 0,
                'total_count' => 0,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Crear idiomas por defecto para el tenant
     * Por defecto: Español e Inglés
     *
     * @param int $tenantId ID del tenant
     */
    private function createDefaultTenantLanguages(int $tenantId): void
    {
        // Verificar si el tenant ya tiene idiomas
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM languages WHERE tenant_id = :tenant_id");
        $stmt->execute(['tenant_id' => $tenantId]);

        if ($stmt->fetchColumn() > 0) {
            return; // Ya tiene idiomas
        }

        // Idiomas por defecto
        $languages = [
            ['code' => 'es', 'name' => 'Español', 'order_position' => 0],
            ['code' => 'en', 'name' => 'English', 'order_position' => 1]
        ];

        $insertStmt = $this->pdo->prepare("
            INSERT INTO languages (tenant_id, code, name, active, order_position, created_at)
            VALUES (:tenant_id, :code, :name, 1, :order_position, NOW())
        ");

        foreach ($languages as $lang) {
            $insertStmt->execute([
                'tenant_id' => $tenantId,
                'code' => $lang['code'],
                'name' => $lang['name'],
                'order_position' => $lang['order_position']
            ]);
        }

        // Establecer español como idioma por defecto
        $this->setDefaultLanguage($tenantId, 'es');
    }

    /**
     * Establecer el idioma por defecto del tenant
     *
     * @param int $tenantId ID del tenant
     * @param string $langCode Código del idioma (es, en, etc)
     */
    private function setDefaultLanguage(int $tenantId, string $langCode): void
    {
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $keyColumn = $driver === 'mysql' ? '`key`' : '"key"';

        // Usar UPSERT compatible con MySQL y PostgreSQL
        if ($driver === 'mysql') {
            $stmt = $this->pdo->prepare("
                INSERT INTO tenant_settings (tenant_id, `key`, value)
                VALUES (:tenant_id, 'default_lang', :value)
                ON DUPLICATE KEY UPDATE value = VALUES(value)
            ");
        } else {
            // PostgreSQL
            $stmt = $this->pdo->prepare("
                INSERT INTO tenant_settings (tenant_id, \"key\", value)
                VALUES (:tenant_id, 'default_lang', :value)
                ON CONFLICT (tenant_id, \"key\") DO UPDATE SET value = EXCLUDED.value
            ");
        }

        $stmt->execute(['tenant_id' => $tenantId, 'value' => $langCode]);
    }

    /**
     * Crear ajustes de lectura por defecto para el tenant.
     * Por defecto: sin prefijo de página (URLs limpias /slug en vez de /p/slug).
     */
    private function createDefaultReadingSettings(int $tenantId): void
    {
        $driver = $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        $defaults = [
            'page_url_prefix' => '',    // Sin prefijo /p/ — URLs limpias
            // Entradas en la raíz (/slug) como el resto de la red desde 2026-12-24; el listado sigue en /blog
            'blog_url_prefix' => '',
            'posts_per_page'  => '9',   // 9 posts = grid simétrico (3x3)
            'posts_per_rss'   => '10',
            // Listados del blog por idioma (/blog, /en/blog… con hreflang): cada idioma lista lo suyo
            'blog_language_lists' => '1',
            // Moderación estilo WordPress: autoaprobar solo autores ya aprobados
            'blog_comments_approval_mode' => 'trusted_authors',
            // Heurísticas anti-spam por defecto
            'blog_comments_spam_links_threshold' => '3',
            'blog_comments_captcha_enabled' => '0',
            'blog_comments_captcha_spam_threshold' => '5',
            // SMTP: por defecto usar proveedor global del CMS principal
            'smtp_use_global' => '0',
            'mail_driver' => 'smtp',
        ];

        foreach ($defaults as $key => $value) {
            if ($driver === 'mysql') {
                $stmt = $this->pdo->prepare("
                    INSERT INTO tenant_settings (tenant_id, `key`, value)
                    VALUES (:tenant_id, :key, :value)
                    ON DUPLICATE KEY UPDATE value = VALUES(value)
                ");
            } else {
                $stmt = $this->pdo->prepare("
                    INSERT INTO tenant_settings (tenant_id, \"key\", value)
                    VALUES (:tenant_id, :key, :value)
                    ON CONFLICT (tenant_id, \"key\") DO UPDATE SET value = EXCLUDED.value
                ");
            }
            $stmt->execute(['tenant_id' => $tenantId, 'key' => $key, 'value' => $value]);
        }
    }

    /**
     * Opciones de tema por defecto para un tenant nuevo con el tema «default»:
     * cabecera y pie en modo boxed (alineados con el ancho del contenido).
     * No toca tenants que ya tengan opciones guardadas.
     */
    private function createDefaultThemeOptions(int $tenantId): void
    {
        $stmt = $this->pdo->prepare("SELECT theme FROM tenants WHERE id = ?");
        $stmt->execute([$tenantId]);
        $theme = (string) ($stmt->fetchColumn() ?: 'default');
        if ($theme !== 'default') {
            return;
        }
        $exists = $this->pdo->prepare("SELECT 1 FROM theme_options WHERE tenant_id = ? AND theme_slug = ?");
        $exists->execute([$tenantId, $theme]);
        if ($exists->fetchColumn()) {
            return;
        }
        $value = json_encode([
            'header' => ['header_content_width' => 'boxed'],
            'footer' => ['footer_content_width' => 'boxed'],
        ]);
        $this->pdo->prepare("INSERT INTO theme_options (tenant_id, theme_slug, value, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())")
            ->execute([$tenantId, $theme, $value]);
    }

    /**
     * Verificar si el tenant ya tiene idiomas
     *
     * @param int $tenantId ID del tenant
     * @return bool
     */
    private function tenantHasLanguages(int $tenantId): bool
    {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM languages WHERE tenant_id = :tenant_id");
        $stmt->execute(['tenant_id' => $tenantId]);
        return $stmt->fetchColumn() > 0;
    }

    /**
     * Regenerar idiomas para un tenant
     *
     * Elimina todos los idiomas actuales del tenant y los recrea
     * con los idiomas por defecto (Español e Inglés).
     *
     * @param int $tenantId ID del tenant
     * @return array ['success' => bool, 'languages_count' => int, 'error' => string|null]
     */
    public function regenerateLanguages(int $tenantId): array
    {
        try {
            $this->pdo->beginTransaction();

            // 1. Eliminar idiomas actuales del tenant
            $stmt = $this->pdo->prepare("DELETE FROM languages WHERE tenant_id = :tenant_id");
            $stmt->execute(['tenant_id' => $tenantId]);

            // 2. Crear idiomas por defecto
            $languages = [
                ['code' => 'es', 'name' => 'Español', 'order_position' => 0],
                ['code' => 'en', 'name' => 'English', 'order_position' => 1]
            ];

            $insertStmt = $this->pdo->prepare("
                INSERT INTO languages (tenant_id, code, name, active, order_position, created_at)
                VALUES (:tenant_id, :code, :name, 1, :order_position, NOW())
            ");

            foreach ($languages as $lang) {
                $insertStmt->execute([
                    'tenant_id' => $tenantId,
                    'code' => $lang['code'],
                    'name' => $lang['name'],
                    'order_position' => $lang['order_position']
                ]);
            }

            // 3. Establecer español como idioma por defecto
            $this->setDefaultLanguage($tenantId, 'es');

            // 4. Contar idiomas creados
            $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM languages WHERE tenant_id = :tenant_id");
            $stmt->execute(['tenant_id' => $tenantId]);
            $languagesCount = (int) $stmt->fetchColumn();

            $this->pdo->commit();

            return [
                'success' => true,
                'languages_count' => $languagesCount,
                'error' => null
            ];

        } catch (\Exception $e) {
            $this->pdo->rollBack();
            return [
                'success' => false,
                'languages_count' => 0,
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * Obtener información del admin root de un tenant
     *
     * @param int $tenantId ID del tenant
     * @return array|null Datos del admin root o null si no existe
     */
    public function getRootAdmin(int $tenantId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, email, name, is_root_admin, created_at
            FROM admins
            WHERE tenant_id = :tenant_id AND is_root_admin = 1
            LIMIT 1
        ");
        $stmt->execute(['tenant_id' => $tenantId]);
        $admin = $stmt->fetch(PDO::FETCH_ASSOC);

        return $admin ?: null;
    }

    /**
     * Obtener todos los admins de un tenant
     *
     * @param int $tenantId ID del tenant
     * @return array Lista de admins
     */
    public function getTenantAdmins(int $tenantId): array
    {
        $stmt = $this->pdo->prepare("
            SELECT id, email, name, is_root_admin, is_active, created_at
            FROM admins
            WHERE tenant_id = :tenant_id
            ORDER BY is_root_admin DESC, created_at ASC
        ");
        $stmt->execute(['tenant_id' => $tenantId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
