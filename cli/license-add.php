<?php
/**
 * Guarda una licencia de producto en el CMS: hace lo mismo que el botón «Verificar» de la tienda (activa el dominio,
 * verifica y guarda el registro en storage/premium-licenses.json), sin pasar por la web y sin que la clave quede en
 * el historial del shell ni en la lista de procesos: se lee por la entrada estándar.
 *
 * Uso:  read -rsp "Clave: " K; echo; printf '%s\n' "$K" | php cli/license-add.php <producto> --domain=<dominio>; unset K
 * Ejecútalo como el usuario del CMS (el dueño de storage/), no como root, para no crear ficheros con otro dueño.
 * Código de salida: 0 guardada; 1 uso incorrecto; 2 el servidor dice que no es válida o no responde (no se guarda nada).
 */
if (php_sapi_name() !== 'cli') {
    exit('CLI only');
}
define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . '/vendor/autoload.php';
require_once APP_ROOT . '/core/Env.php';
\Screenart\Musedock\Env::load();

use Screenart\Musedock\Services\LicenseClient;

$product = (string) ($argv[1] ?? '');
$domain = '';
foreach (array_slice($argv, 2) as $a) {
    if (str_starts_with($a, '--domain=')) {
        $domain = strtolower(trim(substr($a, 9)));
    }
}
if (!preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $product) || !preg_match('/^[a-z0-9.-]+$/', $domain)) {
    fwrite(STDERR, "Uso: printf '%s\\n' \"\$K\" | php cli/license-add.php <producto> --domain=<dominio>\n");
    exit(1);
}

$key = trim((string) fgets(STDIN));
if (!preg_match('/^MDCK-[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $key)) {
    fwrite(STDERR, "La clave no tiene el formato esperado (MDCK-XXXX-XXXX-XXXX). No se ha enviado nada.\n");
    exit(1);
}

LicenseClient::activateLicense($key, $domain);
$result = LicenseClient::verifyLicense($key, $domain, $product);
if (LicenseClient::classifyVerification($result) !== 'valid') {
    $why = LicenseClient::classifyVerification($result) === 'unreachable' ? 'el servidor de licencias no ha respondido' : (string) ($result['error'] ?? 'licencia no válida para este producto y dominio');
    fwrite(STDERR, "No se guarda nada: {$why}.\n");
    exit(2);
}

LicenseClient::saveLicense($key, [
    'product_slug' => $product,
    'product_type' => $result['product']['type'] ?? 'cms-module',
    'domain'       => $domain,
    'expires'      => $result['expires'] ?? null,
    'version'      => $result['version'] ?? null,
    'plan'         => $result['plan'] ?? 'yearly',
]);
echo "Licencia de «{$product}» guardada para {$domain}. Caduca: " . ($result['expires'] ?? '—') . ". Plan: " . ($result['plan'] ?? '—') . ".\n";
exit(0);
