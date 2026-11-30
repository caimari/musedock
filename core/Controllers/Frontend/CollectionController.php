<?php
namespace Screenart\Musedock\Controllers\Frontend;
use Screenart\Musedock\Database;
use Screenart\Musedock\View;
use Screenart\Musedock\Services\TenantManager;
use Screenart\Musedock\Services\Editorial\EditorialService;
use Screenart\Musedock\Services\Editorial\CollectionPresenter;
final class CollectionController
{
    public function index()
    {
        header('Cache-Control: no-store');
        $s=new EditorialService(Database::connect());$site=(int)(TenantManager::currentTenantId()??0);
        $en=function_exists('detectLanguage') && detectLanguage()==='en';
        $page=max(1,min(100000,(int)($_GET['page']??1)));$limit=12;$offset=($page-1)*$limit;
        $where="site_id=? AND status='published' AND visibility='public'";
        $total=(int)($s->rows("SELECT COUNT(*) AS total FROM editorial_collections WHERE $where",[$site])[0]['total']??0);
        $items=$s->rows("SELECT c.*, (SELECT COUNT(*) FROM editorial_collection_chapters ch JOIN blog_posts p ON p.id=ch.post_id AND COALESCE(p.tenant_id,0)=ch.site_id WHERE ch.collection_id=c.id AND ch.site_id=c.site_id AND ch.status='published' AND p.status='published' AND (p.visibility='public' OR p.visibility IS NULL) AND p.deleted_at IS NULL AND (p.published_at IS NULL OR p.published_at<=?)) AS chapter_count FROM editorial_collections c WHERE c.$where ORDER BY c.updated_at DESC,c.id DESC LIMIT $limit OFFSET $offset",[gmdate('Y-m-d H:i:s'),$site]);
        if($page>1 && !$items){http_response_code(404);header('X-Robots-Tag: noindex');return $en?'Page not found.':'Página no encontrada.';}
        $title=$en?'Editorial collections':'Colecciones editoriales';$description=$en?'Explore our guides and article series, organised into chapters.':'Explora nuestras guías y series de artículos organizadas por capítulos.';
        $canonical=$s->baseUrl($site).'/collections'.($page>1?'?page='.$page:'');
        View::addGlobalData(['__editorialSeo'=>['title'=>$title,'description'=>$description,'canonical_url'=>$canonical,'robots'=>'index,follow','og_title'=>$title,'og_description'=>$description]]);
        return View::renderTheme('collections/catalog',['items'=>$items,'total'=>$total,'page'=>$page,'hasNext'=>$offset+count($items)<$total,'en'=>$en]);
    }
    public function show(string $slug)
    {
        $s=new EditorialService(Database::connect());$site=(int)(TenantManager::currentTenantId()??0);
        try{$row=$s->publicCollection($site,$slug);}catch(\PDOException $e){if(in_array($e->getCode(),['42P01','42S02'],true))$row=null;else throw $e;}
        if(!$row){http_response_code(404);header('X-Robots-Tag: noindex');return 'Colección no encontrada.';}
        return $this->render($row,$row['chapters'],false);
    }
    public function render(array $collection,array $chapters,bool $preview=false)
    {
        // Dynamic response avoids stale chapter visibility when a post changes through another editor.
        header('Cache-Control: '.($preview?'private, no-store':'no-store'));
        $s=new EditorialService(Database::connect());$data=(new CollectionPresenter($s))->data((int)$collection['site_id'],$collection,$chapters,$preview);
        View::addGlobalData(['__jsonld_article'=>$data['jsonLd']]);
        View::addGlobalData(['__editorialSeo'=>['title'=>($collection['seo_title']?:$collection['title']),'description'=>($collection['seo_description']?:$collection['summary']),'og_title'=>($collection['seo_title']?:$collection['title']),'og_description'=>($collection['seo_description']?:$collection['summary']),'og_image'=>$data['socialImage'],'twitter_title'=>$collection['title'],'twitter_description'=>$collection['summary'],'twitter_image'=>$data['socialImage'],'canonical_url'=>$data['canonical'],'robots'=>$data['robots']]]);
        $related=$s->rows("SELECT DISTINCT c.id,c.title,c.slug FROM editorial_collections c JOIN editorial_collection_chapters a ON a.collection_id=c.id AND a.site_id=c.site_id JOIN editorial_collection_chapters b ON b.post_id=a.post_id AND b.site_id=a.site_id JOIN blog_posts p ON p.id=a.post_id WHERE c.site_id=? AND b.collection_id=? AND c.id<>? AND c.status='published' AND c.visibility='public' AND a.status='published' AND b.status='published' AND p.status='published' AND (p.visibility='public' OR p.visibility IS NULL) AND p.deleted_at IS NULL AND (p.published_at IS NULL OR p.published_at<=?) ORDER BY c.id LIMIT 3",[$collection['site_id'],$collection['id'],$collection['id'],gmdate('Y-m-d H:i:s')]);
        $data['related']=$related;return View::renderTheme('collections/show',$data);
    }
}
