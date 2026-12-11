<?php

namespace Screenart\Musedock\Controllers\Superadmin;

use Screenart\Musedock\View;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Services\LicenseClient;
use Screenart\Musedock\Traits\RequiresPermission;

class PluginStoreController
{
    private const SLUG_PATTERN = '/^[a-z0-9][a-z0-9-]{0,63}$/';

    use RequiresPermission;

    public function index()
    {
        SessionSecurity::startSession();
        $this->checkPermission('modules.manage');

        $catalog = LicenseClient::getCatalog();
        // Only show CMS products (not panel)
        $catalog = array_values(array_filter($catalog, fn($p) => ($p['target'] ?? 'cms') === 'cms'));
        $storedLicenses = LicenseClient::getStoredLicenses();

        // Check which products are installed locally
        $installed = [];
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
            $product['license_expires'] = null;

            // Check if installed on disk
            if ($type === 'cms-plugin' && $privatPluginsPath) {
                $pluginJson = $privatPluginsPath . '/superadmin/' . $slug . '/plugin.json';
                if (file_exists($pluginJson)) {
                    $product['is_installed'] = true;
                    $meta = json_decode(file_get_contents($pluginJson), true);
                    $product['installed_version'] = $meta['version'] ?? null;
                }
                // Also check tenant-shared
                $pluginJsonShared = $privatPluginsPath . '/tenant-shared/' . $slug . '/plugin.json';
                if (!$product['is_installed'] && file_exists($pluginJsonShared)) {
                    $product['is_installed'] = true;
                    $meta = json_decode(file_get_contents($pluginJsonShared), true);
                    $product['installed_version'] = $meta['version'] ?? null;
                }
            } elseif ($type === 'cms-module' && $privateModulesPath) {
                $moduleJson = $privateModulesPath . '/' . $slug . '/module.json';
                if (file_exists($moduleJson)) {
                    $product['is_installed'] = true;
                    $meta = json_decode(file_get_contents($moduleJson), true);
                    $product['installed_version'] = $meta['version'] ?? null;
                }
            }

            // Check license
            $license = LicenseClient::findLicenseByProduct($slug);
            if ($license) {
                $product['has_license'] = true;
                $product['license_expires'] = $license['expires'] ?? null;
            }

            // Check if update available
            $product['update_available'] = false;
            if ($product['is_installed'] && $product['installed_version'] && ($product['current_version'] ?? null)) {
                $product['update_available'] = version_compare($product['current_version'], $product['installed_version'], '>');
            }
        }
        unset($product);

        return View::renderSuperadmin('plugin-store.index', [
            'title'   => 'Plugin Store',
            'catalog' => $catalog,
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

        $domain = $_SERVER['HTTP_HOST'] ?? ($_ENV['APP_URL'] ?? 'localhost');
        $domain = preg_replace('#^https?://#', '', $domain);

        // First try to activate domain if needed
        LicenseClient::activateLicense($key, $domain);

        // Then verify
        $result = LicenseClient::verifyLicense($key, $domain, $productSlug);

        if (!$result || !($result['valid'] ?? false)) {
            echo json_encode([
                'success' => false,
                'error'   => $result['error'] ?? 'Licencia no valida para este producto y dominio.',
            ]);
            return;
        }

        // Save to local storage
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
            'version' => $result['version'] ?? null,
        ]);
    }

    public function install()
    {
        SessionSecurity::startSession();
        $this->checkPermission('modules.manage');

        header('Content-Type: application/json');

        $productSlug = trim($_POST['product_slug'] ?? '');

        if (empty($productSlug)) {
            echo json_encode(['success' => false, 'error' => 'Producto no especificado.']);
            return;
        }

        if (!preg_match(self::SLUG_PATTERN, $productSlug)) {
            echo json_encode(['success' => false, 'error' => 'Identificador de producto no válido.']);
            return;
        }

        // Find stored license for this product
        $license = LicenseClient::findLicenseByProduct($productSlug);
        if (!$license) {
            echo json_encode(['success' => false, 'error' => 'No hay licencia verificada para este producto. Verifica primero.']);
            return;
        }

        $key = $license['key'];
        $productType = $license['product_type'] ?? 'cms-plugin';

        // Un módulo comercial nunca sustituye en silencio a uno público con el mismo slug (ModulePaths: gana el público).
        if ($productType === 'cms-module' && \Screenart\Musedock\ModulePaths::path($productSlug) !== null
            && !\Screenart\Musedock\ModulePaths::isPrivate($productSlug)) {
            echo json_encode(['success' => false, 'error' => "Ya existe un módulo público «{$productSlug}»: retíralo antes de instalar el comercial."]);
            return;
        }

        // Download ZIP
        $tmpFile = LicenseClient::downloadProduct($productSlug, $key);
        if (!$tmpFile || !file_exists($tmpFile)) {
            echo json_encode(['success' => false, 'error' => 'Error al descargar el producto. Comprueba la licencia.']);
            return;
        }

        // Determine target directory
        $privatPluginsPath = defined('PRIVATE_PLUGINS_PATH') ? PRIVATE_PLUGINS_PATH
            : ($_ENV['PRIVATE_PLUGINS_PATH'] ?? '');
        $privateModulesPath = defined('PRIVATE_MODULES_PATH') ? PRIVATE_MODULES_PATH
            : ($_ENV['PRIVATE_MODULES_PATH'] ?? '');

        if ($productType === 'cms-module') {
            $targetDir = $privateModulesPath . '/' . $productSlug;
        } else {
            // Default: plugin goes to superadmin
            $targetDir = $privatPluginsPath . '/superadmin/' . $productSlug;
        }

        if (empty($targetDir)) {
            @unlink($tmpFile);
            echo json_encode(['success' => false, 'error' => 'Ruta de destino no configurada. Revisa PRIVATE_PLUGINS_PATH / PRIVATE_MODULES_PATH en .env']);
            return;
        }

        // Extract ZIP
        $zip = new \ZipArchive();
        if ($zip->open($tmpFile) !== true) {
            @unlink($tmpFile);
            echo json_encode(['success' => false, 'error' => 'El archivo descargado no es un ZIP valido.']);
            return;
        }

        // Ninguna entrada del ZIP puede salir del destino (rutas absolutas, ../ o unidades)
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $norm = str_replace('\\', '/', (string) $zip->getNameIndex($i));
            if ($norm === '' || $norm[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $norm) || preg_match('#^[A-Za-z]:#', $norm) || str_contains($norm, "\0")) {
                $zip->close();
                @unlink($tmpFile);
                echo json_encode(['success' => false, 'error' => 'El paquete contiene rutas no permitidas.']);
                return;
            }
        }

        // Create target dir if not exists
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        // El destino resuelto debe quedar dentro de su carpeta base (evita enlaces simbólicos)
        $baseDirRaw = $productType === 'cms-module' ? (string) $privateModulesPath : (string) $privatPluginsPath . '/superadmin';
        $baseReal = realpath($baseDirRaw);
        $targetReal = realpath($targetDir);
        if ($baseReal === false || $targetReal === false || !str_starts_with($targetReal, $baseReal . DIRECTORY_SEPARATOR)) {
            $zip->close();
            @unlink($tmpFile);
            echo json_encode(['success' => false, 'error' => 'Ruta de destino no válida.']);
            return;
        }
        $targetDir = $targetReal;

        $zip->extractTo($targetDir);
        $zip->close();
        @unlink($tmpFile);

        // Run install.php if exists
        $installFile = $targetDir . '/install.php';
        if (file_exists($installFile)) {
            try {
                require_once $installFile;
            } catch (\Throwable $e) {
                // Log but don't fail the install
                error_log("Plugin Store install.php error for {$productSlug}: " . $e->getMessage());
            }
        }

        echo json_encode([
            'success' => true,
            'message' => "Producto '{$productSlug}' instalado correctamente.",
            'path'    => $targetDir,
        ]);
    }

    /**
     * Called by cron to verify all stored premium licenses.
     * Deactivates plugins/modules with expired licenses.
     */
    public static function checkLicenses(): void
    {
        $licenses = LicenseClient::getStoredLicenses();
        $domain = $_ENV['APP_URL'] ?? $_ENV['MAIN_DOMAIN'] ?? 'localhost';
        $domain = preg_replace('#^https?://#', '', $domain);

        foreach ($licenses as $key => $license) {
            $productSlug = $license['product_slug'] ?? '';
            if (empty($productSlug)) continue;

            // Se verifica con el dominio con el que se activó la licencia (el servidor la liga a un dominio);
            // APP_URL solo si el registro no lo guardó.
            $checkDomain = trim((string) ($license['domain'] ?? '')) !== '' ? (string) $license['domain'] : $domain;
            $result = LicenseClient::verifyLicense($key, $checkDomain, $productSlug);
            $verdict = LicenseClient::classifyVerification($result);

            if ($verdict === 'unreachable') {
                // El servidor de licencias no contestó: NO es una licencia inválida. No se cambia nada del registro
                // (verified_at conserva la última respuesta real; ModuleLicense da una gracia y luego avisa).
                error_log("License check: sin respuesta del servidor de licencias para '{$productSlug}'; se conserva el estado anterior");
                continue;
            }

            if ($verdict === 'invalid') {
                // El servidor contestó que no vale (caducada, anulada…). Nunca se escribe la clave en el log.
                error_log("License invalid for product '{$productSlug}'");

                // Update local record
                $license['expired'] = true;
                LicenseClient::saveLicense($key, $license);
            } else {
                // Update verification timestamp and version
                $license['expires'] = $result['expires'] ?? ($license['expires'] ?? null);
                $license['version'] = $result['version'] ?? ($license['version'] ?? null);
                $license['expired'] = false;
                LicenseClient::saveLicense($key, $license);
            }
        }
    }
}
