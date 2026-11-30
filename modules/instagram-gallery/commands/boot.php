<?php
/** Arranque común de las tareas de Social Publisher: base de datos, clases y registro. */
if (PHP_SAPI !== 'cli') { exit(1); }
if (!defined('APP_ROOT')) { define('APP_ROOT', dirname(__DIR__, 3)); }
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
