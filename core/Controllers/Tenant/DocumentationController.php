<?php
namespace Screenart\Musedock\Controllers\Tenant;

use Screenart\Musedock\View;
use Screenart\Musedock\Security\Content\Access;
use Screenart\Musedock\Services\Panel\InternalDocs;

final class DocumentationController
{
    public function index($slug=null)
    {
        Access::actor((int)tenant_id());header('Cache-Control: private, no-store');
        $search=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,100):'';
        $guides=(new InternalDocs())->guides('tenant',app_locale(),$slug===null?$search:'');$guide=null;
        if($slug!==null) { foreach($guides as $entry) if($entry['slug']===$slug)$guide=$entry;if(!$guide) Access::deny(404); }
        return View::renderTenantAdmin('docs.index',['title'=>__('panel.docs.title'),'guides'=>$guides,'guide'=>$guide,'search'=>$search,'docsUrl'=>admin_url('docs')]);
    }
}
