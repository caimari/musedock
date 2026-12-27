<?php
// Búsqueda de artículos por MCP y errores que explican qué corregir. SQLite en memoria.
putenv('MCP_TEST_PG_DSN');putenv('MCP_TEST_MYSQL_DSN');require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Mcp\Direct\{Store,Content,Tools,Policy};
$db=fixture();$n=0;
function ok(bool $yes,string $m):void{global $n;if(!$yes)throw new RuntimeException('FAIL: '.$m);$n++;}
function fails(callable $fn,array $parts,string $m):void{try{$fn();}catch(RuntimeException $e){foreach($parts as $p)ok(str_contains($e->getMessage(),$p),$m.' → '.$e->getMessage());return;}ok(false,$m);}
$q=$db->prepare("INSERT INTO blog_posts(id,tenant_id,title,slug,content,excerpt,status) VALUES(?,?,?,?,?,?,?)");
foreach([[901,1,'Entrevista a Zulema Prado','zulema','<p>Texto</p>','','published'],[902,2,'Otra historia','otra','<p>Habla de Zulema Prado en el texto</p>','','draft'],[903,3,'Zulema Prado ajena','ajena','<p>x</p>','','published'],[904,1,'Rebajas del 50% hoy','rebajas','<p>x</p>','','published']] as $r)$q->execute($r);
$db->prepare("INSERT INTO blog_post_translations(post_id,tenant_id,locale,title,content) VALUES(?,?,?,?,?)")->execute([904,1,'en','Garden sale','<p>Lighthouse</p>']);
$tools=new Tools(new Store(new PDO('sqlite::memory:')),new Content($db));
$r=['id'=>'plugin:cross-publisher','enabled'=>true,'allow_drafts'=>true,'owned_sites'=>[1,2],'revision'=>1];$c=['id'=>'t','resource'=>$r['id'],'enabled'=>true,'revision'=>1,'sites'=>[1,2,3],'scopes'=>[Policy::READ]];
$auth=['resource'=>$r,'client'=>$c,'grant'=>['resource'=>$r['id'],'client'=>'t','active'=>true,'revision'=>1,'resource_revision'=>1,'actor'=>7,'scopes'=>[Policy::READ]]];
$find=fn(array $a)=>array_map('intval',array_column($tools->call('list_posts',$auth,$a),'id'));
ok($find(['search'=>'Zulema Prado'])===[901,902],'busca en todos los sitios autorizados, el título primero y nunca en un sitio ajeno');
ok($find(['search'=>'prado zulema','site_id'=>2])===[902],'todas las palabras, en cualquier orden, dentro de un sitio');
ok($find(['search'=>'Zulema','status'=>'draft'])===[902],'se combina con el estado');
ok($find(['search'=>'lighthouse'])===[904],'encuentra el texto de una traducción');
ok($find(['search'=>'50%'])===[904],'los comodines se buscan como texto');ok($find(['search'=>'5_%'])===[],'el guion bajo no es comodín');
ok($find(['search'=>"x' OR 1=1 --"])===[],'la búsqueda no se interpreta como SQL');
$all=$tools->call('list_posts',$auth,[]);ok(!array_diff(array_unique(array_map('intval',array_column($all,'site_id'))),[1,2]),'sin site_id: solo sitios autorizados, con su site_id');
fails(fn()=>$find(['site_id'=>3]),['fuera del alcance'],'sitio ajeno rechazado');
fails(fn()=>$find(['status'=>'all']),['status','draft, pending, published','omitirlo'],'valor de lista');
fails(fn()=>$find(['limit'=>100]),['limit','máximo 50','100'],'valor fuera de rango');
fails(fn()=>$find(['query'=>'x']),['no existe query','search'],'argumento desconocido');
fails(fn()=>$find(['site_id'=>'2']),['site_id','número entero'],'tipo de argumento');
fails(fn()=>$tools->call('list_categories',$auth,[]),['falta site_id'],'argumento obligatorio');
fails(fn()=>$tools->call('list_categories',$auth,['site_id'=>0]),['Falta site_id','list_sites'],'site_id 0 en una conexión de red');
echo "PASS: {$n} comprobaciones de búsqueda y errores claros.\n";
