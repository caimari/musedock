<?php
use Screenart\Musedock\Database;
class CreateBlogTagTranslationsTable_2026_11_15_000001
{
    public function up()
    {
        $db = Database::connect();
        if ($db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $db->exec("CREATE TABLE IF NOT EXISTS blog_tag_translations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tag_id INT UNSIGNED NOT NULL,
                tenant_id INT NULL, locale VARCHAR(10) NOT NULL, name VARCHAR(100) NOT NULL,
                description TEXT NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL, UNIQUE KEY unique_btt_tag_locale (tag_id,locale),
                KEY idx_btt_tenant (tenant_id),
                CONSTRAINT fk_btt_tag FOREIGN KEY (tag_id) REFERENCES blog_tags(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        } else {
            $db->exec("CREATE TABLE IF NOT EXISTS blog_tag_translations (
                id SERIAL PRIMARY KEY, tag_id INTEGER NOT NULL REFERENCES blog_tags(id) ON DELETE CASCADE,
                tenant_id INTEGER, locale VARCHAR(10) NOT NULL, name VARCHAR(100) NOT NULL,
                description TEXT, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP, UNIQUE(tag_id,locale))");
            $db->exec('CREATE INDEX IF NOT EXISTS idx_btt_tenant ON blog_tag_translations(tenant_id)');
        }
    }
    public function down() { Database::connect()->exec('DROP TABLE IF EXISTS blog_tag_translations'); }
}
