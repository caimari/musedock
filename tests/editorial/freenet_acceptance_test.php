<?php
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Editorial\{EditorialService,CollectionPresenter};
$db=editorialFixture();$s=new EditorialService($db);$fixture=json_decode(file_get_contents(__DIR__.'/fixtures/freenet-chapters.json'),true);
$q=$db->prepare("INSERT INTO blog_posts(id,tenant_id,title,slug,content,excerpt,status,visibility,published_at,updated_at) VALUES(?,1,?,?,?,?,'published','public','2026-01-01','2026-01-01')");foreach($fixture as $r)$q->execute([$r['id'],$r['title'],$r['slug'],'<p>Fixture: '.$r['title'].'</p>',$r['excerpt']]);
$original=$s->rows('SELECT id,title,slug,content,excerpt FROM blog_posts WHERE id>=7460 ORDER BY id');
$created=$s->execute($s->plan('collection','create',1,['title'=>'Cómo funciona un sistema operativo desde cero','slug'=>'sistemas-operativos-desde-cero','summary'=>'Del arranque del ordenador a los procesos, la memoria y los controladores.','introduction'=>'<p>Una colección de explicaciones y ejercicios para comprender lo que ocurre dentro de un ordenador.</p>','level'=>'De iniciación a conceptos avanzados']),11,'freenet-fixture-create');$cid=$created['id'];
foreach($fixture as $i=>$r){$c=$s->get('collection',1,$cid);$s->execute($s->plan('collection','add_chapter',1,['id'=>$cid,'expected_revision'=>$c['revision'],'post_id'=>$r['id'],'chapter_number'=>(string)($i+1),'position'=>$i+1]),11,'freenet-fixture-chapter-'.$r['id']);}
$c=$s->get('collection',1,$cid);$s->execute($s->plan('collection','publish',1,['id'=>$cid,'expected_revision'=>$c['revision']]),11,'freenet-fixture-publish');
$public=$s->publicCollection(1,'sistemas-operativos-desde-cero');if(count($public['chapters'])!==12||array_map('intval',array_column($public['chapters'],'post_id'))!==range(7460,7471))throw new RuntimeException('Twelve ordered original chapters');
if($original!==$s->rows('SELECT id,title,slug,content,excerpt FROM blog_posts WHERE id>=7460 ORDER BY id'))throw new RuntimeException('Original article changed');
$q->execute([9000,'Capítulo 13 de prueba','capitulo-13-de-prueba','<p>Only in fixture.</p>','Prueba local']);
$c=$s->get('collection',1,$cid);$add=$s->execute($s->plan('collection','add_chapter',1,['id'=>$cid,'expected_revision'=>$c['revision'],'post_id'=>9000,'chapter_number'=>'13','position'=>13,'chapter_status'=>'future']),11,'freenet-fixture-thirteen');
if(count($s->publicCollection(1,'sistemas-operativos-desde-cero')['chapters'])!==12)throw new RuntimeException('Future relation leaked');
$s->execute($s->plan('collection','update_chapter',1,['id'=>$cid,'expected_revision'=>$add['revision'],'post_id'=>9000,'chapter_status'=>'published']),11,'freenet-fixture-release-thirteen');
if(count($s->publicCollection(1,'sistemas-operativos-desde-cero')['chapters'])!==13)throw new RuntimeException('Index not dynamic');
$nav=(new CollectionPresenter($s))->navigation(1,7471);if($nav[0]['next']['post_id']!==9000||$nav[0]['previous']['post_id']!==7470)throw new RuntimeException('Navigation not dynamic');
$db->exec("UPDATE blog_posts SET visibility='private' WHERE id=9000");if(count($s->publicCollection(1,'sistemas-operativos-desde-cero')['chapters'])!==12)throw new RuntimeException('Private article leaked');
echo "PASS: Freenet acceptance in fixtures: 12 ordered chapters, original URLs and content intact, dynamic 13th release, future/private exclusion and previous/next. No production data written.\n";
