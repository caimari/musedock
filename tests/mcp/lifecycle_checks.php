<?php
// Ciclo de vida de las conexiones para tareas programadas (desatendidas). Continúa la batería aislada (run.php).
use Screenart\Musedock\Services\Mcp\Direct\{Policy,Store,Authorization};

$grantAge=function(string $raw,int $seconds) use($store){ $h=hash('sha256',$raw); $t=$store->decode($store->one('SELECT * FROM tokens WHERE hash=?',[$h])); $t['used_at']=time()-$seconds; $store->run('UPDATE tokens SET data=? WHERE hash=?',[Store::json($t),$h]); };

// --- 1) Margen de gracia en el refresco
[, $lcTokens, $lcClient]=connection($oauth,'main',[Policy::READ]);
$req=['grant_type'=>'refresh_token','resource'=>'https://cms.example/mcp','refresh_token'=>$lcTokens['refresh_token']];
$first=$oauth->exchange($lcClient,$req);
check($first['refresh_token']!==$lcTokens['refresh_token'],'refresco normal: rota');
$retry=$oauth->exchange($lcClient,$req);
check($retry['refresh_token']!==$first['refresh_token'] && $retry['access_token']!==$first['access_token'],'reintento inmediato del mismo refresco: se entrega un par nuevo equivalente');
check($oauth->access('main',$first['access_token'])['client']['id']===$lcClient['id'] && $oauth->access('main',$retry['access_token'])['client']['id']===$lcClient['id'],'dentro del margen, ni el primer par ni el de reintento se revocan');
check(count($store->all("SELECT 1 FROM events WHERE action='token.refresh_replayed'"))===1,'el reintento queda en la auditoría');
// el par de reintento sigue siendo rotatorio y de un solo uso
$next=$oauth->exchange($lcClient,['refresh_token'=>$retry['refresh_token']]+$req);
check($next['refresh_token']!==$retry['refresh_token'],'el refresco del reintento también rota');
// tope de repeticiones dentro del margen
$oauth->exchange($lcClient,$req); $oauth->exchange($lcClient,$req);
denied(fn()=>$oauth->exchange($lcClient,$req),'más de '.Authorization::REFRESH_REPLAYS.' repeticiones: se rechaza');
denied(fn()=>$oauth->access('main',$next['access_token']),'y se revoca la familia entera');

// pasado el margen, reutilizar un refresco ya usado revoca
[, $tk2, $c2]=connection($oauth,'main',[Policy::READ]);
$req2=['grant_type'=>'refresh_token','resource'=>'https://cms.example/mcp','refresh_token'=>$tk2['refresh_token']];
$rot2=$oauth->exchange($c2,$req2);
$grantAge($tk2['refresh_token'],Authorization::REFRESH_GRACE+5);
denied(fn()=>$oauth->exchange($c2,$req2),'pasado el margen, el refresco reutilizado se rechaza');
denied(fn()=>$oauth->access('main',$rot2['access_token']),'y revoca el acceso nuevo (familia entera)');
// justo dentro del margen todavía vale
[, $tk3, $c3]=connection($oauth,'main',[Policy::READ]);
$req3=['grant_type'=>'refresh_token','resource'=>'https://cms.example/mcp','refresh_token'=>$tk3['refresh_token']];
$oauth->exchange($c3,$req3); $grantAge($tk3['refresh_token'],Authorization::REFRESH_GRACE-5);
check($oauth->exchange($c3,$req3)['access_token']!=='','a falta de 5 s para acabar el margen, todavía es un reintento válido');
// un refresco caducado no se puede repetir aunque esté en margen
[, $tk4, $c4]=connection($oauth,'main',[Policy::READ]);
$req4=['grant_type'=>'refresh_token','resource'=>'https://cms.example/mcp','refresh_token'=>$tk4['refresh_token']];
$oauth->exchange($c4,$req4);
$h4=hash('sha256',$tk4['refresh_token']); $t4=$store->decode($store->one('SELECT * FROM tokens WHERE hash=?',[$h4])); $t4['expires']=time()-1; $store->run('UPDATE tokens SET data=? WHERE hash=?',[Store::json($t4),$h4]);
denied(fn()=>$oauth->exchange($c4,$req4),'un refresco caducado no se repite aunque esté en margen');

// --- 2) Registro por llamada: cliente, método, herramienta, resultado y User-Agent recortado; nunca la IP
[$logAuth]=connection($oauth,'main',[Policy::READ]);
$_SERVER['REMOTE_ADDR']='203.0.113.9'; $_SERVER['HTTP_X_FORWARDED_FOR']='198.51.100.7';
$ua="claude-code/2.1.340 (cli)\x00\r\nX-Inyectado: 1 ".str_repeat('x',300);
Screenart\Musedock\Services\Mcp\Direct\Endpoint::recordCall($store,$logAuth,'tools/call','list_posts','ok',$ua);
$ev=$store->all("SELECT * FROM events WHERE action='mcp.call' ORDER BY id DESC LIMIT 1")[0]; $d=json_decode($ev['detail'],true);
check($d['client']===$logAuth['client']['id'] && $d['method']==='tools/call' && $d['tool']==='list_posts' && $d['result']==='ok','mcp.call: conexión, método, herramienta y resultado');
check(str_starts_with($d['ua'],'claude-code/2.1.340 (cli)') && mb_strlen($d['ua'])<=120 && !preg_match('/[\x00-\x1f]/',$d['ua']),'User-Agent recortado a 120 caracteres y sin caracteres de control');
check(!str_contains($ev['detail'],'203.0.113.9') && !str_contains($ev['detail'],'198.51.100.7') && !isset($d['ip']),'no se guarda ninguna IP');
Screenart\Musedock\Services\Mcp\Direct\Endpoint::recordCall($store,$logAuth,'initialize',null,'weird','');
$d2=json_decode($store->all("SELECT detail FROM events WHERE action='mcp.call' ORDER BY id DESC LIMIT 1")[0]['detail'],true);
check(!isset($d2['tool']) && $d2['result']==='ok' && $d2['ua']==='','llamada sin herramienta ni User-Agent: se registra igual');
$usage=$store->usage()[$logAuth['client']['id']]??null;
check($usage!==null && $usage['calls']===2 && abs($usage['last']-time())<5,'«último uso» y total de llamadas de la conexión');
$store->touchUsage($logAuth['client']['id']);
check($store->usage()[$logAuth['client']['id']]['calls']===3,'el contador de uso sube con cada llamada');
unset($_SERVER['HTTP_X_FORWARDED_FOR']);
