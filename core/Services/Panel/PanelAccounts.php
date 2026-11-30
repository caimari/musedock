<?php
namespace Screenart\Musedock\Services\Panel;

use PDO;
use InvalidArgumentException;
use Screenart\Musedock\Helpers\PermissionHelper;
use Screenart\Musedock\Mail\Mailer;

/** Tenant panel identities. Web users and Members are never written here. */
final class PanelAccounts
{
    public function __construct(private PDO $db) {}

    public function find(int $tenant,int $id,bool $lock=false): ?array
    {
        $q=$this->db->prepare('SELECT * FROM admins WHERE tenant_id=? AND id=?'.($lock?' FOR UPDATE':''));$q->execute([$tenant,$id]);
        return $q->fetch(PDO::FETCH_ASSOC)?:null;
    }

    public static function active(array $row): bool { return ($row['panel_status']??'active')==='active'; }

    public function roles(int $tenant): array
    {
        $q=$this->db->prepare('SELECT id,name,slug,is_system FROM roles WHERE tenant_id=? ORDER BY id');$q->execute([$tenant]);return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function userRoles(int $tenant,int $id): array
    {
        $q=$this->db->prepare("SELECT r.id,r.name,r.slug,r.is_system FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=? AND (ur.user_type='admin' OR ur.user_type IS NULL) AND (ur.tenant_id=? OR ur.tenant_id IS NULL) AND (r.tenant_id=? OR r.tenant_id IS NULL)");$q->execute([$id,$tenant,$tenant]);return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function direct(int $tenant,int $id): array
    {
        $q=$this->db->prepare('SELECT DISTINCT permission_slug FROM user_permissions WHERE (tenant_id=? OR tenant_id IS NULL) AND user_id=?');$q->execute([$tenant,$id]);return $q->fetchAll(PDO::FETCH_COLUMN);
    }

    private function validate(array $input): array
    {
        $name=$input['name']??null;$email=$input['email']??null;
        if(!is_string($name)||trim($name)===''||mb_strlen($name)>255||!is_string($email)||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('panel.error.identity');
        return ['name'=>trim($name),'email'=>strtolower(trim($email))];
    }

    private function duplicate(string $email,int $except=0): void
    {
        // admins.email is globally unique in existing installations.
        $q=$this->db->prepare('SELECT 1 FROM admins WHERE LOWER(email)=? AND id<>?');$q->execute([$email,$except]);
        if($q->fetchColumn()) throw new InvalidArgumentException('panel.error.email');
    }

    private function assign(int $tenant,int $id,mixed $ids,array $actor): void
    {
        if(!is_array($ids)||!$ids||count($ids)>20) throw new InvalidArgumentException('panel.error.role');
        foreach($ids as $role) if(!is_scalar($role)||!ctype_digit((string)$role)) throw new InvalidArgumentException('panel.error.role');
        $ids=array_unique($ids);
        foreach($ids as $role) {
            if(!is_scalar($role)||!ctype_digit((string)$role)) throw new InvalidArgumentException('panel.error.role');
            $q=$this->db->prepare("SELECT 1 FROM roles r WHERE id=? AND (tenant_id=? OR (tenant_id IS NULL AND EXISTS(SELECT 1 FROM user_roles ur WHERE ur.role_id=r.id AND ur.user_id=? AND (ur.user_type='admin' OR ur.user_type IS NULL) AND (ur.tenant_id=? OR ur.tenant_id IS NULL))))");$q->execute([$role,$tenant,$id,$tenant]);
            if(!$q->fetchColumn()) throw new InvalidArgumentException('panel.error.role');
            $q=$this->db->prepare('SELECT slug FROM roles WHERE id=?');$q->execute([$role]);
            if($q->fetchColumn()==='admin' && !PanelAccountSecurity::root($actor,$tenant) && !(($actor['type']??'')==='admin' && PermissionCatalog::administrator((int)$actor['id'],$tenant)))throw new InvalidArgumentException('panel.error.protected');
            if(!PanelAccountSecurity::root($actor,$tenant)) {
                $q=$this->db->prepare('SELECT p.slug FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?');$q->execute([$role]);
                foreach($q->fetchAll(PDO::FETCH_COLUMN) as $slug) if(!PanelAccountSecurity::can($actor,$slug,$tenant)) throw new InvalidArgumentException('panel.error.role');
            }
        }
        PanelAccountSecurity::preserveUntypedOther($this->db,$tenant,$id,'admin');
        $this->db->prepare("DELETE FROM user_roles WHERE user_id=? AND (tenant_id=? OR tenant_id IS NULL) AND (user_type='admin' OR user_type IS NULL) AND role_id IN (SELECT id FROM roles WHERE tenant_id=? OR tenant_id IS NULL)")->execute([$id,$tenant,$tenant]);
        foreach($ids as $role) $this->db->prepare("INSERT INTO user_roles(user_id,user_type,role_id,tenant_id) VALUES(?,'admin',?,?)")->execute([$id,$role,$tenant]);
    }

    public function invite(int $tenant,array $input,array $actor): array
    {
        $data=$this->validate($input);
        $this->db->beginTransaction();
        try {
            $this->lockTenant($tenant);$this->duplicate($data['email']);
            $pg=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql';
            $q=$this->db->prepare("INSERT INTO admins(tenant_id,name,email,password,is_root_admin,panel_status) VALUES(?,?,?,?,0,'invited')".($pg?' RETURNING id':''));
            $q->execute([$tenant,$data['name'],$data['email'],password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)]);
            $id=$pg?(int)$q->fetchColumn():(int)$this->db->lastInsertId();
            $this->assign($tenant,$id,$input['role_ids']??[],$actor);
            $token=$this->token($tenant,$id,$data['email']);
            $this->db->commit();
        } catch(\Throwable $e) { if($this->db->inTransaction())$this->db->rollBack();throw $e; }
        return ['id'=>$id,'sent'=>$this->sendInvitation($tenant,$data,$token)];
    }

    public function resend(int $tenant,int $id): bool
    {
        $this->db->beginTransaction();
        try {
            $row=$this->find($tenant,$id,true);
            if(!$row||($row['panel_status']??'')!=='invited') throw new InvalidArgumentException('panel.error.invitation');
            $token=$this->token($tenant,$id,$row['email']);$this->db->commit();
        } catch(\Throwable $e) { if($this->db->inTransaction())$this->db->rollBack();throw $e; }
        return $this->sendInvitation($tenant,$row,$token);
    }

    private function token(int $tenant,int $id,string $email): string
    {
        $token=bin2hex(random_bytes(32));
        $this->db->prepare("DELETE FROM password_resets WHERE tenant_id=? AND admin_id=? AND purpose='panel_invitation'")->execute([$tenant,$id]);
        $this->db->prepare("INSERT INTO password_resets(email,token,purpose,tenant_id,admin_id,created_at,expires_at) VALUES(?,?,'panel_invitation',?,?,?,?)")
            ->execute([$email,hash('sha256',$token),$tenant,$id,gmdate('Y-m-d H:i:s'),gmdate('Y-m-d H:i:s',time()+72*3600)]);
        return $token;
    }

    private function sendInvitation(int $tenant,array $data,string $token): bool
    {
        $q=$this->db->prepare('SELECT domain,admin_path,name FROM tenants WHERE id=?');$q->execute([$tenant]);$site=$q->fetch(PDO::FETCH_ASSOC);
        $domain=(string)($site['domain']??'');$path=trim((string)($site['admin_path']??'admin'),'/');
        if(!preg_match('/^[a-z0-9.-]+$/Di',$domain)||!preg_match('/^[a-z0-9_-]+$/Di',$path)) return false;
        $url='https://'.$domain.'/'.$path.'/invitation/'.$token;
        $text=__('panel.invitation.email',['name'=>$data['name'],'site'=>$site['name'],'url'=>$url]);
        $html='<p>'.nl2br(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8')).'</p><p><a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'">'.htmlspecialchars(__('panel.invitation.accept'),ENT_QUOTES,'UTF-8').'</a></p>';
        ob_start();
        try { return Mailer::send($data['email'],__('panel.invitation.subject',['site'=>$site['name']]),$html,$text,null,null,$tenant); }
        finally { ob_end_clean(); }
    }

    public function accept(int $tenant,string $token,mixed $password,mixed $confirm): void
    {
        if(!preg_match('/^[a-f0-9]{64}$/D',$token)||!is_string($password)||strlen($password)<12||strlen($password)>4096||$password!==$confirm) throw new InvalidArgumentException('panel.error.password');
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare("SELECT * FROM password_resets WHERE token=? AND tenant_id=? AND purpose='panel_invitation' AND expires_at>? FOR UPDATE");$q->execute([hash('sha256',$token),$tenant,gmdate('Y-m-d H:i:s')]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if(!$row) throw new InvalidArgumentException('panel.error.invitation');
            $admin=$this->find($tenant,(int)$row['admin_id'],true);
            if(!$admin||$admin['panel_status']!=='invited'||$admin['email']!==$row['email']) throw new InvalidArgumentException('panel.error.invitation');
            $this->db->prepare("UPDATE admins SET password=?,panel_status='active',updated_at=CURRENT_TIMESTAMP WHERE id=? AND tenant_id=?")->execute([password_hash($password,PASSWORD_DEFAULT),$admin['id'],$tenant]);
            $this->db->prepare('DELETE FROM password_resets WHERE id=?')->execute([$row['id']]);$this->db->commit();
        } catch(\Throwable $e) { if($this->db->inTransaction())$this->db->rollBack();throw $e; }
    }

    public function update(int $tenant,int $id,array $input,array $actor,?array $avatarUpload=null): void
    {
        $data=$this->validate($input);$newAvatar=null;$committed=false;$this->db->beginTransaction();
        try {
            $this->lockTenant($tenant);$row=$this->find($tenant,$id,true);
            if(!$row) throw new InvalidArgumentException('panel.error.not_found');
            $self=($actor['type']??'')==='admin'&&(int)$actor['id']===$id;
            $root=PanelAccountSecurity::root($actor,$tenant);
            PanelAccountSecurity::assertHierarchy($this->db,$tenant,$row,$actor);
            if(!$self&&!$root&&$data['email']!==strtolower($row['email'])) throw new InvalidArgumentException('panel.error.protected');
            if((int)$row['is_root_admin']&&!$root) throw new InvalidArgumentException('panel.error.protected');
            if($self&&$data['email']!==strtolower($row['email'])&&(!is_string($input['current_password']??null)||!password_verify($input['current_password'],$row['password']))) throw new InvalidArgumentException('panel.error.current_password');
            $this->duplicate($data['email'],$id);
            if($self||(int)$row['is_root_admin']) {
                // Keep own and last root access unchanged; profile fields remain editable.
                $roles=array_map('intval',array_column($this->userRoles($tenant,$id),'id'));$posted=array_map('intval',is_array($input['role_ids']??null)?$input['role_ids']:[]);sort($roles);sort($posted);
                if($roles!==$posted) throw new InvalidArgumentException('panel.error.protected');
            } else {
                // Never leave the site without an administrator.
                if(!(int)$row['is_root_admin']&&$this->isLastAdmin($tenant,$id)&&!$this->keepsAdminRole($tenant,is_array($input['role_ids']??null)?$input['role_ids']:[])) throw new InvalidArgumentException('panel.error.last_admin');
                $this->assign($tenant,$id,$input['role_ids']??[],$actor);
            }
            foreach(['bio'=>10000,'author_slug'=>180,'social_twitter'=>500,'social_linkedin'=>500,'social_github'=>500,'social_website'=>500] as $key=>$max) {
                $value=$input[$key]??'';
                if(!is_string($value)||mb_strlen($value)>$max) throw new InvalidArgumentException('panel.error.profile');
                if($key==='author_slug'&&$value!==''&&!preg_match('/^[a-z0-9][a-z0-9-]*$/D',$value)) throw new InvalidArgumentException('panel.error.profile');
                if(($key==='avatar'||str_starts_with($key,'social_'))&&$value!==''&&!preg_match('#^/(?!/)#',$value)&&(!filter_var($value,FILTER_VALIDATE_URL)||!in_array(strtolower(parse_url($value,PHP_URL_SCHEME)??''),['http','https'],true))) throw new InvalidArgumentException('panel.error.profile');
                $data[$key]=$value?:null;
            }
            if(!empty($data['author_slug'])) {
                $q=$this->db->prepare('SELECT 1 FROM admins WHERE tenant_id=? AND author_slug=? AND id<>?');$q->execute([$tenant,$data['author_slug'],$id]);if($q->fetchColumn()) throw new InvalidArgumentException('panel.error.profile');
            }
            $data['author_page_enabled']=empty($input['author_page_enabled'])?0:1;
            if($data['author_page_enabled']&&empty($data['author_slug'])) $data['author_slug']=\Screenart\Musedock\Models\Admin::generateSlug(mb_substr($data['name'],0,150),$tenant);
            $data['avatar']=($input['remove_avatar']??'')==='1'?null:($row['avatar']??null);
            if($avatarUpload!==null&&($avatarUpload['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE) $data['avatar']=$newAvatar=AvatarUpload::store($avatarUpload,$id);
            $this->db->prepare('UPDATE admins SET '.implode(',',array_map(fn($k)=>$k.'=?',array_keys($data))).',updated_at=CURRENT_TIMESTAMP WHERE id=? AND tenant_id=?')->execute(array_merge(array_values($data),[$id,$tenant]));
            if(!$self) $this->flags($tenant,$id,$input,$actor);
            $emailChanged=$data['email']!==strtolower($row['email']);
            if($emailChanged) PanelAccountSecurity::revoke($this->db,$tenant,$row);
            $this->db->commit();$committed=true;PermissionHelper::clearCache();
            \Screenart\Musedock\Security\SessionSecurity::clearAuthenticationCache();
            if(($row['avatar']??null)&&$row['avatar']!==$data['avatar']) {
                $q=$this->db->prepare('SELECT 1 FROM admins WHERE avatar=?');$q->execute([$row['avatar']]);
                if(!$q->fetchColumn()) AvatarUpload::discard($row['avatar']);
            }
            if($emailChanged) PanelAccountSecurity::emailChanged($tenant,$row['email']);
            if($self&&$emailChanged) unset($_SESSION['admin']);
            if($self&&!$emailChanged) { $_SESSION['admin']['avatar']=$data['avatar'];$_SESSION['admin']['name']=$data['name'];$_SESSION['admin']['email']=$data['email']; }
        } catch(\Throwable $e) { if($this->db->inTransaction())$this->db->rollBack();if($newAvatar&&!$committed) AvatarUpload::discard($newAvatar);throw $e; }
    }

    private function flags(int $tenant,int $id,array $input,array $actor): void
    {
        $direct=$this->direct($tenant,$id);
        foreach(['can_publish'=>['blog.publish'],'can_create_terms'=>['blog.categories.create','blog.tags.create']] as $key=>$slugs) foreach($slugs as $slug) {
            $enabled=($input[$key]??'')==='1';
            if($enabled&&!PanelAccountSecurity::can($actor,$slug,$tenant)) throw new InvalidArgumentException('panel.error.protected');
            if($enabled&&!in_array($slug,$direct,true)) $this->db->prepare('INSERT INTO user_permissions(user_id,tenant_id,permission_slug,granted_by) VALUES(?,?,?,?)')->execute([$id,$tenant,$slug,($actor['type']??'')==='admin'?$actor['id']:null]);
            if(!$enabled) $this->db->prepare('DELETE FROM user_permissions WHERE user_id=? AND (tenant_id=? OR tenant_id IS NULL) AND permission_slug=?')->execute([$id,$tenant,$slug]);
        }
    }

    public function setActive(int $tenant,int $id,bool $active,array $actor): void
    {
        $this->db->beginTransaction();
        try {
            $this->lockTenant($tenant);$row=$this->find($tenant,$id,true);
            if(!$row) throw new InvalidArgumentException('panel.error.not_found');
            $self=($actor['type']??'')==='admin'&&(int)$actor['id']===$id;
            PanelAccountSecurity::assertHierarchy($this->db,$tenant,$row,$actor);
            if($self||(int)$row['is_root_admin']) throw new InvalidArgumentException('panel.error.protected');
            if(!$active&&$this->isLastAdmin($tenant,$id)) throw new InvalidArgumentException('panel.error.last_admin');
            if($active&&$row['panel_status']==='invited') throw new InvalidArgumentException('panel.error.invitation');
            $this->db->prepare('UPDATE admins SET panel_status=?,updated_at=CURRENT_TIMESTAMP WHERE id=? AND tenant_id=?')->execute([$active?'active':'disabled',$id,$tenant]);
            PanelAccountSecurity::revoke($this->db,$tenant,$row);
            \Screenart\Musedock\Security\SessionSecurity::clearAuthenticationCache();
            $this->db->commit();
        } catch(\Throwable $e) { if($this->db->inTransaction())$this->db->rollBack();throw $e; }
    }

    /** True when the account is an administrator (principal or with the Admin role) and no other active administrator remains. */
    public function isLastAdmin(int $tenant,int $id): bool
    {
        $admin="(a.is_root_admin=1 OR EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=a.id AND (ur.user_type='admin' OR ur.user_type IS NULL) AND (ur.tenant_id=a.tenant_id OR ur.tenant_id IS NULL) AND (r.tenant_id=a.tenant_id OR r.tenant_id IS NULL) AND r.slug='admin'))";
        $q=$this->db->prepare("SELECT 1 FROM admins a WHERE a.tenant_id=? AND a.id=? AND $admin");$q->execute([$tenant,$id]);
        if(!$q->fetchColumn()) return false;
        $q=$this->db->prepare("SELECT 1 FROM admins a WHERE a.tenant_id=? AND a.id<>? AND a.panel_status='active' AND $admin");$q->execute([$tenant,$id]);
        return !$q->fetchColumn();
    }

    /** Whether the posted role ids keep the Admin role of this site. */
    private function keepsAdminRole(int $tenant,array $roleIds): bool
    {
        $ids=array_values(array_filter(array_map('intval',$roleIds)));
        if(!$ids) return false;
        $q=$this->db->prepare("SELECT 1 FROM roles WHERE slug='admin' AND (tenant_id=? OR tenant_id IS NULL) AND id IN (".implode(',',array_fill(0,count($ids),'?')).")");
        $q->execute(array_merge([$tenant],$ids));return (bool)$q->fetchColumn();
    }

    private function hasOtherRoot(int $tenant,int $id): bool
    {
        $q=$this->db->prepare("SELECT 1 FROM admins WHERE tenant_id=? AND id<>? AND is_root_admin=1 AND panel_status='active'");$q->execute([$tenant,$id]);return (bool)$q->fetchColumn();
    }
    private function lockTenant(int $tenant): void
    {
        $q=$this->db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$q->execute([$tenant]);if(!$q->fetchColumn()) throw new InvalidArgumentException('panel.error.not_found');
    }
}
