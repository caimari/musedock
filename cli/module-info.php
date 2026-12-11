<?php
/**
 * Muestra, solo lectura, QUÉ copia de cada módulo se está usando (pública o privada), si hay copias repetidas
 * ignoradas y el estado de su licencia. Sirve para comprobar que, tras trasladar un módulo, se ejecuta el privado y
 * no una copia pública residual.
 *
 * Uso:  php cli/module-info.php                      lista todos los módulos
 *       php cli/module-info.php <slug>               un módulo
 *       php cli/module-info.php <slug> --expect=private|public
 * Código de salida: 0 todo como se espera; 3 hay una copia repetida, o el origen no es el esperado, o el módulo
 * está dormido por licencia; 2 el módulo no existe; 1 uso incorrecto.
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

$args = array_slice($argv, 1);
$expect = null;
$slug = null;
foreach ($args as $a) {
    if (str_starts_with($a, '--expect=')) {
        $expect = substr($a, 9);
        if (!in_array($expect, ['public', 'private'], true)) { fwrite(STDERR, "--expect debe ser public o private\n"); exit(1); }
    } elseif ($slug === null && !str_starts_with($a, '-')) {
        $slug = $a;
    } else {
        fwrite(STDERR, "Uso: php cli/module-info.php [slug] [--expect=private|public]\n");
        exit(1);
    }
}

$all = ModulePaths::all();
$dups = ModulePaths::duplicates();
echo "Carpeta pública:  " . ModulePaths::publicRoot() . "\n";
echo "Carpeta privada:  " . (ModulePaths::privateRoot() ?? '(no configurada o no existe)') . "\n\n";

$status = 0;
$show = function (string $s) use ($all, $dups, $expect, &$status): void {
    $m = $all[$s] ?? null;
    if ($m === null) {
        echo str_pad($s, 28) . " NO EXISTE\n";
        $status = max($status, 2);
        return;
    }
    $lic = ModuleLicense::state($s);
    $line = str_pad($s, 28) . ' ' . str_pad($m['origin'], 8) . ' ' . str_pad($lic['state'], 8) . ' ' . $m['path'];
    echo $line . "\n";
    if (isset($dups[$s])) {
        foreach ($dups[$s]['ignored'] as $ig) {
            echo str_repeat(' ', 29) . "!! copia repetida IGNORADA: $ig\n";
        }
        $status = max($status, 3);
    }
    if ($expect !== null && $m['origin'] !== $expect) {
        echo str_repeat(' ', 29) . "!! se usa la copia «{$m['origin']}», se esperaba «{$expect}»\n";
        $status = max($status, 3);
    }
    if (!in_array($lic['state'], ['valid', 'grace'], true)) {
        echo str_repeat(' ', 29) . "!! dormido por licencia: {$lic['reason']}\n";
        $status = max($status, 3);
    }
};

if ($slug !== null) {
    $show($slug);
} else {
    foreach (array_keys($all) as $s) { $show($s); }
    if ($dups === [] && $status === 0) { echo "\nSin copias repetidas.\n"; }
}
exit($status);
