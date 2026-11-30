<?php
/**
 * Guardián de puntos de entrada del pool PHP-FPM del CMS (auditoría 2026-11-30).
 *
 * Se carga con php_admin_value[auto_prepend_file] en /etc/php/8.3/fpm/pool.d/musedock.conf,
 * antes de cualquier script. Caddy pasa a PHP-FPM cualquier *.php que exista bajo public/,
 * así que un .php que llegara a escribirse en public/uploads, public/media, public/assets…
 * se ejecutaría. Aquí solo se permiten los puntos de entrada reales del CMS; cualquier otro
 * script recibe un 404 sin ejecutarse. Cubre a la vez musedock.com, *.musedock.com y los
 * dominios de tenants dados de alta por la API de Caddy, sin tocar la configuración de Caddy.
 *
 * Sin dependencias ni variables globales persistentes: no debe interferir con index.php.
 */
(static function (): void {
    if (PHP_SAPI !== 'fpm-fcgi') {
        return;
    }
    $public = __DIR__ . '/../../public';
    // CardDAV/CalDAV (Baïkal) comparte este pool: sus ficheros son de root y no los puede
    // escribir el usuario web, así que se permiten sus puntos de entrada exactos.
    $baikal = '/opt/musedock-carddav/baikal/html';
    $script = (string) ($_SERVER['SCRIPT_FILENAME'] ?? '');
    $allowed = [
        realpath($public . '/index.php'),
        realpath($public . '/install/index.php'),
    ];
    // Las rutas de Baïkal solo se resuelven si la petición es suya: en pools cuyo open_basedir
    // no incluye /opt, un realpath() fuera de él llenaría el log de avisos.
    if (str_starts_with($script, $baikal . '/')) {
        foreach (['/index.php', '/dav.php', '/card.php', '/cal.php', '/admin/index.php', '/admin/install/index.php'] as $entry) {
            $allowed[] = realpath($baikal . $entry);
        }
    }
    $allowed = array_filter($allowed);
    $real = $script !== '' ? realpath($script) : false;
    if ($real !== false && in_array($real, $allowed, true)) {
        return;
    }
    error_log('fpm_entry_guard: bloqueado script no permitido ' . $script . ' (' . ($_SERVER['REQUEST_URI'] ?? '') . ')');
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    header('Cache-Control: no-store');
    echo 'Not Found';
    exit;
})();
