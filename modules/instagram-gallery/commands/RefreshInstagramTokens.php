<?php
/**
 * Renueva los permisos de Instagram (duran 60 días) cuando les quedan menos de 25 y avisa si no se puede.
 * Comprueba además que el permiso de cada Página de Facebook sigue sirviendo. Cron diario.
 */
if (PHP_SAPI !== 'cli') { exit(1); }
require __DIR__ . '/boot.php';
use Modules\InstagramGallery\Models\InstagramConnection;
use Modules\InstagramGallery\Services\InstagramApiService;
use Modules\InstagramGallery\Services\SocialQueue;

$log = static fn (string $m) => print('[' . date('Y-m-d H:i:s') . "] $m\n");
foreach ($pdo->query('SELECT id FROM instagram_connections ORDER BY id')->fetchAll(PDO::FETCH_COLUMN) as $id) {
    $c = InstagramConnection::find((int) $id);
    if (!$c || str_starts_with($c->instagram_user_id, 'draft-')) {
        continue;
    }
    $problem = '';
    $api = InstagramApiService::forConnection($c);
    $days = (int) floor((strtotime($c->token_expires_at) - time()) / 86400);
    if ($c->is_active && $c->access_token !== '' && $days >= 0 && $days < 25) {
        try {
            $t = $api->refreshToken($c->access_token);
            $c->update(['access_token' => $t['access_token'], 'token_expires_at' => InstagramApiService::calculateExpirationDate((int) $t['expires_in']), 'last_error' => null]);
            $days = (int) floor(((int) $t['expires_in']) / 86400);
            $log("@{$c->username}: renovado, {$days} días");
        } catch (\Throwable $e) {
            $c->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
            $log("@{$c->username}: no se pudo renovar: " . $e->getMessage());
            if ($days < 15) {
                $problem = "Instagram @{$c->username}: quedan {$days} días de permiso y no se pudo renovar. " . $e->getMessage();
            }
        }
    } elseif ($c->is_active && $days < 0) {
        $problem = "Instagram @{$c->username}: el permiso ha caducado. Pulsa «Reautorizar IG» en Redes sociales.";
    }
    // Inicio de sesión unificado: el permiso no caduca, pero Meta puede retirarlo (cuenta fuera del
    // portfolio, acceso de la app quitado…). Se comprueba cada día leyendo el perfil.
    if ($problem === '' && $c->is_active && $c->isUnified() && $c->access_token !== '') {
        try {
            $api->getUserProfile($c->access_token);
            if ($c->last_error) {
                $c->update(['last_error' => null]);
            }
        } catch (\Modules\InstagramGallery\Services\MetaApiException $e) {
            if (!$e->uncertain) {
                $c->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
                $problem = "Instagram @{$c->username}: Meta ya no acepta el permiso. Pulsa «Reautorizar IG» en Redes sociales. " . $e->getMessage();
            }
        } catch (\Throwable $e) {
            $log("@{$c->username}: no se pudo comprobar: " . $e->getMessage());
        }
    }
    if ($c->facebookReady()) {
        try {
            $api->facebookPageName((string) $c->facebook_page_id, (string) $c->facebook_page_token);
        } catch (\Modules\InstagramGallery\Services\MetaApiException $e) {
            if (!$e->uncertain) {
                $problem = trim($problem . " Facebook «{$c->facebook_page_name}»: el permiso de la Página ya no sirve. Desvincúlala y vuelve a vincularla. " . $e->getMessage());
            }
        }
    }
    $c->update(['checked_at' => gmdate('Y-m-d H:i:s')]);
    // Un aviso por semana como mucho, y solo de cuentas en uso
    $q = $pdo->prepare('SELECT COUNT(*) FROM social_account_sites WHERE connection_id = ?');
    $q->execute([$c->id]);
    $inUse = (int) $q->fetchColumn() > 0 || (!$c->isShared() && strtotime($c->token_expires_at) > time() - 30 * 86400);
    if ($problem !== '' && $inUse && (!$c->alerted_at || strtotime($c->alerted_at . ' UTC') < time() - 7 * 86400)) {
        SocialQueue::alert('Una cuenta de redes necesita atención', 'A social account needs attention', $problem);
        $c->update(['alerted_at' => gmdate('Y-m-d H:i:s')]);
        $log($problem);
    } elseif ($problem === '' && $c->alerted_at) {
        $c->update(['alerted_at' => null]);
    }
}
