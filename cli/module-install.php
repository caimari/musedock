<?php
/**
 * Instala o actualiza un módulo comercial en PRIVATE_MODULES_PATH desde el servidor de licencias.
 *
 * Uso:  php cli/module-install.php <producto> [--sha256=<hex>] [--allow-shadowed]
 *   <producto>        slug del producto = slug del módulo (la licencia ya debe estar guardada: cli/license-add.php)
 *   --sha256=<hex>    SHA-256 esperado del paquete; si no coincide no se instala nada
 *   --allow-shadowed  permite instalar aunque exista un módulo PÚBLICO con el mismo slug (migración controlada: el
 *                     público sigue ganando hasta que se retire; ModulePaths y cli/module-info.php lo muestran)
 *
 * Seguridad: la clave viaja en la cabecera Authorization (HTTPS con verificación de certificado), el paquete se valida
 * (sin rutas absolutas ni «..», módulo con module.json cuyo slug coincide, límites de tamaño) y se extrae primero a una
 * carpeta temporal oculta dentro de la carpeta privada; solo entonces se cambia de sitio. Si ya había una versión, se
 * guarda entera en <privada>/.backup/<slug>-<fecha> (las carpetas que empiezan por «.» nunca son módulos) y, si algo
 * falla al cambiar, se restaura. No toca tablas, ajustes ni la licencia.
 * Ejecútalo como el usuario del CMS (dueño de la carpeta privada), no como root.
 * Código de salida: 0 instalado; 1 uso incorrecto o error; 2 sin licencia / descarga rechazada; 3 paquete no válido.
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

$product = (string) ($argv[1] ?? '');
$sha = null;
$shadowedOk = false;
foreach (array_slice($argv, 2) as $a) {
    if (str_starts_with($a, '--sha256=')) {
        $sha = strtolower(trim(substr($a, 9)));
    } elseif ($a === '--allow-shadowed') {
        $shadowedOk = true;
    } else {
        fwrite(STDERR, "Opción desconocida: {$a}\n");
        exit(1);
    }
}
if (!preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $product) || ($sha !== null && !preg_match('/^[a-f0-9]{64}$/', $sha))) {
    fwrite(STDERR, "Uso: php cli/module-install.php <producto> [--sha256=<64 hex>] [--allow-shadowed]\n");
    exit(1);
}
$fail = function (string $m, int $code): never { fwrite(STDERR, "ERROR: {$m}\n"); exit($code); };

$root = ModulePaths::privateRoot();
if ($root === null) {
    $fail('PRIVATE_MODULES_PATH no está configurada o la carpeta no existe.', 1);
}
if (!is_writable($root)) {
    $fail("La carpeta privada no es escribible por este usuario ({$root}). Ejecuta como el usuario del CMS, no como root.", 1);
}
$existing = ModulePaths::path($product);
if ($existing !== null && !ModulePaths::isPrivate($product) && !$shadowedOk) {
    $fail("Ya existe un módulo PÚBLICO «{$product}» ({$existing}). Retíralo antes o usa --allow-shadowed (seguirá mandando el público).", 1);
}

$license = LicenseClient::findLicenseByProduct($product);
if (!$license || !empty($license['expired'])) {
    $fail('No hay una licencia válida guardada para este producto (usa cli/license-add.php).', 2);
}
$tmpZip = LicenseClient::downloadProduct($product, (string) $license['key']);
if ($tmpZip === null || !is_file($tmpZip)) {
    $fail('El servidor de licencias ha rechazado la descarga o no responde (licencia caducada, anulada, o paquete no disponible).', 2);
}
$cleanup = [$tmpZip];
register_shutdown_function(function () use (&$cleanup) {
    foreach ($cleanup as $p) {
        if (is_file($p)) { @unlink($p); }
        elseif (is_dir($p)) { shell_exec('rm -rf ' . escapeshellarg($p)); }
    }
});

$digest = hash_file('sha256', $tmpZip);
echo "Paquete descargado: " . filesize($tmpZip) . " bytes, SHA-256 {$digest}\n";
if ($sha !== null && !hash_equals($sha, $digest)) {
    $fail("El SHA-256 del paquete NO coincide con el esperado ({$sha}). No se instala nada.", 3);
}

// ── Validar el ZIP ───────────────────────────────────────────────────────────
$zip = new ZipArchive();
if ($zip->open($tmpZip) !== true) {
    $fail('El paquete no es un ZIP válido.', 3);
}
if ($zip->numFiles < 1 || $zip->numFiles > 5000) {
    $fail('El paquete tiene un número de ficheros no razonable.', 3);
}
$total = 0;
for ($i = 0; $i < $zip->numFiles; $i++) {
    $st = $zip->statIndex($i);
    $n = str_replace('\\', '/', (string) $st['name']);
    if ($n === '' || $n[0] === '/' || preg_match('#(^|/)\.\.(/|$)#', $n) || preg_match('#^[A-Za-z]:#', $n) || str_contains($n, "\0")) {
        $fail("El paquete contiene una ruta no permitida: {$n}", 3);
    }
    $total += (int) $st['size'];
}
if ($total > 200 * 1024 * 1024) {
    $fail('El paquete descomprimido supera 200 MB.', 3);
}
$meta = json_decode((string) $zip->getFromName('module.json'), true);
if (!is_array($meta) || ($meta['slug'] ?? '') !== $product) {
    $fail('El module.json del paquete falta o su slug no coincide con el producto.', 3);
}
$newVersion = (string) ($meta['version'] ?? '?');

// ── Extraer a una carpeta temporal oculta y cambiar de sitio ─────────────────
$incoming = $root . '/.incoming-' . bin2hex(random_bytes(4));
$cleanup[] = $incoming;
if (!mkdir($incoming, 0750)) {
    $fail('No se pudo crear la carpeta temporal.', 1);
}
if (!$zip->extractTo($incoming)) {
    $fail('No se pudo extraer el paquete.', 1);
}
$zip->close();
if (!is_file($incoming . '/module.json')) {
    $fail('Tras extraer no está module.json en la raíz.', 3);
}
shell_exec('find ' . escapeshellarg($incoming) . ' -type d -exec chmod 750 {} + ; find ' . escapeshellarg($incoming) . ' -type f -exec chmod 640 {} +');

$target = $root . '/' . $product;
$backup = null;
$oldVersion = null;
if (is_dir($target)) {
    $oldMeta = json_decode((string) @file_get_contents($target . '/module.json'), true);
    $oldVersion = (string) ($oldMeta['version'] ?? '?');
    @mkdir($root . '/.backup', 0750, true);
    $backup = $root . '/.backup/' . $product . '-' . date('Ymd-His');
    if (!rename($target, $backup)) {
        $fail('No se pudo guardar la versión anterior; no se cambia nada.', 1);
    }
}
if (!rename($incoming, $target)) {
    if ($backup !== null) { rename($backup, $target); }
    $fail('No se pudo colocar la nueva versión; se ha restaurado la anterior.', 1);
}
ModulePaths::reset();
echo "Instalado «{$product}» {$newVersion} en {$target}" . ($oldVersion !== null ? " (antes {$oldVersion}; copia en {$backup})" : '') . ".\n";
if ($existing !== null && !ModulePaths::isPrivate($product)) {
    echo "AVISO: sigue existiendo el módulo público y es el que manda; la copia privada se ignora hasta retirarlo.\n";
}
exit(0);
