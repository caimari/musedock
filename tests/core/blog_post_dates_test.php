<?php
// Regression: loading a post must retain its database timestamps for JSON-LD.
require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/modules/blog/models/BlogPost.php';
require dirname(__DIR__, 2) . '/modules/blog/controllers/Frontend/BlogController.php';

use Blog\Controllers\Frontend\BlogController;
use Blog\Models\BlogPost;

date_default_timezone_set('UTC');
$_SERVER['HTTPS'] = 'on';
$_SERVER['HTTP_HOST'] = 'example.test';

function blog_url($slug): string { return '/' . $slug; }
function site_setting($key, $default = null) { return $key === 'site_name' ? 'Example' : $default; }

$failures = 0;
$check = function (string $name, bool $ok) use (&$failures): void {
    echo ($ok ? 'OK   ' : 'FAIL ') . $name . "\n";
    if (!$ok) $failures++;
};
$row = [
    'id' => 8038,
    'title' => 'Article',
    'slug' => 'article',
    'published_at' => '2026-12-07 00:14:29',
    'created_at' => '2026-12-07 00:11:03',
    'updated_at' => '2026-12-17 09:35:03',
];
$display = (object) [
    'title' => 'Article', 'seo_title' => null, 'seo_description' => null,
    'excerpt' => 'Description', 'content' => '',
];
$schema = new ReflectionMethod(BlogController::class, 'articleJsonLd');
$schema->setAccessible(true);

foreach (['post' => $row, 'docs' => (object) ($row + ['post_type' => 'docs'])] as $kind => $data) {
    $post = new BlogPost($data);
    $check("$kind: creation date survives database hydration", $post->created_at?->format('Y-m-d H:i:s') === $row['created_at']);
    $check("$kind: modification date survives database hydration", $post->updated_at?->format('Y-m-d H:i:s') === $row['updated_at']);
    $ld = json_decode($schema->invoke(new BlogController(), $post, $display), true, 512, JSON_THROW_ON_ERROR)['@graph'][0];
    $check("$kind: original publication date in JSON-LD", $ld['datePublished'] === '2026-12-07T00:14:29+00:00');
    $check("$kind: actual modification date in JSON-LD", $ld['dateModified'] === '2026-12-17T09:35:03+00:00');

    $post->fill(['title' => 'Edited', 'created_at' => '2099-01-01', 'updated_at' => '2099-01-01']);
    $check("$kind: editing does not make timestamps mass assignable", $post->created_at?->format('Y-m-d H:i:s') === $row['created_at'] && $post->updated_at?->format('Y-m-d H:i:s') === $row['updated_at']);
    $check("$kind: editing preserves publication", $post->published_at->format('Y-m-d H:i:s') === $row['published_at']);
}

$post = new BlogPost(array_diff_key($row, ['updated_at' => true]));
$ld = json_decode($schema->invoke(new BlogController(), $post, $display), true, 512, JSON_THROW_ON_ERROR)['@graph'][0];
$check('missing modification date still falls back to publication', $ld['dateModified'] === $ld['datePublished']);
$new = new BlogPost(['title' => 'New', 'created_at' => '2099-01-01', 'updated_at' => '2099-01-01']);
$check('new records cannot inject database timestamps', $new->created_at === null && $new->updated_at === null);

exit($failures ? 1 : 0);
