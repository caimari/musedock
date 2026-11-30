<?php
use Screenart\Musedock\Database;

/**
 * Fuente original de un artículo derivado o sindicado (red editorial festivales → medios).
 * blog_posts.source_url: URL de la pieza en la que se basa el artículo; el frontend la
 * declara como `isBasedOn` en el JSON-LD. Idempotente; PostgreSQL y MySQL/MariaDB.
 */
class AddSourceUrlToBlogPosts_2026_11_11_120000
{
    public function up(): void
    {
        $pdo = Database::connect();
        $pg = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql';
        $schemaSql = $pg ? 'current_schema()' : 'DATABASE()';

        $exists = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = {$schemaSql} AND table_name = 'blog_posts' AND column_name = 'source_url'");
        $exists->execute();
        if ($exists->fetchColumn()) {
            return;
        }
        $pdo->exec($pg
            ? 'ALTER TABLE blog_posts ADD COLUMN source_url VARCHAR(500) NULL'
            : 'ALTER TABLE `blog_posts` ADD COLUMN `source_url` VARCHAR(500) NULL DEFAULT NULL');
    }

    public function down(): void { /* Se conserva la columna. */ }
}
