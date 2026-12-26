<?php
/**
 * Acceso de máquina (client_credentials) para MuseRelay, 23-12-2026. Base de datos en memoria.
 * Uso: php tests/mcp/client_credentials_test.php
 */
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Mcp\Direct\{Store, Authorization, Policy, OAuthError};

$store=new Store(new PDO('sqlite::memory:'));
$resource=['id'=>'main','url'=>'https://cms.example/mcp','enabled'=>true,'revision'=>1];
$store->putResource($resource);
$oauth=new Authorization($store);
$ok=0;
$pass=function(bool $c,string $n) use (&$ok){ if(!$c) throw new RuntimeException('FALLA: '.$n); $ok++; };
$err=function(callable $f): ?string { try { $f(); return null; } catch (OAuthError $e) { return $e->oauthCode.':'.$e->status; } catch (RuntimeException $e) { return 'runtime'; } };
$cc=fn(array $c, array $extra=[]) => $oauth->exchange($c,['grant_type'=>'client_credentials']+$extra);

$new=$oauth->createClient('main','MuseRelay','https://cms.example/mcp',[Policy::READ,Policy::CREATE]);
$id=$new['client']['id'];
$pass($err(fn()=>$cc($store->client($id)))==='unauthorized_client:400','sin activar el acceso de máquina: unauthorized_client');

$oauth->setService('main',$id,true,7);
$t=$cc($store->client($id));
$pass(isset($t['access_token']) && $t['token_type']==='Bearer' && $t['expires_in']===3600 && !isset($t['refresh_token']),'activo: acceso Bearer de 1 h, sin refresh_token');
$pass($t['scope']===implode(' ',[Policy::READ,Policy::CREATE]),'scope = permisos del cliente');
$auth=$oauth->access('main',$t['access_token']);
$pass($auth['grant']['actor']===7 && !empty($auth['grant']['service']),'el acceso usa al titular y una autorización de servicio');
$t2=$cc($store->client($id),['scope'=>Policy::READ,'resource'=>$resource['url']]);
$pass($oauth->access('main',$t2['access_token'])['grant']['id']===$auth['grant']['id'],'pedir otro reutiliza la misma autorización (no se acumulan)');
$pass($err(fn()=>$cc($store->client($id),['scope'=>Policy::POSTS]))==='invalid_scope:400','ámbito fuera de los permisos: invalid_scope');
$pass($err(fn()=>$cc($store->client($id),['resource'=>'https://otro.example/mcp']))==='invalid_target:400','otro recurso: invalid_target');

// Sin caducidad del cliente: la autorización sigue valiendo pase el tiempo que pase (solo caduca cada acceso de 1 h).
$g=$store->grant($auth['grant']['id']); $g['created']=time()-200*86400; $store->putGrant($g);
$c=$store->client($id); $c['service']['since']=time()-200*86400; $store->putClient($c);
$pass(isset($cc($store->client($id))['access_token']),'meses sin usarse: sigue funcionando sin que nadie entre al panel');

// Un acceso caducado da error (el MCP responde 401) y el cliente pide otro.
$row=$store->one("SELECT * FROM tokens WHERE hash=?",[hash('sha256',$t['access_token'])]); $data=$store->decode($row); $data['expires']=time()-1;
$store->run('UPDATE tokens SET data=? WHERE hash=?',[Store::json($data),$row['hash']]);
$pass($err(fn()=>$oauth->access('main',$t['access_token']))==='runtime','acceso caducado: rechazado (el endpoint responde 401 invalid_token)');

// Cambiar los permisos del acceso en el panel: la siguiente petición sale con los nuevos, sin reautorizar.
$oauth->reviseClient('main',$id,[Policy::READ],true);
$t3=$cc($store->client($id));
$pass($t3['scope']===Policy::READ && $err(fn()=>$oauth->access('main',$t2['access_token']))==='runtime','permisos reducidos: los accesos viejos caen y el nuevo sale con los actuales');

// Rotación con solape: las dos claves valen hasta finalizar.
$secret2=$oauth->rotateSecret('main',$id);
$basic=fn($s)=>'Basic '.base64_encode($id.':'.$s);
$c1=$oauth->authenticateClient('main',$basic($new['secret'])); $c2=$oauth->authenticateClient('main',$basic($secret2));
$pass(isset($cc($c1)['access_token'],$cc($c2)['access_token']),'rotación: clave antigua y nueva valen a la vez');
$oauth->finishSecretRotation('main',$id);
$pass($err(fn()=>$oauth->authenticateClient('main',$basic($new['secret'])))==='runtime','al finalizar, la antigua deja de valer');

// Revocación manual de la autorización en el panel: no se rehace sola.
$cur=$store->client($id); $g=$store->grant($cur['service']['grant']); $g['active']=false; $store->putGrant($g);
$pass($err(fn()=>$cc($store->client($id)))==='invalid_client:401','autorización revocada a mano: invalid_client hasta reactivarla');
$oauth->setService('main',$id,true,7);
$pass(isset($cc($store->client($id))['access_token']),'reactivada en el panel: vuelve a funcionar');

// Desactivar el acceso de máquina corta al momento.
$t4=$cc($store->client($id));
$oauth->setService('main',$id,false,7);
$pass($err(fn()=>$oauth->access('main',$t4['access_token']))==='runtime' && $err(fn()=>$cc($store->client($id)))==='unauthorized_client:400','desactivado: accesos vigentes y nuevos, cortados');

// Cliente desactivado o servicio desactivado.
$oauth->setService('main',$id,true,7);
$oauth->reviseClient('main',$id,[Policy::READ],false);
$pass($err(fn()=>$cc($store->client($id)))!==null,'cliente desactivado: sin acceso');
$res=$store->resource('main'); $res['enabled']=false; $store->putResource($res);
$other=$oauth->createClient('main','Otro','https://cms.example/mcp',[Policy::READ]); $oauth->setService('main',$other['client']['id'],true,7);
$pass($err(fn()=>$cc($store->client($other['client']['id'])))==='invalid_client:401','servicio MCP desactivado: invalid_client');

// El flujo con pantalla «Autorizar» sigue igual.
$res['enabled']=true; $store->putResource($res);
$web=$oauth->createClient('main','Claude','https://client.example/callback',[Policy::READ]);
$v=str_repeat('a',43);
$code=$oauth->consent($oauth->validateRequest('main',['client_id'=>$web['client']['id'],'redirect_uri'=>'https://client.example/callback','response_type'=>'code','code_challenge_method'=>'S256','code_challenge'=>Policy::challenge($v),'resource'=>$resource['url'],'scope'=>Policy::READ]),7);
$wt=$oauth->exchange($web['client'],['grant_type'=>'authorization_code','code'=>$code,'redirect_uri'=>'https://client.example/callback','code_verifier'=>$v,'resource'=>$resource['url']]);
$pass(isset($wt['access_token'],$wt['refresh_token']),'authorization_code + refresh_token sin cambios');

$meta=file_get_contents(APP_ROOT.'/core/Services/Mcp/Direct/Endpoint.php');
$pass(str_contains($meta,"'grant_types_supported'=>['authorization_code','refresh_token','client_credentials']") && str_contains($meta,"'client_secret_basic','client_secret_post'"),'metadatos: client_credentials, client_secret_basic y client_secret_post');
echo "PASS: $ok comprobaciones de client_credentials.\n";
