<?php
/**
 * Muestra, solo lectura, qué módulos comerciales con licencia guardada tienen una versión nueva disponible en el
 * servidor de licencias. No instala nada: para actualizar, php cli/module-install.php <producto>.
 *
 * Uso:  php cli/module-updates.php
 * Código de salida: 0 todo al día; 4 hay alguna actualización; 2 algún producto sin respuesta o con licencia rechazada.
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/core/Env.php';
\Screenart\Musedock\Env::load();

use Screenart\Musedock\ModulePaths;
use Screenart\Musedock\Services\LicenseClient;

$licenses = LicenseClient::getStoredLicenses();
if (!$licenses) {
    echo "No hay licencias guardadas.\n";
    exit(0);
}
$status = 0;
foreach ($licenses as $key => $lic) {
    $slug = (string) ($lic['product_slug'] ?? '');
    if ($slug === '') {
        continue;
    }
    $dir = ModulePaths::path($slug);
    $installed = '-';
    if ($dir !== null && is_file($dir . '/module.json')) {
        $installed = (string) (json_decode((string) file_get_contents($dir . '/module.json'), true)['version'] ?? '?');
    }
    $r = LicenseClient::manifest($slug, (string) $key);
    if ($r['status'] !== 'ok') {
        $msg = $r['status'] === 'denied' ? 'licencia rechazada por el servidor' : 'sin respuesta del servidor de licencias';
        echo str_pad($slug, 26) . ' instalada ' . str_pad($installed, 9) . " {$msg}\n";
        $status = max($status, 2);
        continue;
    }
    $latest = (string) ($r['data']['latest']['version'] ?? '');
    $min = $r['data']['latest']['min_cms_version'] ?? null;
    if ($latest === '') {
        echo str_pad($slug, 26) . ' instalada ' . str_pad($installed, 9) . " el servidor no publica versiones\n";
        continue;
    }
    if ($installed !== '-' && $installed !== '?' && version_compare($latest, $installed, '>')) {
        echo str_pad($slug, 26) . ' instalada ' . str_pad($installed, 9) . " DISPONIBLE {$latest}" . ($min ? " (requiere CMS ≥ {$min})" : '') . "\n";
        $status = $status === 0 ? 4 : $status;
    } else {
        echo str_pad($slug, 26) . ' instalada ' . str_pad($installed, 9) . " al día (última {$latest})\n";
    }
}
exit($status);
