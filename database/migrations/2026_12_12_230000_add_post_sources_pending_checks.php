<?php
use Screenart\Musedock\Database;
class AddPostSourcesPendingChecks_2026_12_12_230000
{
    public function up(): void
    {
        $db=Database::connect();$driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);
        if($driver==='sqlite'){$columns=$db->query('PRAGMA table_info(blog_post_sources)')->fetchAll(PDO::FETCH_ASSOC);$exists=in_array('pending_checks',array_column($columns,'name'),true);}
        else {
            $q=$db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE '.($driver==='mysql'?'table_schema=DATABASE()':'table_schema=current_schema()')." AND table_name='blog_post_sources' AND column_name='pending_checks'");$q->execute();$exists=(bool)$q->fetchColumn();
        }
        if(!$exists)$db->exec('ALTER TABLE blog_post_sources ADD COLUMN pending_checks BOOLEAN NOT NULL DEFAULT FALSE');
        $q=$db->query("SELECT 1 FROM blog_post_sources LIMIT 0");
    }
    public function down(): void { /* Preserve private notes and verification state. */ }
}
