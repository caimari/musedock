<?php
/** Isolated regressions: only temporary files and an in-memory SQLite database. */
namespace Screenart\Musedock {
    class Logger { public static function __callStatic($method, $arguments) {} }
    class Database { public static \PDO $pdo; public static function connect() { return self::$pdo; } }
}
namespace Screenart\Musedock\Security {
    class SessionSecurity { public static function startSession() {} }
    class IPHelper { public static function getRealIP() { return '127.0.0.1'; } }
}
namespace Screenart\Musedock\Controllers {
    function header($line) { $GLOBALS['captured_headers'][] = $line; }
}
namespace MediaManager\Controllers {
    function header($line) { $GLOBALS['captured_headers'][] = $line; }
    function header_remove($line) {}
}
namespace CustomForms\Controllers {
    function header($line) { $GLOBALS['captured_headers'][] = $line; }
    function is_uploaded_file($path) { return is_file($path); }
    function move_uploaded_file($source, $target) { return rename($source, $target); }
}
namespace CustomForms\Models {
    class Form {
        public $tenant_id = 8; public $is_active = true; public $id = 12;
        public $success_message = 'done'; public $redirect_url = ''; public $store_submissions = false; public $email_to = ''; public $send_confirmation_email = false;
        public static function find($id) { $f = new self(); $f->tenant_id = $GLOBALS['form_tenant'] ?? 8; return $f; }
        public function activeFields() { return [new FormField()]; }
    }
    class FormField { public $field_name = 'attachment'; public $field_type = 'file'; public function validate($value) { return []; } public function isInputField() { return true; } }
    class FormSetting { public static function get($key, $tenant, $default) { return $default; } }
    class SpamGuard {
        const TRAP_FIELD = '_trap'; const TOKEN_FIELD = '_spam_token';
        public static function tokenAge($token) { return 10; }
        public static function recentCounts(...$arguments) { return []; }
        public static function evaluate(...$arguments) { return ['spam'=>$GLOBALS['test_spam'] ?? false,'reasons'=>[],'soft'=>[]]; }
        public static function siteHost() { return 'fixture.invalid'; }
    }
}
namespace {
    const SOURCE_ROOT = __DIR__ . '/../..';
    function tenant_id() { return $GLOBALS['test_tenant'] ?? 7; }
    function __forms($key) { return $key; }
    require SOURCE_ROOT . '/core/Helpers/PathValidator.php';
    require SOURCE_ROOT . '/core/Helpers/FileUploadValidator.php';
    require SOURCE_ROOT . '/core/Helpers/InputValidator.php';
    require SOURCE_ROOT . '/core/SafeHtml.php';
    require SOURCE_ROOT . '/core/Widgets/WidgetBase.php';
    require SOURCE_ROOT . '/core/Widgets/Types/TextWidget.php';
    require SOURCE_ROOT . '/core/Controllers/StorageController.php';
    require SOURCE_ROOT . '/core/Storage/Drivers/PrivateDriver.php';
    require SOURCE_ROOT . '/modules/media-manager/controllers/MediaServeController.php';
    require SOURCE_ROOT . '/modules/custom-forms/controllers/PublicController.php';

    if (($argv[1] ?? '') === '--worker') {
        define('APP_ROOT', $argv[3]);
        \Screenart\Musedock\Database::$pdo = new \PDO('sqlite::memory:');
        $db = \Screenart\Musedock\Database::$pdo;
        $db->exec('CREATE TABLE media (path TEXT, driver_type TEXT, user_id INTEGER, tenant_id INTEGER)');
        $db->exec("INSERT INTO media VALUES ('documents/private.pdf','private',5,7)");
        $_SESSION['user_id'] = 5;
        ob_start();
        register_shutdown_function(function() {
            $body = ob_get_clean();
            echo json_encode(['status'=>http_response_code() ?: 200,'headers'=>$GLOBALS['captured_headers'] ?? [],'body'=>$body]);
        });
        switch ($argv[2]) {
            case 'private':
                $_SERVER['HTTP_IF_NONE_MATCH'] = '"' . md5_file(APP_ROOT . '/storage/app/private/documents/private.pdf') . '"';
                (new \Screenart\Musedock\Controllers\StorageController())->servePrivate('documents', 'private.pdf'); break;
            case 'private-cross-tenant':
                $GLOBALS['test_tenant'] = 8;
                (new \Screenart\Musedock\Controllers\StorageController())->servePrivate('documents', 'private.pdf'); break;
            case 'svg': (new \MediaManager\Controllers\MediaServeController())->serve('test.svg'); break;
            case 'symlink': (new \MediaManager\Controllers\MediaServeController())->serve('escape/secret.txt'); break;
            case 'variant-symlink': (new \MediaManager\Controllers\MediaServeController())->serveThumbnail('escape/secret.txt'); break;
            case 'form-cross-tenant':
                $_SERVER['CONTENT_TYPE'] = 'application/json';
                (new \CustomForms\Controllers\PublicController())->submit(12); break;
            case 'form-spam': case 'form-uploads':
                $GLOBALS['form_tenant'] = 7; $GLOBALS['test_spam'] = $argv[2] === 'form-spam';
                $_SERVER['CONTENT_TYPE'] = 'multipart/form-data'; $_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest'; $_POST = [];
                $_FILES = ['attachment'=>['name'=>'doc.pdf','error'=>UPLOAD_ERR_OK,'size'=>1,'tmp_name'=>APP_ROOT . '/pending.pdf'],
                    'unexpected'=>['name'=>'extra.pdf','error'=>UPLOAD_ERR_OK,'size'=>1,'tmp_name'=>APP_ROOT . '/unexpected.pdf']];
                (new \CustomForms\Controllers\PublicController())->submit(12); break;
        }
        exit;
    }

    $root = sys_get_temp_dir() . '/musedock-media-security-' . bin2hex(random_bytes(8));
    define('APP_ROOT', $root);
    foreach (['storage/app/media','storage/app/media-extra','storage/app/private/documents','public'] as $dir) mkdir($root . '/' . $dir, 0700, true);
    file_put_contents($root . '/storage/app/media-extra/secret.txt', 'OUTSIDE SECRET');
    file_put_contents($root . '/storage/app/media/test.svg', '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>');
    file_put_contents($root . '/storage/app/private/documents/private.pdf', '%PDF-1.4 private document');
    symlink($root . '/storage/app/media-extra', $root . '/storage/app/media/escape');
    register_shutdown_function(function() use ($root) {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) { if ($file->isLink() || !$file->isDir()) unlink($file->getPathname()); else rmdir($file->getPathname()); }
        rmdir($root);
    });
    $checks = 0;
    function check($condition, $label) { global $checks; if (!$condition) throw new \RuntimeException($label); $checks++; echo "OK $label\n"; }
    function worker($mode) {
        $p = proc_open([PHP_BINARY, __FILE__, '--worker', $mode, APP_ROOT], [['pipe','r'],['pipe','w'],['pipe','w']], $pipes);
        fclose($pipes[0]); $out = stream_get_contents($pipes[1]); $err = stream_get_contents($pipes[2]); fclose($pipes[1]); fclose($pipes[2]);
        if (proc_close($p) !== 0) throw new \RuntimeException($err . $out);
        return json_decode($out, true, 512, JSON_THROW_ON_ERROR);
    }
    $path = \Screenart\Musedock\Helpers\PathValidator::class;
    check($path::isWithinDirectory($root . '/storage/app/media/test.svg', $root . '/storage/app/media'), 'real child accepted');
    check(!$path::isWithinDirectory($root . '/storage/app/media-extra/secret.txt', $root . '/storage/app/media'), 'sibling prefix rejected');
    check(!$path::isWithinDirectory($root . '/storage/app/media/escape/secret.txt', $root . '/storage/app/media'), 'symlink outside root rejected');
    foreach (['../photo.jpg','foo/photo.jpg','foo\\photo.jpg','.','..','.htaccess'] as $name) check(!$path::isValidFilename($name), 'unsafe filename ' . $name);
    check($path::isValidFilename('photo.jpg'), 'normal filename accepted');

    $validator = \Screenart\Musedock\Helpers\FileUploadValidator::class;
    $svg = fn($body) => '<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink">' . $body . '</svg>';
    check($validator::isSafeSvg($svg('<defs><linearGradient id="g"><stop offset="0" stop-color="red"/></linearGradient></defs><rect fill="url(#g)"/>')), 'passive SVG gradients accepted');
    foreach (['<script>alert(1)</script>','<rect onload="alert(1)"/>','<use xlink:href="java&#x73;cript:alert(1)"/>','<animate attributeName="href" values="javascript:alert(1)"/>','<foreignObject><p>html</p></foreignObject>','<rect fill="url(https://example.com/x)"/>','<style>@import "x";</style>','<image href="https://example.com/a.png"/>'] as $payload) check(!$validator::isSafeSvg($svg($payload)), 'active SVG rejected: ' . $payload);
    check(!$validator::isSafeSvg('<!DOCTYPE svg [<!ENTITY x "test">]>' . $svg('<text>&x;</text>')), 'SVG entities rejected');
    check(!$validator::isSafeSvg('<?xml-stylesheet href="x.css"?>' . $svg('')), 'SVG processing instruction rejected');
    check($validator::matchesDocumentType($root . '/storage/app/private/documents/private.pdf','pdf'), 'real PDF accepted');
    check(!$validator::matchesDocumentType($root . '/storage/app/media-extra/secret.txt','pdf'), 'renamed text PDF rejected');
    check(!$validator::matchesDocumentType($root . '/storage/app/media/test.svg','jpg'), 'renamed SVG JPEG rejected');
    foreach (['good.php'=>true,'../escape.php'=>false,'C:\\escape.php'=>false,'/absolute.php'=>false,'folder\\file.php'=>false] as $entry=>$expected) {
        $zip = new \ZipArchive(); $zip->open($root . '/case.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE); $zip->addFromString($entry, '<?php echo 1;'); $zip->close();
        check($validator::validateZipContent($root . '/case.zip')['valid'] === $expected, 'ZIP path validation: ' . $entry);
    }
    $zip = new \ZipArchive(); $zip->open($root . '/case.zip', \ZipArchive::CREATE | \ZipArchive::OVERWRITE); $zip->addFromString('link.php','../outside'); $zip->setExternalAttributesName('link.php', \ZipArchive::OPSYS_UNIX, 0120777 << 16); $zip->close();
    check(!$validator::validateZipContent($root . '/case.zip')['valid'], 'ZIP symlink rejected');

    $widget = new \Screenart\Musedock\Widgets\Types\TextWidget();
    foreach (['<img src=x onerror = "alert(1)">','<a href="java&#x73;cript:alert(1)">click</a>','<svg onload="alert(1)"></svg>'] as $payload) {
        $clean = $widget->sanitizeConfig(['content'=>$payload])['content'];
        check(!preg_match('/onerror|javascript|<svg/i', $clean), 'widget save removes active content');
        check(!preg_match('/onerror|javascript|<svg/i', $widget->render(['content'=>$payload])), 'legacy widget render removes active content');
        check(!preg_match('/onerror|javascript|<svg/i', \Screenart\Musedock\Helpers\InputValidator::sanitize($payload, true)), 'input HTML sanitizer removes active content');
    }
    check(str_contains($widget->render(['content'=>'<strong>Keep this</strong>']), '<strong>Keep this</strong>'), 'formatting remains intact');
    $controller = new \MediaManager\Controllers\MediaServeController();
    $sanitize = new \ReflectionMethod($controller, 'sanitizePath');
    foreach (['../secret','%2e%2e/secret','foo\\..\\secret',"foo\0bar"] as $value) check($sanitize->invoke($controller, $value) === '', 'traversal/control path rejected');
    check($sanitize->invoke($controller, 'global/2026/11/a+b.jpg') === 'global/2026/11/a+b.jpg', 'plus in filename preserved');
    foreach (['symlink','variant-symlink'] as $mode) { $result = worker($mode); check($result['status'] === 404 && !str_contains($result['body'],'OUTSIDE SECRET'), $mode . ' response cannot disclose outside file'); }
    $result = worker('svg');
    check(count(array_filter($result['headers'], fn($h) => str_starts_with($h,'Content-Security-Policy: sandbox;'))) === 1, 'uploaded SVG served in sandbox');
    $result = worker('private');
    check(in_array('Cache-Control: private, no-store', $result['headers']), 'private file never shared-cacheable');
    check($result['status'] === 200 && str_contains($result['body'],'private document'), 'private conditional request still authorized and no 304 reuse');
    $result = worker('private-cross-tenant');
    check($result['status'] === 403 && !str_contains($result['body'],'private document'), 'private file denied on different tenant');
    $result = worker('form-cross-tenant');
    check(str_contains($result['body'],'form.not_found'), 'cross-tenant public form rejected before processing');
    file_put_contents($root . '/pending.pdf', '%PDF-1.4 pending'); file_put_contents($root . '/unexpected.pdf', '%PDF-1.4 unexpected');
    worker('form-spam');
    check(is_file($root . '/pending.pdf') && !is_dir($root . '/public/uploads'), 'spam submission cannot store attachments');
    worker('form-uploads');
    check(!is_file($root . '/pending.pdf') && is_file($root . '/unexpected.pdf'), 'only declared form attachment is moved');
    check(count(glob($root . '/public/uploads/forms/12/*.pdf')) === 1, 'undeclared upload creates no orphan file');
    $tmp = $root . '/upload.pdf'; file_put_contents($tmp, '%PDF-1.4 example');
    $process = new \ReflectionMethod(\CustomForms\Controllers\PublicController::class, 'processFiles');
    $data = $process->invoke(new \CustomForms\Controllers\PublicController(), ['file'=>['name'=>'shell.php.pdf','error'=>UPLOAD_ERR_OK,'size'=>1,'tmp_name'=>$tmp]], new \CustomForms\Models\Form());
    check((bool)preg_match('#/[a-f0-9]{48}\.pdf$#D', $data['file'] ?? ''), 'form filename cannot retain executable secondary extension');
    echo "PASS $checks security checks\n";
}
