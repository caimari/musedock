<?php
/**
 * Social Publisher: cola, cuentas compartidas, textos, imágenes y reintentos, con un Meta simulado.
 * Todo dentro de una transacción que se deshace: no toca datos reales ni llama a Meta.
 * Uso: php tests/social/social_queue_test.php
 */
// El módulo puede estar en modules/ (público) o en la carpeta de módulos privados; SOCIAL_BOOT lo fuerza (ensayos).
$__boot = null;
foreach ([getenv('SOCIAL_BOOT') ?: null, dirname(__DIR__, 2) . '/modules/instagram-gallery/commands/boot.php', dirname(__DIR__, 3) . '/private-modules/instagram-gallery/commands/boot.php'] as $__c) {
    if ($__c !== null && is_file($__c)) { $__boot = $__c; break; }
}
if ($__boot === null) { fwrite(STDERR, "No encuentro commands/boot.php de instagram-gallery (SOCIAL_BOOT=ruta lo fuerza).\n"); exit(1); }
require $__boot;

use Modules\InstagramGallery\Models\InstagramConnection;
use Modules\InstagramGallery\Services\{InstagramApiService, MetaApiException, SocialCard, SocialComposer, SocialQueue, SocialSecret};

final class FakeMeta extends InstagramApiService
{
    public array $calls = [];
    public array $fail = [];
    public array $collab = [];
    public array $urls = [];
    public string $status = 'FINISHED';
    public ?string $statusAfterPublish = null;
    public function __construct() { parent::__construct('1', '2', ''); }
    private function hit(string $m): void { $this->calls[] = $m; if (isset($this->fail[$m])) { throw $this->fail[$m]; } }
    public function createImage(string $ig, string $url, string $token, string $caption = '', bool $item = false, string $alt = '', array $collaborators = []): string { $this->urls[] = $url; $this->hit('image'); if (!$item) { $this->collab = $collaborators; } if (!str_starts_with($url, 'https://') || !str_ends_with($url, '.jpg')) { throw new \RuntimeException('url'); } return 'c' . count($this->calls); }
    public function createCarousel(string $ig, array $children, string $caption, string $token, array $collaborators = []): string { $this->hit('carousel'); $this->collab = $collaborators; return 'CAR'; }
    public function containerStatus(string $id, string $token): string { $this->hit('status'); return $this->statusAfterPublish !== null && in_array('publish', array_slice($this->calls, -2), true) ? $this->statusAfterPublish : $this->status; }
    public function publishContainer(string $ig, string $id, string $token): string { $this->hit('publish'); return '17900'; }
    public function publishingLimit(string $ig, string $token): ?array { return ['used' => 1, 'total' => 50]; }
    public function getMedia(string $id, string $token): array { return ['permalink' => 'https://www.instagram.com/p/abc/']; }
    public function publishToFacebookPage(string $p, string $t, string $m, ?string $l = null, ?string $i = null): array { $this->hit('facebook'); return ['id' => '1_2', 'permalink' => 'https://www.facebook.com/1/posts/2']; }
}

$ok = 0; $bad = 0;
$check = function (bool $c, string $n) use (&$ok, &$bad) { $c ? $ok++ : $bad++; echo ($c ? 'OK   ' : 'FAIL ') . "$n\n"; };
$throws = function (callable $f, string $class = \Throwable::class): bool { try { $f(); return false; } catch (\Throwable $e) { return $e instanceof $class; } };
$made = [];

// Un artículo publicado con imágenes de la biblioteca y traducción, y otro sitio cualquiera
$row = $pdo->query("SELECT p.id, p.tenant_id FROM blog_posts p WHERE p.status = 'published' AND p.visibility = 'public' AND p.deleted_at IS NULL AND p.tenant_id IS NOT NULL
    AND p.featured_image LIKE '/media/p/%' AND p.content LIKE '%<img%' AND EXISTS (SELECT 1 FROM blog_post_translations t WHERE t.post_id = p.id)
    AND NOT EXISTS (SELECT 1 FROM tenant_settings s WHERE s.tenant_id = p.tenant_id AND s.key = 'force_lang' AND s.value <> '') ORDER BY p.id LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$postId = (int) $row['id']; $tenant = (int) $row['tenant_id'];
$other = (int) $pdo->query("SELECT id FROM tenants WHERE status = 'active' AND id <> {$tenant} ORDER BY id LIMIT 1")->fetchColumn();

$pdo->beginTransaction();
try {
    // Los avisos por correo quedan silenciados dentro de la transacción
    \Screenart\Musedock\Services\Notifications\NotificationCenter::saveType('social_publisher', false, []);
    $pdo->exec('DELETE FROM social_posts');
    $pdo->exec('DELETE FROM social_account_sites');
    $c = InstagramConnection::create(['tenant_id' => null, 'app_id' => '123456', 'app_secret' => 'secreto-de-prueba-largo', 'instagram_user_id' => 'TEST', 'username' => 'cuenta_prueba', 'access_token' => 'IGtoken', 'token_expires_at' => date('Y-m-d H:i:s', time() + 50 * 86400), 'is_active' => 1]);
    $c->update(['facebook_page_id' => '1', 'facebook_page_name' => 'Pág', 'facebook_page_token' => 'FBtoken', 'facebook_enabled' => 1, 'min_gap_minutes' => 60]);

    // Cifrado
    $raw = $pdo->query("SELECT app_secret, access_token, facebook_page_token FROM instagram_connections WHERE id = {$c->id}")->fetch(PDO::FETCH_NUM);
    $check(count(array_filter($raw, [SocialSecret::class, 'isEncrypted'])) === 3, 'permisos y claves cifrados en la base de datos');
    $check(InstagramConnection::find($c->id)->access_token === 'IGtoken' && $c->facebook_page_token === 'FBtoken', 'se leen en claro desde el código');
    $check(SocialSecret::decrypt('soc1:' . base64_encode(random_bytes(60))) === '', 'un cifrado alterado no se acepta');

    // Cuentas compartidas
    $check(!$c->usableBy($tenant) && !in_array($c->id, array_column(InstagramConnection::getByTenant($tenant), 'id'), true), 'sin asignar, el sitio ni la ve');
    $pdo->prepare('INSERT INTO social_account_sites (connection_id, tenant_id, auto_propose, auto_since) VALUES (?, ?, 1, ?)')->execute([$c->id, $tenant, gmdate('Y-m-d H:i:s')]);
    $check($c->usableBy($tenant) && in_array($c->id, array_column(InstagramConnection::getActiveByTenant($tenant), 'id'), true), 'asignada, la puede usar');
    $check(!$c->usableBy($other) && !in_array($c->id, array_column(InstagramConnection::getActiveByTenant($other), 'id'), true), 'otro sitio sigue sin verla');

    $meta = new FakeMeta();
    $composer = new SocialComposer($pdo);
    $q = new SocialQueue($pdo, $composer, null, fn () => $meta);
    $post = $composer->post($postId);
    $links = $composer->links($post);
    $locale = array_key_last($links);
    $actor = ['id' => 1, 'type' => 'super_admin', 'source' => 'panel'];

    // Textos
    $cap = $composer->caption($post, 'instagram', $locale, 'miMarca Música');
    $check(str_contains($cap, $composer->text($post, $locale)['title']) && str_contains($cap, '#mimarca') && str_contains($cap, '#musica') && mb_strlen($cap) <= 2200, 'texto de Instagram en el idioma elegido, con hashtags de la cuenta');
    $check(!str_contains($composer->caption($post, 'facebook', $locale), 'https://'), 'en Facebook el enlace va aparte');
    $check($composer->mentions('<a href="https://www.instagram.com/Ana.Cine/">x</a><a href="https://instagram.com/p/123/">y</a><a href="https://instagram.com/propia">z</a>', 'propia') === ['@ana.cine'], 'menciones: solo cuentas enlazadas, ni publicaciones ni la propia');
    $check(SocialComposer::captionProblem('instagram', str_repeat('a', 2201)) !== null && SocialComposer::captionProblem('instagram', str_repeat('#hola ', 31)) !== null && SocialComposer::captionProblem('facebook', ' ') !== null, 'límites de texto');

    // Imágenes
    $check($composer->localFile('https://example.org/media/t/aaaaaaaaaaaaaaaa', $tenant) === null && $composer->localFile('/media/file/../../.env', $tenant) === null && $composer->localFile('/media/file/tenant_' . $tenant . '/../../../../.env', $tenant) === null && $composer->localFile('file:///etc/passwd', $tenant) === null, 'no lee ficheros ni sitios externos');
    $check($throws(fn () => $q->slides($post, $locale, ['https://example.org/x.jpg'], 't', true), InvalidArgumentException::class), 'rechaza imágenes que no son del artículo');

    // Propuesta
    $p = $q->propose($post, $c, 'instagram', ['locale' => $locale], $actor);
    $slides = json_decode($p['slides'], true);
    foreach ($slides as $s) { $made[] = APP_ROOT . '/public' . $s['path']; }
    $size = getimagesize($made[0]);
    $check($p['status'] === 'proposed' && count($slides) >= 2 && $size[0] === 1080 && $size[1] === 1350 && $size['mime'] === 'image/jpeg', 'propuesta con láminas JPEG 1080×1350');
    $check($q->run() === [] && $meta->calls === [], 'sin aprobar no sale nada');
    $again = $q->propose($post, $c, 'instagram', ['locale' => $locale, 'caption' => 'Texto nuevo'], $actor);
    foreach (json_decode($again['slides'], true) as $s) { $made[] = APP_ROOT . '/public' . $s['path']; }
    $check($again['id'] === $p['id'] && $again['caption'] === 'Texto nuevo', 'volver a guardar actualiza la misma propuesta');

    // Colaboradores (publicación «collab» de Instagram)
    $check(SocialComposer::collaborators('@Ana.Cine, https://www.instagram.com/otro_user/ ana.cine @cuenta_prueba', 'cuenta_prueba') === ['ana.cine', 'otro_user'], 'colaboradores: admite @, usuario y enlace; sin repetidos ni la cuenta propia');
    $check($throws(fn () => SocialComposer::collaborators('a b c d'), InvalidArgumentException::class) && $throws(fn () => SocialComposer::collaborators('no valido!'), InvalidArgumentException::class) && $throws(fn () => SocialComposer::collaborators('.punto'), InvalidArgumentException::class), 'colaboradores: máximo 3 y solo usuarios válidos');
    $sc = $q->setCollaborators((int) $p['id'], '@Ana.Cine, otro_user');
    $check($sc['status'] === 'proposed' && SocialQueue::collaboratorsOf($sc) === ['ana.cine', 'otro_user'], 'se ponen en una propuesta sin cambiar su estado');
    $keep = $q->propose($post, $c, 'instagram', ['locale' => $locale, 'caption' => 'Texto nuevo'], $actor);
    foreach (json_decode($keep['slides'], true) as $s) { $made[] = APP_ROOT . '/public' . $s['path']; }
    $check(SocialQueue::collaboratorsOf($keep) === ['ana.cine', 'otro_user'], 'volver a guardar sin indicarlos los conserva');
    $foreign = $pdo->query("SELECT id FROM blog_posts WHERE tenant_id = {$other} AND status = 'published' AND visibility = 'public' AND deleted_at IS NULL LIMIT 1")->fetchColumn();
    $check(!$foreign || $throws(fn () => $q->propose($composer->post((int) $foreign), $c, 'facebook', [], $actor), InvalidArgumentException::class), 'un sitio sin asignar no puede proponer');
    $pdo->exec("UPDATE blog_posts SET status = 'draft' WHERE id = {$postId}");
    $check($throws(fn () => $q->approve((int) $p['id'], 1, 'super_admin'), InvalidArgumentException::class) && $throws(fn () => $q->propose($composer->post($postId), $c, 'facebook', [], $actor), InvalidArgumentException::class), 'un borrador no se puede publicar');
    $pdo->exec("UPDATE blog_posts SET status = 'published' WHERE id = {$postId}");

    // Programar y publicar
    $a = $q->approve((int) $p['id'], 1, 'super_admin', gmdate('c', time() + 7200));
    $check($a['status'] === 'approved' && $q->run() === [], 'programada: no sale antes de su hora');
    $sc2 = $q->setCollaborators((int) $p['id'], ['ana.cine']);
    $check($sc2['status'] === 'approved' && $sc2['scheduled_at'] === $a['scheduled_at'] && SocialQueue::collaboratorsOf($sc2) === ['ana.cine'], 'cambiarlos en una programada no mueve su hora');
    $pdo->exec("UPDATE social_posts SET scheduled_at = now() - interval '1 minute' WHERE id = {$p['id']}");
    $r = $q->run();
    $done = $q->find((int) $p['id']);
    $check($r === [(int) $p['id'] => 'published'] && $done['permalink'] === 'https://www.instagram.com/p/abc/' && count(array_keys($meta->calls, 'publish')) === 1 && in_array('carousel', $meta->calls, true), 'a su hora se publica el carrusel, una vez');
    $check($meta->collab === ['ana.cine'], 'los colaboradores se envían a Instagram al publicar');
    $check($throws(fn () => $q->setCollaborators((int) $p['id'], 'x'), DomainException::class), 'publicada ya no se pueden cambiar');
    $check($q->run() === [] && count(array_keys($meta->calls, 'publish')) === 1, 'no se repite');
    $check((string) $pdo->query("SELECT instagram_permalink FROM blog_posts WHERE id = {$postId}")->fetchColumn() === 'https://www.instagram.com/p/abc/', 'el artículo queda marcado');
    $check($throws(fn () => $q->propose($post, $c, 'instagram', ['locale' => $locale], $actor), DomainException::class), 'no deja publicarlo dos veces sin querer');
    $base = array_key_first($links);
    if ($base !== $locale) {
        $p2 = $q->propose($post, $c, 'instagram', ['locale' => $base], $actor);
        foreach (json_decode($p2['slides'], true) as $s) { $made[] = APP_ROOT . '/public' . $s['path']; }
        $q->approve((int) $p2['id'], 1, 'super_admin');
        $check($q->run() === [], 'otra seguida espera el tiempo mínimo de la cuenta');
        $meta->fail = ['publish' => new MetaApiException('timeout', true)]; $meta->status = 'FINISHED';
        $pdo->exec("UPDATE social_posts SET skip_gap = 1 WHERE id = {$p2['id']}");
        $check($q->run() === [(int) $p2['id'] => 'uncertain'], '«publicar ahora» no espera; sin respuesta de Meta queda sin confirmar');
        $n = count(array_keys($meta->calls, 'publish'));
        $check($q->run() === [] && count(array_keys($meta->calls, 'publish')) === $n, 'lo no confirmado nunca se repite solo');
        $q->resolve((int) $p2['id'], 1, false);
        $check($q->find((int) $p2['id'])['status'] === 'proposed', 'una persona dice que no salió: vuelve a «por aprobar»');
        // Respuesta perdida pero el contenedor dice que se publicó
        $q->approve((int) $p2['id'], 1, 'super_admin', null, true);
        $meta->fail = ['publish' => new MetaApiException('timeout', true)];
        $meta->statusAfterPublish = 'PUBLISHED';
        $check($q->run() === [(int) $p2['id'] => 'published'], 'respuesta perdida pero Meta dice que salió: se da por publicada');
        $meta->fail = []; $meta->statusAfterPublish = null;
    }

    // Facebook
    $f1 = $q->propose($post, $c, 'facebook', ['locale' => $locale], $actor);
    $check($f1['slides'] === null && $f1['link'] === $links[$locale], 'Facebook: texto y enlace del idioma');
    $meta->fail = ['facebook' => new MetaApiException('permiso', false, 400, 190)];
    $q->approve((int) $f1['id'], 1, 'super_admin', null, true);
    $check($q->run() === [(int) $f1['id'] => 'failed'], 'un error definitivo no se reintenta');
    $meta->fail = ['facebook' => new MetaApiException('limite', false, 400, 4)];
    $q->approve((int) $f1['id'], 1, 'super_admin', null, true);
    $check($q->run() === [(int) $f1['id'] => 'retry'] && $q->find((int) $f1['id'])['status'] === 'approved' && $q->run() === [], 'un error temporal se reintenta más tarde');
    $meta->fail = ['facebook' => new MetaApiException('corte', true)];
    $pdo->exec("UPDATE social_posts SET scheduled_at = now() - interval '1 minute' WHERE id = {$f1['id']}");
    $check($q->run() === [(int) $f1['id'] => 'uncertain'], 'Facebook sin respuesta: sin confirmar, no se repite');
    $q->resolve((int) $f1['id'], 1, true);
    $check($q->find((int) $f1['id'])['status'] === 'published', 'una persona confirma que salió');
    $meta->fail = [];
    $check($throws(fn () => $q->cancel((int) $f1['id'], 1), DomainException::class), 'lo publicado no se puede descartar');
    $f2 = $q->propose($post, $c, 'facebook', ['locale' => $locale, 'again' => true], $actor);
    $check($f2['id'] !== $f1['id'] && $f2['status'] === 'proposed', '«Publicar otra vez» crea otra a propósito');

    // Permiso caducado, cuenta retirada y proceso cortado
    $q->approve((int) $f2['id'], 1, 'super_admin', null, true);
    $pdo->exec("DELETE FROM social_account_sites WHERE connection_id = {$c->id}");
    $n = count($meta->calls);
    $check($q->run() === [(int) $f2['id'] => 'failed'] && count($meta->calls) === $n, 'si se retira la cuenta al sitio, lo aprobado no sale');
    $pdo->prepare('INSERT INTO social_account_sites (connection_id, tenant_id, auto_propose, auto_since) VALUES (?, ?, 1, ?)')->execute([$c->id, $tenant, gmdate('Y-m-d H:i:s', time() - 60)]);
    $c->update(['token_expires_at' => date('Y-m-d H:i:s', time() - 60)]);
    $check($q->problem($post, InstagramConnection::find($c->id), 'instagram') !== null && $q->problem($post, InstagramConnection::find($c->id), 'facebook') === null, 'con Instagram caducado, Facebook sigue');
    $c->update(['token_expires_at' => date('Y-m-d H:i:s', time() + 50 * 86400)]);
    $pdo->exec("UPDATE social_posts SET status = 'publishing', claimed_at = now() - interval '30 minutes' WHERE id = {$f2['id']}");
    $q->run();
    $check($q->find((int) $f2['id'])['status'] === 'uncertain', 'un proceso cortado a mitad queda sin confirmar');

    // Meta no puede descargar una lámina: nombre nuevo, reintento y colaboradores intactos
    $pdo->exec('DELETE FROM social_posts');
    $meta->fail = []; $meta->status = 'FINISHED'; $meta->statusAfterPublish = null;
    foreach (['image' => null, 'carousel' => null, 'single' => 1] as $where => $one) {
        $pdo->exec('DELETE FROM social_posts');
        $imgs = $one ? [$composer->images($post, $locale)[0]['url']] : null;
        $m1 = $q->propose($post, $c, 'instagram', ['locale' => $locale, 'collaborators' => ['ana.cine'], 'images' => $imgs, 'cover' => !$one], $actor);
        $old = array_column(json_decode($m1['slides'], true), 'path');
        $q->approve((int) $m1['id'], 1, 'super_admin', null, true);
        $pubs = count(array_keys($meta->calls, 'publish'));
        $meta->fail = [$where === 'carousel' ? 'carousel' : 'image' => new MetaApiException('No se ha podido recuperar https://x.test' . $old[0] . '.', false, 400, 9004)];
        $r1 = $q->run();
        $m2 = $q->find((int) $m1['id']);
        $new = array_column(json_decode($m2['slides'], true), 'path');
        foreach ([...$old, ...$new] as $s) { $made[] = APP_ROOT . '/public' . $s; }
        $check($r1 === [(int) $m1['id'] => 'retry'] && $m2['status'] === 'approved' && $new[0] !== $old[0] && is_file(APP_ROOT . '/public' . $new[0]) && array_slice($new, 1) === array_slice($old, 1), "lámina no descargada ($where): se renombra solo esa y se reintenta");
        $check(SocialQueue::collaboratorsOf($m2) === ['ana.cine'] && count(array_keys($meta->calls, 'publish')) === $pubs, "lámina no descargada ($where): conserva los colaboradores y no publica nada");
        $meta->fail = []; $meta->urls = [];
        $pdo->exec("UPDATE social_posts SET scheduled_at = now() - interval '1 minute' WHERE id = {$m1['id']}");
        $check($q->run() === [(int) $m1['id'] => 'published'] && str_ends_with($meta->urls[0], $new[0]) && count(array_keys($meta->calls, 'publish')) === $pubs + 1, "lámina no descargada ($where): sale una sola vez, con el nombre nuevo");
    }
    $pdo->exec("UPDATE social_posts SET status = 'approved', attempts = 3, scheduled_at = now() - interval '1 minute', remote_container = NULL WHERE id = {$m1['id']}");
    $meta->fail = ['image' => new MetaApiException('sin direccion', false, 400, 9004)];
    $check($q->run() === [(int) $m1['id'] => 'failed'], 'al cuarto intento se da por fallida y avisa');
    foreach (json_decode($q->find((int) $m1['id'])['slides'], true) as $s) { $made[] = APP_ROOT . '/public' . $s['path']; }
    $meta->fail = [];

    // Propuestas automáticas: solo artículos nuevos, una vez, y no salen solas
    $pdo->exec('DELETE FROM social_posts');
    $check($q->autoPropose(5) === 0, 'no propone artículos anteriores a la activación');
    $pdo->exec("UPDATE blog_posts SET published_at = now() WHERE id = {$postId}");
    $check($q->autoPropose(5) === 2, 'artículo nuevo: una propuesta por red');
    foreach ($pdo->query('SELECT slides FROM social_posts WHERE slides IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN) as $j) { foreach (json_decode($j, true) as $s) { $made[] = APP_ROOT . '/public' . $s['path']; } }
    $n = count($meta->calls);
    $check($q->autoPropose(5) === 0 && $q->run() === [] && count($meta->calls) === $n && $q->counts([$tenant])['pending'] === 2, 'no se repiten ni salen sin aprobar');
    $check($q->counts([$other])['pending'] === 0 && $q->all([$other], 'pending') === [], 'otro sitio no ve las propuestas');
    foreach ($q->all([$tenant], 'pending') as $x) { $q->cancel((int) $x['id'], 1); }
    $check($q->autoPropose(5) === 0, 'lo descartado no se vuelve a proponer');
} catch (\Throwable $e) {
    $bad++;
    echo 'ERROR ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
} finally {
    $pdo->rollBack();
    foreach ($made as $f) { @unlink($f); }
}
echo "$ok correctas, $bad fallidas. Nada se ha guardado.\n";
exit($bad ? 1 : 0);
