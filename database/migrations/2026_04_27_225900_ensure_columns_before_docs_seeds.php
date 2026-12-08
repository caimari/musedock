<?php

use Screenart\Musedock\Database;

/**
 * Instalación limpia: las migraciones que siembran documentación (2026_04_27_230001_seed_dns_multiprovider_docs
 * y siguientes) insertan en blog_posts.post_type, columna que ninguna migración creaba hasta
 * 2026_10_19_220000_add_columns_missing_from_migrations. En una base nueva fallaba con
 * «column "post_type" of relation "blog_posts" does not exist» (instalación de layerdomains.com, 2026-12-08).
 *
 * Adelanta las columnas de blog_posts de aquella migración. Solo añade las que falten: en instalaciones
 * existentes no cambia nada. Autónoma a propósito (no incluye el fichero de octubre: MigrationManager
 * lo carga con require y declararía la clase dos veces).
 */
class EnsureColumnsBeforeDocsSeeds_2026_04_27_225900
{
    /** columna => [definición PostgreSQL, definición MySQL] */
    private const BLOG_POSTS_COLUMNS = [
        'post_type' => ["VARCHAR(20) NOT NULL DEFAULT 'post'", "VARCHAR(20) NOT NULL DEFAULT 'post'"],
        'facebook_posted_at' => ['TIMESTAMP NULL', 'DATETIME NULL DEFAULT NULL'],
        'facebook_post_id' => ['VARCHAR(100) NULL', 'VARCHAR(100) NULL DEFAULT NULL'],
        'facebook_permalink' => ['VARCHAR(500) NULL', 'VARCHAR(500) NULL DEFAULT NULL'],
    ];

    public function up(): void
    {
        $pdo = Database::connect();
        $pg = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql';
        $schemaSql = $pg ? 'current_schema()' : 'DATABASE()';

        $tableExists = $pdo->prepare("SELECT 1 FROM information_schema.tables WHERE table_schema = {$schemaSql} AND table_name = 'blog_posts'");
        $tableExists->execute();
        if (!$tableExists->fetchColumn()) {
            return;
        }

        $columnExists = $pdo->prepare("SELECT 1 FROM information_schema.columns WHERE table_schema = {$schemaSql} AND table_name = 'blog_posts' AND column_name = ?");
        foreach (self::BLOG_POSTS_COLUMNS as $col => [$pgDef, $myDef]) {
            $columnExists->execute([$col]);
            if ($columnExists->fetchColumn()) {
                continue;
            }
            $pdo->exec($pg
                ? "ALTER TABLE blog_posts ADD COLUMN {$col} {$pgDef}"
                : "ALTER TABLE `blog_posts` ADD COLUMN `{$col}` {$myDef}");
        }
    }

    public function down(): void
    {
        // Nada que revertir: las columnas las gestiona 2026_10_19_220000.
    }
}
