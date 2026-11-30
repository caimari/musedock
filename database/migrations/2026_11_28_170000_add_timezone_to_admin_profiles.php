<?php
use Screenart\Musedock\Database;

/**
 * Zona horaria en el perfil de cada usuario del panel (admins y super_admins).
 * Las fechas del panel (format_date/format_time/format_datetime, user_datetime) se muestran en la zona
 * del usuario conectado; si no tiene, en la del sitio (ajuste timezone) y, si no, en UTC.
 * Columna nula = «la del sitio».
 */
class AddTimezoneToAdminProfiles_2026_11_28_170000
{
    public function up(): void
    {
        $db = Database::connect();
        $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        foreach (['admins', 'super_admins'] as $table) {
            $st = $db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=' . ($mysql ? 'DATABASE()' : 'current_schema()') . ' AND table_name=? AND column_name=?');
            $st->execute([$table, 'timezone']);
            if (!$st->fetchColumn()) {
                $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN timezone VARCHAR(64) NULL');
            }
        }
    }

    public function down(): void { /* Se conserva la columna: guarda la preferencia de cada usuario. */ }
}
