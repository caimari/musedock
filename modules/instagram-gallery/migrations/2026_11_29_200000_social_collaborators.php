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

        // Instalación limpia: la migración del core 2026_11_25_220000_social_publisher_queue crea social_posts
        // solo si el módulo ya estaba instalado; si se ejecutó antes que las tablas del módulo, no la creó.
        // Se relanza aquí (es idempotente) para que la tabla exista antes de modificarla.
        $exists = $driver === 'pgsql'
            ? $pdo->query("SELECT to_regclass('social_posts')")->fetchColumn()
            : $pdo->query("SHOW TABLES LIKE 'social_posts'")->fetchColumn();
        if (!$exists) {
            if (!class_exists('SocialPublisherQueue_2026_11_25_220000')) {
                require_once (defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 3)) . '/database/migrations/2026_11_25_220000_social_publisher_queue.php';
            }
            (new \SocialPublisherQueue_2026_11_25_220000())->up();
        }
        if ($driver === 'mysql') {
            $has = $pdo->query("SHOW COLUMNS FROM social_posts LIKE 'collaborators'")->fetch();
            if (!$has) $pdo->exec("ALTER TABLE social_posts ADD COLUMN collaborators TEXT NULL");
        } else {
            $pdo->exec("ALTER TABLE social_posts ADD COLUMN IF NOT EXISTS collaborators TEXT NULL");
        }
    }
}
