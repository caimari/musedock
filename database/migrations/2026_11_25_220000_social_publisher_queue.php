<?php
use Screenart\Musedock\Database;

/** Social Publisher 4: cuentas compartidas por sitio y cola de publicaciones con aprobación. */
class SocialPublisherQueue_2026_11_25_220000
{
    public function up(): void
    {
        $db = Database::connect();
        $pg = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
        if ($pg) {
            $db->exec("SET lock_timeout = '5s'");
            if (!$db->query("SELECT to_regclass('instagram_connections')")->fetchColumn()) {
                return; // módulo sin instalar: sus tablas se crean al activarlo
            }
        }
        $ts = $pg ? 'TIMESTAMP' : 'DATETIME';
        $pk = $pg ? 'SERIAL PRIMARY KEY' : 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY';

        foreach ([
            'fb_app_id' => 'VARCHAR(64) NULL',
            'fb_app_secret' => 'TEXT NULL',
            'fb_config_id' => 'VARCHAR(64) NULL',
            'min_gap_minutes' => 'INTEGER NOT NULL DEFAULT 90',
            'checked_at' => "$ts NULL",
            'alerted_at' => "$ts NULL",
        ] as $column => $def) {
            if ($pg) {
                $db->exec("ALTER TABLE instagram_connections ADD COLUMN IF NOT EXISTS {$column} {$def}");
            } elseif (!$db->query("SHOW COLUMNS FROM instagram_connections LIKE '{$column}'")->fetch()) {
                $db->exec("ALTER TABLE instagram_connections ADD COLUMN {$column} {$def}");
            }
        }
        // El secreto cifrado ocupa más que el secreto en claro
        $db->exec($pg ? 'ALTER TABLE instagram_connections ALTER COLUMN app_secret TYPE TEXT' : 'ALTER TABLE instagram_connections MODIFY app_secret TEXT NULL');

        $db->exec("CREATE TABLE IF NOT EXISTS social_account_sites (
            connection_id INTEGER NOT NULL,
            tenant_id INTEGER NOT NULL,
            auto_propose SMALLINT NOT NULL DEFAULT 1,
            locale VARCHAR(5) NULL,
            auto_since $ts NOT NULL DEFAULT CURRENT_TIMESTAMP,
            created_at $ts NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (connection_id, tenant_id)
        )");
        $db->exec("CREATE TABLE IF NOT EXISTS social_posts (
            id $pk,
            tenant_id INTEGER NOT NULL,
            post_id INTEGER NOT NULL,
            connection_id INTEGER NOT NULL,
            network VARCHAR(12) NOT NULL,
            locale VARCHAR(5) NOT NULL,
            caption TEXT NOT NULL,
            headline VARCHAR(255) NULL,
            link VARCHAR(500) NULL,
            media TEXT NULL,
            slides TEXT NULL,
            status VARCHAR(12) NOT NULL DEFAULT 'proposed',
            dedupe_key VARCHAR(80) NULL UNIQUE,
            scheduled_at $ts NULL,
            skip_gap SMALLINT NOT NULL DEFAULT 0,
            attempts SMALLINT NOT NULL DEFAULT 0,
            last_error TEXT NULL,
            remote_container VARCHAR(64) NULL,
            remote_id VARCHAR(80) NULL,
            permalink VARCHAR(500) NULL,
            source VARCHAR(10) NOT NULL DEFAULT 'panel',
            created_by INTEGER NULL,
            created_by_type VARCHAR(20) NULL,
            approved_by INTEGER NULL,
            approved_by_type VARCHAR(20) NULL,
            approved_at $ts NULL,
            claimed_at $ts NULL,
            published_at $ts NULL,
            created_at $ts NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at $ts NOT NULL DEFAULT CURRENT_TIMESTAMP
        )");
        if ($pg) {
            $db->exec('CREATE INDEX IF NOT EXISTS social_posts_status_idx ON social_posts (status, scheduled_at)');
            $db->exec('CREATE INDEX IF NOT EXISTS social_posts_post_idx ON social_posts (post_id)');
        }
    }

    public function down(): void
    {
        $db = Database::connect();
        $db->exec('DROP TABLE IF EXISTS social_posts');
        $db->exec('DROP TABLE IF EXISTS social_account_sites');
    }
}
