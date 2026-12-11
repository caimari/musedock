<?php
/**
 * Social Publisher por MCP: alcance, permisos, plan, aprobación humana y publicación en cola.
 * Transacción que se deshace y sin llamadas a Meta. Uso: php tests/social/social_mcp_test.php
 */
// El módulo puede estar en modules/ (público) o en la carpeta de módulos privados; SOCIAL_BOOT lo fuerza (ensayos).
$__boot = null;
foreach ([getenv('SOCIAL_BOOT') ?: null, dirname(__DIR__, 2) . '/modules/instagram-gallery/commands/boot.php', dirname(__DIR__, 3) . '/private-modules/instagram-gallery/commands/boot.php'] as $__c) {
    if ($__c !== null && is_file($__c)) { $__boot = $__c; break; }
}
if ($__boot === null) { fwrite(STDERR, "No encuentro commands/boot.php de instagram-gallery (SOCIAL_BOOT=ruta lo fuerza).\n"); exit(1); }
require $__boot;

use Modules\InstagramGallery\Models\InstagramConnection;
use Modules\InstagramGallery\Services\SocialQueue;
use Screenart\Musedock\Services\Mcp\Direct\{Authorization, Content, Policy, SocialActions, Store, Tools};

$ok = 0; $bad = 0;
$check = function (bool $c, string $n) use (&$ok, &$bad) { $c ? $ok++ : $bad++; echo ($c ? 'OK   ' : 'FAIL ') . "$n\n"; };
$denied = function (callable $f): ?string { try { $f(); return null; } catch (\Throwable $e) { return $e->getMessage(); } };

$row = $pdo->query("SELECT p.id, p.tenant_id, (SELECT a.id FROM admins a WHERE a.tenant_id = p.tenant_id AND a.is_root_admin = 1 ORDER BY a.id LIMIT 1) AS admin FROM blog_posts p
    INNER JOIN tenant_modules tm ON tm.tenant_id = p.tenant_id AND tm.enabled = 1 INNER JOIN modules m ON m.id = tm.module_id AND m.slug = 'instagram-gallery'
    WHERE p.status = 'published' AND p.visibility = 'public' AND p.deleted_at IS NULL AND p.featured_image LIKE '/media/p/%' AND EXISTS (SELECT 1 FROM admins a WHERE a.tenant_id = p.tenant_id AND a.is_root_admin = 1) ORDER BY p.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$post = (int) $row['id']; $tenant = (int) $row['tenant_id']; $admin = (int) $row['admin'];
$other = (int) $pdo->query("SELECT id FROM blog_posts WHERE tenant_id <> {$tenant} AND tenant_id IS NOT NULL AND status = 'published' LIMIT 1")->fetchColumn();
$draft = (int) $pdo->query("SELECT id FROM blog_posts WHERE tenant_id = {$tenant} AND status = 'published' AND id <> {$post} LIMIT 1")->fetchColumn();
$res = "tenant:{$tenant}";
$store = new Store(new PDO('sqlite::memory:'));
$content = new Content($pdo);
$oauth = new Authorization($store);
$tools = new Tools($store, $content);
$connect = function (array $scopes, array $extra = [], array $resource = []) use ($store, $oauth, $res, $admin): array {
    $store->putResource(['id' => $res, 'url' => 'https://x.example/mcp', 'name' => 'x', 'enabled' => true, 'allow_drafts' => true, 'allow_publishing' => true, 'owned_sites' => [], 'revision' => 1] + [] );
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

$pdo->beginTransaction();
try {
    $pdo->exec('DELETE FROM social_posts');
    $pdo->exec('DELETE FROM social_account_sites');
    $c = InstagramConnection::create(['tenant_id' => null, 'app_id' => '1234567', 'app_secret' => 'x', 'instagram_user_id' => 'T', 'username' => 'prueba', 'access_token' => 'x', 'token_expires_at' => date('Y-m-d H:i:s', time() + 5e6), 'is_active' => 1]);
    $c->update(['facebook_page_id' => '1', 'facebook_page_name' => 'P', 'facebook_page_token' => 'x', 'facebook_enabled' => 1]);

    $check(in_array(Policy::SOCIAL_PUBLISH, Policy::scopes($res), true) && !in_array(Policy::SOCIAL, Policy::scopes('main'), true) && !in_array(Policy::SOCIAL, Policy::scopes("{$res}:plugin:news-aggregator"), true), 'permisos solo en conexiones de un medio o de la red');
    $reader = $connect([Policy::READ]);
    $check(in_array('list_social_accounts', $names($reader), true) && !array_intersect(SocialActions::WRITE, $names($reader)), 'solo lectura: ve, pero no propone ni publica');
    $check($tools->call('list_social_accounts', $reader, []) === [], 'sin cuentas asignadas, lista vacía');
    $pdo->prepare('INSERT INTO social_account_sites (connection_id, tenant_id) VALUES (?, ?)')->execute([$c->id, $tenant]);
    $accounts = $tools->call('list_social_accounts', $reader, []);
    $check(count($accounts) >= 1 && !str_contains(json_encode($accounts), 'token') && !isset($accounts[0]['access_token']), 'lista la cuenta, sin secretos');
    $pv = $tools->call('preview_social_post', $reader, ['post_id' => $post, 'account_id' => $c->id]);
    $check($pv['caption_instagram'] !== '' && $pv['images'] !== [] && $pv['problems'] === [], 'previsualiza textos e imágenes');
    $check($denied(fn () => $tools->call('preview_social_post', $reader, ['post_id' => $other, 'account_id' => $c->id])) !== null, 'no llega a artículos de otro sitio');

    $writer = $connect([Policy::READ, Policy::SOCIAL], ['auto_approve_posts' => true]);
    $check(in_array('propose_social_post', $names($writer), true) && !in_array('publish_social_post', $names($writer), true), 'con permiso de preparar no puede publicar');
    $args = ['post_id' => $post, 'account_id' => $c->id, 'networks' => ['facebook']];
    $plan = $tools->call('propose_social_post', $writer, $args);
    $check($plan['status'] === 'plan' && $plan['plan']['fields']['captions']['facebook'] !== '' && (int) $pdo->query('SELECT COUNT(*) FROM social_posts')->fetchColumn() === 0, 'apply=false enseña el plan y no guarda');

    $pub = $connect([Policy::READ, Policy::SOCIAL, Policy::SOCIAL_PUBLISH], ['auto_approve_posts' => true]);
    $check(in_array('publish_social_post', $names($pub), true), 'con permiso, puede pedir publicar');
    $req = $tools->call('publish_social_post', $pub, $args + ['caption_facebook' => 'Texto exacto', 'apply' => true]);
    $check($req['status'] === 'pending_approval' && (int) $pdo->query('SELECT COUNT(*) FROM social_posts')->fetchColumn() === 0, 'pedir publicar SIEMPRE espera a una persona, aunque el resto se apruebe solo');
    $done = $tools->decide($res, $req['request_id'], $admin, true);
    $s = $pdo->query('SELECT * FROM social_posts')->fetchAll(PDO::FETCH_ASSOC);
    $check(count($s) === 1 && $s[0]['status'] === 'approved' && $s[0]['caption'] === 'Texto exacto' && $s[0]['source'] === 'mcp' && (int) $s[0]['approved_by'] === $admin && $done['social_posts'][0]['status'] === 'approved', 'aprobada por la persona: en cola con el texto exacto');
    $check($denied(fn () => $tools->decide($res, $req['request_id'], $admin, true)) !== null, 'la misma solicitud no se usa dos veces');

    // Colaboradores de Instagram por MCP
    $check(in_array('set_social_collaborators', $names($writer), true) && !in_array('set_social_collaborators', $names($reader), true), 'set_social_collaborators: con permiso de preparar, no en solo lectura');
    $check($denied(fn () => $tools->call('set_social_collaborators', $writer, ['post_id' => $post, 'collaborators' => ['ana']])) !== null, 'sin publicación de Instagram pendiente, avisa en vez de crear nada');
    $ig = $tools->call('propose_social_post', $writer, ['post_id' => $post, 'account_id' => $c->id, 'networks' => ['instagram'], 'collaborators' => ['@Ana.Cine'], 'apply' => true]);
    if (($ig['status'] ?? '') === 'queued') { $tools->decide($res, $ig['request_id'], $admin, true); }   // lo que haría el trabajador de la cola
    $igRow = $pdo->query("SELECT * FROM social_posts WHERE network = 'instagram'")->fetch(PDO::FETCH_ASSOC);
    foreach (json_decode((string) ($igRow['slides'] ?? '[]'), true) ?: [] as $sl) { @unlink(APP_ROOT . '/public' . $sl['path']); }
    $check($igRow && SocialQueue::collaboratorsOf($igRow) === ['ana.cine'] && $igRow['status'] === 'proposed', 'propose_social_post guarda los colaboradores');
    $check($denied(fn () => $tools->call('set_social_collaborators', $writer, ['post_id' => $post, 'collaborators' => ['a', 'b', 'c', 'd']])) !== null, 'más de 3 colaboradores, rechazado');
    $sp = $tools->call('set_social_collaborators', $writer, ['post_id' => $post, 'collaborators' => ['https://www.instagram.com/otro_user/', 'ana.cine']]);
    $check($sp['status'] === 'plan' && $sp['plan']['fields']['social_post_ids'] === [(int) $igRow['id']] && $sp['plan']['fields']['collaborators'] === ['otro_user', 'ana.cine'], 'apply=false enseña a qué publicación afecta');
    $sq = $tools->call('set_social_collaborators', $writer, ['post_id' => $post, 'collaborators' => ['https://www.instagram.com/otro_user/', 'ana.cine'], 'apply' => true]);
    if (($sq['status'] ?? '') === 'queued') { $tools->decide($res, $sq['request_id'], $admin, true); }
    $after = $pdo->query("SELECT * FROM social_posts WHERE id = {$igRow['id']}")->fetch(PDO::FETCH_ASSOC);
    $check(SocialQueue::collaboratorsOf($after) === ['otro_user', 'ana.cine'] && $after['status'] === 'proposed', 'apply=true los cambia sin tocar el estado');
    $pdo->exec("DELETE FROM social_posts WHERE network = 'instagram'");
    $rej = $tools->call('publish_social_post', $pub, ['post_id' => $draft, 'account_id' => $c->id, 'networks' => ['facebook'], 'apply' => true]);
    $tools->decide($res, $rej['request_id'], $admin, false);
    $check((int) $pdo->query('SELECT COUNT(*) FROM social_posts')->fetchColumn() === 1, 'rechazada: no se crea nada');
    $chg = $tools->call('publish_social_post', $pub, ['post_id' => $draft, 'account_id' => $c->id, 'networks' => ['facebook'], 'apply' => true]);
    $pdo->exec("UPDATE blog_posts SET status = 'draft' WHERE id = {$draft}");
    $check($denied(fn () => $tools->decide($res, $chg['request_id'], $admin, true)) !== null, 'si el artículo deja de estar publicado antes de aprobar, no sale');
    $check($denied(fn () => $tools->call('publish_social_post', $pub, ['post_id' => $draft, 'account_id' => $c->id, 'networks' => ['facebook']])) !== null, 'un borrador no se puede pedir');
    $check($denied(fn () => $tools->call('publish_social_post', $pub, ['post_id' => $post, 'account_id' => $c->id, 'networks' => ['instagram'], 'images' => ['https://example.org/a.jpg']])) !== null, 'no acepta imágenes ajenas');
    $check($denied(fn () => $tools->call('publish_social_post', $pub, $args + ['networks' => ['tiktok']])) === null || $denied(fn () => $tools->call('publish_social_post', $pub, ['networks' => ['tiktok-xx']] + $args)) !== null, 'solo Instagram y Facebook');
    $pdo->exec("UPDATE social_posts SET status = 'published'");
    $check($denied(fn () => $tools->call('publish_social_post', $pub, $args)) !== null, 'lo ya publicado no se repite por MCP');
    $pdo->exec("DELETE FROM social_account_sites");
    $check($denied(fn () => $tools->call('preview_social_post', $pub, ['post_id' => $post, 'account_id' => $c->id])) !== null, 'sin la cuenta asignada, denegado');
    $pdo->exec("UPDATE tenant_modules SET enabled = 0 WHERE tenant_id = {$tenant} AND module_id = (SELECT id FROM modules WHERE slug = 'instagram-gallery')");
    $check($tools->call('list_social_accounts', $reader, []) === [] && $denied(fn () => $tools->call('propose_social_post', $writer, $args)) !== null, 'con el módulo apagado en el sitio, no hay redes');
    $pub['resource']['allow_publishing'] = false;
    $check(!in_array('publish_social_post', $names($pub), true), 'si la conexión no permite publicar, la herramienta desaparece');
} catch (\Throwable $e) {
    $bad++;
    echo 'ERROR ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    $pdo->rollBack();
}
echo "$ok correctas, $bad fallidas. Nada se ha guardado.\n";
exit($bad ? 1 : 0);
