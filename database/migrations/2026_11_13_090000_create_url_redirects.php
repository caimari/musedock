<?php
use Screenart\Musedock\Database;

class CreateUrlRedirects_2026_11_13_090000
{
    public function up(): void
    {
        $db = Database::connect();
        $db->exec("
            CREATE TABLE IF NOT EXISTS url_redirects (
                id SERIAL PRIMARY KEY,
                tenant_id INTEGER NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
                source_path VARCHAR(1000) NOT NULL,
                target_url TEXT,
                status_code SMALLINT NOT NULL DEFAULT 301 CHECK (status_code IN (301, 302, 308, 410)),
                note TEXT,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                CONSTRAINT url_redirects_target_chk CHECK (status_code = 410 OR (target_url IS NOT NULL AND target_url <> '')),
                CONSTRAINT url_redirects_tenant_path_key UNIQUE (tenant_id, source_path)
            )
        ");
    }

    public function down(): void
    {
        Database::connect()->exec('DROP TABLE IF EXISTS url_redirects');
    }
}
