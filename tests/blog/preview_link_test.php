<?php
/**
 * Enlace privado de vista previa y visibilidad de los artículos no públicos.
 * Cada petición corre la aplicación real (php -S en 127.0.0.1) dentro de una transacción que se deshace:
 * ver preview/router.php. Uso: php tests/blog/preview_link_test.php
 */
require dirname(__DIR__, 2) . '/vendor/autoload.php';
\Screenart\Musedock\Env::load();
use Screenart\Musedock\Env;
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Blog\\Models\\')) { require_once dirname(__DIR__, 2) . '/modules/blog/models/' . substr($class, 12) . '.php'; }
});

$tenant = 20; $host = 'musediary.com'; $otherHost = 'freenet.es'; $prefix = 'stories';
$stateFile = tempnam(sys_get_temp_dir(), 'pvw');
$log = $stateFile . '.log';
$port = random_int(20000, 40000);
$proc = proc_open(['php', '-d', 'display_errors=0', '-S', "127.0.0.1:$port", __DIR__ . '/preview/router.php'],
    [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, null, array_merge(getenv(), ['PREVIEW_TEST_STATE' => $stateFile]));
for ($i = 0; $i < 50; $i++) { $s = @fsockopen('127.0.0.1', $port); if ($s) { fclose($s); break; } usleep(100000); }

$failed = 0; $passed = 0;
$check = function (bool $ok, string $name) use (&$failed, &$passed) { if ($ok) { $passed++; } else { $failed++; } echo ($ok ? 'OK   ' : 'FAIL ') . $name . "\n"; };
$ip = '198.51.100.' . random_int(1, 254);
$request = function (string $path, array $state = [], ?string $onHost = null, ?array $post = null, array $headers = []) use ($stateFile, $port, $host, $ip): array {
    @unlink($stateFile . '.after');
    file_put_contents($stateFile, json_encode($state + ['ip' => $ip]));
    $c = curl_init("http://127.0.0.1:$port$path");
    $h = array_merge(['Host: ' . ($onHost ?? $host), 'Accept-Language: es-ES,es;q=0.9', 'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36', 'Accept: text/html'], $headers);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 60]);
    foreach ($headers as $extra) { $h = array_filter($h, static fn ($x) => $x === $extra || strtok($x, ':') !== strtok($extra, ':')); }
    curl_setopt($c, CURLOPT_HTTPHEADER, array_values($h));
    if ($post !== null) { curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($post)); }
    $raw = (string) curl_exec($c);
    $size = curl_getinfo($c, CURLINFO_HEADER_SIZE);
    $code = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    curl_close($c);
    for ($i = 0; $i < 30 && !file_exists($stateFile . '.after'); $i++) { usleep(100000); }
    return ['code' => $code, 'head' => substr($raw, 0, $size), 'body' => substr($raw, $size), 'after' => json_decode((string) @file_get_contents($stateFile . '.after'), true) ?: []];
};
$location = fn (array $r): string => preg_match('/^Location:\s*(\S+)/mi', $r['head'], $m) ? $m[1] : '';

// --- Artículo y enlace de prueba (viven solo dentro de cada transacción) ---
$id = 2000000000;
$mark = 'zqxpreview' . bin2hex(random_bytes(4));
$post = fn (array $o = []): array => ["INSERT INTO blog_posts(id,user_id,user_type,tenant_id,title,slug,excerpt,content,status,visibility,post_type,base_locale,published_at,deleted_at,allow_comments,canonical_url,show_views,view_count,featured) VALUES(?,(SELECT id FROM admins WHERE tenant_id=$tenant ORDER BY id LIMIT 1),'admin',?,?,?,?,?,?,?,'post','en',?,?,1,?,1,7,0)",
    [$o['id'] ?? $id, $o['tenant'] ?? $tenant, ($o['title'] ?? 'Title EN') . " $mark", $o['slug'] ?? "$mark-en", "Excerpt $mark", "<p>Body EN $mark</p>", $o['status'] ?? 'draft', $o['visibility'] ?? 'public', $o['published'] ?? null, $o['deleted'] ?? null, 'https://example.org/original']];
$slugs = [["INSERT INTO slugs(module,reference_id,slug,tenant_id,prefix,locale) VALUES('blog',?,?,?,?,NULL)", [$id, "$mark-en", $tenant, $prefix]], ["INSERT INTO slugs(module,reference_id,slug,tenant_id,prefix,locale) VALUES('blog',?,?,?,?,'es')", [$id, "$mark-es", $tenant, $prefix]]];
$translation = ["INSERT INTO blog_post_translations(post_id,tenant_id,locale,title,content,excerpt) VALUES(?,?,'es',?,?,?)", [$id, $tenant, "Título ES $mark", "<p>Cuerpo ES $mark</p>", "Extracto $mark"]];
$key = hash_hmac('sha256', 'blog-preview-v1', (string) Env::get('APP_KEY', ''), true);
$link = function (array $o = []) use ($id, $tenant, $key): array {
    $o += ['post' => $id, 'tenant' => $tenant, 'public' => bin2hex(random_bytes(16)), 'nonce' => bin2hex(random_bytes(32)), 'expires' => time() + 86400, 'revoked' => null, 'reason' => null];
    $mac = hash_hmac('sha256', implode('|', [(int) $o['tenant'], $o['post'], $o['public'], $o['nonce'], $o['expires']]), $key);
    return ['token' => $o['public'] . $mac, 'sql' => ['INSERT INTO blog_post_previews(post_id,tenant_id,public_id,nonce,expires_at,revoked_at,revoked_reason) VALUES(?,?,?,?,?,?,?)', [$o['post'], $o['tenant'], $o['public'], $o['nonce'], $o['expires'], $o['revoked'], $o['reason']]]];
};
$base = [$post(), ...$slugs, $translation];
$probe = ['views' => ['SELECT view_count FROM blog_posts WHERE id=?', [$id]], 'post_views' => ['SELECT COUNT(*) FROM blog_post_views WHERE post_id=?', [$id]], 'opened' => ['SELECT views FROM blog_post_previews WHERE post_id=?', [$id]], 'analytics' => ["SELECT COUNT(*) FROM web_analytics WHERE page_url LIKE ?", ['%/preview/%']]];

try {
    // === Enlace válido ===
    $l = $link();
    $before = (int) \Screenart\Musedock\Database::connect()->query("SELECT COUNT(*) FROM web_analytics WHERE page_url LIKE '%/preview/%'")->fetchColumn();
    $r = $request("/preview/{$l['token']}", ['sql' => [...$base, $l['sql']], 'probe' => $probe]);
    $check($r['code'] === 200 && str_contains($r['body'], "Body EN $mark") && str_contains($r['body'], "Title EN $mark"), 'válido: idioma base');
    $check(!str_contains($r['body'], "Cuerpo ES $mark"), 'el navegador en español no cambia el idioma de la ruta');
    $check($location($r) === '', 'sin redirección por idioma del navegador');
    $check(str_contains($r['body'], 'Private preview. This article has not been published yet.'), 'franja en inglés');
    $check(stripos($r['body'], 'rel="canonical"') === false && !preg_match('/<link[^>]+hreflang/i', $r['body']) && !str_contains($r['body'], 'application/ld+json') && !str_contains($r['body'], 'og:url'), 'sin canonical, hreflang, og:url ni JSON-LD');
    $check(preg_match_all('/<meta[^>]+name="robots"[^>]*>/i', $r['body'], $m) === 1 && str_contains($m[0][0], 'noindex,nofollow,noarchive'), 'un solo meta robots, noindex');
    $check(preg_match('/^Cache-Control: private, no-store\s*$/mi', $r['head']) === 1, 'Cache-Control private, no-store');
    $check(preg_match('/^X-Robots-Tag: noindex, nofollow, noarchive\s*$/mi', $r['head']) === 1, 'X-Robots-Tag');
    $check(preg_match_all('/^Referrer-Policy:\s*(.+?)\s*$/mi', $r['head'], $m) === 1 && $m[1][0] === 'strict-origin', 'Referrer-Policy strict-origin');
    $check(!str_contains($r['body'], 'js/analytics.js'), 'sin analítica de cliente');
    $check(!str_contains($r['body'], '01/01/1970') && str_contains($r['body'], date('d/m/Y')), 'un borrador sin fecha enseña la de hoy');
    $check(substr_count($r['body'], '<meta name="referrer" content="strict-origin">') === 1, 'meta referrer strict-origin (el servidor web reescribe la cabecera)');
    $check(!str_contains($r['body'], 'id="comments"') && !str_contains($r['body'], 'post-nav-link post-nav'), 'sin comentarios ni anterior/siguiente');
    $check(!preg_match('#href="[^"]*' . preg_quote("$mark-e", '#') . '#', $r['body']), 'ningún enlace a la dirección pública del borrador');
    $check(str_contains($r['body'], "href=\"/preview/{$l['token']}/es\""), 'el selector enlaza la vista previa en español');
    $check(!str_contains($r['body'], 'example.org/original'), 'no enseña el canonical externo');
    $check((int) ($r['after']['views'] ?? -1) === 7 && (int) ($r['after']['post_views'] ?? -1) === 0, 'no suma visitas');
    $check((int) ($r['after']['opened'] ?? -1) === 1, 'anota la apertura');
    $check((int) ($r['after']['analytics'] ?? -1) === $before, 'no pasa por la analítica del servidor');
    $check(!str_contains($r['body'], 'Cached by MuseDock') && !\Screenart\Musedock\Cache\HtmlCache::shouldCache("/preview/{$l['token']}"), 'fuera de la caché HTML');

    $r = $request("/preview/{$l['token']}/es", ['sql' => [...$base, $l['sql']]], null, null, ['Cookie: lang=en']);
    $check($r['code'] === 200 && str_contains($r['body'], "Cuerpo ES $mark") && !str_contains($r['body'], "Body EN $mark") && str_contains($r['body'], 'Vista previa privada. Este artículo todavía no está publicado.'), 'válido: traducción al español, aunque la cookie diga inglés');
    $check(str_contains($r['body'], "href=\"/preview/{$l['token']}\""), 'desde el español se vuelve a la vista previa en inglés');
    $r = $request("/preview/{$l['token']}?lang=es", ['sql' => [...$base, $l['sql']]]);
    $check($r['code'] === 302 && $location($r) === "/preview/{$l['token']}/es", '?lang=es lleva a la vista previa en español');
    $check($request("/preview/{$l['token']}/fr", ['sql' => [...$base, $l['sql']]])['code'] === 404, 'idioma que no existe: 404');
    $r = $request("/preview/{$l['token']}", ['sql' => [...$base, $l['sql']], 'probe' => $probe], null, null, ['User-Agent: WhatsApp/2.23']);
    $check($r['code'] === 200 && (int) ($r['after']['opened'] ?? -1) === 0, 'la previsualización de un robot no cuenta como apertura');
    $pending = $link();
    $check($request("/preview/{$pending['token']}", ['sql' => [$post(['status' => 'pending']), ...$slugs, $translation, $pending['sql']]])['code'] === 200, 'pendiente de revisión: se ve');
    $check($request("/$prefix/$mark-en", ['sql' => $base], null, null, ['Accept-Language: en'])['code'] === 404, 'la dirección pública del borrador sigue en 404');
    $check($request("/es/$prefix/$mark-es", ['sql' => $base])['code'] === 404, 'la dirección pública de la traducción no enseña el borrador');

    // === Enlaces que no valen: el mismo 404 ===
    $bad = ['manipulado' => [$base, $l['sql'], substr($l['token'], 0, 95) . ($l['token'][95] === 'a' ? 'b' : 'a')], 'identificador inexistente' => [$base, $l['sql'], bin2hex(random_bytes(48))], 'formato incorrecto' => [$base, $l['sql'], 'abc']];
    $x = $link(['expires' => time() - 5]); $bad['caducado'] = [$base, $x['sql'], $x['token']];
    $x = $link(['revoked' => '2026-01-01 00:00:00', 'reason' => 'manual']); $bad['desactivado'] = [$base, $x['sql'], $x['token']];
    $x = $link(); $bad['papelera'] = [[$post(['status' => 'trash']), ...$slugs, $translation], $x['sql'], $x['token']];
    $x = $link(); $bad['borrado'] = [[$post(['deleted' => '2026-01-01 00:00:00']), ...$slugs, $translation], $x['sql'], $x['token']];
    $x = $link(['tenant' => 21]); $bad['enlace de otro sitio'] = [$base, $x['sql'], $x['token']];
    $x = $link(['revoked' => '2026-01-01 00:00:00', 'reason' => 'trash']); $bad['restaurado de la papelera'] = [$base, $x['sql'], $x['token']];
    $x = $link(['revoked' => '2026-01-01 00:00:00', 'reason' => 'published']); $bad['publicado y devuelto a borrador'] = [$base, $x['sql'], $x['token']];
    $bodies = [];
    $strip = fn (string $b): string => (string) preg_replace('/[a-f0-9]{32,}|abc|\d{6,}/', '', $b);
    foreach ($bad as $name => [$sql, $linkSql, $token]) {
        $r = $request("/preview/$token", ['sql' => [...$sql, $linkSql], 'probe' => $probe]);
        $check($r['code'] === 404 && !str_contains($r['body'], $mark) && str_contains($r['head'], 'no-store') && str_contains($r['head'], 'noindex') && !str_contains($r['body'], 'js/analytics.js'), "404: $name");
        $bodies[] = strlen($strip($r['body']));
    }
    $check(count(array_unique($bodies)) === 1, 'el 404 no distingue el motivo');
    $r = $request("/preview/{$l['token']}", ['sql' => [...$base, $l['sql']]], $otherHost);
    $check($r['code'] === 404 && !str_contains($r['body'], $mark), '404 en el dominio de otro sitio');
    // Renovado: vale el nuevo y falla el viejo
    $new = $link();
    $check($request("/preview/{$new['token']}", ['sql' => [...$base, $new['sql']]])['code'] === 200 && $request("/preview/{$l['token']}", ['sql' => [...$base, $new['sql']]])['code'] === 404, 'renovado: el viejo falla y el nuevo vale');

    // === Publicado ===
    $pub = [$post(['status' => 'published', 'published' => '2026-01-01 00:00:00']), ...$slugs, $translation];
    $x = $link(['revoked' => '2026-01-01 00:00:00', 'reason' => 'published']);
    $r = $request("/preview/{$x['token']}", ['sql' => [...$pub, $x['sql']]]);
    $check($r['code'] === 302 && $location($r) === "/$prefix/$mark-en", 'publicado: 302 a su dirección pública');
    $r = $request("/preview/{$x['token']}/es", ['sql' => [...$pub, $x['sql']]]);
    $check($r['code'] === 302 && $location($r) === "/es/$prefix/$mark-es", 'publicado: 302 a la traducción');
    $x = $link(['revoked' => '2026-01-01 00:00:00', 'reason' => 'manual']);
    $check($request("/preview/{$x['token']}", ['sql' => [...$pub, $x['sql']]])['code'] === 404, 'publicado con enlace desactivado a mano: 404');
    $r = $request("/$prefix/$mark-en", ['sql' => $pub], null, null, ['Cookie: lang=en', 'Accept-Language: en']);
    $check($r['code'] === 200 && str_contains($r['body'], 'application/ld+json') && str_contains($r['body'], '"@type":"Article"') && str_contains($r['body'], 'rel="canonical"') && !str_contains($r['body'], 'md-preview-notice') && str_contains($r['body'], 'id="comments"') === str_contains($request("/$prefix/$mark-en", ['sql' => $pub], null, null, ['Cookie: lang=en'])['body'], 'id="comments"'), 'la página pública sigue con JSON-LD y canonical');

    // === Sin APP_KEY ===
    $r = $request("/preview/{$l['token']}", ['sql' => [...$base, $l['sql']], 'env' => ['APP_KEY' => '']]);
    $check($r['code'] === 404, 'sin APP_KEY: desactivado');

    // === Panel ===
    $admin = 2000000001; $csrf = bin2hex(random_bytes(16));
    $adminSql = fn (int $root, int $t) => ["INSERT INTO admins(id,tenant_id,name,email,password,is_root_admin,created_at) VALUES(?,?,'Prueba','prueba-preview@example.invalid','x',?,CURRENT_TIMESTAMP)", [$admin, $t, $root]];
    $session = fn (int $t) => ['admin' => ['id' => $admin, 'tenant_id' => $t, 'name' => 'Prueba', 'email' => 'prueba-preview@example.invalid', 'role' => 'admin', 'auth_version' => 0], 'tenant_id' => $t, '_csrf_token' => $csrf, 'created' => time(), 'last_active' => time()];
    $panelProbe = ['row' => ['SELECT COUNT(*) FROM blog_post_previews WHERE post_id=? AND revoked_at IS NULL', [$id]], 'public' => ['SELECT public_id FROM blog_post_previews WHERE post_id=?', [$id]], 'reason' => ['SELECT revoked_reason FROM blog_post_previews WHERE post_id=?', [$id]], 'audit' => ["SELECT string_agg(action || ' ' || COALESCE(data::text,''), '; ') FROM audit_logs WHERE resource_type='blog_post' AND resource_id=?", [$id]]];
    $ok = ['sql' => [...$base, $adminSql(1, $tenant)], 'session' => $session($tenant), 'probe' => $panelProbe];
    $url = "/admin/blog/posts/$id/preview-link";
    $form = ['_token' => $csrf, '_csrf' => $csrf, 'preview_action' => 'create', 'days' => 15];
    $json = ['Accept: application/json', 'X-Requested-With: XMLHttpRequest', 'Cookie: PHPSESSID=pruebapreviewpruebapreviewpruebapreviewprueba1234'];
    $r = $request($url, $ok, null, $form, $json); $data = json_decode($r['body'], true);
    $check($r['code'] === 200 && ($data['success'] ?? false) && preg_match("#https://$host/preview/([a-f0-9]{96})\"#", $data['html'], $m) === 1 && str_contains($data['html'], "$m[1]/es\""), 'panel: crear devuelve un enlace por idioma');
    $check((int) ($r['after']['row'] ?? 0) === 1, 'panel: el enlace queda activo');
    $check(str_contains((string) ($r['after']['audit'] ?? ''), 'blog_post.preview_created') && !str_contains((string) $r['after']['audit'], (string) $r['after']['public']), 'panel: auditoría sin token');
    if (empty($data['success'])) { echo '     ' . $r['code'] . ' ' . substr($r['body'], 0, 300) . "\n"; }
    $x = $link();
    $r = $request($url, ['sql' => [...$ok['sql'], $x['sql']]] + $ok, null, ['preview_action' => 'renew', 'days' => 7] + $form, $json);
    $check(($r['after']['public'] ?? '') !== '' && $r['after']['public'] !== substr($x['token'], 0, 32) && str_contains((string) $r['after']['audit'], 'preview_renewed'), 'panel: renovar cambia el enlace');
    $r = $request($url, ['sql' => [...$ok['sql'], $x['sql']]] + $ok, null, ['preview_action' => 'revoke'] + $form, $json);
    $check((int) ($r['after']['row'] ?? -1) === 0 && ($r['after']['reason'] ?? '') === 'manual' && str_contains((string) $r['after']['audit'], 'preview_revoked'), 'panel: desactivar');
    $r = $request($url, $ok, null, ['days' => 365] + $form, $json);
    $check($r['code'] === 422 && (int) $r['after']['row'] === 0, 'panel: caducidad no permitida');
    $r = $request($url, $ok, null, ['_token' => 'x', '_csrf' => 'x'] + $form, $json);
    $check($r['code'] !== 200 && (int) $r['after']['row'] === 0, 'panel: sin CSRF no hace nada');
    $r = $request($url, ['session' => ['_csrf_token' => $csrf]] + $ok, null, $form, $json);
    $check($r['code'] !== 200 && (int) $r['after']['row'] === 0, 'panel: sin sesión no hace nada');
    $r = $request($url, ['sql' => [...$base, $adminSql(0, $tenant)]] + $ok, null, $form, $json);
    $check($r['code'] !== 200 && (int) $r['after']['row'] === 0, 'panel: cuenta sin permisos no hace nada');
    $foreign = [$post(['tenant' => 21]), $adminSql(1, $tenant)];
    $r = $request($url, ['sql' => $foreign] + $ok, null, $form, $json);
    $check($r['code'] === 404 && (int) $r['after']['row'] === 0, 'panel: artículo de otro sitio');
    $r = $request($url, ['sql' => [$post(['status' => 'published', 'published' => '2026-01-01 00:00:00']), ...$slugs, $translation, $adminSql(1, $tenant)]] + $ok, null, $form, $json);
    $check($r['code'] === 422 && (int) $r['after']['row'] === 0, 'panel: publicado, no se crea');
    $r = $request("/admin/blog/posts/$id/edit", ['sql' => [...$ok['sql'], $x['sql']]] + $ok, null, null, $json);
    $check($r['code'] === 200 && str_contains($r['body'], 'id="preview-link-card"') && str_contains($r['body'], $x['token']) && !preg_match('/blog\.preview_[a-z_]+/', $r['body']), 'panel: la tarjeta sale en la edición, con sus textos');
    if (!str_contains($r['body'], 'id="preview-link-card"') || preg_match('/blog\.preview_[a-z_]+/', $r['body'])) { echo '     ' . $r['code'] . ' ' . $location($r) . ' tarjeta=' . (int) str_contains($r['body'], 'preview-link-card') . ' token=' . (int) str_contains($r['body'], $x['token']) . ' ' . (preg_match('/blog\.preview_[a-z_]+/', $r['body'], $mm) ? $mm[0] : '') . ' ' . substr(strip_tags($r['body']), 0, 300) . "\n"; }
    $r = $request("/admin/blog/posts/$id/edit", ['sql' => [$post(['status' => 'published', 'published' => '2026-01-01 00:00:00']), ...$slugs, $translation, $adminSql(1, $tenant)]] + $ok, null, null, $json);
    $check($r['code'] === 200 && !str_contains($r['body'], 'id="preview-link-card"'), 'panel: la tarjeta no sale en publicados');
    // Superadmin (dominio principal) sobre un artículo de un tenant
    $superSql = ["INSERT INTO super_admins(id,name,email,password,role,is_root) VALUES(?,'Prueba','prueba-super@example.invalid','x','superadmin',(SELECT is_root FROM super_admins ORDER BY id LIMIT 1))", [$admin]];
    $super = ['sql' => [...$base, $superSql], 'session' => ['super_admin' => ['id' => $admin, 'name' => 'Prueba', 'email' => 'prueba-super@example.invalid', 'role' => 'superadmin', 'auth_version' => 0], '_csrf_token' => $csrf, 'created' => time(), 'last_active' => time()], 'probe' => $panelProbe];
    $r = $request("/musedock/blog/posts/$id/preview-link", $super, 'musedock.com', $form, $json); $data = json_decode($r['body'], true);
    $check($r['code'] === 200 && ($data['success'] ?? false) && str_contains($data['html'] ?? '', "https://$host/preview/") && (int) $r['after']['row'] === 1, 'superadmin: crear, con el dominio del tenant');
    if (empty($data['success'])) { echo '     ' . $r['code'] . ' ' . $location($r) . ' ' . substr(strip_tags($r['body']), 0, 300) . "\n"; }
    $r = $request("/musedock/blog/posts/$id/preview-link", $super, 'musedock.com', ['_token' => 'x', '_csrf' => 'x'] + $form, $json);
    $check($r['code'] !== 200 && (int) $r['after']['row'] === 0, 'superadmin: sin CSRF no hace nada');
    $r = $request("/musedock/blog/posts/$id/preview-link", ['session' => ['_csrf_token' => $csrf]] + $super, 'musedock.com', $form, $json);
    $check(!str_contains($r['body'], '/preview/') && (int) $r['after']['row'] === 0, 'superadmin: sin sesión no hace nada');
    $r = $request("/musedock/blog/posts/$id/edit", $super, 'musedock.com', null, $json);
    $check($r['code'] === 200 && str_contains($r['body'], 'id="preview-link-card"') && !preg_match('/blog\.preview_[a-z_]+/', $r['body']), 'superadmin: la tarjeta sale en la edición, con sus textos');
    // Tema propio (tenant 68) y sitio principal
    $own = \Screenart\Musedock\Database::connect()->query('SELECT domain FROM tenants WHERE id=68')->fetchColumn();
    foreach ([[68, $own], [null, 'musedock.com']] as [$site, $siteHost]) {
        if (!$siteHost) { continue; }
        $p = $post(); $p[1][1] = $site;
        $x = $link(['tenant' => $site]);
        $r = $request("/preview/{$x['token']}", ['sql' => [$p, $x['sql']]], $siteHost);
        $check($r['code'] === 200 && str_contains($r['body'], "Body EN $mark") && str_contains($r['body'], 'md-preview-notice') && stripos($r['body'], 'rel="canonical"') === false && !str_contains($r['body'], 'application/ld+json') && preg_match_all('/<meta[^>]+name="robots"[^>]*>/i', $r['body']) === 1 && !str_contains($r['body'], 'js/analytics.js') && !str_contains($r['body'], '01/01/1970'), "tema de $siteHost");
        if ($r['code'] !== 200) { echo '     ' . $r['code'] . ' ' . $location($r) . "\n"; }
    }
    // Cambios de estado sobre el modelo (sin pasar por el panel: enviaría avisos y purgaría la caché del sitio)
    $db = \Screenart\Musedock\Database::connect();
    preg_match('/CREATE TEMP TABLE[^\']+/', (string) file_get_contents(__DIR__ . '/preview/router.php'), $mm);
    $db->exec($mm[0]);
    $db->beginTransaction();
    try {
        foreach ($base as [$sql, $params]) { $db->prepare($sql)->execute($params); }
        $service = \Screenart\Musedock\Services\BlogPreview::class;
        $row = $service::issue($id, 15, null, 'admin');
        $token = $service::token($row);
        $check($service::isActive($row) && ($service::resolve($token, $tenant)['published'] ?? null) === false, 'modelo: creado y resuelto');
        $check($service::resolve($token, 21) === null && $service::resolve($token, null) === null, 'modelo: no vale en otro sitio');
        $model = \Blog\Models\BlogPost::find($id);
        $model->status = 'pending'; $model->save();
        $check($service::isActive($service::find($id)), 'modelo: pasar a pendiente conserva el enlace');
        $model->status = 'published'; $model->save();
        $check($service::find($id)['revoked_reason'] === 'published' && ($service::resolve($token, $tenant)['published'] ?? null) === true, 'modelo: publicar desactiva y redirige');
        $model->status = 'draft'; $model->save();
        $check($service::resolve($token, $tenant) === null, 'modelo: volver a borrador no revive el enlace');
        $row = $service::issue($id, 7, null, 'admin');
        $check($service::token($row) !== $token && $service::resolve($token, $tenant) === null && $service::resolve($service::token($row), $tenant) !== null, 'modelo: renovar');
        $service::statusChanged($id, 'trash');
        $check($service::resolve($service::token($row), $tenant) === null && $service::find($id)['revoked_reason'] === 'trash', 'modelo: papelera desactiva');
        $thrown = 0;
        foreach ([1, 365, 0] as $days) { try { $service::issue($id, $days, null, null); } catch (\InvalidArgumentException $e) { $thrown++; } }
        $check($thrown === 3, 'modelo: caducidades no permitidas');
    } finally { $db->rollBack(); $db->exec('DROP TABLE IF EXISTS pg_temp.blog_post_previews'); }
    foreach (['modules/blog/controllers/Tenant/BlogPostController.php' => 2, 'modules/blog/controllers/Superadmin/BlogPostController.php' => 2, 'core/Controllers/Api/V1/PostController.php' => 1, 'core/Services/Mcp/Direct/Editor.php' => 1, 'core/Services/Panel/PostReview.php' => 1] as $file => $times) {
        $check(substr_count((string) file_get_contents(dirname(__DIR__, 2) . '/' . $file), 'BlogPreview::statusChanged') === $times, "gancho de estado en $file");
    }

    // === Fuga: artículo publicado privado o con contraseña ===
    foreach (['private', 'password'] as $visibility) {
        $hidden = [$post(['status' => 'published', 'visibility' => $visibility, 'published' => '2026-11-25 00:00:01']), ...$slugs, $translation];
        foreach (['/' => 'portada', '/en/' => 'portada en inglés', '/es/' => 'portada en español', "/search?q=$mark" => 'buscador', "/stories?page=1" => 'listado', '/category' => 'categorías', '/tag' => 'etiquetas'] as $path => $name) {
            $r = $request($path . (str_contains($path, '?') ? '&' : '?') . 'prueba=1', ['sql' => $hidden]);
            $body = str_replace(["q=$mark", "value=\"$mark\"", "$mark&"], '', $r['body']);
            $leak = str_contains($body, "Title EN $mark") || str_contains($body, "Título ES $mark") || str_contains($body, "$mark-en") || str_contains($body, "Excerpt $mark") || str_contains($body, "Extracto $mark");
            $check(!$leak && $r['code'] < 500, "$visibility: no sale en $name ({$r['code']})");
        }
        $r = $request("/$prefix/$mark-en", ['sql' => $hidden], null, null, ['Cookie: lang=en']);
        $check(in_array($r['code'], [401, 404], true) && !str_contains($r['body'], "Body EN $mark"), "$visibility: su página sigue protegida ({$r['code']})");
        // Página de otro artículo: ticker, barra lateral y relacionados
        $other = \Screenart\Musedock\Database::connect()->query("SELECT slug FROM blog_posts WHERE tenant_id=$tenant AND status='published' AND base_locale='en' AND COALESCE(post_type,'post')='post' ORDER BY id DESC LIMIT 1")->fetchColumn();
        if ($other) {
            $r = $request("/$prefix/$other?prueba=1", ['sql' => $hidden], null, null, ['Cookie: lang=en', 'Accept-Language: en']);
            $check($r['code'] === 200 && !str_contains($r['body'], $mark), "$visibility: no sale en ticker, relacionados ni anterior/siguiente");
        }
    }
    // Control: el mismo artículo público sí sale (la prueba detecta de verdad)
    $public = [$post(['status' => 'published', 'published' => '2026-11-25 00:00:01']), ...$slugs, $translation];
    $r = $request('/?prueba=1', ['sql' => $public], null, null, ['Cookie: lang=en', 'Accept-Language: en']);
    $check(str_contains($r['body'], $mark), 'control: el mismo artículo público sí sale en portada');
    $r = $request("/search?q=$mark&prueba=1", ['sql' => $public], null, null, ['Cookie: lang=en', 'Accept-Language: en']);
    $check(str_contains($r['body'], "$mark-en"), 'control: y en el buscador');

    // === Consultas de temas, widgets, sitemap, feed y API comprobadas en la base de datos ===
    $source = fn (string $f): string => (string) file_get_contents(dirname(__DIR__, 2) . '/' . $f);
    foreach (['core/Controllers/Frontend/HomeController.php', 'core/Controllers/Frontend/SearchController.php', 'themes/default/views/blog/layouts/_blog-header-ticker.blade.php', 'themes/default/views/blog/layouts/_blog-sidebar-extras.blade.php', 'themes/default/views/blog/categories.blade.php', 'themes/default/views/blog/single-docs.blade.php', 'themes/musedock/views/blog/single-docs.blade.php', 'core/Widgets/Types/BlogCategoriesWidget.php', 'core/Widgets/Types/BlogTagsWidget.php', 'core/Cache/HtmlCache.php', 'modules/blog/controllers/Frontend/SitemapController.php', 'modules/blog/controllers/Frontend/FeedController.php', 'themes/default/views/layouts/app.blade.php'] as $file) {
        $missing = 0;
        preg_match_all('/(?:FROM|JOIN)\s+blog_posts\b.{0,700}?status\s*=\s*\'published\'.{0,200}/s', $source($file), $mm);
        foreach ($mm[0] as $query) { if (!str_contains($query, 'visibility') && !str_contains($query, 'WHERE id = ?')) { $missing++; } } // por id: protegida con BlogAccess::guard
        $check($mm[0] !== [] && $missing === 0, "filtro de visibilidad en $file (" . count($mm[0]) . ')');
    }
} finally {
    proc_terminate($proc);
    proc_close($proc);
    if ($failed) { echo "--- registro: $log\n"; } else { @unlink($log); }
    @unlink($stateFile); @unlink($stateFile . '.after');
}
echo "\n$passed correctas, $failed fallidas. Nada se ha guardado en la base de datos.\n";
exit($failed ? 1 : 0);
