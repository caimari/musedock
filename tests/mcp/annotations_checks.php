<?php
// Marcas de las herramientas MCP (annotations): una herramienta nueva de lectura (list_*, get_*, preview_*) DEBE salir con
// readOnlyHint=true; si no, ChatGPT y Claude piden aprobación y una tarea programada desatendida se para.
// Funciona dentro de run.php (con catálogos reales de cada tipo de conexión) y también sola (solo la comprobación por nombre).
use Screenart\Musedock\Services\Mcp\Direct\{Policy,Tools};

$standalone=false;
if (!function_exists('check')) {
    require __DIR__.'/bootstrap.php';
    function check(bool $condition,string $label): void { if (!$condition) throw new RuntimeException('FAIL: '.$label); }
    $standalone=true;
}
$readLike=fn(string $name): bool => (bool)preg_match('/^(list_|get_|preview_)/',$name);
$writeLike=fn(string $name): bool => (bool)preg_match('/^(create_|update_|publish_|unpublish_|archive_|add_|remove_|reorder_|set_|save_|upload_|generate_|approve_|reject_|moderate_|invite_|schedule_|queue_|copy_|extract_|research_|fetch_|link_|propose_|resume_|revoke_)/',$name);

// 1) Por nombre, con TODAS las herramientas que existen (estén o no en el catálogo de una conexión concreta)
$names=array_keys(Tools::MAP); $bad=[]; $n=0;
foreach ($names as $name) {
    $ro=Tools::readOnly($name);
    if ($readLike($name) && !$ro) $bad[]="$name: es de lectura y no lleva readOnlyHint";
    if ($writeLike($name) && $ro) $bad[]="$name: escribe y lleva readOnlyHint";
    if (!$readLike($name) && !$writeLike($name)) $bad[]="$name: el nombre no encaja en lectura ni en escritura (¿nuevo prefijo?; añádelo a esta prueba)";
    $n++;
}
check(!$bad,'marcas por nombre ('.$n.' herramientas): '.implode('; ',$bad));

// 2) Catálogo real de cada tipo de conexión: las cuatro marcas, booleanas y coherentes
if (!$standalone) {
    $catalogs=[];
    foreach ([['main',null,[]],['tenant:1',null,[]],['plugin:cross-publisher',[1,2],[10]],['plugin:news-aggregator',[1,2],[10]]] as [$resource,$sites,$groups]) {
        try { [$access]=connection($oauth,$resource,Policy::scopes($resource),$sites??[],$groups); } catch (Throwable $e) { continue; }
        foreach ($tools->catalog($access) as $tool) $catalogs[$tool['name']]=$tool['annotations']??null;
    }
    check(count($catalogs)>=40,'catálogos reales leídos ('.count($catalogs).' herramientas distintas)');
    $problems=[];
    foreach ($catalogs as $name=>$a) {
        if (!is_array($a)) { $problems[]="$name: sin annotations"; continue; }
        foreach (['readOnlyHint','destructiveHint','idempotentHint','openWorldHint'] as $k) if (!array_key_exists($k,$a) || !is_bool($a[$k])) $problems[]="$name: falta $k";
        if ($readLike($name) && (($a['readOnlyHint']??false)!==true || ($a['destructiveHint']??true)!==false || ($a['idempotentHint']??false)!==true)) $problems[]="$name: lectura mal marcada";
        if (($a['readOnlyHint']??false)===true && ($a['destructiveHint']??false)===true) $problems[]="$name: readOnly y destructiva a la vez";
        if ($writeLike($name) && ($a['readOnlyHint']??true)!==false) $problems[]="$name: escritura marcada como solo lectura";
    }
    check(!$problems,'annotations de los catálogos: '.implode('; ',$problems));
}
if ($standalone) echo "PASS: marcas readOnlyHint de las ".$n." herramientas por nombre.\n";
