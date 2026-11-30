<?php
/** Cifra los permisos y claves de Meta que aún estén guardados en claro. Se puede repetir sin efecto. */
if (PHP_SAPI !== 'cli') { exit(1); }
require __DIR__ . '/boot.php';
use Modules\InstagramGallery\Models\InstagramConnection;
use Modules\InstagramGallery\Services\SocialSecret;

$done = 0;
foreach ($pdo->query('SELECT * FROM instagram_connections')->fetchAll(PDO::FETCH_ASSOC) as $row) {
    foreach (InstagramConnection::SECRETS as $field) {
        if (!empty($row[$field]) && !SocialSecret::isEncrypted($row[$field])) {
            $pdo->prepare("UPDATE instagram_connections SET {$field} = ? WHERE id = ?")->execute([SocialSecret::encrypt($row[$field]), $row['id']]);
            $done++;
        }
    }
}
echo "Campos cifrados: {$done}\n";
