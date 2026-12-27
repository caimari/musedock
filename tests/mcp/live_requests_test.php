<?php
// Solicitudes en directo: qué ve la campana, sin fugas entre conexiones y sin releer lo que ya se conoce.
require __DIR__.'/run.php';
use Screenart\Musedock\Services\Mcp\Direct\{Store,Authorization,Content,Tools,Policy,ApprovalQueue,LiveRequests};
$store=new Store(new PDO('sqlite::memory:'));$content=new Content(fixture());$oauth=new Authorization($store);$tools=new Tools($store,$content);
resource($store,'main','https://cms.example/mcp');
check(!LiveRequests::inUse($store,['main']),'no active access: the browser stops asking');
[$auth]=connection($oauth,'main',[Policy::READ,Policy::CREATE]);
check(LiveRequests::inUse($store,['main']) && !LiveRequests::inUse($store,['tenant:1']) && !LiveRequests::inUse($store,[]),'use is per connection');
$id=$tools->call('create_draft',$auth,['title'=>'Hola «mundo» & más','content'=>'x','apply'=>true])['request_id'];
$snap=fn(array $res=['main'],array $known=[],string $lang='es')=>LiveRequests::snapshot($store,$content->db,$res,$known,$lang);
$one=$snap()['pending'];
check(count($one)===1 && $one[0]['id']===$id && $one[0]['title']==='Crear borrador: «Hola «mundo» & más»' && $one[0]['seconds']>86000,'pending request described');
check($snap(['main'],[],'en')['pending'][0]['title']==='Create draft: «Hola «mundo» & más»','english label');
check(!isset($snap(['main'],[$id])['pending'][0]['title']),'known requests are not read again');
check($snap(['tenant:1'])===['pending'=>[],'jobs'=>[]] && $snap([])===['pending'=>[],'jobs'=>[]],'other connections see nothing');
$tools->decide('main',$id,7,true,true);
check($snap()['pending']===[] && $snap()['jobs'][0]['status']==='queued','approved: leaves pending and shows in queue');
(new ApprovalQueue($store,$content))->run();
check($snap()['jobs'][0]['status']==='completed','queue result reaches the panel');
$old=$tools->call('create_draft',$auth,['title'=>'Caduca','content'=>'x','apply'=>true])['request_id'];
$store->run('UPDATE requests SET expires=? WHERE id=?',[time()-1,$old]);
check($snap()['pending']===[],'expired requests are not announced');
foreach (array_keys(Tools::MAP) as $tool) if (preg_match('/^(create|update|publish|save|set|upload|generate|link|archive|unpublish)_/',$tool)) check(!str_contains(LiveRequests::describe(['tool'=>$tool]),'_') && LiveRequests::describe(['tool'=>$tool])!==ucfirst(str_replace('_',' ',$tool)),'label for '.$tool);
echo "PASS: live requests, privacy between connections, expiry and queue status.\n";
