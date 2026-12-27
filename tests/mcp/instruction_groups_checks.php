<?php
putenv('MCP_TEST_PG_DSN');putenv('MCP_TEST_MYSQL_DSN');require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\IntegrationRegistry;
use Screenart\Musedock\Services\Mcp\Direct\{SiteInstructions,Store,Content,Tools,Policy};
$db=fixture();$n=0;
function ok(bool $yes,string $message):void{global $n;if(!$yes)throw new RuntimeException('FAIL: '.$message);$n++;}
function rejects(callable $fn,string $message):void{try{$fn();}catch(RuntimeException $e){ok(true,$message);return;}ok(false,$message);}
$installed=dirname(APP_ROOT).'/private-plugins/superadmin/cross-publisher';$base=getenv('INSTRUCTION_GROUP_TEST_PATH')?:$installed;
if(!is_file($base.'/Services/InstructionGroups.php')){echo "SKIP: private instruction-groups plugin absent.\n";exit;}
require $installed.'/migrations/2026_12_12_mcp_instructions.php';(new CrossPublisherMcpInstructions())->up($db);
$db->exec("ALTER TABLE domain_groups ADD COLUMN description TEXT;INSERT INTO domain_groups(id,name,description)VALUES(30,'Empty legacy style','Private description')");
$db->prepare('INSERT INTO cross_publish_group_instructions(group_id,enabled,body)VALUES(?,?,?)')->execute([10,1,"Legacy style\nLiteral «quote» 日本語"]);
$db->prepare('INSERT INTO cross_publish_group_instructions(group_id,enabled,body)VALUES(?,?,?)')->execute([20,1,'']);
$db->prepare('INSERT INTO cross_publish_group_instructions(group_id,enabled,body)VALUES(?,?,?)')->execute([30,0,'Disabled empty-member style']);
$db->exec("INSERT INTO cross_publish_instruction_drafts(name,locale,body)VALUES('English draft','en','Faithful English text')");
$publication=$db->query('SELECT id,group_id FROM tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);$groups=$db->query('SELECT * FROM domain_groups ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
require $base.'/migrations/2026_12_12_instruction_groups.php';require $base.'/Services/InstructionGroups.php';require $base.'/Services/McpInstructions.php';
$m=new CrossPublisherInstructionGroups();$m->up($db);$m->up($db);$service=new CrossPublisherAdmin\Services\InstructionGroups($db);
ok(count($service->all())===2,'migration repeated does not duplicate or import empty text');
$import=$db->query('SELECT legacy_group_id,group_id FROM cross_publish_instruction_group_imports')->fetchAll(PDO::FETCH_KEY_PAIR);$a=(int)$import[10];$empty=(int)$import[30];
ok($service->one($a)['body']==="Legacy style\nLiteral «quote» 日本語"&&(int)$service->one($a)['enabled']===1,'migration preserves full Unicode text and switch');
ok((int)$service->one($empty)['enabled']===0&&(int)$db->query('SELECT COUNT(*) FROM cross_publish_instruction_group_sites WHERE group_id='.$empty)->fetchColumn()===0,'disabled zero-member group preserved');
ok($db->query('SELECT id,group_id FROM tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$publication&&$db->query('SELECT * FROM domain_groups ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$groups,'migration leaves publication groups and memberships unchanged');
ok((int)$db->query('SELECT COUNT(*) FROM cross_publish_instruction_group_sites WHERE group_id='.$a)->fetchColumn()===2,'migration copies legacy membership');
ok((int)$db->query('SELECT COUNT(*) FROM cross_publish_group_instructions')->fetchColumn()===3,'legacy rows retained');
$technology=$service->save(0,['name'=>'Technology','body'=>'Technology rules','enabled'=>1],7);
rejects(fn()=>$service->save($technology,['name'=>'Technology','body'=>'Technology rules','enabled'=>1,'sites'=>[1]],7),'move requires explicit confirmation');
$service->save($technology,['name'=>'Technology','body'=>'Technology rules','enabled'=>1,'sites'=>[1],'moves'=>[1=>$a]],7);
ok($db->query('SELECT id,group_id FROM tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$publication,'instruction move does not change publishing membership');
ok((int)$db->query('SELECT group_id FROM cross_publish_instruction_group_sites WHERE site_id=1')->fetchColumn()===$technology,'site belongs to chosen instruction group');
rejects(fn()=>$db->prepare('INSERT INTO cross_publish_instruction_group_sites(group_id,site_id)VALUES(?,1)')->execute([$a]),'unique site constraint prevents two instruction groups');
$db->exec("UPDATE tenants SET status='inactive' WHERE id=2");
$service->save($a,['name'=>'Legacy style','body'=>"Legacy style\nLiteral «quote» 日本語",'enabled'=>1,'sites'=>[2]],7);
ok((int)$db->query('SELECT group_id FROM cross_publish_instruction_group_sites WHERE site_id=2')->fetchColumn()===$a,'editing retains an inactive site membership');
$db->exec("UPDATE tenants SET status='active' WHERE id=2");
require APP_ROOT.'/database/migrations/2026_12_12_220000_add_mcp_site_instructions.php';(new AddMcpSiteInstructions_2026_12_12_220000())->up();$own=new SiteInstructions($db);$own->saveForPanel(1,['body'=>'Site rule','enabled'=>1],11);$own->saveForPanel(3,['body'=>'Own rules only','enabled'=>1],7);
CrossPublisherAdmin\Services\McpInstructions::register();$layers=$own->layers(1);
ok(array_column($layers,'body')===['Technology rules','Site rule'],'publication A plus instruction Technology returns Technology then site');ok(str_contains($layers[0]['source'],'Technology'),'layer source identifies instruction-group name');
ok(array_column($own->layers(3),'body')===['Own rules only'],'site without instruction group gets only own layer');
$store=new Store(new PDO('sqlite::memory:'));$content=new Content($db);$tools=new Tools($store,$content);
$r=['id'=>'plugin:cross-publisher','enabled'=>true,'allow_drafts'=>true,'owned_sites'=>[1,2],'revision'=>1];$c=['id'=>'test','resource'=>$r['id'],'enabled'=>true,'revision'=>1,'sites'=>[1,2],'groups'=>[10],'scopes'=>[Policy::READ]];$g=['resource'=>$r['id'],'client'=>$c['id'],'active'=>true,'revision'=>1,'resource_revision'=>1,'actor'=>7,'scopes'=>[Policy::READ]];$auth=['resource'=>$r,'client'=>$c,'grant'=>$g];
ok($tools->call('get_site_instructions',$auth,['site_id'=>1])['layers'][0]['body']==='Technology rules','existing MCP tool contract remains valid');rejects(fn()=>$tools->call('get_site_instructions',$auth,['site_id'=>3]),'foreign site instructions remain inaccessible');
$copy=$service->duplicate($technology,7);ok(!(int)$service->one($copy)['enabled']&&(int)$db->query('SELECT COUNT(*) FROM cross_publish_instruction_group_sites WHERE group_id='.$copy)->fetchColumn()===0,'duplicate starts off without moving members');
$draft=$service->fromDraft(1,7);ok($service->one($draft)['body']==='Faithful English text'&&!(int)$service->one($draft)['enabled'],'draft becomes disabled unassigned group');ok(count($service->drafts())===1,'draft text retained after conversion');
$service->toggle($technology,7);ok(array_column($own->layers(1),'body')===['Site rule'],'disabled instruction group adds no layer');
$service->delete($technology);ok(!$db->query('SELECT group_id FROM cross_publish_instruction_group_sites WHERE site_id=1')->fetchColumn(),'deleting group leaves sites without instruction group');
$service->delete($empty);$m->up($db);ok($service->one($empty)===null,'deleted imported group is not resurrected by later migrations');
ok($db->query('SELECT id,group_id FROM tenants ORDER BY id')->fetchAll(PDO::FETCH_ASSOC)===$publication,'all style actions preserve publication membership');
// Pantalla por sitio: guía común + texto propio.
$guide=$service->save(0,['name'=>'Guide','body'=>'Guide rules','enabled'=>1],7);
$service->assign(1,$guide,0);ok(array_column($own->layers(1),'body')===['Guide rules','Site rule'],'assigning a guide adds it before the site text');
rejects(fn()=>$service->assign(1,0,0),'stale assignment screen cannot overwrite a newer one');rejects(fn()=>$service->assign(1,999999,$guide),'unknown guide rejected');rejects(fn()=>$service->assign(999999,$guide,0),'unknown site rejected');
$row=fn(int $id)=>array_values(array_filter($service::overview($service->sites(),$service->all(),$own->states()),fn($s)=>(int)$s['id']===$id))[0];
ok($row(1)['receives']==='both','overview: guide and own text');$own->save(1,['body'=>'Site rule'],7);ok($row(1)['own']==='off'&&$row(1)['receives']==='group','overview: own text written but off');
$service->toggle($guide,7);ok($row(1)['guide']==='off'&&$row(1)['receives']==='none'&&$own->layers(1)===[],'overview matches what AI receives when everything is off');
foreach([1,2,3] as $id){$hit=array_filter($service->sites(),fn($s)=>(int)$s['id']===$id);if(!$hit)continue;$l=array_map(fn($x)=>$x['source']==='site'?'own':'group',$own->layers($id));ok($row($id)['receives']===(count($l)===2?'both':($l[0]??'none')),'overview equals real layers for site '.$id);}
$service->assign(1,0,$guide);ok($row(1)['guide']==='none','guide removed from site');$own->save(1,['body'=>'Site rule','enabled'=>1],7);
$db->exec('UPDATE tenants SET is_client_domain=1 WHERE id=1');rejects(fn()=>$service->assign(1,$guide,0),'client domains cannot be managed from the network');ok(array_column($own->layers(1),'body')===['Site rule'],'client domain keeps its own instructions');$db->exec('UPDATE tenants SET is_client_domain=0 WHERE id=1');
ok(SiteInstructions::managers()[0]['url']==='/musedock/cross-publisher/instruction-groups','extension offers its management screen');
IntegrationRegistry::reset();ok(array_column($own->layers(1),'body')===['Site rule'],'core works without Cross Publisher');ok(SiteInstructions::managers()===[],'no extension screen without Cross Publisher');
echo "PASS: {$n} instruction-group checks; SQLite in memory.\n";
