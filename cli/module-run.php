<?php
/**
 * Ejecuta una tarea programada de un módulo, sea público (modules/) o privado (PRIVATE_MODULES_PATH), sin que el
 * cron conozca dónde está el módulo.
 *
 * Uso:  php cli/module-run.php <slug-del-módulo> <Tarea> [argumentos…]
 * Ej.:  php cli/module-run.php instagram-gallery ProcessQueue
 *
 * - Resuelve la carpeta con ModulePaths (un slug repetido en las dos carpetas usa siempre el público y se avisa).
 * - Ejecuta commands/<Tarea>.php del módulo; la tarea no puede salirse de esa carpeta.
 * - Si el módulo es comercial y no tiene licencia válida (ModuleLicense) NO ejecuta nada y sale con código 0: el
 *   cron no llena de errores y no se pierde ni se borra nada; al renovar la licencia vuelve a ejecutarse solo.
 *   (Las tareas no comprueban si el módulo está activado: eso lo decide cada tarea, como hasta ahora.)
 * - Códigos de salida: 0 ok o módulo dormido por licencia; 1 error de uso; 2 módulo o tarea inexistente.
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/core/Env.php';
\Screenart\Musedock\Env::load();

use Screenart\Musedock\ModuleLicense;
use Screenart\Musedock\ModulePaths;

$slug = $argv[1] ?? '';
$task = $argv[2] ?? '';
if ($slug === '' || $task === '' || !preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $task)) {
    fwrite(STDERR, "Uso: php cli/module-run.php <slug-del-módulo> <Tarea> [argumentos…]\n");
    exit(1);
}

$dir = ModulePaths::path($slug);
if ($dir === null) {
    fwrite(STDERR, "module-run: el módulo «{$slug}» no existe.\n");
    exit(2);
}

$commands = realpath($dir . '/commands');
$file = $commands !== false ? realpath($commands . '/' . $task . '.php') : false;
if ($file === false || !str_starts_with($file, $commands . '/')) {
    fwrite(STDERR, "module-run: el módulo «{$slug}» no tiene la tarea «{$task}».\n");
    exit(2);
}

if (!ModuleLicense::allows($slug)) {
    $lic = ModuleLicense::state($slug);
    echo date('c') . " module-run: «{$slug}» dormido por licencia ({$lic['state']}): {$lic['reason']}\n";
    exit(0);
}

// La tarea ve sus propios argumentos como si la hubieran lanzado directamente.
$argv = array_merge([$file], array_slice($argv, 3));
$_SERVER['argv'] = $argv;
$_SERVER['argc'] = $argc = count($argv);
require $file;
