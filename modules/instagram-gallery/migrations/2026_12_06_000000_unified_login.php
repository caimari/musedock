<?php

/**
 * Migration: instagram_connections.login_type + ig_config_id.
 *
 * Meta dejó de ofrecer el «inicio de sesión de Instagram» a las apps nuevas (finales de 2026):
 * solo tienen el «inicio de sesión unificado» (Facebook Login for Business con un identificador
 * de configuración y llamadas a graph.facebook.com). Las cuentas antiguas siguen con 'instagram'.
 */
class UnifiedLogin_2026_12_06_000000
{
    public function up()
    {
        $pdo = \Screenart\Musedock\Database::connect();
        $cols = [
            'login_type' => "VARCHAR(16) NOT NULL DEFAULT 'instagram'",
            'ig_config_id' => 'VARCHAR(32) NULL',
        ];
        $mysql = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql';
        foreach ($cols as $name => $def) {
            if ($mysql) {
                if (!$pdo->query("SHOW COLUMNS FROM instagram_connections LIKE '{$name}'")->fetch()) {
                    $pdo->exec("ALTER TABLE instagram_connections ADD COLUMN {$name} {$def}");
                }
            } else {
                $pdo->exec("ALTER TABLE instagram_connections ADD COLUMN IF NOT EXISTS {$name} {$def}");
            }
        }
    }
}
