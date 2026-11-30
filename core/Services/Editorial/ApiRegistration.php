<?php
namespace Screenart\Musedock\Services\Editorial;
use Screenart\Musedock\Services\ApiToolsRegistry;
use Screenart\Musedock\Services\Mcp\Direct\Editorial;
final class ApiRegistration
{
    public static function definitions(): array
    {
        $out=[];
        foreach(Editorial::MAP as $tool=>$scope){
            // Existing page CRUD keeps its API contract. Add missing explicit operations.
            if(in_array($tool,['list_pages','create_page','update_page'],true))continue;
            $kind=Editorial::kind($tool);$action=Editorial::action($tool);$read=Editorial::readOnly($tool);$base='/api/v1/'.($kind==='page'?'pages':'collections');
            $path=$base;$method=$read?'GET':'POST';
            if($action!=='create'&&$tool!=='list_collections')$path.='/{id}';
            if(!in_array($tool,['get_page_details','get_collection','create_collection','list_collections','update_collection'],true))$path.='/'.str_replace('_','-',$action=== 'get'?'revisions':($action==='list'?'chapters':$action));
            if($tool==='get_page_details')$path.='/details';
            if($tool==='update_collection')$method='PUT';
            $params=[['name'=>'tenant_id','type'=>'number','required'=>true,'in'=>$read?'query':'body']];
            foreach(Editorial::schema($tool) as $name=>$schema){if($name==='site_id')continue;$params[]=['name'=>$name,'type'=>$schema['type']==='integer'?'number':$schema['type'],'required'=>in_array($name,Editorial::required($tool),true),'in'=>$name==='id'?'path':($read?'query':'body')]+$schema;}
            foreach($params as &$param)if(($param['type']??'')==='array')$param['items']='number';unset($param);
            if($action==='archive')$params[]=['name'=>'confirm','type'=>'boolean','in'=>'body','required'=>true];
            $out[$tool]=['description'=>$read?'Consulta editorial del sitio autorizado.':'Modificación editorial del sitio autorizado, con revisión y clave idempotente.','method'=>$method,'path'=>$path,'permission'=>($kind==='page'?'pages':'collections').'.'.($read?'read':match($action){'create'=>'create','publish','unpublish'=>'publish','archive'=>'delete',default=>'update'}),'parameters'=>$params,'requires_confirmation'=>$action==='archive'];
        }return $out;
    }
    public static function register(): void { foreach(self::definitions() as $name=>$definition)ApiToolsRegistry::register($name,$definition); }
}
