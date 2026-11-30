<?php
namespace Screenart\Musedock;

use Screenart\Musedock\Database;
use Screenart\Musedock\Logger;

/**
 * Gestor de Plugins por Tenant
 *
 * Permite que cada tenant tenga sus propios plugins privados aislados del sistema base
 * y de otros tenants.
 */
class TenantPluginManager
{
    /**
     * Obtener directorio de plugins de un tenant
     *
     * @param int $tenantId ID del tenant
     * @return string Ruta absoluta al directorio de plugins
     */
    public static function getPluginsPath(int $tenantId): string
    {
        return APP_ROOT . "/storage/tenants/{$tenantId}/plugins";
    }

    /**
     * Slug seguro de plugin: solo minúsculas, dígitos y guiones. Nunca contiene "/" ni "..",
     * así que no puede salir del directorio de plugins.
     */
    public static function isValidSlug(string $slug): bool
    {
        return (bool) preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/D', $slug);
    }

    /**
     * La subida de plugins por ZIP desde el panel del tenant ejecuta código PHP arbitrario en el
     * servidor compartido, así que está desactivada salvo que se active expresamente en .env
     * (TENANT_PLUGIN_UPLOAD_ENABLED=true). Los plugins ya instalados siguen funcionando.
     */
    public static function uploadsEnabled(): bool
    {
        return filter_var(Env::get('TENANT_PLUGIN_UPLOAD_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }

    /** ¿Existe un plugin compartido con ese slug? Un tenant no puede suplantarlo con el suyo. */
    public static function isSharedSlug(string $slug): bool
    {
        foreach (self::getAllSharedPluginsPaths() as $directory) {
            if (is_dir($directory . '/' . $slug)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Sincronizar plugins del tenant desde disco a base de datos
     *
     * @param int $tenantId ID del tenant
     * @return array Resultados de la sincronización
     */
    public static function syncTenantPlugins(int $tenantId): array
    {
        $pluginsDir = self::getPluginsPath($tenantId);
        $db = Database::connect();

        Logger::info("TenantPluginManager: Sincronizando plugins del tenant {$tenantId}");

        $results = [
            'registered' => [],
            'updated' => [],
            'errors' => []
        ];

        // Crear directorio si no existe
        if (!is_dir($pluginsDir)) {
            mkdir($pluginsDir, 0755, true);
            Logger::info("TenantPluginManager: Directorio de plugins creado para tenant {$tenantId}");
        }

        // Escanear directorio de plugins
        foreach (glob($pluginsDir . '/*', GLOB_ONLYDIR) as $pluginPath) {
            $slug = basename($pluginPath);
            $metadataFile = $pluginPath . '/plugin.json';

            if (!file_exists($metadataFile)) {
                Logger::warning("TenantPluginManager: No existe plugin.json en {$slug}");
                $results['errors'][] = "Plugin {$slug}: Falta plugin.json";
                continue;
            }

            // Validar integridad del plugin
            $validation = self::validatePlugin($pluginPath);
            if (!$validation['valid']) {
                Logger::error("TenantPluginManager: Plugin {$slug} no pasó validación", $validation['errors']);
                $results['errors'][] = "Plugin {$slug}: " . implode(', ', $validation['errors']);
                continue;
            }

            // Leer metadata
            $metadata = json_decode(file_get_contents($metadataFile), true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                Logger::error("TenantPluginManager: Error al decodificar plugin.json de {$slug}");
                $results['errors'][] = "Plugin {$slug}: JSON inválido";
                continue;
            }

            try {
                // Verificar si ya existe
                $stmt = $db->prepare("SELECT id, version FROM tenant_plugins WHERE tenant_id = :tenant_id AND slug = :slug");
                $stmt->execute(['tenant_id' => $tenantId, 'slug' => $slug]);
                $existing = $stmt->fetch(\PDO::FETCH_ASSOC);

                if (!$existing) {
                    // Nuevo plugin - registrar
                    $stmt = $db->prepare("
                        INSERT INTO tenant_plugins (tenant_id, slug, name, description, version, author, active, settings, permissions)
                        VALUES (:tenant_id, :slug, :name, :description, :version, :author, :active, :settings, :permissions)
                    ");

                    $stmt->execute([
                        'tenant_id' => $tenantId,
                        'slug' => $slug,
                        'name' => $metadata['name'] ?? ucfirst($slug),
                        'description' => $metadata['description'] ?? '',
                        'version' => $metadata['version'] ?? '1.0.0',
                        'author' => $metadata['author'] ?? 'Unknown',
                        'active' => 0, // Siempre desactivado: el manifiesto no decide su propia activación
                        'settings' => json_encode($metadata['settings'] ?? []),
                        'permissions' => json_encode($metadata['permissions'] ?? [])
                    ]);

                    Logger::info("TenantPluginManager: Plugin {$slug} registrado para tenant {$tenantId}");
                    $results['registered'][] = $slug;

                } elseif (version_compare($metadata['version'], $existing['version'], '>')) {
                    // Actualizar versión
                    $stmt = $db->prepare("
                        UPDATE tenant_plugins
                        SET name = :name, description = :description, version = :version, author = :author, updated_at = NOW()
                        WHERE tenant_id = :tenant_id AND slug = :slug
                    ");

                    $stmt->execute([
                        'tenant_id' => $tenantId,
                        'slug' => $slug,
                        'name' => $metadata['name'] ?? ucfirst($slug),
                        'description' => $metadata['description'] ?? '',
                        'version' => $metadata['version'],
                        'author' => $metadata['author'] ?? 'Unknown'
                    ]);

                    Logger::info("TenantPluginManager: Plugin {$slug} actualizado a v{$metadata['version']} para tenant {$tenantId}");
                    $results['updated'][] = "{$slug} (v{$existing['version']} → v{$metadata['version']})";
                }

            } catch (\Exception $e) {
                Logger::error("TenantPluginManager: Error al sincronizar plugin {$slug}", ['error' => $e->getMessage()]);
                $results['errors'][] = "Plugin {$slug}: " . $e->getMessage();
            }
        }

        return $results;
    }

    /**
     * Validar plugin antes de instalarlo (SEGURIDAD CRÍTICA)
     *
     * @param string $pluginPath Ruta al directorio del plugin
     * @return array ['valid' => bool, 'errors' => array]
     */
    public static function validatePlugin(string $pluginPath): array
    {
        $errors = [];

        // 1. Verificar estructura básica
        $requiredFiles = ['plugin.json'];
        foreach ($requiredFiles as $file) {
            if (!file_exists($pluginPath . '/' . $file)) {
                $errors[] = "Falta archivo requerido: {$file}";
            }
        }

        if (!empty($errors)) {
            return ['valid' => false, 'errors' => $errors];
        }

        // 2. Validar plugin.json
        $metadata = json_decode(file_get_contents($pluginPath . '/plugin.json'), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $errors[] = "plugin.json inválido: " . json_last_error_msg();
        }

        if (empty($metadata['name'])) {
            $errors[] = "Falta campo 'name' en plugin.json";
        }

        if (empty($metadata['version'])) {
            $errors[] = "Falta campo 'version' en plugin.json";
        }

        // 3. Escanear código en busca de funciones peligrosas
        $dangerousFunctions = [
            'eval', 'exec', 'system', 'shell_exec', 'passthru',
            'proc_open', 'popen', 'curl_exec', 'curl_multi_exec',
            'parse_ini_file', 'show_source'
        ];

        // Recorrido recursivo real (glob('/**/') solo baja un nivel y omitía los de la raíz).
        // Es una comprobación orientativa: la protección real es que la subida esté desactivada.
        $phpFiles = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($pluginPath, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $entry) {
            if ($entry->isLink()) {
                $errors[] = "Enlace simbólico no permitido: " . $entry->getFilename();
                continue;
            }
            $ext = strtolower($entry->getExtension());
            if ($entry->getFilename() === '.htaccess' || $entry->getFilename() === '.user.ini') {
                $errors[] = "Archivo no permitido: " . $entry->getFilename();
            }
            if (in_array($ext, ['php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'inc'], true)) {
                $phpFiles[] = $entry->getPathname();
            }
        }
        foreach ($phpFiles as $file) {
            $content = file_get_contents($file);

            foreach ($dangerousFunctions as $func) {
                if (preg_match('/\b' . preg_quote($func, '/') . '\s*\(/i', $content)) {
                    $errors[] = "Función peligrosa detectada: {$func} en " . basename($file);
                }
            }

            // Detectar intentos de acceso a archivos sensibles
            if (preg_match('/\.(env|config\.php|database\.php)/i', $content)) {
                $errors[] = "Posible acceso a archivos sensibles en " . basename($file);
            }
        }

        // 4. Validar permisos solicitados
        if (!empty($metadata['permissions'])) {
            $allowedPermissions = ['database.read', 'database.write', 'files.read', 'files.write', 'api.call'];
            foreach ($metadata['permissions'] as $permission) {
                if (!in_array($permission, $allowedPermissions)) {
                    $errors[] = "Permiso no reconocido: {$permission}";
                }
            }
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors
        ];
    }

    /**
     * Instalar plugin desde archivo ZIP
     *
     * @param int $tenantId ID del tenant
     * @param string $zipPath Ruta al archivo ZIP
     * @return array Resultado de la instalación
     */
    public static function install(int $tenantId, string $zipPath): array
    {
        $pluginsDir = self::getPluginsPath($tenantId);

        if (!self::uploadsEnabled()) {
            Logger::warning("TenantPluginManager: subida de plugin rechazada para tenant {$tenantId} (TENANT_PLUGIN_UPLOAD_ENABLED desactivado)");
            return ['success' => false, 'error' => 'La instalación de plugins desde ZIP está desactivada en este servidor. Contacta con el administrador.'];
        }

        try {
            // Extraer ZIP a directorio temporal
            $tempDir = sys_get_temp_dir() . '/musedock_plugin_' . uniqid();
            mkdir($tempDir, 0755, true);

            $zip = new \ZipArchive();
            if ($zip->open($zipPath) !== true) {
                throw new \Exception("No se pudo abrir el archivo ZIP");
            }

            $zip->extractTo($tempDir);
            $zip->close();

            // Validar plugin
            $validation = self::validatePlugin($tempDir);
            if (!$validation['valid']) {
                throw new \Exception("Validación fallida: " . implode(', ', $validation['errors']));
            }

            // Leer metadata
            $metadata = json_decode(file_get_contents($tempDir . '/plugin.json'), true);
            $slug = is_string($metadata['slug'] ?? null) ? $metadata['slug'] : '';
            if (!self::isValidSlug($slug)) {
                throw new \Exception("Slug de plugin inválido: usa solo minúsculas, números y guiones.");
            }
            if (self::isSharedSlug($slug)) {
                throw new \Exception("Ya existe un plugin del sistema con ese slug.");
            }

            // Mover a directorio final, comprobando que queda dentro del directorio de plugins
            if (!is_dir($pluginsDir)) {
                mkdir($pluginsDir, 0755, true);
            }
            $baseReal = realpath($pluginsDir);
            if ($baseReal === false) {
                throw new \Exception("No se pudo preparar el directorio de plugins.");
            }
            $finalDir = $baseReal . '/' . $slug;
            if (file_exists($finalDir) || is_link($finalDir)) {
                throw new \Exception("El plugin ya existe. Desinstálalo primero.");
            }

            if (!rename($tempDir, $finalDir)) {
                throw new \Exception("No se pudo mover el plugin a su directorio.");
            }

            // Sincronizar con base de datos
            self::syncTenantPlugins($tenantId);

            Logger::info("TenantPluginManager: Plugin {$slug} instalado correctamente para tenant {$tenantId}");

            return ['success' => true, 'slug' => $slug, 'name' => $metadata['name']];

        } catch (\Exception $e) {
            Logger::error("TenantPluginManager: Error al instalar plugin", ['error' => $e->getMessage()]);

            // Limpiar
            if (isset($tempDir) && is_dir($tempDir)) {
                self::deleteDirectory($tempDir);
            }

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Desinstalar plugin de un tenant
     *
     * @param int $tenantId ID del tenant
     * @param string $slug Slug del plugin
     * @return bool Éxito de la operación
     */
    public static function uninstall(int $tenantId, string $slug): bool
    {
        if (!self::isValidSlug($slug)) {
            Logger::warning("TenantPluginManager: slug inválido al desinstalar en tenant {$tenantId}");
            return false;
        }
        $db = Database::connect();
        $pluginPath = self::getPluginsPath($tenantId) . '/' . $slug;

        try {
            // Eliminar de base de datos
            $stmt = $db->prepare("DELETE FROM tenant_plugins WHERE tenant_id = :tenant_id AND slug = :slug");
            $stmt->execute(['tenant_id' => $tenantId, 'slug' => $slug]);

            // Eliminar archivos
            if (is_dir($pluginPath)) {
                self::deleteDirectory($pluginPath);
            }

            Logger::info("TenantPluginManager: Plugin {$slug} desinstalado del tenant {$tenantId}");
            return true;

        } catch (\Exception $e) {
            Logger::error("TenantPluginManager: Error al desinstalar plugin {$slug}", ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Activar/desactivar plugin
     *
     * @param int $tenantId ID del tenant
     * @param string $slug Slug del plugin
     * @param bool $active Estado a establecer
     * @return bool Éxito de la operación
     */
    public static function toggle(int $tenantId, string $slug, bool $active): bool
    {
        $db = Database::connect();

        try {
            $stmt = $db->prepare("UPDATE tenant_plugins SET active = :active WHERE tenant_id = :tenant_id AND slug = :slug");
            $stmt->execute([
                'tenant_id' => $tenantId,
                'slug' => $slug,
                'active' => (int)$active
            ]);

            $action = $active ? 'activado' : 'desactivado';
            Logger::info("TenantPluginManager: Plugin {$slug} {$action} para tenant {$tenantId}");

            return true;

        } catch (\Exception $e) {
            Logger::error("TenantPluginManager: Error al cambiar estado del plugin {$slug}", ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Obtener plugins activos de un tenant
     *
     * @param int $tenantId ID del tenant
     * @return array Lista de plugins activos
     */
    public static function getActivePlugins(int $tenantId): array
    {
        $db = Database::connect();

        $stmt = $db->prepare("SELECT * FROM tenant_plugins WHERE tenant_id = :tenant_id AND active = 1 ORDER BY name");
        $stmt->execute(['tenant_id' => $tenantId]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Obtener todos los plugins de un tenant (activos e inactivos)
     *
     * @param int $tenantId ID del tenant
     * @return array Lista de todos los plugins
     */
    public static function getAllPlugins(int $tenantId): array
    {
        $db = Database::connect();

        $stmt = $db->prepare("SELECT * FROM tenant_plugins WHERE tenant_id = :tenant_id ORDER BY name");
        $stmt->execute(['tenant_id' => $tenantId]);

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /**
     * Obtener directorio de plugins compartidos
     *
     * @return string Ruta absoluta al directorio de plugins compartidos
     */
    public static function getSharedPluginsPath(): string
    {
        return APP_ROOT . '/plugins/tenant-shared';
    }

    /**
     * Obtener todos los directorios de plugins compartidos (local + privado externo).
     *
     * @return array Lista de rutas absolutas
     */
    public static function getAllSharedPluginsPaths(): array
    {
        $paths = [self::getSharedPluginsPath()];

        $privatePath = function_exists('env') ? env('PRIVATE_PLUGINS_PATH') : ($_ENV['PRIVATE_PLUGINS_PATH'] ?? null);
        if ($privatePath) {
            $externalDir = rtrim($privatePath, '/') . '/tenant-shared';
            if (is_dir($externalDir)) {
                $paths[] = $externalDir;
            }
        }

        return $paths;
    }

    /**
     * Resolver la ruta real de un plugin para un tenant
     *
     * Busca primero en el directorio del tenant (permite overrides),
     * luego en los directorios de plugins compartidos (local + privado).
     *
     * @param int $tenantId ID del tenant
     * @param string $slug Slug del plugin
     * @return string|null Ruta absoluta al directorio del plugin, o null si no existe
     */
    public static function resolvePluginPath(int $tenantId, string $slug): ?string
    {
        if (!self::isValidSlug($slug)) {
            return null;
        }
        // 1. Buscar en tenant-specific (prioridad)
        $tenantPath = self::getPluginsPath($tenantId) . '/' . $slug;
        if (is_dir($tenantPath)) {
            return $tenantPath;
        }

        // 2. Buscar en todos los directorios de tenant-shared (local + privado)
        foreach (self::getAllSharedPluginsPaths() as $sharedDir) {
            $sharedPath = $sharedDir . '/' . $slug;
            if (is_dir($sharedPath)) {
                return $sharedPath;
            }
        }

        return null;
    }

    /**
     * Listar plugins compartidos disponibles
     *
     * Escanea plugins/tenant-shared/ y retorna metadata de cada plugin.
     *
     * @return array Lista de plugins compartidos con metadata
     */
    public static function getAvailableSharedPlugins(): array
    {
        $plugins = [];

        foreach (self::getAllSharedPluginsPaths() as $sharedDir) {
            if (!is_dir($sharedDir)) {
                continue;
            }

            foreach (glob($sharedDir . '/*', GLOB_ONLYDIR) as $pluginPath) {
                $metadataFile = $pluginPath . '/plugin.json';
                if (!file_exists($metadataFile)) {
                    continue;
                }

                $metadata = json_decode(file_get_contents($metadataFile), true);
                if (json_last_error() !== JSON_ERROR_NONE) {
                    continue;
                }

                $slug = basename($pluginPath);
                $plugins[] = [
                    'slug' => $slug,
                    'name' => $metadata['name'] ?? ucfirst($slug),
                    'description' => $metadata['description'] ?? '',
                    'version' => $metadata['version'] ?? '1.0.0',
                    'author' => $metadata['author'] ?? 'MuseDock',
                    'icon' => $metadata['admin_menu']['icon'] ?? 'puzzle',
                ];
            }
        }

        return $plugins;
    }

    /**
     * Verificar si un plugin está activo para un tenant
     *
     * @param int $tenantId ID del tenant
     * @param string $slug Slug del plugin
     * @return bool True si está activo
     */
    public static function isPluginActive(int $tenantId, string $slug): bool
    {
        try {
            $db = Database::connect();
            $stmt = $db->prepare("SELECT active FROM tenant_plugins WHERE tenant_id = :tenant_id AND slug = :slug");
            $stmt->execute(['tenant_id' => $tenantId, 'slug' => $slug]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            return $result ? (bool) $result['active'] : false;
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Activar un plugin compartido para un tenant
     *
     * Inserta o actualiza el registro en tenant_plugins con active=1.
     * Lee la metadata del plugin.json compartido para los datos.
     *
     * @param int $tenantId ID del tenant
     * @param string $slug Slug del plugin
     * @return bool Éxito de la operación
     */
    public static function activateSharedPlugin(int $tenantId, string $slug): bool
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]*$/D',$slug)) return false;
        $sharedPath=null;
        foreach (self::getAllSharedPluginsPaths() as $directory) {
            if (is_file($directory.'/'.$slug.'/plugin.json')) { $sharedPath=$directory.'/'.$slug; break; }
        }
        if (!$sharedPath) return false;
        $metadataFile = $sharedPath . '/plugin.json';

        if (!file_exists($metadataFile)) {
            Logger::error("TenantPluginManager: Plugin compartido {$slug} no existe en tenant-shared");
            return false;
        }

        $metadata = json_decode(file_get_contents($metadataFile), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }

        try {
            $db = Database::connect();

            // Verificar si ya existe el registro
            $stmt = $db->prepare("SELECT id FROM tenant_plugins WHERE tenant_id = :tenant_id AND slug = :slug");
            $stmt->execute(['tenant_id' => $tenantId, 'slug' => $slug]);
            $existing = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($existing) {
                // Actualizar a activo
                $stmt = $db->prepare("UPDATE tenant_plugins SET active = 1, updated_at = NOW() WHERE tenant_id = :tenant_id AND slug = :slug");
                $stmt->execute(['tenant_id' => $tenantId, 'slug' => $slug]);
            } else {
                // Insertar nuevo registro activo
                $stmt = $db->prepare("
                    INSERT INTO tenant_plugins (tenant_id, slug, name, description, version, author, active, settings, permissions)
                    VALUES (:tenant_id, :slug, :name, :description, :version, :author, 1, :settings, :permissions)
                ");
                $stmt->execute([
                    'tenant_id' => $tenantId,
                    'slug' => $slug,
                    'name' => $metadata['name'] ?? ucfirst($slug),
                    'description' => $metadata['description'] ?? '',
                    'version' => $metadata['version'] ?? '1.0.0',
                    'author' => $metadata['author'] ?? 'MuseDock',
                    'settings' => json_encode($metadata['settings'] ?? []),
                    'permissions' => json_encode($metadata['permissions'] ?? []),
                ]);
            }

            Logger::info("TenantPluginManager: Plugin compartido {$slug} activado para tenant {$tenantId}");
            (new \Screenart\Musedock\Controllers\Tenant\PluginsController())->syncPluginMenus($tenantId, $slug, true);
            return true;

        } catch (\Exception $e) {
            Logger::error("TenantPluginManager: Error al activar plugin compartido {$slug}", ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Desactivar un plugin compartido para un tenant
     *
     * Solo pone active=0, no borra archivos (son compartidos).
     *
     * @param int $tenantId ID del tenant
     * @param string $slug Slug del plugin
     * @return bool Éxito de la operación
     */
    public static function deactivateSharedPlugin(int $tenantId, string $slug): bool
    {
        try {
            $db = Database::connect();
            $stmt = $db->prepare("UPDATE tenant_plugins SET active = 0, updated_at = NOW() WHERE tenant_id = :tenant_id AND slug = :slug");
            $stmt->execute(['tenant_id' => $tenantId, 'slug' => $slug]);

            Logger::info("TenantPluginManager: Plugin compartido {$slug} desactivado para tenant {$tenantId}");
            (new \Screenart\Musedock\Controllers\Tenant\PluginsController())->syncPluginMenus($tenantId, $slug, false);
            return true;

        } catch (\Exception $e) {
            Logger::error("TenantPluginManager: Error al desactivar plugin compartido {$slug}", ['error' => $e->getMessage()]);
            return false;
        }
    }

    /**
     * Eliminar directorio recursivamente
     *
     * @param string $dir Ruta del directorio
     * @return bool Éxito de la operación
     */
    private static function deleteDirectory(string $dir): bool
    {
        if (!is_dir($dir)) {
            return false;
        }

        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? self::deleteDirectory($path) : unlink($path);
        }

        return rmdir($dir);
    }
}
