<?php

namespace Modules\InstagramGallery\Services;

use PDO;

/**
 * Prepara lo que se publica de un artículo: idiomas, dirección pública, textos, hashtags, menciones e imágenes.
 * Funciona para cualquier sitio (panel del superadmin, cron, MCP), sin depender del sitio de la petición actual.
 */
final class SocialComposer
{
    public const IG_CAPTION_MAX = 2200;
    public const IG_HASHTAGS_MAX = 5;
    public const SLIDES_MAX = 10;
    public const COLLABORATORS_MAX = 3;                         // límite de Meta para publicaciones «collab»
    public const NETWORKS = ['instagram', 'facebook'];

    public function __construct(private PDO $db)
    {
    }

    public function post(int $id): ?array
    {
        // Todas las columnas: así llega featured_image_position (encuadre) donde exista, sin romper
        // instalaciones que aún no tienen esa columna
        $q = $this->db->prepare('SELECT * FROM blog_posts WHERE id = ?');
        $q->execute([$id]);

        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Solo artículos publicados, públicos y de un sitio. */
    public static function publishable(array $post): bool
    {
        return $post['status'] === 'published' && ($post['visibility'] ?? 'public') === 'public' && $post['deleted_at'] === null
            && (int) $post['tenant_id'] > 0 && strtotime((string) $post['published_at']) <= time();
    }

    // ------------------------------------------------------------------ sitio

    private function setting(int $tenant, string $key, string $default = ''): string
    {
        $k = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`key`' : 'key';
        $q = $this->db->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND {$k} = ? LIMIT 1");
        $q->execute([$tenant, $key]);
        $v = $q->fetchColumn();

        return $v === false || $v === null ? $default : (string) $v;
    }

    public function siteName(int $tenant): string
    {
        return trim($this->setting($tenant, 'site_name')) ?: $this->host($tenant);
    }

    /** Dominios del sitio: el suyo y sus alias activos. @return string[] */
    private function domains(int $tenant): array
    {
        $q = $this->db->prepare('SELECT domain FROM tenants WHERE id = ?');
        $q->execute([$tenant]);
        $out = array_filter([(string) $q->fetchColumn()]);
        $q = $this->db->prepare("SELECT domain FROM domain_aliases WHERE tenant_id = ? AND status = 'active' ORDER BY id");
        $q->execute([$tenant]);

        return array_values(array_unique(array_merge($out, $q->fetchAll(PDO::FETCH_COLUMN))));
    }

    /** Dominio público: el del sitio o, si es un subdominio de la plataforma, su primer alias propio. */
    public function host(int $tenant): string
    {
        $domains = $this->domains($tenant);
        $parts = explode('.', (string) parse_url((string) \Screenart\Musedock\Env::get('APP_URL', ''), PHP_URL_HOST));
        $label = $parts[max(0, count($parts) - 2)] ?? '';
        foreach ($domains as $domain) {
            if ($label === '' || !preg_match('/\.' . preg_quote($label, '/') . '\.[a-z]+$/', $domain)) {
                return $domain;
            }
        }

        return $domains[0] ?? '';
    }

    /** Dirección pública del artículo en cada idioma en que existe: [idioma => https://…]. El primero es el suyo. */
    public function links(array $post): array
    {
        $tenant = (int) $post['tenant_id'];
        $base = 'https://' . $this->host($tenant);
        $q = $this->db->prepare("SELECT slug, prefix, locale FROM slugs WHERE module = 'blog' AND reference_id = ? AND tenant_id = ? ORDER BY id");
        $q->execute([$post['id'], $tenant]);
        $prefix = null;
        $own = [];
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if ((string) $row['locale'] === '') {
                if ($row['slug'] === $post['slug'] || $prefix === null) {
                    $prefix = (string) $row['prefix'];
                }
            } else {
                $own[$row['locale']] = $row;
            }
        }
        $build = static fn (?string $p, string $slug): string => '/' . ($p !== null && $p !== '' ? trim($p, '/') . '/' : '') . $slug;
        $forced = $this->setting($tenant, 'force_lang');
        if ($forced !== '') {
            return [$forced => $base . $build($prefix, (string) $post['slug'])];
        }
        $default = $this->setting($tenant, 'default_lang', $this->setting($tenant, 'language', 'es'));
        $locale = (string) ($post['base_locale'] ?: $default);
        $out = [$locale => $base . ($locale === $default ? '' : '/' . $locale) . $build($prefix, (string) $post['slug'])];
        $q = $this->db->prepare('SELECT code FROM languages WHERE tenant_id = ? AND active = 1');
        $q->execute([$tenant]);
        $active = $q->fetchAll(PDO::FETCH_COLUMN);
        $q = $this->db->prepare('SELECT locale FROM blog_post_translations WHERE post_id = ? ORDER BY id');
        $q->execute([$post['id']]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $l) {
            if (isset($out[$l]) || ($active && !in_array($l, $active, true))) {
                continue;
            }
            $out[$l] = $base . ($l === $default ? '' : '/' . $l) . $build($own[$l]['prefix'] ?? $prefix, (string) ($own[$l]['slug'] ?? $post['slug']));
        }

        return $out;
    }

    /** Título, extracto y contenido en un idioma. */
    public function text(array $post, string $locale): array
    {
        $q = $this->db->prepare('SELECT title, excerpt, content FROM blog_post_translations WHERE post_id = ? AND locale = ? LIMIT 1');
        $q->execute([$post['id'], $locale]);
        $t = $q->fetch(PDO::FETCH_ASSOC) ?: [];
        $clean = static fn (?string $s): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        return [
            'title' => $clean(($t['title'] ?? '') ?: $post['title']),
            'excerpt' => $clean(($t['excerpt'] ?? '') ?: ($t ? '' : $post['excerpt'])),
            'content' => (string) (($t['content'] ?? '') ?: $post['content']),
        ];
    }

    // ------------------------------------------------------------------ textos

    /** Texto propuesto para una red. Siempre se puede editar antes de aprobar. */
    public function caption(array $post, string $network, string $locale, string $preset = '', string $ownUsername = ''): string
    {
        $t = $this->text($post, $locale);
        $excerpt = $t['excerpt'];
        if ($excerpt === '') {
            $plain = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) preg_replace('#<(figure|h[1-6]|script|style)\b.*?</\1>#is', ' ', $t['content'])), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
            $excerpt = mb_strlen($plain) > 300 ? rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($plain, 0, 300)), ' ,;:') . '…' : $plain;
        }
        $tags = $this->hashtags((int) $post['id'], $preset, $network === 'instagram' ? self::IG_HASHTAGS_MAX : 3, $locale);
        if ($network === 'facebook') {
            // El título y la imagen los pone la vista previa del enlace
            return trim($excerpt . ($tags ? "\n\n" . implode(' ', $tags) : ''));
        }
        $read = ['es' => 'Léelo completo en', 'ca' => 'Llegiu-ho complet a', 'de' => 'Weiterlesen auf', 'fr' => 'À lire sur', 'it' => 'Leggi tutto su', 'pt' => 'Leia em'][$locale] ?? 'Read the full story at';
        $mentions = $this->mentions($t['content'], $ownUsername);
        $parts = [$t['title'], $excerpt, $read . ' ' . $this->host((int) $post['tenant_id'])];
        if ($mentions) {
            $parts[] = implode(' ', $mentions);
        }
        if ($tags) {
            $parts[] = implode(' ', $tags);
        }

        return mb_substr(implode("\n\n", array_filter($parts)), 0, self::IG_CAPTION_MAX);
    }

    /** @return string[] con # */
    public function hashtags(int $postId, string $preset, int $max, string $locale = ''): array
    {
        $names = preg_split('/[\s,]+/u', $preset, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $q = $this->db->prepare('SELECT COALESCE(NULLIF(tt.name, \'\'), t.name) FROM blog_tags t INNER JOIN blog_post_tags pt ON pt.tag_id = t.id LEFT JOIN blog_tag_translations tt ON tt.tag_id = t.id AND tt.locale = ? WHERE pt.post_id = ? ORDER BY t.id');
        $q->execute([$locale, $postId]);
        $names = array_merge($names, $q->fetchAll(PDO::FETCH_COLUMN));
        $out = [];
        foreach ($names as $name) {
            $h = self::hashtag((string) $name);
            if ($h !== '' && mb_strlen($h) <= 30) {
                $out[$h] = '#' . $h;
            }
        }

        return array_slice(array_values($out), 0, $max);
    }

    public static function hashtag(string $name): string
    {
        $s = trim(ltrim(trim($name), '#'));
        $t = function_exists('transliterator_transliterate') ? transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $s) : mb_strtolower($s, 'UTF-8');
        $s = (string) preg_replace('/[^a-z0-9_]+/', '', is_string($t) ? $t : $s);

        return $s === '' || ctype_digit($s[0]) ? '' : $s;
    }

    /**
     * Colaboradores propuestos para Instagram: las cuentas enlazadas en el artículo y la del festival o
     * sitio de donde procede la historia (source_url → sitio del CMS con ese dominio → su «social_instagram»).
     * Nunca inventados. Si la cuenta que publica no es la del propio medio (p. ej. @muselayermedia publicando
     * MuseDiary), entra también el Instagram del medio («social_instagram» del sitio del artículo).
     * Huecos reservados para el medio y el origen; el resto, cuentas del artículo (máx. 3 en total).
     * @return string[] usuarios sin @
     */
    public function suggestedCollaborators(array $post, string $locale, string $ownUsername = ''): array
    {
        $own = strtolower($ownUsername);
        $reserved = [];
        // + cuentas fijas del sitio (ajuste social_instagram_collab_extra, p. ej. MuseDiary → muselayermedia; 2026-12-07)
        foreach (array_merge([$this->siteInstagram((int) $post['tenant_id'], true), $this->originInstagram((int) $post['id'], (int) $post['tenant_id'])], $this->extraCollaborators((int) $post['tenant_id'])) as $u) {
            if ($u !== '' && $u !== $own) {
                $reserved[$u] = $u;
            }
        }
        $people = [];
        foreach ($this->mentions($this->text($post, $locale)['content'], $ownUsername) as $m) {
            $u = strtolower(ltrim($m, '@'));
            if ($u !== $own && !isset($reserved[$u])) {
                $people[$u] = $u;
            }
        }
        $out = array_slice(array_values($people), 0, max(0, self::COLLABORATORS_MAX - count($reserved)));

        return array_slice(array_merge($out, array_values($reserved)), 0, self::COLLABORATORS_MAX);
    }

    /**
     * Instagram propio del sitio («social_instagram»), o ''. $asCollaborator: el del propio medio solo
     * entra si el sitio no lo excluye con social_instagram_collab = 0 (p. ej. concursos aparte).
     */
    private function siteInstagram(int $tenantId, bool $asCollaborator = false): string
    {
        if ($asCollaborator && $this->setting($tenantId, 'social_instagram_collab', '1') === '0') {
            return '';
        }
        $ig = $this->setting($tenantId, 'social_instagram');
        if (!preg_match('#instagram\.com/([A-Za-z0-9_.]{1,30})#i', $ig, $m) && !preg_match('/^@?([A-Za-z0-9_.]{1,30})$/', trim($ig), $m)) {
            return '';
        }
        $u = strtolower(rtrim($m[1], '.'));

        return in_array($u, ['p', 'reel', 'reels', 'tv', 'stories', 'explore', 'accounts'], true) ? '' : $u;
    }

    /** Colaboradoras fijas del sitio (ajuste social_instagram_collab_extra: usuarios separados por comas). @return string[] */
    private function extraCollaborators(int $tenantId): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', $this->setting($tenantId, 'social_instagram_collab_extra')) ?: [] as $raw) {
            $u = strtolower(trim(ltrim(trim($raw), '@'), '.'));
            if ($u !== '' && preg_match('/^[a-z0-9._]{1,30}$/', $u)) {
                $out[] = $u;
            }
        }

        return $out;
    }

    /** Instagram del sitio de origen de la historia (otro sitio del CMS), o ''. */
    private function originInstagram(int $postId, int $tenantId): string
    {
        $q = $this->db->prepare('SELECT source_url FROM blog_posts WHERE id = ?');
        $q->execute([$postId]);
        $host = strtolower(preg_replace('/^www\./', '', (string) parse_url((string) $q->fetchColumn(), PHP_URL_HOST)));
        if ($host === '') {
            return '';
        }
        $q = $this->db->prepare("SELECT id FROM tenants WHERE LOWER(domain) IN (?, ?)
            UNION SELECT tenant_id FROM domain_aliases WHERE LOWER(domain) IN (?, ?) AND status = 'active' LIMIT 1");
        $q->execute([$host, 'www.' . $host, $host, 'www.' . $host]);
        $origin = (int) $q->fetchColumn();
        if ($origin <= 0 || $origin === $tenantId) {
            return '';
        }

        return $this->siteInstagram($origin, true);
    }

    /** Cuentas de Instagram enlazadas en el bloque de enlaces del artículo (nunca inventadas). @return string[] con @ */
    public function mentions(string $html, string $ownUsername = ''): array
    {
        if (!preg_match_all('#instagram\.com/([A-Za-z0-9_.]{2,30})/?(?=["\'?\#])#i', $html, $m)) {
            return [];
        }
        $out = [];
        foreach ($m[1] as $user) {
            $key = strtolower(rtrim($user, '.'));
            if (in_array($key, ['p', 'reel', 'reels', 'tv', 'stories', 'explore', 'accounts', strtolower($ownUsername)], true)) {
                continue;
            }
            $out[$key] = '@' . $key;
        }

        return array_slice(array_values($out), 0, 5);
    }

    /**
     * Normaliza las cuentas colaboradoras de Instagram: admite «@usuario», «usuario» o el enlace del perfil,
     * separadas por comas, espacios o en lista. Sin repetidos, sin la cuenta propia, hasta COLLABORATORS_MAX.
     * @param string|string[]|null $input
     * @return string[] usuarios sin @
     * @throws \InvalidArgumentException si alguno no es un usuario válido o pasan del máximo
     */
    public static function collaborators(string|array|null $input, string $ownUsername = ''): array
    {
        $items = is_array($input) ? $input : preg_split('/[\s,;]+/u', (string) $input);
        $out = [];
        foreach ($items as $raw) {
            $u = trim((string) $raw);
            if ($u === '') {
                continue;
            }
            if (preg_match('#instagram\.com/([^/?\#\s]+)#i', $u, $m)) {
                $u = $m[1];
            }
            $u = strtolower(ltrim($u, '@'));
            if (!preg_match('/^(?!.*\.\.)(?!\.)[a-z0-9._]{1,30}(?<!\.)$/', $u) || in_array($u, ['p', 'reel', 'reels', 'tv', 'stories', 'explore', 'accounts'], true)) {
                throw new \InvalidArgumentException('«' . mb_substr((string) $raw, 0, 60) . '» no es un usuario de Instagram válido.');
            }
            if ($u !== strtolower($ownUsername)) {
                $out[$u] = $u;
            }
        }
        if (count($out) > self::COLLABORATORS_MAX) {
            throw new \InvalidArgumentException('Instagram admite como mucho ' . self::COLLABORATORS_MAX . ' colaboradores por publicación.');
        }

        return array_values($out);
    }

    /** Comprueba un texto antes de aprobarlo. @return string|null motivo */
    public static function captionProblem(string $network, string $caption): ?string
    {
        if (trim($caption) === '') {
            return 'El texto está vacío.';
        }
        if ($network === 'instagram') {
            if (mb_strlen($caption) > self::IG_CAPTION_MAX) {
                return 'El texto pasa de 2.200 caracteres, el máximo de Instagram.';
            }
            if (preg_match_all('/(?<![\w&])#[\p{L}\p{N}_]+/u', $caption) > self::IG_HASHTAGS_MAX) {
                return 'Hay más de ' . self::IG_HASHTAGS_MAX . ' hashtags, el máximo de Instagram.';
            }
        } elseif (mb_strlen($caption) > 20000) {
            return 'El texto es demasiado largo.';
        }

        return null;
    }

    // ------------------------------------------------------------------ imágenes

    /**
     * Imágenes del artículo que están en la biblioteca del CMS (destacada primero).
     * Nunca se descargan direcciones externas.
     *
     * @return array<int, array{url:string, alt:string}>
     */
    public function images(array $post, string $locale): array
    {
        $t = $this->text($post, $locale);
        $found = [];
        if ((string) $post['featured_image'] !== '') {
            $found[] = ['url' => (string) $post['featured_image'], 'alt' => $t['title']];
        }
        // Pie de foto de cada imagen (para el crédito que se escribe en la lámina)
        $captions = [];
        if (preg_match_all('#<figure\b.*?</figure>#is', $t['content'], $fm)) {
            foreach ($fm[0] as $fig) {
                if (preg_match('#<img\b[^>]*\bsrc=["\']([^"\']+)["\']#i', $fig, $s) && preg_match('#<figcaption[^>]*>(.*?)</figcaption>#is', $fig, $c)) {
                    $captions[html_entity_decode($s[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')] = trim(html_entity_decode(strip_tags($c[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                }
            }
        }
        if (preg_match_all('#<img\b[^>]*>#i', $t['content'], $m)) {
            foreach ($m[0] as $tag) {
                if (preg_match('#\bsrc=["\']([^"\']+)["\']#i', $tag, $s)) {
                    $alt = preg_match('#\balt=["\']([^"\']*)["\']#i', $tag, $a) ? html_entity_decode($a[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
                    $src = html_entity_decode($s[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $found[] = ['url' => $src, 'alt' => $alt, 'caption' => $captions[$src] ?? ''];
                }
            }
        }
        $out = [];
        $seen = [];
        foreach ($found as $img) {
            $file = $this->localFile($img['url'], (int) $post['tenant_id']);
            if ($file === null) {
                continue;
            }
            if (isset($seen[$file])) {
                // La portada suele repetirse dentro del texto con su pie: se aprovecha para el crédito
                if (($img['caption'] ?? '') !== '' && ($out[$seen[$file]]['caption'] ?? '') === '') {
                    $out[$seen[$file]]['caption'] = $img['caption'];
                }
                continue;
            }
            $seen[$file] = count($out);
            $img['caption'] ??= '';
            $out[] = $img;
        }

        return $out;
    }

    /** Fichero en disco de una imagen de la biblioteca del CMS, o null (nunca direcciones externas). */
    public function localFile(string $url, int $tenant): ?string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $host = parse_url($url, PHP_URL_HOST);
        if ($host && !in_array((string) preg_replace('/^www\./', '', $host), $this->domains($tenant), true)) {
            return null;
        }
        if (preg_match('#^/media/(?:p/(?:[^/]*-)?|t/)([A-Za-z0-9]{16})(?:[/.][a-z0-9]{2,5})?$#i', rawurldecode($path), $m)) {
            // Con su código, la imagen ya es pública; los artículos compartidos entre medios usan la del original
            $q = $this->db->prepare('SELECT disk, path FROM media WHERE public_token = ? LIMIT 1');
            $q->execute([$m[1]]);
            $row = $q->fetch(PDO::FETCH_ASSOC);
            if (!$row || $row['disk'] !== 'media') {
                return null;
            }
            $relative = (string) $row['path'];
        } elseif (preg_match('#^/media/file/((?:tenant_' . $tenant . '|branding/tenant-' . $tenant . ')/[^?]+)$#', rawurldecode($path), $m)) {
            $relative = $m[1];
        } else {
            return null;
        }
        $root = realpath(APP_ROOT . '/storage/app/media');
        $file = realpath(APP_ROOT . '/storage/app/media/' . ltrim($relative, '/'));

        return $root && $file && str_starts_with($file, $root . '/') && is_file($file) ? $file : null;
    }
}
