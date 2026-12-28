<?php

namespace Screenart\Musedock\Controllers\Frontend;

use Screenart\Musedock\Services\TenantManager;


use Screenart\Musedock\View;
use Screenart\Musedock\Models\Page;
use Screenart\Musedock\Models\PageTranslation;
use Screenart\Musedock\Database;
use Screenart\Musedock\Models\PageMeta; // AÑADIDO para poder usar PageMeta

class HomeController
{
    /**
     * Muestra la página de inicio configurada o un contenido por defecto.
     */
    public function index()
    {
        error_log("HomeController: Accediendo a index()");

        // Obtener tenant actual para usar la función de settings correcta
        $tenantId = \Screenart\Musedock\Services\TenantManager::currentTenantId();

        // Verificar configuración de lectura (usar tenant_setting si hay tenant activo)
        if ($tenantId !== null) {
            $showOnFront = tenant_setting('show_on_front', 'posts');
            $pageOnFront = tenant_setting('page_on_front', '');
            $postOnFront = tenant_setting('post_on_front', '');
        } else {
            $showOnFront = setting('show_on_front', 'posts');
            $pageOnFront = setting('page_on_front', '');
            $postOnFront = setting('post_on_front', '');
        }

        error_log("HomeController: show_on_front = {$showOnFront}, page_on_front = {$pageOnFront}, post_on_front = {$postOnFront}");

        // Si está configurado para mostrar posts, redirigir al blog
        if ($showOnFront === 'posts') {
            error_log("HomeController: Mostrando últimas entradas del blog");
            return $this->showLatestPosts();
        }

        // Si está configurado para mostrar una página estática
        if ($showOnFront === 'page' && !empty($pageOnFront)) {
            error_log("HomeController: Mostrando página estática ID: {$pageOnFront}");
            return $this->showStaticPage($pageOnFront, true);
        }

        // Si está configurado para mostrar un post estático
        if ($showOnFront === 'post' && !empty($postOnFront)) {
            error_log("HomeController: Mostrando post estático ID: {$postOnFront}");
            return $this->showStaticPost($postOnFront);
        }

        // Fallback: buscar página marcada como homepage (comportamiento legacy)
        $homepage = null;
        $homepageData = null;

        try {
            error_log("HomeController: Intentando buscar homepage para tenant_id: " . ($tenantId ?? 'NULL (master)'));

            // Query con filtro correcto por tenant
            if ($tenantId !== null) {
                $result = Database::query(
                    "SELECT * FROM pages WHERE is_homepage = :is_home AND status = :status AND tenant_id = :tenant_id LIMIT 1",
                    [':is_home' => 1, ':status' => 'published', ':tenant_id' => $tenantId]
                );
            } else {
                $result = Database::query(
                    "SELECT * FROM pages WHERE is_homepage = :is_home AND status = :status AND tenant_id IS NULL LIMIT 1",
                    [':is_home' => 1, ':status' => 'published']
                );
            }

            $homepageData = $result->fetch(\PDO::FETCH_ASSOC);
            error_log("HomeController: Datos crudos encontrados: " . ($homepageData ? json_encode(['id' => $homepageData['id']]) : 'NO'));

            if ($homepageData) {
                $homepage = new Page($homepageData);
                error_log("HomeController: Objeto Page instanciado, ID: {$homepage->id}");
            }

        } catch (\Throwable $e) {
            error_log("HomeController: ¡ERROR FATAL AL BUSCAR/INSTANCIAR HOMEPAGE!: " . $e->getMessage());
            $homepage = null;
        }

        if ($homepage instanceof Page && (int)($homepage->tenant_id??0)===(int)(TenantManager::currentTenantId()??0) && ($homepage->visibility??'public')==='public' && self::isPublicationDue($homepage->published_at)) {
            $currentLocale = detectLanguage();
            $translation = $homepage->translation($currentLocale);

            $displayData = new \stdClass();
            $displayData->title = $translation->title ?? $homepage->title;

            // NO procesar shortcodes aquí, dejar que las vistas lo hagan con apply_filters('the_content')
            $displayData->content = $translation->content ?? $homepage->content ?? '';

            $displayData->seo_title = $translation->seo_title ?? $homepage->seo_title;
            $displayData->seo_description = $translation->seo_description ?? $homepage->seo_description;
            $displayData->seo_keywords = $translation->seo_keywords ?? $homepage->seo_keywords;
            $displayData->seo_image = $translation->seo_image ?? $homepage->seo_image;
            $displayData->canonical_url = $translation->canonical_url ?? $homepage->canonical_url;
            $displayData->robots_directive = $translation->robots_directive ?? $homepage->robots_directive;
            $displayData->twitter_title = $translation->twitter_title ?? $homepage->twitter_title;
            $displayData->twitter_description = $translation->twitter_description ?? $homepage->twitter_description;
            $displayData->twitter_image = $translation->twitter_image ?? $homepage->twitter_image;

            // === NUEVO: Obtener plantilla asignada ===
            $templateName = PageMeta::getMeta($homepage->id, 'page_template', 'page.blade.php');
            $templateName = resolve_page_template($templateName);
            // ========================================

            // === NUEVO: Cargar personalizaciones de página ===
            $pageCustomizations = $this->loadPageCustomizations($homepage->id);
            // ================================================

            try {
                \Screenart\Musedock\Services\Editorial\PagePresenter::apply($homepage,$displayData);
                return View::renderTheme($templateName, [
                    'page' => $homepage,
                    'translation' => $displayData,
                    'customizations' => $pageCustomizations
                ]);
            } catch (\Exception $e) {
                error_log("HomeController: Error al renderizar vista '{$templateName}': " . $e->getMessage());
                http_response_code(500);
                return "Error al cargar página (template '{$templateName}' ausente).";
            }
        } else {
            error_log("HomeController: No se encontró homepage para este dominio.");
            http_response_code(404);

            // Obtener favicon configurado
            $favicon = setting('site_favicon', '/assets/superadmin/img/favicon.ico');

            // Mostrar mensaje simple sin fallback de contenido
            return "<!DOCTYPE html>
<html lang=\"es\">
<head>
    <meta charset=\"UTF-8\">
    <meta name=\"viewport\" content=\"width=device-width, initial-scale=1.0\">
    <link rel=\"icon\" type=\"image/x-icon\" href=\"" . htmlspecialchars($favicon) . "\">
    <title>Sitio en construcción - " . setting('site_name', 'MuseDock') . "</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif; display: flex; align-items: center; justify-content: center; min-height: 100vh; margin: 0; background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); }
        .container { text-align: center; padding: 3rem; background: white; border-radius: 16px; box-shadow: 0 20px 60px rgba(0,0,0,0.3); max-width: 500px; margin: 1rem; }
        h1 { color: #333; margin-bottom: 1rem; font-size: 1.75rem; }
        p { color: #666; margin: 0.5rem 0; line-height: 1.6; }
        .logo { font-size: 4rem; margin-bottom: 1.5rem; }
        .hint { background: #fff3cd; border: 1px solid #ffc107; border-radius: 8px; padding: 1rem; margin-top: 1.5rem; }
        .hint p { color: #856404; font-size: 0.9rem; margin: 0; }
        .hint strong { color: #664d03; }
    </style>
</head>
<body>
    <div class=\"container\">
        <div class=\"logo\">🚧</div>
        <h1>Sitio en construcción</h1>
        <p>Este dominio aún no tiene una página de inicio configurada.</p>
        <div class=\"hint\">
            <p><strong>¿Eres el administrador?</strong></p>
            <p>Accede al panel de administración, crea una página y márcala como <strong>\"Página de inicio\"</strong> en la configuración de la página.</p>
        </div>
    </div>
</body>
</html>";
        }
    }

    /**
     * Carga todas las personalizaciones de página desde la tabla page_meta y la tabla pages
     *
     * @param int $pageId ID de la página
     * @return object Objeto con todas las personalizaciones
     */
    private function loadPageCustomizations($pageId)
    {
        // Crear un objeto para almacenar las personalizaciones
        $customizations = new \stdClass();

        // Obtener la página para acceder a los datos de la tabla directamente
        $page = Page::find($pageId);

        // === Opciones del slider ===
        // Para show_slider, verificar primero en page_meta y luego en la tabla pages
        $show_slider_meta = PageMeta::getMeta($pageId, 'show_slider', null);
        $show_slider_value = ($show_slider_meta !== null) ? $show_slider_meta : ($page->show_slider ?? 0);

        // Forzar a booleano estricto para asegurar comparación correcta en la vista
        $customizations->show_slider = ($show_slider_value == 1 || $show_slider_value === true || $show_slider_value === "1") ? true : false;

        // Para hide_title, similar a show_slider
        $hide_title_meta = PageMeta::getMeta($pageId, 'hide_title', null);
        $hide_title_value = ($hide_title_meta !== null) ? $hide_title_meta : ($page->hide_title ?? 0);
        $customizations->hide_title = ($hide_title_value == 1 || $hide_title_value === true || $hide_title_value === "1") ? true : false;

        // Otras opciones
        $customizations->slider_image = PageMeta::getMeta($pageId, 'slider_image', null);
        if (empty($customizations->slider_image)) {
            $customizations->slider_image = $page->slider_image ?? 'themes/default/img/hero/contact_hero.jpg';
        }

        $customizations->slider_title = PageMeta::getMeta($pageId, 'slider_title', null);
        if (empty($customizations->slider_title)) {
            $customizations->slider_title = $page->slider_title;
        }

        $customizations->slider_content = PageMeta::getMeta($pageId, 'slider_content', null);
        if (empty($customizations->slider_content)) {
            $customizations->slider_content = $page->slider_content;
        }

        $customizations->slider_button_text = PageMeta::getMeta($pageId, 'slider_button_text', null);
        $customizations->slider_button_url = PageMeta::getMeta($pageId, 'slider_button_url', '#');

        $customizations->container_class = PageMeta::getMeta($pageId, 'container_class', 'container py-4');
        $customizations->content_class = PageMeta::getMeta($pageId, 'content_class', 'page-content-wrapper');

        return $customizations;
    }

    /**
     * ¿La portada de la página 1 sale de la lista de artículos? (1 = sí, se pide uno más).
     * - forum, frame, notebook y score: siempre toman el primero de la lista.
     * - journal y atelier: toman el «Principal del hero» si lo hay; solo sale de la lista si no hay
     *   principal o si el principal está entre los primeros posts_per_page + 1 artículos.
     * Los tenants con plantilla propia del listado (themes/tenant_X/…/blog/index) quedan fuera.
     */
    private function autoHomeLeadExtra(?int $tenantId, int $postsPerPage): int
    {
        try {
            $layout = (string) themeOption('blog.blog_layout', 'grid');
            $always = ['forum', 'frame', 'notebook', 'score'];
            $primaryAware = ['journal', 'atelier'];
            if (!in_array($layout, $always, true) && !in_array($layout, $primaryAware, true)) return 0;
            if ($tenantId && is_file(APP_ROOT . "/themes/tenant_{$tenantId}/" . get_active_theme_slug() . '/views/blog/index.blade.php')) return 0;
            if (in_array($layout, $always, true)) return 1;

            $lang = function_exists('blog_language_lists_enabled') && blog_language_lists_enabled() && function_exists('detectLanguage') ? detectLanguage() : null;
            $primary = \Screenart\Musedock\Services\BlogHeroService::primary($tenantId, $lang);
            if (!$primary) return 1;

            $pdo = Database::connect();
            $scope = $tenantId !== null ? 'tenant_id = ' . (int) $tenantId : 'tenant_id IS NULL';
            $ids = $pdo->query("SELECT id FROM blog_posts WHERE status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL AND {$scope} AND COALESCE(post_type, 'post') != 'brief'" . blog_sections_exclude_sql() . " ORDER BY published_at DESC LIMIT " . ((int) $postsPerPage + 1))->fetchAll(\PDO::FETCH_COLUMN);
            return in_array((int) $primary->id, array_map('intval', $ids), true) ? 1 : 0;
        } catch (\Throwable $e) {
            error_log('HomeController autoHomeLeadExtra: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Id del «Principal del hero» si el diseño lo pone como portada en TODAS las páginas (newspaper).
     * 0 si no aplica (otro diseño, sin principal o plantilla propia del tenant).
     */
    private function pinnedHeroId(?int $tenantId): int
    {
        try {
            if ((string) themeOption('blog.blog_layout', 'grid') !== 'newspaper') return 0;
            if ($tenantId && is_file(APP_ROOT . "/themes/tenant_{$tenantId}/" . get_active_theme_slug() . '/views/blog/index.blade.php')) return 0;
            $lang = function_exists('blog_language_lists_enabled') && blog_language_lists_enabled() && function_exists('detectLanguage') ? detectLanguage() : null;
            $primary = \Screenart\Musedock\Services\BlogHeroService::primary($tenantId, $lang);
            return $primary ? (int) $primary->id : 0;
        } catch (\Throwable $e) {
            error_log('HomeController pinnedHeroId: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Muestra las últimas entradas del blog en la página de inicio
     */
    private function showLatestPosts()
    {
        // Obtener número de posts por página desde settings del tenant
        $postsPerPage = (int) tenant_setting('posts_per_page', setting('posts_per_page', 10));

        // Obtener página actual
        $currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
        $offset = ($currentPage - 1) * $postsPerPage;
        // Obtener tenant actual
        $tenantId = \Screenart\Musedock\Services\TenantManager::currentTenantId();

        // Portada que sale de la lista: los diseños que sacan un artículo de la lista como portada en la
        // página 1 (forum, frame, journal…) piden uno más en esa página, para que se vean portada +
        // posts_per_page tarjetas en todas las páginas y ninguna se salte ni repita artículos.
        // Ajuste «home_lead_extra»: 1 = siempre, 0 = nunca, sin ajuste = automático según el diseño.
        $leadSetting = (string) tenant_setting('home_lead_extra', 'auto');
        $leadExtra = $leadSetting === '1' ? 1 : ($leadSetting === '0' ? 0 : $this->autoHomeLeadExtra($tenantId, $postsPerPage));
        $pageLimit = $postsPerPage;
        if ($leadExtra) {
            $pageLimit = $currentPage === 1 ? $postsPerPage + 1 : $postsPerPage;
            $offset = $currentPage === 1 ? 0 : ($currentPage - 1) * $postsPerPage + 1;
        }

        // Portada fija en todas las páginas (diseño newspaper con «Principal del hero»): se aparta de la
        // lista y cada página pide uno menos, así todas muestran portada + las mismas tarjetas debajo.
        $pinSql = $sectionSql = blog_sections_exclude_sql(); // secciones con dirección propia: fuera de la portada
        if (!$leadExtra && ($pinnedId = $this->pinnedHeroId($tenantId))) {
            $pinSql = $sectionSql . ' AND id <> ' . (int) $pinnedId;
            $pageLimit = max(1, $postsPerPage - 1);
            $offset = ($currentPage - 1) * $pageLimit;
        }

        try {
            $pdo = Database::connect();

            // Contar total de posts (excluir briefs)
            if ($tenantId !== null) {
                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM blog_posts WHERE status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL AND tenant_id = ? AND COALESCE(post_type, 'post') != 'brief'{$pinSql}");
                $countStmt->execute([$tenantId]);
            } else {
                $countStmt = $pdo->prepare("SELECT COUNT(*) FROM blog_posts WHERE status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL AND tenant_id IS NULL AND COALESCE(post_type, 'post') != 'brief'{$pinSql}");
                $countStmt->execute([]);
            }
            $totalPosts = $countStmt->fetchColumn();
            $totalPages = $leadExtra ? max(1, (int) ceil(max(0, $totalPosts - 1) / $postsPerPage)) : ($pinSql !== $sectionSql ? max(1, (int) ceil($totalPosts / $pageLimit)) : ceil($totalPosts / $postsPerPage));

            // Query para obtener posts publicados con paginación (excluir briefs)
            if ($tenantId !== null) {
                $stmt = $pdo->prepare("
                    SELECT * FROM blog_posts
                    WHERE status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL AND tenant_id = ? AND COALESCE(post_type, 'post') != 'brief'{$pinSql}
                    ORDER BY published_at DESC
                    LIMIT {$pageLimit} OFFSET {$offset}
                ");
                $stmt->execute([$tenantId]);
            } else {
                $stmt = $pdo->prepare("
                    SELECT * FROM blog_posts
                    WHERE status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL AND tenant_id IS NULL AND COALESCE(post_type, 'post') != 'brief'{$pinSql}
                    ORDER BY published_at DESC
                    LIMIT {$pageLimit} OFFSET {$offset}
                ");
                $stmt->execute([]);
            }

            $posts = $stmt->fetchAll(\PDO::FETCH_OBJ);

            // Portada en otro idioma (/en/, /es/): cada artículo con su traducción a ese idioma si la tiene
            // (título, extracto y enlace a esa versión); si no, en su idioma original
            try {
                $homeLang = function_exists('detectLanguage') ? detectLanguage() : null;
                if ($homeLang && $posts && count(\Screenart\Musedock\Services\LanguageUrl::activeLanguages()) > 1) {
                    $trStmt = $pdo->prepare('SELECT title, excerpt, content FROM blog_post_translations WHERE post_id = ? AND locale = ? LIMIT 1');
                    foreach ($posts as $p) {
                        $base = (string) ($p->base_locale ?: site_default_language());
                        if ($base !== $homeLang) {
                            $trStmt->execute([(int) $p->id, $homeLang]);
                            if ($tr = $trStmt->fetch(\PDO::FETCH_OBJ)) {
                                foreach (['title', 'excerpt', 'content'] as $f) {
                                    if (!empty($tr->$f)) $p->$f = $tr->$f;
                                }
                            }
                        }
                        $paths = \Screenart\Musedock\Services\LanguageUrl::postPaths($p);
                        if (isset($paths[$homeLang])) {
                            $p->public_url = $paths[$homeLang];
                        } elseif (isset($paths[$base])) {
                            $p->public_url = $paths[$base];
                        }
                    }
                }
            } catch (\Throwable $e) {
                error_log('Home language posts: ' . $e->getMessage());
            }

            // Obtener categorías para el sidebar
            $categoriesStmt = $pdo->query("SELECT * FROM blog_categories ORDER BY name ASC");
            $categories = $categoriesStmt->fetchAll(\PDO::FETCH_OBJ);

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
                if ($tenantId !== null) {
                    $bStmt = $pdo->prepare("SELECT * FROM blog_posts WHERE status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL AND post_type = 'brief' AND tenant_id = ? ORDER BY published_at DESC LIMIT " . (int)$briefsCount);
                    $bStmt->execute([$tenantId]);
                } else {
                    $bStmt = $pdo->prepare("SELECT * FROM blog_posts WHERE status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL AND post_type = 'brief' AND tenant_id IS NULL ORDER BY published_at DESC LIMIT " . (int)$briefsCount);
                    $bStmt->execute([]);
                }
                $briefs = $bStmt->fetchAll(\PDO::FETCH_OBJ);
            }

            return View::renderTheme('blog.index', [
                'posts' => $posts,
                'categories' => $categories,
                'pagination' => $pagination,
                'is_home' => true,
                'briefs' => $briefs,
                'showBriefs' => $showBriefs && $showBriefs !== '0',
            ]);

        } catch (\Exception $e) {
            error_log("HomeController: Error al cargar posts: " . $e->getMessage());
            return "Error al cargar el blog.";
        }
    }

    /**
     * Acepta las fechas ya convertidas por el modelo y las fechas de texto.
     */
    private static function isPublicationDue($publishedAt): bool
    {
        if (empty($publishedAt)) return true;
        if ($publishedAt instanceof \DateTimeInterface) {
            $timestamp = $publishedAt->getTimestamp();
        } elseif (is_string($publishedAt)) {
            $timestamp = strtotime($publishedAt);
        } else {
            return false;
        }
        return $timestamp !== false && $timestamp <= time();
    }

    /**
     * La portada configurada no se puede mostrar (papelera, borrador, privada, programada o inexistente).
     * El visitante ve el 404 normal del sitio (sin datos internos). Un administrador de ESTE sitio con la
     * sesión abierta ve además un aviso con el motivo y dónde corregirlo.
     */
    private static function homepageUnavailable($page): string
    {
        http_response_code(404);
        header('X-Robots-Tag: noindex');

        $html = '';
        try {
            $html = (string) View::renderTheme('404');
        } catch (\Throwable $e) {
            $html = '';
        }
        if ($html === '') {
            $html = '<!DOCTYPE html><html><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">'
                  . '<title>404</title></head><body style="font-family:sans-serif;text-align:center;padding:4rem 1rem">'
                  . '<h1>404</h1><p>Página no encontrada</p><p><a href="/">Ir al inicio</a></p></body></html>';
        }

        try {
            $admin = $_SESSION['admin'] ?? null;
            $tenantId = (int) (TenantManager::currentTenantId() ?? 0);
            if (!is_array($admin) || empty($admin['id']) || $tenantId === 0 || (int) ($admin['tenant_id'] ?? 0) !== $tenantId) {
                return $html;
            }

            $en = function_exists('detectLanguage') && detectLanguage() === 'en';
            $fix = admin_url('pages');
            if (!$page || (int) ($page->tenant_id ?? 0) !== $tenantId) {
                $why = $en ? 'the page set as homepage no longer exists' : 'la página configurada como portada ya no existe';
            } elseif (($page->status ?? '') === 'trash') {
                $why = $en ? 'it is in the trash' : 'está en la papelera';
                $fix = admin_url('pages/trash');
            } elseif (($page->status ?? '') !== 'published') {
                $why = $en ? 'it is not published (draft)' : 'no está publicada (borrador)';
            } elseif (($page->visibility ?? 'public') !== 'public') {
                $why = $en ? 'it is not public' : 'no es pública';
            } elseif (!self::isPublicationDue($page->published_at)) {
                $ts = $page->published_at instanceof \DateTimeInterface ? $page->published_at->getTimestamp() : strtotime((string) $page->published_at);
                $when = $ts ? gmdate('d/m/Y H:i', $ts) . ' UTC' : '';
                $why = $en ? "it is scheduled for {$when} (site time is UTC)" : "está programada para el {$when} (la hora del sitio es UTC)";
            } else {
                $why = $en ? 'unknown reason' : 'motivo desconocido';
            }

            $title = $en ? 'Only you can see this notice: your homepage is not being displayed.' : 'Solo tú ves este aviso: tu portada no se está mostrando.';
            $reasonLbl = $en ? 'Reason' : 'Motivo';
            $hint = $en ? 'Fix it in Pages: restore or publish it (leave the publish date empty to publish now) and set it as the homepage.'
                        : 'Corrígelo en Páginas: restáurala o publícala (deja vacía la fecha de publicación para publicar ya) y márcala como portada.';
            $btn = $en ? 'Go to Pages' : 'Ir a Páginas';
            $fixUrl = htmlspecialchars($fix, ENT_QUOTES, 'UTF-8');
            $banner = '<div style="position:fixed;left:0;right:0;top:0;z-index:2147483647;background:#fff3cd;color:#664d03;'
                    . 'border-bottom:2px solid #ffda6a;padding:12px 16px;font:15px/1.45 -apple-system,Segoe UI,Roboto,sans-serif;text-align:center">'
                    . '<strong>' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</strong> '
                    . htmlspecialchars($reasonLbl, ENT_QUOTES, 'UTF-8') . ': ' . htmlspecialchars($why, ENT_QUOTES, 'UTF-8') . '. '
                    . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8')
                    . ' <a href="' . $fixUrl . '" style="color:#664d03;font-weight:700;text-decoration:underline">' . htmlspecialchars($btn, ENT_QUOTES, 'UTF-8') . '</a></div>';

            header('Cache-Control: no-store, private');
            $out = preg_replace('/<body[^>]*>/i', '$0' . $banner, $html, 1, $n);
            return ($n && is_string($out)) ? $out : $banner . $html;
        } catch (\Throwable $e) {
            return $html;
        }
    }

    /** Muestra una página estática específica como página de inicio. */
    private function showStaticPage($pageId, bool $isFrontPage = false)
    {
        try {
            $page = Page::find($pageId);

            if (!$page || $page->status !== 'published' || (int)($page->tenant_id??0)!==(int)(TenantManager::currentTenantId()??0) || ($page->visibility??'public')!=='public' || !self::isPublicationDue($page->published_at)) {
                error_log("HomeController: Página ID {$pageId} no encontrada o no publicada");
                return self::homepageUnavailable($page ?: null);
            }

            $currentLocale = detectLanguage();
            $translation = $page->translation($currentLocale);

            $displayData = new \stdClass();
            $displayData->title = $translation->title ?? $page->title;
            $displayData->content = $translation->content ?? $page->content ?? '';
            $displayData->seo_title = $translation->seo_title ?? $page->seo_title;
            $displayData->seo_description = $translation->seo_description ?? $page->seo_description;
            $displayData->seo_keywords = $translation->seo_keywords ?? $page->seo_keywords;
            $displayData->seo_image = $translation->seo_image ?? $page->seo_image;
            $displayData->canonical_url = $translation->canonical_url ?? $page->canonical_url;
            $displayData->robots_directive = $translation->robots_directive ?? $page->robots_directive;
            $displayData->twitter_title = $translation->twitter_title ?? $page->twitter_title;
            $displayData->twitter_description = $translation->twitter_description ?? $page->twitter_description;
            $displayData->twitter_image = $translation->twitter_image ?? $page->twitter_image;

            // Obtener plantilla asignada (si hay una personalizada, usarla incluso en homepage)
            $assignedTemplate = resolve_page_template(PageMeta::getMeta($page->id, 'page_template', 'page.blade.php'));

            if ($assignedTemplate !== 'page' && $assignedTemplate !== '') {
                // Custom template assigned — use it
                $templateName = $assignedTemplate;
            } elseif ($isFrontPage) {
                // Default template + front page — use "home" if it exists
                $templateName = 'home';
            } else {
                $templateName = $assignedTemplate;
            }

            // Cargar personalizaciones de página
            $pageCustomizations = $this->loadPageCustomizations($page->id);

            \Screenart\Musedock\Services\Editorial\PagePresenter::apply($page,$displayData);
            return View::renderTheme($templateName, [
                'page' => $page,
                'translation' => $displayData,
                'customizations' => $pageCustomizations,
                'isFrontPage' => $isFrontPage,
            ]);

        } catch (\Exception $e) {
            error_log("HomeController: Error al cargar página estática: " . $e->getMessage());
            return "Error al cargar la página.";
        }
    }

    /**
     * Muestra un post de blog específico como página de inicio
     */
    private function showStaticPost($postId)
    {
        try {
            $pdo = Database::connect();
            $tenantId = \Screenart\Musedock\Services\TenantManager::currentTenantId();

            // Obtener el post
            $stmt = $pdo->prepare("SELECT * FROM blog_posts WHERE id = ? AND status = 'published' AND deleted_at IS NULL AND COALESCE(tenant_id, 0) = ?");
            $stmt->bindValue(1, (int) $postId, \PDO::PARAM_INT);
            $stmt->bindValue(2, (int) ($tenantId ?? 0), \PDO::PARAM_INT);
            $stmt->execute();
            $post = $stmt->fetch(\PDO::FETCH_OBJ);

            if (!$post) {
                error_log("HomeController: Post ID {$postId} no encontrado o no publicado");
                http_response_code(404);
                return "Post no encontrado";
            }

            // Privado o con contraseña: la misma protección que en su propia página
            if (!\Screenart\Musedock\Services\BlogAccess::guard(['id' => (int) $post->id, 'tenant_id' => $post->tenant_id, 'visibility' => $post->visibility, 'password' => $post->password, 'user_id' => $post->user_id, 'user_type' => $post->user_type])) {
                return;
            }

            // Detectar idioma y cargar traducción si existe
            $currentLocale = detectLanguage();
            $translationStmt = $pdo->prepare("
                SELECT * FROM blog_post_translations
                WHERE post_id = ? AND locale = ?
            ");
            $translationStmt->execute([$post->id, $currentLocale]);
            $translation = $translationStmt->fetch(\PDO::FETCH_OBJ);

            // Preparar datos de visualización
            $displayData = new \stdClass();
            $displayData->title = $translation->title ?? $post->title;
            $displayData->content = $translation->content ?? $post->content;
            $displayData->excerpt = $translation->excerpt ?? $post->excerpt;
            $displayData->seo_title = $translation->seo_title ?? $post->seo_title ?? $post->title;
            $displayData->seo_description = $translation->seo_description ?? $post->seo_description ?? $post->excerpt;
            $displayData->seo_keywords = $translation->seo_keywords ?? $post->seo_keywords;
            $displayData->seo_image = $translation->seo_image ?? $post->seo_image ?? $post->featured_image;
            $displayData->hide_featured_image = $post->hide_featured_image;
            $displayData->featured_image = $post->featured_image;
            $displayData->published_at = $post->published_at;

            // Obtener categorías del post
            $stmt = $pdo->prepare("
                SELECT c.* FROM blog_categories c
                INNER JOIN blog_post_categories pc ON c.id = pc.category_id
                WHERE pc.post_id = ?
            ");
            $stmt->execute([$postId]);
            $categories = $stmt->fetchAll(\PDO::FETCH_OBJ);

            // Obtener la plantilla seleccionada o usar la predeterminada (page = ancho completo)
            $template = $post->template ?? 'page';
            if (!is_string($template) || !is_safe_template_name($template)) {
                $template = 'page';
            }

            // Determinar la ruta de la plantilla (igual lógica que BlogController)
            if (strpos($template, 'template-sidebar-') === 0 || $template === 'page') {
                $templatePath = $template;
            } else {
                $templatePath = 'blog/' . $template;
            }

            // Renderizar vista usando la misma lógica que el BlogController
            return View::renderTheme($templatePath, [
                'post' => $post,
                'translation' => $displayData,
                'categories' => $categories,
            ]);

        } catch (\Exception $e) {
            error_log("HomeController: Error al cargar post estático: " . $e->getMessage());
            return "Error al cargar el post.";
        }
    }
}
