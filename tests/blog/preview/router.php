<?php
/**
 * Enrutador de pruebas (php -S): cada petición corre la aplicación real dentro de una transacción de BD que
 * NUNCA se confirma, con la tabla de enlaces como tabla temporal de la conexión. Nada queda en la base de datos.
 * Solo escucha en 127.0.0.1 mientras dura preview_link_test.php.
 */
if (PHP_SAPI !== 'cli-server') { exit(1); }
$root = dirname(__DIR__, 3);
$state = json_decode((string) file_get_contents((string) getenv('PREVIEW_TEST_STATE')), true);
require $root . '/vendor/autoload.php';
\Screenart\Musedock\Env::load();
$db = \Screenart\Musedock\Database::connect();
$db->exec('CREATE TEMP TABLE blog_post_previews (post_id INTEGER NOT NULL PRIMARY KEY, tenant_id INTEGER NULL, public_id CHAR(32) NOT NULL UNIQUE, nonce CHAR(64) NOT NULL, expires_at BIGINT NOT NULL, revoked_at TIMESTAMP NULL, revoked_reason VARCHAR(16) NULL, created_by INTEGER NULL, created_by_type VARCHAR(20) NULL, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, last_seen_at TIMESTAMP NULL, views INTEGER NOT NULL DEFAULT 0)');
$db->beginTransaction();
$db->exec("SET LOCAL lock_timeout = '2s'");
foreach ($state['sql'] ?? [] as [$sql, $params]) { $db->prepare($sql)->execute($params); }
register_shutdown_function(static function () use ($db, $state): void {
    $after = [];
    try {
        foreach ($state['probe'] ?? [] as $name => [$sql, $params]) { $q = $db->prepare($sql); $q->execute($params); $after[$name] = $q->fetchColumn(); }
    } catch (\Throwable $e) { $after['error'] = $e->getMessage(); }
    if ($db->inTransaction()) { $db->rollBack(); }
    file_put_contents(getenv('PREVIEW_TEST_STATE') . '.after', json_encode($after));
});
// Sin caché HTML ni tareas programadas: una petición de prueba no puede escribir ni borrar ficheros del sitio
foreach (['CRON_MODE' => 'real', 'HTML_CACHE_ENABLED' => 'false'] as $name => $value) { putenv("$name=$value"); $_ENV[$name] = $value; }
$vars = new ReflectionProperty(\Screenart\Musedock\Env::class, 'vars');
$vars->setAccessible(true);
$vars->setValue(null, array_merge($vars->getValue(), $state['env'] ?? []));
// Sesión solo en memoria, con los datos que fije la prueba
session_set_save_handler(new class($state['session'] ?? []) implements \SessionHandlerInterface {
    public function __construct(private array $data) {}
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false { $out = ''; foreach ($this->data as $k => $v) { $out .= $k . '|' . serialize($v); } return $out; }
    public function write(string $id, string $data): bool { return true; }
    public function destroy(string $id): bool { return true; }
    public function gc(int $max): int|false { return 0; }
}, true);
$_SERVER['REMOTE_ADDR'] = $state['ip'] ?? '192.0.2.10';
$_SERVER['HTTPS'] = 'on';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $root . '/public/index.php';
chdir($root . '/public');
require $root . '/public/index.php';
