<?php
/**
 * Redirecciones por URL de un tenant (301/302/308) y contenido retirado (410).
 *
 *   php cli/url-redirects.php list    --tenant=39
 *   php cli/url-redirects.php add     --tenant=39 --from=/viejo --to=https://otro.com/nuevo [--code=301] [--note="..."]
 *   php cli/url-redirects.php gone    --tenant=39 --from=/retirado [--note="..."]
 *   php cli/url-redirects.php remove  --tenant=39 --from=/viejo
 *   php cli/url-redirects.php rebuild --tenant=39
 *
 * Cada cambio regenera storage/redirects/{host}.php (dominio del tenant y alias activos).
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}
define('APP_ROOT', dirname(__DIR__));
define('CLI_MODE', true);
require_once APP_ROOT . '/core/bootstrap.php';
require_once APP_ROOT . '/core/Services/UrlRedirects.php';

use Screenart\Musedock\Database;
use Screenart\Musedock\Services\UrlRedirects;

$cmd = $argv[1] ?? 'help';
$opts = [];
foreach (array_slice($argv, 2) as $arg) {
    if (preg_match('/^--(tenant|from|to|code|note)=(.*)$/s', $arg, $m)) {
        $opts[$m[1]] = $m[2];
    }
}
$tenantId = (int) ($opts['tenant'] ?? 0);

if ($cmd === 'help' || $tenantId <= 0) {
    fwrite(STDERR, "Uso: php cli/url-redirects.php list|add|gone|remove|rebuild --tenant=ID [--from=/ruta] [--to=URL] [--code=301]\n");
    exit($cmd === 'help' ? 0 : 1);
}

$pdo = Database::connect();
$exists = $pdo->prepare('SELECT 1 FROM tenants WHERE id = ?');
$exists->execute([$tenantId]);
if (!$exists->fetchColumn()) {
    fwrite(STDERR, "Tenant {$tenantId} no existe\n");
    exit(1);
}

$from = isset($opts['from']) ? UrlRedirects::normalizePath((string) $opts['from']) : null;
$note = isset($opts['note']) ? (string) $opts['note'] : null;

switch ($cmd) {
    case 'list':
        $stmt = $pdo->prepare('SELECT status_code, source_path, target_url, note FROM url_redirects WHERE tenant_id = ? ORDER BY source_path');
        $stmt->execute([$tenantId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            echo $r['status_code'] . '  ' . $r['source_path'] . '  ->  ' . ($r['target_url'] ?? '(gone)') . ($r['note'] ? '   # ' . $r['note'] : '') . PHP_EOL;
        }
        echo 'Hosts: ' . implode(', ', UrlRedirects::hostsForTenant($pdo, $tenantId)) . PHP_EOL;
        exit(0);

    case 'add':
    case 'gone':
        $code = $cmd === 'gone' ? 410 : (int) ($opts['code'] ?? 301);
        $to = $cmd === 'gone' ? null : trim((string) ($opts['to'] ?? ''));
        if (!$from || $from === '/') {
            fwrite(STDERR, "--from obligatorio (y no puede ser /)\n");
            exit(1);
        }
        if (!in_array($code, UrlRedirects::CODES, true)) {
            fwrite(STDERR, "--code debe ser 301, 302, 308 o 410\n");
            exit(1);
        }
        if ($code !== 410 && !preg_match('#^(https://[^\s/]+)?/[^\s]*$#', $to)) {
            fwrite(STDERR, "--to debe ser https://host/ruta o /ruta\n");
            exit(1);
        }
        $stmt = $pdo->prepare('
            INSERT INTO url_redirects (tenant_id, source_path, target_url, status_code, note)
            VALUES (?, ?, ?, ?, ?)
            ON CONFLICT (tenant_id, source_path)
            DO UPDATE SET target_url = EXCLUDED.target_url, status_code = EXCLUDED.status_code, note = EXCLUDED.note, updated_at = NOW()
        ');
        $stmt->execute([$tenantId, $from, $to, $code, $note]);
        echo "OK {$code} {$from}" . ($to ? " -> {$to}" : '') . PHP_EOL;
        break;

    case 'remove':
        if (!$from) {
            fwrite(STDERR, "--from obligatorio\n");
            exit(1);
        }
        $stmt = $pdo->prepare('DELETE FROM url_redirects WHERE tenant_id = ? AND source_path = ?');
        $stmt->execute([$tenantId, $from]);
        echo 'Eliminadas: ' . $stmt->rowCount() . PHP_EOL;
        break;

    case 'rebuild':
        break;

    default:
        fwrite(STDERR, "Orden desconocida: {$cmd}\n");
        exit(1);
}

$hosts = UrlRedirects::rebuild($pdo, $tenantId);
echo 'Mapa regenerado para: ' . ($hosts ? implode(', ', $hosts) : '(sin redirecciones: ficheros retirados)') . PHP_EOL;
