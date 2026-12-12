<?php
putenv('MCP_TEST_PG_DSN');putenv('MCP_TEST_MYSQL_DSN');
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Mcp\Direct\{Store,Policy,Content,Tools,Instructions,SiteInstructions};
use Screenart\Musedock\Services\IntegrationRegistry;
$db=fixture();$store=new Store(new PDO('sqlite::memory:'));$content=new Content($db);$tools=new Tools($store,$content);$service=new SiteInstructions($db);$n=0;
function ok(bool $yes,string $message):void{global $n;if(!$yes)throw new RuntimeException('FAIL: '.$message);$n++;}
function rejects(callable $fn,string $message):void{try{$fn();}catch(RuntimeException $e){ok(true,$message);return;}ok(false,$message);}
$r=['id'=>'plugin:cross-publisher','enabled'=>true,'allow_drafts'=>true,'owned_sites'=>[1,2],'revision'=>1];$store->putResource($r);
$c=['id'=>'a','resource'=>$r['id'],'enabled'=>true,'revision'=>1,'sites'=>[1,2],'groups'=>[10],'scopes'=>[Policy::READ]];$store->putClient($c);
$g=['resource'=>$r['id'],'client'=>$c['id'],'active'=>true,'revision'=>1,'resource_revision'=>1,'actor'=>7,'scopes'=>[Policy::READ]];$auth=['resource'=>$r,'client'=>$c,'grant'=>$g];
$names=fn()=>array_column($tools->catalog($auth),'name');
ok(!in_array('get_site_instructions',$names(),true),'before migration catalog safe');
require APP_ROOT.'/database/migrations/2026_12_12_220000_add_mcp_site_instructions.php';$migration=new AddMcpSiteInstructions_2026_12_12_220000();$migration->up();$migration->up();
ok(!in_array('get_site_instructions',$names(),true),'empty sites hide tool');ok(!str_contains(Instructions::forAccess($tools,$auth),'INSTRUCCIONES DEL SITIO:'),'empty sites hide instruction');
$service->saveForPanel(3,['body'=>'PRIVATE FOREIGN','enabled'=>1],7);ok(!in_array('get_site_instructions',$names(),true),'foreign site does not enable tool');
$service->saveForPanel(1,['body'=>'SITE ONE','enabled'=>1],11);
ok(in_array('get_site_instructions',$names(),true),'authorized active site enables tool');
ok(!in_array('get_editorial_guide',$names(),true),'legacy tool removed');
$text=Instructions::forAccess($tools,$auth);ok(substr_count($text,'INSTRUCCIONES DEL SITIO:')===1&&!str_contains($text,'SITE ONE'),'one instruction without body');
$result=$tools->call('get_site_instructions',$auth,['site_id'=>1]);ok(count($result['layers'])===1&&$result['layers'][0]['body']==='SITE ONE','core works without plugin');ok($result['layers'][0]['source']==='site'&&$result['layers'][0]['updated_at']!==null,'layer identifies source and update');
rejects(fn()=>$tools->call('get_site_instructions',$auth,['site_id'=>3]),'foreign site denied before reading');
rejects(fn()=>$tools->call('get_site_instructions',$auth,[]),'site_id required');
rejects(fn()=>$service->saveForPanel(1,['site_id'=>3,'body'=>'ATTACK','enabled'=>1],11),'panel cannot edit foreign site');ok($service->own(3)['body']==='PRIVATE FOREIGN','foreign site unchanged');
$service->saveForPanel(1,['body'=>'SITE ONE'],11);ok(!in_array('get_site_instructions',$names(),true),'disabled site hides tool');
$service->saveForPanel(1,['body'=>'  ','enabled'=>1],11);ok(!$service->layers(1),'empty active text adds nothing');
$service->saveForPanel(1,['body'=>'SITE ONE','enabled'=>1],11);
IntegrationRegistry::register('mcp.instructions','generic-test',['label'=>'Generic extension','blocks'=>fn(int $site)=>$site===1?[['source'=>'group','title'=>'Generic group','body'=>'GENERAL RULE','updated_at'=>'2026-12-12']]:[]]);
ok(array_column($tools->call('get_site_instructions',$auth,['site_id'=>1])['layers'],'body')===['GENERAL RULE','SITE ONE'],'generic provider precedes site without private plugin');
IntegrationRegistry::reset();
$base=dirname(APP_ROOT).'/private-plugins/superadmin/cross-publisher';
if (is_file($base.'/Services/McpInstructions.php')) {
require $base.'/migrations/2026_12_12_mcp_instructions.php';require $base.'/Services/McpInstructions.php';
$pm=new CrossPublisherMcpInstructions();$pm->up($db);$pm->up($db);

require $base.'/migrations/2026_12_12_instruction_groups.php';require $base.'/Services/InstructionGroups.php';
(new CrossPublisherInstructionGroups())->up($db);
(new CrossPublisherAdmin\Services\InstructionGroups($db))->save(0,['name'=>'Group Ten','body'=>'GROUP TEN','enabled'=>1,'sites'=>[1]],7);
IntegrationRegistry::register('mcp.instructions','test-cross-publisher',['label'=>'Cross Publisher','blocks'=>fn(int $site)=>CrossPublisherAdmin\Services\McpInstructions::blocks($db,$site)]);
$result=$tools->call('get_site_instructions',$auth,['site_id'=>1]);ok(array_column($result['layers'],'body')===['GROUP TEN','SITE ONE'],'group before site');ok(str_contains($result['precedence'],'sitio > grupo'),'precedence explicit');
ok(!str_contains(json_encode($result),'PRIVATE FOREIGN'),'foreign instructions never returned');
$service->saveForPanel(1,['body'=>'SITE ONE'],11);ok(in_array('get_site_instructions',$names(),true),'group alone enables tool');
$db->exec('UPDATE superadmin_plugins SET is_active=0');ok(!in_array('get_site_instructions',$names(),true),'disabled plugin adds nothing');
$service->saveForPanel(1,['body'=>'SITE ONE','enabled'=>1],11);ok(count($tools->call('get_site_instructions',$auth,['site_id'=>1])['layers'])===1,'core still works with disabled plugin');
}
IntegrationRegistry::reset();
$main=['id'=>'main','enabled'=>true,'allow_drafts'=>true,'revision'=>1];$mc=$c;$mc['id']='main';$mc['resource']='main';$ma=['resource'=>$main,'client'=>$mc,'grant'=>array_merge($g,['resource'=>'main','client'=>'main'])];
$service->saveForPanel(0,['body'=>'MAIN ONLY','enabled'=>1],7);ok($tools->call('get_site_instructions',$ma,['site_id'=>0])['layers'][0]['body']==='MAIN ONLY','main site zero supported');rejects(fn()=>$tools->call('get_site_instructions',$ma,['site_id'=>1]),'main cannot read tenant instructions');
$pages=$ma;$pages['client']['scopes']=[Policy::PAGES_READ];$pages['grant']['scopes']=[Policy::PAGES_READ];
ok($tools->call('get_site_instructions',$pages,['site_id'=>0])['layers'][0]['body']==='MAIN ONLY','pages-only site can read its instructions');
$revoked=$pages;$revoked['grant']['active']=false;rejects(fn()=>$tools->call('get_site_instructions',$revoked,['site_id'=>0]),'revoked grant cannot read instructions');
// A tenant's native MCP is constrained to its own site, even when site_id is supplied.
$tr=['id'=>'tenant:1','enabled'=>true,'allow_drafts'=>true,'revision'=>1];$tc=$c;$tc['id']='tenant';$tc['resource']='tenant:1';$ta=['resource'=>$tr,'client'=>$tc,'grant'=>array_merge($g,['actor'=>11,'resource'=>'tenant:1','client'=>'tenant'])];
ok($tools->call('get_site_instructions',$ta,['site_id'=>1])['layers'][0]['body']==='SITE ONE','tenant reads own instructions');rejects(fn()=>$tools->call('get_site_instructions',$ta,['site_id'=>3]),'tenant cannot read another site');
echo "PASS: {$n} site/group instruction checks; SQLite in memory.\n";
