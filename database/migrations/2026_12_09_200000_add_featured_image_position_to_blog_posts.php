<?php
use Screenart\Musedock\Database;

/**
 * Posición de la imagen destacada en las tarjetas (punto focal «X% Y%»).
 * NULL = centrada, como hasta ahora.
 */
class AddFeaturedImagePositionToBlogPosts_2026_12_09_200000
{
    public function up(): void
    {
        $pdo = Database::connect();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql') {
            $pdo->exec('ALTER TABLE blog_posts ADD COLUMN IF NOT EXISTS featured_image_position VARCHAR(20) NULL');
            return;
        }
        $has = $pdo->query("SHOW COLUMNS FROM blog_posts LIKE 'featured_image_position'")->fetch();
        if (!$has) {
            $pdo->exec('ALTER TABLE blog_posts ADD COLUMN featured_image_position VARCHAR(20) NULL');
        }
    }

    public function down(): void { /* Se conserva la columna. */ }
}
