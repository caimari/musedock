<?php
namespace Screenart\Musedock\Helpers {
    // Explicit fixture role: page editor with no permission to read the blog.
    final class PermissionHelper {
        public static function isTenantRootAdmin($id,$site){return false;}
        public static function userCan($id,$permission,$site,$type){return $id===11&&$site===1&&in_array($permission,['mcp.connect','pages.view','pages.create','pages.edit'],true);}
    }
}
namespace {
    require __DIR__.'/bootstrap.php';
    use Screenart\Musedock\Services\Mcp\Direct\{Content,Tools,Store,Policy};
    $db=editorialFixture();$content=new Content($db);$store=new Store(new \PDO('sqlite::memory:'));$tools=new Tools($store,$content);
    $scopes=[Policy::READ,Policy::PAGES_READ,Policy::PAGES_EDIT,Policy::PAGES_PUBLISH,Policy::APPROVE];
    $r=['id'=>'tenant:1','name'=>'Page site','url'=>'https://a.example/mcp','enabled'=>true,'allow_drafts'=>true,'allow_publishing'=>true,'allow_mcp_approval'=>true,'revision'=>1];
    $c=['id'=>'pages-client','resource'=>'tenant:1','enabled'=>true,'revision'=>1,'scopes'=>$scopes];$g=['id'=>'page-grant','resource'=>'tenant:1','client'=>'pages-client','actor'=>11,'active'=>true,'revision'=>1,'resource_revision'=>1,'scopes'=>$scopes];
    $store->putResource($r);$store->putClient($c);$store->putGrant($g);$auth=['resource'=>$r,'client'=>$c,'grant'=>$g];
    foreach(['list_pages','get_request_status','create_page','publish_page','approve_request'] as $tool)if(!$tools->permitted($tool,$auth))throw new \RuntimeException('Page-only editor denied '.$tool);
    foreach(['list_posts','get_post','list_categories','list_collections'] as $tool)if($tools->permitted($tool,$auth))throw new \RuntimeException('Blog permission leaked through connection '.$tool);
    if(!$content->actorCanConnect('tenant:1',11)||$content->actorCanConnect('tenant:3',11))throw new \RuntimeException('Connection ownership');
    $request=$tools->call('create_page',$auth,['title'=>'Own pages only','slug'=>'own-pages-only','idempotency_key'=>'pages-only-create','apply'=>true]);
    $tools->decide('tenant:1',$request['request_id'],11,true);$status=$tools->call('get_request_status',$auth,['request_id'=>$request['request_id']]);
    if($status['status']!=='completed')throw new \RuntimeException('Page-only approval/status failed');
    echo "PASS: page-only MCP editor connects, creates, approves and polls pages without access to blog posts, categories, collections or another site.\n";
}
