<?php
putenv('MCP_TEST_PG_DSN');putenv('MCP_TEST_MYSQL_DSN');
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\{PostSources,IntegrationRegistry};
use Screenart\Musedock\Services\Mcp\Direct\{Store,Policy,Content,Tools,SourceNotes};
$db=fixture();$db->exec("ALTER TABLE tenants ADD COLUMN admin_path TEXT DEFAULT 'admin'");
$store=new Store(new PDO('sqlite::memory:'));$content=new Content($db);$tools=new Tools($store,$content);$n=0;
function ok(bool $yes,string $message):void{global $n;if(!$yes)throw new RuntimeException('FAIL: '.$message);$n++;}
function rejects(callable $fn,string $message):void{try{$fn();}catch(RuntimeException $e){ok(true,$message);return;}ok(false,$message);}
require APP_ROOT.'/database/migrations/2026_12_12_230000_add_post_sources_pending_checks.php';$migration=new AddPostSourcesPendingChecks_2026_12_12_230000();$migration->up();$migration->up();
PostSources::save(2,'Panel notes',11,'panel',$db,true);ok(PostSources::find(2,$db)['pending_checks']===true,'panel saves pending flag');
PostSources::save(2,'Updated notes',11,'panel',$db);ok(PostSources::find(2,$db)['pending_checks']===true,'omitted pending preserves true');
PostSources::save(2,'',11,'panel',$db);ok(PostSources::find(2,$db)['pending_checks']===true,'empty pending sheet remains listable');
PostSources::save(2,'',11,'panel',$db,false);ok(PostSources::find(2,$db)===null,'empty verified sheet deleted');
$r=['id'=>'plugin:cross-publisher','enabled'=>true,'allow_drafts'=>true,'owned_sites'=>[1,2],'revision'=>1];$store->putResource($r);
$c=['id'=>'test','resource'=>$r['id'],'enabled'=>true,'revision'=>1,'sites'=>[1,2],'groups'=>[10],'scopes'=>[Policy::READ,Policy::COPY,Policy::UPDATE]];$store->putClient($c);
$g=['resource'=>$r['id'],'client'=>$c['id'],'active'=>true,'revision'=>1,'resource_revision'=>1,'actor'=>7,'scopes'=>$c['scopes']];$auth=['resource'=>$r,'client'=>$c,'grant'=>$g];
$save=function(array $args)use($tools,$auth,$content){$args=['post_id'=>2,'site_id'=>1]+$args;$plan=$tools->call('set_post_sources',$auth,$args)['plan'];return $content->execute($plan,7,$auth,$args);};
$save(['notes'=>'MCP notes','pending_checks'=>true]);ok($tools->call('get_post_sources',$auth,['post_id'=>2,'site_id'=>1])['pending_checks']===true,'MCP saves and reads pending');
$save(['notes'=>'MCP notes revised']);ok(PostSources::find(2,$db)['pending_checks']===true,'MCP omission preserves true');
$save(['pending_checks'=>false]);ok(PostSources::find(2,$db)['notes']==='MCP notes revised'&&!PostSources::find(2,$db)['pending_checks'],'flag-only MCP write preserves notes');
$save(['pending_checks'=>true]);ok(PostSources::find(2,$db)['pending_checks'],'flag-only marking works without plugin');
ok(!in_array('list_pending_checks',array_column($tools->catalog($auth),'name'),true),'no plugin means no network tool');
$base=getenv('CROSS_PUBLISHER_TEST_PATH')?:dirname(APP_ROOT).'/private-plugins/superadmin/cross-publisher';
if(is_file($base.'/Services/SourceChecks.php')){
 require $base.'/Services/SourceChecks.php';require $base.'/migrations/2026_12_12_copy_sources.php';$pm=new CrossPublisherCopySources();$pm->up($db);$pm->up($db);
 CrossPublisherAdmin\Services\SourceChecks::register();
 $copy=function(int $source,bool $sources=true)use($tools,$auth,$content){$args=['site_id'=>2,'post_id'=>$source,'copy_sources'=>$sources];$plan=$tools->call('copy_draft',$auth,$args)['plan'];return $content->execute($plan,7,$auth,$args)['post_id'];};
 $target=$copy(2);$sheet=PostSources::find($target,$db);ok(str_contains($sheet['notes'],'MCP notes revised')&&str_contains($sheet['notes'],'2')&&str_contains($sheet['notes'],'Propio A')&&$sheet['pending_checks'],'copy includes full sheet, pending and provenance');
 PostSources::save(2,'Changed source',11,'panel',$db,false);ok(PostSources::find($target,$db)['notes']===$sheet['notes']&&PostSources::find($target,$db)['pending_checks'],'copied sheet independent');
 $new=function(string $slug)use($db){$db->prepare("INSERT INTO blog_posts(tenant_id,title,slug,content,status,updated_at) VALUES(1,?,?,'Text','draft','2026-01-01')")->execute([$slug,$slug]);return (int)$db->lastInsertId();};
 $s=$new('opt-out');PostSources::save($s,'Do not copy',7,'panel',$db,true);$target2=$copy($s,false);ok(PostSources::find($target2,$db)===null,'copy_sources=false omits sheet');
 $s=$new('no-sheet');$target3=$copy($s);ok(PostSources::find($target3,$db)===null,'missing source sheet creates none');
 $noRead=$auth;$noRead['client']['scopes']=[Policy::COPY];$noRead['grant']['scopes']=[Policy::COPY];$before=(int)$db->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn();
 rejects(fn()=>$tools->call('copy_draft',$noRead,['site_id'=>2,'post_id'=>$s]),'copy denied without source read permission');ok((int)$db->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn()===$before,'denied copy creates nothing');
 $noTarget=$auth;$noTarget['client']['sites']=[1];rejects(fn()=>$tools->call('copy_draft',$noTarget,['site_id'=>2,'post_id'=>$s]),'copy denied outside destination scope');
 PostSources::save(3,'FOREIGN PRIVATE',7,'panel',$db,true);PostSources::save(4,'Published urgent',7,'panel',$db,true);
 $scheduled=$new('scheduled');$db->prepare('UPDATE blog_posts SET published_at=? WHERE id=?')->execute([gmdate('Y-m-d H:i:s',time()+7200),$scheduled]);PostSources::save($scheduled,'Scheduled urgent',7,'mcp',$db,true);
 $list=$tools->call('list_pending_checks',$auth,[]);ok($list['urgent_count']===2&&$list['counts']['published']===1&&$list['counts']['scheduled']===1,'published and scheduled are urgent');
 ok(!in_array(3,array_column($list['items'],'post_id'),true)&&!str_contains(json_encode($list),'FOREIGN PRIVATE'),'foreign network and note text never exposed');
 ok($list['items'][0]['urgent']&&$list['items'][1]['urgent'],'urgent articles sorted first');
 $drafts=$tools->call('list_pending_checks',$auth,['status'=>'draft']);ok($drafts['urgent_count']===0&&$drafts['total']===$drafts['counts']['draft'],'draft count filter');
 rejects(fn()=>$tools->call('list_pending_checks',$auth,['site_id'=>3]),'foreign site filter denied');rejects(fn()=>$tools->call('list_pending_checks',$auth,['group_id'=>20]),'foreign group filter denied');
 $site1=$tools->call('list_pending_checks',$auth,['site_id'=>1,'group_id'=>10,'limit'=>1]);ok(count($site1['items'])===1&&$site1['total']>1,'totals independent of pagination');
 ok(str_contains($site1['items'][0]['edit_url'],'https://a.example/admin/blog/posts/'),'link opens correct site editor');
 $main=$auth;$main['resource']['id']='main';ok(!in_array('list_pending_checks',array_column($tools->catalog($main),'name'),true),'network tool not exposed by native CMS');
 $db->exec("UPDATE superadmin_plugins SET is_active=0 WHERE slug='cross-publisher'");ok(!in_array('list_pending_checks',array_column($tools->catalog($auth),'name'),true),'disabled plugin hides paid tool');
}
IntegrationRegistry::reset();PostSources::save(2,'Core still works',11,'panel',$db,true);ok(PostSources::find(2,$db)['pending_checks'],'core remains independent');
echo "PASS: {$n} source-check checks; SQLite in memory.\n";
