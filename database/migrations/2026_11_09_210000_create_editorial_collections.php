<?php
use Screenart\Musedock\Database;
/** Additive: no existing post/page/taxonomy rows are rewritten. */
class CreateEditorialCollections_2026_11_09_210000
{
    public function up(): void { self::install(Database::connect()); }
    public static function install(PDO $db): void
    {
        $driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $id=match($driver){'pgsql'=>'BIGSERIAL PRIMARY KEY','mysql'=>'BIGINT AUTO_INCREMENT PRIMARY KEY',default=>'INTEGER PRIMARY KEY AUTOINCREMENT'};
        $db->exec("CREATE TABLE IF NOT EXISTS editorial_collections (
            id $id, site_id BIGINT NOT NULL, title VARCHAR(255) NOT NULL, slug VARCHAR(180) NOT NULL,
            summary TEXT NOT NULL, introduction TEXT NOT NULL, cover_image TEXT,
            status VARCHAR(20) NOT NULL DEFAULT 'draft', visibility VARCHAR(20) NOT NULL DEFAULT 'public',
            seo_title VARCHAR(255), seo_description TEXT, level VARCHAR(80), duration VARCHAR(80),
            locale VARCHAR(10) NOT NULL DEFAULT 'es', editor_name VARCHAR(150), show_hero INTEGER NOT NULL DEFAULT 1,
            show_navigation INTEGER NOT NULL DEFAULT 1, robots VARCHAR(30) NOT NULL DEFAULT 'index,follow',
            version INTEGER NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL, updated_at TIMESTAMP NOT NULL,
            UNIQUE(site_id,slug), UNIQUE(id,site_id))");
        $postType='BIGINT';
        if($driver==='mysql'){$q=$db->query("SELECT column_type FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='blog_posts' AND column_name='id'");$type=$q->fetchColumn();if(!$type||!preg_match('/^(?:bigint|int|integer)(?:\(\d+\))?(?: unsigned)?$/i',$type))throw new RuntimeException('Unsupported blog post ID type');$postType=$type;}
        $db->exec("CREATE TABLE IF NOT EXISTS editorial_collection_chapters (
            collection_id BIGINT NOT NULL, site_id BIGINT NOT NULL, post_id $postType NOT NULL,
            position INTEGER NOT NULL, chapter_number VARCHAR(30), display_title VARCHAR(255), summary TEXT,
            status VARCHAR(20) NOT NULL DEFAULT 'published', added_at TIMESTAMP NOT NULL,
            PRIMARY KEY(collection_id,post_id),
            FOREIGN KEY(post_id) REFERENCES blog_posts(id) ON DELETE CASCADE,
            FOREIGN KEY(collection_id,site_id) REFERENCES editorial_collections(id,site_id) ON DELETE CASCADE)");
        $db->exec("CREATE TABLE IF NOT EXISTS editorial_events (id $id, site_id BIGINT NOT NULL,
            kind VARCHAR(20) NOT NULL, object_id BIGINT NOT NULL, actor BIGINT NOT NULL, action VARCHAR(40) NOT NULL,
            snapshot TEXT NOT NULL, created_at TIMESTAMP NOT NULL)");
        $db->exec("CREATE TABLE IF NOT EXISTS editorial_receipts (site_id BIGINT NOT NULL, request_key VARCHAR(128) NOT NULL,
            fingerprint VARCHAR(64) NOT NULL, intent_hash VARCHAR(64) NOT NULL, result TEXT NOT NULL, created_at TIMESTAMP NOT NULL,
            PRIMARY KEY(site_id,request_key))");
        foreach (['editorial_collection_order'=>'editorial_collection_chapters(collection_id,position,post_id)',
            'editorial_collection_post'=>'editorial_collection_chapters(site_id,post_id)',
            'editorial_collection_public'=>'editorial_collections(site_id,status,visibility)',
            'editorial_event_object'=>'editorial_events(site_id,kind,object_id,id)'] as $name=>$table) {
            if ($driver==='mysql') { $q=$db->prepare('SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND index_name=?');$q->execute([$name]);if($q->fetchColumn())continue; }
            $db->exec('CREATE INDEX '.($driver==='mysql'?'':'IF NOT EXISTS ').$name.' ON '.$table);
        }
        // PostgreSQL production: enforce tenant ownership even for direct SQL imports.
        if ($driver==='pgsql') {
            $db->exec(<<<'SQL'
CREATE OR REPLACE FUNCTION editorial_chapter_scope() RETURNS trigger AS $$
BEGIN
 IF NOT EXISTS(SELECT 1 FROM blog_posts WHERE id=NEW.post_id AND COALESCE(tenant_id,0)=NEW.site_id) THEN
  RAISE EXCEPTION 'Collection chapter belongs to another site';
 END IF;
 RETURN NEW;
END; $$ LANGUAGE plpgsql;
DROP TRIGGER IF EXISTS editorial_chapter_scope_guard ON editorial_collection_chapters;
CREATE TRIGGER editorial_chapter_scope_guard BEFORE INSERT OR UPDATE ON editorial_collection_chapters
 FOR EACH ROW EXECUTE FUNCTION editorial_chapter_scope();
CREATE OR REPLACE FUNCTION editorial_post_scope() RETURNS trigger AS $$
BEGIN
 IF COALESCE(OLD.tenant_id,0)<>COALESCE(NEW.tenant_id,0) AND EXISTS(SELECT 1 FROM editorial_collection_chapters WHERE post_id=OLD.id) THEN
  RAISE EXCEPTION 'Detach collection chapters before changing post site';
 END IF;
 RETURN NEW;
END; $$ LANGUAGE plpgsql;
DROP TRIGGER IF EXISTS editorial_post_scope_guard ON blog_posts;
CREATE TRIGGER editorial_post_scope_guard BEFORE UPDATE OF tenant_id ON blog_posts
 FOR EACH ROW EXECUTE FUNCTION editorial_post_scope();
SQL);
        } elseif($driver==='mysql'){
            // Triggers de integridad (protección extra). Con el registro binario activo, MySQL exige SUPER o
            // log_bin_trust_function_creators para crearlos: si no hay permiso se avisa y se sigue (las tablas ya existen).
            try {
            foreach(['INSERT','UPDATE'] as $event){$name='editorial_chapter_scope_'.strtolower($event);$q=$db->prepare('SELECT 1 FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name=?');$q->execute([$name]);if(!$q->fetchColumn())$db->exec("CREATE TRIGGER $name BEFORE $event ON editorial_collection_chapters FOR EACH ROW BEGIN IF NOT EXISTS(SELECT 1 FROM blog_posts WHERE id=NEW.post_id AND COALESCE(tenant_id,0)=NEW.site_id) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Chapter site mismatch'; END IF; END");}
            $q=$db->query("SELECT 1 FROM information_schema.triggers WHERE trigger_schema=DATABASE() AND trigger_name='editorial_post_scope_guard'");if(!$q->fetchColumn())$db->exec("CREATE TRIGGER editorial_post_scope_guard BEFORE UPDATE ON blog_posts FOR EACH ROW BEGIN IF COALESCE(OLD.tenant_id,0)<>COALESCE(NEW.tenant_id,0) AND EXISTS(SELECT 1 FROM editorial_collection_chapters WHERE post_id=OLD.id) THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Detach collection chapters before changing site'; END IF; END");
            } catch (PDOException $e) {
                if (!in_array((int) ($e->errorInfo[1] ?? 0), [1419, 1227, 1142], true)) throw $e;
                echo "! Triggers de colecciones editoriales no creados (MySQL sin privilegio): " . $e->getMessage() . "\n";
            }
        } elseif ($driver==='sqlite') {
            foreach(['INSERT','UPDATE'] as $event)$db->exec("CREATE TRIGGER IF NOT EXISTS editorial_chapter_scope_".strtolower($event)." BEFORE $event ON editorial_collection_chapters BEGIN SELECT CASE WHEN NOT EXISTS(SELECT 1 FROM blog_posts WHERE id=NEW.post_id AND COALESCE(tenant_id,0)=NEW.site_id) THEN RAISE(ABORT,'Chapter site mismatch') END; END");
        }
    }
    public function down(): void { /* Historical collections, receipts and audit are intentionally preserved. */ }
}
