<?php
use Screenart\Musedock\Services\Mcp\Direct\Policy;
// Uses the existing isolated CMS/OAuth fixtures from run.php.
$content->db->exec("CREATE TABLE news_aggregator_sources(id INTEGER PRIMARY KEY,tenant_id INTEGER,name TEXT,source_type TEXT,url TEXT,api_key TEXT,enabled INTEGER);
CREATE TABLE news_aggregator_source_feeds(id INTEGER PRIMARY KEY,source_id INTEGER,name TEXT,url TEXT,enabled INTEGER,last_fetch_at TEXT,last_fetch_count INTEGER,fetch_error TEXT);
CREATE TABLE news_aggregator_clusters(id INTEGER PRIMARY KEY,tenant_id INTEGER,title TEXT,source_count INTEGER,status TEXT,source_id INTEGER,created_at TEXT,updated_at TEXT);
CREATE TABLE news_aggregator_settings(tenant_id INTEGER,rewrite_prompt TEXT,output_language TEXT,generate_translations INTEGER,translation_instructions TEXT);
INSERT INTO news_aggregator_settings VALUES(1,'Enfoque propio','es',0,'{}');
ALTER TABLE news_aggregator_items ADD COLUMN source_context TEXT;
ALTER TABLE news_aggregator_items ADD COLUMN cluster_id INTEGER;
ALTER TABLE news_aggregator_items ADD COLUMN research_context TEXT;
UPDATE news_aggregator_items SET source_id=1,cluster_id=1,research_context='[{\"url\":\"https://source.example/reference\",\"content\":\"Contexto\"}]' WHERE id=1;
UPDATE news_aggregator_items SET source_id=2,cluster_id=2 WHERE id=2;
INSERT INTO news_aggregator_sources VALUES(1,1,'Source','rss','https://source.example/feed','PRIVATE-API-SECRET',1),(2,3,'Private source','rss','https://private.example/feed','OTHER-SECRET',1);
INSERT INTO news_aggregator_source_feeds VALUES(1,1,'Feed','https://source.example/feed',1,NULL,1,NULL),(2,2,'Private','https://private.example/feed',1,NULL,1,NULL);
INSERT INTO news_aggregator_clusters VALUES(1,1,'Event',2,'ready',1,NULL,NULL),(2,3,'Private event',2,'ready',2,NULL,NULL);");
foreach (\Screenart\Musedock\Services\Mcp\Direct\NewsReader::TOOLS as $tool) {
 check(in_array($tool,array_column($tools->catalog($news),'name'),true),'news tool exposed to authorized aggregator');
 check(!in_array($tool,array_column($tools->catalog($full),'name'),true),'news tool hidden from cross publisher');
}
$item=$tools->call('get_news_item',$news,['site_id'=>1,'item_id'=>1]);
check($item['original_content']==='Texto sin IA'&&$item['source']['feeds'][0]['name']==='Feed','full item and its source feeds returned');
check(!str_contains(json_encode($item),'PRIVATE-API-SECRET'),'source API credentials never exposed');
$analysis=$tools->call('get_news_analysis',$news,['site_id'=>1,'item_id'=>1]);
check($analysis['new_ai_call']===false&&$analysis['analysis']['research_context'][0]['content']==='Contexto','existing analysis retrieved without paid calls');
$cluster=$tools->call('get_news_cluster',$news,['site_id'=>1,'cluster_id'=>1]);
check(count($cluster['items'])===1&&$cluster['items'][0]['id']===1,'cluster details retain tenant scope');
foreach (['get_news_item'=>'item_id','get_news_source'=>'source_id','get_news_cluster'=>'cluster_id'] as $tool=>$key) denied(fn()=>$tools->call($tool,$news,['site_id'=>1,$key=>2]),'foreign news object denied');
check(count($tools->call('list_news_sources',$news,['site_id'=>1]))===1,'sources listing scoped');
check(count($tools->call('list_news_clusters',$news,['site_id'=>1]))===1,'clusters listing scoped');

// A tenant plugin resource is an independent audience with a fixed site, without groups.
$content->db->exec('UPDATE tenants SET group_id=NULL WHERE id=1');
$rid=Policy::tenantNews(1);resource($store,$rid,'https://a.example/mcp/news-aggregator');
[$tenantNews]=connection($oauth,$rid,[Policy::READ,Policy::IMPORT],[],[],11);
check($content->sites($tenantNews['resource'],$tenantNews['client'])===[1],'tenant news fixed site without editorial group');
check(count($tools->call('list_news_items',$tenantNews,['status'=>'pending','source_id'=>1]))===1,'news list supports state and source filters');
denied(fn()=>$tools->call('get_news_item',$tenantNews,['item_id'=>2]),'tenant news rejects another tenant item');
denied(fn()=>$tools->call('fetch_news_now',$tenantNews,['source_id'=>2]),'tenant news rejects another tenant source');
denied(fn()=>$tools->call('set_news_item_status',$tenantNews,['item_id'=>2,'status'=>'used']),'tenant news rejects foreign status change');
denied(fn()=>$tools->call('list_news_items',$tenantNews,['site_id'=>3]),'tenant news cannot spoof site');
$change=$tools->call('set_news_item_status',$tenantNews,['item_id'=>1,'status'=>'rejected','note'=>'Idea descartada','apply'=>true]);
check($content->db->query('SELECT status FROM news_aggregator_items WHERE id=1')->fetchColumn()==='pending','news mutation waits for approval');
$tools->decide($rid,$change['request_id'],11,true);
check($content->db->query('SELECT status FROM news_aggregator_items WHERE id=1')->fetchColumn()==='rejected','approved news status applied');
$link=$tools->call('link_news_item_to_post',$tenantNews,['item_id'=>1,'post_id'=>2,'apply'=>true]);
$tools->decide($rid,$link['request_id'],11,true);
check($content->db->query('SELECT status FROM news_aggregator_items WHERE id=1')->fetchColumn()==='used','linked idea marked used');
check((int)$content->db->query('SELECT created_post_id FROM news_aggregator_items WHERE id=1')->fetchColumn()===2,'own post linked');
check($tools->call('list_news_items',$tenantNews,['status'=>'used'])[0]['has_linked_article']==1,'linked idea visible in list');
$content->db->exec("UPDATE tenant_plugins SET active=0 WHERE tenant_id=1 AND slug='news-aggregator'");
check(!\Screenart\Musedock\Services\Mcp\Direct\Endpoint::installed($rid),'tenant plugin connection disabled with plugin');
denied(fn()=>$tools->call('get_news_item',$tenantNews,['item_id'=>1]),'existing tenant key stops after plugin deactivation');
$content->db->exec("UPDATE tenant_plugins SET active=1 WHERE tenant_id=1 AND slug='news-aggregator'");

[$readNews]=connection($oauth,$rid,[Policy::READ],[],[],11);
check(!in_array('set_news_item_status',array_column($tools->catalog($readNews),'name'),true),'news mutations require IMPORT scope');

// ── Marcar avisos: casilla propia, lote link_news_items_to_posts, news_item_ids, caducidad, cola y auditoría ──
use Screenart\Musedock\Services\Mcp\Direct\{Tools,ApprovalQueue,NewsActions};
$db=$content->db;
$db->exec("INSERT INTO news_aggregator_items(id,tenant_id,original_title,original_content,original_url,status,created_post_id) VALUES
 (20,1,'A','a','https://s.example/20','pending',NULL),(21,1,'B','b','https://s.example/21','pending',NULL),(22,1,'C','c','https://s.example/22','pending',NULL),
 (23,1,'D','d','https://s.example/23','pending',NULL),(24,1,'E','e','https://s.example/24','pending',NULL),(25,1,'F','f','https://s.example/25','pending',NULL),
 (26,3,'Ajeno','x','https://s.example/26','pending',NULL),(27,1,'Ya enlazado','y','https://s.example/27','used',4)");
$state=fn(int $id)=>$db->query("SELECT status||'|'||COALESCE(created_post_id,'') FROM news_aggregator_items WHERE id={$id}")->fetchColumn();
$eventCount=fn(string $a)=>(int)$store->one('SELECT COUNT(*) AS n FROM events WHERE action=?',[$a])['n'];
[$writer]=connection($oauth,$rid,[Policy::READ,Policy::IMPORT,Policy::CREATE,Policy::UPDATE],[],[],11);

// 1) autoApprove: casilla propia y solo para las herramientas de marcar avisos
foreach (NewsActions::MARKS as $t) {
    check(Tools::autoApprove($t,['auto_approve_news_marks'=>true]),"auto_approve_news_marks cubre $t");
    check(!Tools::autoApprove($t,['auto_approve_posts'=>true,'auto_approve_review'=>true,'auto_approve_uploads'=>true,'auto_approve_editorial'=>true]),"otras casillas no aprueban $t");
}
foreach (['extract_news_context','research_news_item','fetch_news_now','publish_post'] as $t) check(!Tools::autoApprove($t,['auto_approve_news_marks'=>true]),"la casilla de avisos no aprueba $t");

// 2) el lote existe, valida su forma y respeta el tope de 50
check(in_array('link_news_items_to_posts',array_column($tools->catalog($tenantNews),'name'),true),'lote visible con permiso IMPORT');
check(!in_array('link_news_items_to_posts',array_column($tools->catalog($readNews),'name'),true),'lote oculto sin permiso IMPORT');
denied(fn()=>$tools->call('link_news_items_to_posts',$tenantNews,['links'=>array_map(fn($i)=>['item_id'=>$i,'post_id'=>2],range(1,51))]),'lote de más de 50 rechazado');
denied(fn()=>$tools->call('link_news_items_to_posts',$tenantNews,['links'=>[['item_id'=>20]]]),'elemento sin post_id rechazado');
denied(fn()=>$tools->call('link_news_items_to_posts',$tenantNews,['links'=>[['item_id'=>20,'post_id'=>2,'x'=>1]]]),'elemento con claves extra rechazado');
denied(fn()=>$tools->call('link_news_items_to_posts',$tenantNews,[]),'lote vacío rechazado');
denied(fn()=>$tools->call('link_news_items_to_posts',$tenantNews,['links'=>[['item_id'=>20,'post_id'=>2]],'reject'=>[['item_id'=>20]]]),'aviso repetido en el lote rechazado');

$baseLinked=$eventCount('news_item.linked'); $baseStatus=$eventCount('news_item.status_changed');
// 3) casilla DESACTIVADA: una sola solicitud para todo el lote, caduca a las 24 h y no cambia nada hasta aprobarla
$batch=['links'=>[['item_id'=>20,'post_id'=>2],['item_id'=>21,'post_id'=>2],['item_id'=>22,'post_id'=>4],['item_id'=>26,'post_id'=>2],['item_id'=>27,'post_id'=>2]],'reject'=>[['item_id'=>23,'note'=>'Repetida']]];
$plan=$tools->call('link_news_items_to_posts',$tenantNews,$batch);
check($plan['status']==='plan'&&count($plan['plan']['news_preview'])===6,'el plan lista cada aviso');
$byId=array_column($plan['plan']['news_preview'],null,'item_id');
check($byId[20]['result']==='ok'&&$byId[20]['current_status']==='pending'&&$byId[20]['new_status']==='used','plan: estado actual y nuevo');
check($byId[26]['result']==='error','plan: aviso de otro medio es error');
check($byId[27]['result']==='error'&&str_contains($byId[27]['reason'],'otro artículo'),'plan: aviso ya enlazado a otro post es error con motivo');
check($plan['plan']['summary']['ok']===4&&$plan['plan']['summary']['error']===2,'plan: resumen');
$req=$tools->call('link_news_items_to_posts',$tenantNews,$batch+['apply'=>true]);
check($req['status']==='pending_approval'&&$req['expires_in']===86400,'lote pendiente de aprobación, caduca a las 24 h');
check($state(20)==='pending|','sin casilla el lote no cambia nada antes de aprobar');
$exp=(int)$store->one('SELECT expires FROM requests WHERE id=?',[$req['request_id']])['expires'];
check($exp>time()+86000&&$exp<=time()+86401,'caducidad guardada: 24 h');
$res=$tools->decide($rid,$req['request_id'],11,true);
check($res['ok']===4&&$res['error']===2&&$res['ya_estaba']===0&&$res['total']===6,'una sola aprobación aplica el lote: 4 ok, 2 error');
check($state(20)==='used|2'&&$state(21)==='used|2'&&$state(22)==='used|4'&&$state(23)==='rejected|','avisos válidos aplicados aunque otros fallen');
check($state(26)==='pending|'&&$state(27)==='used|4','los avisos con error no se tocan');
check($db->query('SELECT editorial_note FROM news_aggregator_items WHERE id=23')->fetchColumn()==='Repetida','nota del descarte guardada');
$resById=array_column($res['results'],null,'item_id');
check($resById[26]['result']==='error'&&!empty($resById[26]['reason']),'resultado por aviso con motivo');

// 4) auditoría: un evento por aviso, con cliente, actor, item, post y solicitud
check($eventCount('news_item.linked')===$baseLinked+3,'un evento news_item.linked por aviso enlazado');
check($eventCount('news_item.status_changed')===$baseStatus+1,'un evento news_item.status_changed por aviso descartado');
$ev=$store->one("SELECT actor,detail FROM events WHERE action='news_item.linked' AND detail LIKE '%\"item_id\":20,%' ORDER BY id LIMIT 1");
$d=json_decode($ev['detail'],true);
check((int)$ev['actor']===11&&$d['item_id']===20&&$d['post_id']===2&&$d['request']===$req['request_id']&&!empty($d['client']),'evento con actor, item, post, cliente y solicitud');

// 5) idempotente: repetir el mismo lote no cambia nada ni da error
$again=$tools->call('link_news_items_to_posts',$tenantNews,$batch);
check($again['plan']['summary']['ya_estaba']===4&&$again['plan']['summary']['ok']===0,'repetir el lote: todo ya_estaba');
$req2=$tools->call('link_news_items_to_posts',$tenantNews,$batch+['apply'=>true]);
$res2=$tools->decide($rid,$req2['request_id'],11,true);
check($res2['ya_estaba']===4&&$res2['ok']===0&&$eventCount('news_item.linked')===$baseLinked+3,'repetir el lote no cambia nada ni genera eventos');

// 6) deshacer: pending sobre un aviso used limpia también created_post_id
$undo=$tools->call('set_news_item_status',$tenantNews,['item_id'=>20,'status'=>'pending','apply'=>true]);
$tools->decide($rid,$undo['request_id'],11,true);
check($state(20)==='pending|','pending deja el aviso sin artículo enlazado');
check($state(21)==='used|2','deshacer un aviso no toca los demás');
check(str_contains(NewsActions::description('set_news_item_status'),'pending')&&str_contains(NewsActions::description('set_news_item_status'),'created_post_id'),'la descripción explica cómo deshacer');

// 7) casilla ACTIVADA: el cambio es inmediato (solo hace falta pasar la cola), también para el lote
$auto=$tenantNews; $auto['client']['auto_approve_news_marks']=true;
$saved=$store->client($auto['client']['id']); $saved['auto_approve_news_marks']=true; $store->putClient($saved);
$r3=$tools->call('link_news_items_to_posts',$auto,['links'=>[['item_id'=>20,'post_id'=>2],['item_id'=>24,'post_id'=>2],['item_id'=>25,'post_id'=>4]],'apply'=>true]);
check(!empty($r3['auto_approved']),'con la casilla el lote se aprueba solo');
(new ApprovalQueue($store,$content))->run();
check($state(20)==='used|2'&&$state(24)==='used|2'&&$state(25)==='used|4','con la casilla los 3 avisos quedan marcados tras la cola');
check($store->one('SELECT status FROM approval_jobs WHERE request_id=?',[$r3['request_id']])['status']==='completed','trabajo del lote completado');
$un=$tools->call('set_news_item_status',$auto,['item_id'=>25,'status'=>'pending','apply'=>true]);
check(!empty($un['auto_approved']),'set_news_item_status con casilla se aprueba solo');
(new ApprovalQueue($store,$content))->run();
check($state(25)==='pending|','deshacer con casilla activa');
$saved['auto_approve_news_marks']=false; $store->putClient($saved);
$off=$tools->call('set_news_item_status',$tenantNews,['item_id'=>25,'status'=>'rejected','apply'=>true]);
check($off['status']==='pending_approval'&&$off['expires_in']===86400,'con la casilla desactivada vuelve a pedir aprobación');
$tools->decide($rid,$off['request_id'],11,false);

// 8) otras herramientas no cambian de caducidad
$other=$tools->call('create_draft',$writer,['title'=>'Borrador','content'=>'<p>x</p>','apply'=>true]);
check($other['expires_in']===600,'el resto de herramientas siguen caducando a los 10 minutos');
$tools->decide($rid,$other['request_id'],11,false);

// 9) aprobada y en cola: no caduca esperando turno
$q=$tools->call('create_draft',$writer,['title'=>'En cola','content'=>'<p>x</p>','apply'=>true]);
$store->run('UPDATE requests SET expires=? WHERE id=?',[time()+30,$q['request_id']]);
$tools->decide($rid,$q['request_id'],11,true,true);
check((int)$store->one('SELECT expires FROM requests WHERE id=?',[$q['request_id']])['expires']>=time()+3500,'aprobada en cola: la caducidad se amplía');
(new ApprovalQueue($store,$content))->run();

// 10) news_item_ids al crear / actualizar un borrador, en la misma operación
denied(fn()=>$tools->call('create_draft',$writer,['title'=>'T','content'=>'<p>x</p>','news_item_ids'=>[26],'apply'=>true]),'news_item_ids de otro medio rechazado');
denied(fn()=>$tools->call('create_draft',$writer,['title'=>'T','content'=>'<p>x</p>','news_item_ids'=>[27],'apply'=>true]),'news_item_ids ya enlazado a otro post rechazado');
$nd=$tools->call('create_draft',$writer,['title'=>'Con avisos','content'=>'<p>x</p>','news_item_ids'=>[23,25],'apply'=>true]);
check($state(25)==='pending|','news_item_ids no cambia nada antes de aprobar');
$created=$tools->decide($rid,$nd['request_id'],11,true);
check($state(25)==='used|'.$created['post_id']&&$state(23)==='used|'.$created['post_id'],'news_item_ids: avisos used con el post creado');
$linkedViaIds=(int)$store->one("SELECT COUNT(*) AS n FROM events WHERE action='news_item.linked' AND detail LIKE '%news_item_ids%'")['n'];
check($linkedViaIds===2,'un evento por aviso enlazado con news_item_ids');
$upd=$tools->call('update_draft',$writer,['post_id'=>$created['post_id'],'news_item_ids'=>[25],'apply'=>true]);
$tools->decide($rid,$upd['request_id'],11,true);
check($state(25)==='used|'.$created['post_id'],'update_draft con news_item_ids (ya enlazado al mismo post) no falla');
check(in_array('news_item_ids',array_keys(Screenart\Musedock\Services\Mcp\Direct\Editor::schema('create_post')),true)&&in_array('news_item_ids',array_keys(Screenart\Musedock\Services\Mcp\Direct\Editor::schema('update_post')),true),'create_post/update_post/create_and_publish_article aceptan news_item_ids');
$ins=Screenart\Musedock\Services\Mcp\Direct\Instructions::forAccess($tools,$tenantNews);
check(str_contains($ins,'link_news_items_to_posts')&&str_contains($ins,'news_item_ids'),'instrucciones del servidor explican el lote');
