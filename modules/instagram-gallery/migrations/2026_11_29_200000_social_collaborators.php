<?php

/**
 * Migration: social_posts.collaborators — cuentas de Instagram invitadas como colaboradoras
 * (publicación «collab»: sale también en su perfil cuando aceptan). JSON con hasta 3 usuarios.
 */
class SocialCollaborators_2026_11_29_200000
{
    public function up()
    {
        $pdo = \Screenart\Musedock\Database::connect();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
        if ($driver === 'mysql') {
            $has = $pdo->query("SHOW COLUMNS FROM social_posts LIKE 'collaborators'")->fetch();
            if (!$has) $pdo->exec("ALTER TABLE social_posts ADD COLUMN collaborators TEXT NULL");
        } else {
            $pdo->exec("ALTER TABLE social_posts ADD COLUMN IF NOT EXISTS collaborators TEXT NULL");
        }
    }
}
