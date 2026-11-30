<?php
namespace Screenart\Musedock\Services;
use Screenart\Musedock\Database;

/** Shared, tenant-scoped persistence for panel/API/MCP. Never creates a taxonomy term or slug. */
final class TaxonomyTranslations
{
    private static function config(string $kind): array
    {
        return match ($kind) {
            'tags' => ['blog_tags','blog_tag_translations','tag_id',100],
            'categories' => ['blog_categories','blog_category_translations','category_id',255],
            default => throw new \InvalidArgumentException('Invalid taxonomy type'),
        };
    }
    public static function languages(?int $tenant): array
    {
        $db=Database::connect();
        $q=$db->prepare('SELECT code,name FROM languages WHERE active=1 AND '.($tenant ? 'tenant_id=?' : 'tenant_id IS NULL').' ORDER BY order_position,id');
        $q->execute($tenant ? [$tenant] : []); $rows=$q->fetchAll(\PDO::FETCH_ASSOC);
        if (!$rows && $tenant) return self::languages(null);
        return $rows;
    }
    public static function baseLocale(?int $tenant): string
    {
        $db=Database::connect(); $key=Database::qi('key');
        foreach (['default_lang','language'] as $setting) {
            $q=$db->prepare('SELECT value FROM '.($tenant ? 'tenant_settings' : 'settings').' WHERE '.$key.'=?'.($tenant ? ' AND tenant_id=?' : ''));
            $q->execute($tenant ? [$setting,$tenant] : [$setting]); $v=$q->fetchColumn();
            if (is_string($v) && $v!=='') return $v;
        }
        return 'es';
    }
    public static function normalize(string $kind, ?int $tenant, mixed $input): array
    {
        [, , ,$max]=self::config($kind);
        if (!is_array($input) || count($input)>50) throw new \InvalidArgumentException(__('blog.taxonomy_translation_invalid'));
        $codes=array_column(self::languages($tenant),'code'); $base=self::baseLocale($tenant); $out=[];
        foreach ($input as $locale=>$row) {
            if (!is_string($locale) || !in_array($locale,$codes,true) || $locale===$base || !is_array($row)) throw new \InvalidArgumentException(__('blog.taxonomy_translation_invalid'));
            $name=$row['name']??''; $description=$row['description']??'';
            if (!is_string($name) || !is_string($description) || mb_strlen($name)>$max || mb_strlen($description)>20000) throw new \InvalidArgumentException(__('blog.taxonomy_translation_invalid'));
            $out[$locale]=['name'=>trim(strip_tags($name)), 'description'=>trim(strip_tags($description))];
        }
        return $out;
    }
    /** One query for any number of terms; scope checked against the parent as well as the translation. */
    public static function readMany(string $kind, array $ids, ?int $tenant): array
    {
        [$parent,$table,$fk]=self::config($kind); $ids=array_values(array_unique(array_filter(array_map('intval',$ids))));
        if (!$ids) return [];
        $q=Database::connect()->prepare("SELECT tr.* FROM {$table} tr JOIN {$parent} p ON p.id=tr.{$fk} WHERE COALESCE(p.tenant_id,0)=? AND COALESCE(tr.tenant_id,0)=? AND tr.{$fk} IN (".implode(',',array_fill(0,count($ids),'?')).')');
        $q->execute(array_merge([$tenant?:0,$tenant?:0],$ids)); $out=[];
        foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $r) { $id=(int)$r[$fk]; unset($r[$fk],$r['id'],$r['tenant_id']); $out[$id][$r['locale']]=$r; }
        return $out;
    }
    public static function save(string $kind,int $id,?int $tenant,mixed $input): void
    {
        [$parent,$table,$fk]=self::config($kind); $rows=self::normalize($kind,$tenant,$input); $db=Database::connect();
        $q=$db->prepare("SELECT id FROM {$parent} WHERE id=? AND COALESCE(tenant_id,0)=?"); $q->execute([$id,$tenant?:0]);
        if (!$q->fetchColumn()) throw new \InvalidArgumentException('Taxonomy not available in this site');
        $own=!$db->inTransaction(); if($own) $db->beginTransaction();
        try {
            foreach($rows as $locale=>$r) {
                if($r['name']==='') { $db->prepare("DELETE FROM {$table} WHERE {$fk}=? AND locale=?")->execute([$id,$locale]); continue; }
                $sql="INSERT INTO {$table} ({$fk},tenant_id,locale,name,description,created_at,updated_at) VALUES (?,?,?,?,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP)";
                $sql.=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql' ? ' ON DUPLICATE KEY UPDATE name=VALUES(name),description=VALUES(description),updated_at=CURRENT_TIMESTAMP' : " ON CONFLICT ({$fk},locale) DO UPDATE SET name=EXCLUDED.name,description=EXCLUDED.description,updated_at=CURRENT_TIMESTAMP";
                $db->prepare($sql)->execute([$id,$tenant,$locale,$r['name'],$r['description']?:null]);
            }
            if($own) $db->commit();
            if($kind==='tags') TagTranslation::clearCache(); else CategoryTranslation::clearCache();
        } catch(\Throwable $e) { if($own && $db->inTransaction()) $db->rollBack(); throw $e; }
    }
}
