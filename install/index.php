<?php
/**
 * MuseDock CMS - Web Installer
 *
 * Installation wizard for setting up MuseDock CMS.
 * Supports both manual composer install and automatic installation.
 */

// A configured installation must never reopen if the database is unavailable.
// Exception: the browser session that wrote .env during THIS installation may retry until install.lock
// exists (otherwise any failure after step 1 — e.g. a migration — left the installer locked forever).
session_start();
$installLocked = file_exists(dirname(__DIR__) . '/install.lock') || file_exists(dirname(__DIR__) . '/core/install.lock');
$envWrittenByThisSession = !empty($_SESSION['install_env_created']);
if ($installLocked || (file_exists(dirname(__DIR__) . '/.env') && !$envWrittenByThisSession)) {
    http_response_code(404);
    header('Cache-Control: no-store');
    exit('Not found');
}

// Error reporting for installation
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Constants
define('INSTALL_PATH', __DIR__);
define('ROOT_PATH', dirname(__DIR__));
define('MIN_PHP_VERSION', '8.0.0');

// Session for wizard steps (started above, before the lock check)

// Initialize step
if (!isset($_SESSION['install_step'])) {
    $_SESSION['install_step'] = 1;
}

// CSRF Token
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// =========== TRANSLATIONS ===========
$translations = require __DIR__ . '/i18n.php';

// Detect language from browser or session
$supportedLangs = ['en', 'es'];
$defaultLang = 'es'; // Spanish by default

// Check if language is set via GET or session
if (isset($_GET['lang']) && in_array($_GET['lang'], $supportedLangs)) {
    $_SESSION['install_lang'] = $_GET['lang'];
}

// Get current language
$currentLang = $_SESSION['install_lang'] ?? null;

// Auto-detect from browser if not set
if (!$currentLang) {
    $browserLang = substr($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? 'es', 0, 2);
    $currentLang = in_array($browserLang, $supportedLangs) ? $browserLang : $defaultLang;
    $_SESSION['install_lang'] = $currentLang;
}

$t = $translations[$currentLang] ?? $translations['es'];

// Translation helper function
function __($key, $default = null) {
    global $t;
    return $t[$key] ?? $default ?? $key;
}

// Check if already installed (verify lock file + env + database)
$installLockExists = file_exists(ROOT_PATH . '/install.lock') || file_exists(ROOT_PATH . '/core/install.lock');
$envExists = file_exists(ROOT_PATH . '/.env');
$databaseConfigured = false;

if ($installLockExists && $envExists) {
    // Also verify database is configured and accessible
    try {
        require_once ROOT_PATH . '/core/Env.php';
        \Screenart\Musedock\Env::load(ROOT_PATH . '/.env');

        $dbHost = \Screenart\Musedock\Env::get('DB_HOST');
        $dbName = \Screenart\Musedock\Env::get('DB_NAME');
        $dbUser = \Screenart\Musedock\Env::get('DB_USER');
        $dbPass = \Screenart\Musedock\Env::get('DB_PASS');
        $dbDriver = \Screenart\Musedock\Env::get('DB_DRIVER', 'mysql');
        $dbPort = \Screenart\Musedock\Env::get('DB_PORT', '3306');

        if (!empty($dbHost) && !empty($dbName) && !empty($dbUser)) {
            // Try to connect to database
            $dsn = "{$dbDriver}:host={$dbHost};port={$dbPort};dbname={$dbName}";
            $pdo = new PDO($dsn, $dbUser, $dbPass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

            // Check if migrations table exists (indicates DB is initialized)
            $stmt = $pdo->query("SHOW TABLES LIKE 'migrations'");
            $databaseConfigured = $stmt->rowCount() > 0;
        }
    } catch (Throwable $e) {
        // Database not accessible, continue to installer
        $databaseConfigured = false;
    }

    // Only block access if everything is properly configured
    if ($databaseConfigured) {
        http_response_code(403);
        ?>
        <!DOCTYPE html>
        <html lang="es">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>Instalación Completada</title>
            <style>
                * { margin: 0; padding: 0; box-sizing: border-box; }
                body {
                    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    padding: 20px;
                }
                .container {
                    max-width: 700px;
                    background: white;
                    border-radius: 10px;
                    box-shadow: 0 10px 40px rgba(0,0,0,0.2);
                    padding: 50px 40px;
                    text-align: center;
                }
                .icon {
                    font-size: 80px;
                    margin-bottom: 20px;
                }
                h1 {
                    color: #28a745;
                    margin-bottom: 20px;
                    font-size: 2em;
                }
                p {
                    color: #666;
                    line-height: 1.6;
                    margin-bottom: 15px;
                    font-size: 1.1em;
                }
                .warning {
                    background: #fff3cd;
                    border: 2px solid #ffc107;
                    border-radius: 8px;
                    padding: 20px;
                    margin: 25px 0;
                }
                .warning h3 {
                    color: #856404;
                    margin-bottom: 10px;
                }
                .warning p {
                    color: #856404;
                    font-size: 0.95em;
                }
                code {
                    background: #f8f9fa;
                    padding: 3px 10px;
                    border-radius: 4px;
                    color: #dc3545;
                    font-family: 'Courier New', monospace;
                    font-weight: 600;
                }
                .btn {
                    display: inline-block;
                    background: #667eea;
                    color: white;
                    padding: 15px 40px;
                    text-decoration: none;
                    border-radius: 5px;
                    font-weight: 600;
                    margin-top: 25px;
                    transition: all 0.3s;
                    font-size: 1.1em;
                }
                .btn:hover {
                    background: #5568d3;
                    transform: translateY(-2px);
                    box-shadow: 0 5px 15px rgba(102, 126, 234, 0.4);
                }
            </style>
        </head>
        <body>
            <div class="container">
                <div class="icon">✅</div>
                <h1>Sistema Ya Instalado</h1>
                <p>MuseDock CMS ya ha sido instalado correctamente en este servidor.</p>
                <p>El instalador ha sido bloqueado por razones de seguridad.</p>

                <div class="warning">
                    <h3>⚠️ ¿Necesitas reinstalar?</h3>
                    <p>Si deseas realizar una instalación limpia:</p>
                    <p>1. Elimina el archivo <code>install.lock</code> del directorio raíz</p>
                    <p>2. Opcionalmente, elimina el archivo <code>.env</code></p>
                    <p>3. Recarga esta página</p>
                </div>

                <a href="/" class="btn">Ir al Sitio Web</a>
            </div>
        </body>
        </html>
        <?php
        exit;
    }
}

// Handle AJAX requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    // Verify CSRF
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token']);
        exit;
    }

    $action = $_POST['action'];

    switch ($action) {
        case 'check_requirements':
            echo json_encode(checkRequirements());
            break;

        case 'test_database':
            echo json_encode(testDatabaseConnection($_POST));
            break;

        case 'run_installation':
            echo json_encode(runInstallation($_POST));
            break;

        case 'check_composer':
            echo json_encode(checkComposerStatus());
            break;

        case 'run_composer':
            echo json_encode(runComposerInstall());
            break;

        default:
            echo json_encode(['success' => false, 'error' => 'Unknown action']);
    }
    exit;
}

/**
 * Check system requirements
 */
function checkRequirements() {
    $requirements = [];

    // PHP Version
    $requirements['php_version'] = [
        'name' => 'PHP Version',
        'required' => '>= ' . MIN_PHP_VERSION,
        'current' => PHP_VERSION,
        'passed' => version_compare(PHP_VERSION, MIN_PHP_VERSION, '>=')
    ];

    // Required extensions
    $extensions = ['pdo', 'pdo_mysql', 'json', 'mbstring', 'openssl', 'curl', 'fileinfo', 'gd'];
    foreach ($extensions as $ext) {
        $requirements["ext_{$ext}"] = [
            'name' => "Extension: {$ext}",
            'required' => 'Enabled',
            'current' => extension_loaded($ext) ? 'Enabled' : 'Not installed',
            'passed' => extension_loaded($ext)
        ];
    }

    // Optional extensions
    $optionalExts = ['redis', 'zip'];
    foreach ($optionalExts as $ext) {
        $requirements["ext_{$ext}"] = [
            'name' => "Extension: {$ext} (optional)",
            'required' => 'Recommended',
            'current' => extension_loaded($ext) ? 'Enabled' : 'Not installed',
            'passed' => true, // Optional, always passes
            'optional' => true
        ];
    }

    // Writable directories
    $writableDirs = [
        'storage' => ROOT_PATH . '/storage',
        'storage/logs' => ROOT_PATH . '/storage/logs',
        'storage/cache' => ROOT_PATH . '/storage/cache',
        'public/uploads' => ROOT_PATH . '/public/uploads',
        'config' => ROOT_PATH . '/config'
    ];

    foreach ($writableDirs as $name => $path) {
        $writable = is_dir($path) ? is_writable($path) : is_writable(dirname($path));
        $requirements["dir_{$name}"] = [
            'name' => "Directory: {$name}",
            'required' => 'Writable',
            'current' => $writable ? 'Writable' : 'Not writable',
            'passed' => $writable
        ];
    }

    // Check if .env.example exists
    $requirements['env_example'] = [
        'name' => '.env.example file',
        'required' => 'Exists',
        'current' => file_exists(ROOT_PATH . '/.env.example') ? 'Found' : 'Missing',
        'passed' => file_exists(ROOT_PATH . '/.env.example')
    ];

    // Check if vendor exists (composer installed)
    $vendorExists = file_exists(ROOT_PATH . '/vendor/autoload.php');
    $requirements['vendor'] = [
        'name' => 'Composer dependencies',
        'required' => 'Installed',
        'current' => $vendorExists ? 'Installed' : 'Not installed',
        'passed' => $vendorExists,
        'critical' => !$vendorExists
    ];

    $allPassed = true;
    $criticalFailed = false;

    foreach ($requirements as $req) {
        if (!$req['passed'] && empty($req['optional'])) {
            $allPassed = false;
        }
        if (!$req['passed'] && isset($req['critical']) && $req['critical']) {
            $criticalFailed = true;
        }
    }

    return [
        'success' => true,
        'requirements' => $requirements,
        'all_passed' => $allPassed,
        'composer_needed' => !$vendorExists,
        'can_proceed' => $allPassed || (!$criticalFailed && $vendorExists)
    ];
}

/**
 * Check if exec() function is available
 */
function isExecAvailable() {
    // Check if function exists
    if (!function_exists('exec')) {
        return false;
    }

    // Check if it's disabled
    $disabled = explode(',', ini_get('disable_functions'));
    $disabled = array_map('trim', $disabled);

    if (in_array('exec', $disabled)) {
        return false;
    }

    // Try a simple test
    $output = [];
    $returnCode = -1;
    @exec('echo test 2>&1', $output, $returnCode);

    return $returnCode === 0;
}

/**
 * Check composer status
 */
function checkComposerStatus() {
    $composerExists = file_exists(ROOT_PATH . '/composer.json');
    $vendorExists = file_exists(ROOT_PATH . '/vendor/autoload.php');

    // First check if exec() is available
    $execAvailable = isExecAvailable();

    if (!$execAvailable) {
        return [
            'success' => true,
            'composer_json_exists' => $composerExists,
            'vendor_exists' => $vendorExists,
            'composer_available' => false,
            'composer_command' => null,
            'composer_version' => null,
            'exec_disabled' => true,
            'exec_error' => 'La función exec() está deshabilitada en este servidor. Debes instalar Composer manualmente vía SSH o panel de control.'
        ];
    }

    // Check if composer command is available
    $composerCommand = null;
    $output = [];
    $returnCode = 0;

    // Try different composer locations
    $composerPaths = ['composer', 'composer.phar', '/usr/local/bin/composer', '/usr/bin/composer'];
    foreach ($composerPaths as $path) {
        @exec("{$path} --version 2>&1", $output, $returnCode);
        if ($returnCode === 0) {
            $composerCommand = $path;
            break;
        }
        $output = [];
    }

    return [
        'success' => true,
        'composer_json_exists' => $composerExists,
        'vendor_exists' => $vendorExists,
        'composer_available' => $composerCommand !== null,
        'composer_command' => $composerCommand,
        'composer_version' => $composerCommand ? trim(implode("\n", $output)) : null,
        'exec_disabled' => false
    ];
}

/**
 * Run composer install
 */
function runComposerInstall() {
    $status = checkComposerStatus();

    // Check if exec() is disabled
    if (!empty($status['exec_disabled'])) {
        return [
            'success' => false,
            'error' => $status['exec_error'],
            'manual_required' => true,
            'exec_disabled' => true
        ];
    }

    if (!$status['composer_available']) {
        return [
            'success' => false,
            'error' => 'Composer no está disponible en este servidor. Por favor ejecuta "composer install" manualmente vía SSH.',
            'manual_required' => true
        ];
    }

    $composerCommand = $status['composer_command'];
    $output = [];
    $returnCode = 0;

    // Change to root directory and run composer
    $cmd = "cd " . escapeshellarg(ROOT_PATH) . " && {$composerCommand} install --no-dev --no-progress --optimize-autoloader 2>&1";
    @exec($cmd, $output, $returnCode);

    if ($returnCode !== 0) {
        return [
            'success' => false,
            'error' => 'Error al ejecutar Composer install',
            'output' => implode("\n", $output),
            'manual_required' => true
        ];
    }

    return [
        'success' => true,
        'message' => 'Dependencias de Composer instaladas correctamente',
        'output' => implode("\n", $output)
    ];
}

/**
 * Test database connection
 */
function testDatabaseConnection($data) {
    $driver = $data['db_driver'] ?? 'mysql';
    $host = $data['db_host'] ?? 'localhost';
    $port = $data['db_port'] ?? '3306';
    $name = $data['db_name'] ?? '';
    $user = $data['db_user'] ?? '';
    $pass = $data['db_pass'] ?? '';

    if (empty($name) || empty($user)) {
        return ['success' => false, 'error' => 'Database name and user are required'];
    }

    try {
        // For PostgreSQL, we need to connect to a default database first (postgres or template1)
        if ($driver === 'pgsql') {
            // Try to connect to postgres database first to check credentials
            $dsn = "{$driver}:host={$host};port={$port};dbname=postgres";
            try {
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);
            } catch (PDOException $e) {
                // If postgres database doesn't work, try template1
                $dsn = "{$driver}:host={$host};port={$port};dbname=template1";
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);
            }

            // Check if database exists using PostgreSQL syntax
            $stmt = $pdo->prepare("SELECT 1 FROM pg_database WHERE datname = ?");
            $stmt->execute([$name]);
            $dbExists = $stmt->fetch() !== false;

            // Try to connect to the specific database if it exists
            if ($dbExists) {
                $dsn = "{$driver}:host={$host};port={$port};dbname={$name}";
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);
            }
        } else {
            // MySQL/MariaDB: First try to connect without database (to check credentials)
            $dsn = "{$driver}:host={$host};port={$port}";
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);

            // Check if database exists using MySQL syntax
            $stmt = $pdo->query("SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = " . $pdo->quote($name));
            $dbExists = $stmt->fetch() !== false;

            // Try to connect to specific database if it exists
            if ($dbExists) {
                $dsn = "{$driver}:host={$host};port={$port};dbname={$name}";
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);
            }
        }

        return [
            'success' => true,
            'message' => $dbExists
                ? 'Connection successful! Database exists.'
                : 'Connection successful! Database will be created.',
            'db_exists' => $dbExists
        ];

    } catch (PDOException $e) {
        return [
            'success' => false,
            'error' => 'Connection failed: ' . $e->getMessage()
        ];
    }
}

/**
 * Run full installation
 */
function runInstallation($data) {
    $steps = [];

    try {
        // Step 1: Create .env file
        $steps[] = ['step' => 'Creating .env file', 'status' => 'running'];
        $envResult = createEnvFile($data);
        if (!$envResult['success']) {
            return ['success' => false, 'error' => $envResult['error'], 'steps' => $steps];
        }
        $steps[count($steps) - 1]['status'] = 'completed';

        // Step 2: Create database if not exists
        $steps[] = ['step' => 'Setting up database', 'status' => 'running'];
        $dbResult = setupDatabase($data);
        if (!$dbResult['success']) {
            return ['success' => false, 'error' => $dbResult['error'], 'steps' => $steps];
        }
        $steps[count($steps) - 1]['status'] = 'completed';

        // Step 3: Run migrations
        $steps[] = ['step' => 'Running migrations', 'status' => 'running'];
        $migrationResult = runMigrations();
        if (!$migrationResult['success']) {
            return ['success' => false, 'error' => $migrationResult['error'], 'steps' => $steps];
        }
        $steps[count($steps) - 1]['status'] = 'completed';

        // Step 4: Run seeders
        $steps[] = ['step' => 'Seeding database', 'status' => 'running'];
        $seederResult = runSeeders();
        if (!$seederResult['success']) {
            // Seeders failing is not critical, just log it
            $steps[count($steps) - 1]['status'] = 'warning';
            $steps[count($steps) - 1]['message'] = $seederResult['error'];
        } else {
            $steps[count($steps) - 1]['status'] = 'completed';
        }

        // Step 5: Create admin user
        $steps[] = ['step' => 'Creating admin user', 'status' => 'running'];
        $adminResult = createAdminUser($data);
        if (!$adminResult['success']) {
            return ['success' => false, 'error' => $adminResult['error'], 'steps' => $steps];
        }
        $steps[count($steps) - 1]['status'] = 'completed';

        // Step 5b: Ajustes iniciales del sitio (no crítico: si falla se avisa y se sigue)
        $settingsResult = seedInitialSettings($data);
        if (!$settingsResult['success']) {
            $steps[] = ['step' => 'Initial site settings', 'status' => 'warning', 'message' => $settingsResult['error']];
        }

        // Step 6: Create install.lock
        $steps[] = ['step' => 'Finalizing installation', 'status' => 'running'];
        file_put_contents(ROOT_PATH . '/install.lock', date('Y-m-d H:i:s') . "\nInstalled by: " . ($data['admin_email'] ?? 'Unknown'));
        $steps[count($steps) - 1]['status'] = 'completed';

        // Clear session
        session_destroy();

        return [
            'success' => true,
            'message' => 'MuseDock CMS installed successfully!',
            'steps' => $steps,
            'redirect' => '/' . ($data['admin_path'] ?? 'musedock') . '/login'
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'steps' => $steps
        ];
    }
}

/**
 * Create .env file from .env.example
 */
function createEnvFile($data) {
    $examplePath = ROOT_PATH . '/.env.example';
    $envPath = ROOT_PATH . '/.env';

    if (!file_exists($examplePath)) {
        return ['success' => false, 'error' => '.env.example file not found'];
    }

    $content = file_get_contents($examplePath);

    // Generate APP_KEY
    $appKey = bin2hex(random_bytes(32));

    // Replace values
    $replacements = [
        'APP_ENV=production' => 'APP_ENV=' . ($data['app_env'] ?? 'production'),
        'APP_DEBUG=false' => 'APP_DEBUG=' . ($data['app_debug'] ?? 'false'),
        'APP_NAME="MuseDock CMS"' => 'APP_NAME="' . ($data['app_name'] ?? 'MuseDock CMS') . '"',
        'APP_URL=https://your-domain.com' => 'APP_URL=' . rtrim($data['app_url'] ?? 'http://localhost', '/'),
        'APP_KEY=' => 'APP_KEY=' . $appKey,
        'DB_DRIVER=mysql' => 'DB_DRIVER=' . ($data['db_driver'] ?? 'mysql'),
        'DB_HOST=localhost' => 'DB_HOST=' . ($data['db_host'] ?? 'localhost'),
        'DB_PORT=3306' => 'DB_PORT=' . ($data['db_port'] ?? '3306'),
        'DB_NAME=' => 'DB_NAME=' . ($data['db_name'] ?? ''),
        'DB_USER=' => 'DB_USER=' . ($data['db_user'] ?? ''),
        'DB_PASS=' => 'DB_PASS=' . ($data['db_pass'] ?? ''),
        'MAIN_DOMAIN=localhost' => 'MAIN_DOMAIN=' . parse_url($data['app_url'] ?? 'http://localhost', PHP_URL_HOST),
        'DEFAULT_LANG=en' => 'DEFAULT_LANG=' . ($data['default_lang'] ?? 'en'),
        'MAIL_FROM_ADDRESS=noreply@your-domain.com' => 'MAIL_FROM_ADDRESS=' . ($data['mail_from_address'] ?? 'noreply@' . parse_url($data['app_url'] ?? 'http://localhost', PHP_URL_HOST)),
        'MAIL_FROM_NAME="MuseDock CMS"' => 'MAIL_FROM_NAME="' . ($data['mail_from_name'] ?? 'MuseDock CMS') . '"',
    ];

    foreach ($replacements as $search => $replace) {
        $content = str_replace($search, $replace, $content);
    }

    if (file_put_contents($envPath, $content) === false) {
        return ['success' => false, 'error' => 'Could not write .env file. Check permissions.'];
    }
    // Lleva la contraseña de la BD y las claves: solo el propietario (PHP) puede leerlo/escribirlo
    @chmod($envPath, 0600);
    // Esta sesión puede reintentar si un paso posterior falla (ver comprobación al inicio)
    $_SESSION['install_env_created'] = true;

    return ['success' => true];
}

/**
 * Setup database
 */
function setupDatabase($data) {
    $driver = $data['db_driver'] ?? 'mysql';
    $host = $data['db_host'] ?? 'localhost';
    $port = $data['db_port'] ?? '3306';
    $name = $data['db_name'] ?? '';
    $user = $data['db_user'] ?? '';
    $pass = $data['db_pass'] ?? '';

    try {
        if ($driver === 'mysql') {
            // MySQL: Connect without database
            $dsn = "{$driver}:host={$host};port={$port}";
            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
            ]);

            // Create database if not exists
            $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } else {
            // PostgreSQL: Need to connect to an existing database first
            $dsn = "{$driver}:host={$host};port={$port};dbname=postgres";
            try {
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);
            } catch (PDOException $e) {
                // If postgres database doesn't work, try template1
                $dsn = "{$driver}:host={$host};port={$port};dbname=template1";
                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION
                ]);
            }

            // Check if database exists
            $stmt = $pdo->prepare("SELECT 1 FROM pg_database WHERE datname = ?");
            $stmt->execute([$name]);
            if (!$stmt->fetch()) {
                // Create database (can't use prepared statements for DDL)
                $pdo->exec("CREATE DATABASE \"" . addslashes($name) . "\" ENCODING 'UTF8'");
            }
        }

        return ['success' => true];

    } catch (PDOException $e) {
        return ['success' => false, 'error' => 'Database setup failed: ' . $e->getMessage()];
    }
}

/**
 * Run migrations
 */
function runMigrations() {
    // Load the .env we just created
    require_once ROOT_PATH . '/core/Env.php';
    \Screenart\Musedock\Env::load(ROOT_PATH . '/.env');

    // Load database class
    require_once ROOT_PATH . '/core/Database.php';

    try {
        $pdo = \Screenart\Musedock\Database::connect();
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        // Create migrations table (compatible with both MySQL and PostgreSQL)
        if ($driver === 'mysql') {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS `migrations` (
                    `id` INT AUTO_INCREMENT PRIMARY KEY,
                    `migration` VARCHAR(255) NOT NULL UNIQUE,
                    `batch` INT NOT NULL,
                    `executed_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_batch (batch)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
            ");
        } else {
            // PostgreSQL
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS migrations (
                    id SERIAL PRIMARY KEY,
                    migration VARCHAR(255) NOT NULL UNIQUE,
                    batch INTEGER NOT NULL,
                    executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                )
            ");
            $pdo->exec("CREATE INDEX IF NOT EXISTS idx_batch ON migrations(batch)");
        }

        // Get already run migrations
        $stmt = $pdo->query("SELECT migration FROM migrations");
        $ranMigrations = $stmt->fetchAll(PDO::FETCH_COLUMN);

        // Get migration files
        $migrationPath = ROOT_PATH . '/database/migrations';
        $files = glob($migrationPath . '/*.php');
        sort($files);

        $batch = 1;
        $stmtBatch = $pdo->query("SELECT MAX(batch) FROM migrations");
        $maxBatch = $stmtBatch->fetchColumn();
        if ($maxBatch) {
            $batch = $maxBatch + 1;
        }

        $migrated = 0;

        foreach ($files as $file) {
            $filename = basename($file, '.php');

            if (in_array($filename, $ranMigrations)) {
                continue;
            }

            require_once $file;

            // Extract class name from filename
            $parts = explode('_', $filename, 5);
            $timestamp = implode('_', array_slice($parts, 0, 4));
            $name = $parts[4] ?? '';
            $className = str_replace(' ', '', ucwords(str_replace('_', ' ', $name))) . '_' . $timestamp;

            if (class_exists($className)) {
                $migration = new $className();
                if (method_exists($migration, 'up')) {
                    $migration->up();
                }

                // Record migration
                $stmt = $pdo->prepare("INSERT INTO migrations (migration, batch) VALUES (?, ?)");
                $stmt->execute([$filename, $batch]);

                $migrated++;
            }
        }

        return [
            'success' => true,
            'message' => "Migrated {$migrated} files"
        ];

    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Migration failed: ' . $e->getMessage()];
    }
}

/**
 * Run seeders
 */
function runSeeders() {
    try {
        // Load all seeder files
        $seederFiles = glob(ROOT_PATH . '/database/seeders/*.php');
        foreach ($seederFiles as $file) {
            require_once $file;
        }

        $seederClass = 'Screenart\\Musedock\\Database\\Seeders\\DatabaseSeeder';

        if (!class_exists($seederClass)) {
            return ['success' => true, 'message' => 'No seeders found'];
        }

        $seeder = new $seederClass();
        if (method_exists($seeder, 'run')) {
            $seeder->run();
        }

        return ['success' => true];

    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Seeder failed: ' . $e->getMessage()];
    }
}

/**
 * Create admin user
 */
function createAdminUser($data) {
    try {
        $pdo = \Screenart\Musedock\Database::connect();

        $email = $data['admin_email'] ?? '';
        $password = $data['admin_password'] ?? '';
        $name = $data['admin_name'] ?? 'Administrator';

        if (empty($email) || empty($password)) {
            return ['success' => false, 'error' => 'Admin email and password are required'];
        }

        if (strlen($password) < 8) {
            return ['success' => false, 'error' => 'Password must be at least 8 characters'];
        }

        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);

        // Insert into super_admins
        $stmt = $pdo->prepare("
            INSERT INTO super_admins (name, email, password, is_root, created_at)
            VALUES (?, ?, ?, 1, NOW())
            ON DUPLICATE KEY UPDATE password = VALUES(password)
        ");
        $stmt->execute([$name, $email, $hashedPassword]);

        return ['success' => true];

    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Could not create admin user: ' . $e->getMessage()];
    }
}

/**
 * Ajustes iniciales del sitio: el nombre y el idioma del asistente (antes solo iban al .env y el sitio
 * arrancaba sin nombre) y los listados del blog por idioma (/blog, /en/blog… con hreflang).
 * Solo crea los que no existen: una reinstalación no pisa lo ya configurado.
 */
function seedInitialSettings($data) {
    try {
        $pdo = \Screenart\Musedock\Database::connect();
        $lang = preg_match('/^[a-z]{2}$/', (string) ($data['default_lang'] ?? '')) ? $data['default_lang'] : 'es';
        $defaults = [
            'site_name' => trim((string) ($data['app_name'] ?? '')) ?: 'MuseDock CMS',
            'language' => $lang,
            'default_lang' => $lang,
            'blog_language_lists' => '1',
        ];
        $exists = $pdo->prepare('SELECT 1 FROM settings WHERE "key" = ?');
        $insert = $pdo->prepare('INSERT INTO settings ("key", value) VALUES (?, ?)');
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $exists = $pdo->prepare('SELECT 1 FROM settings WHERE `key` = ?');
            $insert = $pdo->prepare('INSERT INTO settings (`key`, value) VALUES (?, ?)');
        }
        foreach ($defaults as $key => $value) {
            $exists->execute([$key]);
            if (!$exists->fetchColumn()) {
                $insert->execute([$key, $value]);
            }
        }
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'error' => 'Could not save initial settings: ' . $e->getMessage()];
    }
}

// Get current step from query
$step = isset($_GET['step']) ? (int)$_GET['step'] : 1;
$step = max(1, min(5, $step));
?>
<!DOCTYPE html>
<html lang="<?= $currentLang ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= __('title') ?> - MuseDock CMS</title>
    <link rel="icon" type="image/png" href="/assets/img/favicon.png">
    <link rel="shortcut icon" type="image/png" href="/assets/img/favicon.png">
    <link href="/assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
    <link href="/assets/vendor/bootstrap-icons/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #6366f1;
            --primary-dark: #4f46e5;
            --success-color: #22c55e;
            --warning-color: #f59e0b;
            --danger-color: #ef4444;
            --bg-dark: #1a1a2e;
            --bg-card: #16213e;
            --text-light: #e2e8f0;
            --text-muted: #94a3b8;
        }

        body {
            background: linear-gradient(135deg, var(--bg-dark) 0%, #0f172a 100%);
            min-height: 100vh;
            color: var(--text-light);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        .installer-container {
            max-width: 800px;
            margin: 0 auto;
            padding: 40px 20px;
        }

        .brand {
            text-align: center;
            margin-bottom: 40px;
        }

        .brand h1 {
            font-size: 2.5rem;
            font-weight: 700;
            background: linear-gradient(135deg, var(--primary-color), #a78bfa);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            margin-bottom: 10px;
        }

        .brand p {
            color: var(--text-muted);
            font-size: 1.1rem;
        }

        .step-indicators {
            display: flex;
            justify-content: center;
            margin-bottom: 40px;
            gap: 10px;
        }

        .step-indicator {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Textos largos («Base de Datos») en una sola línea: si no, el flex encogía el círculo y lo deformaba */
        .step-indicator span {
            white-space: nowrap;
        }

        .step-circle {
            flex-shrink: 0;
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            font-size: 0.9rem;
            background: var(--bg-card);
            border: 2px solid #374151;
            color: var(--text-muted);
            transition: all 0.3s;
        }

        .step-indicator.active .step-circle {
            background: var(--primary-color);
            border-color: var(--primary-color);
            color: white;
        }

        .step-indicator.completed .step-circle {
            background: var(--success-color);
            border-color: var(--success-color);
            color: white;
        }

        .step-line {
            width: 40px;
            height: 2px;
            background: #374151;
        }

        .step-indicator.completed + .step-indicator .step-line,
        .step-indicator.active + .step-indicator .step-line {
            background: var(--primary-color);
        }

        .card {
            background: var(--bg-card);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 16px;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
        }

        .card-header {
            background: transparent;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            padding: 24px;
        }

        .card-header h3 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 600;
        }

        .card-body {
            padding: 24px;
        }

        .form-label {
            color: var(--text-light);
            font-weight: 500;
            margin-bottom: 8px;
        }

        .form-control, .form-select {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: var(--text-light);
            border-radius: 8px;
            padding: 12px 16px;
        }

        .form-control:focus, .form-select:focus {
            background: rgba(0, 0, 0, 0.4);
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.2);
            color: var(--text-light);
        }

        .form-control::placeholder {
            color: var(--text-muted);
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--primary-color), var(--primary-dark));
            border: none;
            padding: 12px 32px;
            font-weight: 600;
            border-radius: 8px;
            transition: all 0.3s;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(99, 102, 241, 0.3);
        }

        .btn-outline-light {
            border-color: rgba(255, 255, 255, 0.2);
            color: var(--text-light);
        }

        .btn-outline-light:hover {
            background: rgba(255, 255, 255, 0.1);
            border-color: rgba(255, 255, 255, 0.3);
        }

        .requirement-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 16px;
            background: rgba(0, 0, 0, 0.2);
            border-radius: 8px;
            margin-bottom: 8px;
        }

        .requirement-item.passed {
            border-left: 3px solid var(--success-color);
        }

        .requirement-item.failed {
            border-left: 3px solid var(--danger-color);
        }

        .requirement-item.warning {
            border-left: 3px solid var(--warning-color);
        }

        .requirement-status {
            font-size: 1.2rem;
        }

        .requirement-status.passed { color: var(--success-color); }
        .requirement-status.failed { color: var(--danger-color); }
        .requirement-status.warning { color: var(--warning-color); }

        .alert {
            border-radius: 12px;
            border: none;
        }

        .alert-warning {
            background: rgba(245, 158, 11, 0.15);
            color: #fbbf24;
        }

        .alert-danger {
            background: rgba(239, 68, 68, 0.15);
            color: #f87171;
        }

        .alert-success {
            background: rgba(34, 197, 94, 0.15);
            color: #4ade80;
        }

        .spinner-border {
            width: 1.2rem;
            height: 1.2rem;
        }

        .install-progress {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .install-progress li {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 8px;
            background: rgba(0, 0, 0, 0.2);
        }

        .install-progress li.running {
            border-left: 3px solid var(--primary-color);
        }

        .install-progress li.completed {
            border-left: 3px solid var(--success-color);
        }

        .install-progress li.failed {
            border-left: 3px solid var(--danger-color);
        }

        .input-group-text {
            background: rgba(0, 0, 0, 0.3);
            border: 1px solid rgba(255, 255, 255, 0.1);
            color: var(--text-muted);
        }

        .password-toggle {
            cursor: pointer;
        }

        @media (max-width: 768px) {
            .step-indicators {
                flex-wrap: wrap;
            }

            .step-line {
                display: none;
            }
        }

        .lang-switcher {
            position: absolute;
            top: 20px;
            right: 20px;
        }

        .lang-switcher a {
            color: var(--text-muted);
            text-decoration: none;
            padding: 5px 10px;
            border-radius: 4px;
            font-size: 0.9rem;
        }

        .lang-switcher a:hover {
            background: rgba(255, 255, 255, 0.1);
        }

        .lang-switcher a.active {
            color: var(--primary-color);
            font-weight: 600;
        }
    </style>
</head>
<body>
    <!-- Language Switcher -->
    <div class="lang-switcher">
        <a href="?lang=es&step=<?= $step ?>" class="<?= $currentLang === 'es' ? 'active' : '' ?>">ES</a>
        <span class="text-muted">|</span>
        <a href="?lang=en&step=<?= $step ?>" class="<?= $currentLang === 'en' ? 'active' : '' ?>">EN</a>
    </div>

    <div class="installer-container">
        <div class="brand">
            <h1><i class="bi bi-box-seam-fill"></i> MuseDock CMS</h1>
            <p><?= __('title') ?></p>
        </div>

        <!-- Step Indicators -->
        <div class="step-indicators">
            <div class="step-indicator <?= $step >= 1 ? ($step > 1 ? 'completed' : 'active') : '' ?>">
                <div class="step-circle">
                    <?= $step > 1 ? '<i class="bi bi-check"></i>' : '1' ?>
                </div>
                <span class="d-none d-md-inline"><?= __('step_requirements') ?></span>
            </div>
            <div class="step-line"></div>
            <div class="step-indicator <?= $step >= 2 ? ($step > 2 ? 'completed' : 'active') : '' ?>">
                <div class="step-circle">
                    <?= $step > 2 ? '<i class="bi bi-check"></i>' : '2' ?>
                </div>
                <span class="d-none d-md-inline"><?= __('step_database') ?></span>
            </div>
            <div class="step-line"></div>
            <div class="step-indicator <?= $step >= 3 ? ($step > 3 ? 'completed' : 'active') : '' ?>">
                <div class="step-circle">
                    <?= $step > 3 ? '<i class="bi bi-check"></i>' : '3' ?>
                </div>
                <span class="d-none d-md-inline"><?= __('step_site') ?></span>
            </div>
            <div class="step-line"></div>
            <div class="step-indicator <?= $step >= 4 ? ($step > 4 ? 'completed' : 'active') : '' ?>">
                <div class="step-circle">
                    <?= $step > 4 ? '<i class="bi bi-check"></i>' : '4' ?>
                </div>
                <span class="d-none d-md-inline"><?= __('step_admin') ?></span>
            </div>
            <div class="step-line"></div>
            <div class="step-indicator <?= $step >= 5 ? 'active' : '' ?>">
                <div class="step-circle">5</div>
                <span class="d-none d-md-inline"><?= __('step_install') ?></span>
            </div>
        </div>

        <!-- Step Content -->
        <div class="card">
            <!-- Step 1: Requirements -->
            <div id="step-1" class="step-content" style="<?= $step !== 1 ? 'display:none' : '' ?>">
                <div class="card-header">
                    <h3><i class="bi bi-clipboard-check me-2"></i><?= __('system_requirements') ?></h3>
                </div>
                <div class="card-body">
                    <div id="requirements-list">
                        <div class="text-center py-4">
                            <div class="spinner-border text-primary" role="status"></div>
                            <p class="mt-3 text-muted"><?= __('checking_requirements') ?></p>
                        </div>
                    </div>

                    <div id="composer-section" class="mt-4" style="display:none">
                        <div class="alert alert-warning">
                            <h5><i class="bi bi-exclamation-triangle me-2"></i><?= __('composer_required') ?></h5>
                            <p class="mb-3"><?= __('composer_desc') ?></p>

                            <div class="d-flex gap-3 flex-wrap">
                                <button type="button" class="btn btn-primary" id="btn-auto-composer">
                                    <i class="bi bi-magic me-2"></i><?= __('auto_install') ?>
                                </button>
                                <button type="button" class="btn btn-outline-light" data-bs-toggle="collapse" data-bs-target="#manual-composer">
                                    <i class="bi bi-terminal me-2"></i><?= __('manual_instructions') ?>
                                </button>
                            </div>

                            <div id="composer-error" class="alert alert-danger mt-3" style="display:none">
                                <i class="bi bi-x-circle me-2"></i>
                                <span id="composer-error-text"></span>
                            </div>

                            <div class="collapse mt-3" id="manual-composer">
                                <div class="bg-dark p-3 rounded">
                                    <p class="mb-2"><strong><?= __('composer_option1_title') ?></strong></p>
                                    <p class="small text-muted mb-1"><?= __('composer_option1_desc') ?></p>
                                    <code class="text-warning d-block mb-3">cd <?= ROOT_PATH ?> && composer install --no-dev --no-progress</code>

                                    <p class="mb-2"><strong><?= __('composer_option2_title') ?></strong></p>
                                    <ol class="small text-muted mb-3">
                                        <li><?= __('composer_option2_step1') ?></li>
                                        <li><?= __('composer_option2_step2') ?></li>
                                        <li><?= __('composer_option2_step3') ?> <code>install --no-dev --no-progress</code></li>
                                    </ol>

                                    <p class="mb-2"><strong><?= __('composer_option3_title') ?></strong></p>
                                    <ol class="small text-muted mb-0">
                                        <li><?= __('composer_option3_step1') ?> <code>composer install --no-dev</code></li>
                                        <li><?= __('composer_option3_step2') ?></li>
                                    </ol>

                                    <div class="alert alert-info mt-3 mb-0 py-2">
                                        <small><i class="bi bi-info-circle me-1"></i> <?= __('composer_note') ?></small>
                                    </div>

                                    <p class="mt-3 mb-0 text-info"><i class="bi bi-arrow-clockwise me-1"></i> <?= __('composer_refresh') ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between mt-4">
                        <button type="button" class="btn btn-outline-light" id="btn-recheck">
                            <i class="bi bi-arrow-clockwise me-2"></i><?= __('recheck') ?>
                        </button>
                        <button type="button" class="btn btn-primary" id="btn-next-1" disabled>
                            <?= __('continue') ?> <i class="bi bi-arrow-right ms-2"></i>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Step 2: Database -->
            <div id="step-2" class="step-content" style="<?= $step !== 2 ? 'display:none' : '' ?>">
                <div class="card-header">
                    <h3><i class="bi bi-database me-2"></i><?= __('database_configuration') ?></h3>
                </div>
                <div class="card-body">
                    <form id="database-form">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= __('database_driver') ?></label>
                                <select class="form-select" name="db_driver" id="db_driver">
                                    <option value="mysql">MySQL / MariaDB</option>
                                    <option value="pgsql">PostgreSQL</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= __('database_host') ?></label>
                                <input type="text" class="form-control" name="db_host" value="localhost" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= __('database_port') ?></label>
                                <input type="text" class="form-control" name="db_port" id="db_port" value="3306" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= __('database_name') ?></label>
                                <input type="text" class="form-control" name="db_name" placeholder="musedock" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= __('database_user') ?></label>
                                <input type="text" class="form-control" name="db_user" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= __('database_password') ?></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" name="db_pass" id="db_pass">
                                    <span class="input-group-text password-toggle" data-target="db_pass">
                                        <i class="bi bi-eye"></i>
                                    </span>
                                </div>
                            </div>
                        </div>

                        <div id="db-test-result" class="mb-3"></div>

                        <div class="d-flex justify-content-between">
                            <button type="button" class="btn btn-outline-light" onclick="goToStep(1)">
                                <i class="bi bi-arrow-left me-2"></i><?= __('back') ?>
                            </button>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-light" id="btn-test-db">
                                    <i class="bi bi-plug me-2"></i><?= __('test_connection') ?>
                                </button>
                                <button type="button" class="btn btn-primary" id="btn-next-2" disabled>
                                    <?= __('continue') ?> <i class="bi bi-arrow-right ms-2"></i>
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Step 3: Site Setup -->
            <div id="step-3" class="step-content" style="<?= $step !== 3 ? 'display:none' : '' ?>">
                <div class="card-header">
                    <h3><i class="bi bi-globe me-2"></i><?= __('site_configuration') ?></h3>
                </div>
                <div class="card-body">
                    <form id="site-form">
                        <h5 class="mb-3" style="color: var(--text-light);"><?= __('basic_information') ?></h5>

                        <div class="mb-3">
                            <label class="form-label"><?= __('site_name') ?></label>
                            <input type="text" class="form-control" name="app_name"
                                   value="MuseDock CMS"
                                   required>
                            <small class="text-muted"><?= __('site_name_desc') ?></small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= __('site_url') ?></label>
                            <input type="url" class="form-control" name="app_url"
                                   value="<?= (isset($_SERVER['HTTPS']) ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] ?>"
                                   required>
                            <small class="text-muted"><?= __('site_url_desc') ?></small>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= __('default_language') ?></label>
                                <select class="form-select" name="default_lang">
                                    <option value="en">English</option>
                                    <option value="es" selected>Español</option>
                                    <option value="fr">Français</option>
                                    <option value="de">Deutsch</option>
                                    <option value="it">Italiano</option>
                                    <option value="pt">Português</option>
                                </select>
                                <small class="text-muted"><?= __('default_language_desc') ?></small>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= __('environment') ?></label>
                                <select class="form-select" name="app_env">
                                    <option value="production" selected><?= __('production') ?></option>
                                    <option value="development"><?= __('development') ?></option>
                                </select>
                                <small class="text-muted"><?= __('environment_desc') ?></small>
                            </div>
                        </div>

                        <hr style="border-color: rgba(255,255,255,0.1); margin: 24px 0;">

                        <h5 class="mb-3" style="color: var(--text-light);"><?= __('email_configuration') ?></h5>

                        <div class="mb-3">
                            <label class="form-label"><?= __('email_from_address') ?></label>
                            <input type="email" class="form-control" name="mail_from_address"
                                   value="noreply@<?= $_SERVER['HTTP_HOST'] ?? 'your-domain.com' ?>"
                                   required>
                            <small class="text-muted"><?= __('email_from_address_desc') ?></small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= __('email_from_name') ?></label>
                            <input type="text" class="form-control" name="mail_from_name"
                                   value="MuseDock CMS"
                                   required>
                            <small class="text-muted"><?= __('email_from_name_desc') ?></small>
                        </div>

                        <div class="d-flex justify-content-between mt-4">
                            <button type="button" class="btn btn-outline-light" onclick="goToStep(2)">
                                <i class="bi bi-arrow-left me-2"></i><?= __('back') ?>
                            </button>
                            <button type="button" class="btn btn-primary" onclick="goToStep(4)">
                                <?= __('continue') ?> <i class="bi bi-arrow-right ms-2"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Step 4: Admin User -->
            <div id="step-4" class="step-content" style="<?= $step !== 4 ? 'display:none' : '' ?>">
                <div class="card-header">
                    <h3><i class="bi bi-person-badge me-2"></i><?= __('administrator_account') ?></h3>
                </div>
                <div class="card-body">
                    <form id="admin-form">
                        <div class="mb-3">
                            <label class="form-label"><?= __('admin_name') ?></label>
                            <input type="text" class="form-control" name="admin_name" value="Administrator" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= __('admin_email') ?></label>
                            <input type="email" class="form-control" name="admin_email" required>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= __('admin_password') ?></label>
                            <div class="input-group">
                                <input type="password" class="form-control" name="admin_password" id="admin_password"
                                       minlength="8" required>
                                <span class="input-group-text password-toggle" data-target="admin_password">
                                    <i class="bi bi-eye"></i>
                                </span>
                            </div>
                            <small class="text-muted"><?= __('admin_password_desc') ?></small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= __('confirm_password') ?></label>
                            <div class="input-group">
                                <input type="password" class="form-control" name="admin_password_confirm"
                                       id="admin_password_confirm" minlength="8" required>
                                <span class="input-group-text password-toggle" data-target="admin_password_confirm">
                                    <i class="bi bi-eye"></i>
                                </span>
                            </div>
                        </div>

                        <div id="password-error" class="alert alert-danger" style="display:none"></div>

                        <div class="d-flex justify-content-between mt-4">
                            <button type="button" class="btn btn-outline-light" onclick="goToStep(3)">
                                <i class="bi bi-arrow-left me-2"></i><?= __('back') ?>
                            </button>
                            <button type="button" class="btn btn-primary" id="btn-next-4">
                                <?= __('continue') ?> <i class="bi bi-arrow-right ms-2"></i>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Step 5: Install -->
            <div id="step-5" class="step-content" style="<?= $step !== 5 ? 'display:none' : '' ?>">
                <div class="card-header">
                    <h3><i class="bi bi-rocket-takeoff me-2"></i><?= __('install_musedock') ?></h3>
                </div>
                <div class="card-body">
                    <div id="install-summary">
                        <h5 class="mb-3"><?= __('installation_summary') ?></h5>
                        <div class="bg-dark p-3 rounded mb-4" id="summary-content">
                            <!-- Filled by JS -->
                        </div>

                        <div class="d-flex justify-content-between">
                            <button type="button" class="btn btn-outline-light" onclick="goToStep(4)">
                                <i class="bi bi-arrow-left me-2"></i><?= __('back') ?>
                            </button>
                            <button type="button" class="btn btn-primary btn-lg" id="btn-install">
                                <i class="bi bi-download me-2"></i><?= __('install_now') ?>
                            </button>
                        </div>
                    </div>

                    <div id="install-progress" style="display:none">
                        <h5 class="mb-3"><?= __('installing_title') ?></h5>
                        <ul class="install-progress" id="progress-list">
                            <!-- Filled by JS -->
                        </ul>
                    </div>

                    <div id="install-complete" style="display:none">
                        <div class="text-center py-4">
                            <div class="display-1 text-success mb-3">
                                <i class="bi bi-check-circle-fill"></i>
                            </div>
                            <h3 class="text-white"><?= __('installation_complete') ?></h3>
                            <p class="text-muted mb-4"><?= __('installation_complete_desc') ?></p>
                            <a href="/musedock/login" class="btn btn-primary btn-lg" id="btn-go-admin">
                                <i class="bi bi-box-arrow-in-right me-2"></i><?= __('goto_admin') ?>
                            </a>
                        </div>
                    </div>

                    <div id="install-error" style="display:none">
                        <div class="alert alert-danger">
                            <h5><i class="bi bi-exclamation-octagon me-2"></i><?= __('installation_failed') ?></h5>
                            <p id="error-message"></p>
                        </div>
                        <button type="button" class="btn btn-outline-light" onclick="location.reload()">
                            <i class="bi bi-arrow-clockwise me-2"></i><?= __('try_again') ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <p class="text-center text-muted mt-4">
            <small>MuseDock CMS &copy; <?= date('Y') ?> | <a href="https://musedock.org" target="_blank" class="text-muted"><?= __('documentation') ?></a></small>
        </p>
    </div>

    <script src="/assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
    <script>
        const csrfToken = '<?= $_SESSION['csrf_token'] ?>';
        const currentLang = '<?= $currentLang ?>';

        // Translations for JavaScript
        const trans = {
            installing: '<?= __('installing') ?>',
            auto_install: '<?= __('auto_install') ?>',
            testing: '<?= __('testing') ?>',
            test_connection: '<?= __('test_connection') ?>',
            password_min_length: '<?= __('password_min_length') ?>',
            passwords_not_match: '<?= __('passwords_not_match') ?>',
            creating_env: '<?= __('creating_env') ?>',
            setting_up_database: '<?= __('setting_up_database') ?>',
            running_migrations: '<?= __('running_migrations') ?>',
            seeding_database: '<?= __('seeding_database') ?>',
            creating_admin: '<?= __('creating_admin') ?>',
            finalizing: '<?= __('finalizing') ?>',
            site_url: '<?= __('site_url') ?>',
            language: '<?= __('language') ?>',
            environment: '<?= __('environment') ?>',
            database: '<?= __('step_database') ?>',
            admin_email: '<?= __('admin_email') ?>',
            required: '<?= __('required') ?>',
            current: '<?= __('current') ?>'
        };
        let installData = {};

        // Password toggle
        document.querySelectorAll('.password-toggle').forEach(toggle => {
            toggle.addEventListener('click', function() {
                const targetId = this.dataset.target;
                const input = document.getElementById(targetId);
                const icon = this.querySelector('i');

                if (input.type === 'password') {
                    input.type = 'text';
                    icon.classList.replace('bi-eye', 'bi-eye-slash');
                } else {
                    input.type = 'password';
                    icon.classList.replace('bi-eye-slash', 'bi-eye');
                }
            });
        });

        // Database driver port change
        document.getElementById('db_driver').addEventListener('change', function() {
            document.getElementById('db_port').value = this.value === 'pgsql' ? '5432' : '3306';
        });

        // Navigation
        function goToStep(step) {
            document.querySelectorAll('.step-content').forEach(el => el.style.display = 'none');
            document.getElementById('step-' + step).style.display = 'block';

            // Update URL
            history.pushState({}, '', '?step=' + step);

            // Update indicators
            document.querySelectorAll('.step-indicator').forEach((el, i) => {
                el.classList.remove('active', 'completed');
                if (i + 1 < step) el.classList.add('completed');
                if (i + 1 === step) el.classList.add('active');
            });
        }

        // Step 1: Check requirements
        async function checkRequirements() {
            const container = document.getElementById('requirements-list');

            try {
                const response = await fetch('', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=check_requirements&csrf_token=${csrfToken}`
                });

                const data = await response.json();

                if (data.success) {
                    let html = '';

                    for (const [key, req] of Object.entries(data.requirements)) {
                        const statusClass = req.passed ? 'passed' : (req.optional ? 'warning' : 'failed');
                        const icon = req.passed ? 'bi-check-circle-fill' : (req.optional ? 'bi-exclamation-circle-fill' : 'bi-x-circle-fill');

                        html += `
                            <div class="requirement-item ${statusClass}">
                                <div>
                                    <strong>${req.name}</strong>
                                    <div class="small text-muted">${trans.required}: ${req.required} | ${trans.current}: ${req.current}</div>
                                </div>
                                <span class="requirement-status ${statusClass}">
                                    <i class="bi ${icon}"></i>
                                </span>
                            </div>
                        `;
                    }

                    container.innerHTML = html;

                    // Show composer section if needed
                    if (data.composer_needed) {
                        document.getElementById('composer-section').style.display = 'block';
                    }

                    // Enable continue button
                    document.getElementById('btn-next-1').disabled = !data.can_proceed;
                }
            } catch (error) {
                container.innerHTML = `<div class="alert alert-danger">Error checking requirements: ${error.message}</div>`;
            }
        }

        // Auto composer install
        document.getElementById('btn-auto-composer').addEventListener('click', async function() {
            this.disabled = true;
            this.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span>${trans.installing}`;

            const errorDiv = document.getElementById('composer-error');
            const errorText = document.getElementById('composer-error-text');
            errorDiv.style.display = 'none';

            try {
                const response = await fetch('', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: `action=run_composer&csrf_token=${csrfToken}`
                });

                const data = await response.json();

                if (data.success) {
                    location.reload();
                } else {
                    // Show error message in the UI instead of alert
                    errorText.textContent = data.error;
                    errorDiv.style.display = 'block';

                    // If exec is disabled, expand manual instructions
                    if (data.exec_disabled || data.manual_required) {
                        const manualCollapse = document.getElementById('manual-composer');
                        if (manualCollapse && !manualCollapse.classList.contains('show')) {
                            new bootstrap.Collapse(manualCollapse, { toggle: true });
                        }
                    }

                    this.disabled = false;
                    this.innerHTML = `<i class="bi bi-magic me-2"></i>${trans.auto_install}`;
                }
            } catch (error) {
                errorText.textContent = error.message;
                errorDiv.style.display = 'block';
                this.disabled = false;
                this.innerHTML = `<i class="bi bi-magic me-2"></i>${trans.auto_install}`;
            }
        });

        // Recheck requirements
        document.getElementById('btn-recheck').addEventListener('click', checkRequirements);

        // Next from step 1
        document.getElementById('btn-next-1').addEventListener('click', () => goToStep(2));

        // Test database
        document.getElementById('btn-test-db').addEventListener('click', async function() {
            this.disabled = true;
            this.innerHTML = `<span class="spinner-border spinner-border-sm me-2"></span>${trans.testing}`;

            const formData = new FormData(document.getElementById('database-form'));
            formData.append('action', 'test_database');
            formData.append('csrf_token', csrfToken);

            try {
                const response = await fetch('', {
                    method: 'POST',
                    body: new URLSearchParams(formData)
                });

                const data = await response.json();
                const resultDiv = document.getElementById('db-test-result');

                if (data.success) {
                    resultDiv.innerHTML = `<div class="alert alert-success"><i class="bi bi-check-circle me-2"></i>${data.message}</div>`;
                    document.getElementById('btn-next-2').disabled = false;

                    // Save to installData
                    for (const [key, value] of formData.entries()) {
                        if (key !== 'action' && key !== 'csrf_token') {
                            installData[key] = value;
                        }
                    }
                } else {
                    resultDiv.innerHTML = `<div class="alert alert-danger"><i class="bi bi-x-circle me-2"></i>${data.error}</div>`;
                    document.getElementById('btn-next-2').disabled = true;
                }
            } catch (error) {
                document.getElementById('db-test-result').innerHTML =
                    `<div class="alert alert-danger">Error: ${error.message}</div>`;
            }

            this.disabled = false;
            this.innerHTML = `<i class="bi bi-plug me-2"></i>${trans.test_connection}`;
        });

        // Next from step 2
        document.getElementById('btn-next-2').addEventListener('click', () => {
            const formData = new FormData(document.getElementById('database-form'));
            for (const [key, value] of formData.entries()) {
                installData[key] = value;
            }
            goToStep(3);
        });

        // Next from step 4
        document.getElementById('btn-next-4').addEventListener('click', function() {
            const password = document.getElementById('admin_password').value;
            const confirm = document.getElementById('admin_password_confirm').value;
            const errorDiv = document.getElementById('password-error');

            if (password.length < 8) {
                errorDiv.textContent = trans.password_min_length;
                errorDiv.style.display = 'block';
                return;
            }

            if (password !== confirm) {
                errorDiv.textContent = trans.passwords_not_match;
                errorDiv.style.display = 'block';
                return;
            }

            errorDiv.style.display = 'none';

            // Save site and admin data
            const siteForm = new FormData(document.getElementById('site-form'));
            const adminForm = new FormData(document.getElementById('admin-form'));

            for (const [key, value] of siteForm.entries()) {
                installData[key] = value;
            }
            for (const [key, value] of adminForm.entries()) {
                if (key !== 'admin_password_confirm') {
                    installData[key] = value;
                }
            }

            // Show summary
            updateSummary();
            goToStep(5);
        });

        // Update summary
        function updateSummary() {
            const summary = document.getElementById('summary-content');
            summary.innerHTML = `
                <div class="row">
                    <div class="col-md-6">
                        <p><strong>${trans.site_url}:</strong> ${installData.app_url || '-'}</p>
                        <p><strong>${trans.language}:</strong> ${installData.default_lang || 'en'}</p>
                        <p><strong>${trans.environment}:</strong> ${installData.app_env || 'production'}</p>
                    </div>
                    <div class="col-md-6">
                        <p><strong>${trans.database}:</strong> ${installData.db_name || '-'}</p>
                        <p><strong>${trans.admin_email}:</strong> ${installData.admin_email || '-'}</p>
                    </div>
                </div>
            `;
        }

        // Install
        document.getElementById('btn-install').addEventListener('click', async function() {
            this.disabled = true;

            document.getElementById('install-summary').style.display = 'none';
            document.getElementById('install-progress').style.display = 'block';

            const progressList = document.getElementById('progress-list');
            const steps = [
                trans.creating_env,
                trans.setting_up_database,
                trans.running_migrations,
                trans.seeding_database,
                trans.creating_admin,
                trans.finalizing
            ];

            progressList.innerHTML = steps.map(step =>
                `<li><span class="spinner-border spinner-border-sm text-muted"></span> ${step}</li>`
            ).join('');

            try {
                installData.action = 'run_installation';
                installData.csrf_token = csrfToken;

                const response = await fetch('', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: new URLSearchParams(installData)
                });

                const data = await response.json();

                if (data.success) {
                    // Update progress
                    progressList.querySelectorAll('li').forEach((li, i) => {
                        li.classList.add('completed');
                        li.innerHTML = `<i class="bi bi-check-circle-fill text-success"></i> ${steps[i]}`;
                    });

                    setTimeout(() => {
                        document.getElementById('install-progress').style.display = 'none';
                        document.getElementById('install-complete').style.display = 'block';

                        if (data.redirect) {
                            document.getElementById('btn-go-admin').href = data.redirect;
                        }
                    }, 1000);
                } else {
                    document.getElementById('install-progress').style.display = 'none';
                    document.getElementById('install-error').style.display = 'block';
                    document.getElementById('error-message').textContent = data.error;
                }
            } catch (error) {
                document.getElementById('install-progress').style.display = 'none';
                document.getElementById('install-error').style.display = 'block';
                document.getElementById('error-message').textContent = error.message;
            }
        });

        // Initial check
        checkRequirements();
    </script>
</body>
</html>
