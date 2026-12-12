<?php
use Screenart\Musedock\Database;

class AddMcpEditorialGuides_2026_12_12_210000
{
    public function up(): void
    {
        $db=Database::connect();$driver=$db->getAttribute(PDO::ATTR_DRIVER_NAME);
        $id=match($driver){'pgsql'=>'BIGSERIAL PRIMARY KEY','mysql'=>'BIGINT AUTO_INCREMENT PRIMARY KEY',default=>'INTEGER PRIMARY KEY AUTOINCREMENT'};
        $text=$driver==='mysql'?'MEDIUMTEXT':'TEXT';
        $db->exec("CREATE TABLE IF NOT EXISTS mcp_editorial_guides (id {$id}, name VARCHAR(200) NOT NULL, description TEXT NOT NULL, body {$text} NOT NULL, enabled SMALLINT NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP)");
        $db->exec("CREATE TABLE IF NOT EXISTS mcp_editorial_guide_sites (guide_id BIGINT NOT NULL, site_id BIGINT NOT NULL, body {$text} NOT NULL, PRIMARY KEY(guide_id,site_id), FOREIGN KEY(guide_id) REFERENCES mcp_editorial_guides(id) ON DELETE CASCADE)");
        // OAuth clients are JSON records in Store, not the legacy api_keys/menu migrations.
        // editorial_guide_id is optional in that JSON; existing clients require no rewrite.
    }
    public function down(): void { /* Preserve legacy guide data for rollback. */ }
}
