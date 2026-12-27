<?php
/**
 * Registro de accesos de los dominios de los tenants (rutas route_* del CMS).
 *
 * El panel solo asigna fichero de registro (hosting-access) a los dominios de sus
 * hostings. Los dominios que añade el CMS por la API de Caddy quedaban sin asignar y
 * Caddy los mandaba a su salida general (journald, que solo guarda unos días).
 *
 * Este script, idempotente y sin base de datos:
 *  1. crea el logger «tenants-access» (/var/log/caddy/tenants-access.log, con rotación)
 *     si no existe, y lo excluye del registro general para no duplicar en journald;
 *  2. asigna ese logger a los hosts de las rutas route_* que aún no tienen ninguno.
 *     Nunca cambia una asignación existente ni toca rutas, TLS o certificados.
 * Todos los añadidos de host van en UNA sola llamada (un solo reload de Caddy).
 *
 * Uso: php cli/caddy-access-logs.php [--dry-run]
 */

$dryRun = in_array('--dry-run', $argv ?? [], true);
$api = getenv('CADDY_API_URL') ?: 'http://localhost:2019';
const LOGGER = 'tenants-access';
const LOG_FILE = '/var/log/caddy/tenants-access.log';

function caddy(string $method, string $path, $body = null): array
{
    global $api;
    $ch = curl_init($api . $path);
    $opts = [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json']];
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = json_encode($body, JSON_UNESCAPED_SLASHES);
    }
    curl_setopt_array($ch, $opts);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $resp === false ? null : json_decode((string) $resp, true), (string) $resp];
}

$stamp = gmdate('Y-m-d H:i:s');
[$code, $srv] = caddy('GET', '/config/apps/http/servers/srv0');
if ($code !== 200 || !is_array($srv)) {
    echo "[$stamp] Caddy no responde ($code): no se cambia nada.\n";
    exit(0);
}

// Hosts de las rutas del CMS
$hosts = [];
foreach ((array) ($srv['routes'] ?? []) as $r) {
    if (!str_starts_with((string) ($r['@id'] ?? ''), 'route_')) {
        continue;
    }
    foreach ((array) ($r['match'] ?? []) as $m) {
        foreach ((array) ($m['host'] ?? []) as $h) {
            $h = strtolower(trim((string) $h));
            if ($h !== '' && preg_match('/^[a-z0-9.-]+$/', $h)) {
                $hosts[$h] = true;
            }
        }
    }
}

$names = (array) ($srv['logs']['logger_names'] ?? []);
$missing = array_values(array_filter(array_keys($hosts), fn($h) => !isset($names[$h])));

// 1) Logger y exclusión del general
[$lc, $logger] = caddy('GET', '/config/logging/logs/' . LOGGER);
$needLogger = !($lc === 200 && is_array($logger) && !empty($logger['writer']));
[$ec, $excl] = caddy('GET', '/config/logging/logs/default/exclude');
$excl = ($ec === 200 && is_array($excl)) ? $excl : null;
$needExclude = is_array($excl) && !in_array('http.log.access.' . LOGGER, $excl, true);

echo "[$stamp] rutas CMS: " . count($hosts) . " hosts; sin registro: " . count($missing)
    . "; logger " . ($needLogger ? 'por crear' : 'ok') . "; exclusión " . ($needExclude ? 'por añadir' : 'ok') . "\n";
if ($missing) {
    echo '  ' . implode(' ', $missing) . "\n";
}
if ($dryRun || (!$needLogger && !$needExclude && !$missing)) {
    exit(0);
}

if ($needLogger) {
    [$c] = caddy('PUT', '/config/logging/logs/' . LOGGER, [
        'writer' => ['output' => 'file', 'filename' => LOG_FILE, 'roll_size_mb' => 100, 'roll_keep' => 5, 'mode' => '0644'],
        'encoder' => ['format' => 'json'],
        'include' => ['http.log.access.' . LOGGER],
    ]);
    if ($c < 200 || $c >= 300) {
        [$c] = caddy('PATCH', '/config/logging/logs/' . LOGGER, [
            'writer' => ['output' => 'file', 'filename' => LOG_FILE, 'roll_size_mb' => 100, 'roll_keep' => 5, 'mode' => '0644'],
            'encoder' => ['format' => 'json'],
            'include' => ['http.log.access.' . LOGGER],
        ]);
    }
    echo "  logger: HTTP $c\n";
    if ($c < 200 || $c >= 300) {
        exit(0); // sin logger no se asignan hosts (Caddy rechazaría un nombre inexistente)
    }
}

if ($missing) {
    // Releer justo antes para no pisar algo que el panel haya añadido entretanto
    [$c0, $cur] = caddy('GET', '/config/apps/http/servers/srv0/logs/logger_names');
    $cur = ($c0 === 200 && is_array($cur)) ? $cur : [];
    $add = 0;
    foreach ($missing as $h) {
        if (!isset($cur[$h])) {
            $cur[$h] = [LOGGER];
            $add++;
        }
    }
    if ($add) {
        [$c] = $c0 === 200
            ? caddy('PATCH', '/config/apps/http/servers/srv0/logs/logger_names', $cur)
            : caddy('PUT', '/config/apps/http/servers/srv0/logs', ['logger_names' => $cur]);
        echo "  hosts añadidos: $add (HTTP $c)\n";
    }
}

if ($needExclude) {
    $excl[] = 'http.log.access.' . LOGGER;
    [$c] = caddy('PATCH', '/config/logging/logs/default/exclude', array_values(array_unique($excl)));
    echo "  exclusión del general: HTTP $c\n";
}
