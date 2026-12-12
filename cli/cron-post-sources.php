<?php
/**
 * Limpieza diaria de «Fuentes y notas»: fichas de artículos borrados y de borradores sin tocar en 90 días.
 * Uso: php cli/cron-post-sources.php [--dry-run]
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/core/Env.php';
\Screenart\Musedock\Env::load();

use Screenart\Musedock\Services\PostSources;

if (!PostSources::available()) {
    exit(0);
}
$dry = in_array('--dry-run', $argv ?? [], true);
$r = PostSources::cleanup($dry);
echo date('c') . ' fuentes y notas' . ($dry ? ' (simulación)' : '') . ": huérfanas {$r['orphans']}, borradores abandonados {$r['abandoned']}\n";
