<?php
namespace Screenart\Musedock\Services\Panel;

use PDO;
use Screenart\Musedock\Database;
use Screenart\Musedock\Helpers\PermissionHelper;
use Screenart\Musedock\Security\Content\Access;
use Screenart\Musedock\Security\Content\BlogAccess;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Services\Notifications\NotificationCenter;

final class PostReview
{
    public static function canPublish(): bool
    {
        if(userCan('blog.publish')) return true;
        return self::legacyPublishing((int)tenant_id()) && (userCan('blog.edit')||userCan('blog.edit.all'));
    }
    private static function legacyPublishing(int $tenant): bool
    {
        // Rolling deployment compatibility only, until this tenant is backfilled.
        $q=Database::connect()->prepare("SELECT 1 FROM permissions WHERE (tenant_id=? OR tenant_id IS NULL) AND slug='blog.publish'");$q->execute([$tenant]);return !$q->fetchColumn();
    }
    public static function canPublishFor(int $tenant,int $id): bool
    {
        if($id<1) return false;
        $row=(new PanelAccounts(Database::connect()))->find($tenant,$id);
        return $row && PanelAccounts::active($row) && (PermissionHelper::isTenantRootAdmin($id,$tenant)||PermissionHelper::userCan($id,'blog.publish',$tenant,'admin')||(self::legacyPublishing($tenant)&&(PermissionHelper::userCan($id,'blog.edit',$tenant,'admin')||PermissionHelper::userCan($id,'blog.edit.all',$tenant,'admin'))));
    }
    public static function assertWritable(array $row): void
    {
        if(!self::canPublish()&&in_array($row['status']??'',['published','scheduled'],true)) Access::deny();
    }
    public static function prepare(array $data,?array $current=null): array
    {
        if($current) self::assertWritable($current);
        $status=$data['status']??($current['status']??(self::canPublish()?'published':'pending'));
        if(!is_string($status)||!in_array($status,['draft','pending','published','trash'],true)) $status=self::canPublish()?'draft':'pending';
        if($status==='trash'&&($current['status']??null)!=='trash'&&!userCan('blog.delete')) Access::deny();
        if(!self::canPublish()) {
            $status=in_array($status,['draft','trash'],true)?$status:'pending';
            // A pending/draft submission cannot carry a scheduled publication.
            $data['published_at']=null;
        }
        $data['status']=$status;
        unset($data['review_note']);
        if($status==='published') $data['review_note']=null;
        return $data;
    }
    public static function pendingCount(): int
    {
        $q=\Blog\Models\BlogPost::query()->where('tenant_id',(int)tenant_id())->where('status','pending')->whereNull('deleted_at');BlogAccess::scope($q);return $q->count();
    }
    public static function afterSaved(int $tenant,int $id,?string $previous,string $status): void
    {
        if($status!=='pending'||$previous==='pending') return;
        try {
            $db=Database::connect();$q=$db->prepare('SELECT title FROM blog_posts WHERE id=? AND tenant_id=?');$q->execute([$id,$tenant]);$title=(string)$q->fetchColumn();
            $q=$db->prepare('SELECT id,email,name,panel_status,is_root_admin FROM admins WHERE tenant_id=?');$q->execute([$tenant]);$recipients=[];
            foreach($q->fetchAll(PDO::FETCH_ASSOC) as $admin) {
                $adminId=(int)$admin['id'];
                if(PanelAccounts::active($admin)&&((int)$admin['is_root_admin']||((PermissionHelper::userCan($adminId,'blog.edit.all',$tenant,'admin')||PermissionHelper::userCan($adminId,'blog.edit',$tenant,'admin'))&&self::canPublishFor($tenant,$adminId)))) $recipients[]=$admin;
            }
            $messages=[];
            foreach(['es','en'] as $locale) {
                $labels=json_decode(file_get_contents(dirname(__DIR__,3).'/lang/tenant/'.$locale.'.json'),true);
                $subject=$labels['panel']['review']['notification'];
                $messages[$locale]=['subject'=>$subject,'html'=>'<p>'.htmlspecialchars($title,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').'</p>','text'=>$title];
            }
            NotificationCenter::sendTenant('blog_review',$tenant,$recipients,$messages,['post_id'=>$id]);
        } catch(\Throwable $e) { error_log('Editorial review notification failed: '.get_class($e)); }
    }
    public static function moderate(int $id,string $action,mixed $note): void
    {
        BlogAccess::authorize('blog.edit',$id,true);
        if(!self::canPublish()||!in_array($action,['publish','return'],true)||!is_string($note)||mb_strlen($note)>2000) Access::deny();
        $db=Database::connect();$tenant=(int)tenant_id();$db->beginTransaction();
        try {
            $q=$db->prepare('SELECT * FROM blog_posts WHERE id=? AND tenant_id=? AND deleted_at IS NULL FOR UPDATE');$q->execute([$id,$tenant]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row||$row['status']!=='pending') { $db->rollBack();Access::deny(409); }
            BlogAccess::authorize('blog.edit',$id);
            $db->prepare('UPDATE blog_posts SET status=?,review_note=?,published_at=?,updated_at=CURRENT_TIMESTAMP WHERE id=? AND tenant_id=?')->execute([$action==='publish'?'published':'draft',$action==='return'?strip_tags($note):null,$action==='publish'?date('Y-m-d H:i:s'):null,$id,$tenant]);
            $db->commit();
            \Screenart\Musedock\Services\BlogPreview::statusChanged($id,$action==='publish'?'published':'draft');
            \Blog\Controllers\Frontend\FeedController::invalidateCache($tenant);\Blog\Controllers\Frontend\SitemapController::invalidateCache($tenant);\Screenart\Musedock\Cache\HtmlCache::purgeSite($tenant);
        } catch(\Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
    }
}
