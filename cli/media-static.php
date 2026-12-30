<?php
/**
 * Copias públicas de imágenes (Services\MediaStatic).
 *   php cli/media-static.php warm [--tenant=33]  crea las copias de las imágenes y variantes que ya existen
 *   php cli/media-static.php prune               borra las copias de imágenes que ya no están en la base de datos
 * Ejecutar con el usuario de la web, no como root.
 */
if (php_sapi_name() !== 'cli') exit('CLI only');
define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/core/Env.php';
\Screenart\Musedock\Env::load();

use Screenart\Musedock\Database;
use Screenart\Musedock\Services\MediaStatic;

if (function_exists('posix_geteuid') && posix_geteuid() === 0) { fwrite(STDERR, "No ejecutar como root\n"); exit(1); }
$cmd = $argv[1] ?? '';
$opts = [];
foreach (array_slice($argv, 2) as $a) if (preg_match('/^--(\w+)=(\d+)$/', $a, $m)) $opts[$m[1]] = (int) $m[2];
$db = Database::connect();

if ($cmd === 'warm') {
    // Sin --tenant: todas las imágenes; MediaStatic::publish() descarta las de sitios no activos
    $only = $opts['tenant'] ?? null;
    $q = $db->prepare("SELECT public_token, path, tenant_id FROM media WHERE " . ($only !== null ? 'tenant_id = ? AND ' : '') . "disk = 'media' AND public_token IS NOT NULL");
    $q->execute($only !== null ? [$only] : []);
    $root = APP_ROOT . '/storage/app/media/';
    $n = $img = 0;
    while ($r = $q->fetch(\PDO::FETCH_ASSOC)) {
        $t = $r['tenant_id'] !== null ? (int) $r['tenant_id'] : null;
        if (!MediaStatic::enabled($t)) continue;
        $img++;
        $dir = dirname($r['path']);
        $name = pathinfo($r['path'], PATHINFO_FILENAME);
        $try = ['' => [$r['path']]];
        foreach (['thumb' => 'thumbs', 'medium' => 'medium', 'large' => 'large'] as $s => $sub) {
            $try[$s] = ["{$dir}/{$sub}/{$name}_{$s}.webp", "{$dir}/{$sub}/{$name}_{$s}.jpg"];
        }
        foreach ([320, 480, 640, 800, 960, 1280, 1600] as $w) $try["w{$w}"] = ["{$dir}/w{$w}/{$name}_w{$w}.webp"];
        foreach ($try as $s => $paths) foreach ($paths as $p) {
            if (is_file($root . $p)) { if (MediaStatic::publish($r['public_token'], $t, (string) $s, $root . $p, $r['path'])) $n++; break; }
        }
    }
    echo "imágenes {$img}, copias públicas {$n}\n";
    exit(0);
}
if ($cmd === 'prune') {
    $q = $db->query("SELECT public_token FROM media WHERE disk = 'media' AND public_token IS NOT NULL");
    $live = array_flip($q->fetchAll(\PDO::FETCH_COLUMN));
    if (!$live) { echo "Sin imágenes en la base de datos: no borro nada\n"; exit(1); }
    $n = 0;
    foreach (glob(MediaStatic::root() . '/*', GLOB_ONLYDIR) ?: [] as $d) {
        $k = basename($d);
        if (!isset($live[$k])) { MediaStatic::forget($k); $n++; }
    }
    echo "copias retiradas: {$n}\n";
    exit(0);
}
echo "Uso: media-static.php warm --tenant=N | prune\n";
exit(1);
