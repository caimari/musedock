<?php
namespace Screenart\Musedock\Controllers\Tenant;

use PDO;
use Screenart\Musedock\Database;
use Screenart\Musedock\View;
use Screenart\Musedock\Security\Content\Access;
use Screenart\Musedock\Services\Panel\PanelAccounts;
use Screenart\Musedock\Services\Panel\PostAuthorship;

class UserController
{
    private function access(string $permission,bool $write=false): array { return Access::permission($permission,(int)tenant_id(),$write); }
    private function accounts(): PanelAccounts { return new PanelAccounts(Database::connect()); }
    private function go(string $path,string $message,string $type='success'): never
    {
        flash($type,__($message));header('Location: '.admin_url($path));exit;
    }
    private function failure(\Throwable $e,string $path): never
    {
        $key=$e instanceof \InvalidArgumentException?$e->getMessage():'panel.error.save';
        if(!$e instanceof \InvalidArgumentException) error_log('Panel account operation failed: '.get_class($e));
        $this->go($path,$key,'error');
    }
    public function index()
    {
        $this->access('users.view');$tenant=(int)tenant_id();
        $q=Database::connect()->prepare('SELECT id,name,email,avatar,is_root_admin,panel_status,created_at FROM admins WHERE tenant_id=? ORDER BY name,id');$q->execute([$tenant]);$users=$q->fetchAll(PDO::FETCH_ASSOC);
        foreach($users as &$user) $user['roles']=$this->accounts()->userRoles($tenant,(int)$user['id']);unset($user);
        return View::renderTenantAdmin('users.index',['title'=>__('panel.users.title'),'users'=>$users]);
    }
    public function create()
    {
        $this->access('users.create');return View::renderTenantAdmin('users.create',['title'=>__('panel.users.invite'),'roles'=>$this->accounts()->roles((int)tenant_id())]);
    }
    public function website()
    {
        $this->access('users.view');
        $q=Database::connect()->prepare('SELECT id,name,email,created_at FROM users WHERE tenant_id=? ORDER BY id');$q->execute([(int)tenant_id()]);
        return View::renderTenantAdmin('users.website',['title'=>__('panel.users.website'),'users'=>$q->fetchAll(PDO::FETCH_ASSOC)]);
    }
    public function store()
    {
        $actor=$this->access('users.create',true);
        try { $result=$this->accounts()->invite((int)tenant_id(),$_POST,$actor); }
        catch(\Throwable $e) { $this->failure($e,'users/create'); }
        $this->go('users/'.$result['id'].'/edit',$result['sent']?'panel.invitation.sent':'panel.invitation.failed',$result['sent']?'success':'warning');
    }
    public function edit($id)
    {
        $actor=$this->access('users.edit');$tenant=(int)tenant_id();$user=$this->accounts()->find($tenant,(int)$id);
        if(!$user) Access::deny(404);
        return View::renderTenantAdmin('users.edit',['title'=>__('panel.users.edit'),'user'=>$user,'roles'=>array_values(array_column(array_merge($this->accounts()->roles($tenant),$this->accounts()->userRoles($tenant,(int)$id)),null,'id')),'selectedRoles'=>array_column($this->accounts()->userRoles($tenant,(int)$id),'id'),'direct'=>$this->accounts()->direct($tenant,(int)$id),'self'=>($actor['type']??'')==='admin'&&(int)$actor['id']===(int)$id,'lastAdmin'=>$this->accounts()->isLastAdmin($tenant,(int)$id),'principal'=>(int)$user['is_root_admin']===1]);
    }
    public function update($id)
    {
        $actor=$this->access('users.edit',true);
        try { $this->accounts()->update((int)tenant_id(),(int)$id,$_POST,$actor,$_FILES['avatar_file']??null); }
        catch(\Throwable $e) { $this->failure($e,'users/'.(int)$id.'/edit'); }
        $this->go('users/'.(int)$id.'/edit','panel.users.saved');
    }
    public function toggle($id)
    {
        $actor=$this->access('users.delete',true);
        try { $this->accounts()->setActive((int)tenant_id(),(int)$id,($_POST['active']??'')==='1',$actor); }
        catch(\Throwable $e) { $this->failure($e,'users'); }
        $this->go('users','panel.users.saved');
    }
    public function resend($id)
    {
        $this->access('users.create',true);
        try { $sent=$this->accounts()->resend((int)tenant_id(),(int)$id); }
        catch(\Throwable $e) { $this->failure($e,'users'); }
        $this->go('users/'.(int)$id.'/edit',$sent?'panel.invitation.sent':'panel.invitation.failed',$sent?'success':'warning');
    }
    public function posts($id)
    {
        $this->access('users.edit');$this->access('blog.edit.all');$tenant=(int)tenant_id();$service=new PostAuthorship(Database::connect());
        try { $service->target($tenant,$id); } catch(\InvalidArgumentException $e) { Access::deny(404); }
        $q=Database::connect()->prepare('SELECT id,name FROM blog_categories WHERE tenant_id=? ORDER BY name');$q->execute([$tenant]);$categories=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=Database::connect()->prepare("SELECT DISTINCT p.user_id,p.user_type,CASE WHEN p.user_type='admin' THEN a.name WHEN p.user_type='superadmin' THEN s.name ELSE u.name END AS author_name FROM blog_posts p LEFT JOIN admins a ON a.id=p.user_id AND a.tenant_id=p.tenant_id LEFT JOIN super_admins s ON s.id=p.user_id LEFT JOIN users u ON u.id=p.user_id AND u.tenant_id=p.tenant_id WHERE p.tenant_id=? ORDER BY p.user_type,author_name,p.user_id");$q->execute([$tenant]);$sources=$q->fetchAll(PDO::FETCH_ASSOC);
        return View::renderTenantAdmin('users.posts',['title'=>__('panel.author.assign'),'target'=>$this->accounts()->find($tenant,(int)$id),'categories'=>$categories,'sources'=>$sources,'preview'=>$_SESSION['post_assignment'][(int)$id]??null]);
    }
    public function previewPosts($id)
    {
        $this->access('users.edit',true);$this->access('blog.edit.all');$tenant=(int)tenant_id();$service=new PostAuthorship(Database::connect());
        try { $filter=$service->filter($tenant,$_POST);$preview=$service->preview($tenant,(int)$id,$filter);$preview['nonce']=bin2hex(random_bytes(24));$_SESSION['post_assignment'][(int)$id]=$preview; }
        catch(\Throwable $e) { $this->failure($e,'users/'.(int)$id.'/posts'); }
        header('Location: '.admin_url('users/'.(int)$id.'/posts'));exit;
    }
    public function assignPosts($id)
    {
        $this->access('users.edit',true);$this->access('blog.edit.all');$tenant=(int)tenant_id();$preview=$_SESSION['post_assignment'][(int)$id]??[];
        if(!is_string($_POST['confirmation']??null)||empty($preview['nonce'])||!hash_equals($preview['nonce'],$_POST['confirmation'])) Access::deny(409);
        unset($_SESSION['post_assignment'][(int)$id]);
        try { $n=(new PostAuthorship(Database::connect()))->apply($preview,$tenant,(int)$id);\Screenart\Musedock\Cache\HtmlCache::purgeSite($tenant); }
        catch(\Throwable $e) { $this->failure($e,'users/'.(int)$id.'/posts'); }
        flash('success',__('panel.author.assigned',['count'=>$n]));header('Location: '.admin_url('users/'.(int)$id.'/posts'));exit;
    }
}
