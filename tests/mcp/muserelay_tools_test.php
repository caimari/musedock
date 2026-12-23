<?php
/**
 * Herramientas MCP pedidas por MuseRelay (23-12-2026): enlace de revisión sin caducidad, historia de portada
 * (set_featured_story), aprobar una propuesta social existente (approve_social_post), colaboradores rechazados
 * como dato (collaborators_rejected) e idempotency_key en las tres.
 * Transacción que se deshace y sin llamadas a Meta. Uso: php tests/mcp/muserelay_tools_test.php
 */
$__boot = null;
foreach ([getenv('SOCIAL_BOOT') ?: null, dirname(__DIR__, 2) . '/modules/instagram-gallery/commands/boot.php', dirname(__DIR__, 3) . '/private-modules/instagram-gallery/commands/boot.php'] as $__c) {
    if ($__c !== null && is_file($__c)) { $__boot = $__c; break; }
}
if ($__boot === null) { fwrite(STDERR, "No encuentro commands/boot.php de instagram-gallery (SOCIAL_BOOT=ruta lo fuerza).\n"); exit(1); }
require $__boot;

use Modules\InstagramGallery\Models\InstagramConnection;
use Modules\InstagramGallery\Services\SocialQueue;
use Screenart\Musedock\Services\BlogHeroService;
use Screenart\Musedock\Services\BlogPreview;
use Screenart\Musedock\Services\Mcp\Direct\{Authorization, Content, Policy, ReviewLinks, SocialActions, Store, Tools};

$ok = 0; $bad = 0;
$check = function (bool $c, string $n) use (&$ok, &$bad) { $c ? $ok++ : $bad++; echo ($c ? 'OK   ' : 'FAIL ') . "$n\n"; };
$denied = function (callable $f): ?string { try { $f(); return null; } catch (\Throwable $e) { return $e->getMessage(); } };

$row = $pdo->query("SELECT p.id, p.tenant_id, (SELECT a.id FROM admins a WHERE a.tenant_id = p.tenant_id AND a.is_root_admin = 1 ORDER BY a.id LIMIT 1) AS admin FROM blog_posts p
    INNER JOIN tenant_modules tm ON tm.tenant_id = p.tenant_id AND tm.enabled = 1 INNER JOIN modules m ON m.id = tm.module_id AND m.slug = 'instagram-gallery'
    WHERE p.status = 'published' AND p.visibility = 'public' AND p.deleted_at IS NULL AND p.featured_image LIKE '/media/p/%' AND EXISTS (SELECT 1 FROM admins a WHERE a.tenant_id = p.tenant_id AND a.is_root_admin = 1) ORDER BY p.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$post = (int) $row['id']; $tenant = (int) $row['tenant_id']; $admin = (int) $row['admin'];
$second = (int) $pdo->query("SELECT id FROM blog_posts WHERE tenant_id = {$tenant} AND status = 'published' AND deleted_at IS NULL AND id <> {$post} ORDER BY id LIMIT 1")->fetchColumn();
$draft = (int) $pdo->query("SELECT id FROM blog_posts WHERE tenant_id = {$tenant} AND status = 'published' AND deleted_at IS NULL AND id NOT IN ({$post}, {$second}) ORDER BY id LIMIT 1")->fetchColumn();
$other = (int) $pdo->query("SELECT id FROM blog_posts WHERE tenant_id <> {$tenant} AND tenant_id IS NOT NULL AND status = 'published' AND deleted_at IS NULL LIMIT 1")->fetchColumn();
$res = "tenant:{$tenant}";
$store = new Store(new PDO('sqlite::memory:'));
$content = new Content($pdo);
$oauth = new Authorization($store);
$tools = new Tools($store, $content);
$connect = function (array $scopes, array $extra = [], array $resource = []) use ($store, $oauth, $res, $admin): array {
    $store->putResource(['id' => $res, 'url' => 'https://x.example/mcp', 'name' => 'x', 'enabled' => true, 'allow_drafts' => true, 'allow_publishing' => true, 'owned_sites' => [], 'revision' => 1]);
    if ($resource) { $store->putResource($resource + $store->resource($res)); }
    $new = $oauth->createClient($res, 'T', 'https://chatgpt.com/callback', $scopes, [], []);
    $c = $new['client'];
    if ($extra) { $store->putClient($extra + $store->client($c['id'])); $c = $store->client($c['id']); }
    $v = str_repeat('A', 43);
    $p = ['client_id' => $c['id'], 'redirect_uri' => $c['callback'], 'response_type' => 'code', 'code_challenge_method' => 'S256', 'code_challenge' => Policy::challenge($v), 'scope' => implode(' ', $scopes), 'resource' => 'https://x.example/mcp', 'state' => 'sssssssssssssssss'];
    $code = $oauth->consent($oauth->validateRequest($res, $p), $admin);
    $auth = $oauth->authenticateClient($res, 'Basic ' . base64_encode($c['id'] . ':' . $new['secret']));
    $t = $oauth->exchange($auth, ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $c['callback'], 'code_verifier' => $v, 'resource' => $p['resource']]);
    return $oauth->access($res, $t['access_token']);
};
$names = fn (array $auth) => array_column($tools->catalog($auth), 'name');
$schema = function (array $auth, string $tool) use ($tools): array { foreach ($tools->catalog($auth) as $t) if ($t['name'] === $tool) return (array) $t['inputSchema']['properties']; return []; };
// Lo que haría el trabajador de la cola si la solicitud se aprobó sola.
$settle = function (array $r) use ($tools, $res, $admin) { if (($r['status'] ?? '') === 'queued') $tools->decide($res, $r['request_id'], $admin, true); return $r; };

$pdo->beginTransaction();
try {
    // ---------------------------------------------------------------- 1. enlace de revisión sin caducidad
    $pdo->exec("UPDATE blog_posts SET status = 'draft' WHERE id = {$draft}");
    $rev = $connect([Policy::READ, Policy::REVIEW], ['auto_approve_review' => true]);
    $props = $schema($rev, 'create_review_link');
    $check(in_array(0, $props['days']['enum'], true) && in_array(30, $props['days']['enum'], true) && isset($props['never'], $props['idempotency_key']), 'create_review_link: days admite 0, never e idempotency_key; se mantienen 7/15/30');
    $plan = $tools->call('create_review_link', $rev, ['post_id' => $draft, 'never' => true]);
    $check($plan['status'] === 'plan' && $plan['plan']['never_expires'] === true && $plan['plan']['days'] === 0, 'never=true: el plan dice que no caduca');
    $settle($tools->call('create_review_link', $rev, ['post_id' => $draft, 'never' => true, 'apply' => true, 'idempotency_key' => 'mr-test-review-1']));
    $link = BlogPreview::find($draft);
    $check($link && BlogPreview::validUntil($link) === ReviewLinks::NEVER_UNTIL, 'creado sin caducidad (hasta 2100)');
    $info = $tools->call('get_review_link', $rev, ['post_id' => $draft]);
    $check($info['status'] === 'active' && str_starts_with($info['expires_at'], '2100-') && !empty($info['urls']), 'get_review_link lo da activo, con URL');
    $dup = $tools->call('create_review_link', $rev, ['post_id' => $draft, 'never' => true, 'apply' => true, 'idempotency_key' => 'mr-test-review-1']);
    $check(!empty($dup['duplicate_request']), 'misma idempotency_key: no crea otro enlace');
    $settle($tools->call('create_review_link', $rev, ['post_id' => $draft, 'days' => 0, 'apply' => true]));
    $check(BlogPreview::validUntil(BlogPreview::find($draft)) === ReviewLinks::NEVER_UNTIL, 'days=0 equivale a never');
    $settle($tools->call('create_review_link', $rev, ['post_id' => $draft, 'days' => 7, 'apply' => true]));
    $v7 = BlogPreview::validUntil(BlogPreview::find($draft));
    $check($v7 > time() + 6 * 86400 && $v7 < time() + 8 * 86400, '7 días sigue funcionando como antes');
    $check($denied(fn () => $tools->call('create_review_link', $rev, ['post_id' => $draft, 'days' => 5])) !== null, 'otros días, rechazados');
    $check($denied(fn () => $tools->call('create_review_link', $rev, ['post_id' => $other, 'never' => true])) !== null, 'no llega a borradores de otro sitio');

    // ---------------------------------------------------------------- 2. historia de portada
    $before = BlogHeroService::selectedId($tenant);
    $edit = $connect([Policy::READ, Policy::EDITOR], ['auto_approve_posts' => true]);
    $check(!in_array('set_featured_story', $names($edit), true), 'set_featured_story: sin permiso de publicar no aparece');
    $pubr = $connect([Policy::READ, Policy::POSTS], ['auto_approve_posts' => true]);
    $check(in_array('set_featured_story', $names($pubr), true) && isset($schema($pubr, 'set_featured_story')['idempotency_key']), 'con permiso de publicar aparece, con idempotency_key');
    if ($before === $post) { BlogHeroService::save($second, $tenant, true); $before = $second; }
    $fp = $tools->call('set_featured_story', $pubr, ['post_id' => $post, 'on' => true]);
    $check($fp['status'] === 'plan' && $fp['plan']['previous_post_id'] === ($before ?: null) && BlogHeroService::selectedId($tenant) === $before, 'apply=false enseña la historia anterior y no cambia nada');
    $req = $tools->call('set_featured_story', $pubr, ['post_id' => $post, 'on' => true, 'apply' => true, 'idempotency_key' => 'mr-test-hero-1']);
    $check($req['status'] === 'pending_approval' && BlogHeroService::selectedId($tenant) === $before, 'nunca se aprueba sola, aunque lo editorial sí');
    $done = $tools->decide($res, $req['request_id'], $admin, true);
    $check(BlogHeroService::selectedId($tenant) === $post && array_key_exists('previous_post_id', $done) && $done['previous_post_id'] === ($before ?: null), 'aprobada: el artículo es la historia de portada y devuelve la anterior' . (BlogHeroService::selectedId($tenant) === $post && array_key_exists('previous_post_id', $done) && $done['previous_post_id'] === ($before ?: null) ? '' : ' → ' . json_encode($done)));
    $check($denied(fn () => $tools->call('set_featured_story', $pubr, ['post_id' => $post, 'on' => true])) !== null, 'si ya lo es, avisa en vez de repetir');
    $check($denied(fn () => $tools->call('set_featured_story', $pubr, ['post_id' => $draft, 'on' => true])) !== null, 'un borrador no puede ser historia de portada');
    $check($denied(fn () => $tools->call('set_featured_story', $pubr, ['post_id' => $other, 'on' => true])) !== null, 'no llega a otro sitio');
    $check($denied(fn () => $tools->call('set_featured_story', $pubr, ['post_id' => $second, 'on' => false])) !== null, 'quitar uno que no es el actual: avisa');
    $off = $tools->call('set_featured_story', $pubr, ['post_id' => $post, 'on' => false, 'apply' => true]);
    $tools->decide($res, $off['request_id'], $admin, true);
    $check(BlogHeroService::selectedId($tenant) === 0, 'on=false la quita');
    $noPub = $connect([Policy::READ, Policy::POSTS], [], ['allow_publishing' => false]);
    $check(!in_array('set_featured_story', $names($noPub), true), 'si la conexión no permite publicar, desaparece');

    // ---------------------------------------------------------------- 3. aprobar una propuesta existente
    $pdo->exec('DELETE FROM social_posts');
    $pdo->exec('DELETE FROM social_account_sites');
    $c = InstagramConnection::create(['tenant_id' => null, 'app_id' => '1234567', 'app_secret' => 'x', 'instagram_user_id' => 'T', 'username' => 'prueba', 'access_token' => 'x', 'token_expires_at' => date('Y-m-d H:i:s', time() + 5e6), 'is_active' => 1]);
    $c->update(['facebook_page_id' => '1', 'facebook_page_name' => 'P', 'facebook_page_token' => 'x', 'facebook_enabled' => 1]);
    $pdo->prepare('INSERT INTO social_account_sites (connection_id, tenant_id) VALUES (?, ?)')->execute([$c->id, $tenant]);
    $queue = SocialQueue::make($pdo);
    $prop = $queue->propose($queue->composer()->post($post), $c, 'facebook', ['caption' => 'Texto de la propuesta'], ['id' => null, 'type' => 'system', 'source' => 'auto']);
    $when = gmdate('Y-m-d\\TH:i:00+00:00', time() + 7 * 86400);
    $soc = $connect([Policy::READ, Policy::SOCIAL]);
    $check(!in_array('approve_social_post', $names($soc), true), 'approve_social_post: sin permiso de publicar en redes no aparece');
    $sp = $connect([Policy::READ, Policy::SOCIAL, Policy::SOCIAL_PUBLISH], ['auto_approve_posts' => true]);
    $check(in_array('approve_social_post', $names($sp), true) && isset($schema($sp, 'approve_social_post')['idempotency_key']), 'con permiso aparece, con idempotency_key');
    $ap = $tools->call('approve_social_post', $sp, ['social_post_id' => (int) $prop['id'], 'publish_at' => $when]);
    $check($ap['status'] === 'plan' && $ap['plan']['fields']['caption'] === 'Texto de la propuesta' && $queue->find((int) $prop['id'])['status'] === 'proposed', 'apply=false enseña exactamente qué saldría y no cambia nada');
    $areq = $tools->call('approve_social_post', $sp, ['social_post_id' => (int) $prop['id'], 'publish_at' => $when, 'apply' => true, 'idempotency_key' => 'mr-test-social-1']);
    $check($areq['status'] === 'pending_approval' && $queue->find((int) $prop['id'])['status'] === 'proposed', 'nunca se aprueba sola');
    $adup = $tools->call('approve_social_post', $sp, ['social_post_id' => (int) $prop['id'], 'publish_at' => $when, 'apply' => true, 'idempotency_key' => 'mr-test-social-1']);
    $check(!empty($adup['duplicate_request']) && $adup['request_id'] === $areq['request_id'], 'misma clave: la misma solicitud');
    $tools->decide($res, $areq['request_id'], $admin, true);
    $after = $queue->find((int) $prop['id']);
    $check($after['status'] === 'approved' && $after['scheduled_at'] === gmdate('Y-m-d H:i:s', strtotime($when)) && $after['caption'] === 'Texto de la propuesta', 'aprobada: en cola, a su hora (UTC) y con el mismo texto');
    $check($denied(fn () => $tools->call('approve_social_post', $sp, ['social_post_id' => (int) $prop['id']])) !== null, 'ya aprobada: no se aprueba otra vez');
    $check($denied(fn () => $tools->call('approve_social_post', $sp, ['social_post_id' => (int) $prop['id'], 'publish_at' => 'mañana'])) !== null, 'publish_at sin formato ISO: rechazado');
    $pdo->exec("UPDATE social_posts SET status = 'proposed' WHERE id = " . (int) $prop['id']);
    $check($denied(fn () => $tools->call('approve_social_post', $sp, ['social_post_id' => (int) $prop['id'], 'publish_at' => gmdate('Y-m-d\\TH:i:00+00:00', time() + 200 * 86400)])) !== null, 'más de 180 días: rechazado ya en el plan');
    $pdo->exec("UPDATE social_posts SET tenant_id = " . ($tenant + 100000) . " WHERE id = " . (int) $prop['id']);
    $check($denied(fn () => $tools->call('approve_social_post', $sp, ['social_post_id' => (int) $prop['id']])) !== null, 'una publicación de otro sitio no se ve');

    // ---------------------------------------------------------------- 4. colaboradores rechazados como dato
    $check(SocialActions::rejectedCollaborators('Publicado sin estos colaboradores (@belen.x): Invalid user') === [['username' => 'belen.x', 'reason' => 'Invalid user']], 'nota con uno quitado → collaborators_rejected');
    $check(count(SocialActions::rejectedCollaborators('Publicado sin colaboradores (@a, @b): motivo')) === 2 && SocialActions::rejectedCollaborators('Otro error') === [] && SocialActions::rejectedCollaborators(null) === [], 'varios, otro error o sin nota');
    $pdo->exec("UPDATE social_posts SET tenant_id = {$tenant}, status = 'published', last_error = 'Publicado sin estos colaboradores (@ana.cine): The user is not eligible' WHERE id = " . (int) $prop['id']);
    $list = $tools->call('list_social_posts', $sp, ['post_id' => $post]);
    $check(($list[0]['collaborators_rejected'] ?? null) === [['username' => 'ana.cine', 'reason' => 'The user is not eligible']], 'list_social_posts devuelve collaborators_rejected');
    $src = file_get_contents(SocialActions::codeDir() . '/services/SocialQueue.php');
    $check(str_contains($src, "LIKE 'Publicado sin estos colaboradores%'"), 'el publicador conserva la nota también cuando quita solo a algunos');
} catch (\Throwable $e) {
    $bad++;
    echo 'ERROR ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    $pdo->rollBack();
}
echo "$ok correctas, $bad fallidas. Nada se ha guardado.\n";
exit($bad ? 1 : 0);
