<?php

namespace Screenart\Musedock\Services;

use Screenart\Musedock\Database;

/**
 * URLs por idioma: el idioma por defecto del sitio va en la URL limpia y el resto
 * con prefijo (/en/docs/slug-traducido). Cada URL muestra un único idioma.
 *
 * handleRequest() se ejecuta antes del enrutado: si la URL empieza por el código
 * de un idioma activo (que no sea el de por defecto), fija ese idioma para la
 * petición y deja la ruta sin prefijo para que el router la resuelva igual.
 */
class LanguageUrl
{
    private static ?string $prefixLang = null;
    private static ?string $originalPath = null;
    private static ?array $active = null;

    /** Idioma indicado por el prefijo de la URL (null si la URL no lleva prefijo). */
    public static function prefixLanguage(): ?string
    {
        return self::$prefixLang;
    }

    /** Ruta pedida originalmente, con el prefijo de idioma incluido. */
    public static function originalPath(): string
    {
        return self::$originalPath ?? (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    }

    /**
     * Prefijo antiguo del blog (ajuste «blog_legacy_prefix», p. ej. «stories»):
     * cuando un sitio deja de usar prefijo, /stories/x y /es/stories/x pasan con UN solo 301 a /x y /es/x
     * (entradas, categorías, etiquetas y autores). El listado /stories sigue existiendo (blog_list_path).
     */
    private static function redirectLegacyBlogPrefix(string $path, string $query): void
    {
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true) || !function_exists('site_setting')) {
            return;
        }
        $legacy = trim((string) site_setting('blog_legacy_prefix', ''), '/');
        if ($legacy === '' || !preg_match('/^[a-z0-9-]+$/', $legacy)) {
            return;
        }
        if (function_exists('blog_prefix') && trim((string) blog_prefix(), '/') === $legacy) {
            return; // el prefijo sigue activo: no hay nada que redirigir
        }
        if (!preg_match('#^(?:/([a-z]{2}))?/' . preg_quote($legacy, '#') . '/(.+)$#', $path, $m)) {
            return;
        }
        $lang = $m[1] ?? '';
        if ($lang !== '' && !in_array($lang, self::activeLanguages(), true)) {
            return;
        }
        $target = ($lang !== '' ? '/' . $lang : '') . '/' . rtrim($m[2], '/');
        self::redirect($target . ($query !== '' ? '?' . $query : ''), 301);
    }

    /** Códigos de idioma activos del sitio actual (tenant o principal). */
    public static function activeLanguages(): array
    {
        if (self::$active !== null) {
            return self::$active;
        }
        try {
            $pdo = Database::connect();
            $tenantId = function_exists('tenant_id') ? tenant_id() : null;
            $codes = [];
            if ($tenantId !== null) {
                $stmt = $pdo->prepare('SELECT code FROM languages WHERE active = 1 AND tenant_id = ?');
                $stmt->execute([$tenantId]);
                $codes = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            }
            if (!$codes) { // mismo criterio que detectLanguage(): sin idiomas propios, los globales
                $codes = $pdo->query('SELECT code FROM languages WHERE active = 1 AND tenant_id IS NULL')->fetchAll(\PDO::FETCH_COLUMN);
            }
        } catch (\Throwable $e) {
            $codes = [];
        }

        return self::$active = array_values(array_filter($codes, fn ($c) => is_string($c) && preg_match('/^[a-z]{2}$/', $c)));
    }

    /** Remove only the obsolete language query, preserving functional parameters. */
    public static function withoutLanguageQuery(string $uri): ?string
    {
        $parts = parse_url($uri);
        if ($parts === false || isset($parts['host']) || isset($parts['scheme'])) return null;
        parse_str($parts['query'] ?? '', $params);
        if (!array_key_exists('lang', $params)) return null;
        unset($params['lang']);
        $path = $parts['path'] ?? '/';
        // Return a same-origin path, never a protocol-relative redirect.
        if (!str_starts_with($path, '/') || str_starts_with($path, '//')) return null;
        $query = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return $path . ($query !== '' ? '?' . $query : '');
    }

    public static function handleRequest(): void
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = (string) parse_url($uri, PHP_URL_PATH);
        $query = (string) parse_url($uri, PHP_URL_QUERY);
        if (BlogPreview::isPreviewPath($path)) {
            return; // la vista previa privada fija su idioma en la propia ruta
        }
        self::redirectLegacyBlogPrefix($path, $query);
        // A forced-language public site has no distinct ?lang= versions.
        // Keep pagination/search parameters, and leave administrative/API requests alone.
        $forced = function_exists('site_setting') ? (string) site_setting('force_lang', '') : '';
        if ($forced !== '' && in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
            && !preg_match('#^/(?:admin|musedock|api|ajax)(?:/|$)#', $path)) {
            $clean = self::withoutLanguageQuery($uri);
            if ($clean !== null) self::redirect($clean, 301);
        }

        if (!preg_match('#^/([a-z]{2})(/.*)?$#', $path, $m)) {
            self::handleCleanPath($path, $query);
            return;
        }
        $code = $m[1];
        $rest = $m[2] ?? '/';
        if ($rest === '') {
            $rest = '/';
        }
        if (!in_array($code, self::activeLanguages(), true)) {
            self::handleCleanPath($path, $query);
            return; // no es un idioma: ruta normal (p. ej. una página de dos letras)
        }

        // A site explicitly fixed to one language has one public URL per page,
        // even when imported posts still carry a different base_locale.
        if ($forced !== '' && preg_match('/^[a-z]{2}$/', $forced)) {
            self::redirect($rest . ($query !== '' ? '?' . $query : ''), 301);
        }

        $default = site_default_language();
        if ($code === $default) {
            // El idioma por defecto no lleva prefijo: /es/x → /x
            self::redirect($rest . ($query !== '' ? '?' . $query : ''), 301);
        }

        // Solo hay URL /{idioma}/ para contenidos traducidos a ese idioma; el resto
        // redirige a su URL sin prefijo (evita copias de la misma página en otro idioma)
        $multilingual = self::isMultilingualPath($rest);
        // Página traducida a este idioma (automático, sin «language_url_paths»): se trata como multiidioma
        $autoLocales = $multilingual ? [] : self::autoPageLocales($rest);
        $autoPage = in_array($code, $autoLocales, true);
        if (!$multilingual && !$autoPage && !self::hasTranslation($rest, $code)) {
            self::redirect($rest . ($query !== '' ? '?' . $query : ''), 301);
        }

        // El ?lang= del selector manda sobre el prefijo: lleva a la URL del idioma elegido
        if ($multilingual || $autoPage) {
            self::switchLanguageIfRequested($rest, $query, $autoPage ? $autoLocales : null);
            self::rememberChoice($code); // los enlaces sin prefijo del sitio seguirán en este idioma
        }

        self::$prefixLang = $code;
        self::$originalPath = $path;
        $GLOBALS['__request_lang'] = $code;
        $_SERVER['REQUEST_URI'] = $rest . ($query !== '' ? '?' . $query : '');
        if (function_exists('detectLanguage')) {
            detectLanguage(true);
        }
        if ($multilingual || $autoPage) {
            self::announceAlternates($rest);
        }
    }

    /**
     * Rutas del sitio que existen en todos los idiomas activos (ajuste de tenant
     * «language_url_paths», lista JSON de prefijos; "/" es solo la portada).
     * Sirve a plugins cuyo contenido no vive en las tablas del blog (p. ej. un directorio).
     */
    public static function isMultilingualPath(string $path): bool
    {
        $path = '/' . trim($path, '/');
        // Extensions can declare translated dynamic content without writing site-wide URL settings.
        if (function_exists('apply_filters') && apply_filters('musedock_multilingual_path', false, $path)) {
            return true;
        }
        static $list = false;
        if ($list === false) {
            $list = [];
            try {
                // site_setting: el del tenant en un tenant (como antes) y el global en la instalación principal
                // (p. ej. layerdomains.com, que no es tenant, también puede tener portada /en/)
                if (function_exists('site_setting')) {
                    $raw = site_setting('language_url_paths', '');
                    $decoded = is_array($raw) ? $raw : json_decode((string) $raw, true);
                    foreach ((array) $decoded as $p) {
                        if (is_string($p) && $p !== '') {
                            $list[] = '/' . trim($p, '/');
                        }
                    }
                }
            } catch (\Throwable $e) {
                $list = [];
            }
        }
        if (!$list) {
            return false;
        }
        $path = '/' . trim($path, '/');
        foreach ($list as $p) {
            if ($p === '/' ? $path === '/' : ($path === $p || strpos($path, $p . '/') === 0)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Idiomas automáticos de una página: en un sitio con varios idiomas activos y sin «force_lang», una página
     * publicada —o la portada, si es una página— con traducción a otro idioma tiene su URL /{idioma}/… y hreflang
     * sin listarla en «language_url_paths» (instalaciones nuevas y sitios que nunca lo configuraron).
     * Devuelve [] si no aplica; si aplica, el idioma por defecto seguido de los idiomas en que existe.
     */
    public static function autoPageLocales(string $path): array
    {
        static $cache = [];
        $path = '/' . trim($path, '/');
        if (array_key_exists($path, $cache)) {
            return $cache[$path];
        }
        $cache[$path] = [];
        try {
            $active = self::activeLanguages();
            // «language_url_auto» = 0: sitios con plantillas que llevan su propio sistema de idioma (p. ej. ?lang=es)
            if (count($active) < 2 || !function_exists('site_setting') || (string) site_setting('force_lang', '') !== ''
                || (string) site_setting('language_url_auto', '1') === '0') {
                return [];
            }
            $page = self::pageForPath($path);
            $default = site_default_language();
            if (!$page) {
                // Páginas legales que genera el CMS (DefaultLegalPagesService): existen en español e inglés
                $slug = trim($path, '/');
                if (in_array($slug, DefaultLegalPagesService::LEGAL_SLUGS, true)) {
                    $others = array_values(array_filter($active, fn ($c) => $c !== $default && in_array($c, ['es', 'en'], true)));
                    return $cache[$path] = $others ? array_merge([$default], $others) : [];
                }
                return [];
            }
            $stmt = Database::connect()->prepare(
                "SELECT DISTINCT locale FROM page_translations
                  WHERE page_id = ? AND (NULLIF(TRIM(COALESCE(content, '')), '') IS NOT NULL OR NULLIF(TRIM(COALESCE(title, '')), '') IS NOT NULL)"
            );
            $stmt->execute([(int) $page['id']]);
            $have = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            if (!empty($page['base_locale'])) {
                $have[] = $page['base_locale']; // el idioma original de la página también existe
            }
            $others = array_values(array_filter($active, fn ($c) => $c !== $default && in_array($c, $have, true)));
            if (!$others) {
                return [];
            }

            return $cache[$path] = array_merge([$default], $others);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Página publicada que sirve la ruta (la portada según «show_on_front», como HomeController). */
    private static function pageForPath(string $path): ?array
    {
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        $scope = $tenantId === null ? 'tenant_id IS NULL' : 'tenant_id = ' . (int) $tenantId;
        $pdo = Database::connect();

        if ($path === '/') {
            $front = (string) site_setting('show_on_front', 'posts');
            if ($front === 'posts' || $front === 'post') {
                return null; // portada de artículos: la gestionan los listados del blog
            }
            $pageId = (int) site_setting('page_on_front', 0);
            $sql = $front === 'page' && $pageId > 0
                ? "SELECT id, base_locale FROM pages WHERE id = {$pageId} AND {$scope} AND status = 'published' LIMIT 1"
                : "SELECT id, base_locale FROM pages WHERE is_homepage = 1 AND {$scope} AND status = 'published' LIMIT 1";
            $row = $pdo->query($sql)->fetch(\PDO::FETCH_ASSOC);

            return $row ?: null;
        }

        $segments = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));
        $slug = array_pop($segments);
        $prefix = implode('/', $segments);
        $stmt = $pdo->prepare(
            "SELECT p.id, p.base_locale FROM slugs s JOIN pages p ON p.id = s.reference_id
              WHERE s.module = 'pages' AND s.slug = ? AND COALESCE(s.prefix, '') = ? AND s.locale IS NULL
                AND s.{$scope} AND p.status = 'published' LIMIT 1"
        );
        $stmt->execute([$slug, $prefix]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /**
     * Idiomas en que existe una ruta: todos los activos si está en «language_url_paths», los automáticos
     * si es una página traducida, [] si solo existe en el idioma por defecto.
     */
    public static function localesFor(string $path): array
    {
        if (self::isMultilingualPath($path)) {
            return self::activeLanguages();
        }

        return self::autoPageLocales($path);
    }

    /**
     * URL limpia (sin prefijo) de una ruta multiidioma: siempre es el idioma por defecto,
     * sea cual sea el navegador. Si el visitante eligió otro idioma (cookie) se le lleva a su
     * versión; Google no lleva cookies, así que ve y guarda siempre la versión por defecto.
     */
    private static function handleCleanPath(string $path, string $query): void
    {
        self::browserLanguageRedirect($path, $query);
        $locales = self::localesFor($path);
        if (!$locales) {
            return;
        }
        self::switchLanguageIfRequested($path, $query, $locales);

        $default = site_default_language();
        $chosen = $_COOKIE['lang'] ?? null;
        if (is_string($chosen) && $chosen !== $default && in_array($chosen, $locales, true)) {
            self::redirect(self::pathIn($chosen, $path) . ($query !== '' ? '?' . $query : ''), 302);
        }

        $GLOBALS['__request_lang'] = $default;
        if (function_exists('detectLanguage')) {
            detectLanguage(true);
        }
        self::announceAlternates($path);
    }

    /**
     * Detección por navegador (opcional, ajuste de tenant «language_browser_redirect» = 1).
     * En una URL limpia, si el visitante eligió otro idioma (cookie) o, sin elección, su navegador
     * pide como idioma principal otro idioma activo del sitio, se le lleva a /{idioma}/ cuando esa
     * versión existe (ruta multiidioma o post traducido). Los robots no se redirigen: los buscadores
     * siguen viendo la versión por defecto en la URL limpia. Respuesta 302 sin caché.
     */
    private static function browserLanguageRedirect(string $path, string $query): void
    {
        if (!function_exists('site_setting') || (string) site_setting('language_browser_redirect', '0') !== '1') {
            return;
        }
        if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
            || preg_match('#^/(?:admin|musedock|api|ajax|media|assets|storage|sitemap|robots)#', $path)
            || preg_match('/bot|crawl|spider|slurp|facebookexternalhit|whatsapp|preview|lighthouse/i', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
            return;
        }
        if ($query !== '') {
            parse_str($query, $params);
            if (isset($params['lang'])) {
                return; // el selector ya decide
            }
        }
        $active = self::activeLanguages();
        $chosen = $_COOKIE['lang'] ?? null;
        $want = (is_string($chosen) && in_array($chosen, $active, true))
            ? $chosen
            : strtolower(substr((string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''), 0, 2));
        if ($want === '' || $want === site_default_language() || !in_array($want, $active, true)) {
            return;
        }
        if (!self::isMultilingualPath($path) && !in_array($want, self::autoPageLocales($path), true)
            && !self::hasTranslation($path, $want)) {
            return;
        }
        self::redirect(self::pathIn($want, $path) . ($query !== '' ? '?' . $query : ''), 302);
    }

    /** Ruta de $path en el idioma $code: el idioma por defecto sin prefijo, el resto con /{code}. */
    private static function pathIn(string $code, string $path): string
    {
        $path = '/' . ltrim($path, '/');
        if ($code === site_default_language()) {
            return $path;
        }

        // Portada en otro idioma: «/es», sin barra final. Es la URL que sirve el sitio
        // (CanonicalHost::redirectTrailingSlash lleva «/es/» a «/es»); con barra, canonical,
        // hreflang y redirecciones apuntaban a una dirección que a su vez redirige.
        return '/' . $code . ($path === '/' ? '' : $path);
    }

    /** ?lang=xx (selector de idioma del tema): recuerda la elección y redirige a la URL de ese idioma. */
    private static function switchLanguageIfRequested(string $path, string $query, ?array $locales = null): void
    {
        if ($query === '') {
            return;
        }
        parse_str($query, $params);
        $choice = $params['lang'] ?? null;
        if (!is_string($choice) || !in_array($choice, self::activeLanguages(), true)) {
            return;
        }
        if ($locales !== null && !in_array($choice, $locales, true)) {
            // La página no existe en ese idioma: se recuerda la elección y se queda en esta URL
            unset($params['lang']);
            self::rememberChoice($choice);
            $qs = http_build_query($params);
            self::redirect($path . ($qs !== '' ? '?' . $qs : ''), 302);
        }
        unset($params['lang']);
        self::rememberChoice($choice);
        $qs = http_build_query($params);
        self::redirect(self::pathIn($choice, $path) . ($qs !== '' ? '?' . $qs : ''), 302);
    }

    /** SEO: registra la ruta en cada idioma activo (hreflang, x-default y canonical). */
    private static function announceAlternates(string $path): void
    {
        if (!function_exists('seo_set_language_urls')) {
            return;
        }
        $paths = [];
        foreach (self::localesFor($path) ?: self::activeLanguages() as $code) {
            $paths[$code] = self::pathIn($code, $path);
        }
        seo_set_language_urls($paths);
    }

    /**
     * ¿La ruta (sin prefijo de idioma) es un listado del blog: /blog, categoría, etiqueta o autor?
     * Solo en los sitios con blog_language_lists=1 (el resto no cambia).
     */
    public static function isBlogListPath(string $path): bool
    {
        if (!function_exists('blog_language_lists_enabled') || !blog_language_lists_enabled()) {
            return false;
        }
        $prefix = trim((string) blog_prefix(), '/');
        $path = '/' . trim($path, '/');
        if ($path === '/docs' || $path === '/' . ($prefix !== '' ? $prefix : 'blog')) {
            return true;
        }
        // Listado con nombre propio (blog_list_path, p. ej. /stories): existe en cada idioma con artículos
        $listPath = ($prefix === '' && function_exists('blog_list_path')) ? blog_list_path() : '';
        if ($listPath !== '' && $path === '/' . $listPath) {
            return true;
        }
        // Categorías con dirección propia (blog_sections, p. ej. /guides)
        if (in_array(substr($path, 1), blog_sections(), true)) {
            return true;
        }

        return (bool) preg_match('#^/' . ($prefix !== '' ? preg_quote($prefix, '#') . '/' : '') . '(category|tag|author)/[^/]+$#', $path);
    }

    /** ¿La ruta (sin prefijo de idioma) es el índice de la documentación (/docs)? */
    public static function isDocsIndexPath(string $path): bool
    {
        return '/' . trim($path, '/') === '/docs';
    }

    /**
     * ¿Hay artículos publicados en ese idioma (escritos en él o con traducción)? Alcanza para que exista su listado.
     * $docs = true mira solo la documentación (post_type docs), para el índice /docs.
     */
    public static function siteHasPostsIn(string $locale, bool $docs = false): bool
    {
        static $cache = [];
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        $key = ($tenantId ?? 0) . ':' . $locale . ':' . ($docs ? 'docs' : 'posts');
        if (isset($cache[$key])) {
            return $cache[$key];
        }
        // Listados con respaldo: existen en todos los idiomas (lo no traducido sale en su idioma original)
        if (!$docs && function_exists('blog_language_lists_fallback') && blog_language_lists_fallback()) {
            return $cache[$key] = in_array($locale, self::activeLanguages(), true);
        }
        try {
            $sql = "SELECT 1 FROM blog_posts p
                    WHERE p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL
                      AND " . ($docs ? "p.post_type = 'docs'" : "COALESCE(p.post_type, 'post') NOT IN ('brief', 'docs')") . "
                      AND " . ($tenantId === null ? '(p.tenant_id IS NULL OR p.tenant_id = 0)' : 'p.tenant_id = ' . (int) $tenantId) . "
                      AND (COALESCE(NULLIF(p.base_locale, ''), ?) = ?
                           OR EXISTS (SELECT 1 FROM blog_post_translations t WHERE t.post_id = p.id AND t.locale = ?))
                    LIMIT 1";
            $stmt = Database::connect()->prepare($sql);
            $stmt->execute([site_default_language(), $locale, $locale]);

            return $cache[$key] = (bool) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            return $cache[$key] = false;
        }
    }

    /** ¿La ruta (sin prefijo) es un post con traducción a $locale (o un listado del blog con artículos en ese idioma)? */
    private static function hasTranslation(string $path, string $locale): bool
    {
        // Localized RSS uses the same taxonomy translations as its blog listings.
        if (in_array($path, ['/feed', '/feed.xml'], true) && function_exists('blog_language_lists_enabled') && blog_language_lists_enabled()) {
            return self::siteHasPostsIn($locale);
        }
        if (self::isBlogListPath($path)) {
            return self::siteHasPostsIn($locale, self::isDocsIndexPath($path));
        }
        $segments = array_values(array_filter(explode('/', trim($path, '/')), 'strlen'));
        if (!$segments) {
            return false;
        }
        $slug = end($segments);
        try {
            $tenantId = function_exists('tenant_id') ? tenant_id() : null;
            $sql = "SELECT 1 FROM slugs s
                    JOIN blog_post_translations t ON t.post_id = s.reference_id AND t.locale = ?
                    WHERE s.module = 'blog' AND s.slug = ? AND (s.locale = ? OR s.locale IS NULL)
                      AND " . ($tenantId === null ? 's.tenant_id IS NULL' : 's.tenant_id = ' . (int) $tenantId) . ' LIMIT 1';
            $stmt = Database::connect()->prepare($sql);
            $stmt->execute([$locale, $slug, $locale]);

            return (bool) $stmt->fetchColumn();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Ruta de un post en cada idioma en que existe: [locale => path].
     * El idioma base usa su slug; las traducciones, /{locale}/ + su slug traducido
     * (tabla slugs con locale) o el mismo slug si no tiene uno propio.
     */
    public static function postPaths(object $post): array
    {
        $pdo = Database::connect();
        $tenantId = $post->tenant_id === null ? null : (int) $post->tenant_id;
        $tenantSql = $tenantId === null ? 'tenant_id IS NULL' : 'tenant_id = ' . $tenantId;

        $slugs = $pdo->prepare("SELECT slug, prefix, locale FROM slugs WHERE module = 'blog' AND reference_id = ? AND {$tenantSql} ORDER BY id");
        $slugs->execute([(int) $post->id]);
        $tr = $pdo->prepare('SELECT locale FROM blog_post_translations WHERE post_id = ? ORDER BY id');
        $tr->execute([(int) $post->id]);

        return self::buildPostPaths($post, $slugs->fetchAll(\PDO::FETCH_ASSOC), $tr->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * Igual que postPaths() para muchos posts a la vez: [id del post => [locale => path]].
     * Hace 2 consultas en total (por tenant) en vez de 2 por post; la construcción de cada ruta es la
     * misma función que usa postPaths(), así que el resultado de cada post es idéntico.
     *
     * @param object[] $posts  objetos con id, tenant_id, slug y base_locale
     */
    public static function postPathsBatch(array $posts): array
    {
        if (!$posts) {
            return [];
        }
        $pdo = Database::connect();

        // Los posts se agrupan por tenant: cada grupo se consulta con su propio filtro de tenant (como postPaths)
        $groups = [];
        foreach ($posts as $post) {
            $key = $post->tenant_id === null ? 'null' : (string) (int) $post->tenant_id;
            $groups[$key][(int) $post->id] = $post;
        }

        $result = [];
        foreach ($groups as $key => $group) {
            $ids = '{' . implode(',', array_keys($group)) . '}';
            $tenantSql = $key === 'null' ? 'tenant_id IS NULL' : 'tenant_id = ' . (int) $key;

            $slugRows = [];
            $stmt = $pdo->prepare("SELECT reference_id, slug, prefix, locale FROM slugs WHERE module = 'blog' AND reference_id = ANY (?::int[]) AND {$tenantSql} ORDER BY id");
            $stmt->execute([$ids]);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $slugRows[(int) $row['reference_id']][] = $row;
            }

            $trRows = [];
            $stmt = $pdo->prepare('SELECT post_id, locale FROM blog_post_translations WHERE post_id = ANY (?::int[]) ORDER BY id');
            $stmt->execute([$ids]);
            foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $trRows[(int) $row['post_id']][] = $row['locale'];
            }

            foreach ($group as $id => $post) {
                $result[$id] = self::buildPostPaths($post, $slugRows[$id] ?? [], $trRows[$id] ?? []);
            }
        }

        return $result;
    }

    /**
     * Construye las rutas de un post a partir de sus filas de slugs y de los idiomas de sus traducciones.
     * Lógica única compartida por postPaths() y postPathsBatch().
     *
     * @param array[]  $slugRows  filas [slug, prefix, locale] de la tabla slugs (módulo blog) del post, en orden de id
     * @param string[] $trLocales idiomas de blog_post_translations del post, en orden de id
     */
    private static function buildPostPaths(object $post, array $slugRows, array $trLocales): array
    {
        $baseSlug = (string) $post->slug;
        $basePrefix = null;
        $bySlugLocale = [];
        foreach ($slugRows as $row) {
            if ($row['locale'] === null || $row['locale'] === '') {
                if ($row['slug'] === $baseSlug || $basePrefix === null) {
                    $basePrefix = $row['prefix'];
                }
            } else {
                $bySlugLocale[$row['locale']] = ['slug' => $row['slug'], 'prefix' => $row['prefix']];
            }
        }
        $build = fn (?string $prefix, string $slug) => '/' . ($prefix !== null && $prefix !== '' ? trim($prefix, '/') . '/' : '') . $slug;

        // Forced-language sites render a single public version. Do not advertise
        // obsolete /es/ or /en/ URLs in sitemaps merely because an import kept its
        // old base_locale. Preserve the actual slug/module prefix and stored translations.
        $forced = function_exists('site_setting') ? (string) site_setting('force_lang', '') : '';
        if ($forced !== '' && preg_match('/^[a-z]{2}$/', $forced)) {
            return [$forced => $build($basePrefix, $baseSlug)];
        }

        $base = (string) ($post->base_locale ?: site_default_language());
        $default = site_default_language();
        $paths = [$base => ($base === $default ? '' : '/' . $base) . $build($basePrefix, $baseSlug)];

        $active = self::activeLanguages();
        foreach ($trLocales as $locale) {
            if ($locale === $base || ($active && !in_array($locale, $active, true))) {
                continue;
            }
            $own = $bySlugLocale[$locale] ?? null;
            $path = $build($own['prefix'] ?? $basePrefix, $own['slug'] ?? $baseSlug);
            $paths[$locale] = ($locale === $default ? '' : '/' . $locale) . $path;
        }

        return $paths;
    }

    /** Guarda el idioma elegido por el visitante (cookie «lang», 1 año). */
    public static function rememberChoice(string $locale): void
    {
        if (!headers_sent() && in_array($locale, self::activeLanguages(), true)) {
            setcookie('lang', $locale, ['expires' => time() + 31536000, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'samesite' => 'Lax']);
            $_COOKIE['lang'] = $locale;
        }
    }

    public static function redirect(string $location, int $status): void
    {
        header('Location: ' . $location, true, $status);
        if ($status === 302) {
            header('Cache-Control: private, no-store');
            header('Vary: Cookie');
        }
        exit;
    }
}
