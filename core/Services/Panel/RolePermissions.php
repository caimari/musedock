<?php
namespace Screenart\Musedock\Services\Panel;

use PDO;
use InvalidArgumentException;
use Screenart\Musedock\Helpers\PermissionHelper;

/** All tenant role writes share the account hierarchy and tenant lock. */
final class RolePermissions
{
    public function __construct(private PDO $db) {}
    private function lock(int $tenant): void
    {
        $q=$this->db->prepare('SELECT id FROM tenants WHERE id=? FOR UPDATE');$q->execute([$tenant]);
        if(!$q->fetchColumn()) throw new InvalidArgumentException('panel.error.role');
        PermissionHelper::clearCache();
    }
    public function editable(int $tenant,int $id,array $actor): void
    {
        $q=$this->db->prepare('SELECT * FROM roles WHERE id=? AND tenant_id=?');$q->execute([$id,$tenant]);
        if(!$q->fetch(PDO::FETCH_ASSOC)) throw new InvalidArgumentException('panel.error.role');
        if(PanelAccountSecurity::root($actor,$tenant)) return;
        $q=$this->db->prepare("SELECT DISTINCT a.* FROM admins a JOIN user_roles ur ON ur.user_id=a.id WHERE a.tenant_id=? AND ur.role_id=? AND (ur.user_type='admin' OR ur.user_type IS NULL) AND (ur.tenant_id=? OR ur.tenant_id IS NULL)");$q->execute([$tenant,$id,$tenant]);
        foreach($q->fetchAll(PDO::FETCH_ASSOC) as $account) {
            if(($actor['type']??'')==='admin' && (int)$account['id']===(int)$actor['id']) throw new InvalidArgumentException('panel.error.protected');
            PanelAccountSecurity::assertHierarchy($this->db,$tenant,$account,$actor);
        }
        $q=$this->db->prepare("SELECT 1 FROM user_roles WHERE role_id=? AND user_type='super_admin'");$q->execute([$id]);
        if($q->fetchColumn()) throw new InvalidArgumentException('panel.error.protected');
        // An unassigned powerful role must not be degraded either.
        foreach($this->current($id) as $pid) $this->permission($tenant,$pid,$actor,true);
    }
    public function current(int $role): array
    {
        $q=$this->db->prepare('SELECT permission_id FROM role_permissions WHERE role_id=? ORDER BY permission_id');$q->execute([$role]);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
    }
    private function ids(mixed $ids): array
    {
        if(!is_array($ids)||count($ids)>2000) throw new InvalidArgumentException('panel.error.role');
        foreach($ids as $id) if(!is_scalar($id)||!ctype_digit((string)$id)||(int)$id<1) throw new InvalidArgumentException('panel.error.role');
        $ids=array_values(array_unique(array_map('intval',$ids)));sort($ids);return $ids;
    }
    private function permission(int $tenant,int $id,array $actor,bool $checkAuthority): void
    {
        $q=$this->db->prepare("SELECT slug FROM permissions WHERE id=? AND (tenant_id=? OR tenant_id IS NULL) AND COALESCE(scope,'tenant')='tenant'");$q->execute([$id,$tenant]);$slug=$q->fetchColumn();
        if(!$slug||($checkAuthority&&!PanelAccountSecurity::root($actor,$tenant)&&!PanelAccountSecurity::can($actor,$slug,$tenant))) throw new InvalidArgumentException('panel.error.protected');
    }
    public function save(int $tenant,mixed $submitted,array $actor): void
    {
        if(!is_array($submitted)||count($submitted)>500) throw new InvalidArgumentException('panel.error.role');
        $this->db->beginTransaction();
        try {
            $this->lock($tenant);$changes=[];
            foreach($submitted as $id=>$raw) {
                if(!ctype_digit((string)$id)||(int)$id<1) throw new InvalidArgumentException('panel.error.role');$id=(int)$id;
                $q=$this->db->prepare('SELECT slug FROM roles WHERE id=? AND tenant_id=? FOR UPDATE');$q->execute([$id,$tenant]);$roleSlug=$q->fetchColumn();if($roleSlug===false) throw new InvalidArgumentException('panel.error.role');
                $ids=$this->ids($raw);foreach($ids as $pid)$this->permission($tenant,$pid,$actor,false);
                $old=$this->current($id);if($old===$ids) continue;
                $hidden=$this->db->prepare("SELECT rp.permission_id FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.scope='superadmin'");$hidden->execute([$id]);
                $ids=array_values(array_unique(array_merge($ids,array_map('intval',$hidden->fetchAll(PDO::FETCH_COLUMN)))));sort($ids);
                // Administrator is implicit and immutable; stored checkboxes cannot narrow or enlarge it.
                if($roleSlug==='admin') throw new InvalidArgumentException('panel.error.admin_role');
                $this->editable($tenant,$id,$actor);
                foreach(array_unique(array_merge(array_diff($old,$ids),array_diff($ids,$old))) as $pid)$this->permission($tenant,(int)$pid,$actor,true);
                $changes[$id]=$ids;
            }
            foreach($changes as $id=>$ids) {
                $this->db->prepare('DELETE FROM role_permissions WHERE role_id=?')->execute([$id]);
                foreach($ids as $pid)$this->db->prepare('INSERT INTO role_permissions(role_id,permission_id,tenant_id) VALUES(?,?,?)')->execute([$id,$pid,$tenant]);
            }
            $this->db->commit();PermissionHelper::clearCache();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw$e;}
    }
    public function metadata(int $tenant,?int $id,array $input,array $actor): void
    {
        $name=$input['name']??null;$description=$input['description']??'';
        if(!is_string($name)||trim($name)===''||mb_strlen($name)>255||!is_string($description)||mb_strlen($description)>5000)throw new InvalidArgumentException('panel.error.role');
        $this->db->beginTransaction();
        try {
            $this->lock($tenant);
            if($id!==null){$q=$this->db->prepare('SELECT slug FROM roles WHERE id=? AND tenant_id=?');$q->execute([$id,$tenant]);if($q->fetchColumn()==='admin')throw new InvalidArgumentException('panel.error.admin_role');$this->editable($tenant,$id,$actor);}
            $q=$this->db->prepare('SELECT 1 FROM roles WHERE tenant_id=? AND name=? AND id<>?');$q->execute([$tenant,trim($name),$id??0]);if($q->fetchColumn())throw new InvalidArgumentException('panel.error.role');
            if($id===null)$this->db->prepare('INSERT INTO roles(tenant_id,name,description,is_system) VALUES(?,?,?,0)')->execute([$tenant,trim($name),trim($description)]);
            else $this->db->prepare('UPDATE roles SET name=?,description=? WHERE id=? AND tenant_id=?')->execute([trim($name),trim($description),$id,$tenant]);
            $this->db->commit();PermissionHelper::clearCache();
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw$e;}
    }
}
