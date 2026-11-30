<?php
require dirname(__DIR__).'/mcp/run.php';
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Mcp\Direct\{Store,Authorization,Content,Tools,Policy,ApprovalQueue};
use Screenart\Musedock\Services\Editorial\EditorialService;
$db=editorialFixture();$store=new Store(new PDO('sqlite::memory:'));$content=new Content($db);$oauth=new Authorization($store);$tools=new Tools($store,$content);
resource($store,'tenant:1','https://a.example/mcp');$resource=$store->resource('tenant:1');$resource['allow_publishing']=true;$resource['allow_mcp_approval']=true;$store->putResource($resource);
$scopes=[Policy::READ,Policy::PAGES_READ,Policy::PAGES_EDIT,Policy::PAGES_PUBLISH,Policy::COLLECTIONS_READ,Policy::COLLECTIONS_EDIT,Policy::COLLECTIONS_PUBLISH,Policy::APPROVE];
[$auth]=connection($oauth,'tenant:1',$scopes,[],[],11);
$before=$db->query('SELECT count(*) FROM editorial_collections')->fetchColumn();
$draft=$tools->call('create_collection',$auth,['title'=>'Systems','slug'=>'systems','idempotency_key'=>'collection-system','apply'=>false]);
check($draft['status']==='plan'&&$db->query('SELECT count(*) FROM editorial_collections')->fetchColumn()===$before,'plan does not mutate');
$req=$tools->call('create_collection',$auth,['title'=>'Systems','slug'=>'systems','idempotency_key'=>'collection-system','apply'=>true]);
check($req['status']==='pending_approval','explicit approval default');
$repeat=$tools->call('create_collection',$auth,['title'=>'Systems','slug'=>'systems','idempotency_key'=>'collection-system','apply'=>true]);check($repeat['request_id']===$req['request_id'],'duplicate request deduplicated');
denied(fn()=>$tools->call('create_collection',$auth,['title'=>'Other','slug'=>'other','idempotency_key'=>'collection-system','apply'=>true]),'idempotency key cannot change payload');
$tools->decide('tenant:1',$req['request_id'],11,true,true);check($db->query('SELECT count(*) FROM editorial_collections')->fetchColumn()==0,'queued creation not synchronous');
check((new ApprovalQueue($store,$content))->run()===1,'editorial queue executes');$status=$tools->call('get_request_status',$auth,['request_id'=>$req['request_id']]);check($status['status']==='completed','status consistent');$cid=$status['result']['id'];
$details=$tools->call('get_collection',$auth,['id'=>$cid]);check($details['collection']['slug']==='systems'&&$details['next_position']===1,'collection details and next position');
$service=new EditorialService($db);$collection=$service->get('collection',1,$cid);
$add=$tools->call('add_collection_chapter',$auth,['id'=>$cid,'expected_revision'=>$collection['revision'],'post_id'=>4,'idempotency_key'=>'add-chapter-four','apply'=>true]);$tools->decide('tenant:1',$add['request_id'],11,true,true);(new ApprovalQueue($store,$content))->run();
check(count($service->chapters(1,$cid))===1,'MCP associates existing article');
$collection=$service->get('collection',1,$cid);$publish=$tools->call('publish_collection',$auth,['id'=>$cid,'expected_revision'=>$collection['revision'],'idempotency_key'=>'publish-systems','apply'=>true]);$tools->decide('tenant:1',$publish['request_id'],11,true);check($service->publicCollection(1,'systems')!==null,'MCP publication');
[$limited]=connection($oauth,'tenant:1',[Policy::READ,Policy::COLLECTIONS_READ],[],[],11);
denied(fn()=>$tools->call('update_collection',$limited,['id'=>$cid,'expected_revision'=>'3','summary'=>'x','idempotency_key'=>'forbidden-edit','apply'=>true]),'read-only cannot edit');
denied(fn()=>$tools->call('list_collections',$auth,['site_id'=>3]),'tenant cannot select another site');
denied(fn()=>$tools->call('add_collection_chapter',$auth,['id'=>$cid,'expected_revision'=>$service->get('collection',1,$cid)['revision'],'post_id'=>3,'idempotency_key'=>'cross-site-chapter','apply'=>true]),'foreign post blocked at MCP');
[$writer]=connection($oauth,'tenant:1',[Policy::READ,Policy::COLLECTIONS_READ,Policy::COLLECTIONS_EDIT],[],[],11);
denied(fn()=>$tools->call('update_collection',$writer,['id'=>$cid,'expected_revision'=>$service->get('collection',1,$cid)['revision'],'summary'=>'Live update','idempotency_key'=>'writer-live-edit','apply'=>true]),'editing live collection requires publication scope');
$old=$service->get('collection',1,$cid);$pending=$tools->call('update_collection',$auth,['id'=>$cid,'expected_revision'=>$old['revision'],'summary'=>'Approved old','idempotency_key'=>'stale-review','apply'=>true]);
$service->execute($service->plan('collection','update',1,['id'=>$cid,'expected_revision'=>$old['revision'],'summary'=>'Panel changed']),11,'panel-changed');
denied(fn()=>$tools->decide('tenant:1',$pending['request_id'],11,true),'stale approval rejected');
// Auto approval is independent from article/image flags and opt-in.
$c=$store->client($auth['client']['id']);$c['auto_approve_editorial']=true;$store->putClient($c);$auth['client']=$c;
check(!Tools::autoApprove('create_collection',['auto_approve_posts'=>true]),'article opt-in does not grant editorial auto approval');
$req=$tools->call('create_page',$auth,['title'=>'Learning','slug'=>'learning','content'=>'<p>Page</p>','idempotency_key'=>'page-learning','apply'=>true]);check($req['status']==='queued','editorial opt-in queues page');(new ApprovalQueue($store,$content))->run();
$status=$tools->call('get_request_status',$auth,['request_id'=>$req['request_id']]);check($status['status']==='completed','page queue completed');$pid=$status['result']['id'];check(count($tools->call('get_page_revisions',$auth,['id'=>$pid])['revisions'])===1,'page history via MCP');
// Simulate an interruption after CMS commit but before durable queue checkpoint.
$store->run("UPDATE requests SET status='failed' WHERE id=?",[$req['request_id']]);$store->run("UPDATE approval_jobs SET status='failed' WHERE request_id=?",[$req['request_id']]);
$resume=$tools->call('resume_editorial_request',$auth,['request_id'=>$req['request_id'],'apply'=>true]);check($resume['status']==='queued','failed editorial request resumes explicitly');(new ApprovalQueue($store,$content))->run();
$status=$tools->call('get_request_status',$auth,['request_id'=>$req['request_id']]);check($status['status']==='completed'&&!empty($status['result']['recovered']),'receipt recovers committed creation');check($db->query("SELECT count(*) FROM pages WHERE slug='learning'")->fetchColumn()==1,'resume does not duplicate page');
[$other]=connection($oauth,'tenant:1',$scopes,[],[],11);denied(fn()=>$tools->call('resume_editorial_request',$other,['request_id'=>$req['request_id'],'apply'=>true]),'other client cannot resume request');
// Failure before the CMS commit is retried only after explicit resume/approval.
$db->exec("CREATE TRIGGER editorial_test_failure BEFORE INSERT ON editorial_events BEGIN SELECT RAISE(ABORT,'test storage failure'); END");
$failed=$tools->call('create_page',$auth,['title'=>'Recoverable page','slug'=>'recoverable-page','idempotency_key'=>'page-storage-failure','apply'=>true]);(new ApprovalQueue($store,$content))->run();
check($db->query("SELECT count(*) FROM pages WHERE slug='recoverable-page'")->fetchColumn()==0,'failed CMS transaction rolls back page');
$db->exec('DROP TRIGGER editorial_test_failure');
$tools->call('resume_editorial_request',$auth,['request_id'=>$failed['request_id'],'apply'=>true]);(new ApprovalQueue($store,$content))->run();
check($db->query("SELECT count(*) FROM pages WHERE slug='recoverable-page'")->fetchColumn()==1,'resume after rollback creates exactly one page');
$archArgs=['id'=>$cid,'expected_revision'=>$service->get('collection',1,$cid)['revision'],'status'=>'trash','idempotency_key'=>'archive-via-update','apply'=>true];
denied(fn()=>$tools->call('update_collection',$auth,$archArgs),'editing scope cannot bypass archive permission');
// Delayed queue cannot execute after scopes are removed.
$row=$service->get('collection',1,$cid);$req=$tools->call('unpublish_collection',$auth,['id'=>$cid,'expected_revision'=>$row['revision'],'idempotency_key'=>'revoked-unpublish','apply'=>true]);
$oauth->reviseClient('tenant:1',$c['id'],[Policy::READ],false);(new ApprovalQueue($store,$content))->run();check($service->get('collection',1,$cid)['status']==='published','revoked queued mutation blocked');
check($store->one('SELECT count(*) AS n FROM events')['n']>10,'MCP events audited');
echo "Editorial MCP and prior suite: $count checks passed.\n";
