<?php
use Screenart\Musedock\Database;

/** Enlaces privados de vista previa de artículos sin publicar (uno por artículo). */
class CreateBlogPostPreviews_2026_11_25_190000
{
    public function up(): void
    {
        $db = Database::connect();
        $pg = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
        if ($pg) {
            $db->exec("SET lock_timeout = '5s'");
        }
        $db->exec("
            CREATE TABLE IF NOT EXISTS blog_post_previews (
                post_id INTEGER NOT NULL PRIMARY KEY" . ($pg ? ' REFERENCES blog_posts(id) ON DELETE CASCADE' : '') . ",
                tenant_id INTEGER NULL,
                public_id CHAR(32) NOT NULL UNIQUE,
                nonce CHAR(64) NOT NULL,
                expires_at BIGINT NOT NULL,
                revoked_at TIMESTAMP NULL,
                revoked_reason VARCHAR(16) NULL,
                created_by INTEGER NULL,
                created_by_type VARCHAR(20) NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_seen_at TIMESTAMP NULL,
                views INTEGER NOT NULL DEFAULT 0
            )
        ");
    }

    public function down(): void
    {
        Database::connect()->exec('DROP TABLE IF EXISTS blog_post_previews');
    }
}
