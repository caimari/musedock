<?php
require dirname(__DIR__).'/editorial/bootstrap.php';require APP_ROOT.'/vendor/eftec/bladeone/lib/BladeOne.php';
function tenant_id(){return 1;}function detectLanguage(){return 'en';}function themeOption($k,$d=null){return $d;}function blog_url($s='',$type='post'){return ($type==='category'?'/category/':'/').$s;}function url($s){return $s;}function asset($s){return ($type==='category'?'/category/':'/').$s;}function media_thumb_url($s,$size){return $s;}
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$db->exec('CREATE TABLE blog_posts(id INTEGER,tenant_id INTEGER,title TEXT,slug TEXT,excerpt TEXT,content TEXT,featured_image TEXT,hide_featured_image INTEGER,published_at TEXT,created_at TEXT,deleted_at TEXT,status TEXT,visibility TEXT DEFAULT NULL)');
$q=$db->prepare('INSERT INTO blog_posts(id,tenant_id,title,slug,excerpt,content,featured_image,hide_featured_image,published_at,created_at,deleted_at,status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)');$posts=[];
for($i=1;$i<=16;$i++){$p=['id'=>$i,'title'=>'Story '.$i.' <script>bad</script>','slug'=>'story-'.$i,'excerpt'=>'Summary','content'=>str_repeat('word ', $i<=4?400:20),'featured_image'=>'/image.jpg','hide_featured_image'=>0,'published_at'=>'2025-01-01','created_at'=>'2025-01-01'];$q->execute([$i,1,$p['title'],$p['slug'],$p['excerpt'],$p['content'],$p['featured_image'],0,'2025-01-01','2025-01-01',null,'published']);$posts[]=(object)$p;}
foreach([[20,2,'published',null,'2025-01-01'],[21,1,'draft',null,'2025-01-01'],[22,1,'published','2025-01-01','2025-01-01'],[23,1,'published',null,'2099-01-01']] as [$id,$tid,$status,$deleted,$date])$q->execute([$id,$tid,'Forbidden story '.$id,'forbidden-'.$id,'excerpt',str_repeat('x',2000),'/image.jpg',0,$date,$date,$deleted,$status]);
$q->execute([24,1,$posts[0]->title,'duplicate-title','excerpt',str_repeat('x',2000),'/image.jpg',0,'2024-01-01','2024-01-01',null,'published']);
$db->exec("UPDATE blog_posts SET visibility='private' WHERE id=16");
$dir=sys_get_temp_dir().'/urban-layout-'.bin2hex(random_bytes(5));mkdir($dir,0700);
try{$blade=new Screenart\Musedock\BladeExtended(APP_ROOT.'/themes/default/views',$dir,eftec\bladeone\BladeOne::MODE_SLOW);$r=new ReflectionMethod(Screenart\Musedock\View::class,'registerDirectives');$r->setAccessible(true);$r->invoke(null,$blade);$data=['posts'=>array_slice($posts,0,8),'uDb'=>$db,'is_home'=>true,'pagination'=>['current_page'=>1,'total_pages'=>1]];
$html=$blade->run('blog.layouts.blog-urban',$data);$again=$blade->run('blog.layouts.blog-urban',$data);
if($html!==$again)throw new RuntimeException('Selection unstable on same day');
if(str_contains($html,'Forbidden story')||str_contains($html,'/story-16')||str_contains($html,'<script>bad</script>')||str_contains($html,'duplicate-title'))throw new RuntimeException('Scope/publication/escaping/duplicate failure');
if(substr_count($html,'up-card up-card--hero')!==1||substr_count($html,'class="up-brief"')!==3||substr_count($html,'data-post-id=')!==4)throw new RuntimeException('Wrong hero/features/brief count '.substr_count($html,'up-card up-card--hero').'/'.substr_count($html,'class="up-brief"').'/'.substr_count($html,'data-post-id='));
if(!str_contains($html,'ARCHIVE · Jan 2025'))throw new RuntimeException('Archive dates missing');
$data['is_home']=false;$html=$blade->run('blog.layouts.blog-urban',$data);if(substr_count($html,'data-post-id=')!==8||str_contains($html,'up-card up-card--hero'))throw new RuntimeException('Archive drops articles');
$data['urbanBriefArchive']=true;$html=$blade->run('blog.layouts.blog-urban',$data);
if(str_contains($html,'<img ')||substr_count($html,'up-card--text')<8)throw new RuntimeException('Brief archive must be text-only');
$data['urbanBriefArchive']=false;$data['posts']=[(object)array_merge((array)$posts[0],['featured_image'=>null])];$html=$blade->run('blog.layouts.blog-urban',$data);
if(str_contains($html,'<img ')||str_contains($html,'blog-default.svg'))throw new RuntimeException('Missing image should not generate placeholder');
echo "PASS: urban layout tenant/publication isolation, escaping, duplicate titles, complete stories, briefs, daily stability and archive grid.\n";
}finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
