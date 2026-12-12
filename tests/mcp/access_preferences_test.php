<?php
require __DIR__.'/run.php';
use Screenart\Musedock\Services\Mcp\Direct\{Store,Authorization,Content,Tools,Policy,ApprovalQueue};
$store=new Store(new PDO('sqlite::memory:')); $content=new Content(fixture()); $oauth=new Authorization($store);
resource($store,'main','https://cms.example/mcp');
[$auth]=connection($oauth,'main',[Policy::READ,Policy::CREATE]);
$client=$store->client($auth['client']['id']); $revision=$client['revision'];
$oauth->reviseClient('main',$client['id'],array_reverse($client['scopes']),true);
check($store->client($client['id'])['revision']===$revision,'saving unchanged scopes preserves revision');
check($store->grant($auth['grant']['id'])['active'],'saving preferences preserves consent');
$client['auto_approve_posts']=true; $store->putClient($client); $auth['client']=$client;
$request=(new Tools($store,$content))->call('create_draft',$auth,['title'=>'Automatic legacy draft','content'=>'Test','apply'=>true]);
check($request['status']==='queued' && $request['auto_approved'],'legacy draft queued automatically');
check((new ApprovalQueue($store,$content))->run()===1,'automatic draft executes via existing worker');
check($content->db->query("SELECT COUNT(*) FROM blog_posts WHERE title='Automatic legacy draft'")->fetchColumn()==1,'automatic draft saved once');
echo "PASS: unchanged scopes preserve OAuth and legacy drafts auto execute.\n";

// Añadir permisos no obliga a reconectar: amplía las autorizaciones de quien edita.
resource($store,'main','https://cms.example/mcp');
[$a,$tok]=connection($oauth,'main',[Policy::READ,Policy::CREATE]);
$cid=$a['client']['id']; $rev=$store->client($cid)['revision'];
$oauth->reviseClient('main',$cid,[Policy::READ,Policy::CREATE,Policy::UPDATE],true,7);
$now=$oauth->access('main',$tok['access_token']);
check(in_array(Policy::UPDATE,$now['grant']['scopes'],true) && $store->client($cid)['revision']===$rev,'added permission reaches the existing token');
check(in_array('update_draft',array_column((new Tools($store,$content))->catalog($now),'name'),true),'new tool shows up after refreshing tools');
$oauth->reviseClient('main',$cid,[Policy::READ,Policy::CREATE,Policy::UPDATE,Policy::EDITOR],true,99);
$now=$oauth->access('main',$tok['access_token']);
check(!in_array(Policy::EDITOR,$now['grant']['scopes'],true),'another admin does not widen somebody else\'s consent');
$oauth->reviseClient('main',$cid,[Policy::READ],true,7);
denied(fn()=>$oauth->access('main',$tok['access_token']),'removing a permission still revokes');
[$b,$tokB]=connection($oauth,'main',[Policy::READ]);
$oauth->reviseClient('main',$b['client']['id'],[Policy::READ,Policy::CREATE],true);
denied(fn()=>$oauth->access('main',$tokB['access_token']),'without an actor the previous strict behaviour applies');
$base=['url'=>'u','enabled'=>true,'allow_drafts'=>true,'allow_publishing'=>false,'allow_mcp_approval'=>false,'require_featured_image'=>true,'owned_sites'=>[1]];
check(!Policy::resourceRestricted($base,['allow_publishing'=>true,'require_featured_image'=>false,'owned_sites'=>[1,2],'featured_image_optional_sites'=>[2]]+$base),'widening the connection keeps consents');
check(Policy::resourceRestricted($base,['allow_drafts'=>false]+$base),'turning something off revokes');
check(Policy::resourceRestricted($base,['owned_sites'=>[]]+$base),'removing a site revokes');
check(Policy::resourceRestricted(['require_featured_image'=>false]+$base,$base),'requiring the image again revokes');
check(Policy::resourceRestricted(['featured_image_optional_sites'=>[1]]+$base,$base),'removing an image exception revokes');
echo "PASS: additive permissions keep the connection; restrictions revoke it.\n";

// El asistente pide una lista antigua (la de cuando se instaló): se le ofrece todo lo que tiene el acceso.
resource($store,'main','https://cms.example/mcp');
$new=$oauth->createClient('main','Test','https://chatgpt.com/callback',[Policy::READ,Policy::CREATE,Policy::UPDATE],[],[]);
$pend=$oauth->validateRequest('main',['client_id'=>$new['client']['id'],'redirect_uri'=>$new['client']['callback'],'response_type'=>'code','code_challenge_method'=>'S256',
    'code_challenge'=>Policy::challenge(str_repeat('A',43)),'scope'=>Policy::READ.' '.Policy::CREATE,'resource'=>'https://cms.example/mcp','state'=>'s']);
check(in_array(Policy::UPDATE,$pend['scopes'],true) && count($pend['scopes'])===3,'consent offers every permission of the access');
// Guardar sin cambios pone al día una autorización anterior que se quedó corta, sin reconectar.
[$d,$tokD]=connection($oauth,'main',[Policy::READ,Policy::CREATE]);
$g=$store->grant($d['grant']['id']); $g['scopes']=[Policy::READ]; $store->putGrant($g);
$oauth->reviseClient('main',$d['client']['id'],[Policy::READ,Policy::CREATE],true,7);
check(in_array(Policy::CREATE,$oauth->access('main',$tokD['access_token'])['grant']['scopes'],true),'saving the access brings my authorisation up to date');
echo "PASS: consent and saving cover every permission of the access.\n";
