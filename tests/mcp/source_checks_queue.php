<?php
putenv('MCP_TEST_PG_DSN');putenv('MCP_TEST_MYSQL_DSN');require __DIR__.'/bootstrap.php';$db=fixture();
$base=dirname(APP_ROOT).'/private-plugins/superadmin/cross-publisher';
if(!is_file($base.'/Services/CrossPublishService.php')){echo "SKIP: private plugin absent; core tests remain available.\n";exit;}
spl_autoload_register(function($class)use($base){$prefix='CrossPublisherAdmin\\';if(str_starts_with($class,$prefix)){$file=$base.'/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';if(is_file($file))require $file;}});
use Screenart\Musedock\Services\PostSources;
$db->exec("CREATE TABLE cross_publish_global_settings(id INTEGER PRIMARY KEY,include_categories INTEGER,include_tags INTEGER,include_featured_image INTEGER,add_source_credit INTEGER);INSERT INTO cross_publish_global_settings VALUES(1,0,0,0,0);
CREATE TABLE cross_publish_logs(id INTEGER PRIMARY KEY AUTOINCREMENT,queue_id INTEGER,source_tenant_id INTEGER,source_post_id INTEGER,target_tenant_id INTEGER,target_post_id INTEGER,action TEXT,status TEXT,tokens_used INTEGER,ai_cost REAL,error_message TEXT,metadata TEXT,created_by INTEGER)");
foreach(['processed_at TEXT','attempts INTEGER','result_post_id INTEGER','tokens_used INTEGER','error_message TEXT'] as $column)$db->exec('ALTER TABLE cross_publish_queue ADD COLUMN '.$column);
$db->exec('ALTER TABLE cross_publish_relations ADD COLUMN last_synced_at TEXT');
$service=new CrossPublisherAdmin\Services\CrossPublishService();$n=0;
function ok(bool $yes,string $message):void{global $n;if(!$yes)throw new RuntimeException('FAIL: '.$message);$n++;}
$process=function(int $source,bool $copy=true)use($db,$service){$db->prepare("INSERT INTO cross_publish_queue(source_post_id,source_tenant_id,target_tenant_id,target_status,status)VALUES(?,1,2,'draft','pending')")->execute([$source]);$id=(int)$db->lastInsertId();return $service->processQueueItem((object)['id'=>$id,'source_post_id'=>$source,'source_tenant_id'=>1,'target_tenant_id'=>2,'target_status'=>'draft','attempts'=>0,'translate'=>false,'adapt'=>false,'copy_sources'=>(int)$copy,'created_by'=>7]);};
PostSources::save(2,'Private panel source',11,'panel',$db,true);$copied=$process(2);
ok($copied['success'],'panel queue copies article successfully: '.($copied['error']??''));$row=PostSources::find((int)$copied['target_post_id'],$db);ok($row&&$row['pending_checks']&&str_contains($row['notes'],'Private panel source')&&$row['updated_via']==='panel','panel queue copies sources and pending flag');
$source=function(string $slug)use($db){$db->prepare("INSERT INTO blog_posts(tenant_id,title,slug,content,status,updated_at)VALUES(1,?,?,'Text','draft','2026-01-01')")->execute([$slug,$slug]);return (int)$db->lastInsertId();};
$id=$source('queue-opt-out');PostSources::save($id,'Private opt out',11,'panel',$db,true);$copied=$process($id,false);ok($copied['success']&&PostSources::find((int)$copied['target_post_id'],$db)===null,'panel queue supports copy_sources=false');
$id=$source('queue-no-sheet');$copied=$process($id);ok($copied['success']&&PostSources::find((int)$copied['target_post_id'],$db)===null,'panel queue without source sheet creates none');
$id=$source('queue-long-sheet');PostSources::save($id,str_repeat('x',PostSources::MAX),11,'panel',$db,true);$copied=$process($id);
ok($copied['success'],'full-length valid source notes can be copied');$long=PostSources::find((int)$copied['target_post_id'],$db);ok(str_ends_with($long['notes'],str_repeat('x',PostSources::MAX))&&mb_strlen($long['notes'])>PostSources::MAX,'provenance does not truncate source notes');
PostSources::save((int)$copied['target_post_id'],$long['notes'],11,'panel',$db);ok(PostSources::find((int)$copied['target_post_id'],$db)['notes']===$long['notes'],'full copied sheet remains editable');
$id=$source('queue-forced-failure');PostSources::save($id,'FORCE_FAILURE',11,'panel',$db,true);
$db->exec("CREATE TRIGGER fail_copy BEFORE INSERT ON blog_post_sources WHEN NEW.notes LIKE '%FORCE_FAILURE%' BEGIN SELECT RAISE(ABORT,'fixture save failure'); END");
$before=(int)$db->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn();$slugs=(int)$db->query('SELECT COUNT(*) FROM slugs')->fetchColumn();$failed=$process($id);
ok(!$failed['success'],'sheet write failure fails the copy');ok((int)$db->query('SELECT COUNT(*) FROM blog_posts')->fetchColumn()===$before,'failed notes copy rolls back new article');ok((int)$db->query('SELECT COUNT(*) FROM slugs')->fetchColumn()===$slugs,'failed notes copy rolls back new slug');
echo "PASS: {$n} panel queue integration checks; SQLite in memory.\n";
