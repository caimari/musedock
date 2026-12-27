<?php
/**
 * Encuadre automático de las tarjetas (Services\CardAutoFocus): analiza las portadas nuevas o
 * cambiadas, busca las caras y guarda el punto focal. El encuadre elegido a mano manda siempre.
 *
 * Uso: php cli/cron-card-autofocus.php [--limit=20] [--verbose]
 *      php cli/cron-card-autofocus.php --test=/ruta/o/url/de/imagen   (solo muestra el resultado)
 * Cron: * * * * * (cada minuto; un candado evita dos ejecuciones a la vez)
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/core/Env.php';
\Screenart\Musedock\Env::load();

use Screenart\Musedock\Services\CardAutoFocus;

$opts = getopt('', ['limit::', 'verbose', 'test::']);

if (isset($opts['test'])) {
    $img = CardAutoFocus::load((string) $opts['test']);
    if (!$img) { echo "No se pudo abrir la imagen\n"; exit(1); }
    $t = microtime(true);
    $r = CardAutoFocus::analyze($img);
    printf("%dx%d · %d ms · encuadre: %s\n", imagesx($img), imagesy($img), (microtime(true) - $t) * 1000, $r['pos'] ?? 'sin cara (centrada)');
    foreach ($r['faces'] as $f) printf("  cara x%.2f y%.2f w%.2f h%.2f (%d)\n", $f['x'], $f['y'], $f['w'], $f['h'], $f['n']);
    exit(0);
}

if (!CardAutoFocus::available()) {
    exit(0); // migración pendiente
}

$lock = fopen(APP_ROOT . '/storage/cache/card-autofocus.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

$verbose = isset($opts['verbose']);
$r = CardAutoFocus::run(max(1, (int) ($opts['limit'] ?? 20)), 50, $verbose);
if ($r['done'] > 0) {
    echo date('c') . " encuadre automático: {$r['done']} portadas, {$r['found']} con cara\n";
}
