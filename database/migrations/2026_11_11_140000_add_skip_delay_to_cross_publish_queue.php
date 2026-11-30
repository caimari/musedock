<?php
use Screenart\Musedock\Database;

/**
 * Cross-Publisher (red editorial): cross_publish_queue.skip_delay.
 * Un resumen editorial espera por defecto 48 h desde la publicación del original; con
 * skip_delay se genera en la siguiente pasada del cron (el original ya está indexado).
 * Idempotente; no hace nada si la tabla del plugin no existe. PostgreSQL y MySQL/MariaDB.
 */
class AddSkipDelayToCrossPublishQueue_2026_11_11_140000
{
    public function up(): void
    {
        $pdo = Database::connect();
        $pg = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql';
        $schemaSql = $pg ? 'current_schema()' : 'DATABASE()';

        $table = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = {$schemaSql} AND table_name = 'cross_publish_queue'");
        $table->execute();
        if (!$table->fetchColumn()) {
            return;
        }
        $exists = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = {$schemaSql} AND table_name = 'cross_publish_queue' AND column_name = 'skip_delay'");
        $exists->execute();
        if ($exists->fetchColumn()) {
            return;
        }
        $pdo->exec($pg
            ? 'ALTER TABLE cross_publish_queue ADD COLUMN skip_delay BOOLEAN NOT NULL DEFAULT FALSE'
            : 'ALTER TABLE `cross_publish_queue` ADD COLUMN `skip_delay` TINYINT(1) NOT NULL DEFAULT 0');
    }

    public function down(): void { /* Se conserva la columna. */ }
}
