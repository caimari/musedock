<?php
namespace Screenart\Musedock\Services\Panel;

use PDO;

/** Additive defaults: no assignments or existing permissions are removed. */
final class EditorialRoles
{
    public const MEDIA = ['media.view.own','media.upload','media.edit.own','media.delete.own'];
    public const TERMS = ['blog.categories.view','blog.categories.create','blog.categories.edit','blog.categories.delete','blog.tags.view','blog.tags.create','blog.tags.edit','blog.tags.delete'];
    public const ROLES = [
        'admin' => ['blog.view','blog.create','blog.edit.all','blog.publish','blog.delete'],
        'editor' => ['blog.view','blog.create','blog.edit.all','blog.publish','blog.delete'],
        'redactor' => ['blog.view','blog.create','blog.edit.own','blog.publish','blog.categories.view','blog.tags.view'],
        'colaborador' => ['blog.view','blog.create','blog.edit.own','blog.categories.view','blog.tags.view'],
    ];

    private array $missing = [];
    public function __construct(private PDO $db) {}

    public function seed(int $tenant): array
    {
        $this->missing = [];
        // Register new capabilities once globally; reuse every existing catalog entry.
        foreach(array_merge(['blog.publish','blog.edit.own'],self::MEDIA) as $slug) {
            PermissionCatalog::ensure($this->db,$slug,$slug==='blog.publish'?'panel.permission.publish':null);
        }
        // Preserve publication for legacy broad editors, including custom roles.
        $q=$this->db->prepare("SELECT DISTINCT r.id FROM roles r JOIN role_permissions rp ON rp.role_id=r.id JOIN permissions p ON p.id=rp.permission_id WHERE r.tenant_id=? AND p.slug IN ('blog.edit','blog.edit.all')");
        $q->execute([$tenant]);
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $role) $this->grant((int)$role,$tenant,'blog.publish');
        $q=$this->db->prepare("SELECT DISTINCT up.user_id FROM user_permissions up JOIN admins a ON a.id=up.user_id WHERE a.tenant_id=? AND (up.tenant_id=? OR up.tenant_id IS NULL) AND up.permission_slug IN ('blog.edit','blog.edit.all')");
        $q->execute([$tenant,$tenant]);
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $exists=$this->db->prepare('SELECT 1 FROM user_permissions WHERE user_id=? AND tenant_id=? AND permission_slug=?');$exists->execute([$id,$tenant,'blog.publish']);
            if(!$exists->fetchColumn()) $this->db->prepare('INSERT INTO user_permissions(user_id,tenant_id,permission_slug) VALUES(?,?,?)')->execute([$id,$tenant,'blog.publish']);
        }
        $out=[];
        foreach(self::ROLES as $slug=>$slugs) {
            $q=$this->db->prepare('SELECT * FROM roles WHERE tenant_id=? AND slug=?');$q->execute([$tenant,$slug]);$rows=$q->fetchAll(PDO::FETCH_ASSOC);
            if(count($rows)>1) { $out[$slug]='custom_collision';continue; }
            $role=$rows[0]??null;
            // Older TenantCreationService did not set is_system. Recognize its exact defaults.
            $legacy=$role && in_array([$slug,$role['name'],$role['description']??''],[
                ['admin','Admin','Administrador del tenant con acceso completo'],['editor','Editor','Editor de contenido'],
            ],true);
            if($role && !(int)$role['is_system'] && !$legacy) { $out[$slug]='custom_preserved';continue; }
            if(!$role) {
                $id=$this->insert('roles',['tenant_id'=>$tenant,'slug'=>$slug,'name'=>'panel.role.'.$slug,'description'=>'panel.role_description.'.$slug,'is_system'=>1]);
            } else {
                $id=(int)$role['id'];
                $this->db->prepare('UPDATE roles SET is_system=1 WHERE id=? AND tenant_id=?')->execute([$id,$tenant]);
            }
            if(in_array($slug,['admin','editor'],true)) $slugs=array_merge($slugs,self::TERMS);
            $slugs=array_merge($slugs,self::MEDIA);
            if($slug==='admin') {
                $slugs=array_merge($slugs,['users.view','users.create','users.edit','users.delete','roles.view']);
            }
            foreach(array_unique($slugs) as $permission) if($permission) $this->grant($id,$tenant,$permission);
            $out[$slug]=$id;
        }
        foreach(array_keys($this->missing) as $slug) $out['permission:'.$slug]='missing_permission';
        return $out;
    }

    public function permission(int $tenant,string $slug): int
    {
        $q=$this->db->prepare('SELECT id FROM permissions WHERE tenant_id IS NULL AND slug=? ORDER BY id LIMIT 1');$q->execute([$slug]);
        if($id=$q->fetchColumn()) return (int)$id;
        return 0;
    }

    private function grant(int $role,int $tenant,string $slug): void
    {
        $id=$this->permission($tenant,$slug);
        if(!$id) { $this->missing[$slug]=true;return; }
        $q=$this->db->prepare('SELECT 1 FROM role_permissions WHERE role_id=? AND permission_id=?');$q->execute([$role,$id]);
        if(!$q->fetchColumn()) $this->db->prepare('INSERT INTO role_permissions(role_id,permission_id,tenant_id) VALUES(?,?,?)')->execute([$role,$id,$tenant]);
    }

    private function insert(string $table,array $values): int
    {
        $pg=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql';
        $q=$this->db->prepare('INSERT INTO '.$table.'('.implode(',',array_keys($values)).') VALUES('.implode(',',array_fill(0,count($values),'?')).')'.($pg?' RETURNING id':''));$q->execute(array_values($values));
        return $pg?(int)$q->fetchColumn():(int)$this->db->lastInsertId();
    }

    public static function label(array $role): string
    {
        return ((int)($role['is_system']??0)===1 || ($role['slug']??'')==='admin' || (($role['slug']??'')==='viewer' && $role['name']==='Viewer')) && in_array($role['slug']??'',[...array_keys(self::ROLES),'viewer'],true) ? __('panel.role.'.$role['slug']) : (string)$role['name'];
    }
}
