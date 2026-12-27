<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use Screenart\Musedock\Database;
use Screenart\Musedock\View;
use Screenart\Musedock\Services\TranslationService;
use Screenart\Musedock\Security\SessionSecurity;

final class SiteInstructionsAdmin
{
    public function handle(): void
    {
        SessionSecurity::startSession();
        $site=(int)($GLOBALS['tenant']['id']??0);$resource=$site?'tenant:'.$site:'main';
        $ep=new Endpoint($resource);$actor=$ep->actor();$content=new Content(Database::connect());
        if (!$actor || !$content->actorCanConnect($resource,$actor) || ($site && !userCan('settings.view'))) {http_response_code(403);return;}
        TranslationService::setContext($site?'tenant':'superadmin');
        TranslationService::load(TranslationService::getCurrentLocale(),$site?'tenant':'superadmin');
        $url=$site?$ep->adminBase().'/mcp/instructions':$ep->adminBase().'/settings/mcp/instructions';
        $back=$site?$ep->adminBase().'/mcp/direct':$ep->adminBase().'/settings/mcp';
        $service=new SiteInstructions(Database::connect());$error=null;$canEdit=!$site||userCan('settings.edit');
        if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
            try {
                if (!$canEdit) throw new \RuntimeException('mcp_instructions.forbidden');
                if (empty($_SESSION['_csrf_token']) || !hash_equals($_SESSION['_csrf_token'],(string)($_POST['_token']??$_POST['_csrf']??''))) throw new \RuntimeException('mcp_instructions.csrf');
                $service->saveForPanel($site,$_POST,(int)$actor);
                flash('success',__('mcp_instructions.saved'));header('Location: '.$url);return;
            } catch (\RuntimeException $e) {$error=__($e->getMessage());}
        }
        $data=['instructions'=>$service->own($site),'available'=>$service->available(),'canEdit'=>$canEdit,'error'=>$error,'url'=>$url,'back'=>$back,'layers'=>$service->layers($site),'siteName'=>strtolower((string)($_SERVER['HTTP_HOST']??'')),'managers'=>$site?[]:SiteInstructions::managers(),'title'=>__('mcp_instructions.title')];
        echo $site?View::renderTenantAdmin('mcp.instructions',$data):View::renderSuperadmin('mcp.instructions',$data);
    }
}
