<?php
namespace Screenart\Musedock\Security;

use Screenart\Musedock\Security\Content\Access;
use Screenart\Musedock\Security\Content\BlogAccess;

/** A second gate for legacy admin routes which declare only the auth middleware. */
final class PanelAccess
{
    private static function restricted(): bool
    {
        if(BlogAccess::ownOnly()) return true;
        $actor=SessionSecurity::getAuthenticatedUser();if(($actor['type']??'')!=='admin') return false;
        if(\Screenart\Musedock\Helpers\PermissionHelper::isTenantRootAdmin((int)$actor['id'],(int)tenant_id())) return false;
        static $cache=[];$tenant=(int)tenant_id();$id=(int)$actor['id'];$key=$tenant.':'.$id;
        if(array_key_exists($key,$cache)) return $cache[$key];
        $q=\Screenart\Musedock\Database::connect()->prepare("SELECT r.slug,r.is_system FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_type='admin' AND ur.user_id=? AND (ur.tenant_id=? OR ur.tenant_id IS NULL) AND r.tenant_id=?");$q->execute([$id,$tenant,$tenant]);$roles=$q->fetchAll(\PDO::FETCH_ASSOC);
        $restricted=(bool)$roles;
        foreach($roles as $role) if(!(int)$role['is_system']||!in_array($role['slug'],['editor','redactor','colaborador'],true)) $restricted=false;
        return $cache[$key]=$restricted;
    }
    public static function allows(string $url,?string $declared=null): bool
    {
        if($declared && !userCan($declared)) return false;
        $path=(string)parse_url($url,PHP_URL_PATH);$base='/'.trim(admin_path(),'/');
        if($path==='#'||$path==='/#'||$path==='') return true;
        if($path!==$base&&!str_starts_with($path,$base.'/')) return !self::restricted();
        $relative=trim(substr($path,strlen($base)),'/');
        if(preg_match('#^(profile|avatar|logout|docs)(/|$)#',$relative)) return true;
        if($relative===''||$relative==='dashboard'||$relative==='changelog') return true;
        if(preg_match('#^blog/(categories|tags)(/|$)#',$relative,$m)) return userCan('blog.'.$m[1].'.create');
        if(str_starts_with($relative,'blog/posts')) return userCan('blog.view');
        if(str_starts_with($relative,'blog/comments')) return !BlogAccess::ownOnly()&&userCan('blog.view');
        if($relative==='mcp'||str_starts_with($relative,'mcp/')) return userCan('mcp.connect')||userCan('settings.edit');
        if(preg_match('#^(media|image-gallery)(/|$)#',$relative,$m)) return $m[1]==='media'?(userCan('media.manage')||userCan('media.view.own')||userCan('media.upload')):(userCan('image_gallery.view')||userCan('image_gallery.view.own'));
        // Tienda: sus ajustes guardan las claves de Stripe del sitio (auditoría 2026-11-30)
        if($relative==='shop/settings'||str_starts_with($relative,'shop/settings/')) return userCan('settings.edit');
        $section=explode('/',$relative)[0];
        $required=match($section) {
            'users','website-users'=>'users.view','roles'=>'roles.view','settings','mcp','ai'=>'settings.view','themes','widgets'=>'appearance.themes','plugins','plugin-store','modules'=>'modules.manage',
            'pages','collections'=>'pages.view','menus'=>'appearance.menus','logs'=>'logs.view',default=>null,
        };
        if($required!==null) return userCan($required);
        // Own-content accounts have no implicit access to an unmapped plugin or CMS tool.
        return !self::restricted() || ($declared!==null && userCan($declared));
    }
    public static function enforce(): void
    {
        if(isset($_SESSION['super_admin'])) return;
        if(!self::allows($_SERVER['REQUEST_URI']??'')) Access::deny();
        if(BlogAccess::ownOnly()) {
            $path=rtrim((string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH),'/');$base='/'.trim(admin_path(),'/');
            if($path===$base||$path===$base.'/dashboard') { header('Location: '.admin_url('blog/posts'));exit; }
        }
    }
}
