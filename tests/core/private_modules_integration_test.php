<?php
/**
 * Módulos privados contra el CMS REAL (solo lectura): carga de módulos públicos y privados, doble carga, vistas Blade,
 * listado del gestor de módulos, ejecutor de tareas (cli/module-run.php) y licencia.
 * Usa una carpeta privada TEMPORAL (constante PRIVATE_MODULES_PATH solo en este proceso): no toca el .env, la base
 * de datos (solo SELECT), ni ningún módulo, tarea programada o dato real.
 * Uso: php tests/core/private_modules_integration_test.php
 */
if (php_sapi_name() !== 'cli') { exit(1); }
define('APP_ROOT', dirname(__DIR__, 2));

$tmp = sys_get_temp_dir() . '/mdk_pm_int_' . bin2hex(random_bytes(4));
$priv = $tmp . '/private-modules';
mkdir($priv, 0775, true);

$ok = 0; $bad = 0;
$check = function (bool $c, string $n) use (&$ok, &$bad) { $c ? $ok++ : $bad++; echo ($c ? 'OK   ' : 'FAIL ') . "$n\n"; };
$rm = function (string $d) use (&$rm) { foreach (glob($d . '/{,.}[!.]*', GLOB_BRACE) ?: [] as $f) { is_dir($f) && !is_link($f) ? $rm($f) : @unlink($f); } @rmdir($d); };
$put = function (string $file, string $content) { @mkdir(dirname($file), 0775, true); file_put_contents($file, $content); };

// Fixtures: un módulo privado normal, uno comercial sin licencia, un duplicado de un módulo PÚBLICO real y una carpeta de preparación.
$put("$priv/testmod-privado/module.json", json_encode(['name' => 'Test privado', 'slug' => 'testmod-privado', 'version' => '0.0.1']));
$put("$priv/testmod-privado/views/tenant/testmod-privado/pagina.blade.php", "PRIVADA-OK {{ \$x ?? 'sin x' }}");
$put("$priv/testmod-privado/commands/Hola.php", "<?php echo 'TAREA-PRIVADA-EJECUTADA args=' . implode(',', array_slice(\$argv, 1)) . \"\\n\";");
$put("$priv/testmod-comercial/module.json", json_encode(['name' => 'Test comercial', 'slug' => 'testmod-comercial', 'license' => ['required' => true, 'product' => 'zz-producto-de-prueba-sin-licencia']]));
$put("$priv/testmod-comercial/commands/Hola.php", "<?php echo 'NO-DEBE-EJECUTARSE' . \"\\n\";");
$put("$priv/blog/module.json", json_encode(['name' => 'COPIA PRIVADA DUPLICADA', 'slug' => 'blog']));
$put("$priv/blog/commands/Hola.php", "<?php echo 'DUPLICADO-EJECUTADO' . \"\\n\";");
$put("$priv/_staging/module.json", json_encode(['name' => 'staging', 'slug' => '_staging']));

// Lanza un proceso que define PRIVATE_MODULES_PATH y ejecuta el código dado (el CMS real, sin tocar nada).
$child = function (string $code) use ($priv, $tmp): string {
    $f = $tmp . '/child_' . bin2hex(random_bytes(3)) . '.php';
    file_put_contents($f, "<?php\ndefine('PRIVATE_MODULES_PATH', " . var_export($priv, true) . ");\n" . $code);
    // stderr aparte: el aviso de «módulo duplicado» sale por ahí y no debe mezclarse con lo que se imprime
    return (string) shell_exec('php ' . escapeshellarg($f) . ' 2>/dev/null');
};

$app = APP_ROOT;
$boot = "define('APP_ROOT', " . var_export($app, true) . ");\nrequire_once APP_ROOT . '/vendor/autoload.php';\nrequire_once APP_ROOT . '/core/Env.php';\n\\Screenart\\Musedock\\Env::load();\n";

try {
    // ── 1. Carga: públicos y privados, sin doble carga ──────────────────────────
    $out = $child($boot . <<<'PHP'
use Screenart\Musedock\ModulePaths;
$all = ModulePaths::all();
echo 'total=', count($all), "\n";
echo 'priv=', ModulePaths::origin('testmod-privado'), "\n";
echo 'ig=', ModulePaths::origin('blog'), '|', ModulePaths::path('blog'), "\n";
echo 'staging=', var_export(isset($all['_staging']), true), "\n";
echo 'dups=', json_encode(array_keys(ModulePaths::duplicates())), "\n";
echo 'publicos=', count(array_filter($all, fn($m) => $m['origin'] === 'public')), "\n";
$names = array_map('basename', array_column($all, 'path'));
echo 'repetidos=', count($names) - count(array_unique($names)), "\n";
PHP);
    preg_match('/total=(\d+)/', $out, $m); $total = (int) ($m[1] ?? 0);
    preg_match('/publicos=(\d+)/', $out, $m); $pub = (int) ($m[1] ?? 0);
    $check($pub === count(glob(APP_ROOT . '/modules/*', GLOB_ONLYDIR)) && $total === $pub + 2, 'todos los módulos públicos reales siguen y se añaden 2 privados (testmod-privado y testmod-comercial)');
    $check(str_contains($out, 'priv=private'), 'módulo privado resuelto como privado');
    $check(str_contains($out, 'ig=public|' . APP_ROOT . '/modules/blog'), 'duplicado de un módulo público REAL: gana el público');
    $check(str_contains($out, 'staging=false'), '_staging no es módulo');
    $check(str_contains($out, 'dups=["blog"]'), 'el duplicado queda registrado');
    $check(str_contains($out, 'repetidos=0'), 'ausencia de doble carga: ningún slug repetido');

    // ── 2. Vistas Blade ─────────────────────────────────────────────────────────
    $out = $child($boot . <<<'PHP'
$m = new ReflectionMethod(\Screenart\Musedock\View::class, 'tryFindModuleView');
$m->setAccessible(true);
echo 'vista=', var_export($m->invoke(null, 'testmod-privado.pagina', 'tenant'), true), "\n";
echo 'vista_publica=', var_export($m->invoke(null, 'instagram-gallery.instagram.gallery', 'tenant'), true), "\n";
$cache = sys_get_temp_dir() . '/mdk_blade_' . bin2hex(random_bytes(3));
mkdir($cache, 0775, true);
$blade = new \Screenart\Musedock\BladeExtended(APP_ROOT . '/core/Views', $cache, 0);
$r = new ReflectionMethod(\Screenart\Musedock\View::class, 'registerModuleNamespaces');
$r->setAccessible(true);
$r->invoke(null, $blade);
try { echo 'render=', $blade->run('TestmodPrivado::tenant.testmod-privado.pagina', ['x' => 'X1']), "\n"; } catch (Throwable $e) { echo 'render_error=', $e->getMessage(), "\n"; }
array_map('unlink', glob($cache . '/*')); @rmdir($cache);
PHP);
    $check(str_contains($out, "vista='TestmodPrivado::tenant/testmod-privado/pagina'"), 'tryFindModuleView encuentra la vista de un módulo privado');
    $check(str_contains($out, 'vista_publica=NULL') || str_contains($out, "vista_publica='"), 'tryFindModuleView sigue respondiendo para un módulo público (sin error)');
    $check(str_contains($out, 'render=PRIVADA-OK X1'), 'la vista Blade del módulo privado se renderiza con su namespace');

    // ── 3. Gestor de módulos (solo lectura) ─────────────────────────────────────
    $out = $child($boot . <<<'PHP'
require_once APP_ROOT . '/config/config.php';
require_once APP_ROOT . '/core/helpers.php';
$list = \Screenart\Musedock\Services\ModuleManager::scanModules();
echo 'n=', count($list), "\n";
echo 'priv=', $list['testmod-privado']['origin'] ?? 'NO', "\n";
echo 'ig=', $list['blog']['origin'] ?? 'NO', '|', $list['blog']['version'] ?? '?', "\n";
echo 'ig_name=', $list['blog']['name'] ?? '?', "\n";
PHP);
    $check(str_contains($out, 'priv=private'), 'scanModules lista el módulo privado con origen «private»');
    $check(str_contains($out, 'ig=public|') && !str_contains($out, 'COPIA PRIVADA DUPLICADA'), 'scanModules: el módulo público real no lo sustituye su duplicado privado');

    // ── 4. Ejecutor de tareas ───────────────────────────────────────────────────
    $run = function (string $slug, string $task, string $extra = '') use ($priv): string {
        $f = sys_get_temp_dir() . '/mdk_run_' . bin2hex(random_bytes(3)) . '.php';
        file_put_contents($f, "<?php\ndefine('PRIVATE_MODULES_PATH', " . var_export($priv, true) . ");\n\$argv = ['module-run.php', " . var_export($slug, true) . ", " . var_export($task, true) . "$extra];\nrequire " . var_export(APP_ROOT . '/cli/module-run.php', true) . ";\n");
        $o = (string) shell_exec('php ' . escapeshellarg($f) . ' 2>&1; echo "RC=$?" | grep -v "Cannot load"');
        @unlink($f);
        return $o;
    };
    $o = $run('testmod-privado', 'Hola', ", 'a', 'b'");
    $check(str_contains($o, 'TAREA-PRIVADA-EJECUTADA args=a,b'), 'module-run ejecuta la tarea de un módulo privado con sus argumentos');
    $o = $run('testmod-comercial', 'Hola');
    $check(!str_contains($o, 'NO-DEBE-EJECUTARSE') && str_contains($o, 'dormido por licencia (missing)') && str_contains($o, 'RC=0'), 'módulo comercial sin licencia: no se ejecuta, avisa y sale con código 0 (el cron no falla)');
    $o = $run('blog', 'Hola');
    $check(!str_contains($o, 'DUPLICADO-EJECUTADO'), 'con un duplicado privado de un módulo público, module-run nunca ejecuta la copia privada');
    $o = $run('testmod-privado', '../boot');
    $check(str_contains($o, 'Uso:') && str_contains($o, 'RC=1'), 'module-run rechaza una tarea con ruta');
    $o = $run('testmod-privado', 'NoExiste');
    $check(str_contains($o, 'no tiene la tarea') && str_contains($o, 'RC=2'), 'tarea inexistente: código 2');
    $o = $run('../etc', 'Hola');
    $check(str_contains($o, 'no existe') && str_contains($o, 'RC=2'), 'slug con ruta: rechazado');

    // ── 5. Licencia sobre el cargador y el MCP ─────────────────────────────────
    $out = $child($boot . <<<'PHP'
use Screenart\Musedock\ModuleLicense;
echo 'comercial=', var_export(ModuleLicense::allows('testmod-comercial'), true), '|', ModuleLicense::state('testmod-comercial')['state'], "\n";
echo 'privado=', var_export(ModuleLicense::allows('testmod-privado'), true), "\n";
echo 'ig=', var_export(ModuleLicense::allows('blog'), true), "\n";
echo 'social_codeDir=', \Screenart\Musedock\Services\Mcp\Direct\SocialActions::codeDir(), "\n";
PHP);
    $check(str_contains($out, 'comercial=false|missing'), 'módulo comercial sin licencia: no se permite su carga');
    $check(str_contains($out, 'privado=true') && str_contains($out, 'ig=true'), 'módulos sin requisito de licencia (un privado normal y uno público real): se permiten');
    // En este proceso la carpeta privada es la temporal (sin instagram-gallery) y el módulo ya no está en modules/:
    // el núcleo debe seguir funcionando y el MCP social ocultarse (sin módulo no hay herramientas sociales).
    $check(preg_match('/^social_codeDir=$/m', $out) === 1, 'sin el módulo Redes sociales disponible, SocialActions::codeDir() es null (el MCP social se oculta, sin error)');
} catch (Throwable $e) {
    $bad++;
    echo 'FAIL excepción: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
} finally {
    $rm($tmp);
}
echo "\n$ok correctas, $bad fallidas.\n";
exit($bad ? 1 : 0);
