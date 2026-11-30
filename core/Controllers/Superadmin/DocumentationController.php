<?php
namespace Screenart\Musedock\Controllers\Superadmin;

use Screenart\Musedock\View;
use Screenart\Musedock\Security\Content\Access;
use Screenart\Musedock\Services\Panel\InternalDocs;

final class DocumentationController
{
    use \Screenart\Musedock\Traits\RequiresPermission;
    public function index($slug=null)
    {
        $this->requireSuperAdmin();
        Access::actor(null);header('Cache-Control: private, no-store');
        $search=is_string($_GET['q']??null)?mb_substr(trim($_GET['q']),0,100):'';
        $guides=(new InternalDocs())->guides('superadmin',app_locale(),$slug===null?$search:'');$guide=null;
        if($slug!==null) { foreach($guides as $entry) if($entry['slug']===$slug)$guide=$entry;if(!$guide) Access::deny(404); }
        return View::renderSuperadmin('docs.index',['title'=>__('panel.docs.title'),'guides'=>$guides,'guide'=>$guide,'search'=>$search,'docsUrl'=>'/musedock/docs']);
    }
}
