<?php
use Screenart\Musedock\Database;

/** Prórroga de un enlace de vista previa: alarga su validez sin cambiar la dirección (expires_at va en la firma). */
class AddExtendedUntilToBlogPostPreviews_2026_12_21_120000
{
    public function up(): void
    {
        $db = Database::connect();
        $pg = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'pgsql';
        if ($pg) {
            $db->exec("SET lock_timeout = '5s'");
        }
        $schema = $pg ? 'ANY (current_schemas(true))' : 'DATABASE()';
        $q = $db->query("SELECT 1 FROM information_schema.columns WHERE table_schema = {$schema} AND table_name = 'blog_post_previews' AND column_name = 'extended_until'");
        if (!$q->fetchColumn()) {
            $db->exec('ALTER TABLE blog_post_previews ADD COLUMN extended_until BIGINT NULL');
        }
    }

    public function down(): void
    {
        Database::connect()->exec('ALTER TABLE blog_post_previews DROP COLUMN extended_until');
    }
}
