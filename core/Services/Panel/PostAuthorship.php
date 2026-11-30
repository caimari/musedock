<?php
namespace Screenart\Musedock\Services\Panel;

use PDO;
use InvalidArgumentException;

final class PostAuthorship
{
    public function __construct(private PDO $db) {}
    public function authors(int $tenant): array
    {
        $q=$this->db->prepare('SELECT id,name,avatar,panel_status FROM admins WHERE tenant_id=? ORDER BY name,id');$q->execute([$tenant]);
        return array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),fn($a)=>PanelAccounts::active($a)));
    }
    public function target(int $tenant,mixed $id): int
    {
        if(!is_scalar($id)||!ctype_digit((string)$id)||(int)$id<1) throw new InvalidArgumentException('panel.error.author');
        $row=(new PanelAccounts($this->db))->find($tenant,(int)$id);
        if(!$row||!PanelAccounts::active($row)) throw new InvalidArgumentException('panel.error.author');
        return (int)$id;
    }
    public function filter(int $tenant,array $input): array
    {
        $kind=$input['filter']??'all';
        if(!in_array($kind,['all','category','author'],true)) throw new InvalidArgumentException('panel.error.filter');
        if($kind==='all') return ['kind'=>'all'];
        $value=$input[$kind.'_id']??null;
        if(!is_scalar($value)||!ctype_digit((string)$value)||(int)$value<1) throw new InvalidArgumentException('panel.error.filter');
        if($kind==='category') {
            $q=$this->db->prepare('SELECT 1 FROM blog_categories WHERE id=? AND tenant_id=?');$q->execute([$value,$tenant]);if(!$q->fetchColumn()) throw new InvalidArgumentException('panel.error.filter');
        }
        $out=['kind'=>$kind,'id'=>(int)$value];
        if($kind==='author') {
            $type=$input['author_type']??'admin';if(!in_array($type,['admin','superadmin','user'],true)) throw new InvalidArgumentException('panel.error.filter');$out['type']=$type;
            $q=$this->db->prepare('SELECT 1 FROM blog_posts WHERE tenant_id=? AND user_id=? AND user_type=?');$q->execute([$tenant,$value,$type]);if(!$q->fetchColumn()) throw new InvalidArgumentException('panel.error.filter');
        }
        return $out;
    }
    public function matching(int $tenant,int $target,array $filter,bool $lock=false): array
    {
        $where="tenant_id=? AND status<>'trash' AND deleted_at IS NULL AND (user_id<>? OR user_type<>?)";$args=[$tenant,$target,'admin'];
        if($filter['kind']==='category') { $where.=' AND EXISTS(SELECT 1 FROM blog_post_categories pc WHERE pc.post_id=blog_posts.id AND pc.category_id=?)';$args[]=$filter['id']; }
        if($filter['kind']==='author') { $where.=' AND user_id=? AND user_type=?';$args[]=$filter['id'];$args[]=$filter['type']; }
        $q=$this->db->prepare('SELECT id FROM blog_posts WHERE '.$where.' ORDER BY id'.($lock?' FOR UPDATE':''));$q->execute($args);return array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN));
    }
    public function preview(int $tenant,int $target,array $filter): array
    {
        $this->target($tenant,$target);$ids=$this->matching($tenant,$target,$filter);
        return ['tenant'=>$tenant,'target'=>$target,'filter'=>$filter,'count'=>count($ids),'digest'=>hash('sha256',json_encode($ids)),'expires'=>time()+600];
    }
    public function apply(array $preview,int $tenant,int $target): int
    {
        if(($preview['tenant']??0)!==$tenant||($preview['target']??0)!==$target||($preview['expires']??0)<time()) throw new InvalidArgumentException('panel.error.preview');
        $this->db->beginTransaction();
        try {
            $this->target($tenant,$target);$ids=$this->matching($tenant,$target,$preview['filter'],true);
            if(count($ids)!==$preview['count']||!hash_equals($preview['digest'],hash('sha256',json_encode($ids)))) throw new InvalidArgumentException('panel.error.preview');
            $n=$this->assign($tenant,$target,$ids);$this->db->commit();if($n)$this->invalidate($tenant);return $n;
        } catch(\Throwable $e) { if($this->db->inTransaction())$this->db->rollBack();throw $e; }
    }
    public function assign(int $tenant,int $target,array $ids): int
    {
        $own=!$this->db->inTransaction();if($own)$this->db->beginTransaction();
        try {
            $this->target($tenant,$target);$n=0;
            foreach(array_chunk($ids,500) as $batch) {
                $q=$this->db->prepare("UPDATE blog_posts SET user_id=?,user_type='admin',updated_at=CURRENT_TIMESTAMP WHERE tenant_id=? AND deleted_at IS NULL AND status<>'trash' AND id IN (".implode(',',array_fill(0,count($batch),'?')).") AND (user_id<>? OR user_type<>'admin')");
                $q->execute(array_merge([$target,$tenant],$batch,[$target]));$n+=$q->rowCount();
            }
            if($n&&!\Screenart\Musedock\Services\AuditLogger::log('blog.author_reassigned','admin',$target,['tenant_id'=>$tenant,'count'=>$n])) throw new \RuntimeException('Author reassignment audit failed');
            if($own)$this->db->commit();
            if($own&&$n)$this->invalidate($tenant);
            return $n;
        } catch(\Throwable $e) { if($own&&$this->db->inTransaction())$this->db->rollBack();throw $e; }
    }
    private function invalidate(int $tenant): void
    {
        \Blog\Controllers\Frontend\SitemapController::invalidateCache($tenant);
        \Blog\Controllers\Frontend\FeedController::invalidateCache($tenant);
        \Screenart\Musedock\Cache\HtmlCache::purgeSite($tenant);
    }
}
