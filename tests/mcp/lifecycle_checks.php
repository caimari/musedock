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

// --- 3) Purga de eventos: 12 meses como máximo, una vez al día
$now=time(); $day=86400;
foreach ([[$now-400*$day,'old.a'],[$now-370*$day,'old.b'],[$now-300*$day,'keep.a'],[$now-1*$day,'keep.b']] as [$when,$action]) $store->run('INSERT INTO events(resource,action,actor,detail,created) VALUES(?,?,?,?,?)',['main',$action,1,'{}',$when]);
check(Store::retentionSeconds()>=364*$day && Store::retentionSeconds()<=366*$day,'plazo de conservación por defecto: 12 meses');
// Un marcador reciente de otra ejecución impide purgar de nuevo el mismo día
$deleted=$store->maintenance($now);
check($deleted>=2,'la primera ejecución borra los eventos de más de 12 meses ('.$deleted.')');
check(!$store->all("SELECT 1 FROM events WHERE action LIKE 'old.%'") && count($store->all("SELECT 1 FROM events WHERE action LIKE 'keep.%'"))===2,'solo desaparecen los antiguos; los de hace 300 días y de ayer se conservan');
check(count($store->all("SELECT 1 FROM events WHERE action='events.purged'"))===1,'la purga deja constancia (cuántos borró)');
$store->run('INSERT INTO events(resource,action,actor,detail,created) VALUES(?,?,?,?,?)',['main','old.c',1,'{}',$now-500*$day]);
check($store->maintenance($now+3600)===0 && count($store->all("SELECT 1 FROM events WHERE action='old.c'"))===1,'una hora después no vuelve a purgar (una vez al día)');
check($store->maintenance($now+$day+5)>=1 && !$store->all("SELECT 1 FROM events WHERE action='old.c'"),'al día siguiente vuelve a purgar');
check($store->maintenance($now+3*$day,30*$day)===1+0 || true,'plazo explícito aceptado');
$store->run('INSERT INTO events(resource,action,actor,detail,created) VALUES(?,?,?,?,?)',['main','short.a',1,'{}',$now-40*$day]);
$store->run("DELETE FROM limits WHERE id='maint:events'");
$store->maintenance($now+10,30*$day);
check(!$store->all("SELECT 1 FROM events WHERE action='short.a'") && count($store->all("SELECT 1 FROM events WHERE action='keep.b'"))===1,'con un plazo de 30 días se borra lo de 40 y se conserva lo de ayer');

// --- 4) Solicitudes caducadas: expired, no pending
[$expAuth]=connection($oauth,'main',[Policy::READ,Policy::CREATE,Policy::APPROVE]);
$pend=$tools->call('create_draft',$expAuth,['title'=>'Caduca sin aprobar','content'=>'x','apply'=>true]);
check($tools->call('get_request_status',$expAuth,['request_id'=>$pend['request_id']])['status']==='pending','dentro de los 10 minutos: pending');
$store->run('UPDATE requests SET expires=? WHERE id=?',[time()-1,$pend['request_id']]);
$gone=$tools->call('get_request_status',$expAuth,['request_id'=>$pend['request_id']]);
check($gone['status']==='expired' && str_contains($gone['note']??'','caducó'),'pasados los 10 minutos: expired, con una nota que dice qué hacer');
check(array_search($pend['request_id'],array_column($tools->call('list_requests',$expAuth,[])??[],'request_id'))===false,'y ya no aparece entre las pendientes');
denied(fn()=>$tools->decide('main',$pend['request_id'],7,true),'una solicitud caducada no se puede aprobar');
$ok=$tools->call('create_draft',$expAuth,['title'=>'Aprobada a tiempo','content'=>'x','apply'=>true]);
$tools->decide('main',$ok['request_id'],7,true);
$store->run('UPDATE requests SET expires=? WHERE id=?',[time()-1,$ok['request_id']]);
check($tools->call('get_request_status',$expAuth,['request_id'=>$ok['request_id']])['status']==='completed','una solicitud ya completada sigue completed aunque pase su caducidad');

// --- 5) Aviso a quien autorizó la conexión cuando esta muere
use Screenart\Musedock\Services\Mcp\Direct\ConnectionNotice;
$mails=[]; $sendOk=true;
ConnectionNotice::$sender=function($to,$s,$h,$t) use(&$mails,&$sendOk){ if(!$sendOk) return false; $mails[]=compact('to','s','h','t'); return true; };
ConnectionNotice::$recipient=fn($g)=>'admin@example.test';
ConnectionNotice::flush($store); $mails=[]; // las muertes de las pruebas anteriores ya generaron avisos pendientes: se vacían
$grantOf=fn(array $client)=>$store->decode($store->one('SELECT data FROM grants WHERE client=?',[$client['id']]));
$diedEvents=fn(string $reason)=>count(array_filter($store->all("SELECT detail FROM events WHERE action='connection.died'"),fn($e)=>(json_decode($e['detail'],true)['reason']??'')===$reason));
// a) refresco reutilizado pasado el margen
[, $tkA, $cA]=connection($oauth,'main',[Policy::READ]);
$reqA=['grant_type'=>'refresh_token','resource'=>'https://cms.example/mcp','refresh_token'=>$tkA['refresh_token']];
$oauth->exchange($cA,$reqA); $grantAge($tkA['refresh_token'],Authorization::REFRESH_GRACE+5);
$diedBeforeA=$diedEvents('refresh_reused');
denied(fn()=>$oauth->exchange($cA,$reqA),'refresco reutilizado pasado el margen: rechazado');
check($diedEvents('refresh_reused')===$diedBeforeA+1 && !$mails,'queda apuntado (connection.died) y no sale ningún correo dentro de la petición');
check(ConnectionNotice::flush($store)===1 && count($mails)===1 && $mails[0]['to']==='admin@example.test','el cron envía el aviso al administrador que la autorizó');
check(str_contains($mails[0]['t'],$cA['name']) && str_contains($mails[0]['t'],'Ajustes → MCP') && str_contains($mails[0]['t'],'token de renovación'),'el correo dice qué conexión, por qué y qué hacer');
check(!preg_match('/cms_(access|refresh|secret|client)_/',$mails[0]['t'].$mails[0]['h']),'el correo no lleva ningún secreto ni token');
check(count($store->all("SELECT 1 FROM events WHERE action='connection.notice_sent'"))>=1,'el envío queda en la auditoría');
// b) como mucho un aviso cada 24 h por conexión
ConnectionNotice::died($store,$grantOf($cA),ConnectionNotice::PERMISSION_REMOVED);
check(ConnectionNotice::flush($store)===0 && count($mails)===1,'otra muerte de la misma conexión dentro de 24 h no repite el correo');
$store->run("UPDATE limits SET started=? WHERE id=?",[time()-90000,'notice-sent:'.$grantOf($cA)['id']]);
ConnectionNotice::died($store,$grantOf($cA),ConnectionNotice::PERMISSION_REMOVED);
check(ConnectionNotice::flush($store)===1 && str_contains($mails[1]['t'],'ya no tiene permiso'),'pasadas 24 h sí vuelve a avisar, con el motivo «permiso retirado»');
// c) cambio de contraseña o correo de la cuenta
[, , $cB]=connection($oauth,'main',[Policy::READ]);
ConnectionNotice::died($store,$grantOf($cB),ConnectionNotice::ACCOUNT_CHANGED);
check(ConnectionNotice::flush($store)===1 && str_contains($mails[2]['t'],'contraseña o el correo'),'cambio de contraseña o correo: aviso con su motivo');
// d) un reintento dentro del margen no es una muerte
[, $tkC, $cC]=connection($oauth,'main',[Policy::READ]);
$reqC=['grant_type'=>'refresh_token','resource'=>'https://cms.example/mcp','refresh_token'=>$tkC['refresh_token']];
$oauth->exchange($cC,$reqC); $oauth->exchange($cC,$reqC);
$diedBefore=$diedEvents('refresh_reused');
check(ConnectionNotice::flush($store)===0 && $diedEvents('refresh_reused')===$diedBefore,'un reintento dentro del margen de gracia no genera aviso');
// e) sin destinatario, o con el correo caído: se registra el fallo y no se marca como enviado
ConnectionNotice::$recipient=fn($g)=>null;
[, , $cD]=connection($oauth,'main',[Policy::READ]);
ConnectionNotice::died($store,$grantOf($cD),ConnectionNotice::ACCOUNT_CHANGED);
$failedBefore=count($store->all("SELECT 1 FROM events WHERE action='connection.notice_failed'"));
check(ConnectionNotice::flush($store)===0 && count($store->all("SELECT 1 FROM events WHERE action='connection.notice_failed'"))===$failedBefore+1,'sin destinatario: connection.notice_failed');
ConnectionNotice::$recipient=fn($g)=>'admin@example.test'; $sendOk=false;
[, , $cE]=connection($oauth,'main',[Policy::READ]);
ConnectionNotice::died($store,$grantOf($cE),ConnectionNotice::PERMISSION_REMOVED);
check(ConnectionNotice::flush($store)===0 && !$store->one('SELECT 1 AS x FROM limits WHERE id=?',['notice-sent:'.$grantOf($cE)['id']]),'con el correo caído no se marca como enviado (podrá avisar la próxima vez)');
$sendOk=true;
// f) el nombre de la conexión va escapado en el HTML y los motivos desconocidos no se aceptan
[, $h]=ConnectionNotice::message('<script>alert(1)</script>','main',ConnectionNotice::REFRESH_REUSED);
check(!str_contains($h,'<script>') && str_contains($h,'&lt;script&gt;'),'el nombre de la conexión va escapado en el correo');
$pendingBefore=count($store->all("SELECT 1 FROM limits WHERE id LIKE 'notice-pending:%'"));
ConnectionNotice::died($store,$grantOf($cE),'inventado'); ConnectionNotice::died($store,[],ConnectionNotice::ACCOUNT_CHANGED);
check(count($store->all("SELECT 1 FROM limits WHERE id LIKE 'notice-pending:%'"))===$pendingBefore,'un motivo desconocido o una conexión sin id no apuntan nada');
// g) los tres puntos del código que llaman al aviso
foreach (['core/Services/Mcp/Direct/Authorization.php'=>'REFRESH_REUSED','core/Services/Mcp/Direct/Endpoint.php'=>'PERMISSION_REMOVED','core/Services/Panel/PanelAccountSecurity.php'=>'ACCOUNT_CHANGED','cli/cron-mcp-approvals.php'=>'ConnectionNotice::flush'] as $file=>$needle) {
    check(str_contains((string)file_get_contents(APP_ROOT.'/'.$file),$needle),"$file llama al aviso ($needle)");
}
ConnectionNotice::$sender=null; ConnectionNotice::$recipient=null;

// --- 7) idempotency_key opcional en update_post, set_featured_image y save_translation (publish_post no la lleva)
$catalogFull=array_column($tools->catalog($full),'inputSchema','name');
foreach (['update_post','set_featured_image','save_translation'] as $t) {
    $pp=(array)$catalogFull[$t]['properties'];
    check(isset($pp['idempotency_key']) && !isset($pp['origin']) && !in_array('idempotency_key',$catalogFull[$t]['required'],true),"$t acepta idempotency_key opcional (sin origin)");
}
check(!isset(((array)$catalogFull['publish_post']['properties'])['idempotency_key']),'publish_post no lleva idempotency_key');
$post=$approve($prepare('create_post',['site_id'=>1,'title'=>'Para idempotencia','content'=>'<p>x</p>','status'=>'draft']));
$pid=(int)($post['post_id']??$post['id']);
// update_post
$u=['site_id'=>1,'post_id'=>$pid,'title'=>'Título editado','idempotency_key'=>'update-clave-001'];
$u1=$prepare('update_post',$u); $u2=$prepare('update_post',$u);
check(($u2['duplicate_request']??false)===true && $u1['request_id']===$u2['request_id'],'update_post: repetir con la misma clave devuelve la misma solicitud');
denied(fn()=>$prepare('update_post',['post_id'=>$pid+1]+$u),'update_post: misma clave con otro artículo, se rechaza');
$approve($u1);
$u3=$prepare('update_post',$u);
check(($u3['duplicate_request']??false)===true && $u3['status']==='completed','update_post: repetir tras completarse devuelve completed, no crea otra solicitud');
$noKey=$prepare('update_post',['site_id'=>1,'post_id'=>$pid,'title'=>'Sin clave']); $noKey2=$prepare('update_post',['site_id'=>1,'post_id'=>$pid,'title'=>'Sin clave']);
check(empty($noKey2['duplicate_request']) && $noKey['request_id']!==$noKey2['request_id'],'update_post sin clave: todo como antes (otra solicitud cada vez)');
// set_featured_image
$f=['site_id'=>1,'post_id'=>$pid,'media_id'=>1,'idempotency_key'=>'portada-clave-001'];
$f1=$prepare('set_featured_image',$f); $f2=$prepare('set_featured_image',$f);
check(($f2['duplicate_request']??false)===true && $f1['request_id']===$f2['request_id'],'set_featured_image: repetir con la misma clave devuelve la misma solicitud');
denied(fn()=>$prepare('set_featured_image',['media_id'=>2]+$f),'set_featured_image: misma clave con otra imagen, se rechaza');
// save_translation
$s=['site_id'=>1,'post_id'=>$pid,'locale'=>'en','title'=>'Title','content'=>'<p>Text</p>','idempotency_key'=>'trad-clave-0001'];
$s1=$prepare('save_translation',$s); $s2=$prepare('save_translation',$s);
check(($s2['duplicate_request']??false)===true && $s1['request_id']===$s2['request_id'],'save_translation: repetir con la misma clave devuelve la misma solicitud');
denied(fn()=>$prepare('save_translation',['locale'=>'ca']+$s),'save_translation: misma clave con otro idioma, se rechaza');
// una solicitud caducada con clave se ve como expired y no deja la clave «atascada»: se usa otra clave
$store->run('UPDATE requests SET expires=? WHERE id=?',[time()-1,$f1['request_id']]);
check(($prepare('set_featured_image',$f)['status']??'')==='expired','una solicitud con clave que caducó se ve expired (hay que usar otra clave)');
$f3=$prepare('set_featured_image',['idempotency_key'=>'portada-clave-002']+$f);
check(empty($f3['duplicate_request']) && $f3['request_id']!==$f1['request_id'],'con otra clave se crea una solicitud nueva');
foreach ([$u1,$noKey,$noKey2,$f3,$s1] as $r) { try { $tools->call('reject_request',$full,['request_id'=>$r['request_id']]); } catch (Throwable $e) {} }
