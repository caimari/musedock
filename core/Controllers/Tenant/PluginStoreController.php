<?php

namespace Screenart\Musedock\Controllers\Tenant;

use Screenart\Musedock\View;
use Screenart\Musedock\Env;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Services\LicenseClient;
use Screenart\Musedock\Traits\RequiresPermission;

class PluginStoreController
{
    use RequiresPermission;

    /** Slug permitido para productos del Plugin Store. */
    private const SLUG_PATTERN = '/^[a-z0-9][a-z0-9-]{0,63}$/';

    /**
     * Auditoría 2026-11-30: instalar/actualizar desde el panel de un tenant escribe código en
     * private-plugins/tenant-shared o private-modules, que comparten TODOS los tenants del
     * servidor. Queda desactivado salvo que se active expresamente en .env
     * (TENANT_PLUGIN_STORE_INSTALL_ENABLED=true), igual que TenantPluginManager::uploadsEnabled().
     * La verificación de licencias y el catálogo siguen funcionando.
     */
    public static function installEnabled(): bool
    {
        return filter_var(Env::get('TENANT_PLUGIN_STORE_INSTALL_ENABLED', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function index()
    {
        SessionSecurity::startSession();
        $this->checkPermission('modules.manage');

        $catalog = LicenseClient::getCatalog();

        // Filter: tenants only see CMS products (not panel)
        $catalog = array_filter($catalog, fn($p) => ($p['target'] ?? 'cms') === 'cms');

        // Check installed status
        $privatPluginsPath = defined('PRIVATE_PLUGINS_PATH') ? PRIVATE_PLUGINS_PATH
            : ($_ENV['PRIVATE_PLUGINS_PATH'] ?? '');
        $privateModulesPath = defined('PRIVATE_MODULES_PATH') ? PRIVATE_MODULES_PATH
            : ($_ENV['PRIVATE_MODULES_PATH'] ?? '');

        foreach ($catalog as &$product) {
            $slug = $product['slug'] ?? '';
            $type = $product['type'] ?? '';
            $product['is_installed'] = false;
            $product['installed_version'] = null;
            $product['has_license'] = false;

            // Slug del catálogo remoto: solo se usa en rutas si tiene formato válido
            if (!is_string($slug) || !preg_match(self::SLUG_PATTERN, $slug)) {
                $product['update_available'] = false;
                continue;
            }

            if ($type === 'cms-plugin' && $privatPluginsPath) {
                foreach (['tenant-shared', 'superadmin'] as $subdir) {
                    $pluginJson = $privatPluginsPath . '/' . $subdir . '/' . $slug . '/plugin.json';
                    if (file_exists($pluginJson)) {
                        $product['is_installed'] = true;
                        $meta = json_decode(file_get_contents($pluginJson), true);
                        $product['installed_version'] = $meta['version'] ?? null;
                        break;
                    }
                }
            } elseif ($type === 'cms-module' && $privateModulesPath) {
                $moduleJson = $privateModulesPath . '/' . $slug . '/module.json';
                if (file_exists($moduleJson)) {
                    $product['is_installed'] = true;
                    $meta = json_decode(file_get_contents($moduleJson), true);
                    $product['installed_version'] = $meta['version'] ?? null;
                }
            }

            $license = LicenseClient::findLicenseByProduct($slug);
            if ($license) {
                $product['has_license'] = true;
                $product['license_expires'] = $license['expires'] ?? null;
            }

            $product['update_available'] = false;
            if ($product['is_installed'] && $product['installed_version'] && ($product['current_version'] ?? null)) {
                $product['update_available'] = version_compare($product['current_version'], $product['installed_version'], '>');
            }
        }
        unset($product);

        return View::renderTenant('plugin-store.index', [
            'title'          => 'Plugin Store',
            'catalog'        => array_values($catalog),
            'installEnabled' => self::installEnabled(),
        ]);
    }

    public function verify()
    {
        SessionSecurity::startSession();
        $this->checkPermission('modules.manage');

        header('Content-Type: application/json');

        $key = trim($_POST['key'] ?? '');
        $productSlug = trim($_POST['product_slug'] ?? '');

        if (empty($key) || empty($productSlug)) {
            echo json_encode(['success' => false, 'error' => 'Introduce la clave de licencia y selecciona un producto.']);
            return;
        }

        if (!preg_match(self::SLUG_PATTERN, $productSlug)) {
            echo json_encode(['success' => false, 'error' => 'Identificador de producto no válido.']);
            return;
        }

        $domain = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $domain = preg_replace('#^https?://#', '', $domain);

        LicenseClient::activateLicense($key, $domain);
        $result = LicenseClient::verifyLicense($key, $domain, $productSlug);

        if (!$result || !($result['valid'] ?? false)) {
            echo json_encode([
                'success' => false,
                'error'   => $result['error'] ?? 'Licencia no valida para este producto y dominio.',
            ]);
            return;
        }

        LicenseClient::saveLicense($key, [
            'product_slug' => $productSlug,
            'product_type' => $result['product']['type'] ?? 'cms-plugin',
            'domain'       => $domain,
            'expires'      => $result['expires'] ?? null,
            'version'      => $result['version'] ?? null,
            'plan'         => $result['plan'] ?? 'yearly',
        ]);

        echo json_encode([
            'success' => true,
            'product' => $result['product'] ?? null,
            'expires' => $result['expires'] ?? null,
        ]);
    }

    public function install()
    {
        SessionSecurity::startSession();
        $this->checkPermission('modules.manage');

        header('Content-Type: application/json');

        if (!self::installEnabled()) {
            http_response_code(403);
            echo json_encode([
                'success' => false,
                'error'   => 'La instalación desde el panel del sitio está desactivada: los plugins y módulos premium se comparten entre todos los sitios del servidor. Pide al administrador de la plataforma que lo instale desde el panel de superadministración.',
            ]);
            return;
        }

        $productSlug = trim((string) ($_POST['product_slug'] ?? ''));

        if ($productSlug === '') {
            echo json_encode(['success' => false, 'error' => 'Producto no especificado.']);
            return;
        }

        if (!preg_match(self::SLUG_PATTERN, $productSlug)) {
            echo json_encode(['success' => false, 'error' => 'Identificador de producto no válido.']);
            return;
        }

        $license = LicenseClient::findLicenseByProduct($productSlug);
        if (!$license) {
            echo json_encode(['success' => false, 'error' => 'No hay licencia verificada para este producto.']);
            return;
        }

        $key = $license['key'];
        $productType = $license['product_type'] ?? 'cms-plugin';

        $tmpFile = LicenseClient::downloadProduct($productSlug, $key);
        if (!$tmpFile || !file_exists($tmpFile)) {
            echo json_encode(['success' => false, 'error' => 'Error al descargar el producto.']);
            return;
        }

        $privatPluginsPath = defined('PRIVATE_PLUGINS_PATH') ? PRIVATE_PLUGINS_PATH
            : ($_ENV['PRIVATE_PLUGINS_PATH'] ?? '');
        $privateModulesPath = defined('PRIVATE_MODULES_PATH') ? PRIVATE_MODULES_PATH
            : ($_ENV['PRIVATE_MODULES_PATH'] ?? '');

        $baseDir = $productType === 'cms-module'
            ? (string) $privateModulesPath
            : ($privatPluginsPath ? $privatPluginsPath . '/tenant-shared' : '');

        $baseReal = $baseDir !== '' ? realpath($baseDir) : false;
        if ($baseReal === false || !is_dir($baseReal)) {
            @unlink($tmpFile);
            echo json_encode(['success' => false, 'error' => 'Ruta de destino no configurada.']);
            return;
        }
        $targetDir = $baseReal . DIRECTORY_SEPARATOR . $productSlug;

        $zip = new \ZipArchive();
        if ($zip->open($tmpFile) !== true) {
            @unlink($tmpFile);
            echo json_encode(['success' => false, 'error' => 'Archivo descargado no es un ZIP valido.']);
            return;
        }

        // Ninguna entrada del ZIP puede salir del destino (rutas absolutas, ../ o unidades)
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string) $zip->getNameIndex($i);
            $norm = str_replace('\\', '/', $entry);
            if ($norm === '' || $norm[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $norm) || preg_match('#^[A-Za-z]:#', $norm) || str_contains($norm, "\0")) {
                $zip->close();
                @unlink($tmpFile);
                echo json_encode(['success' => false, 'error' => 'El paquete contiene rutas no permitidas.']);
                return;
            }
        }

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        // El destino resuelto debe quedar dentro de la carpeta base (evita enlaces simbólicos)
        $targetReal = realpath($targetDir);
        if ($targetReal === false || !str_starts_with($targetReal, $baseReal . DIRECTORY_SEPARATOR)) {
            $zip->close();
            @unlink($tmpFile);
            echo json_encode(['success' => false, 'error' => 'Ruta de destino no válida.']);
            return;
        }

        $zip->extractTo($targetReal);
        $zip->close();
        @unlink($tmpFile);

        // No se ejecuta install.php desde el contexto de un tenant: afectaría a todo el servidor.
        $message = "'{$productSlug}' instalado correctamente.";
        if (file_exists($targetReal . '/install.php')) {
            error_log("Plugin Store: {$productSlug} trae install.php; no se ejecuta desde el panel del tenant.");
            $message .= ' Su instalador (install.php) debe ejecutarlo el administrador de la plataforma.';
        }

        echo json_encode([
            'success' => true,
            'message' => $message,
        ]);
    }
}
