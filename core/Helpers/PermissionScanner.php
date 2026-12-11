<?php

namespace Screenart\Musedock\Helpers;

use Screenart\Musedock\Database;
use Screenart\Musedock\Env;

/**
 * Escáner de permisos del código fuente
 *
 * Detecta automáticamente los permisos usados en checkPermission()
 * dentro de los controladores y permite sincronizarlos con la BD.
 *
 * Cuando multi-tenant está activo, también escanea:
 * - core/Controllers/Admin/ (panel admin de tenant)
 * - core/Controllers/Tenant/ (controladores de tenant)
 * - modules/{modulo}/Controllers/ (módulos)
 */
class PermissionScanner
{
    /**
     * Directorios base de controladores
     */
    private static string $coreControllersPath = __DIR__ . '/../Controllers';
    private static string $modulesPath = __DIR__ . '/../../modules';

    /**
     * Verifica si multi-tenant está habilitado
     */
    private static function isMultiTenantEnabled(): bool
    {
        $envValue = Env::get('MULTI_TENANT_ENABLED', null);
        if ($envValue !== null) {
            return filter_var($envValue, FILTER_VALIDATE_BOOLEAN);
        }
        // Fallback a setting() si existe la función
        if (function_exists('setting')) {
            return (bool) setting('multi_tenant_enabled', false);
        }
        return false;
    }

    /**
     * Obtiene los directorios a escanear según la configuración
     *
     * @return array Lista de directorios con su tipo
     */
    private static function getDirectoriesToScan(): array
    {
        $directories = [];

        // Siempre escanear Superadmin
        $superadminPath = realpath(self::$coreControllersPath . '/Superadmin');
        if ($superadminPath && is_dir($superadminPath)) {
            $directories[] = [
                'path' => $superadminPath,
                'type' => 'superadmin',
                'label' => 'Superadmin'
            ];
        }

        // SIEMPRE escanear Módulos (son parte del sistema principal)
        // Módulos públicos y privados (ModulePaths); cada slug una sola vez. Mismo orden de siempre:
        // primero las carpetas «Controllers» y luego las «controllers».
        $modulesDirs = [];
        foreach (['Controllers', 'controllers'] as $variant) {
            foreach (\Screenart\Musedock\ModulePaths::all() as $_info) {
                $dir = $_info['path'] . '/' . $variant;
                if (is_dir($dir)) {
                    $modulesDirs[] = $dir;
                }
            }
        }
        foreach ($modulesDirs as $moduleDir) {
            $moduleName = basename(dirname($moduleDir));
            $directories[] = [
                'path' => $moduleDir,
                'type' => 'module',
                'label' => "Módulo: {$moduleName}"
            ];
        }

        // Si multi-tenant está activo, escanear también Admin y Tenant
        if (self::isMultiTenantEnabled()) {
            // Panel Admin de Tenant
            $adminPath = realpath(self::$coreControllersPath . '/Admin');
            if ($adminPath && is_dir($adminPath)) {
                $directories[] = [
                    'path' => $adminPath,
                    'type' => 'admin',
                    'label' => 'Admin (Tenant)'
                ];
            }

            // Controladores de Tenant
            $tenantPath = realpath(self::$coreControllersPath . '/Tenant');
            if ($tenantPath && is_dir($tenantPath)) {
                $directories[] = [
                    'path' => $tenantPath,
                    'type' => 'tenant',
                    'label' => 'Tenant'
                ];
            }
        }

        return $directories;
    }

    /**
     * Escanea todos los controladores y extrae los slugs de permisos
     *
     * @param bool $includeDetails Si true, incluye información del archivo fuente
     * @return array Lista de slugs únicos encontrados
     */
    public static function scanCodePermissions(bool $includeDetails = true): array
    {
        $permissions = [];
        $directories = self::getDirectoriesToScan();

        foreach ($directories as $dirInfo) {
            $path = $dirInfo['path'];
            $type = $dirInfo['type'];
            $label = $dirInfo['label'];

            if (!is_dir($path)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path)
            );

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $content = file_get_contents($file->getPathname());

                    // Buscar checkPermission('slug') o checkPermission("slug")
                    if (preg_match_all("/checkPermission\(['\"]([^'\"]+)['\"]\)/", $content, $matches)) {
                        foreach ($matches[1] as $slug) {
                            if (!isset($permissions[$slug])) {
                                $permissions[$slug] = [
                                    'slug' => $slug,
                                    'files' => [],
                                    'types' => [],
                                ];
                            }

                            $relativePath = str_replace($path, '', $file->getPathname());
                            $permissions[$slug]['files'][] = $label . $relativePath;
                            if (!in_array($type, $permissions[$slug]['types'])) {
                                $permissions[$slug]['types'][] = $type;
                            }
                        }
                    }
                }
            }
        }

        ksort($permissions);
        return $permissions;
    }

    /**
     * Obtiene estadísticas del escaneo
     *
     * @return array Estadísticas por tipo de controlador
     */
    public static function getScanStats(): array
    {
        $permissions = self::scanCodePermissions();
        $stats = [
            'total' => count($permissions),
            'by_type' => [
                'superadmin' => 0,
                'admin' => 0,
                'tenant' => 0,
                'module' => 0,
            ],
            'multi_tenant_enabled' => self::isMultiTenantEnabled(),
            'directories_scanned' => count(self::getDirectoriesToScan()),
        ];

        foreach ($permissions as $perm) {
            foreach ($perm['types'] as $type) {
                if (isset($stats['by_type'][$type])) {
                    $stats['by_type'][$type]++;
                }
            }
        }

        return $stats;
    }

    /**
     * Obtiene los permisos que existen en la BD
     *
     * @param bool $includeAll Si true, incluye permisos de tenant también
     * @return array Lista de slugs en la BD
     */
    public static function getDatabasePermissions(bool $includeAll = false): array
    {
        try {
            $query = Database::table('permissions');

            if (!$includeAll) {
                $query->whereNull('tenant_id');
            }

            $permissions = $query->get();

            $result = [];
            foreach ($permissions as $perm) {
                $perm = (array) $perm;
                if (!empty($perm['slug'])) {
                    $result[$perm['slug']] = $perm;
                }
            }

            return $result;
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Compara permisos del código vs BD
     *
     * @return array [
     *   'in_code_only' => permisos en código pero no en BD,
     *   'in_db_only' => permisos en BD pero no en código,
     *   'synced' => permisos sincronizados
     * ]
     */
    public static function comparePermissions(): array
    {
        $codePermissions = self::scanCodePermissions();
        $dbPermissions = self::getDatabasePermissions(true);

        $codeSlugs = array_keys($codePermissions);
        $dbSlugs = array_keys($dbPermissions);

        return [
            'in_code_only' => array_diff($codeSlugs, $dbSlugs),
            'in_db_only' => array_diff($dbSlugs, $codeSlugs),
            'synced' => array_intersect($codeSlugs, $dbSlugs),
            'code_details' => $codePermissions,
            'db_details' => $dbPermissions,
            'stats' => self::getScanStats(),
        ];
    }

    /**
     * Sincroniza permisos: crea en BD los que faltan del código
     * Si un permiso existe en ambos tipos de controladores, se crea en ambos scopes
     *
     * @return array Resultado de la sincronización
     */
    public static function syncPermissions(): array
    {
        $comparison = self::comparePermissions();
        $created = [];
        $errors = [];

        foreach ($comparison['in_code_only'] as $slug) {
            try {
                // Generar nombre legible desde el slug
                $name = self::generateNameFromSlug($slug);
                $category = self::guessCategoryFromSlug($slug);

                // Determinar scopes basados en el tipo de controlador
                $codeDetails = $comparison['code_details'][$slug] ?? [];
                $scopes = self::determineScopesFromTypes($codeDetails['types'] ?? []);

                // Generar descripción específica basada en el slug
                $description = self::generateDescriptionFromSlug($slug);

                \Screenart\Musedock\Services\Panel\PermissionCatalog::ensure(Database::connect(),$slug,$name,$description);

                $created[] = $slug;
            } catch (\Exception $e) {
                $errors[$slug] = $e->getMessage();
            }
        }

        return [
            'created' => $created,
            'errors' => $errors,
            'already_synced' => $comparison['synced'],
            'orphaned_in_db' => $comparison['in_db_only'],
            'stats' => $comparison['stats'],
        ];
    }

    /**
     * Determina los scopes basados en los tipos de controlador donde se usa el permiso
     *
     * Lógica CORREGIDA:
     * - Si está SOLO en Superadmin → ['superadmin']
     * - Si está SOLO en Tenant/Admin/Module → ['tenant']
     * - Si está en AMBOS → ['superadmin', 'tenant'] (crear en ambos scopes)
     *
     * @param array $types Array de tipos ['superadmin', 'admin', 'tenant', 'module']
     * @return array Array de scopes donde debe crearse el permiso
     */
    private static function determineScopesFromTypes(array $types): array
    {
        $scopes = [];

        // Verificar si está en controladores Superadmin
        $inSuperadmin = in_array('superadmin', $types);

        // Verificar si está en controladores Tenant/Admin/Module
        $inTenant = in_array('tenant', $types) || in_array('admin', $types) || in_array('module', $types);

        if ($inSuperadmin) {
            $scopes[] = 'superadmin';
        }

        if ($inTenant) {
            $scopes[] = 'tenant';
        }

        // Si no está en ninguno (caso raro), por defecto es tenant
        if (empty($scopes)) {
            $scopes[] = 'tenant';
        }

        return $scopes;
    }

    /**
     * Determina el scope basado en los tipos de controlador (versión simple para compatibilidad)
     *
     * @deprecated Usar determineScopesFromTypes() para soporte de múltiples scopes
     * @param array $types Array de tipos ['superadmin', 'admin', 'tenant', 'module']
     * @return string 'superadmin' o 'tenant'
     */
    private static function determineScopeFromTypes(array $types): string
    {
        $scopes = self::determineScopesFromTypes($types);
        return $scopes[0] ?? 'tenant';
    }

    /**
     * REGENERA TODOS los permisos desde cero
     *
     * 1. Elimina TODOS los permisos globales (tenant_id IS NULL)
     * 2. Escanea el código y crea los permisos con el scope correcto
     * 3. Si un permiso existe en AMBOS tipos de controladores, se crea en AMBOS scopes
     * 4. NO elimina permisos específicos de tenant (tenant_id IS NOT NULL)
     *
     * ADVERTENCIA: Esto eliminará asignaciones de permisos a roles.
     * Usar con precaución.
     *
     * @return array Resultado de la regeneración
     */
    public static function regenerateAllPermissions(): array
    {
        // Reconcile definitions without destroying role assignments or issuing duplicate scopes.
        $sync=self::syncPermissions();$counts=['superadmin'=>0,'tenant'=>0];
        foreach(Database::connect()->query('SELECT scope,COUNT(*) AS n FROM permissions WHERE tenant_id IS NULL GROUP BY scope')->fetchAll(\PDO::FETCH_ASSOC)as$row)$counts[$row['scope']]=(int)$row['n'];
        return ['deleted'=>0,'created'=>$sync['created'],'errors'=>$sync['errors'],'by_scope'=>$counts,'duplicated_in_both'=>[]];
    }

    /**
     * Actualiza las descripciones de permisos existentes que tienen la descripción genérica
     * Esto permite mejorar las descripciones de permisos ya sincronizados
     *
     * @return array Resultado de la actualización [updated => [], errors => []]
     */
    public static function updateExistingDescriptions(): array
    {
        $updated = [];
        $errors = [];

        try {
            // Obtener todos los permisos con descripción genérica
            $permissions = Database::table('permissions')
                ->where('description', 'Permiso detectado automáticamente desde el código')
                ->get();

            foreach ($permissions as $perm) {
                $perm = (array) $perm;
                $slug = $perm['slug'] ?? '';

                if (empty($slug)) {
                    continue;
                }

                try {
                    $newDescription = self::generateDescriptionFromSlug($slug);

                    Database::table('permissions')
                        ->where('id', $perm['id'])
                        ->update([
                            'description' => $newDescription,
                            'updated_at' => date('Y-m-d H:i:s')
                        ]);

                    $updated[] = [
                        'slug' => $slug,
                        'old' => $perm['description'],
                        'new' => $newDescription
                    ];
                } catch (\Exception $e) {
                    $errors[$slug] = $e->getMessage();
                }
            }
        } catch (\Exception $e) {
            $errors['_global'] = $e->getMessage();
        }

        return [
            'updated' => $updated,
            'errors' => $errors,
            'count' => count($updated)
        ];
    }

    /**
     * Obtiene lista simple de slugs para usar en datalist
     *
     * @return array
     */
    public static function getSuggestedSlugs(): array
    {
        $codePermissions = self::scanCodePermissions(false);
        return array_keys($codePermissions);
    }

    /**
     * Obtiene permisos agrupados por tipo de controlador
     *
     * @return array
     */
    public static function getPermissionsByType(): array
    {
        $permissions = self::scanCodePermissions();
        $grouped = [
            'superadmin' => [],
            'admin' => [],
            'tenant' => [],
            'module' => [],
        ];

        foreach ($permissions as $slug => $info) {
            foreach ($info['types'] as $type) {
                if (isset($grouped[$type])) {
                    $grouped[$type][$slug] = $info;
                }
            }
        }

        return $grouped;
    }
}
