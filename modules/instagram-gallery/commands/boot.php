<?php
/** Arranque común de las tareas de Social Publisher: base de datos, clases y registro. */
if (PHP_SAPI !== 'cli') { exit(1); }
if (!defined('APP_ROOT')) {
    // Raíz del CMS. Con el módulo en modules/<slug>/commands son 3 niveles; si vive en otra carpeta (módulo privado
    // en PRIVATE_MODULES_PATH) se usa MUSEDOCK_APP_ROOT o el CMS (httpdocs) junto a esa carpeta. Lo normal es que
    // quien lo lanza (cli/module-run.php) ya defina APP_ROOT.
    $__roots = array_filter([getenv('MUSEDOCK_APP_ROOT') ?: null, dirname(__DIR__, 3), dirname(__DIR__, 3) . '/httpdocs']);
    $__found = null;
    foreach ($__roots as $__r) {
        if (is_file($__r . '/vendor/autoload.php') && is_file($__r . '/core/Env.php')) { $__found = $__r; break; }
    }
    if ($__found === null) { fwrite(STDERR, "No se encuentra la raíz del CMS (define MUSEDOCK_APP_ROOT).\n"); exit(1); }
    define('APP_ROOT', $__found);
    unset($__roots, $__found, $__r);
}
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/core/Env.php';
\Screenart\Musedock\Env::load();
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/core/helpers.php';
require_once dirname(__DIR__) . '/services/load.php';
require_once dirname(__DIR__) . '/helpers.php';

$pdo = \Screenart\Musedock\Database::connect();
// En la réplica (solo lectura) no hay nada que hacer: publica el servidor que manda
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql' && $pdo->query('SELECT pg_is_in_recovery()::int')->fetchColumn()) {
    exit(0);
}
\Modules\InstagramGallery\Models\InstagramConnection::setPdo($pdo);
\Modules\InstagramGallery\Models\InstagramPost::setPdo($pdo);
\Modules\InstagramGallery\Models\InstagramSetting::setPdo($pdo);
