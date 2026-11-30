<?php
namespace Screenart\Musedock\Controllers\Tenant;
use Screenart\Musedock\Database;
use Screenart\Musedock\View;
use Screenart\Musedock\Services\TenantManager;
use Screenart\Musedock\Services\Editorial\EditorialService;

final class CollectionController
{
    public function pagePreview(int $id)
    {
        $site=TenantManager::currentTenantId();if(!$site||!userCan('pages.view')){http_response_code(403);return 'Acceso no autorizado.';}
        $s=new EditorialService(Database::connect());
        try{$page=$s->get('page',$site,$id);}catch(\RuntimeException $e){http_response_code(404);return 'Página no encontrada.';}
        header('Cache-Control: private, no-store');header('X-Robots-Tag: noindex, nofollow');
        View::addGlobalData(['__editorialSeo'=>['title'=>$page['seo_title']?:$page['title'],'description'=>$page['seo_description']??'','robots'=>'noindex,nofollow','canonical_url'=>$s->baseUrl($site).$s->path('page',$site,$page)]]);
        return View::renderTheme('page',['page'=>(object)$page,'translation'=>(object)$page,'customizations'=>(object)['show_slider'=>false,'hide_title'=>(bool)($page['hide_title']??false),'slider_image'=>$page['slider_image']??'','slider_title'=>$page['slider_title']??'','slider_content'=>$page['slider_content']??'','container_class'=>'container py-4 page-container','content_class'=>'page-content-wrapper'],'widgetAreas'=>[],'widgetContent'=>[]]);
    }
    public function handle(string $action,?int $id=null)
    {
        $site=TenantManager::currentTenantId();
        if(!$site||!userCan('blog.view')||!userCan(match($action){'store','create'=>'pages.create','save'=>'pages.edit',default=>'pages.view'})){http_response_code(403);return 'Acceso no autorizado.';}
        $s=new EditorialService(Database::connect());
        if($action==='search'){
            $term=trim((string)($_GET['q']??''));$rows=$s->rows("SELECT id,title,status,visibility FROM blog_posts WHERE COALESCE(tenant_id,0)=? AND deleted_at IS NULL AND LOWER(title) LIKE ? ORDER BY id DESC LIMIT 30",[$site,'%'.mb_strtolower($term).'%']);header('Content-Type: application/json');echo json_encode($rows);return;
        }
        if($action==='index'){
            $page=max(1,min(1000000,(int)($_GET['page']??1)));$status=in_array($_GET['status']??'', ['draft','published','trash'],true)?$_GET['status']:null;
            $items=$s->listing('collection',$site,21,($page-1)*20,$status);$more=count($items)>20;if($more)array_pop($items);
            return View::renderTenantAdmin('collections.index',['title'=>'Colecciones editoriales','collections'=>$items,'currentPage'=>$page,'hasMore'=>$more,'filterStatus'=>$status]);
        }
        try{
            if(in_array($action,['store','save'],true)){
                if(!validate_csrf((string)($_POST['_csrf']??''))){http_response_code(403);return 'CSRF no válido.';}
                if(!is_string($_POST['idempotency_key']??null)||!preg_match('/^[a-f0-9]{32}$/D',$_POST['idempotency_key']))throw new \RuntimeException('Clave de formulario no válida.');
                $args=$_POST;if($id!==null)$args['id']=$id;
                foreach(['post_id','position'] as $field)if(isset($args[$field])){if(!is_scalar($args[$field])||!ctype_digit((string)$args[$field]))throw new \RuntimeException('ID o posición no válida.');$args[$field]=(int)$args[$field];}
                if(isset($args['post_ids']))$args['post_ids']=array_map('intval',is_array($args['post_ids'])?$args['post_ids']:explode(',',$args['post_ids']));
                $operation=$action==='store'?'create':(string)($args['operation']??'update');
                if(in_array($operation,['create','update'],true))foreach(['show_hero','show_navigation'] as $f)$args[$f]=isset($args[$f])&&$args[$f]==='1';
                $plan=$s->plan('collection',$operation,$site,$args);
                if(($operation==='archive'||($plan['fields']['status']??'')==='trash')&&!userCan('pages.delete')){http_response_code(403);return 'Archivo no autorizado.';}
                if($s->requiresPublish($plan)&&!userCan('pages.edit')){http_response_code(403);return 'Publicación no autorizada.';}
                $actor=(int)($_SESSION['admin']['id']??0);if(!$actor)$actor=-(int)($_SESSION['user']['id']??0);
                $result=$s->execute($plan,$actor,'panel:'.(string)($args['idempotency_key']??''));
                flash('success','Colección guardada. El índice se actualiza automáticamente.');header('Location: '.admin_url('collections/'.$result['id'].'/edit'));return;
            }
            $collection=$id?$s->get('collection',$site,$id):null;
            if($action==='preview'){
                header('Cache-Control: private, no-store');header('X-Robots-Tag: noindex, nofollow');
                return (new \Screenart\Musedock\Controllers\Frontend\CollectionController())->render($collection,$s->chapters($site,$id,true),true);
            }
            return View::renderTenantAdmin('collections.edit',['title'=>$collection?'Editar colección':'Crear colección','collection'=>$collection,'chapters'=>$id?$s->chapters($site,$id):[],'history'=>$id?$s->revisions('collection',$site,$id):[],'publicPath'=>$collection?$s->path('collection',$site,$collection):null,'error'=>null]);
        }catch(\PDOException $e){http_response_code(500);return 'No se pudieron guardar los cambios editoriales.';}catch(\RuntimeException $e){http_response_code(422);return View::renderTenantAdmin('collections.error',['title'=>'Revisar cambios','error'=>$e->getMessage()]);}
    }
}
