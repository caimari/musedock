<?php
/** Lista única de newsletter por red (NewsletterNetwork): partes puras, sin base de datos. */
require dirname(__DIR__) . '/core/Services/NewsletterNetwork.php';

use Screenart\Musedock\Services\NewsletterNetwork as N;

$ok = 0; $bad = 0;
function check(string $n, bool $c): void { global $ok, $bad; echo ($c ? "  ✓ " : "  ✗ ") . $n . "\n"; $c ? $ok++ : $bad++; }

echo "Ajuste newsletter_network_sites\n";
check('separa por coma, espacio y punto y coma', N::parseIds('28, 19;21 22') === [28, 19, 21, 22]);
check('sin repetidos, conserva el orden', N::parseIds('5,3,5,3') === [5, 3]);
check('descarta ceros, negativos y texto', N::parseIds('0, -4, abc, 7') === [7]);
check('vacío o nulo = sin red', N::parseIds('') === [] && N::parseIds(null) === []);

echo "Destinatarios de campaña (solo quien eligió el medio)\n";
$p = [38];
$sql = N::audienceSql(38, 'site:28', $p);
check('«site:28» filtra por el medio 28', $p === [38, 28] && str_contains($sql, 'ns.tenant_id = ?'));
$p = [38];
N::audienceSql(38, 'all', $p);
check('«todos» en una red = quien eligió toda la red (el dueño)', $p === [38, 38]);
$p = [];
$sql = N::audienceSql(38, 'site:21', $p);
check('la subconsulta compara con el id del suscriptor, no con el de la tabla de medios', str_contains($sql, 'ns.subscriber_id = newsletter_subscribers.id'));
$p = [];
check('con alias usa el alias', str_contains(N::audienceSql(38, 'all', $p, 's'), 'ns.subscriber_id = s.id'));

echo "Mismo responsable (NIF)\n";
check('NIF con guiones y puntos = el mismo', N::normalizeNif('b-57.029.415') === N::normalizeNif('B57029415'));
check('NIF vacío no coincide con nada', N::normalizeNif('  ') === '');

echo "\n" . ($bad ? "$bad fallo(s) de " . ($ok + $bad) : "Todo correcto: $ok comprobaciones") . "\n";
exit($bad ? 1 : 0);
