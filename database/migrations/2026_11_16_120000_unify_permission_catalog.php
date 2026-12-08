<?php
use Screenart\Musedock\Database;
use Screenart\Musedock\Services\Panel\PermissionCatalog;

/** Merge definitions only. Account identities and role/direct assignments keep their tenant. */
class UnifyPermissionCatalog_2026_11_16_120000
{
    public function up(): void
    {
        $db=Database::connect();
        $driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if($driver==='mysql'){$this->upMysql($db);return;}
        if($driver!=='pgsql')throw new RuntimeException('PostgreSQL or MySQL migration required');
        $own=!$db->inTransaction();if($own)$db->beginTransaction();
        try {
            $db->exec("SET LOCAL lock_timeout='5s'; LOCK TABLE permissions,roles,role_permissions,user_roles,user_permissions IN SHARE ROW EXCLUSIVE MODE");
            if($db->query("SELECT 1 FROM permissions WHERE slug IS NULL OR btrim(slug)='' LIMIT 1")->fetchColumn())throw new RuntimeException('Review permissions without a slug before merging');
            // Catalog consolidation must never make a foreign tenant permission effective on a global/foreign role.
            if($db->query('SELECT 1 FROM role_permissions rp JOIN roles r ON r.id=rp.role_id JOIN permissions p ON p.id=rp.permission_id WHERE p.tenant_id IS NOT NULL AND (r.tenant_id IS NULL OR r.tenant_id<>p.tenant_id) LIMIT 1')->fetchColumn())throw new RuntimeException('Review cross-tenant role definitions before merging');
            $before=$this->grants($db);
            $db->exec('CREATE TEMP TABLE permission_catalog_map ON COMMIT DROP AS SELECT id AS old_id,FIRST_VALUE(id) OVER (PARTITION BY slug ORDER BY CASE WHEN tenant_id IS NULL THEN 0 ELSE 1 END,id) AS canonical_id FROM permissions');
            $promoted=(int)$db->query('SELECT COUNT(*) FROM permissions p WHERE p.tenant_id IS NOT NULL AND p.id IN(SELECT DISTINCT canonical_id FROM permission_catalog_map)')->fetchColumn();
            $db->exec('UPDATE role_permissions rp SET permission_id=m.canonical_id FROM permission_catalog_map m WHERE rp.permission_id=m.old_id AND m.old_id<>m.canonical_id');
            $links=$db->exec('DELETE FROM role_permissions a USING role_permissions b WHERE a.ctid>b.ctid AND a.role_id=b.role_id AND a.permission_id=b.permission_id AND a.tenant_id IS NOT DISTINCT FROM b.tenant_id');
            // This installation stores direct permissions by permission_slug, not by catalog ID.
            // Preserve every user_permissions row, tenant and grantor unchanged.
            $deleted=$db->exec('DELETE FROM permissions p USING permission_catalog_map m WHERE p.id=m.old_id AND m.old_id<>m.canonical_id');
            $db->exec('UPDATE permissions SET tenant_id=NULL WHERE tenant_id IS NOT NULL');
            $q=$db->prepare('UPDATE permissions SET category=?,scope=? WHERE id=?');foreach($db->query('SELECT id,slug FROM permissions')->fetchAll(PDO::FETCH_ASSOC)as$p)$q->execute([PermissionCatalog::category($p['slug']),PermissionCatalog::scope($p['slug']),$p['id']]);
            $db->exec("CREATE UNIQUE INDEX IF NOT EXISTS permissions_catalog_slug_unique ON permissions(slug)");
            $db->exec("ALTER TABLE permissions ALTER COLUMN slug SET NOT NULL, ALTER COLUMN category SET DEFAULT 'Sistema', ALTER COLUMN category SET NOT NULL, ALTER COLUMN scope SET DEFAULT 'tenant', ALTER COLUMN scope SET NOT NULL");
            if(!$db->query("SELECT 1 FROM pg_constraint WHERE conrelid='permissions'::regclass AND conname='permissions_catalog_global'")->fetchColumn())$db->exec('ALTER TABLE permissions ADD CONSTRAINT permissions_catalog_global CHECK(tenant_id IS NULL)');
            if($before!==$this->grants($db))throw new RuntimeException('STOP: role slugs or direct assignments changed during consolidation');
            if($own)$db->commit();
            echo 'Permission catalog: merged='.$deleted.', promoted='.$promoted.', duplicate_role_links='.$links."\n";
        }catch(Throwable$e){if($own&&$db->inTransaction())$db->rollBack();throw$e;}
    }
    /**
     * MySQL/MariaDB (p. ej. muselayer.com): la fusión de duplicados por tenant solo existe en PostgreSQL.
     * Con un catálogo ya limpio (sin permisos de tenant ni slugs repetidos) aplica lo mismo que la versión
     * PostgreSQL deja al final: categoría y ámbito de cada permiso, slug único y columnas obligatorias.
     * Si hay duplicados o permisos de tenant, se detiene para revisarlos a mano (no fusiona en MySQL).
     */
    private function upMysql(PDO $db): void
    {
        if($db->query("SELECT 1 FROM permissions WHERE slug IS NULL OR TRIM(slug)='' LIMIT 1")->fetchColumn())throw new RuntimeException('Review permissions without a slug before merging');
        if($db->query('SELECT 1 FROM permissions WHERE tenant_id IS NOT NULL LIMIT 1')->fetchColumn()
            ||$db->query('SELECT 1 FROM permissions GROUP BY slug HAVING COUNT(*)>1 LIMIT 1')->fetchColumn())
            throw new RuntimeException('MySQL: tenant or duplicate permissions found; consolidate them manually before this migration');
        $q=$db->prepare('UPDATE permissions SET category=?,scope=? WHERE id=?');
        foreach($db->query('SELECT id,slug FROM permissions')->fetchAll(PDO::FETCH_ASSOC)as$p)$q->execute([PermissionCatalog::category($p['slug']),PermissionCatalog::scope($p['slug']),$p['id']]);
        $has=$db->query("SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='permissions' AND index_name='permissions_catalog_slug_unique'")->fetchColumn();
        if(!$has)$db->exec('CREATE UNIQUE INDEX permissions_catalog_slug_unique ON permissions(slug)');
        $type=fn(string $c)=>$db->query("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='permissions' AND column_name='$c'")->fetchColumn();
        $db->exec('ALTER TABLE permissions MODIFY slug '.$type('slug').' NOT NULL');
        $db->exec('ALTER TABLE permissions MODIFY category '.$type('category')." NOT NULL DEFAULT 'Sistema'");
        $db->exec('ALTER TABLE permissions MODIFY scope '.$type('scope')." NOT NULL DEFAULT 'tenant'");
        echo "Permission catalog (MySQL): categories and scopes set, slug unique\n";
    }
    private function grants(PDO $db): array
    {
        return [
            $db->query('SELECT DISTINCT rp.role_id,p.slug,rp.tenant_id FROM role_permissions rp JOIN permissions p ON p.id=rp.permission_id ORDER BY rp.role_id,p.slug,rp.tenant_id NULLS FIRST')->fetchAll(PDO::FETCH_ASSOC),
            $db->query('SELECT * FROM user_permissions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),
            $db->query('SELECT * FROM user_roles ORDER BY user_type,user_id,role_id,tenant_id NULLS FIRST,created_at')->fetchAll(PDO::FETCH_ASSOC),
        ];
    }
    public function down(): void
    {
        throw new RuntimeException('Consolidation retains grants; restore the verified five-table backup using the documented rollback, not an automatic lossy down.');
    }
}
