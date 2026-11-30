<?php
use Screenart\Musedock\Database;

/**
 * Cross-Publisher (red editorial): cross_publish_queue.extra_languages.
 * Un resumen editorial se escribe en el idioma principal del medio; aquí se guardan los demás
 * idiomas activos del medio a los que se traduce (códigos separados por comas, p. ej. "en,ca").
 * Las traducciones se guardan en blog_post_translations del mismo post.
 * Idempotente; no hace nada si la tabla del plugin no existe. PostgreSQL y MySQL/MariaDB.
 */
class AddExtraLanguagesToCrossPublishQueue_2026_11_11_200000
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
        $exists = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = {$schemaSql} AND table_name = 'cross_publish_queue' AND column_name = 'extra_languages'");
        $exists->execute();
        if ($exists->fetchColumn()) {
            return;
        }
        $pdo->exec($pg
            ? 'ALTER TABLE cross_publish_queue ADD COLUMN extra_languages VARCHAR(100) DEFAULT NULL'
            : 'ALTER TABLE `cross_publish_queue` ADD COLUMN `extra_languages` VARCHAR(100) DEFAULT NULL');
    }

    public function down(): void { /* Se conserva la columna. */ }
}
