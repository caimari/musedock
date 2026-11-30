<?php
namespace Screenart\Musedock\Security\Content;

use Screenart\Musedock\Database;
use Screenart\Musedock\Middlewares\ApiKeyAuth;
use Screenart\Musedock\Helpers\PermissionHelper;
use Screenart\Musedock\Services\Panel\PanelAccounts;

/** Keys with a panel principal retain that account's current tenant and own-content scope. */
final class ApiPostAccess
{
    public static function principal(): ?array
    {
        $key=ApiKeyAuth::key();
        if(!$key||$key->isSuperadmin()||(int)($key->user_id??0)===0) return null;
        $id=(int)$key->user_id;$tenant=(int)$key->tenant_id;
        $row=$id>0?(new PanelAccounts(Database::connect()))->find($tenant,$id):null;
        if(!$row||!PanelAccounts::active($row)) ApiKeyAuth::respond(403,'ACCOUNT_DISABLED','The panel account is not active.');
        return $row;
    }
    public static function ownId(): ?int
    {
        $row=self::principal();if(!$row) return null;$id=(int)$row['id'];$tenant=(int)$row['tenant_id'];
        if((int)$row['is_root_admin']||PermissionHelper::userCan($id,'blog.edit',$tenant,'admin')||PermissionHelper::userCan($id,'blog.edit.all',$tenant,'admin')) return null;
        return $id;
    }
    public static function assertPost(array $post): void
    {
        $id=self::ownId();
        if($id!==null&&((int)$post['user_id']!==$id||($post['user_type']??'')!=='admin')) ApiKeyAuth::respond(404,'NOT_FOUND','Post not found.');
    }
    public static function permission(string $slug): void
    {
        $row=self::principal();if(!$row) return;
        $required=match($slug){'posts.read'=>'blog.view','posts.create'=>'blog.create','posts.update'=>'blog.edit','posts.publish'=>'blog.publish','posts.delete'=>'blog.delete',
            'pages.read'=>'pages.view','pages.create'=>'pages.create','pages.update','pages.publish'=>'pages.edit','pages.delete'=>'pages.delete',
            'collections.read'=>['pages.view','blog.view'],'collections.create'=>['pages.create','pages.edit','blog.view'],
            'collections.update','collections.publish'=>['pages.edit','blog.view'],'collections.delete'=>['pages.delete','blog.view'],
            'categories.create'=>'blog.categories.create','categories.update'=>'blog.categories.edit','categories.delete'=>'blog.categories.delete','categories.read'=>'blog.categories.view',
            'tags.create'=>'blog.tags.create','tags.update'=>'blog.tags.edit','tags.delete'=>'blog.tags.delete','tags.read'=>'blog.tags.view',default=>str_starts_with($slug,'media.')?'media.manage':null};
        if($required===null) return;
        $id=(int)$row['id'];$tenant=(int)$row['tenant_id'];
        $allowed=true;
        foreach((array)$required as $permission) {
            if(!(int)$row['is_root_admin']&&!PermissionHelper::userCan($id,$permission,$tenant,'admin')) {$allowed=false;break;}
        }
        if($slug==='posts.update') $allowed=$allowed||PermissionHelper::userCan($id,'blog.edit.own',$tenant,'admin')||PermissionHelper::userCan($id,'blog.edit.all',$tenant,'admin');
        if(!$allowed) ApiKeyAuth::respond(403,'FORBIDDEN','The panel account no longer has this permission.');
    }
    public static function terms(array $input,int $tenant): void
    {
        if(!self::principal()) return;
        foreach(['categories'=>'blog_categories','tags'=>'blog_tags'] as $key=>$table) {
            $terms=$input[$key]??[];
            if(!is_array($terms)||count($terms)>100) ApiKeyAuth::respond(422,'VALIDATION_ERROR','Invalid taxonomy.');
            foreach($terms as $term) {
                if(!is_string($term)&&!is_int($term)) ApiKeyAuth::respond(422,'VALIDATION_ERROR','Invalid taxonomy.');
                if(is_numeric($term)) {
                    $q=Database::connect()->prepare('SELECT 1 FROM '.$table.' WHERE id=? AND tenant_id=?');$q->execute([(int)$term,$tenant]);
                    if(!$q->fetchColumn()) ApiKeyAuth::respond(404,'NOT_FOUND','Taxonomy not found.');
                } else {
                    $q=Database::connect()->prepare('SELECT 1 FROM '.$table.' WHERE tenant_id=? AND (LOWER(name)=LOWER(?) OR slug=?)');$q->execute([$tenant,$term,$term]);
                    if(!$q->fetchColumn()) self::permission($key.'.create');
                }
            }
        }
    }
}
