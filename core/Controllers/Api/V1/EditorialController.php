<?php
namespace Screenart\Musedock\Controllers\Api\V1;

use Screenart\Musedock\Database;
use Screenart\Musedock\Middlewares\ApiKeyAuth;
use Screenart\Musedock\Services\Editorial\EditorialService;
use Screenart\Musedock\Services\Mcp\Direct\Editorial;

/** REST adapter, also used by the tenant API-backed MCP server. */
final class EditorialController
{
    public function handle(string $tool,?int $id=null): void
    {
        $kind=Editorial::kind($tool);$read=Editorial::readOnly($tool);$action=Editorial::action($tool);$section=$kind==='page'?'pages':'collections';
        ApiKeyAuth::requirePermission($section.'.'.($read?'read':match($action){'create'=>'create','publish','unpublish'=>'publish','archive'=>'delete',default=>'update'}));
        $site=ApiKeyAuth::resolveTenantId();if(!$site)ApiKeyAuth::respond(422,'VALIDATION_ERROR','tenant_id is required.');
        $args=$read?$_GET:ApiKeyAuth::getJsonInput();if($id!==null)$args['id']=$id;
        $s=new EditorialService(Database::connect());
        try{
            if($read){
                if($tool==='list_collection_chapters')$result=['chapters'=>$s->chapters($site,(int)$args['id'])];
                elseif(str_ends_with($tool,'revisions'))$result=['revisions'=>$s->revisions($kind,$site,(int)$args['id'])];
                elseif(str_starts_with($tool,'list_'))$result=['items'=>$s->listing($kind,$site,(int)($args['limit']??20),(int)($args['offset']??0),$args['status']??null)];
                else{$row=$s->get($kind,$site,(int)$args['id']);$result=[$kind=>$row,'public_url'=>$s->baseUrl($site).$s->path($kind,$site,$row)];if($kind==='collection')$result['chapters']=$s->chapters($site,(int)$row['id']);}
            }else{
                if(($args['status']??'')==='trash')ApiKeyAuth::requirePermission($section.'.delete');
                if($action==='archive'&&empty($args['confirm']))throw new \RuntimeException('Confirma el archivo con confirm=true.');
                if(empty($args['idempotency_key']))throw new \RuntimeException('idempotency_key es obligatorio.');
                $key='api:'.hash('sha256',ApiKeyAuth::key()->id.':'.$tool.':'.$args['idempotency_key']);
                $result=$s->recover($kind,$action,$site,$args,$key);
                if($result){if($result['status']==='published')ApiKeyAuth::requirePermission($section.'.publish');}
                else{$plan=$s->plan($kind,$action,$site,$args);if($s->requiresPublish($plan))ApiKeyAuth::requirePermission($section.'.publish');$result=$s->execute($plan,(int)(ApiKeyAuth::key()->user_id??0),$key);}$result['public_url']=$s->baseUrl($site).$result['path'];
            }
            echo json_encode(['success'=>true]+$result,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        }catch(\Screenart\Musedock\Services\Mcp\ApiAbort $e){throw $e;}catch(\PDOException $e){ApiKeyAuth::respond(500,'EDITORIAL_STORAGE','No se pudo guardar el contenido editorial.');}catch(\RuntimeException $e){ApiKeyAuth::respond(422,'EDITORIAL_VALIDATION',$e->getMessage());}
    }
}
