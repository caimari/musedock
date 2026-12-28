<?php

namespace Blog\Controllers\Frontend;

use Screenart\Musedock\View;
use Screenart\Musedock\Services\TenantManager;
use Blog\Models\BlogPost;
use Blog\Models\BlogComment;
use Blog\Models\BlogCategory;
use Blog\Models\BlogTag;

class BlogController
{
    /**
     * Batch-loads categories and tags for an array of post objects (stdClass or BlogPost).
     * Attaches ->categories and ->tags arrays directly on each post object.
     * Uses 2 queries total regardless of post count.
     */
    private function loadPostTaxonomy(array &$posts): void
    {
        if (empty($posts)) return;

        $postIds = array_map(fn($p) => (int)(is_object($p) ? $p->id : $p['id']), $posts);
        if (empty($postIds)) return;

        try {
            $pdo = \Screenart\Musedock\Database::connect();
            $placeholders = implode(',', array_fill(0, count($postIds), '?'));

            // Batch-load categories
            $stmt = $pdo->prepare("
                SELECT pc.post_id, c.id, c.name, c.slug, c.color
                FROM blog_post_categories pc
                INNER JOIN blog_categories c ON c.id = pc.category_id
                WHERE pc.post_id IN ({$placeholders})
                ORDER BY c.name
            ");
            $stmt->execute($postIds);
            $catRows = $stmt->fetchAll(\PDO::FETCH_OBJ);
            // Idioma distinto del por defecto (listados por idioma): nombres de categoría traducidos
            \Screenart\Musedock\Services\CategoryTranslation::apply($catRows);

            // Batch-load tags
            $stmt2 = $pdo->prepare("
                SELECT pt.post_id, t.id, t.name, t.slug, t.color
                FROM blog_post_tags pt
                INNER JOIN blog_tags t ON t.id = pt.tag_id
                WHERE pt.post_id IN ({$placeholders})
                ORDER BY t.name
            ");
            $stmt2->execute($postIds);
            $tagRows = $stmt2->fetchAll(\PDO::FETCH_OBJ);
            \Screenart\Musedock\Services\TagTranslation::apply($tagRows);

            // Index by post_id
            $catsByPost = [];
            foreach ($catRows as $row) { $catsByPost[$row->post_id][] = $row; }
            $tagsByPost = [];
            foreach ($tagRows as $row) { $tagsByPost[$row->post_id][] = $row; }

            // Attach to each post
            foreach ($posts as &$post) {
                $pid = (int)(is_object($post) ? $post->id : $post['id']);
                if (is_object($post)) {
                    $post->categories = $catsByPost[$pid] ?? [];
                    $post->tags       = $tagsByPost[$pid] ?? [];
                }
            }
            unset($post);
        } catch (\Exception $e) {
            error_log("loadPostTaxonomy error: " . $e->getMessage());
        }
    }

    /**
     * Listados por idioma (solo sitios con blog_language_lists=1 y más de un idioma activo): una URL = un idioma.
     * El idioma por defecto va en la URL limpia (/blog) y el resto con prefijo (/en/blog), como los artículos.
     * Cada listado solo trae los artículos de su idioma (escritos en él o con traducción), con el título traducido.
     * Redirige ?lang=xx y la cookie de idioma a la URL de ese idioma y publica los hreflang entre versiones.
     *
     * @param callable(string):bool $hasPostsIn ¿este listado tiene artículos en ese idioma?
     * @return string|null idioma del listado; null = el sitio no usa listados por idioma (todo sigue como siempre)
     */
    private function listLanguage(callable $hasPostsIn): ?string
    {
        if (!function_exists('blog_language_lists_enabled') || !blog_language_lists_enabled()) {
            return null;
        }
        $active = \Screenart\Musedock\Services\LanguageUrl::activeLanguages();
        if (count($active) < 2) {
            return null;
        }
        $default = site_default_language();
        // LanguageUrl::handleRequest() ya quitó el prefijo de idioma de REQUEST_URI
        $clean = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
        $query = $_GET;
        unset($query['lang']);
        $qs = $query ? '?' . http_build_query($query) : '';

        $paths = [];
        $fallback = function_exists('blog_language_lists_fallback') && blog_language_lists_fallback();
        foreach ($active as $locale) {
            // Con respaldo, el listado existe en todos los idiomas (lo no traducido sale en su idioma)
            if ($locale === $default || $fallback || $hasPostsIn($locale)) {
                $paths[$locale] = ($locale === $default ? '' : '/' . $locale) . $clean;
            }
        }

        $requested = $_GET['lang'] ?? null;
        if (is_string($requested) && $requested !== '') {
            \Screenart\Musedock\Services\LanguageUrl::rememberChoice($requested);
            \Screenart\Musedock\Services\LanguageUrl::redirect(($paths[$requested] ?? $paths[$default]) . $qs, 301);
        }
        $prefixLang = \Screenart\Musedock\Services\LanguageUrl::prefixLanguage();
        if ($prefixLang !== null) {
            if (!isset($paths[$prefixLang])) {
                // /en/ de un listado sin artículos en inglés → su URL limpia
                \Screenart\Musedock\Services\LanguageUrl::redirect($paths[$default] . $qs, 301);
            }
            $lang = $prefixLang;
        } else {
            $chosen = $_COOKIE['lang'] ?? null;
            if (is_string($chosen) && $chosen !== $default && isset($paths[$chosen])) {
                // El visitante eligió otro idioma: llevarle a su listado (Google no lleva cookies)
                \Screenart\Musedock\Services\LanguageUrl::redirect($paths[$chosen] . $qs, 302);
            }
            // La URL limpia siempre es el idioma por defecto, sea cual sea el navegador
            $GLOBALS['__request_lang'] = $default;
            detectLanguage(true);
            $lang = $default;
        }
        if ((int) ($_GET['page'] ?? 1) <= 1) {
            seo_set_language_urls($paths);
        }

        return $lang;
    }

    /**
     * Artículos de un listado en un idioma: escritos en él (base_locale) o con traducción.
     * El título, el extracto y el contenido salen ya traducidos y cada artículo lleva su public_url
     * (URL de ese idioma). $join/$where añaden la categoría, etiqueta o autor del listado.
     *
     * @return array{0: array, 1: int} [artículos de la página, total]
     */
    private function languagePosts(string $lang, ?int $tenantId, int $limit, int $offset, string $join = '', string $where = '', array $whereParams = [], bool $onlyPosts = false): array
    {
        $pdo = \Screenart\Musedock\Database::connect();
        // Con respaldo (blog_language_lists = 2) no se filtra por idioma: lo no traducido sale en el suyo
        $fallback = function_exists('blog_language_lists_fallback') && blog_language_lists_fallback();
        $from = "FROM blog_posts p {$join}
                 LEFT JOIN blog_post_translations ltr ON ltr.post_id = p.id AND ltr.locale = ?
                 WHERE p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL
                   AND " . ($onlyPosts ? "COALESCE(p.post_type, 'post') NOT IN ('brief', 'docs') AND " : '')
                   . ($tenantId !== null ? 'p.tenant_id = ' . (int) $tenantId : '(p.tenant_id IS NULL OR p.tenant_id = 0)') . "
                   " . ($fallback ? '' : "AND (COALESCE(NULLIF(p.base_locale, ''), ?) = ? OR ltr.id IS NOT NULL)") . ($onlyPosts ? blog_sections_exclude_sql('p') : '') . " {$where}";
        $params = $fallback ? array_merge([$lang], $whereParams) : array_merge([$lang, site_default_language(), $lang], $whereParams);

        $count = $pdo->prepare("SELECT COUNT(DISTINCT p.id) {$from}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $stmt = $pdo->prepare("SELECT p.*, COALESCE(ltr.title, p.title) AS title, COALESCE(ltr.excerpt, p.excerpt) AS excerpt,
                                      COALESCE(ltr.content, p.content) AS content
                               {$from} ORDER BY p.published_at DESC LIMIT " . (int) $limit . ' OFFSET ' . (int) $offset);
        $stmt->execute($params);
        $posts = $stmt->fetchAll(\PDO::FETCH_OBJ);

        foreach ($posts as $post) {
            try {
                $paths = \Screenart\Musedock\Services\LanguageUrl::postPaths($post);
                if (isset($paths[$lang])) {
                    $post->public_url = $paths[$lang];
                }
            } catch (\Throwable $e) {
                error_log('Blog listing language URL: ' . $e->getMessage());
            }
        }

        return [$posts, $total];
    }

    /**
     * Listado de posts del blog
     */
    public function index()
    {
        // /blog es un alias fijo del listado; si el sitio usa otro prefijo (p. ej. /interviews), /blog redirige
        // a él con un 301 para no tener el mismo listado en dos direcciones (contenido duplicado).
        $reqPath = rtrim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/');
        $sitePrefix = function_exists('blog_prefix') ? trim((string) blog_prefix(), '/') : 'blog';
        if ($reqPath === '/blog' && $sitePrefix !== '' && $sitePrefix !== 'blog' && !headers_sent()) {
            $qs = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY);
            // Sin barra final: «/interviews/» volvía a redirigir a «/interviews» (dos saltos)
            header('Location: /' . $sitePrefix . ($qs !== '' ? '?' . $qs : ''), true, 301);
            exit;
        }
        // Sin prefijo pero con nombre propio para el listado (blog_list_path, p. ej. /articulos): /blog redirige a él
        $listPath = ($sitePrefix === '' && function_exists('blog_list_path')) ? blog_list_path() : '';
        if ($reqPath === '/blog' && $listPath !== '' && !headers_sent()) {
            $qs = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY);
            // /es/blog → /es/{listado}: se conserva el idioma pedido
            $langPrefix = class_exists(\Screenart\Musedock\Services\LanguageUrl::class)
                ? (string) \Screenart\Musedock\Services\LanguageUrl::prefixLanguage() : '';
            $langPrefix = preg_match('/^[a-z]{2}(-[a-z]{2})?$/i', $langPrefix) ? '/' . strtolower($langPrefix) : '';
            header('Location: ' . $langPrefix . '/' . $listPath . ($qs !== '' ? '?' . $qs : ''), true, 301);
            exit;
        }

        $tenantId = TenantManager::currentTenantId();

        // Obtener número de posts por página desde settings
        $postsPerPage = (int) tenant_setting('posts_per_page', setting('posts_per_page', 10));

        // Obtener página actual
        $currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
        $offset = ($currentPage - 1) * $postsPerPage;

        // Listado por idioma (null = el sitio no lo usa y todo va como siempre)
        $listLang = $this->listLanguage(static fn (string $l): bool => \Screenart\Musedock\Services\LanguageUrl::siteHasPostsIn($l));

        if ($listLang !== null) {
            [$posts, $totalPosts] = $this->languagePosts($listLang, $tenantId, $postsPerPage, $offset, '', '', [], true);
            $totalPages = ceil($totalPosts / $postsPerPage);
        } else {
        // Contar total de posts (excluir briefs y docs del listado principal)
        $countQuery = BlogPost::where('status', 'published')->whereRaw("(visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL" . blog_sections_exclude_sql())
            ->where('post_type', '!=', 'brief')
            ->where('post_type', '!=', 'docs');
        if ($tenantId !== null) {
            $countQuery->where('tenant_id', $tenantId);
        } else {
            $countQuery->whereRaw('(tenant_id IS NULL OR tenant_id = 0)');
        }
        $totalPosts = $countQuery->count();
        $totalPages = ceil($totalPosts / $postsPerPage);

        // Obtener posts publicados con paginación (excluir briefs y docs)
        $query = BlogPost::where('status', 'published')->whereRaw("(visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL" . blog_sections_exclude_sql())
            ->where('post_type', '!=', 'brief')
            ->where('post_type', '!=', 'docs')
            ->orderBy('published_at', 'DESC');

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        } else {
            $query->whereRaw('(tenant_id IS NULL OR tenant_id = 0)');
        }

        // Aplicar límite y offset para paginación
        $posts = $query->limit($postsPerPage)->offset($offset)->get();
        }

        // Cargar categorías y etiquetas de cada post en batch (2 queries)
        $this->loadPostTaxonomy($posts);

        // Obtener categorías para sidebar
        $categoriesQuery = BlogCategory::query()->whereRaw('deleted_at IS NULL');
        if ($tenantId !== null) {
            $categoriesQuery->where('tenant_id', $tenantId);
        } else {
            $categoriesQuery->whereRaw('(tenant_id IS NULL OR tenant_id = 0)');
        }
        $categories = $categoriesQuery->get();
        \Screenart\Musedock\Services\CategoryTranslation::apply($categories);

        // El listado principal se indexa aunque aún no tenga artículos (decisión del usuario 23-12-2026:
        // los sitios nuevos deben empezar a indexar desde el primer día; nada de noindex para «limpiar»).

        // Preparar datos de paginación
        $pagination = [
            'current_page' => $currentPage,
            'total_pages' => $totalPages,
            'total_posts' => $totalPosts,
            'per_page' => $postsPerPage,
        ];

        // Cargar briefs si está activado
        $briefs = [];
        $showBriefs = themeOption('blog.blog_show_briefs', false);
        if ($showBriefs && $showBriefs !== '0') {
            $briefsCount = (int) themeOption('blog.blog_briefs_count', 10);
            $briefsQuery = BlogPost::where('status', 'published')->whereRaw("(visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL")
                ->where('post_type', 'brief')
                ->orderBy('published_at', 'DESC');
            if ($tenantId !== null) {
                $briefsQuery->where('tenant_id', $tenantId);
            } else {
                $briefsQuery->whereRaw('(tenant_id IS NULL OR tenant_id = 0)');
            }
            $briefs = $briefsQuery->limit($briefsCount)->get();
        }

        // Cargar posts destacados (featured) para layouts con hero/carousel
        $featuredPosts = [];
        if ($listLang !== null) {
            [$featuredPosts] = $this->languagePosts($listLang, $tenantId, 10, 0, '', ' AND p.featured = 1', [], true);
        } else {
        $featuredQuery = BlogPost::where('status', 'published')->whereRaw("(visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL" . blog_sections_exclude_sql())
            ->where('featured', 1)
            ->where('post_type', '!=', 'brief')
            ->where('post_type', '!=', 'docs')
            ->orderBy('published_at', 'DESC');
        if ($tenantId !== null) {
            $featuredQuery->where('tenant_id', $tenantId);
        } else {
            $featuredQuery->whereRaw('(tenant_id IS NULL OR tenant_id = 0)');
        }
        $featuredPosts = $featuredQuery->limit(10)->get();
        }
        if (!empty($featuredPosts)) {
            $this->loadPostTaxonomy($featuredPosts);
        }

        return View::renderTheme('blog/index', [
            'posts' => $posts,
            'categories' => $categories,
            'pagination' => $pagination,
            'briefs' => $briefs,
            'showBriefs' => $showBriefs && $showBriefs !== '0',
            'featuredPosts' => $featuredPosts,
        ]);
    }

    /**
     * Mostrar un post individual por ID (llamado desde SlugRouter)
     */
    public function showById($id)
    {
        $post = BlogPost::find($id);
        if (!$post) {
            http_response_code(404);
            return View::renderTheme('404', []);
        }
        return $this->show($post->slug);
    }

    /**
     * Mostrar un post individual
     */
    public function show($slug)
    {
        $tenantId = TenantManager::currentTenantId();

        // Buscar post por slug
        $query = BlogPost::where('slug', $slug)
            ->where('status', 'published');

        if ($tenantId !== null) {
            $query->where('tenant_id', $tenantId);
        } else {
            $query->whereRaw('(tenant_id IS NULL OR tenant_id = 0)');
        }

        $post = $query->first();

        // Slug de una traducción (/es/blog/titulo-en-castellano): la ruta /{prefijo}/{slug} llega aquí
        // directamente, sin pasar por SlugRouter, y el slug traducido no está en blog_posts.slug
        if (!$post) {
            try {
                $sql = "SELECT reference_id FROM slugs WHERE module = 'blog' AND slug = ? AND locale IS NOT NULL AND locale <> '' AND "
                    . ($tenantId !== null ? 'tenant_id = ?' : 'tenant_id IS NULL') . ' LIMIT 1';
                $st = \Screenart\Musedock\Database::connect()->prepare($sql);
                $st->execute($tenantId !== null ? [$slug, $tenantId] : [$slug]);
                $refId = (int) $st->fetchColumn();
                if ($refId > 0) {
                    $candidate = BlogPost::find($refId);
                    if ($candidate && $candidate->status === 'published'
                        && ($tenantId !== null ? (int) $candidate->tenant_id === (int) $tenantId : empty($candidate->tenant_id))) {
                        $post = $candidate;
                    }
                }
            } catch (\Throwable $e) {
                error_log('Blog translated slug lookup: ' . $e->getMessage());
            }
        }

        if (!$post) {
            http_response_code(404);
            return View::renderTheme('404', []);
        }

        if (!\Screenart\Musedock\Services\BlogAccess::guard(['id'=>(int)$post->id,'tenant_id'=>$post->tenant_id,'visibility'=>$post->visibility,'password'=>$post->password,'user_id'=>$post->user_id,'user_type'=>$post->user_type])) return;

        // Track unique view per IP (GDPR-compliant); robots no cuentan (misma regla que la analítica)
        try {
            if (\Screenart\Musedock\Analytics\RequestTracker::countsAsHuman()) {
                $post->incrementViewCount();
            }
        } catch (\Throwable $e) {
            error_log("Blog view tracking error for post ID {$post->id}: " . $e->getMessage());
        }

        // Una URL = un idioma: el idioma base en la URL limpia y cada traducción en
        // /{locale}/ con su slug. Se corrigen con redirección las URLs que no tocan.
        $languagePaths = [];
        try {
            $languagePaths = \Screenart\Musedock\Services\LanguageUrl::postPaths($post);
        } catch (\Throwable $e) {
            error_log('Blog language URLs: ' . $e->getMessage());
        }
        $baseLocale = (string) ($post->base_locale ?: site_default_language());
        if (count($languagePaths) > 1) {
            $prefixLang = \Screenart\Musedock\Services\LanguageUrl::prefixLanguage();
            $requested = $_GET['lang'] ?? null;
            if (is_string($requested) && $requested !== '') {
                // ?lang=xx (selector o URL antigua) → URL propia de ese idioma, recordando la elección
                \Screenart\Musedock\Services\LanguageUrl::rememberChoice($requested);
                \Screenart\Musedock\Services\LanguageUrl::redirect($languagePaths[$requested] ?? $languagePaths[$baseLocale], 301);
            }
            if ($prefixLang !== null) {
                $target = $languagePaths[$prefixLang] ?? $languagePaths[$baseLocale];
                if ($target !== \Screenart\Musedock\Services\LanguageUrl::originalPath()) {
                    \Screenart\Musedock\Services\LanguageUrl::redirect($target, 301); // sin traducción o slug no traducido
                }
            } else {
                // Solo la cookie indica una elección explícita (la sesión la rellenan otros servicios)
                $chosen = $_COOKIE['lang'] ?? null;
                if (is_string($chosen) && $chosen !== $baseLocale && isset($languagePaths[$chosen])) {
                    // El visitante eligió otro idioma: llevarle a su versión (Google no lleva cookies)
                    \Screenart\Musedock\Services\LanguageUrl::redirect($languagePaths[$chosen], 302);
                }
                // Slug propio de una traducción pedido sin su prefijo (p. ej. tras cambiar el idioma por defecto): a ese idioma
                $askedPath = rtrim(\Screenart\Musedock\Services\LanguageUrl::originalPath(), '/');
                foreach ($languagePaths as $pathLocale => $localePath) {
                    if ($pathLocale !== $baseLocale && $askedPath !== rtrim((string) ($languagePaths[$baseLocale] ?? ''), '/')
                        && $localePath === '/' . $pathLocale . $askedPath) {
                        \Screenart\Musedock\Services\LanguageUrl::redirect($localePath, 301);
                    }
                }
                // Dirección antigua del post (slug anterior guardado como alias): 301 a la actual
                $basePath = $languagePaths[$baseLocale] ?? null;
                if ($basePath !== null && rtrim(\Screenart\Musedock\Services\LanguageUrl::originalPath(), '/') !== rtrim($basePath, '/')) {
                    \Screenart\Musedock\Services\LanguageUrl::redirect($basePath, 301);
                }
                // La URL limpia siempre muestra el idioma base, sea cual sea el navegador
                $GLOBALS['__request_lang'] = $baseLocale;
                detectLanguage(true);
            }
            seo_set_language_urls($languagePaths);
        } elseif (\Screenart\Musedock\Services\LanguageUrl::prefixLanguage() !== null && isset($languagePaths[$baseLocale])) {
            // /en/... de un post sin traducción a ese idioma → su URL en el idioma base
            \Screenart\Musedock\Services\LanguageUrl::redirect($languagePaths[$baseLocale], 301);
        }

        return $this->renderPost($post, $tenantId);
    }

    /**
     * Vista previa privada de un artículo en borrador o pendiente (/preview/{token}[/{idioma}]).
     * No suma visitas, no redirige por idioma ni pinta nada que anuncie la página a buscadores.
     */
    public function preview($token, $locale = null)
    {
        $preview = \Screenart\Musedock\Services\BlogPreview::class;
        $tenantId = TenantManager::currentTenantId();
        $found = null;
        try {
            $found = $preview::resolve((string) $token, $tenantId);
        } catch (\Throwable $e) {
            error_log('BlogPreview: ' . get_class($e));
        }

        $post = $found ? BlogPost::find((int) $found['post']['id']) : null;
        $publicPaths = [];
        $locales = [];
        $baseLocale = '';
        if ($post) {
            $baseLocale = (string) ($post->base_locale ?: site_default_language());
            $publicPaths = \Screenart\Musedock\Services\LanguageUrl::postPaths($post);
            $locales = array_keys($publicPaths);
            if (!in_array($baseLocale, $locales, true)) {
                $baseLocale = (string) ($locales[0] ?? $baseLocale);
            }
        }

        // Enlace no válido, caducado, desactivado, de otro sitio o idioma inexistente: siempre el mismo 404
        if (!$post || ($locale !== null && !in_array($locale, $locales, true))) {
            $this->previewHeaders();
            try {
                (new \Screenart\Musedock\Services\Mcp\Direct\Store())->limit('blog-preview:' . hash('sha256', \Screenart\Musedock\Security\IPHelper::getRealIP()), 30, 600);
            } catch (\PDOException $e) {
                error_log('BlogPreview limit: ' . get_class($e));
            } catch (\RuntimeException $e) {
                http_response_code(429);
                return 'Demasiados intentos. Vuelve a intentarlo más tarde. / Too many attempts. Please try again later.';
            } catch (\Throwable $e) {
                error_log('BlogPreview limit: ' . get_class($e));
            }
            http_response_code(404);
            return \Screenart\Musedock\Services\BlogPreviewHtml::clean(View::renderTheme('404', []));
        }

        if ($found['published']) {
            $this->previewHeaders();
            header('Location: ' . ($publicPaths[$locale ?? $baseLocale] ?? reset($publicPaths)), true, 302);
            return '';
        }

        $paths = [];
        foreach ($locales as $code) {
            $paths[$code] = $preview::path($token, $code === $baseLocale ? null : $code);
        }
        // ?lang=xx del selector del tema → dirección de vista previa de ese idioma
        $requested = $_GET['lang'] ?? null;
        if (is_string($requested) && isset($paths[$requested]) && $requested !== ($locale ?? $baseLocale)) {
            $this->previewHeaders();
            header('Location: ' . $paths[$requested], true, 302);
            return '';
        }

        $GLOBALS['__request_lang'] = $locale ?? $baseLocale;
        detectLanguage(true);
        seo_set_language_urls($paths);
        $preview::$rendering = true;
        try {
            $html = (string) $this->renderPost($post, $tenantId, true);
        } finally {
            $preview::$rendering = false;
        }
        $html = \Screenart\Musedock\Services\BlogPreviewHtml::transform($html, $locale ?? $baseLocale, $paths, $publicPaths, (string) preg_replace('/:\d+$/', '', (string) ($_SERVER['HTTP_HOST'] ?? '')));
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
                && !\Screenart\Musedock\Services\BotClassifier::classify($_SERVER['HTTP_USER_AGENT'] ?? '')['is_bot']) {
                $preview::touch((int) $post->id);
            }
        } catch (\Throwable $e) {
            error_log('BlogPreview: ' . get_class($e));
        }
        $this->previewHeaders(); // al final: nada de lo pintado puede haberlas cambiado

        return $html;
    }

    /**
     * Vista previa sin guardar desde el editor: $post ya lleva lo escrito (solo en memoria).
     * Igual que la vista previa por enlace: sin comentarios, sin anuncios, sin contar visitas.
     */
    public function renderUnsaved($post, ?int $tenantId): string
    {
        $GLOBALS['__request_lang'] = (string) ($post->base_locale ?: site_default_language());
        detectLanguage(true);
        $preview = \Screenart\Musedock\Services\BlogPreview::class;
        $preview::$rendering = true;
        try {
            $html = (string) $this->renderPost($post, $tenantId, true);
        } finally {
            $preview::$rendering = false;
        }
        $this->previewHeaders();

        return \Screenart\Musedock\Services\BlogPreviewHtml::clean($html);
    }

    /** strict-origin (y no no-referrer): YouTube y Vimeo necesitan el origen, y así no reciben el token. */
    private function previewHeaders(): void
    {
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
        header('Referrer-Policy: strict-origin');
    }

    /**
     * Pinta un artículo en el idioma de la petición. Común a la página pública y a la vista previa
     * (esta, sin comentarios, anterior/siguiente ni datos estructurados).
     */
    private function renderPost($post, ?int $tenantId, bool $preview = false)
    {
        // Detectar idioma y cargar traducción si existe
        $currentLang = detectLanguage();
        $translation = null;

        if ($post && $currentLang !== $post->base_locale) {
            $pdo = \Screenart\Musedock\Database::connect();
            $stmt = $pdo->prepare("
                SELECT * FROM blog_post_translations
                WHERE post_id = ? AND locale = ?
                LIMIT 1
            ");
            $stmt->execute([$post->id, $currentLang]);
            $translation = $stmt->fetch(\PDO::FETCH_OBJ);
        }

        // Preparar datos para la vista
        $displayData = new \stdClass();
        $displayData->title = $translation->title ?? $post->title;
        $displayData->content = $translation->content ?? $post->content;
        $displayData->excerpt = $translation->excerpt ?? $post->excerpt;
        $displayData->seo_title = $translation->seo_title ?? $post->seo_title;
        $displayData->seo_description = $translation->seo_description ?? $post->seo_description;
        $displayData->seo_keywords = $translation->seo_keywords ?? $post->seo_keywords;
        // The theme reads social/canonical fields from the post object.
        // Overlay the linked translation in memory without modifying the base article.
        foreach (['seo_image', 'canonical_url', 'robots_directive', 'twitter_title', 'twitter_description', 'twitter_image'] as $field) {
            $displayData->$field = $translation->$field ?? $post->$field;
            $post->$field = $displayData->$field;
        }
        // <title>, meta description y og:title también salen del objeto del post: sin esto, la
        // versión traducida mostraba el título SEO y la descripción del idioma base
        if ($translation) {
            foreach (['seo_title', 'seo_description', 'seo_keywords'] as $field) {
                $post->$field = $displayData->$field;
            }
            // Los temas pintan título, texto y extracto desde $post: en la versión traducida
            // salía el título en el idioma base y el cuerpo sin traducir (solo en memoria)
            foreach (['title', 'content', 'excerpt'] as $field) {
                if (!empty($translation->$field)) {
                    $post->$field = $translation->$field;
                }
            }
        }
        if ($preview && empty($post->published_at)) {
            $post->published_at = date('Y-m-d H:i:s'); // un borrador no tiene fecha: se enseña la de hoy (solo en memoria)
        }
        $displayData->featured_image = $post->featured_image;
        $displayData->published_at = $post->published_at;

        // Cargar categorías y tags del post para el frontend
        try {
            $post->categories = $post->categories();
            $post->tags = $post->tags();
            \Screenart\Musedock\Services\TagTranslation::apply($post->tags);
        } catch (\Throwable $e) {
            $post->categories = [];
            $post->tags = [];
        }

        // Cargar comentarios aprobados para el post
        $comments = [];
        $commentsCaptchaRequired = false;
        $commentsPrivacyUrl = legal_page_url(
            ['privacy', 'privacidad', 'politica-de-privacidad', 'politica-privacidad'],
            'privacy'
        );
        $commentsTermsUrl = legal_page_url(
            ['terms-and-conditions', 'terminos-y-condiciones', 'terminos-y-condiciones-de-uso', 'terminos', 'terms', 'condiciones-de-uso'],
            'terms-and-conditions'
        );
        // Sistema de comentarios apagado en el sitio: ninguna entrada los muestra (la plantilla lee $post->allow_comments)
        if ($preview || !BlogComment::commentsSystemEnabled()) {
            $post->allow_comments = 0;
        }
        if ($preview) {
            $post->canonical_url = null;
            $post->robots_directive = null;
            $post->show_views = 0;
        }
        if ((bool)($post->allow_comments ?? false)) {
            try {
                $comments = BlogComment::approvedForPost((int) $post->id, $tenantId, 300);
            } catch (\Throwable $e) {
                $comments = [];
            }

            try {
                $commentsCaptchaRequired = BlogComment::shouldRequireCaptcha($tenantId);
            } catch (\Throwable $e) {
                $commentsCaptchaRequired = false;
            }
        }

        // Obtener categorías para sidebar
        $categoriesQuery = BlogCategory::query()->whereRaw('deleted_at IS NULL');
        if ($tenantId !== null) {
            $categoriesQuery->where('tenant_id', $tenantId);
        } else {
            $categoriesQuery->whereRaw('(tenant_id IS NULL OR tenant_id = 0)');
        }
        $categories = $categoriesQuery->get();
        \Screenart\Musedock\Services\CategoryTranslation::apply($categories);
        \Screenart\Musedock\Services\CategoryTranslation::apply($post->categories ?? []);

        // Navegación prev/next (misma categoría de post_type: brief↔brief, post↔post)
        $prevPost = null;
        $nextPost = null;
        if (!$preview) try {
            $pdo = \Screenart\Musedock\Database::connect();
            $postType = $post->post_type ?? 'post';
            $tenantCondition = $tenantId !== null
                ? "AND tenant_id = " . intval($tenantId)
                : "AND (tenant_id IS NULL OR tenant_id = 0)";
            if ($postType === 'post' || $postType === '' || $postType === null) {
                $typeCondition = "AND (post_type = 'post' OR post_type IS NULL OR post_type = '')";
            } else {
                $typeCondition = "AND post_type = " . $pdo->quote($postType);
            }
            // Anterior y siguiente dentro de lo mismo: guías con guías, el resto con el resto (blog_sections)
            if ($sectionSlugs = blog_sections()) {
                $own = array_intersect(array_map(static fn ($c) => (string) ($c->slug ?? ''), (array) ($post->categories ?? [])), $sectionSlugs);
                $typeCondition .= $own === [] ? blog_sections_exclude_sql()
                    : " AND id IN (SELECT npc.post_id FROM blog_post_categories npc INNER JOIN blog_categories nc ON nc.id = npc.category_id WHERE nc.slug IN ('" . implode("','", $own) . "'))";
            }

            $pubAt = $post->published_at;
            if ($pubAt instanceof \DateTime || $pubAt instanceof \DateTimeInterface) {
                // Con microsegundos: sin ellos el propio artículo contaba como «posterior» a sí mismo
                $pubAt = $pubAt->format('Y-m-d H:i:s.u');
            }

            // Previous: post más reciente anterior al actual
            $stmt = $pdo->prepare("
                SELECT id, tenant_id, title, slug, base_locale, featured_image, post_type
                FROM blog_posts
                WHERE status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL
                  AND published_at < ? AND id <> ?
                  {$tenantCondition}
                  {$typeCondition}
                ORDER BY published_at DESC
                LIMIT 1
            ");
            $stmt->execute([$pubAt, (int) $post->id]);
            $prevPost = $stmt->fetch(\PDO::FETCH_OBJ) ?: null;

            // Next: post más antiguo posterior al actual
            $stmt = $pdo->prepare("
                SELECT id, tenant_id, title, slug, base_locale, featured_image, post_type
                FROM blog_posts
                WHERE status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL
                  AND published_at > ? AND id <> ?
                  {$tenantCondition}
                  {$typeCondition}
                ORDER BY published_at ASC
                LIMIT 1
            ");
            $stmt->execute([$pubAt, (int) $post->id]);
            $nextPost = $stmt->fetch(\PDO::FETCH_OBJ) ?: null;
            $this->localizeNeighbours([$prevPost, $nextPost]);
        } catch (\Throwable $e) {
            // Silently fail - navigation is non-critical
        }

        if (!$preview) {
            View::addGlobalData(['__jsonld_article' => $this->articleJsonLd($post, $displayData)]);
        }

        // Use docs template if post_type is 'docs'
        $templatePath = ($post->post_type ?? 'post') === 'docs' ? 'blog/single-docs' : 'blog/single';

        return View::renderTheme($templatePath, [
            'post' => $post,
            'translation' => $displayData,
            'categories' => $categories,
            'prevPost' => $prevPost,
            'nextPost' => $nextPost,
            'comments' => $comments,
            'commentsCount' => count($comments),
            'commentsCaptchaRequired' => $commentsCaptchaRequired,
            'commentsPrivacyUrl' => $commentsPrivacyUrl,
            'commentsTermsUrl' => $commentsTermsUrl,
        ]);
    }

    /**
     * «Anterior» y «Siguiente» en el idioma de la página: título traducido y dirección de esa versión.
     * Un artículo que no existe en ese idioma se queda como estaba.
     *
     * @param array<object|null> $posts
     */
    private function localizeNeighbours(array $posts): void
    {
        $posts = array_values(array_filter($posts));
        $lang = function_exists('detectLanguage') ? (string) detectLanguage() : '';
        if (!$posts || $lang === '') {
            return;
        }
        $pdo = \Screenart\Musedock\Database::connect();
        $paths = \Screenart\Musedock\Services\LanguageUrl::postPathsBatch($posts);
        foreach ($posts as $post) {
            $own = $paths[(int) $post->id] ?? [];
            if (count($own) < 2 || empty($own[$lang])) {
                continue;
            }
            $post->public_url = $own[$lang];
            if ($lang !== (string) ($post->base_locale ?: site_default_language())) {
                $q = $pdo->prepare('SELECT title FROM blog_post_translations WHERE post_id = ? AND locale = ? LIMIT 1');
                $q->execute([(int) $post->id, $lang]);
                $title = trim((string) $q->fetchColumn());
                if ($title !== '') {
                    $post->title = $title;
                }
            }
        }
    }

    /** Article + BreadcrumbList JSON-LD (passed as global data so layout <head> can use it) */
    private function articleJsonLd($post, object $displayData): string
    {
        $siteUrl = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
        $postUrl = $siteUrl . '/' . ltrim(blog_url($post->slug), '/');
        $siteName = function_exists('site_setting') ? site_setting('site_name', '') : '';
        $siteLogo = function_exists('site_setting') ? site_setting('site_logo', '') : '';
        $seoTitle = $displayData->seo_title ?: $displayData->title;
        $seoDesc = $displayData->seo_description ?: ($displayData->excerpt ?? mb_substr(strip_tags($displayData->content ?? ''), 0, 160));
        $pubDate = is_string($post->published_at) ? $post->published_at : (is_object($post->published_at) ? $post->published_at->format('c') : date('c'));
        $modDate = is_string($post->updated_at) ? $post->updated_at : (is_object($post->updated_at) ? $post->updated_at->format('c') : $pubDate);
        $postImage = !empty($post->featured_image) ? (str_starts_with($post->featured_image, 'http') ? $post->featured_image : $siteUrl . '/' . ltrim($post->featured_image, '/')) : '';

        // Author name: el MISMO que ve el lector en la firma del artículo (vista blog/single):
        // un post publicado por el superadmin dentro de un tenant se firma con el administrador raíz del tenant;
        // si no, con la cuenta del tipo que corresponda (admin, superadmin o user).
        $authorName = '';
        try {
            if (!empty($post->user_id)) {
                if (($post->user_type ?? '') === 'superadmin' && !empty($post->tenant_id)) {
                    $rootRow = \Screenart\Musedock\Database::query("SELECT name FROM admins WHERE tenant_id = ? AND is_root_admin = 1 LIMIT 1", [$post->tenant_id])->fetch(\PDO::FETCH_OBJ);
                    $authorName = $rootRow->name ?? '';
                }
                if ($authorName === '') {
                    $authorAcc = match ($post->user_type ?? 'admin') {
                        'superadmin' => \Screenart\Musedock\Models\SuperAdmin::find($post->user_id),
                        'admin' => \Screenart\Musedock\Models\Admin::find($post->user_id),
                        'user' => \Screenart\Musedock\Models\User::find($post->user_id),
                        default => null,
                    };
                    $authorName = trim((string) ($authorAcc->name ?? ''));
                }
            }
        } catch (\Throwable $e) {}
        // Sin nombre, o con el nombre del propio sitio: firma el medio (Organization), no una persona inventada.
        // Se compara sin mayúsculas, sin lo que va entre paréntesis y sin signos: «NYC Films Infest» y
        // «Films Infest (New York City)» son el mismo medio, no una persona.
        $ldNorm = static fn (string $s): string => str_replace('-', ' ', \Screenart\Musedock\Models\Admin::slugify((string) preg_replace('/\([^)]*\)/u', '', $s)));
        $nAuthor = $ldNorm($authorName);
        $nSite = $ldNorm((string) $siteName);
        // Firmas colectivas habituales en prensa («Redacción», «Staff»…): son el medio, no una persona.
        $authorIsOrg = $nAuthor === ''
            || preg_match('/^(redaccion|redaccio|redaction|redazione|redaktion|staff|equipo|equip|team|newsroom|editorial|editorial team|equipo editorial)( |$)/', $nAuthor) === 1
            || ($nSite !== '' && ($nAuthor === $nSite
                || (strlen($nSite) >= 5 && str_contains($nAuthor, $nSite))
                || (strlen($nAuthor) >= 5 && str_contains($nSite, $nAuthor))));
        if ($authorName === '') $authorName = $siteName;

        $articleLd = [
            '@type' => 'Article',
            'headline' => $seoTitle,
            'description' => trim($seoDesc),
            'url' => $postUrl,
            'datePublished' => $pubDate,
            'dateModified' => $modDate,
            'author' => ['@type' => $authorIsOrg ? 'Organization' : 'Person', 'name' => $authorName],
            'publisher' => ['@type' => 'Organization', 'name' => $siteName, 'url' => $siteUrl . '/'],
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $postUrl],
        ];
        // Si quien firma tiene la página pública de autor activada, el autor del JSON-LD apunta a ella.
        try {
            $ldAdminId = blog_author_admin_id($post);
            if ($ldAdminId !== null) {
                $ldAuthorPage = \Screenart\Musedock\Database::query("SELECT author_slug, author_page_enabled FROM admins WHERE id = ? LIMIT 1", [$ldAdminId])->fetch(\PDO::FETCH_OBJ);
                if ($ldAuthorPage && $ldAuthorPage->author_page_enabled && $ldAuthorPage->author_slug) {
                    $articleLd['author']['url'] = $siteUrl . blog_url($ldAuthorPage->author_slug, 'author');
                }
            }
        } catch (\Throwable $e) {}
        // Sindicación: una copia con canonical a otro dominio declara ese original como página
        // principal; un artículo derivado (source_url) cita la pieza en la que se basa.
        $canonExt = trim((string) ($post->canonical_url ?? ''));
        if ($canonExt !== '' && preg_match('#^https?://#i', $canonExt)) {
            $bareHost = fn ($h) => preg_replace('/^www\./', '', strtolower((string) $h));
            if ($bareHost(parse_url($canonExt, PHP_URL_HOST)) !== $bareHost(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0])) {
                $articleLd['url'] = $canonExt;
                $articleLd['mainEntityOfPage']['@id'] = $canonExt;
                $articleLd['isBasedOn'] = $canonExt;
            }
        }
        $sourceUrl = trim((string) ($post->source_url ?? ''));
        if ($sourceUrl !== '' && preg_match('#^https?://#i', $sourceUrl) && empty($articleLd['isBasedOn'])) {
            $articleLd['isBasedOn'] = $sourceUrl;
        }
        if ($postImage) $articleLd['image'] = $postImage;
        if ($siteLogo) $articleLd['publisher']['logo'] = ['@type' => 'ImageObject', 'url' => $siteUrl . '/' . ltrim(function_exists('public_file_url') ? public_file_url($siteLogo) : $siteLogo, '/')];

        // BreadcrumbList
        $breadcrumbs = [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => $siteName ?: 'Home', 'item' => $siteUrl . '/'],
            ],
        ];
        $pos = 2;
        $cats = $post->categories ?? [];
        if (is_object($cats) && method_exists($cats, 'toArray')) $cats = $cats->toArray();
        if (!empty($cats)) {
            $firstCat = is_array($cats) ? reset($cats) : $cats;
            if (is_object($firstCat)) {
                $catName = $firstCat->name ?? '';
                $catSlug = $firstCat->slug ?? '';
                if ($catName && $catSlug) {
                    $breadcrumbs['itemListElement'][] = ['@type' => 'ListItem', 'position' => $pos++, 'name' => $catName, 'item' => $siteUrl . '/category/' . $catSlug];
                }
            }
        }
        $breadcrumbs['itemListElement'][] = ['@type' => 'ListItem', 'position' => $pos, 'name' => $seoTitle];

        return (string) json_encode(['@context' => 'https://schema.org', '@graph' => [$articleLd, $breadcrumbs]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /**
     * Check if a post belongs to "docs" category or a child of it
     */
    private function isDocsPost($post, $tenantId): bool
    {
        $pdo = \Screenart\Musedock\Database::connect();
        // Find docs root category
        if ($tenantId) {
            $stmt = $pdo->prepare("SELECT id FROM blog_categories WHERE slug = 'docs' AND tenant_id = ? LIMIT 1");
            $stmt->execute([$tenantId]);
        } else {
            $stmt = $pdo->prepare("SELECT id FROM blog_categories WHERE slug = 'docs' AND tenant_id IS NULL LIMIT 1");
            $stmt->execute();
        }
        $docsRootId = $stmt->fetchColumn();
        if (!$docsRootId) return false;

        // Check if post belongs to docs root or any child
        $stmt = $pdo->prepare("
            SELECT 1 FROM blog_post_categories pc
            INNER JOIN blog_categories c ON c.id = pc.category_id
            WHERE pc.post_id = ? AND (c.id = ? OR c.parent_id = ?)
            LIMIT 1
        ");
        $stmt->execute([$post->id, $docsRootId, $docsRootId]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Docs index page — lists all docs sections and posts
     */
    public function docsIndex()
    {
        $tenantId = TenantManager::currentTenantId();
        $pdo = \Screenart\Musedock\Database::connect();
        $catTf = $tenantId ? "tenant_id = $tenantId" : "tenant_id IS NULL";
        $tf = $tenantId ? "p.tenant_id = $tenantId" : "p.tenant_id IS NULL";
        $sf = $tenantId ? "s.tenant_id = $tenantId" : "s.tenant_id IS NULL";

        // Índice por idioma (solo sitios con blog_language_lists=1): /docs en el idioma por defecto y /en/docs
        // en inglés, con solo las guías traducidas a ese idioma. null = el sitio no lo usa y todo va como siempre.
        $docsLang = $this->listLanguage(static fn (string $l): bool => \Screenart\Musedock\Services\LanguageUrl::siteHasPostsIn($l, true));
        $docsTranslated = $docsLang !== null && $docsLang !== site_default_language() && preg_match('/^[a-z]{2}$/', $docsLang) === 1;

        // 1. Load docs category tree (docs -> product -> section)
        $docsRootStmt = $pdo->query("SELECT id FROM blog_categories WHERE slug = 'docs' AND $catTf LIMIT 1");
        $docsRootId = (int)($docsRootStmt->fetchColumn() ?: 0);

        $allCategories = [];
        $catRowsStmt = $pdo->query("SELECT id, parent_id, name, slug, description, \"order\" FROM blog_categories WHERE $catTf");
        foreach ($catRowsStmt->fetchAll(\PDO::FETCH_OBJ) as $catRow) {
            $allCategories[(int)$catRow->id] = $catRow;
        }
        if ($docsTranslated) {
            \Screenart\Musedock\Services\CategoryTranslation::apply($allCategories, $docsLang);
        }

        $products = [];
        if ($docsRootId > 0) {
            $productRows = array_values(array_filter($allCategories, function ($c) use ($docsRootId) {
                return (int)($c->parent_id ?? 0) === $docsRootId;
            }));
            usort($productRows, function ($a, $b) {
                return (($a->order ?? 0) <=> ($b->order ?? 0));
            });

            foreach ($productRows as $prod) {
                $products[$prod->slug] = (object)[
                    'name' => $prod->name,
                    'description' => $prod->description ?: '',
                    'order' => $prod->order ?? 99,
                    'id' => (int)$prod->id,
                    'sections' => [],
                    'postCount' => 0
                ];

                $sectionRows = array_values(array_filter($allCategories, function ($c) use ($prod) {
                    return (int)($c->parent_id ?? 0) === (int)$prod->id;
                }));
                usort($sectionRows, function ($a, $b) {
                    return (($a->order ?? 0) <=> ($b->order ?? 0));
                });

                foreach ($sectionRows as $sec) {
                    $products[$prod->slug]->sections[$sec->slug] = (object)[
                        'name' => $sec->name,
                        'description' => $sec->description ?: '',
                        'posts' => []
                    ];
                }
            }
        }

        // 2. Load all published docs posts and assign to products/sections
        // Con índice por idioma: las guías traducidas salen con su título, extracto y URL en ese idioma; las que no
        // tienen traducción conservan el original (más abajo, un producto sin ninguna traducida se muestra entero en
        // el idioma original y uno con alguna traducida solo enseña las traducidas)
        $trJoin = $docsTranslated ? "LEFT JOIN blog_post_translations dt ON dt.post_id = p.id AND dt.locale = '{$docsLang}'" : '';
        $trHas = $docsTranslated ? '(CASE WHEN dt.id IS NOT NULL THEN 1 ELSE 0 END)' : '0';
        $trSlug = $docsTranslated ? 'AND s.locale IS NULL' : ''; // el prefijo sale de la ruta base, no de la traducida
        $trTitle = $docsTranslated ? 'COALESCE(dt.title, p.title)' : 'p.title';
        $trExcerpt = $docsTranslated ? 'COALESCE(dt.excerpt, p.excerpt)' : 'p.excerpt';
        $postStmt = $pdo->query("
            SELECT p.id, {$trTitle} AS title, p.slug, {$trExcerpt} AS excerpt, p.tenant_id, p.base_locale, {$trHas} AS has_tr,
                   c.id as cat_id,
                   c.slug as cat_slug, c.parent_id as cat_parent_id,
                   COALESCE(s.prefix, 'docs') as url_prefix
            FROM blog_posts p
            {$trJoin}
            LEFT JOIN blog_post_categories bpc ON bpc.post_id = p.id
            LEFT JOIN blog_categories c ON c.id = bpc.category_id
            LEFT JOIN slugs s ON s.reference_id = p.id AND s.module = 'blog' {$trSlug} AND $sf
            WHERE p.post_type = 'docs' AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND $tf
            ORDER BY {$trTitle} ASC
        ");
        $postRows = $postStmt->fetchAll(\PDO::FETCH_OBJ);

        $ensureProduct = function (string $key, string $name = '', int $order = 99) use (&$products): void {
            if (!isset($products[$key])) {
                $products[$key] = (object)[
                    'name' => $name !== '' ? $name : ucfirst($key),
                    'description' => '',
                    'order' => $order,
                    'id' => 0,
                    'sections' => [],
                    'postCount' => 0
                ];
            }
        };

        $guessProduct = function ($row): ?array {
            $catSlug = strtolower((string)($row->cat_slug ?? ''));
            $postSlug = strtolower((string)($row->slug ?? ''));
            $title = strtolower((string)($row->title ?? ''));

            if ($catSlug === 'cms' || strpos($postSlug, 'cms') !== false || strpos($title, 'cms') !== false) {
                return ['key' => 'cms', 'name' => 'MuseDock CMS', 'order' => 1];
            }
            if ($catSlug === 'panel' || strpos($postSlug, 'panel') !== false || strpos($title, 'panel') !== false) {
                return ['key' => 'panel', 'name' => 'MuseDock Panel', 'order' => 2];
            }
            if ($catSlug === 'portal' || strpos($postSlug, 'portal') !== false || strpos($title, 'portal') !== false) {
                return ['key' => 'portal', 'name' => 'MuseDock Portal', 'order' => 3];
            }

            return null;
        };

        $resolveDocsPath = function (int $catId) use ($docsRootId, $allCategories): ?array {
            if ($docsRootId <= 0 || $catId <= 0 || !isset($allCategories[$catId])) return null;

            $chain = [];
            $cursor = $catId;
            $guard = 0;
            while ($cursor > 0 && isset($allCategories[$cursor]) && $guard++ < 50) {
                $node = $allCategories[$cursor];
                $chain[] = $node;
                if ((int)$node->id === $docsRootId) {
                    break;
                }
                $cursor = (int)($node->parent_id ?? 0);
            }

            if (empty($chain) || (int)end($chain)->id !== $docsRootId) return null;
            $chain = array_reverse($chain); // docs -> product -> section -> ...
            $productNode = $chain[1] ?? null;
            if (!$productNode) return null;

            return [
                'product' => $productNode,
                'section' => $chain[2] ?? null,
            ];
        };

        $rowsByPost = [];
        foreach ($postRows as $row) {
            $rowsByPost[(int)$row->id][] = $row;
        }

        foreach ($rowsByPost as $postId => $rows) {
            $primary = $rows[0];
            $postObj = (object)[
                'title' => $primary->title,
                'slug' => $primary->slug,
                'url' => '/' . $primary->url_prefix . '/' . $primary->slug,
                'translated' => $docsTranslated && (int) $primary->has_tr === 1,
            ];
            if ($postObj->translated) {
                // URL de la guía en ese idioma (/en/docs/slug-traducido)
                try {
                    $paths = \Screenart\Musedock\Services\LanguageUrl::postPaths((object)[
                        'id' => (int) $postId, 'tenant_id' => $primary->tenant_id, 'slug' => $primary->slug, 'base_locale' => $primary->base_locale,
                    ]);
                    if (isset($paths[$docsLang])) {
                        $postObj->url = $paths[$docsLang];
                    }
                } catch (\Throwable $e) {
                    error_log('Docs index language URL: ' . $e->getMessage());
                }
            }

            $chosenPath = null;
            foreach ($rows as $r) {
                $path = $resolveDocsPath((int)($r->cat_id ?? 0));
                if (!$path) continue;
                $chosenPath = $path;
                // Prefer a path with explicit section when available.
                if ($path['section']) break;
            }

            $assigned = false;
            if ($chosenPath) {
                $productNode = $chosenPath['product'];
                $sectionNode = $chosenPath['section'];

                $productKey = (string)($productNode->slug ?: ('product-' . (int)$productNode->id));
                $ensureProduct($productKey, (string)$productNode->name, (int)($productNode->order ?? 99));

                $sectionKey = '_root';
                if ($sectionNode) {
                    $sectionKey = (string)($sectionNode->slug ?: ('section-' . (int)$sectionNode->id));
                }
                if (!isset($products[$productKey]->sections[$sectionKey])) {
                    $products[$productKey]->sections[$sectionKey] = (object)[
                        'name' => $sectionNode ? (string)$sectionNode->name : '',
                        'description' => $sectionNode ? (string)($sectionNode->description ?? '') : '',
                        'posts' => []
                    ];
                }
                $products[$productKey]->sections[$sectionKey]->posts[] = $postObj;
                $products[$productKey]->postCount++;
                $assigned = true;
            }

            // Fallback by slug/title to recover old seeded docs with wrong categories.
            if (!$assigned) {
                $guessed = $guessProduct($primary);
                if ($guessed) {
                    $ensureProduct($guessed['key'], $guessed['name'], $guessed['order']);
                    $products[$guessed['key']]->sections['_root'] = $products[$guessed['key']]->sections['_root']
                        ?? (object)['name' => '', 'description' => '', 'posts' => []];
                    $products[$guessed['key']]->sections['_root']->posts[] = $postObj;
                    $products[$guessed['key']]->postCount++;
                    $assigned = true;
                }
            }

            if (!$assigned) {
                if (!isset($products['_general'])) {
                    $products['_general'] = (object)['name' => 'General', 'description' => '', 'order' => 999, 'id' => 0, 'sections' => [], 'postCount' => 0];
                }
                $products['_general']->sections['_root'] = $products['_general']->sections['_root'] ?? (object)['name' => '', 'description' => '', 'posts' => []];
                $products['_general']->sections['_root']->posts[] = $postObj;
                $products['_general']->postCount++;
            }
        }

        // 2b. Índice traducido: un producto con alguna guía traducida enseña solo las traducidas; uno sin ninguna
        // se muestra con sus guías en el idioma original (marcado para avisarlo en la tarjeta)
        if ($docsTranslated) {
            foreach ($products as $prod) {
                $anyTranslated = false;
                foreach ($prod->sections as $sec) {
                    foreach ($sec->posts as $pp) {
                        if (!empty($pp->translated)) {
                            $anyTranslated = true;
                            break 2;
                        }
                    }
                }
                if ($anyTranslated) {
                    $prod->postCount = 0;
                    foreach ($prod->sections as $sk => $sec) {
                        $sec->posts = array_values(array_filter($sec->posts, static fn ($pp): bool => !empty($pp->translated)));
                        if (!$sec->posts) {
                            unset($prod->sections[$sk]);
                            continue;
                        }
                        $prod->postCount += count($sec->posts);
                    }
                } elseif ($prod->postCount > 0) {
                    $prod->fallback = true;
                }
            }
        }

        // 3. Normalize section post ordering for deterministic entry links.
        // Priority: explicit intro doc first, license docs always last.
        foreach ($products as $productSlug => $product) {
            foreach ($product->sections as $sectionSlug => $section) {
                if (empty($section->posts) || !is_array($section->posts)) {
                    continue;
                }
                usort($section->posts, function ($a, $b) use ($productSlug) {
                    $aTitle = mb_strtolower(trim((string)($a->title ?? '')));
                    $bTitle = mb_strtolower(trim((string)($b->title ?? '')));
                    $aSlug = mb_strtolower(trim((string)($a->slug ?? '')));
                    $bSlug = mb_strtolower(trim((string)($b->slug ?? '')));

                    $rank = static function (string $title, string $slug, string $product): int {
                        // Product explicit intro has top priority.
                        if ($product === 'cms' && $slug === 'introduccion-musedock-cms') return -1000;
                        if ($product === 'panel' && $slug === 'introduccion-musedock-panel') return -1000;
                        if ($product === 'portal' && $slug === 'musedock-portal-proximamente') return -1000;

                        // Generic intro/start docs.
                        if (
                            str_starts_with($title, 'introducción') ||
                            str_starts_with($title, 'introduccion') ||
                            str_contains($slug, 'introduccion') ||
                            str_contains($slug, 'getting-started') ||
                            str_contains($slug, 'primeros-pasos') ||
                            str_contains($title, 'primeros pasos')
                        ) {
                            return -100;
                        }

                        // Keep license docs at the bottom.
                        if (str_starts_with($title, 'licencia') || str_starts_with($slug, 'licencia-')) {
                            return 100;
                        }

                        return 0;
                    };

                    $aRank = $rank($aTitle, $aSlug, (string)$productSlug);
                    $bRank = $rank($bTitle, $bSlug, (string)$productSlug);
                    if ($aRank !== $bRank) {
                        return $aRank <=> $bRank;
                    }

                    return $aTitle <=> $bTitle;
                });
            }
        }

        return View::renderTheme('blog/docs-index', [
            'products' => $products,
            'totalDocs' => count($rowsByPost),
            'docsLang' => $docsLang,
        ]);
    }

    /** Listado de una categoría con dirección propia (ajuste blog_sections): la ruta es el slug de la categoría. */
    public function section()
    {
        // LanguageUrl::handleRequest() ya quitó el prefijo de idioma
        return $this->category(trim((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/'));
    }

    /**
     * Posts por categoría
     */
    public function category($slug)
    {
        $tenantId = TenantManager::currentTenantId();

        // Categoría con dirección propia (blog_sections): /category/guides → /guides, también en cada idioma
        if (in_array($slug, blog_sections(), true) && !headers_sent()
            && str_starts_with((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH), '/category/')) {
            $qs = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_QUERY);
            $lang = (string) \Screenart\Musedock\Services\LanguageUrl::prefixLanguage();
            header('Location: ' . (preg_match('/^[a-z]{2}(-[a-z]{2})?$/iD', $lang) ? '/' . strtolower($lang) : '') . '/' . $slug . ($qs !== '' ? '?' . $qs : ''), true, 301);
            exit;
        }

        // Buscar categoría
        $categoryQuery = BlogCategory::where('slug', $slug)->whereRaw('deleted_at IS NULL');
        if ($tenantId !== null) {
            $categoryQuery->where('tenant_id', $tenantId);
        } else {
            $categoryQuery->whereRaw('(tenant_id IS NULL OR tenant_id = 0)');
        }
        $category = $categoryQuery->first();

        if (!$category) {
            http_response_code(404);
            return View::renderTheme('404', []);
        }

        // Obtener número de posts por página desde settings
        $postsPerPage = (int) tenant_setting('posts_per_page', setting('posts_per_page', 10));
        if (($category->slug ?? '') === 'brief') {
            $postsPerPage = max(1, min(100, (int) tenant_setting('briefs_per_page', $postsPerPage)));
        }
        $currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
        $offset = ($currentPage - 1) * $postsPerPage;

        // Listado por idioma (null = el sitio no lo usa y todo va como siempre)
        $join = 'INNER JOIN blog_post_categories lpc ON lpc.post_id = p.id';
        $where = ' AND lpc.category_id = ?';
        $listLang = $this->listLanguage(fn (string $l): bool => $this->languagePosts($l, $tenantId, 1, 0, $join, $where, [$category->id])[1] > 0);
        if ($listLang !== null) {
            [$posts, $totalPosts] = $this->languagePosts($listLang, $tenantId, $postsPerPage, $offset, $join, $where, [$category->id]);
            $this->loadPostTaxonomy($posts);
            \Screenart\Musedock\Services\CategoryTranslation::apply([$category]);
            return View::renderTheme('blog/category', [
                'category' => $category,
                'posts' => $posts,
                'pagination' => [
                    'current_page' => $currentPage,
                    'total_pages' => ceil($totalPosts / $postsPerPage),
                    'total_posts' => $totalPosts,
                    'per_page' => $postsPerPage,
                ],
            ]);
        }

        // Obtener posts de esta categoría mediante la tabla pivot
        $pdo = \Screenart\Musedock\Database::connect();

        // Contar total de posts en esta categoría
        $countSql = "SELECT COUNT(DISTINCT p.id) as total
                     FROM blog_posts p
                     INNER JOIN blog_post_categories pc ON p.id = pc.post_id
                     WHERE pc.category_id = ? AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL";
        if ($tenantId !== null) {
            $countSql .= " AND p.tenant_id = ?";
            $countStmt = $pdo->prepare($countSql);
            $countStmt->execute([$category->id, $tenantId]);
        } else {
            $countSql .= " AND (p.tenant_id IS NULL OR p.tenant_id = 0)";
            $countStmt = $pdo->prepare($countSql);
            $countStmt->execute([$category->id]);
        }
        $totalPosts = (int)$countStmt->fetchColumn();
        $totalPages = ceil($totalPosts / $postsPerPage);

        // Obtener posts con paginación
        $sql = "SELECT p.*,
                       COALESCE(pt.title, p.title) as title,
                       COALESCE(pt.excerpt, p.excerpt) as excerpt,
                       COALESCE(pt.content, p.content) as content
                FROM blog_posts p
                INNER JOIN blog_post_categories pc ON p.id = pc.post_id
                LEFT JOIN blog_post_translations pt ON p.id = pt.post_id AND pt.locale = ?
                WHERE pc.category_id = ? AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL";
        if ($tenantId !== null) {
            $sql .= " AND p.tenant_id = ?";
        } else {
            $sql .= " AND (p.tenant_id IS NULL OR p.tenant_id = 0)";
        }
        $sql .= " ORDER BY p.published_at DESC LIMIT " . (int)$postsPerPage . " OFFSET " . (int)$offset;

        $currentLang = detectLanguage();
        $stmt = $pdo->prepare($sql);
        if ($tenantId !== null) {
            $stmt->execute([$currentLang, $category->id, $tenantId]);
        } else {
            $stmt->execute([$currentLang, $category->id]);
        }
        $posts = $stmt->fetchAll(\PDO::FETCH_OBJ);

        // Cargar categorías y etiquetas de cada post en batch
        $this->loadPostTaxonomy($posts);

        // Preparar datos de paginación
        $pagination = [
            'current_page' => $currentPage,
            'total_pages' => $totalPages,
            'total_posts' => $totalPosts,
            'per_page' => $postsPerPage,
        ];

        return View::renderTheme('blog/category', [
            'category' => $category,
            'posts' => $posts,
            'pagination' => $pagination
        ]);
    }

    /**
     * Posts por etiqueta
     */
    public function tag($slug)
    {
        $tenantId = TenantManager::currentTenantId();

        // Buscar etiqueta
        $tagQuery = BlogTag::where('slug', $slug)->whereRaw('deleted_at IS NULL');
        if ($tenantId !== null) {
            $tagQuery->where('tenant_id', $tenantId);
        } else {
            $tagQuery->whereRaw('(tenant_id IS NULL OR tenant_id = 0)');
        }
        $tag = $tagQuery->first();

        if (!$tag) {
            http_response_code(404);
            return View::renderTheme('404', []);
        }

        \Screenart\Musedock\Services\TagTranslation::apply([$tag]);

        // Obtener número de posts por página desde settings
        $postsPerPage = (int) tenant_setting('posts_per_page', setting('posts_per_page', 10));
        $currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
        $offset = ($currentPage - 1) * $postsPerPage;

        // Listado por idioma (null = el sitio no lo usa y todo va como siempre)
        $join = 'INNER JOIN blog_post_tags lpt ON lpt.post_id = p.id';
        $where = ' AND lpt.tag_id = ?';
        $listLang = $this->listLanguage(fn (string $l): bool => $this->languagePosts($l, $tenantId, 1, 0, $join, $where, [$tag->id])[1] > 0);
        if ($listLang !== null) {
            [$posts, $totalPosts] = $this->languagePosts($listLang, $tenantId, $postsPerPage, $offset, $join, $where, [$tag->id]);
            $this->loadPostTaxonomy($posts);
            $this->fillTagDescription($tag, $posts);
            return View::renderTheme('blog/tag', [
                'tag' => $tag,
                'posts' => $posts,
                'pagination' => [
                    'current_page' => $currentPage,
                    'total_pages' => ceil($totalPosts / $postsPerPage),
                    'total_posts' => $totalPosts,
                    'per_page' => $postsPerPage,
                ],
            ]);
        }

        // Obtener posts con esta etiqueta mediante la tabla pivot
        $pdo = \Screenart\Musedock\Database::connect();

        // Contar total de posts con esta etiqueta
        $countSql = "SELECT COUNT(DISTINCT p.id) as total
                     FROM blog_posts p
                     INNER JOIN blog_post_tags pt ON p.id = pt.post_id
                     WHERE pt.tag_id = ? AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL";
        if ($tenantId !== null) {
            $countSql .= " AND p.tenant_id = ?";
            $countStmt = $pdo->prepare($countSql);
            $countStmt->execute([$tag->id, $tenantId]);
        } else {
            $countSql .= " AND (p.tenant_id IS NULL OR p.tenant_id = 0)";
            $countStmt = $pdo->prepare($countSql);
            $countStmt->execute([$tag->id]);
        }
        $totalPosts = (int)$countStmt->fetchColumn();
        $totalPages = ceil($totalPosts / $postsPerPage);

        // Obtener posts con paginación
        $sql = "SELECT p.*,
                       COALESCE(ptr.title, p.title) as title,
                       COALESCE(ptr.excerpt, p.excerpt) as excerpt,
                       COALESCE(ptr.content, p.content) as content
                FROM blog_posts p
                INNER JOIN blog_post_tags ppt ON p.id = ppt.post_id
                LEFT JOIN blog_post_translations ptr ON p.id = ptr.post_id AND ptr.locale = ?
                WHERE ppt.tag_id = ? AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL";
        if ($tenantId !== null) {
            $sql .= " AND p.tenant_id = ?";
        } else {
            $sql .= " AND (p.tenant_id IS NULL OR p.tenant_id = 0)";
        }
        $sql .= " ORDER BY p.published_at DESC LIMIT " . (int)$postsPerPage . " OFFSET " . (int)$offset;

        $currentLang = detectLanguage();
        $stmt = $pdo->prepare($sql);
        if ($tenantId !== null) {
            $stmt->execute([$currentLang, $tag->id, $tenantId]);
        } else {
            $stmt->execute([$currentLang, $tag->id]);
        }
        $posts = $stmt->fetchAll(\PDO::FETCH_OBJ);

        // Cargar categorías y etiquetas de cada post en batch
        $this->loadPostTaxonomy($posts);

        // Preparar datos de paginación
        $pagination = [
            'current_page' => $currentPage,
            'total_pages' => $totalPages,
            'total_posts' => $totalPosts,
            'per_page' => $postsPerPage,
        ];

        $this->fillTagDescription($tag, $posts);

        return View::renderTheme('blog/tag', [
            'tag' => $tag,
            'posts' => $posts,
            'pagination' => $pagination
        ]);
    }

    /**
     * Descripción para buscadores de una etiqueta sin descripción propia (solo para pintar, no se guarda).
     * Sin esto todas las etiquetas salían con la descripción genérica del sitio. Con un artículo:
     * su título y su entradilla; con varios: el nombre de la etiqueta y los títulos más recientes.
     * Va en el idioma que se está viendo (los títulos ya llegan traducidos).
     */
    private function fillTagDescription(object $tag, array $posts): void
    {
        if (trim(strip_tags((string) ($tag->description ?? ''))) !== '' || !$posts) {
            return;
        }
        $clean = static fn ($s): string => trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $s), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        $titles = [];
        foreach (array_slice($posts, 0, 4) as $p) {
            $t = $clean(is_array($p) ? ($p['title'] ?? '') : ($p->title ?? ''));
            if ($t !== '') {
                $titles[] = $t;
            }
        }
        if (!$titles) {
            return;
        }
        if (count($posts) === 1) {
            $first = $posts[0];
            $excerpt = $clean(is_array($first) ? ($first['excerpt'] ?? '') : ($first->excerpt ?? ''));
            $desc = $titles[0] . ($excerpt !== '' && $excerpt !== $titles[0] ? '. ' . $excerpt : '');
        } else {
            $desc = $clean($tag->name ?? '') . ': ' . implode(' · ', $titles);
        }
        if (mb_strlen($desc) > 160) {
            $desc = rtrim(mb_substr($desc, 0, 157), " ,.;:·-") . '…';
        }
        $tag->description = $desc;
    }

    /**
     * Posts por autor
     */
    public function author($slug)
    {
        $tenantId = TenantManager::currentTenantId();
        $pdo = \Screenart\Musedock\Database::connect();

        // Buscar autor por slug
        $authorSql = "SELECT id, name, avatar, bio, social_twitter, social_linkedin, social_github, social_website, author_slug, author_page_enabled, tenant_id, is_root_admin FROM admins WHERE author_slug = ?";
        if ($tenantId !== null) {
            $authorSql .= " AND tenant_id = ?";
            $authorStmt = $pdo->prepare($authorSql);
            $authorStmt->execute([$slug, $tenantId]);
        } else {
            $authorSql .= " AND (tenant_id IS NULL OR tenant_id = 0)";
            $authorStmt = $pdo->prepare($authorSql);
            $authorStmt->execute([$slug]);
        }
        $author = $authorStmt->fetch(\PDO::FETCH_OBJ);

        // Si no existe o página desactivada → redirect a home
        if (!$author || !$author->author_page_enabled) {
            header('Location: /');
            exit;
        }

        // Paginación
        $postsPerPage = (int) tenant_setting('posts_per_page', setting('posts_per_page', 10));
        $currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
        $offset = ($currentPage - 1) * $postsPerPage;

        // Listado por idioma (null = el sitio no lo usa y todo va como siempre)
        // El administrador raíz de un tenant también firma lo que publica el superadmin dentro de ese tenant
        // (es la firma que ve el lector en el artículo), así que su página de autor lo incluye.
        $authorIsRoot = $tenantId !== null && !empty($author->is_root_admin);
        $authorOr = $authorIsRoot ? " OR p.user_type = 'superadmin'" : '';
        $where = " AND ((p.user_id = ? AND p.user_type = 'admin')" . $authorOr . ")";
        $listLang = $this->listLanguage(fn (string $l): bool => $this->languagePosts($l, $tenantId, 1, 0, '', $where, [$author->id])[1] > 0);
        if ($listLang !== null) {
            [$posts, $totalPosts] = $this->languagePosts($listLang, $tenantId, $postsPerPage, $offset, '', $where, [$author->id]);
            $this->loadPostTaxonomy($posts);
            return View::renderTheme('blog/author', [
                'author' => $author,
                'posts' => $posts,
                'pagination' => [
                    'current_page' => $currentPage,
                    'total_pages' => ceil($totalPosts / $postsPerPage),
                    'total_posts' => $totalPosts,
                    'per_page' => $postsPerPage,
                ],
            ]);
        }

        // Contar posts del autor
        $countSql = "SELECT COUNT(*) as total FROM blog_posts WHERE ((user_id = ? AND user_type = 'admin')" . ($authorIsRoot ? " OR user_type = 'superadmin'" : '') . ") AND status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL";
        if ($tenantId !== null) {
            $countSql .= " AND tenant_id = ?";
            $countStmt = $pdo->prepare($countSql);
            $countStmt->execute([$author->id, $tenantId]);
        } else {
            $countSql .= " AND (tenant_id IS NULL OR tenant_id = 0)";
            $countStmt = $pdo->prepare($countSql);
            $countStmt->execute([$author->id]);
        }
        $totalPosts = (int)$countStmt->fetchColumn();
        $totalPages = ceil($totalPosts / $postsPerPage);

        // Obtener posts con traducción
        $currentLang = detectLanguage();
        $sql = "SELECT p.*,
                       COALESCE(pt.title, p.title) as title,
                       COALESCE(pt.excerpt, p.excerpt) as excerpt,
                       COALESCE(pt.content, p.content) as content
                FROM blog_posts p
                LEFT JOIN blog_post_translations pt ON p.id = pt.post_id AND pt.locale = ?
                WHERE ((p.user_id = ? AND p.user_type = 'admin')" . $authorOr . ") AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL";
        if ($tenantId !== null) {
            $sql .= " AND p.tenant_id = ?";
        } else {
            $sql .= " AND (p.tenant_id IS NULL OR p.tenant_id = 0)";
        }
        $sql .= " ORDER BY p.published_at DESC LIMIT " . (int)$postsPerPage . " OFFSET " . (int)$offset;

        $stmt = $pdo->prepare($sql);
        if ($tenantId !== null) {
            $stmt->execute([$currentLang, $author->id, $tenantId]);
        } else {
            $stmt->execute([$currentLang, $author->id]);
        }
        $posts = $stmt->fetchAll(\PDO::FETCH_OBJ);

        $pagination = [
            'current_page' => $currentPage,
            'total_pages' => $totalPages,
            'total_posts' => $totalPosts,
            'per_page' => $postsPerPage,
        ];

        return View::renderTheme('blog/author', [
            'author' => $author,
            'posts' => $posts,
            'pagination' => $pagination
        ]);
    }

    /**
     * Listado de todas las categorías
     */
    public function categories()
    {
        $tenantId = TenantManager::currentTenantId();
        $pdo = \Screenart\Musedock\Database::connect();

        // Obtener categorías con conteo de posts publicados
        $sql = "SELECT c.*, COUNT(DISTINCT p.id) as post_count
                FROM blog_categories c
                LEFT JOIN blog_post_categories pc ON c.id = pc.category_id
                LEFT JOIN blog_posts p ON pc.post_id = p.id AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL";
        if ($tenantId !== null) {
            $sql .= " WHERE c.tenant_id = ?";
        } else {
            $sql .= " WHERE (c.tenant_id IS NULL OR c.tenant_id = 0)";
        }
        $sql .= " AND c.deleted_at IS NULL GROUP BY c.id ORDER BY c.name ASC";

        $stmt = $pdo->prepare($sql);
        if ($tenantId !== null) {
            $stmt->execute([$tenantId]);
        } else {
            $stmt->execute();
        }
        $categories = $stmt->fetchAll(\PDO::FETCH_OBJ);
        \Screenart\Musedock\Services\CategoryTranslation::apply($categories);

        return View::renderTheme('blog/categories', [
            'categories' => $categories
        ]);
    }

    /**
     * Listado de todas las etiquetas
     */
    public function tags()
    {
        $tenantId = TenantManager::currentTenantId();
        $pdo = \Screenart\Musedock\Database::connect();

        // Obtener tags con conteo de posts publicados
        $sql = "SELECT t.*, COUNT(DISTINCT p.id) as post_count
                FROM blog_tags t
                LEFT JOIN blog_post_tags pt ON t.id = pt.tag_id
                LEFT JOIN blog_posts p ON pt.post_id = p.id AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL";
        if ($tenantId !== null) {
            $sql .= " WHERE t.tenant_id = ?";
        } else {
            $sql .= " WHERE (t.tenant_id IS NULL OR t.tenant_id = 0)";
        }
        $sql .= " AND t.deleted_at IS NULL GROUP BY t.id ORDER BY t.name ASC";

        $stmt = $pdo->prepare($sql);
        if ($tenantId !== null) {
            $stmt->execute([$tenantId]);
        } else {
            $stmt->execute();
        }
        $tags = $stmt->fetchAll(\PDO::FETCH_OBJ);
        \Screenart\Musedock\Services\TagTranslation::apply($tags);

        return View::renderTheme('blog/tags', [
            'tags' => $tags
        ]);
    }
}
