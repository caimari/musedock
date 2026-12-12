<?php
use Screenart\Musedock\Database;

/** Ficha privada «Fuentes y notas» de cada artículo (nunca se publica). Una por artículo. */
class CreateBlogPostSources_2026_12_12_160000
{
    public function up(): void
    {
        $db = Database::connect();
        $pg = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
        if ($pg) {
            $db->exec("SET lock_timeout = '5s'");
        }
        $db->exec("
            CREATE TABLE IF NOT EXISTS blog_post_sources (
                post_id INTEGER NOT NULL PRIMARY KEY" . ($pg ? ' REFERENCES blog_posts(id) ON DELETE CASCADE' : '') . ",
                notes TEXT NOT NULL,
                updated_at BIGINT NOT NULL,
                updated_by INTEGER NULL,
                updated_via VARCHAR(8) NOT NULL DEFAULT 'panel'
            )
        ");
    }

    public function down(): void
    {
        Database::connect()->exec('DROP TABLE IF EXISTS blog_post_sources');
    }
}
