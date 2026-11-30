<?php
/** No network or production database: importer transport uses cURL/UrlGuard fixtures. */
namespace Screenart\Musedock {
    class Logger { public static function __callStatic($method, $args) {} }
    class Database {
        public static function connect() { return new class { public function prepare($sql) { return new class { public function execute($args) { $GLOBALS['db_rows'][] = $args; return true; } }; } }; }
    }
}
namespace Screenart\Musedock\Security {
    class UrlGuard {
        public static function resolvePublicIp($url) {
            $GLOBALS['validated'][] = $url;
            return $GLOBALS['public_ips'][parse_url($url, PHP_URL_HOST)] ?? null;
        }
        public static function fetch($url, $maxBytes = 10485760, $timeout = 15, $hops = 3) {
            $GLOBALS['guard_fetch'][] = [$url,$maxBytes,$timeout,$hops];
            return self::resolvePublicIp($url) === null ? null : ($GLOBALS['fetch_bodies'][$url] ?? null);
        }
    }
}
namespace WpImporter\Services {
    function curl_init($url) { $ch = (object)['url'=>$url,'options'=>[],'status'=>0,'location'=>'','error'=>'','errno'=>0]; $GLOBALS['handles'][] = $ch; return $ch; }
    function curl_setopt_array($ch, $options) { $ch->options = $options; return true; }
    function curl_exec($ch) {
        $response = array_shift($GLOBALS['responses'][$ch->url]);
        $ch->status = $response['status'] ?? 200; $ch->location = $response['location'] ?? ''; $ch->error = $response['error'] ?? ''; $ch->errno = $ch->error === '' ? 0 : 7;
        foreach (($response['headers'] ?? []) as $line) ($ch->options[CURLOPT_HEADERFUNCTION])($ch, $line);
        foreach (str_split($response['body'] ?? '', 16384) as $chunk) {
            if (($ch->options[CURLOPT_WRITEFUNCTION])($ch, $chunk) !== strlen($chunk)) { $ch->errno = CURLE_WRITE_ERROR; $ch->error = 'write rejected'; return false; }
        }
        return $ch->error === '';
    }
    function curl_getinfo($ch, $option) { return $option === CURLINFO_REDIRECT_URL ? $ch->location : $ch->status; }
    function curl_error($ch) { return $ch->error; }
    function curl_errno($ch) { return $ch->errno; }
    function curl_close($ch) {}
    function sleep($seconds) { $GLOBALS['retry_pauses'][] = $seconds; return 0; }
    function usleep($microseconds) { $GLOBALS['throttle_pauses'][] = $microseconds; }
}
namespace {
    require __DIR__ . '/../../modules/wp-importer/services/WpApiClient.php';
    require __DIR__ . '/../../modules/wp-importer/services/WpGalleryImporter.php';
    use WpImporter\Services\WpApiClient;
    $root = sys_get_temp_dir() . '/musedock-wp-ssrf-' . bin2hex(random_bytes(8)); mkdir($root, 0700); define('APP_ROOT', $root);
    register_shutdown_function(function() use ($root) {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) { if ($file->isLink() || !$file->isDir()) unlink($file->getPathname()); else rmdir($file->getPathname()); } rmdir($root);
    });
    $checks = 0;
    function check($ok, $label) { global $checks; if (!$ok) throw new \RuntimeException($label); $checks++; echo "OK $label\n"; }
    function fixture($responses) {
        $GLOBALS['responses'] = $responses; $GLOBALS['handles'] = []; $GLOBALS['validated'] = []; $GLOBALS['retry_pauses'] = []; $GLOBALS['throttle_pauses'] = [];
        $GLOBALS['public_ips'] = ['wp.example'=>'93.184.216.34','cdn.example'=>'93.184.216.35'];
    }
    fixture(['https://wp.example/wp-json/'=>[['body'=>'{"name":"WordPress","namespaces":[]}','headers'=>['X-WP-Total: 3']]]]);
    $client = new WpApiClient('https://wp.example','editor','secret');
    check($client->testConnection()['success'], 'REST success preserved');
    $options = $GLOBALS['handles'][0]->options;
    check($options[CURLOPT_RESOLVE] === ['wp.example:443:93.184.216.34'], 'validated address pinned to actual connection');
    check($options[CURLOPT_FOLLOWLOCATION] === false && $options[CURLOPT_PROXY] === '', 'automatic redirects and ambient proxies disabled');
    check($options[CURLOPT_SSL_VERIFYPEER] === true && $options[CURLOPT_SSL_VERIFYHOST] === 2, 'TLS certificate and hostname verified');
    check(in_array('Authorization: Basic ' . base64_encode('editor:secret'), $options[CURLOPT_HTTPHEADER]), 'initial REST authentication preserved');

    fixture(['https://wp.example/wp-json/'=>[['status'=>301,'location'=>'https://wp.example/new-api']], 'https://wp.example/new-api'=>[['body'=>'{"name":"redirected"}']]]);
    check($client->testConnection()['success'] && count($GLOBALS['handles']) === 2, 'same-origin API redirect works');
    check($GLOBALS['handles'][1]->options[CURLOPT_HTTPHEADER] === $GLOBALS['handles'][0]->options[CURLOPT_HTTPHEADER], 'credentials retained on same origin');
    check(count($GLOBALS['validated']) === 2, 'every redirect independently validated');
    foreach (['https://cdn.example/steal','http://wp.example/steal','https://wp.example:8443/steal'] as $target) {
        fixture(['https://wp.example/wp-json/'=>[['status'=>302,'location'=>$target]]]);
        check(!$client->testConnection()['success'] && count($GLOBALS['handles']) === 1, 'no credential forwarding to changed origin: ' . $target);
    }
    fixture(['https://wp.example/a.jpg'=>[['status'=>302,'location'=>'http://169.254.169.254/latest/meta-data']]]);
    check(!$client->downloadFile('https://wp.example/a.jpg', $root . '/blocked.jpg') && count($GLOBALS['handles']) === 1, 'download redirect to metadata rejected before connect');
    check(!is_file($root . '/blocked.jpg'), 'failed download creates no file');
    fixture(['https://wp.example/a.jpg'=>[['status'=>302,'location'=>'https://cdn.example/a.jpg']], 'https://cdn.example/a.jpg'=>[['body'=>'public image bytes']]]);
    check($client->downloadFile('https://wp.example/a.jpg', $root . '/ok.jpg') && file_get_contents($root . '/ok.jpg') === 'public image bytes', 'public CDN redirect and file download work');
    check($GLOBALS['handles'][1]->options[CURLOPT_RESOLVE] === ['cdn.example:443:93.184.216.35'], 'CDN redirect address pinned independently');
    check($GLOBALS['handles'][0]->options[CURLOPT_HTTPHEADER] === [] && $GLOBALS['handles'][1]->options[CURLOPT_HTTPHEADER] === [], 'public image requests carry no WordPress password');
    fixture(['https://wp.example'=>[['body'=>'<html>homepage</html>']]]);
    check($client->fetchHomepageHtml() === '<html>homepage</html>', 'homepage uses guarded transport');
    fixture(['https://wp.example/style.css'=>[['body'=>'body{color:red}']]]);
    check(str_contains($client->fetchCssContent(['https://wp.example/style.css']), 'body{color:red}'), 'CSS uses guarded transport');
    fixture(['https://wp.example/style.css'=>[['body'=>str_repeat('A', 2 * 1024 * 1024 + 1)]]]);
    $client->setThrottle(100, 2);
    check($client->fetchCssContent(['https://wp.example/style.css']) === '' && $GLOBALS['retry_pauses'] === [], 'oversized response aborts without retrying intentional write error');
    fixture(['https://wp.example/wp-json/'=>[['status'=>503,'body'=>'partial failure','headers'=>['X-WP-Total: 999']], ['body'=>'{"name":"after retry"}','headers'=>['X-WP-Total: 4']]]]);
    check($client->testConnection()['site_name'] === 'after retry' && $GLOBALS['retry_pauses'] === [30], '503 retry preserved and partial body cleared');
    check(count($GLOBALS['throttle_pauses']) > 0, 'configured request pacing preserved');
    fixture(['https://wp.example/wp-json/'=>[['status'=>404,'body'=>'{}']], 'https://wp.example/?rest_route=%2F'=>[['body'=>'{"name":"fallback"}']]]);
    $client = new WpApiClient('https://wp.example');
    check($client->testConnection()['site_name'] === 'fallback', 'rest_route fallback preserved');
    fixture([]);
    $client = new WpApiClient('http://127.0.0.1');
    check(!$client->testConnection()['success'] && $GLOBALS['handles'] === [], 'private initial destination rejected before connecting');
    fixture([]);
    $client = new WpApiClient('http://wp.example','editor','secret');
    check(!$client->testConnection()['success'] && $GLOBALS['handles'] === [], 'WordPress password never sent over plain HTTP');

    fixture([]);
    $galleryClass = new \ReflectionClass(\WpImporter\Services\WpGalleryImporter::class);
    $gallery = $galleryClass->newInstanceWithoutConstructor();
    $galleryClass->getProperty('tenantId')->setValue($gallery, 7);
    $method = $galleryClass->getMethod('importGalleryImage');
    $GLOBALS['fetch_bodies'] = ['https://wp.example/shell.php'=>'<?php echo "unsafe"; ?>'];
    check(!$method->invoke($gallery, 1, ['url'=>'https://wp.example/shell.php','title'=>'','alt'=>''], 0), 'gallery rejects remote PHP before storing it');
    check(!is_dir($root . '/public'), 'invalid gallery import writes no public file');
    $image = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jh9sAAAAASUVORK5CYII=');
    $GLOBALS['fetch_bodies'] = ['https://wp.example/renamed.php'=>$image];
    check($method->invoke($gallery, 1, ['url'=>'https://wp.example/renamed.php','title'=>'','alt'=>''], 0), 'valid raster accepted despite untrusted remote filename');
    $stored = glob($root . '/public/media/file/galleries/tenant-7/*');
    check(count($stored) === 1 && (bool)preg_match('/[a-f0-9]{64}\.png$/D', $stored[0]), 'public gallery filename uses hash and content-derived raster extension');
    check(file_get_contents($stored[0]) === $image, 'gallery stores only verified raster content');
    $guardCall = end($GLOBALS['guard_fetch']);
    check($guardCall[1] === 10 * 1024 * 1024 && $guardCall[2] === 30 && $guardCall[3] === 5, 'gallery fetch uses bounded UrlGuard transport');
    echo "PASS $checks WordPress importer security checks\n";
}
