<?php
namespace Screenart\Musedock\Services\Panel;

use PDO;
use InvalidArgumentException;
use Screenart\Musedock\Helpers\PermissionHelper;

/** Validated updates from the legacy superadmin user screen. */
final class ManagedAccounts
{
    public function __construct(private PDO $db) {}
    public function update(int $id,string $type,array $input,array $actor): void
    {
        $table=match($type){'admin'=>'admins','user'=>'users','superadmin'=>'super_admins',default=>throw new InvalidArgumentException('panel.error.protected')};
        if(($actor['type']??'')!=='super_admin')throw new InvalidArgumentException('panel.error.protected');
        $root=PermissionHelper::isSuperAdminRoot((int)$actor['id']);
        $email=$input['email']??null;$name=$input['name']??null;$password=$input['password']??'';
        if(!is_string($email)||strlen($email)>254||!filter_var($email,FILTER_VALIDATE_EMAIL)||!is_string($name)||trim($name)===''||mb_strlen($name)>255||!is_string($password)||strlen($password)>4096)throw new InvalidArgumentException('panel.error.identity');
        $email=strtolower(trim($email));$this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM '.$table.' WHERE id=?');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);if(!$row)throw new InvalidArgumentException('panel.error.not_found');
            $tenant=$type==='superadmin'?null:($row['tenant_id']!==null?(int)$row['tenant_id']:null);
            if($tenant!==null){$q=$this->db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$q->execute([$tenant]);}
            $q=$this->db->prepare('SELECT * FROM '.$table.' WHERE id=? FOR UPDATE');$q->execute([$id]);$row=$q->fetch(PDO::FETCH_ASSOC);
            if($type!=='superadmin'&&array_key_exists('tenant_id',$input)&&(string)($input['tenant_id']??'')!==(string)($tenant??''))throw new InvalidArgumentException('panel.error.protected');
            $isRoot=$type==='superadmin'?(bool)($row['is_root']??false):($type==='admin'&&(bool)$row['is_root_admin']);
            $self=$type==='superadmin'&&(int)$actor['id']===$id;
            $emailChanged=strcasecmp($email,$row['email'])!==0;$passwordChanged=$password!==''&&!password_verify($password,$row['password']??'');
            if(!$root&&!$self&&($emailChanged||$passwordChanged))throw new InvalidArgumentException('panel.error.protected');
            if(!$root&&$isRoot)throw new InvalidArgumentException('panel.error.protected');
            if($self&&($emailChanged||$passwordChanged)&&(!is_string($input['current_password']??null)||!password_verify($input['current_password'],$row['password']??'')))throw new InvalidArgumentException('panel.error.current_password');
            if($passwordChanged&&strlen($password)<12)throw new InvalidArgumentException('panel.error.password');
            if(!$root) {
                if($type==='admin'&&$tenant!==null)PanelAccountSecurity::assertHierarchy($this->db,$tenant,$row,$actor);
                else {
                    $legacyType=$type==='superadmin'?'super_admin':$type;
                    $scope=$tenant===null?' AND p.tenant_id IS NULL':' AND (ur.tenant_id=? OR ur.tenant_id IS NULL) AND (p.tenant_id=? OR p.tenant_id IS NULL)';
                    $q=$this->db->prepare("SELECT DISTINCT p.slug FROM user_roles ur JOIN roles r ON r.id=ur.role_id JOIN role_permissions rp ON rp.role_id=r.id JOIN permissions p ON p.id=rp.permission_id WHERE ur.user_id=? AND (ur.user_type=? OR (ur.user_type IS NULL AND ?<>'super_admin'))".$scope);$q->execute($tenant===null?[$id,$legacyType,$legacyType]:[$id,$legacyType,$legacyType,$tenant,$tenant]);
                    foreach($q->fetchAll(PDO::FETCH_COLUMN) as $slug)if(!PermissionHelper::superAdminCan((int)$actor['id'],$slug))throw new InvalidArgumentException('panel.error.protected');
                }
            }
            foreach(['admins','users','super_admins'] as $checkTable){$q=$this->db->prepare('SELECT 1 FROM '.$checkTable.' WHERE LOWER(email)=? AND id<>?');$q->execute([$email,$checkTable===$table?$id:0]);if($q->fetchColumn())throw new InvalidArgumentException('panel.error.email');}
            $userType=$type==='superadmin'?'super_admin':$type;
            $q=$this->db->prepare("SELECT r.id FROM roles r JOIN user_roles ur ON ur.role_id=r.id WHERE ur.user_id=? AND (ur.user_type=? OR (ur.user_type IS NULL AND ?<>'super_admin')) AND (ur.tenant_id=? OR ur.tenant_id IS NULL) AND (r.tenant_id=? OR r.tenant_id IS NULL)");$q->execute([$id,$userType,$userType,$tenant,$tenant]);$oldRoles=array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));sort($oldRoles);
            $roles=$input['roles']??(!empty($input['roles_present'])?[]:$oldRoles);
            if(!is_array($roles)||count($roles)>20)throw new InvalidArgumentException('panel.error.role');
            foreach($roles as $rid)if(!is_scalar($rid)||!ctype_digit((string)$rid))throw new InvalidArgumentException('panel.error.role');$roles=array_values(array_unique(array_map('intval',$roles)));sort($roles);
            if(($self||$isRoot)&&$roles!==$oldRoles)throw new InvalidArgumentException('panel.error.protected');
            foreach($roles as $rid){$q=$this->db->prepare('SELECT tenant_id FROM roles WHERE id=?');$q->execute([$rid]);$role=$q->fetch(PDO::FETCH_ASSOC);
                if(!$role||($type==='superadmin'?$role['tenant_id']!==null:!(($role['tenant_id']!==null&&$tenant!==null&&(int)$role['tenant_id']===$tenant)||($role['tenant_id']===null&&in_array($rid,$oldRoles,true)))))throw new InvalidArgumentException('panel.error.role');
                $q=$this->db->prepare('SELECT p.slug FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND (p.tenant_id=? OR p.tenant_id IS NULL)');$q->execute([$rid,$tenant]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $slug)if(!$root&&!PermissionHelper::superAdminCan((int)$actor['id'],$slug))throw new InvalidArgumentException('panel.error.protected');
            }
            $permissions=$type==='admin'?($input['permissions']??(!empty($input['permissions_present'])?[]:(new PanelAccounts($this->db))->direct($tenant??0,$id))):[];
            if(!is_array($permissions)||count($permissions)>2000)throw new InvalidArgumentException('panel.error.protected');
            foreach($permissions as $slug){if(!is_string($slug))throw new InvalidArgumentException('panel.error.protected');$q=$this->db->prepare('SELECT 1 FROM permissions WHERE slug=? AND (tenant_id=? OR tenant_id IS NULL)');$q->execute([$slug,$tenant]);if(!$q->fetchColumn()||(!$root&&!PermissionHelper::superAdminCan((int)$actor['id'],$slug)))throw new InvalidArgumentException('panel.error.protected');}
            $data=['name'=>trim($name),'email'=>$email];if($passwordChanged)$data['password']=password_hash($password,PASSWORD_DEFAULT);
            $this->db->prepare('UPDATE '.$table.' SET '.implode(',',array_map(fn($k)=>$k.'=?',array_keys($data))).' WHERE id=?')->execute([...array_values($data),$id]);
            if(!$isRoot&&!$self&&$roles!==$oldRoles){
                if($tenant!==null)PanelAccountSecurity::preserveUntypedOther($this->db,$tenant,$id,$type);
                $this->db->prepare("DELETE FROM user_roles WHERE user_id=? AND (user_type=? OR (user_type IS NULL AND ?<>'super_admin')) AND (tenant_id=? OR tenant_id IS NULL) AND role_id IN (SELECT id FROM roles WHERE tenant_id=? OR tenant_id IS NULL)")->execute([$id,$userType,$userType,$tenant,$tenant]);
                foreach($roles as $rid)$this->db->prepare('INSERT INTO user_roles(user_id,user_type,role_id,tenant_id) VALUES(?,?,?,?)')->execute([$id,$userType,$rid,$tenant]);
            }
            if($type==='admin'&&!$isRoot){$this->db->prepare('DELETE FROM user_permissions WHERE user_id=? AND (tenant_id=? OR tenant_id IS NULL)')->execute([$id,$tenant]);foreach(array_unique($permissions) as $slug)$this->db->prepare('INSERT INTO user_permissions(user_id,tenant_id,permission_slug) VALUES(?,?,?)')->execute([$id,$tenant,$slug]);}
            if($emailChanged||$passwordChanged)PanelAccountSecurity::revoke($this->db,$tenant,$row,$userType);
            $this->db->commit();PermissionHelper::clearCache();
            if($emailChanged||$passwordChanged)PanelAccountSecurity::emailChanged($tenant,$row['email'],!$emailChanged);
            if($self&&($emailChanged||$passwordChanged))unset($_SESSION['super_admin']);
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw$e;}
    }
}
