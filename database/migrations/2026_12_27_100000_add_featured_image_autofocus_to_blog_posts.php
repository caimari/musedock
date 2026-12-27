<?php
use Screenart\Musedock\Database;

/**
 * Encuadre automático de las tarjetas (Services\CardAutoFocus).
 * featured_image_autofocus: «X% Y%» calculado a partir de las caras, o «none».
 * featured_image_autofocus_src: imagen que se analizó; si la portada cambia se recalcula.
 * Las entradas que ya existen se marcan como analizadas para no cambiar su aspecto:
 * solo se encuadran solas las portadas nuevas o cambiadas desde ahora.
 */
class AddFeaturedImageAutofocusToBlogPosts_2026_12_27_100000
{
    public function up(): void
    {
        $pdo = Database::connect();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'pgsql') {
            $pdo->exec('ALTER TABLE blog_posts ADD COLUMN IF NOT EXISTS featured_image_autofocus VARCHAR(20) NULL');
            $pdo->exec('ALTER TABLE blog_posts ADD COLUMN IF NOT EXISTS featured_image_autofocus_src TEXT NULL');
        } else {
            if (!$pdo->query("SHOW COLUMNS FROM blog_posts LIKE 'featured_image_autofocus'")->fetch()) {
                $pdo->exec('ALTER TABLE blog_posts ADD COLUMN featured_image_autofocus VARCHAR(20) NULL');
            }
            if (!$pdo->query("SHOW COLUMNS FROM blog_posts LIKE 'featured_image_autofocus_src'")->fetch()) {
                $pdo->exec('ALTER TABLE blog_posts ADD COLUMN featured_image_autofocus_src TEXT NULL');
            }
        }
        $pdo->exec("UPDATE blog_posts SET featured_image_autofocus_src = featured_image
                    WHERE featured_image_autofocus_src IS NULL AND featured_image IS NOT NULL AND featured_image <> ''");
    }

    public function down(): void { /* Se conservan las columnas. */ }
}
