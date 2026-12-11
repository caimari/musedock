<?php
/**
 * Pruebas de PackageTrust (verificación Ed25519) contra la herramienta REAL de firma (musedock-sign.py).
 * No toca BBDD ni producción: claves desechables en un directorio temporal. Necesita python3 + cryptography.
 *   php tests/core/package_trust_test.php
 * Variable opcional: MUSEDOCK_SIGN_TOOL = ruta de musedock-sign.py
 */
define('APP_ROOT', dirname(__DIR__, 2));
require_once APP_ROOT . '/core/Services/PackageTrust.php';

use Screenart\Musedock\Services\PackageTrust;

$tool = getenv('MUSEDOCK_SIGN_TOOL') ?: '/opt/musedock-license/bin/musedock-sign.py';
if (!is_file($tool)) {
    echo "SKIP: no existe {$tool}\n";
    exit(0);
}
$pass = 0;
$fail = 0;
function check(string $name, bool $cond, string $extra = ''): void
{
    global $pass, $fail;
    if ($cond) {
        $pass++;
    } else {
        $fail++;
        echo "FAIL: {$name} {$extra}\n";
    }
}
function py(array $args, string $passphrase = 'prueba-larga-solo-test-123'): array
{
    global $tool;
    $cmd = array_merge(['python3', '-I', $tool], $args);
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, ['MUSEDOCK_SIGN_PASSPHRASE' => $passphrase, 'PATH' => getenv('PATH')]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return [proc_close($p), $out, $err];
}
function mkzip(string $path, string $slug, string $version, string $extra = ''): void
{
    $z = new ZipArchive();
    $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $z->addFromString($slug . '/module.json', json_encode(['slug' => $slug, 'version' => $version]));
    $z->addFromString($slug . '/a.php', '<?php // ' . $extra);
    $z->close();
}
function rd(string $f): array { return json_decode(file_get_contents($f), true); }

$W = sys_get_temp_dir() . '/pkgtrust-' . bin2hex(random_bytes(4));
mkdir($W, 0700, true);
register_shutdown_function(function () use ($W) {
    exec('rm -rf ' . escapeshellarg($W));
});

// ---- material: 2 raíces (una ajena), claves, bundles, paquetes
foreach (['m', 'm2', 'p', 'p2'] as $d) {
    [$rc] = py([$d === 'p' || $d === 'p2' ? 'init-package' : 'init-master', '--out', "$W/$d"]);
    check("init $d", $rc === 0);
}
$mPub = rd("$W/m/musedock-master.pub.json");
$m2Pub = rd("$W/m2/musedock-master.pub.json");
$pPub = rd("$W/p/musedock-package.pub.json");
$p2Pub = rd("$W/p2/musedock-package.pub.json");
$roots = [['kid' => $mPub['kid'], 'pub' => $mPub['pub']]];

// clave de respuesta generada por PHP (como hará el servidor), pública en formato de la herramienta
$kp = sodium_crypto_sign_keypair();
$rSec = sodium_crypto_sign_secretkey($kp);
$rRaw = sodium_crypto_sign_publickey($kp);
$rKid = PackageTrust::kidOf($rRaw);
file_put_contents("$W/resp.pub.json", json_encode(['role' => 'response', 'alg' => 'ed25519', 'kid' => $rKid, 'pub' => base64_encode($rRaw)]));

[$rc] = py(['bundle', '--master', "$W/m/musedock-master.key", '--add', "$W/p/musedock-package.pub.json", '--add', "$W/resp.pub.json", '--out', "$W/b1.json"]);
check('bundle 1', $rc === 0);
[$rc] = py(['bundle', '--master', "$W/m/musedock-master.key", '--base', "$W/b1.json", '--revoke', $pPub['kid'], '--add', "$W/p2/musedock-package.pub.json", '--out', "$W/b2.json"]);
check('bundle 2 (revoca p, añade p2)', $rc === 0);
[$rc] = py(['bundle', '--master', "$W/m/musedock-master.key", '--base', "$W/b1.json", '--enforce', '--out', "$W/b3enf.json"]);
check('bundle enforce', $rc === 0);
[$rc] = py(['bundle', '--master', "$W/m2/musedock-master.key", '--add', "$W/p/musedock-package.pub.json", '--out', "$W/bforeign.json"]);
check('bundle de raíz ajena', $rc === 0);
[$rc] = py(['bundle', '--master', "$W/m/musedock-master.key", '--add', "$W/p/musedock-package.pub.json", '--valid-days', '1', '--out', "$W/bshort.json"]);

mkzip("$W/a-1.zip", 'demo', '1.0.0', 'uno');
mkzip("$W/a-2.zip", 'demo', '2.0.0', 'dos');
mkzip("$W/other.zip", 'otro', '1.0.0');
[$rc] = py(['sign-package', "$W/a-1.zip", '--key', "$W/p/musedock-package.key", '--min-cms', '2.0.0']);
check('firma a-1', $rc === 0);
py(['sign-package', "$W/a-2.zip", '--key', "$W/p/musedock-package.key"]);
py(['sign-package', "$W/other.zip", '--key', "$W/p/musedock-package.key"]);
py(['sign-package', "$W/a-2.zip", '--key', "$W/p2/musedock-package.key", '--out', "$W/a-2.p2.sig.json"]);
// la herramienta se niega a firmar si module.json no coincide con lo declarado
[$rc] = py(['sign-package', "$W/a-1.zip", '--key', "$W/p/musedock-package.key", '--version', '9.9.9', '--out', "$W/no.json"]);
check('herramienta rechaza versión distinta de module.json', $rc !== 0 && !is_file("$W/no.json"));
[$rc] = py(['sign-package', "$W/a-1.zip", '--key', "$W/p/musedock-package.key", '--out', "$W/no2.json"], 'contraseña-equivocada');
check('herramienta rechaza contraseña mala', $rc !== 0 && !is_file("$W/no2.json"));

$S = 0;
$mk = function (?array $r = null, ?int $now = null) use ($W, &$S, $roots): PackageTrust {
    $S++;
    return new PackageTrust($r ?? $roots, "$W/state$S", $now === null ? null : fn() => $now);
};
$now = time();
$tp = static fn(PackageTrust $t, string $sig, string $prod, string $ver, string $cms = '2.5.0') => $t->verifyPackage(file_get_contents($sig), $prod, $ver, $cms);

// ---- camino feliz
$t = $mk();
check('sin bundle → no_bundle', ($tp($t, "$W/a-1.zip.sig.json", 'demo', '1.0.0')['code'] ?? '') === 'no_bundle');
check('bundle 1 aceptado', $t->acceptBundle(file_get_contents("$W/b1.json"))['ok']);
$r = $tp($t, "$W/a-1.zip.sig.json", 'demo', '1.0.0');
check('paquete válido', $r['ok'] === true, json_encode($r));
check('fichero íntegro', PackageTrust::verifyFile($r['payload'], "$W/a-1.zip")['ok']);
check('política por defecto = warn', $t->policy() === 'warn');

// ---- manipulaciones
$orig = rd("$W/a-1.zip.sig.json");
$pl = json_decode(base64_decode($orig['payload']), true);
$pl['sha256'] = str_repeat('a', 64);
$alt = $orig;
$alt['payload'] = base64_encode(json_encode($pl));
check('manifiesto alterado → bad_signature', ($t->verifyPackage($alt, 'demo', '1.0.0', '2.5.0')['code'] ?? '') === 'bad_signature');
$bad = $orig;
$sig = base64_decode($bad['sig']);
$sig[0] = chr(ord($sig[0]) ^ 1);
$bad['sig'] = base64_encode($sig);
check('firma inválida → bad_signature', ($t->verifyPackage($bad, 'demo', '1.0.0', '2.5.0')['code'] ?? '') === 'bad_signature');
$k2 = $orig;
$k2['kid'] = '0123456789abcdef';
check('clave desconocida → unknown_key', ($t->verifyPackage($k2, 'demo', '1.0.0', '2.5.0')['code'] ?? '') === 'unknown_key');
check('sin firma → unsigned', ($t->verifyPackage(null, 'demo', '1.0.0', '2.5.0')['code'] ?? '') === 'unsigned');
check('basura → unsigned/malformed', in_array($t->verifyPackage('no-json', 'demo', '1.0.0', '2.5.0')['code'] ?? '', ['unsigned', 'malformed'], true));
check('manifiesto de OTRA versión → version_mismatch', ($tp($t, "$W/a-2.zip.sig.json", 'demo', '1.0.0')['code'] ?? '') === 'version_mismatch');
check('manifiesto de OTRO producto → product_mismatch', ($tp($t, "$W/other.zip.sig.json", 'demo', '1.0.0')['code'] ?? '') === 'product_mismatch');
check('min_cms mayor que el CMS → cms_too_old', ($tp($t, "$W/a-1.zip.sig.json", 'demo', '1.0.0', '1.9.0')['code'] ?? '') === 'cms_too_old');
// el paquete real manipulado tras firmar
$tam = "$W/tam.zip";
copy("$W/a-1.zip", $tam);
file_put_contents($tam, 'X', FILE_APPEND);
check('ZIP con bytes añadidos → size_mismatch', (PackageTrust::verifyFile($r['payload'], $tam)['code'] ?? '') === 'size_mismatch');
$same = file_get_contents("$W/a-1.zip");
$same[100] = $same[100] === 'A' ? 'B' : 'A';
file_put_contents($tam, $same);
check('ZIP con un byte cambiado → hash_mismatch', (PackageTrust::verifyFile($r['payload'], $tam)['code'] ?? '') === 'hash_mismatch');
// anti-retroceso
check('no se baja de 2.0.0 a 1.0.0', PackageTrust::allowsVersion('2.0.0', '1.0.0') === false);
check('sí con orden explícita', PackageTrust::allowsVersion('2.0.0', '1.0.0', true));
check('actualizar o reinstalar permitido', PackageTrust::allowsVersion('1.0.0', '1.0.1') && PackageTrust::allowsVersion('1.0.0', '1.0.0') && PackageTrust::allowsVersion(null, '1.0.0'));

// ---- bundles
$t = $mk();
check('bundle de raíz ajena → unknown_root', ($t->acceptBundle(file_get_contents("$W/bforeign.json"))['code'] ?? '') === 'unknown_root');
$b = rd("$W/b1.json");
$bp = json_decode(base64_decode($b['payload']), true);
$bp['keys'][] = ['kid' => $p2Pub['kid'], 'role' => 'package', 'alg' => 'ed25519', 'pub' => $p2Pub['pub'], 'not_before' => 0, 'not_after' => null];
$b['payload'] = base64_encode(json_encode($bp));
check('bundle con clave añadida a mano → bad_bundle_signature', ($t->acceptBundle($b)['code'] ?? '') === 'bad_bundle_signature');
check('el servidor NO puede colar una clave sin raíz', $t->storedBundle() === null);
check('sin raíces embebidas → no_roots', ($mk([])->acceptBundle(file_get_contents("$W/b1.json"))['code'] ?? '') === 'no_roots');
$t = $mk();
check('bundle 2 aceptado primero', $t->acceptBundle(file_get_contents("$W/b2.json"))['ok']);
check('bundle 1 después → bundle_rollback', ($t->acceptBundle(file_get_contents("$W/b1.json"))['code'] ?? '') === 'bundle_rollback');
check('mismo bundle de nuevo es idempotente', $t->acceptBundle(file_get_contents("$W/b2.json"))['ok']);
check('paquete firmado con clave revocada → key_revoked', ($tp($t, "$W/a-1.zip.sig.json", 'demo', '1.0.0')['code'] ?? '') === 'key_revoked');
check('clave nueva (p2) vale', ($t->verifyPackage(file_get_contents("$W/a-2.p2.sig.json"), 'demo', '2.0.0', '2.5.0')['ok'] ?? false) === true);
$t = $mk(null, $now + 3 * 86400);
check('bundle caducado al llegar → bundle_expired', ($t->acceptBundle(file_get_contents("$W/bshort.json"))['code'] ?? '') === 'bundle_expired');
$t = $mk();
$t->acceptBundle(file_get_contents("$W/bshort.json"));
$tLate = new PackageTrust($roots, "$W/state$S", fn() => $now + 3 * 86400);
check('bundle guardado que caduca: ya no valida paquetes', ($tp($tLate, "$W/a-1.zip.sig.json", 'demo', '1.0.0')['code'] ?? '') === 'bundle_expired');
$tFut = new PackageTrust($roots, "$W/stateX", fn() => $now - 7200);
check('bundle emitido en el futuro → bundle_not_yet_valid', ($tFut->acceptBundle(file_get_contents("$W/b1.json"))['code'] ?? '') === 'bundle_not_yet_valid');
// fichero guardado manipulado
$t = $mk();
$t->acceptBundle(file_get_contents("$W/b1.json"));
$st = rd("$W/state$S/bundle.json");
$stp = json_decode(base64_decode($st['payload']), true);
$stp['revoked'] = [];
$stp['enforce'] = false;
$stp['keys'][] = ['kid' => $p2Pub['kid'], 'role' => 'package', 'alg' => 'ed25519', 'pub' => $p2Pub['pub'], 'not_before' => 0, 'not_after' => null];
$st['payload'] = base64_encode(json_encode($stp));
file_put_contents("$W/state$S/bundle.json", json_encode($st));
check('bundle guardado manipulado se descarta', $t->storedBundle() === null);
// rol equivocado: la clave de respuestas no puede firmar paquetes
$t = $mk();
$t->acceptBundle(file_get_contents("$W/b1.json"));
$fake = ['v' => 1, 'type' => 'package', 'kid' => $rKid, 'payload' => base64_encode(json_encode(['product' => 'demo', 'version' => '1.0.0', 'sha256' => str_repeat('b', 64), 'size' => 5, 'min_cms' => '0'])), 'sig' => ''];
$fake['sig'] = base64_encode(sodium_crypto_sign_detached("musedock-sign-v1\0package\0" . base64_decode($fake['payload']), $rSec));
check('clave de respuestas firmando un paquete → wrong_role', ($t->verifyPackage($fake, 'demo', '1.0.0', '2.5.0')['code'] ?? '') === 'wrong_role');
// separación de dominios: un manifiesto de paquete no vale como bundle ni como atestación
$asBundle = rd("$W/a-1.zip.sig.json");
$asBundle['type'] = 'bundle';
check('un paquete no sirve como bundle', ($mk()->acceptBundle($asBundle)['ok'] ?? true) === false);

// ---- política enforce
$t = $mk();
$t->acceptBundle(file_get_contents("$W/b3enf.json"));
check('bundle con enforce → política enforce', $t->policy() === 'enforce');
$t = $mk();
$t->acceptBundle(file_get_contents("$W/b1.json"));
@mkdir("$W/state$S", 0750, true);
file_put_contents("$W/state$S/policy", "off\n");
check('override de emergencia off (sin enforce)', $t->policy() === 'off');

// ---- atestaciones de licencia (firmadas por PHP con la clave «response», como hará el servidor)
$att = function (array $over = [], ?string $secret = null, ?string $kid = null, string $type = 'attest') use ($rSec, $rKid, $now): array {
    $p = array_merge(['v' => 1, 'product' => 'demo', 'domain' => 'ejemplo.com', 'key_hash' => hash('sha256', 'MDCK-CLAVE'), 'nonce' => 'n-' . bin2hex(random_bytes(6)),
        'issued_at' => $now, 'valid' => true, 'status' => 'active', 'expires' => null, 'plan' => 'lifetime'], $over);
    $pay = json_encode($p);
    return ['v' => 1, 'type' => $type, 'kid' => $kid ?? $rKid, 'payload' => base64_encode($pay),
        'sig' => base64_encode(sodium_crypto_sign_detached("musedock-sign-v1\0{$type}\0" . $pay, $secret ?? $rSec))];
};
$ex = ['product' => 'demo', 'domain' => 'ejemplo.com', 'key_hash' => hash('sha256', 'MDCK-CLAVE'), 'nonce' => ''];
$t = $mk(null, $now);
$t->acceptBundle(file_get_contents("$W/b1.json"));
$e = $att(['nonce' => 'abc']);
check('atestación válida', ($t->verifyAttestation($e, ['nonce' => 'abc'] + $ex)['ok'] ?? false) === true);
check('respuesta reutilizada con otro nonce → replayed', ($t->verifyAttestation($e, ['nonce' => 'otro'] + $ex)['code'] ?? '') === 'replayed');
check('otro dominio → domain_mismatch', ($t->verifyAttestation($att(['nonce' => 'z']), ['nonce' => 'z', 'domain' => 'otra.com'] + $ex)['code'] ?? '') === 'domain_mismatch');
check('otro producto → product_mismatch', ($t->verifyAttestation($att(['nonce' => 'z']), ['nonce' => 'z', 'product' => 'xx'] + $ex)['code'] ?? '') === 'product_mismatch');
check('otra clave de licencia → key_hash_mismatch', ($t->verifyAttestation($att(['nonce' => 'z']), ['nonce' => 'z', 'key_hash' => hash('sha256', 'OTRA')] + $ex)['code'] ?? '') === 'key_hash_mismatch');
check('atestación antigua → stale', ($t->verifyAttestation($att(['nonce' => 'z', 'issued_at' => $now - 3600]), ['nonce' => 'z'] + $ex)['code'] ?? '') === 'stale');
check('atestación del futuro → stale', ($t->verifyAttestation($att(['nonce' => 'z', 'issued_at' => $now + 3600]), ['nonce' => 'z'] + $ex)['code'] ?? '') === 'stale');
$t->verifyAttestation($att(['nonce' => 'n1', 'issued_at' => $now]), ['nonce' => 'n1'] + $ex);
check('más antigua que la última aceptada → older_than_last', ($t->verifyAttestation($att(['nonce' => 'n2', 'issued_at' => $now - 100]), ['nonce' => 'n2'] + $ex)['code'] ?? '') === 'older_than_last');
$kp2 = sodium_crypto_sign_keypair();
check('firmada por clave ajena → unknown_key', ($t->verifyAttestation($att(['nonce' => 'q'], sodium_crypto_sign_secretkey($kp2), PackageTrust::kidOf(sodium_crypto_sign_publickey($kp2))), ['nonce' => 'q'] + $ex)['code'] ?? '') === 'unknown_key');
check('firmada por la clave de paquetes → wrong_role', ($t->verifyAttestation($att(['nonce' => 'q'], $rSec, $pPub['kid']), ['nonce' => 'q'] + $ex)['code'] ?? '') === 'wrong_role');
$e2 = $att(['nonce' => 'k']);
$pl = json_decode(base64_decode($e2['payload']), true);
$pl['valid'] = false;
$e2['payload'] = base64_encode(json_encode($pl));
check('atestación alterada → bad_signature', ($t->verifyAttestation($e2, ['nonce' => 'k'] + $ex)['code'] ?? '') === 'bad_signature');
$t2 = $mk(null, $now);
$t2->acceptBundle(file_get_contents("$W/b1.json"));
$bAttAsPkg = $att(['nonce' => 'w'], null, null, 'package');
check('una atestación no vale como paquete', ($t2->verifyPackage($bAttAsPkg, 'demo', '1.0.0', '2.5.0')['ok'] ?? true) === false);

echo "\nRESULTADO: {$pass} OK, {$fail} fallos\n";
exit($fail ? 1 : 0);
