<?php

/**
 * Migration: media_url, thumbnail_url y permalink de instagram_posts pasan a TEXT.
 *
 * Las URL firmadas del CDN de Instagram superan los 500 caracteres; con VARCHAR(500) cada
 * publicación fallaba al guardarse («value too long») y la galería web quedaba siempre vacía
 * aunque la sincronización dijera OK (2026-11-29, cuenta @screeneditorial: 0 posts).
 */
class LongMediaUrls_2026_11_29_000000
{
    public function up()
    {
        $pdo = \Screenart\Musedock\Database::connect();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql') {
            $pdo->exec("ALTER TABLE instagram_posts
                MODIFY media_url TEXT DEFAULT NULL,
                MODIFY thumbnail_url TEXT DEFAULT NULL,
                MODIFY permalink TEXT NOT NULL");
        } else {
            $pdo->exec("ALTER TABLE instagram_posts
                ALTER COLUMN media_url TYPE TEXT,
                ALTER COLUMN thumbnail_url TYPE TEXT,
                ALTER COLUMN permalink TYPE TEXT");
        }

        error_log('InstagramGallery: instagram_posts URL columns widened to TEXT');
    }
}
