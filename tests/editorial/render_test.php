<?php
require __DIR__.'/bootstrap.php';
require $argv[1]??APP_ROOT.'/vendor/eftec/bladeone/lib/BladeOne.php';
use Screenart\Musedock\Services\Editorial\{EditorialService,CollectionPresenter};
use Screenart\Musedock\View;
function tenant_id(){return 1;}
function detectLanguage(){return 'es';}
function themeOption($key,$default=null){return $GLOBALS['editorialTestThemeOptions'][$key]??$default;}
function site_setting($key,$default=''){return ['site_name'=>'Test publication','site_description'=>'Fallback','og_image'=>'/fallback.png','twitter_image'=>'/fallback-twitter.png'][$key]??$default;}
function public_file_url($p){return $p;}
function asset($p){return '/assets/'.$p;}
function url($p){return 'https://a.example/'.$p;}
function seo_language_tags(){return '';}
function seo_language_canonical(){return '';}
function csrf_field(){return '<input name="_csrf" value="test">';}
function userCan($p){return true;}
function admin_url($p){return '/admin/'.$p;}
$db=editorialFixture();$s=new EditorialService($db);$row=$s->execute($s->plan('collection','create',1,['title'=>'Systems <test>','slug'=>'systems','summary'=>'Learn systems','introduction'=>'<p>Editorial introduction.</p>','status'=>'published','cover_image'=>'/cover.png']),11,'render-create');
$row=$s->get('collection',1,$row['id']);$s->execute($s->plan('collection','add_chapter',1,['id'=>$row['id'],'expected_revision'=>$row['revision'],'post_id'=>4]),11,'render-add');$row=$s->get('collection',1,$row['id']);
$data=(new CollectionPresenter($s))->data(1,$row,$s->chapters(1,$row['id'],true));$data['related']=[];
$data['__jsonld_article']=$data['jsonLd'];$data['__editorialSeo']=['title'=>$row['title'],'description'=>$row['summary'],'robots'=>$data['robots'],'canonical_url'=>$data['canonical'],'og_title'=>$row['title'],'og_description'=>$row['summary'],'og_image'=>$data['socialImage'],'twitter_image'=>$data['socialImage']];
$_SERVER['REQUEST_URI']='/collections/systems';
$dir=sys_get_temp_dir().'/editorial-views-'.bin2hex(random_bytes(8));mkdir($dir,0700);mkdir($dir.'/layouts');mkdir($dir.'/cache');
try{
    // Actual metadata portion of the shared layout, not a duplicated test implementation.
    $layout=file_get_contents(APP_ROOT.'/themes/default/views/layouts/app.blade.php');$head=substr($layout,0,strpos($layout,'    {{-- hreflang for multilingual tenants --}}'));
    file_put_contents($dir.'/layouts/app.blade.php',$head."</head><body>@yield('content')</body></html>");
    $blade=new \Screenart\Musedock\BladeExtended([$dir,APP_ROOT.'/themes/default/views',APP_ROOT.'/core/Views/Tenant'],$dir.'/cache',eftec\bladeone\BladeOne::MODE_SLOW);
    $register=new ReflectionMethod(View::class,'registerDirectives');$register->setAccessible(true);$register->invoke(null,$blade);
    $html=$blade->run('collections.show',$data);
    foreach(['rel="canonical"','name="description"','name="robots"','property="og:title"','property="og:image"','name="twitter:image"','application/ld+json'] as $needle)if(substr_count($html,$needle)!==1)throw new RuntimeException('Duplicate/missing metadata '.$needle);
    if(!str_contains($html,'https://a.example/collections/systems')||!str_contains($html,'href="/publicado"')||str_contains($html,'cliente'))throw new RuntimeException('Index links/scope');
    foreach(['bottom','top','hidden','invalid'] as $position){
        $GLOBALS['editorialTestThemeOptions']=['blog.breadcrumb_position'=>$position];
        $register->invoke(null,$blade);$positionHtml=$blade->run('collections.show',$data);
        $actual=$position==='invalid'?'bottom':$position;
        $count=substr_count($positionHtml,'<nav class="md-collection-breadcrumb"');
        if($count!==($actual==='hidden'?0:1))throw new RuntimeException('Breadcrumb visibility: '.$position);
        if($actual!=='hidden'){
            $location=strpos($positionHtml,'<div class="md-breadcrumb-'.$actual.'">');
            $heading=strpos($positionHtml,'<header class="md-collection-heading">');
            if($location===false||($actual==='top'?$location>$heading:$location<$heading))throw new RuntimeException('Breadcrumb position: '.$position);
        }
    }
    unset($GLOBALS['editorialTestThemeOptions']);
    $data['collection']['cover_image']='';$data['socialImage']='';$register->invoke(null,$blade);$html=$blade->run('collections.show',$data);
    if(str_contains($html,'<img class="md-collection-cover"'))throw new RuntimeException('Empty cover placeholder');
    $data['__editorialSeo']['robots']='noindex,nofollow';$register->invoke(null,$blade);$html=$blade->run('collections.show',$data);if(!str_contains($html,'name="robots" content="noindex,nofollow"'))throw new RuntimeException('Preview indexing');
    $register->invoke(null,$blade);$edit=$blade->run('collections.edit',['title'=>'Edit','collection'=>$row,'chapters'=>$s->chapters(1,$row['id']),'history'=>$s->revisions('collection',1,$row['id']),'publicPath'=>'/collections/systems']+$data);
    preg_match_all('~<script\b(?![^>]*application/ld\+json)[^>]*>(.*?)</script>~s',$edit,$scripts);
    foreach($scripts[1] as $i=>$script){if(trim($script)==='')continue;$file=$dir.'/editor-'.$i.'.js';file_put_contents($file,$script);exec('node --check '.escapeshellarg($file).' 2>&1',$messages,$code);unlink($file);if($code!==0)throw new RuntimeException('Editor JS syntax: '.implode("\n",$messages));}
    foreach(['name="expected_revision"','name="post_ids[]"','data-move="up"','draggable="true"','name="operation" value="update_chapter"','name="_csrf"'] as $needle)if(!str_contains($edit,$needle))throw new RuntimeException('Editor missing '.$needle);
    $register->invoke(null,$blade);$new=$blade->run('collections.edit',['title'=>'Create','collection'=>null,'chapters'=>[],'history'=>[],'publicPath'=>null]+$data);if(!str_contains($new,'collections/store'))throw new RuntimeException('Create form');
    $register->invoke(null,$blade);$index=$blade->run('collections.index',['title'=>'Collections','collections'=>[$row],'currentPage'=>2,'hasMore'=>true,'filterStatus'=>'trash']+$data);
    if(!str_contains($index,'page=3&amp;status=trash')||!str_contains($index,'page=1&amp;status=trash'))throw new RuntimeException('Panel pagination');
    echo "PASS: rendered Default metadata (single canonical, description, OG, Twitter, robots, JSON-LD), public index, no cover, preview noindex and collection editor controls.\n";
}finally{foreach(glob($dir.'/cache/*') as $f)unlink($f);unlink($dir.'/layouts/app.blade.php');rmdir($dir.'/layouts');rmdir($dir.'/cache');rmdir($dir);}
