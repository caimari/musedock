<?php
/** Isolated sitemap redirect checks: fixtures stay in memory; no production database, cache or network. */
define('APP_ROOT', dirname(__DIR__, 2));
require APP_ROOT . '/core/Services/UrlRedirects.php';
require APP_ROOT . '/modules/blog/controllers/Frontend/SitemapController.php';

use Blog\Controllers\Frontend\SitemapController;

final class SitemapRedirectFixtureException extends PDOException
{
    public function __construct(string $state)
    {
        parent::__construct('Fixture query failure');
        $this->code = $state;
    }
}

final class SitemapRedirectFailurePdo extends PDO
{
    public function __construct(private string $state) {}

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        throw new SitemapRedirectFixtureException($this->state);
    }
}

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE url_redirects (tenant_id INTEGER, source_path TEXT, status_code INTEGER)');
$insert = $pdo->prepare('INSERT INTO url_redirects (tenant_id, source_path, status_code) VALUES (?, ?, ?)');
foreach ([[2, '/participate', 301], [3, '/other-tenant-only', 301], [2, '/gone', 410], [2, '/temporary', 302], [2, '/permanent', 308], [2, '/unchanged-status', 200]] as $row) {
    $insert->execute($row);
}

$site = 'https://aiva.example';
$urls = array_map(static fn (string $path): array => ['loc' => $site . $path, 'priority' => '0.8'], [
    '/', '/participate', '/%70articipate/?lang=en', '/participate/login', '/participate/register',
    '/other-tenant-only', '/gone', '/temporary', '/permanent', '/unchanged-status', '/tag/awards',
]);
$urls[] = ['loc' => 'https://other.example/participate', 'priority' => '0.8'];
$controller = new SitemapController();
$filter = new ReflectionMethod($controller, 'filterRedirectedUrls');
$filter->setAccessible(true);
$xml = new ReflectionMethod($controller, 'generateSitemapXml');
$xml->setAccessible(true);
$checks = 0;
$ok = static function (bool $pass, string $label) use (&$checks): void {
    if (!$pass) {
        throw new RuntimeException($label);
    }
    $checks++;
};

$filtered = $filter->invoke($controller, $pdo, 2, $site, $urls);
$locs = array_column($filtered, 'loc');
$ok(!in_array($site . '/participate', $locs, true), 'Tenant 2 redirect is removed after plugin URL collection');
$ok(!in_array($site . '/%70articipate/?lang=en', $locs, true), 'URL decoding, query removal and trailing slash match redirect normalization');
$ok(in_array($site . '/participate/login', $locs, true) && in_array($site . '/participate/register', $locs, true), 'Exact source path never suppresses child routes');
$ok(in_array($site . '/other-tenant-only', $locs, true), 'Another tenant redirect cannot remove this tenant URL');
$ok(in_array('https://other.example/participate', $locs, true), 'Another website with the same path stays unchanged');
foreach (['/gone', '/temporary', '/permanent'] as $path) {
    $ok(!in_array($site . $path, $locs, true), 'Redirect or Gone source removed: ' . $path);
}
$ok(in_array($site . '/unchanged-status', $locs, true), 'Other status codes do not suppress URLs');
$ok(in_array($site . '/tag/awards', $locs, true), 'Unrelated tag URLs stay unchanged');
$ok($filtered[0] === $urls[0], 'Homepage metadata is preserved');
$output = $xml->invoke($controller, $filtered);
$ok(!str_contains($output, '<loc>' . $site . '/participate</loc>') && str_contains($output, '<loc>' . $site . '/participate/login</loc>'), 'Final XML omits only the redirect source');
$ok($filter->invoke($controller, $pdo, 4, $site, $urls) === $urls, 'Tenant with no redirects keeps the entire URL list');
$ok($filter->invoke($controller, new SitemapRedirectFailurePdo('08006'), null, $site, $urls) === $urls, 'Master site does not query tenant redirects');
foreach (['42P01', '42S02'] as $state) {
    $ok($filter->invoke($controller, new SitemapRedirectFailurePdo($state), 2, $site, $urls) === $urls, 'Missing redirect table remains compatible: ' . $state);
}
$thrown = false;
try {
    $filter->invoke($controller, new SitemapRedirectFailurePdo('08006'), 2, $site, $urls);
} catch (PDOException $e) {
    $thrown = $e->getCode() === '08006';
}
$ok($thrown, 'Other database failures propagate rather than silently publishing an incomplete sitemap');

echo "OK: $checks sitemap redirect checks; in-memory fixtures only.\n";
