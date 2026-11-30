<?php
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Editorial\{EditorialService,PagePresenter};
use Screenart\Musedock\Controllers\Frontend\HomeController;
$db=editorialFixture();$s=new EditorialService($db);
$p=$s->execute($s->plan('page','create',1,['title'=>'Own page','slug'=>'own-page','seo_title'=>'SEO page','seo_description'=>'Useful description','seo_image'=>'/page-image.png','status'=>'published']),11,'metadata-create');$page=$s->get('page',1,$p['id']);
$meta=PagePresenter::metadata((object)$page,(object)$page,'Site','https://a.example/own-page');
if($meta['title']!=='SEO page | Site'||$meta['canonical_url']!=='https://a.example/own-page'||$meta['og_image']!=='/page-image.png'||$meta['twitter_image']!=='/page-image.png')throw new RuntimeException('Page metadata lost');
$page['visibility']='private';if(PagePresenter::metadata((object)$page,(object)$page,'Site','https://a.example/own-page')['robots']!=='noindex,nofollow')throw new RuntimeException('Private page indexing');
$page['visibility']='public';if(PagePresenter::metadata((object)$page,(object)$page,'Site','https://a.example/own-page',true)['robots']!=='noindex,nofollow')throw new RuntimeException('Preview indexing');
$other=$s->execute($s->plan('page','create',3,['title'=>'Foreign homepage','slug'=>'foreign-homepage','status'=>'published']),11,'foreign-homepage');
$_SESSION['tenant_id']=1;$GLOBALS['tenant']=['id'=>1];$method=new ReflectionMethod(HomeController::class,'showStaticPage');$method->setAccessible(true);
$result=$method->invoke(new HomeController(),$other['id'],true);if(http_response_code()!==404)throw new RuntimeException('Foreign homepage exposed');
$private=$s->execute($s->plan('page','create',1,['title'=>'Private homepage','slug'=>'private-homepage','status'=>'published','visibility'=>'private']),11,'private-homepage');
$result=$method->invoke(new HomeController(),$private['id'],true);if(http_response_code()!==404)throw new RuntimeException('Private homepage exposed');
echo "PASS: page and homepage SEO data, canonical, social image, private/preview noindex and homepage cross-site/private exclusion.\n";
