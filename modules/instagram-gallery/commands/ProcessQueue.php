<?php
/**
 * Cola de publicaciones en redes (cron cada minuto): prepara propuestas de los artículos nuevos y publica lo aprobado
 * que ya toca. No publica nada que no haya aprobado una persona. Sin trabajo, no escribe nada.
 */
if (PHP_SAPI !== 'cli') { exit(1); }
require __DIR__ . '/boot.php';
use Modules\InstagramGallery\Services\SocialCard;
use Modules\InstagramGallery\Services\SocialQueue;

$lock = fopen(APP_ROOT . '/storage/cache/.cron-social-publisher.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}
if (function_exists('proc_nice')) {
    @proc_nice(10);
}
@ini_set('memory_limit', '384M');
$log = static fn (string $m) => print('[' . date('Y-m-d H:i:s') . "] $m\n");
try {
    $queue = SocialQueue::make($pdo);
    foreach ($queue->run() as $id => $result) {
        $log("Publicación #{$id}: {$result}");
    }
    if ($n = $queue->autoPropose()) {
        $log("Propuestas preparadas: {$n}");
    }
    if (date('H:i') === '03:40' && ($n = SocialCard::cleanup($pdo))) {
        $log("Imágenes antiguas borradas: {$n}");
    }
} catch (\Throwable $e) {
    $log('ERROR ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
}
