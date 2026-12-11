<?php
/**
 * Módulos privados: resolución de carpetas (ModulePaths), licencia (ModuleLicense) y verificación de licencias.
 * Aislada: crea un árbol temporal (APP_ROOT falso), no usa la base de datos ni el CMS real.
 * Uso: php tests/core/private_modules_test.php
 */
$tmp = sys_get_temp_dir() . '/mdk_pm_test_' . bin2hex(random_bytes(4));
mkdir($tmp . '/modules', 0775, true);
mkdir($tmp . '/storage', 0775, true);
define('APP_ROOT', $tmp);
$errLog = $tmp . '/php_errors.log';
ini_set('error_log', $errLog);
ini_set('log_errors', '1');

$core = dirname(__DIR__, 2) . '/core';
require_once $core . '/ModulePaths.php';
require_once $core . '/ModuleLicense.php';
require_once $core . '/Services/LicenseClient.php';

use Screenart\Musedock\ModuleLicense;
use Screenart\Musedock\ModulePaths;
use Screenart\Musedock\Services\LicenseClient;

$ok = 0; $bad = 0;
$check = function (bool $c, string $n) use (&$ok, &$bad) { $c ? $ok++ : $bad++; echo ($c ? 'OK   ' : 'FAIL ') . "$n\n"; };
$mk = function (string $dir, array $meta = ['name' => 'x', 'slug' => 'x']) { mkdir($dir, 0775, true); file_put_contents($dir . '/module.json', json_encode($meta)); };
$rm = function (string $d) use (&$rm) { foreach (glob($d . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $f) { is_dir($f) && !is_link($f) ? $rm($f) : @unlink($f); } @rmdir($d); };
$names = fn() => array_keys(ModulePaths::all());

try {
    // ── ModulePaths ─────────────────────────────────────────────────────────────
    foreach (['alpha', 'beta', 'zeta'] as $m) { $mk("$tmp/modules/$m"); }
    unset($_ENV['PRIVATE_MODULES_PATH']);
    ModulePaths::reset();
    $check($names() === ['alpha', 'beta', 'zeta'] && ModulePaths::privateRoot() === null, 'sin carpeta privada: solo los públicos, en orden');
    $check(ModulePaths::origin('alpha') === 'public' && !ModulePaths::isPrivate('alpha'), 'origen público');

    $priv = $tmp . '/private-modules';
    mkdir($priv, 0775, true);
    $_ENV['PRIVATE_MODULES_PATH'] = $priv . '/';           // con barra final
    ModulePaths::reset();
    $check($names() === ['alpha', 'beta', 'zeta'], 'carpeta privada vacía: nada cambia');

    $mk("$priv/comercial");
    $mk("$priv/aaa-privado");
    $mk("$priv/_staging");                                  // carpeta de preparación
    mkdir("$priv/sin-manifiesto", 0775, true);              // sin module.json
    $mk("$priv/.oculto");
    $mk("$priv/beta", ['name' => 'beta PRIVADO', 'slug' => 'beta']); // mismo slug que un público
    ModulePaths::reset();
    $all = ModulePaths::all();
    $check(array_keys($all) === ['alpha', 'beta', 'zeta', 'aaa-privado', 'comercial'], 'públicos primero y luego los privados (orden alfabético en cada raíz)');
    $check(!isset($all['_staging']) && !isset($all['sin-manifiesto']) && !isset($all['.oculto']), '_staging, sin module.json y ocultas nunca son módulos');
    $check(ModulePaths::origin('comercial') === 'private' && ModulePaths::isPrivate('comercial') && ModulePaths::path('comercial') === realpath($priv) . '/comercial', 'módulo privado resuelto con su origen');
    $check($all['beta']['origin'] === 'public' && $all['beta']['path'] === "$tmp/modules/beta", 'slug repetido: gana el público, nunca se sustituye en silencio');
    $dups = ModulePaths::duplicates();
    $check(isset($dups['beta']) && count($dups['beta']['ignored']) === 1 && str_contains($dups['beta']['ignored'][0], 'private-modules/beta'), 'el duplicado ignorado queda registrado');
    $check(is_file($errLog) && str_contains((string) file_get_contents($errLog), 'beta') && str_contains((string) file_get_contents($errLog), 'se ignora'), 'el duplicado queda en el registro de errores (no es silencioso)');
    $check(count(array_filter(array_column($all, 'path'), fn($p) => basename($p) === 'beta')) === 1, 'doble carga imposible: un solo «beta»');

    foreach (['', '../x', 'a/b', '.hidden', '..', 'x y', 'nope'] as $bad_) { $check(ModulePaths::path($bad_) === null, 'path() rechaza «' . $bad_ . '»'); }

    $_ENV['PRIVATE_MODULES_PATH'] = $tmp . '/modules';      // la misma carpeta pública
    ModulePaths::reset();
    $check(ModulePaths::privateRoot() === null && $names() === ['alpha', 'beta', 'zeta'], 'privada = pública: se ignora (no duplica)');
    $_ENV['PRIVATE_MODULES_PATH'] = $tmp . '/no-existe';
    ModulePaths::reset();
    $check(ModulePaths::privateRoot() === null && $names() === ['alpha', 'beta', 'zeta'], 'carpeta privada inexistente: solo públicos, sin error');

    // ── ModuleLicense::evaluate (función pura) ──────────────────────────────────
    $now = strtotime('2026-12-11 12:00:00');
    $d = 86400;
    $iso = fn(int $t) => date('c', $t);
    $ev = fn(?array $r) => ModuleLicense::evaluate($r, $now)['state'];
    $check($ev(null) === 'missing', 'sin registro: missing');
    $check($ev(['verified_at' => $iso($now - 3600), 'expires' => $iso($now + 90 * $d), 'expired' => false]) === 'valid', 'verificada hoy y sin caducar: valid');
    $check($ev(['verified_at' => $iso($now - 3600), 'expires' => null, 'expired' => false]) === 'valid', 'sin fecha de caducidad (perpetua): valid');
    $check($ev(['verified_at' => $iso($now - 3600), 'expires' => $iso($now - 2 * $d), 'expired' => false]) === 'grace', 'caducó hace 2 días: grace (tiempo para renovar)');
    $check($ev(['verified_at' => $iso($now - 3600), 'expires' => $iso($now - 9 * $d), 'expired' => true]) === 'expired', 'caducó hace 9 días: expired');
    $check($ev(['verified_at' => $iso($now - 3600), 'expires' => $iso($now + 90 * $d), 'expired' => true]) === 'expired', 'el servidor la anuló (expired=true) aunque no haya caducado: expired');
    $check($ev(['verified_at' => $iso($now - 10 * $d), 'expires' => $iso($now + 90 * $d), 'expired' => false]) === 'grace', 'servidor de licencias sin contestar 10 días: grace (no se apaga nada)');
    $check($ev(['verified_at' => $iso($now - 31 * $d), 'expires' => $iso($now + 90 * $d), 'expired' => false]) === 'expired', 'sin ninguna verificación en 31 días: expired');
    $check($ev(['verified_at' => $iso($now - 3600), 'expires' => $iso($now - 9 * $d), 'expired' => false]) === 'grace', 'pasada de fecha pero el servidor la da por válida (su gracia): grace, manda el servidor');
    $check($ev(['verified_at' => $iso($now - 5 * $d), 'expires' => $iso($now - 9 * $d), 'expired' => false]) === 'expired', 'caducada hace 9 días y el servidor no responde (tope de 7): expired');
    $check($ev(['verified_at' => $iso($now - 5 * $d), 'expires' => $iso($now - 3 * $d), 'expired' => false]) === 'grace', 'caducada hace 3 días y el servidor no responde: grace (dentro del tope)');
    $check($ev(['verified_at' => $iso($now - 3600), 'expires' => $iso($now - 20 * $d), 'expired' => true]) === 'expired', 'el servidor la da por no válida (fuera de su gracia, anulada o suspendida): expired al instante');
    $check($ev(['expires' => $iso($now + 90 * $d)]) === 'expired', 'sin verified_at: no se fía');

    // ── requirement / state / allows con ficheros ──────────────────────────────
    $mk("$tmp/modules/libre");                                                      // sin bloque license
    $mk("$tmp/modules/de-pago", ['name' => 'Pago', 'slug' => 'de-pago', 'license' => ['required' => true, 'product' => 'prod-pago']]);
    $mk("$tmp/modules/sin-producto", ['name' => 'SP', 'slug' => 'sin-producto', 'license' => ['required' => true]]);
    unset($_ENV['PRIVATE_MODULES_PATH']);
    ModulePaths::reset(); ModuleLicense::reset();
    $check(ModuleLicense::requirement('libre') === null && ModuleLicense::allows('libre'), 'módulo sin bloque license: siempre carga, sin leer licencias');
    $check(ModuleLicense::requirement('de-pago') === ['product' => 'prod-pago'], 'requirement lee el producto de module.json');
    $check(ModuleLicense::requirement('sin-producto') === ['product' => 'sin-producto'], 'sin «product»: usa el slug');
    $check(!ModuleLicense::allows('de-pago') && ModuleLicense::state('de-pago')['state'] === 'missing', 'de pago y sin licencia guardada: no carga (missing)');
    $check(ModuleLicense::requirement('inexistente') === null && ModuleLicense::allows('inexistente'), 'un módulo que no existe no pide licencia (no es asunto de la licencia)');

    $lic = $tmp . '/storage/premium-licenses.json';
    $write = fn(array $rec) => file_put_contents($lic, json_encode(['KEY-1' => $rec + ['product_slug' => 'prod-pago', 'product_type' => 'cms-module']]));
    $write(['verified_at' => date('c'), 'expires' => date('c', time() + 30 * $d), 'expired' => false]);
    ModuleLicense::reset();
    $check(ModuleLicense::allows('de-pago') && ModuleLicense::state('de-pago')['state'] === 'valid', 'licencia válida: carga');
    $write(['verified_at' => date('c'), 'expires' => date('c', time() - 30 * $d), 'expired' => true]);
    ModuleLicense::reset();
    $check(!ModuleLicense::allows('de-pago'), 'licencia caducada hace 30 días: no carga');
    $write(['verified_at' => date('c', time() - 5 * $d), 'expires' => date('c', time() + 30 * $d), 'expired' => false]);
    ModuleLicense::reset();
    $check(ModuleLicense::allows('de-pago') && ModuleLicense::state('de-pago')['state'] === 'grace', 'servidor de licencias caído 5 días: sigue cargando (grace)');
    file_put_contents($lic, '{ esto no es json');
    ModuleLicense::reset();
    $check(!ModuleLicense::allows('de-pago'), 'fichero de licencias corrupto: no carga, sin error ni excepción');

    // ── La gracia no se puede reiniciar ────────────────────────────────────────
    $rec = ['verified_at' => $iso($now), 'expires' => $iso($now + 365 * $d), 'expired' => false];
    $at = fn(int $days) => ModuleLicense::evaluate($rec, $now + $days * $d)['state'];
    $check($at(1) === 'valid' && $at(3) === 'grace' && $at(29) === 'grace' && $at(31) === 'expired', 'sin respuestas del servidor: valid → grace (día 3) → expired (día 31), medido desde la última respuesta real');
    $check($at(29) === ModuleLicense::evaluate($rec, $now + 29 * $d)['state'] && $at(31) === 'expired', 'el mismo registro da siempre el mismo resultado: reintentos fallidos no lo cambian');

    // checkLicenses() REAL contra un servidor de licencias caído: no toca el registro (ni verified_at ni expired)
    $storage = $tmp . '/storage/premium-licenses.json';
    $fixture = ['KEY-OFFLINE' => ['product_slug' => 'prod-pago', 'product_type' => 'cms-module', 'verified_at' => $iso($now - 4 * $d), 'expires' => $iso($now + 60 * $d), 'expired' => false]];
    file_put_contents($storage, json_encode($fixture, JSON_PRETTY_PRINT));
    $before = file_get_contents($storage);
    $runner = $tmp . '/run_check.php';
    file_put_contents($runner, "<?php\ndefine('APP_ROOT', " . var_export($tmp, true) . ");\ndefine('LICENSE_SERVER_URL', 'http://127.0.0.1:9');\n\$_ENV['APP_URL'] = 'https://zz-test.example';\nrequire " . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ";\n\\Screenart\\Musedock\\Controllers\\Superadmin\\PluginStoreController::checkLicenses();\necho \"fin\\n\";\n");
    $out = (string) shell_exec('php ' . escapeshellarg($runner) . ' 2>&1');
    $check(str_contains($out, 'fin') && file_get_contents($storage) === $before, 'checkLicenses con el servidor de licencias caído: el registro queda byte a byte igual (la gracia no se reinicia)');
    $check(!str_contains($out, 'KEY-OFFLINE'), 'checkLicenses no escribe la clave de licencia en la salida ni en el log');

    // ── Verificación de licencias ───────────────────────────────────────────────
    $check(LicenseClient::classifyVerification(null) === 'unreachable', 'servidor de licencias sin respuesta: unreachable (NO invalid)');
    $check(LicenseClient::classifyVerification(['error' => 'x']) === 'unreachable', 'respuesta sin «valid» (error del servidor): unreachable');
    $check(LicenseClient::classifyVerification(['valid' => false, 'error' => 'Too many requests']) === 'unreachable', 'límite de peticiones del servidor de licencias: unreachable (no caduca nada)');
    $check(LicenseClient::classifyVerification(['valid' => false, 'error' => 'License is revoked']) === 'invalid', 'licencia anulada: invalid');
    $check(LicenseClient::classifyVerification(['valid' => false, 'error' => 'License is bound to a different domain']) === 'invalid', 'ligada a otro dominio: invalid');
    $check(LicenseClient::classifyVerification(['valid' => true]) === 'valid', 'valid');
    $check(LicenseClient::classifyVerification(['valid' => false]) === 'invalid', 'invalid solo si el servidor lo dice');
} catch (Throwable $e) {
    $bad++;
    echo 'FAIL excepción: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
} finally {
    $rm($tmp);
}
echo "\n$ok correctas, $bad fallidas.\n";
exit($bad ? 1 : 0);
