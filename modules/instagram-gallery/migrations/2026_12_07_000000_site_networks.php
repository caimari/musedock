<?php

/**
 * Migration: social_account_sites.networks — qué redes usa un sitio con una cuenta compartida.
 * NULL = las dos; 'instagram' o 'facebook' = solo esa (p. ej. MuseDiary: Instagram en @musediary.press
 * y Facebook en la Página de Muse Layer Media). 2026-12-07.
 */
class SiteNetworks_2026_12_07_000000
{
    public function up()
    {
        $pdo = \Screenart\Musedock\Database::connect();
        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql') {
            if (!$pdo->query("SHOW COLUMNS FROM social_account_sites LIKE 'networks'")->fetch()) {
                $pdo->exec('ALTER TABLE social_account_sites ADD COLUMN networks VARCHAR(40) NULL');
            }
        } else {
            $pdo->exec('ALTER TABLE social_account_sites ADD COLUMN IF NOT EXISTS networks VARCHAR(40) NULL');
        }
    }
}
