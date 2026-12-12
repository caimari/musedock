<?php
/**
 * IntegrationRegistry: registro genérico de proveedores entre extensiones.
 * Aislada: no usa la base de datos ni el CMS. Uso: php tests/core/integration_registry_test.php
 */
require_once dirname(__DIR__, 2) . '/core/Services/IntegrationRegistry.php';

use Screenart\Musedock\Services\IntegrationRegistry as R;

ini_set('error_log', '/dev/null');
$ok = 0; $bad = 0;
$check = function (bool $c, string $n) use (&$ok, &$bad) { $c ? $ok++ : $bad++; echo ($c ? 'OK   ' : 'FAIL ') . "$n\n"; };

R::reset();
$check(R::providers('example.people') === [] && !R::has('example.people'), 'sin proveedores: lista vacía, sin error');
$check(R::provider('example.people', 'x') === null, 'proveedor inexistente: null');

$check(R::register('example.people', 'alpha', ['label' => 'Alpha', 'search' => fn ($q) => [$q]]), 'registro sin contrato declarado');
$check(!R::register('example.people', 'beta', ['search' => fn () => []]), 'sin label: rechazado');
$check(array_keys(R::providers('example.people')) === ['alpha'], 'solo queda el válido');
$check((R::provider('example.people', 'alpha')['search'])('ana') === ['ana'] && R::provider('example.people', 'alpha')['id'] === 'alpha', 'se invoca y lleva su id');

R::defineType('example.people', 'Personas', ['search']);
$check(!R::register('example.people', 'gamma', ['label' => 'G']), 'contrato: falta la función, rechazado');
$check(!R::register('example.people', 'delta', ['label' => 'D', 'search' => 'no_existe_esta_funcion']), 'contrato: no invocable, rechazado');
$check(R::register('example.people', 'epsilon', ['label' => 'E', 'search' => fn () => []]), 'contrato cumplido');

R::register('example.conn', 'old', ['label' => 'Old']);
R::defineType('example.conn', 'Conexiones', ['list']);
$check(R::providers('example.conn') === [], 'declarar el tipo después retira a quien no cumple');

R::register('example.people', 'alpha', ['label' => 'Alpha 2', 'search' => fn () => []]);
$check(R::provider('example.people', 'alpha')['label'] === 'Alpha 2' && array_keys(R::providers('example.people')) === ['alpha', 'epsilon'], 'mismo id sustituye y conserva el orden');

R::unregister('example.people', 'alpha');
$check(array_keys(R::providers('example.people')) === ['epsilon'], 'unregister');

$d = R::describe();
$check(isset($d['example.people'], $d['example.conn']) && $d['example.people']['callables'] === ['search'] && $d['example.people']['providers'] === ['epsilon'], 'describe');

$threw = false;
try { R::register('Mal Tipo', 'x', ['label' => 'x']); } catch (\InvalidArgumentException $e) { $threw = true; }
$check($threw, 'nombre de tipo no válido: excepción');
$threw = false;
try { R::register('ok.type', '../x', ['label' => 'x']); } catch (\InvalidArgumentException $e) { $threw = true; }
$check($threw, 'id no válido: excepción');

R::reset();
echo "\n{$ok} OK, {$bad} FAIL\n";
exit($bad ? 1 : 0);
