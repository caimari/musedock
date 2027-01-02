<?php
use Screenart\Musedock\Database;

/**
 * Anuncios «dentro del artículo» solo en algunas categorías.
 * only_category_ids: ids de blog_categories separados por comas; vacío = en todos los artículos.
 */
class AddOnlyCategoryIdsToAdUnits_2027_01_02_150000
{
    public function up(): void
    {
        $pdo = Database::connect();
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql') {
            $pdo->exec('ALTER TABLE ad_units ADD COLUMN IF NOT EXISTS only_category_ids VARCHAR(255) NULL');
        } elseif (!$pdo->query("SHOW COLUMNS FROM ad_units LIKE 'only_category_ids'")->fetch()) {
            $pdo->exec('ALTER TABLE ad_units ADD COLUMN only_category_ids VARCHAR(255) NULL');
        }
    }

    public function down(): void { /* Se conserva la columna. */ }
}
