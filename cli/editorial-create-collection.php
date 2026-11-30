#!/usr/bin/env php
<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
$options=getopt('',['site:','title:','slug:','post-ids:','intro-file:','summary:','level:','apply','publish']);
foreach(['site','title','slug','post-ids','intro-file'] as $key)if(!isset($options[$key])){fwrite(STDERR,"Usage: php cli/editorial-create-collection.php --site=ID --title=TITLE --slug=SLUG --post-ids=1,2,... --intro-file=FILE [--summary=TEXT] [--level=TEXT] [--apply] [--publish]\nDefault is read-only. --publish also requires --apply.\n");exit(2);}
define('APP_ROOT',dirname(__DIR__));define('CLI_MODE',true);require APP_ROOT.'/core/bootstrap.php';
use Screenart\Musedock\Services\Editorial\{EditorialService,DeploymentCheck};
$s=new EditorialService(\Screenart\Musedock\Database::connect());$site=(int)$options['site'];$ids=array_map('intval',explode(',',$options['post-ids']));
if($site<1||!$ids||min($ids)<1||count($ids)!==count(array_unique($ids)))throw new RuntimeException('Sitio e IDs de artículos no válidos.');
if(DeploymentCheck::conflicts($s->db))throw new RuntimeException('Resuelve las colisiones del namespace antes de continuar.');
$intro=file_get_contents($options['intro-file']);if($intro===false)throw new RuntimeException('No se pudo leer la introducción.');
$args=['title'=>$options['title'],'slug'=>$options['slug'],'summary'=>$options['summary']??'','introduction'=>$intro,'level'=>$options['level']??'','status'=>'draft','visibility'=>'public'];$posts=[];
foreach($ids as $id){$post=$s->rows('SELECT id,title,slug,status,visibility FROM blog_posts WHERE id=? AND COALESCE(tenant_id,0)=? AND deleted_at IS NULL',[$id,$site])[0]??null;if(!$post)throw new RuntimeException('Artículo ajeno o no disponible: '.$id);$posts[]=$post;}
if(!isset($options['apply'])){echo json_encode(['status'=>'plan','site_id'=>$site,'collection'=>$args,'ordered_posts'=>$posts,'public_path'=>'/collections/'.$args['slug'],'publish'=>isset($options['publish'])],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;exit;}
$key='seed:'.hash('sha256',$site.':'.$args['slug']);$created=$s->recover('collection','create',$site,$args,$key)??$s->execute($s->plan('collection','create',$site,$args),0,$key);$cid=$created['id'];
foreach($posts as $i=>$post){$c=$s->get('collection',$site,$cid);$chArgs=['id'=>$cid,'expected_revision'=>$c['revision'],'post_id'=>(int)$post['id'],'position'=>$i+1,'chapter_number'=>(string)($i+1)];$chKey=$key.':'.$post['id'];if(!$s->recover('collection','add_chapter',$site,$chArgs,$chKey))$s->execute($s->plan('collection','add_chapter',$site,$chArgs),0,$chKey);}
if(isset($options['publish'])){$c=$s->get('collection',$site,$cid);if($c['status']!=='published')$s->execute($s->plan('collection','publish',$site,['id'=>$cid,'expected_revision'=>$c['revision']]),0,$key.':publish');}
$c=$s->get('collection',$site,$cid);echo json_encode(['id'=>$cid,'status'=>$c['status'],'public_url'=>$s->baseUrl($site).$s->path('collection',$site,$c),'chapters'=>count($s->chapters($site,$cid))],JSON_UNESCAPED_UNICODE).PHP_EOL;
