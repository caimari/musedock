<?php
use Screenart\Musedock\Database;
class AddMcpSiteInstructions_2026_12_12_220000
{
    public function up(): void
    {
        $db=Database::connect();$text=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?'MEDIUMTEXT':'TEXT';
        $db->exec("CREATE TABLE IF NOT EXISTS mcp_site_instructions(site_id BIGINT PRIMARY KEY,enabled SMALLINT NOT NULL DEFAULT 0,body {$text} NOT NULL,updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_by BIGINT NULL)");
    }
    public function down(): void { /* Preserve site instructions and legacy editorial guide tables. */ }
}
