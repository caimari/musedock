<?php
use Screenart\Musedock\Database;

/**
 * Formato de fecha en el perfil de cada usuario del panel (admins y super_admins).
 * Guarda la clave de un formato de date_format_presets() (es, us, iso, de, long).
 * Columna nula = «el del sitio» (ajustes date_format y time_format).
 */
class AddDateFormatToAdminProfiles_2026_12_26_120000
{
    public function up(): void
    {
        $db = Database::connect();
        $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        foreach (['admins', 'super_admins'] as $table) {
            $st = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=' . ($mysql ? 'DATABASE()' : 'current_schema()') . ' AND table_name=? AND column_name=?');
            $st->execute([$table, 'date_format']);
            if (!$st->fetchColumn()) {
                $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN date_format VARCHAR(16) NULL');
            }
        }
    }

    public function down(): void { /* Se conserva la columna: guarda la preferencia de cada usuario. */ }
}
