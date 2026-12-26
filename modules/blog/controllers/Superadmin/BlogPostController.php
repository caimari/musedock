<?php

namespace Blog\Controllers\Superadmin;

use Screenart\Musedock\View;
use Blog\Models\BlogPost;
use Blog\Models\BlogPostMeta;
use Blog\Models\BlogCategory;
use Blog\Models\BlogTag;
use Blog\Models\BlogPostTranslation;
use Screenart\Musedock\Models\SuperAdmin;
use Screenart\Musedock\Services\SlugService;
use Blog\Requests\BlogPostRequest;
use Screenart\Musedock\Database;
use Carbon\Carbon;
use Screenart\Musedock\Helpers\FileUploadValidator;
use Screenart\Musedock\Cache\HtmlCache;

class BlogPostController
{
    use \Blog\Traits\CrossPublisherScope;
    /**
     * Verificar si el usuario actual tiene un permiso específico
     * Si no lo tiene, redirige con mensaje de error
     */
    private function checkPermission(string $permission): void
    {
        if (!userCan($permission)) {
            flash('error', __('blog.post.error_no_permission'));
            header('Location: /musedock/dashboard');
            exit;
        }
    }

    public function index()
    {
        $this->checkPermission('blog.view');
        // Capturamos parámetros de búsqueda y paginación
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';

        // Obtener registros por página (10 por defecto, -1 para todos)
        $perPage = isset($_GET['perPage']) ? intval($_GET['perPage']) : 25;
        $currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;

        // Capturar parámetros de ordenamiento (por defecto: fecha de publicación DESC)
        $orderBy = isset($_GET['orderby']) ? $_GET['orderby'] : 'published_at';
        $order = isset($_GET['order']) ? (strtoupper($_GET['order']) === 'ASC' ? 'ASC' : 'DESC') : 'DESC';

        // Validar columnas permitidas para ordenamiento
        $allowedColumns = ['title', 'status', 'published_at', 'created_at', 'updated_at', 'view_count'];
        if (!in_array($orderBy, $allowedColumns)) {
            $orderBy = 'title';
        }

        // Resolver scope: mine, group:{id}, tenant:{id}
        $scope = $this->resolveTenantScope();

        // Consulta de los posts
        if ($scope['mode'] === 'mine') {
            $query = BlogPost::query()
                ->whereNull('tenant_id')
                ->whereRaw("(status != ? OR status IS NULL)", ['trash'])
                ->orderBy($orderBy, $order);
        } else {
            $query = BlogPost::query()
                ->whereIn('tenant_id', $scope['tenantIds'])
                ->whereRaw("(status != ? OR status IS NULL)", ['trash'])
                ->orderBy($orderBy, $order);
        }

        // Aplicar búsqueda si existe
        if (!empty($search)) {
            $searchTerm = "%{$search}%";
            $query->whereRaw("
                (title LIKE ? OR slug LIKE ? OR content LIKE ?)
            ", [$searchTerm, $searchTerm, $searchTerm]);
        }

        // Si queremos todos los registros
        if ($perPage == -1) {
            $posts = $query->get();
            $pagination = [
                'total' => count($posts),
                'per_page' => count($posts),
                'current_page' => 1,
                'last_page' => 1,
                'from' => 1,
                'to' => count($posts),
                'items' => $posts
            ];
        } else {
            // Paginamos con el número solicitado
            $pagination = $query->paginate($perPage, $currentPage);
            $posts = $pagination['items'] ?? [];
        }

        // Procesamos los objetos BlogPost y cargamos datos adicionales
        $processedPosts = [];

        // Cargar datos de visibilidad y categorías
        try {
            $pdo = Database::connect();

            foreach ($posts as $postData) {
                // Si ya es instancia de BlogPost, no reconstruir desde (array)$obj (pierde atributos)
                $post = ($postData instanceof BlogPost) ? $postData : new BlogPost((array) $postData);

                // Cargar visibilidad
                $stmt = $pdo->prepare("SELECT visibility FROM blog_posts WHERE id = ? LIMIT 1");
                $stmt->execute([$post->id]);
                $result = $stmt->fetch(\PDO::FETCH_ASSOC);

                if ($result && isset($result['visibility'])) {
                    $post->visibility = $result['visibility'];
                }

                // Precargar categorías para el index
                try {
                    $post->categories = $post->categories();
                } catch (\Throwable $e) {
                    $post->categories = [];
                }

                $processedPosts[] = $post;
            }
        } catch (\Exception $e) {
            // Si falla la consulta, usar los datos originales
            error_log("Error al cargar datos adicionales: " . $e->getMessage());
            $processedPosts = array_map(fn($row) => ($row instanceof BlogPost) ? $row : new BlogPost((array) $row), $posts);
        }

        // Precargamos autores
        $authors = [];
        foreach ($processedPosts as $post) {
            $userId = $post->user_id ?? null;
            if ($userId && !isset($authors[$userId])) {
                try {
                    $authors[$userId] = method_exists($post, 'getAuthor') ? $post->getAuthor() : SuperAdmin::find($userId);
                } catch (\Throwable $e) {
                    $authors[$userId] = SuperAdmin::find($userId);
                }
            }
        }

        // Mapa de tenants para mostrar dominio en la columna "Sitio"
        $tenantMap = ($scope['mode'] !== 'mine') ? $this->buildTenantMap($scope['tenantIds']) : [];

        // Detect which tenants have active Instagram connections
        // (used to show Instagram publish button in superadmin view)
        $tenantsWithInstagram = [];
        if (!empty($scope['tenantIds'])) {
            try {
                $pdo = Database::connect();
                $placeholders = implode(',', array_fill(0, count($scope['tenantIds']), '?'));
                $stmt = $pdo->prepare("
                    SELECT DISTINCT tenant_id FROM instagram_connections
                    WHERE tenant_id IN ({$placeholders})
                      AND is_active = 1
                      AND (token_expires_at IS NULL OR token_expires_at > NOW())
                    UNION
                    SELECT s.tenant_id FROM social_account_sites s INNER JOIN instagram_connections c ON c.id = s.connection_id
                    WHERE s.tenant_id IN ({$placeholders}) AND c.is_active = 1
                ");
                $stmt->execute(array_merge(array_values($scope['tenantIds']), array_values($scope['tenantIds'])));
                $tenantsWithInstagram = array_map('intval', array_column($stmt->fetchAll(\PDO::FETCH_ASSOC), 'tenant_id'));
            } catch (\Exception $e) {
                // Table may not exist; ignore
            }
        }

        // Renderizamos la vista
        return View::renderSuperadmin('blog.posts.index', array_merge([
            'title'                => 'Listado de posts del blog',
            'posts'                => $processedPosts,
            'authors'              => $authors,
            'search'               => $search,
            'pagination'           => $pagination,
            'orderBy'              => $orderBy,
            'order'                => $order,
            'scope'                => $scope,
            'tenantMap'            => $tenantMap,
            'tenantsWithInstagram' => $tenantsWithInstagram,
        ], $this->getCrossPublisherFilterData()));
    }

    public function create()
    {
        $this->checkPermission('blog.create');

        // Detectar si se crea post para un tenant específico
        $targetTenantId = null;
        $targetTenant = null;
        $targetTenantPrefix = null;
        if (!empty($_GET['tenant_id']) && is_cross_publisher_active()) {
            $tenantId = (int) $_GET['tenant_id'];
            $pdo = Database::connect();
            $stmt = $pdo->prepare("SELECT id, name, domain FROM tenants WHERE id = ? AND group_id IS NOT NULL AND is_client_domain = 0");
            $stmt->execute([$tenantId]);
            $targetTenant = $stmt->fetch(\PDO::FETCH_OBJ);
            if ($targetTenant) {
                $targetTenantId = $targetTenant->id;
                $targetTenantPrefix = $this->getTenantBlogPrefixForScope($targetTenantId);
            }
        }

        // Cargar categorías/tags del tenant o globales
        if ($targetTenantId) {
            $categories = BlogCategory::where('tenant_id', $targetTenantId)->orderBy('name', 'ASC')->get();
            $tags = BlogTag::where('tenant_id', $targetTenantId)->orderBy('name', 'ASC')->get();
        } else {
            $categories = BlogCategory::whereRaw('(tenant_id IS NULL OR tenant_id = 0)')->orderBy('name', 'ASC')->get();
            $tags = BlogTag::whereRaw('(tenant_id IS NULL OR tenant_id = 0)')->orderBy('name', 'ASC')->get();
        }

        // Obtener plantillas disponibles
        $availableTemplates = get_blog_templates();
        $currentTemplate = 'template-sidebar-right';

        return View::renderSuperadmin('blog.posts.create', [
            'title' => 'Crear Post',
            'post'  => new BlogPost(),
            'categories' => $categories,
            'tags' => $tags,
            'isNew' => true,
            'baseUrl' => $_SERVER['HTTP_HOST'],
            'availableTemplates' => $availableTemplates,
            'currentTemplate' => $currentTemplate,
            'targetTenantId' => $targetTenantId,
            'targetTenant' => $targetTenant,
            'targetTenantPrefix' => $targetTenantPrefix,
        ]);
    }

    public function store()
    {
        $this->checkPermission('blog.create');
        $data = $_POST;
        unset($data['_token'], $data['_csrf']);

        // Detectar si se crea post para un tenant específico
        $targetTenantId = null;
        if (!empty($data['target_tenant_id']) && is_cross_publisher_active()) {
            $targetTenantId = (int) $data['target_tenant_id'];
        }
        unset($data['target_tenant_id'], $data['tenant_id']);

        // Seteamos otros valores automáticos
        $data['user_id'] = $_SESSION['super_admin']['id'] ?? null;
        $data['user_type'] = 'superadmin';

        // Tipo de post (post o brief)
        $data['post_type'] = in_array($data['post_type'] ?? 'post', ['post', 'brief', 'docs']) ? $data['post_type'] : 'post';

        // Manejo de checkboxes
        $data['show_hero'] = isset($data['show_hero']) ? 1 : 0;
        $data['allow_comments'] = isset($data['allow_comments']) ? 1 : 0;
        $data['show_views'] = isset($data['show_views']) ? 1 : 0;
        if (array_key_exists('featured_image_position', $data)) $data['featured_image_position'] = \Screenart\Musedock\Services\CardImagePosition::sanitize($data['featured_image_position']);
        $data['featured'] = (isset($data['featured']) || !empty($data['hero_primary'])) ? 1 : 0;
        unset($data['hero_primary'], $data['hero_primary_control']);
        $data['hide_featured_image'] = isset($data['hide_featured_image']) ? 1 : 0;
        $data['hide_title'] = isset($data['hide_title']) ? 1 : 0;

        // Manejo de visibilidad (con valor por defecto)
        $data['visibility'] = $data['visibility'] ?? 'public';

        // Validar que visibility sea uno de los valores permitidos
        if (!in_array($data['visibility'], ['public', 'private', 'password'])) {
            $data['visibility'] = 'public';
        }

        // Procesar la subida de imagen destacada si existe
        if ($_FILES && isset($_FILES['featured_image']) && $_FILES['featured_image']['error'] == 0) {
            $uploadResult = $this->processFeaturedImageUpload($_FILES['featured_image']);
            if (isset($uploadResult['error'])) {
                flash('error', __('blog.post.error_upload_image', ['error' => $uploadResult['error']]));
                header("Location: /musedock/blog/posts/create");
                exit;
            }
            $data['featured_image'] = $uploadResult['path'];
        } elseif (isset($data['featured_image']) && !empty($data['featured_image'])) {
            // Si no hay archivo subido pero hay una URL en el campo (del gestor de medios), mantenerla
            // El valor ya está en $data['featured_image'], no hacemos nada
        } else {
            // Si no hay archivo ni URL, establecer null
            $data['featured_image'] = null;
        }

        // Procesar imagen hero (ahora usa URL del Media Manager)
        $heroImage = $data['hero_image'] ?? '';
        if (empty($heroImage)) {
            $data['hero_image'] = null;
        } else {
            $data['hero_image'] = $heroImage;
        }

        // Establecer el valor predeterminado de status a 'published' si no se especifica
        if (!isset($data['status']) || !in_array($data['status'], ['draft', 'pending', 'published'])) {
            $data['status'] = 'published';
        }

        // Guardar categorías y etiquetas seleccionadas
        $selectedCategories = $data['categories'] ?? [];
        $selectedTags = $data['tags'] ?? [];
        unset($data['categories'], $data['tags']);

        // Sanitize URL image fields: reject non-URL values (e.g. email from Chrome autocomplete)
        foreach (['seo_image', 'twitter_image'] as $imgField) {
            if (!empty($data[$imgField]) && !preg_match('#^(https?://|/)#i', $data[$imgField])) {
                $data[$imgField] = null;
            }
        }

        $data = self::processFormData($data);

        $errors = BlogPostRequest::validate($data);

        if (!empty($errors)) {
            flash('error', __('blog.post.error_validation', ['errors' => implode('<br>', $errors)]));
            header("Location: /musedock/blog/posts/create");
            exit;
        }

        // Creamos el post con los datos normales
        $post = BlogPost::create($data);

        // Establecer tenant_id correcto
        try {
            $pdo = Database::connect();
            if ($targetTenantId) {
                $stmt = $pdo->prepare("UPDATE blog_posts SET tenant_id = ? WHERE id = ?");
                $stmt->execute([$targetTenantId, $post->id]);
            } else {
                $stmt = $pdo->prepare("UPDATE blog_posts SET tenant_id = NULL WHERE id = ?");
                $stmt->execute([$post->id]);
            }
        } catch (\Exception $e) {
            error_log("ERROR AL ACTUALIZAR TENANT_ID EN STORE: " . $e->getMessage());
        }

        // Sincronizar categorías (before slug creation to detect docs prefix)
        if (!empty($selectedCategories)) {
            $post->syncCategories($selectedCategories);
        }

        // Crear slug con el tenant_id y prefijo correctos
        try {
            $pdo = Database::connect();
            $deleteStmt = $pdo->prepare("DELETE FROM slugs WHERE module = 'blog' AND reference_id = ?");
            $deleteStmt->execute([$post->id]);

            // Determinar prefijo
            if (($data['post_type'] ?? 'post') === 'docs') {
                $prefix = 'docs';
            } elseif ($targetTenantId) {
                $prefix = $this->getTenantBlogPrefixForScope($targetTenantId);
            } else {
                // Sitio principal: el prefijo de su blog (vacío = artículos en /slug)
                $prefix = function_exists('blog_prefix') ? blog_prefix() : 'blog';
                $prefix = $prefix !== '' ? $prefix : null;
            }

            $insertStmt = $pdo->prepare("INSERT INTO slugs (module, reference_id, slug, tenant_id, prefix) VALUES (?, ?, ?, ?, ?)");
            $insertStmt->execute(['blog', $post->id, $data['slug'], $targetTenantId, $prefix]);

        } catch (\Exception $e) {
            error_log("ERROR AL CREAR SLUG: " . $e->getMessage());
        }

        // Sincronizar etiquetas
        if (!empty($selectedTags)) {
            $post->syncTags($selectedTags);
        }

        // Actualizar contadores (incluye categorías/tags removidos)
        $this->updateAllCategoryCounts();
        $this->updateAllTagCounts();

        // ✅ Crear primera revisión del post
        try {
            \Blog\Models\BlogPostRevision::createFromPost($post, 'initial', 'Versión inicial del post');
        } catch (\Exception $e) {
            error_log("Error al crear revisión inicial: " . $e->getMessage());
        }

        // Invalidar y regenerar HTML cache
        $cacheTenantId = $targetTenantId ?? null;
        \Screenart\Musedock\Services\BlogHeroService::saveFromEditor((int)$post->id, $cacheTenantId, $_POST);
        HtmlCache::onPostSaved([
            'slug'   => $data['slug'] ?? '',
            'status' => $data['status'] ?? 'published',
        ], $cacheTenantId);

        flash('success', __('blog.post.success_created'));

        // Redirigir a la página de edición
        header("Location: /musedock/blog/posts/{$post->id}/edit");
        exit;
    }

    public function edit($id)
    {
        $this->checkPermission('blog.edit');
        // Limpiar datos 'old' al inicio
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }
        unset($_SESSION['_old_input']);

        // Buscar el post
        $post = BlogPost::find($id);
        if (!$post) {
            flash('error', __('blog.post.error_not_found'));
            header('Location: /musedock/blog/posts');
            exit;
        }

        // --- Obtener el campo de visibility si existe o establecer valor predeterminado ---
        try {
            $pdo = Database::connect();
            $stmt = $pdo->prepare("SELECT visibility FROM blog_posts WHERE id = ?");
            $stmt->execute([$id]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($result && isset($result['visibility'])) {
                $post->visibility = $result['visibility'];
            } else {
                $post->visibility = 'public';
            }
        } catch (\Exception $e) {
            error_log("Error al obtener visibility para post {$id}: " . $e->getMessage());
            $post->visibility = 'public';
        }

        // --- Obtener y formatear fechas ---
        $post->created_at_formatted = 'Desconocido';
        $post->updated_at_formatted = 'Desconocido';
        try {
            $pdo = Database::connect();
            $stmt = $pdo->prepare("SELECT created_at, updated_at FROM blog_posts WHERE id = ?");
            $stmt->execute([$id]);
            $dates = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($dates) {
                $dateFormat = setting('date_format', 'd/m/Y');
                $timeFormat = setting('time_format', 'H:i');
                $dateTimeFormat = $dateFormat . ' ' . $timeFormat;
                if (!empty($dates['created_at'])) {
                    $timestamp_created = strtotime($dates['created_at']);
                    if ($timestamp_created !== false) {
                        $post->created_at_formatted = date($dateTimeFormat, $timestamp_created);
                    }
                }
                if (!empty($dates['updated_at'])) {
                    $timestamp_updated = strtotime($dates['updated_at']);
                    if ($timestamp_updated !== false) {
                        $post->updated_at_formatted = date($dateTimeFormat, $timestamp_updated);
                    }
                }
            }
        } catch (\Exception $e) {
            error_log("Error al obtener/formatear fechas para post {$id}: " . $e->getMessage());
        }

        // --- Preparar published_at ---
        if ($post->published_at && !$post->published_at instanceof \DateTimeInterface) {
            try {
                $post->published_at = new \DateTime($post->published_at);
            } catch (\Exception $e) {
                $post->published_at = null;
            }
        }

        // --- Traducciones ---
        $locales = getAvailableLocales();
        $translatedLocales = [];
        $translations = BlogPostTranslation::where('post_id', $id)->get();
        foreach ($translations as $t) {
            $translatedLocales[$t->locale] = true;
        }

        // Detectar si el post pertenece a un tenant (cross-publisher)
        $editingTenant = null;
        $editingTenantPrefix = null;
        if ($post->tenant_id && is_cross_publisher_active()) {
            $pdo2 = Database::connect();
            $stmt2 = $pdo2->prepare("SELECT id, name, domain FROM tenants WHERE id = ?");
            $stmt2->execute([$post->tenant_id]);
            $editingTenant = $stmt2->fetch(\PDO::FETCH_OBJ);
            $editingTenantPrefix = $this->getTenantBlogPrefixForScope((int) $post->tenant_id);
        }

        // Obtener categorías/tags: del tenant si es post de tenant, o globales
        if ($editingTenant) {
            $allCategories = BlogCategory::where('tenant_id', $post->tenant_id)->orderBy('name', 'ASC')->get();
            $allTags = BlogTag::where('tenant_id', $post->tenant_id)->orderBy('name', 'ASC')->get();
        } else {
            $allCategories = BlogCategory::whereRaw('(tenant_id IS NULL OR tenant_id = 0)')->orderBy('name', 'ASC')->get();
            $allTags = BlogTag::whereRaw('(tenant_id IS NULL OR tenant_id = 0)')->orderBy('name', 'ASC')->get();
        }

        // Obtener categorías del post
        $postCategories = $post->categories();
        $postCategoryIds = array_map(fn($cat) => $cat->id, $postCategories);

        // Obtener etiquetas del post
        $postTags = $post->tags();
        $postTagIds = array_map(fn($tag) => $tag->id, $postTags);

        // --- Obtener plantillas disponibles ---
        $availableTemplates = get_blog_templates();
        $currentTemplate = $post->template ?: 'template-sidebar-right';

        // --- Renderizar vista ---
        return View::renderSuperadmin('blog.posts.edit', [
            'title'               => 'Editar post: ' . e($post->title),
            'post'                => $post,
            'locales'             => $locales,
            'translatedLocales'   => $translatedLocales,
            'baseUrl'             => $_SERVER['HTTP_HOST'] ?? 'localhost',
            'categories'          => $allCategories,
            'allCategories'       => $allCategories,
            'postCategoryIds'     => $postCategoryIds,
            'availableTemplates'  => $availableTemplates,
            'currentTemplate'     => $currentTemplate,
            'tags'                => $allTags,
            'allTags'             => $allTags,
            'postTagIds'          => $postTagIds,
            'editingTenant'       => $editingTenant,
            'editingTenantPrefix' => $editingTenantPrefix,
        ]);
    }

    public function update($id)
    {
        $this->checkPermission('blog.edit');
        // Iniciar sesión si es necesario
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        $post = BlogPost::find($id);
        if (!$post) {
            flash('error', __('blog.post.error_not_found'));
            header("Location: /musedock/blog/posts");
            exit;
        }

        // Guardar estado anterior para detectar cambios
        $oldTitle = $post->title;
        $oldContent = $post->content;
        $oldStatus = $post->status;

        $rawData = $_POST;
        $data = $rawData;
        unset($data['_token'], $data['_csrf'], $data['_method']);

        // Tipo de post (post o brief)
        $data['post_type'] = in_array($data['post_type'] ?? 'post', ['post', 'brief', 'docs']) ? $data['post_type'] : 'post';

        // Manejo de checkboxes
        $data['show_hero'] = isset($data['show_hero']) ? 1 : 0;
        $data['allow_comments'] = isset($data['allow_comments']) ? 1 : 0;
        $data['show_views'] = isset($data['show_views']) ? 1 : 0;
        if (array_key_exists('featured_image_position', $data)) $data['featured_image_position'] = \Screenart\Musedock\Services\CardImagePosition::sanitize($data['featured_image_position']);
        $data['featured'] = (isset($data['featured']) || !empty($data['hero_primary'])) ? 1 : 0;
        unset($data['hero_primary'], $data['hero_primary_control']);
        $data['hide_featured_image'] = isset($data['hide_featured_image']) ? 1 : 0;
        $data['hide_title'] = isset($data['hide_title']) ? 1 : 0;

        // Manejo de visibilidad
        $data['visibility'] = $data['visibility'] ?? 'public';

        // Validar que visibility sea uno de los valores permitidos
        if (!in_array($data['visibility'], ['public', 'private', 'password'])) {
            $data['visibility'] = 'public';
        }

        // Procesar imagen destacada
        $currentFeaturedImage = $data['current_featured_image'] ?? null;
        $removeImage = $data['remove_featured_image'] ?? '0';
        $featuredImageUrl = $data['featured_image'] ?? null; // URL del campo de texto (gestor de medios)

        // Eliminar estos campos para no guardarlos en la BD
        unset($data['current_featured_image'], $data['remove_featured_image']);

        // Si marca eliminar imagen, borramos la referencia y el archivo
        if ($removeImage === '1' && !empty($currentFeaturedImage)) {
            $fileName = basename($currentFeaturedImage);
            $fullPath = APP_ROOT . "/public/assets/uploads/blog/{$fileName}";

            if (file_exists($fullPath)) {
                @unlink($fullPath);
            }

            $data['featured_image'] = null;
        }

        // Procesar la nueva imagen si se sube una
        if ($_FILES && isset($_FILES['featured_image']) && $_FILES['featured_image']['error'] == 0) {
            $uploadResult = $this->processFeaturedImageUpload($_FILES['featured_image'], $currentFeaturedImage);
            if (isset($uploadResult['error'])) {
                flash('error', __('blog.post.error_upload_image', ['error' => $uploadResult['error']]));
                header("Location: /musedock/blog/posts/{$id}/edit");
                exit;
            }
            $data['featured_image'] = $uploadResult['path'];
        } elseif ($removeImage !== '1') {
            // Si hay una URL en el campo de texto (del gestor de medios), usarla
            // Si no, mantener la imagen actual
            $data['featured_image'] = !empty($featuredImageUrl) ? $featuredImageUrl : $currentFeaturedImage;
        }

        // Procesar imagen hero (ahora usa URL del Media Manager)
        $heroImage = $data['hero_image'] ?? '';
        if (empty($heroImage)) {
            $data['hero_image'] = null;
        } else {
            $data['hero_image'] = $heroImage;
        }

        // Guardar categorías y etiquetas seleccionadas
        $selectedCategories = $data['categories'] ?? [];
        $selectedTags = $data['tags'] ?? [];
        unset($data['categories'], $data['tags']);

        // Validación
        $errors = BlogPostRequest::validate($rawData, $id);
        if (!empty($errors)) {
            $_SESSION['_old_input'] = $rawData;
            flash('error', __('blog.post.error_validation', ['errors' => implode('<br>', $errors)]));
            header("Location: /musedock/blog/posts/{$id}/edit");
            exit;
        }
        unset($_SESSION['_old_input']);

        // Sanitize URL image fields: reject non-URL values (e.g. email from Chrome autocomplete)
        foreach (['seo_image', 'twitter_image'] as $imgField) {
            if (!empty($data[$imgField]) && !preg_match('#^(https?://|/)#i', $data[$imgField])) {
                $data[$imgField] = null;
            }
        }

        // Procesar datos
        $data = self::processFormData($data);
        if (!isset($data['content']) || $data['content'] === null) {
            $data['content'] = '';
        }

        // Preservar tenant_id del post original (no resetear a NULL para posts de tenants)
        $originalTenantId = $post->tenant_id;
        unset($data['tenant_id']);

        $newSlug = $data['slug'];

        // Determinar el prefijo correcto. Guardar no debe cambiar la URL: se conserva el prefijo que ya tenía el slug
        // (antes se ponía «blog» por defecto y los artículos del sitio principal, que van sin prefijo, daban 404).
        $existingPrefix = false;
        try {
            $prefixStmt = Database::connect()->prepare("SELECT prefix FROM slugs WHERE module = 'blog' AND reference_id = ? AND (locale IS NULL OR locale = '') AND tenant_id " . ($originalTenantId ? "= ?" : "IS NULL") . " ORDER BY id LIMIT 1");
            $prefixStmt->execute($originalTenantId ? [$id, $originalTenantId] : [$id]);
            $existingPrefix = $prefixStmt->fetchColumn(); // false = no hay slug; null o '' = sin prefijo
        } catch (\Throwable $e) {
            $existingPrefix = false;
        }
        if (($data['post_type'] ?? $post->post_type ?? 'post') === 'docs') {
            $prefix = 'docs';
        } elseif ($originalTenantId && is_cross_publisher_active()) {
            $prefix = $this->getTenantBlogPrefixForScope((int) $originalTenantId);
        } elseif ($existingPrefix !== false && $existingPrefix !== 'docs') {
            $prefix = ($existingPrefix === null || $existingPrefix === '') ? null : $existingPrefix;
        } else {
            $prefix = function_exists('blog_prefix') ? blog_prefix() : 'blog';
            $prefix = $prefix !== '' ? $prefix : null;
        }

        $pdo = null;

        try {
            $pdo = Database::connect();
            $pdo->beginTransaction();

            // 1. Actualizar datos principales del post
            unset($data['prefix']);
            $post->update($data);

            // 2. Preservar tenant_id original (no resetear a NULL si es post de tenant)
            if ($originalTenantId) {
                $updateCurrentStmt = $pdo->prepare(
                    "UPDATE blog_posts SET tenant_id = ? WHERE id = ?"
                );
                $updateCurrentStmt->execute([$originalTenantId, $id]);
            } else {
                $updateCurrentStmt = $pdo->prepare(
                    "UPDATE blog_posts SET tenant_id = NULL WHERE id = ?"
                );
                $updateCurrentStmt->execute([$id]);
            }

            // 3. Actualizar slug del idioma base (los slugs traducidos, con locale, se conservan: si no, /en/… daba 404)
            $deleteSlugStmt = $pdo->prepare("DELETE FROM slugs WHERE module = 'blog' AND reference_id = ? AND (locale IS NULL OR locale = '') AND tenant_id " . ($originalTenantId ? "= ?" : "IS NULL"));
            $deleteParams = [$id];
            if ($originalTenantId) $deleteParams[] = $originalTenantId;
            $deleteSlugStmt->execute($deleteParams);

            $insertSlugStmt = $pdo->prepare(
                "INSERT INTO slugs (module, reference_id, slug, tenant_id, prefix) VALUES (?, ?, ?, ?, ?)"
            );
            $insertSlugStmt->execute(['blog', $id, $newSlug, $originalTenantId, $prefix]);

            // 4. Sincronizar categorías
            $post->syncCategories($selectedCategories);

            // 5. Sincronizar etiquetas
            $post->syncTags($selectedTags);

            $pdo->commit();

            // Actualizar contadores (incluye categorías/tags removidos)
            $this->updateAllCategoryCounts();
            $this->updateAllTagCounts();

            // ✅ Crear revisión después de actualizar exitosamente
            try {
                // Detectar cambios
                $changes = [];
                if ($oldTitle !== $post->title) $changes[] = 'título';
                if ($oldContent !== $post->content) $changes[] = 'contenido';
                if ($oldStatus !== $data['status']) $changes[] = 'status';

                $summary = !empty($changes)
                    ? 'Modificó: ' . implode(', ', $changes)
                    : 'Actualización de metadatos';

                \Blog\Models\BlogPostRevision::createFromPost($post, 'manual', $summary);
            } catch (\Exception $revError) {
                error_log("Error al crear revisión: " . $revError->getMessage());
            }

        } catch (\Throwable $e) {
            if ($pdo && $pdo->inTransaction()) { $pdo->rollBack(); }
            error_log("ERROR en transacción update post {$id}: " . $e->getMessage());
            $_SESSION['_old_input'] = $rawData;
            $sqlState = (string) $e->getCode();
            $isUnique = in_array($sqlState, ['23505', '23000'], true)
                || stripos($e->getMessage(), 'duplicate') !== false
                || stripos($e->getMessage(), 'unique') !== false;

            if ($isUnique) {
                flash('error', 'El slug ya está en uso.');
            } else {
                $message = config('debug', false)
                    ? ('Error al actualizar el post: ' . $e->getMessage())
                    : __('blog.post.error_update');
                flash('error', $message);
            }
            header("Location: /musedock/blog/posts/{$id}/edit");
            exit;
        }

        // Invalidar y regenerar HTML cache
        \Screenart\Musedock\Services\BlogHeroService::saveFromEditor((int)$post->id, $originalTenantId ? (int)$originalTenantId : null, $_POST);
        HtmlCache::onPostSaved([
            'slug'   => $newSlug ?? ($data['slug'] ?? ''),
            'status' => $data['status'] ?? 'published',
        ], $post->tenant_id ? (int)$post->tenant_id : null);

        flash('success', __('blog.post.success_updated'));
        header("Location: /musedock/blog/posts/{$id}/edit");
        exit;
    }

    /**
     * AJAX: Retorna categorías y tags de un tenant específico.
     */
    public function getTenantTaxonomies()
    {
        $this->checkPermission('blog.edit');

        $tenantId = (int) ($_GET['tenant_id'] ?? 0);
        if (!$tenantId || !is_cross_publisher_active()) {
            header('Content-Type: application/json');
            echo json_encode(['categories' => [], 'tags' => []]);
            exit;
        }

        $categories = BlogCategory::where('tenant_id', $tenantId)->orderBy('name', 'ASC')->get();
        $tags = BlogTag::where('tenant_id', $tenantId)->orderBy('name', 'ASC')->get();

        header('Content-Type: application/json');
        echo json_encode([
            'categories' => array_map(fn($c) => ['id' => $c->id, 'name' => $c->name, 'depth' => $c->depth ?? 0], $categories),
            'tags' => array_map(fn($t) => ['id' => $t->id, 'name' => $t->name], $tags),
        ]);
        exit;
    }

    /**
     * Procesa los datos del formulario antes de guardarlos
     */
    private static function processFormData($data)
    {
        // Gestionar campos opcionales (content NO es opcional según la BD)
        $optionalFields = [
            'excerpt', 'seo_title', 'seo_description',
            'seo_keywords', 'canonical_url', 'robots_directive',
            'twitter_title', 'twitter_description', 'hero_title', 'hero_content'
        ];

        foreach ($optionalFields as $field) {
            if (isset($data[$field]) && $data[$field] === '') {
                $data[$field] = null;
            }
        }

        // IMPORTANTE: content es NOT NULL en la BD, asegurar que siempre tenga valor
        if (!isset($data['content']) || $data['content'] === null || trim($data['content']) === '') {
            $data['content'] = '';  // String vacío en lugar de null
        }

        // Fuente original (artículo derivado): solo URL http(s) válida, si no se vacía
        if (array_key_exists('source_url', $data)) {
            $src = trim((string) $data['source_url']);
            $data['source_url'] = ($src !== '' && strlen($src) <= 500
                && preg_match('#^https?://#i', $src) && filter_var($src, FILTER_VALIDATE_URL)) ? $src : null;
        }

        // Dar formato a la fecha de publicación si existe
        if (isset($data['published_at']) && !empty($data['published_at'])) {
            try {
                $date = new \DateTime($data['published_at']);
                $data['published_at'] = $date->format('Y-m-d H:i:s');
            } catch (\Exception $e) {
                // Si hay un error en el formato de fecha, la dejamos como está
            }
        } else {
            $data['published_at'] = null;
        }

        // Establecer valores predeterminados
        $data['status'] = $data['status'] ?? 'published';
        $data['visibility'] = $data['visibility'] ?? 'public';

        // Validar que visibility sea uno de los valores permitidos
        if (!in_array($data['visibility'], ['public', 'private', 'password'])) {
            $data['visibility'] = 'public';
        }

        return $data;
    }

    /**
     * Procesa la subida de imagen destacada
     */
    private function processFeaturedImageUpload($file, $currentImage = null)
    {
        // 🔒 SECURITY: Validación robusta de archivos de imagen
        // Previene: Polyglot file upload, MIME spoofing, RCE
        $validation = FileUploadValidator::validateImage($file, 10 * 1024 * 1024);

        if (!$validation['valid']) {
            return ['error' => $validation['error']];
        }

        // Dimensiones deseadas para imagen destacada
        $targetWidth = 800;
        $targetHeight = 600;

        // Configuración
        $uploadDir = APP_ROOT . '/public/assets/uploads/blog/';
        $relativePath = 'uploads/blog/';

        // Crear directorio si no existe
        if (!file_exists($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                return ['error' => "Error al crear el directorio: " . $uploadDir];
            }
        }

        // Generar nombre seguro usando el helper
        $extension = $validation['extension'];
        $filename = FileUploadValidator::generateSecureFilename($extension, 'featured');
        $fullPath = $uploadDir . $filename;

        // Verificar si es un formato compatible
        $isUnsupportedFormat = !in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp']);

        if ($isUnsupportedFormat) {
            if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
                return ['error' => "Error al mover el archivo subido"];
            }
        } else {
            try {
                // Crear imagen temporal
                switch ($extension) {
                    case 'jpg':
                    case 'jpeg':
                        $sourceImage = imagecreatefromjpeg($file['tmp_name']);
                        break;
                    case 'png':
                        $sourceImage = imagecreatefrompng($file['tmp_name']);
                        break;
                    case 'gif':
                        $sourceImage = imagecreatefromgif($file['tmp_name']);
                        break;
                    case 'webp':
                        $sourceImage = imagecreatefromwebp($file['tmp_name']);
                        break;
                }

                // Obtener dimensiones originales
                $sourceWidth = imagesx($sourceImage);
                $sourceHeight = imagesy($sourceImage);

                // Crear imagen de destino
                $targetImage = imagecreatetruecolor($targetWidth, $targetHeight);

                // Mantener transparencia para PNG
                if ($extension == 'png') {
                    imagealphablending($targetImage, false);
                    imagesavealpha($targetImage, true);
                    $transparent = imagecolorallocatealpha($targetImage, 255, 255, 255, 127);
                    imagefilledrectangle($targetImage, 0, 0, $targetWidth, $targetHeight, $transparent);
                }

                // Calcular proporciones
                $sourceRatio = $sourceWidth / $sourceHeight;
                $targetRatio = $targetWidth / $targetHeight;

                if ($sourceRatio > $targetRatio) {
                    $newHeight = $sourceHeight;
                    $newWidth = $sourceHeight * $targetRatio;
                    $srcX = ($sourceWidth - $newWidth) / 2;
                    $srcY = 0;
                } else {
                    $newWidth = $sourceWidth;
                    $newHeight = $sourceWidth / $targetRatio;
                    $srcX = 0;
                    $srcY = ($sourceHeight - $newHeight) / 2;
                }

                // Redimensionar y recortar
                imagecopyresampled(
                    $targetImage, $sourceImage,
                    0, 0, $srcX, $srcY,
                    $targetWidth, $targetHeight, $newWidth, $newHeight
                );

                // Guardar la imagen
                switch ($extension) {
                    case 'jpg':
                    case 'jpeg':
                        imagejpeg($targetImage, $fullPath, 90);
                        break;
                    case 'png':
                        imagepng($targetImage, $fullPath, 9);
                        break;
                    case 'gif':
                        imagegif($targetImage, $fullPath);
                        break;
                    case 'webp':
                        imagewebp($targetImage, $fullPath, 90);
                        break;
                }

                // Liberar memoria
                imagedestroy($sourceImage);
                imagedestroy($targetImage);

            } catch (\Exception $e) {
                return ['error' => "Error al procesar la imagen: " . $e->getMessage()];
            }
        }

        // Eliminar imagen anterior si existe
        if ($currentImage && !empty($currentImage)) {
            $oldPath = APP_ROOT . '/public/' . $currentImage;
            if (file_exists($oldPath)) {
                @unlink($oldPath);
            }
        }

        return ['path' => $relativePath . $filename];
    }

    /**
     * Procesa la subida de imagen hero
     */
    private function processHeroImageUpload($file, $currentImage = null)
    {
        // 🔒 SECURITY: Validación robusta de archivos de imagen
        // Previene: Polyglot file upload, MIME spoofing, RCE
        $validation = FileUploadValidator::validateImage($file, 10 * 1024 * 1024);

        if (!$validation['valid']) {
            return ['error' => $validation['error']];
        }

        // Dimensiones para imagen hero
        $targetWidth = 1920;
        $targetHeight = 600;

        $uploadDir = APP_ROOT . '/public/assets/uploads/blog/hero/';
        $relativePath = 'uploads/blog/hero/';

        if (!file_exists($uploadDir)) {
            if (!mkdir($uploadDir, 0755, true)) {
                return ['error' => "Error al crear el directorio: " . $uploadDir];
            }
        }

        // Generar nombre seguro usando el helper
        $extension = $validation['extension'];
        $filename = FileUploadValidator::generateSecureFilename($extension, 'hero');
        $fullPath = $uploadDir . $filename;

        $isUnsupportedFormat = !in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp']);

        if ($isUnsupportedFormat) {
            if (!move_uploaded_file($file['tmp_name'], $fullPath)) {
                return ['error' => "Error al mover el archivo subido"];
            }
        } else {
            try {
                switch ($extension) {
                    case 'jpg':
                    case 'jpeg':
                        $sourceImage = imagecreatefromjpeg($file['tmp_name']);
                        break;
                    case 'png':
                        $sourceImage = imagecreatefrompng($file['tmp_name']);
                        break;
                    case 'gif':
                        $sourceImage = imagecreatefromgif($file['tmp_name']);
                        break;
                    case 'webp':
                        $sourceImage = imagecreatefromwebp($file['tmp_name']);
                        break;
                }

                $sourceWidth = imagesx($sourceImage);
                $sourceHeight = imagesy($sourceImage);

                $targetImage = imagecreatetruecolor($targetWidth, $targetHeight);

                if ($extension == 'png') {
                    imagealphablending($targetImage, false);
                    imagesavealpha($targetImage, true);
                    $transparent = imagecolorallocatealpha($targetImage, 255, 255, 255, 127);
                    imagefilledrectangle($targetImage, 0, 0, $targetWidth, $targetHeight, $transparent);
                }

                $sourceRatio = $sourceWidth / $sourceHeight;
                $targetRatio = $targetWidth / $targetHeight;

                if ($sourceRatio > $targetRatio) {
                    $newHeight = $sourceHeight;
                    $newWidth = $sourceHeight * $targetRatio;
                    $srcX = ($sourceWidth - $newWidth) / 2;
                    $srcY = 0;
                } else {
                    $newWidth = $sourceWidth;
                    $newHeight = $sourceWidth / $targetRatio;
                    $srcX = 0;
                    $srcY = ($sourceHeight - $newHeight) / 2;
                }

                imagecopyresampled(
                    $targetImage, $sourceImage,
                    0, 0, $srcX, $srcY,
                    $targetWidth, $targetHeight, $newWidth, $newHeight
                );

                switch ($extension) {
                    case 'jpg':
                    case 'jpeg':
                        imagejpeg($targetImage, $fullPath, 90);
                        break;
                    case 'png':
                        imagepng($targetImage, $fullPath, 9);
                        break;
                    case 'gif':
                        imagegif($targetImage, $fullPath);
                        break;
                    case 'webp':
                        imagewebp($targetImage, $fullPath, 90);
                        break;
                }

                imagedestroy($sourceImage);
                imagedestroy($targetImage);

            } catch (\Exception $e) {
                return ['error' => "Error al procesar la imagen: " . $e->getMessage()];
            }
        }

        if ($currentImage && !empty($currentImage)) {
            $oldPath = APP_ROOT . '/public/' . $currentImage;
            if (file_exists($oldPath)) {
                @unlink($oldPath);
            }
        }

        return ['path' => $relativePath . $filename];
    }

    /** Crear, renovar o desactivar el enlace privado de vista previa (JSON). */
    public function previewLink($id)
    {
        $this->checkPermission('blog.edit');
        $actor = \Screenart\Musedock\Security\Content\Access::permission('blog.edit', null, true);
        $q = Database::connect()->prepare('SELECT id, tenant_id, base_locale, status, deleted_at FROM blog_posts WHERE id = ?');
        $q->execute([(int) $id]);
        $row = $q->fetch(\PDO::FETCH_ASSOC);
        if (!$row) \Screenart\Musedock\Security\Content\Access::deny(404);
        \Screenart\Musedock\Services\BlogPreviewPanel::handle($row, (int) $actor['id'], (string) $actor['type']);
    }

    /** Guardar la ficha privada «Fuentes y notas» (JSON). */
    public function postSources($id)
    {
        $this->checkPermission('blog.edit');
        $actor = \Screenart\Musedock\Security\Content\Access::permission('blog.edit', null, true);
        $q = Database::connect()->prepare('SELECT id FROM blog_posts WHERE id = ? AND deleted_at IS NULL');
        $q->execute([(int) $id]);
        if (!$q->fetchColumn()) \Screenart\Musedock\Security\Content\Access::deny(404);
        \Screenart\Musedock\Services\PostSources::handle((int) $id, (int) $actor['id']);
    }

    public function destroy($id)
    {
        $this->checkPermission('blog.delete');
        // Verificar que el post existe
        $post = BlogPost::find($id);
        if (!$post) {
            flash('error', __('blog.post.error_not_found'));
            header('Location: /musedock/blog/posts');
            exit;
        }

        try {
            $pdo = Database::connect();
            $user = $_SESSION['super_admin'] ?? null;

            // ✅ NUEVO: Mover a papelera en lugar de eliminar permanentemente
            // 1. Cambiar status a 'trash' usando SQL directo (más confiable)
            $updateStmt = $pdo->prepare("
                UPDATE blog_posts
                SET status = 'trash', updated_at = NOW()
                WHERE id = ?
            ");
            $updateStmt->execute([$post->id]);

            \Screenart\Musedock\Services\BlogPreview::statusChanged((int) $post->id, 'trash');

            // 2. Registrar en tabla blog_posts_trash (compatible MySQL/PostgreSQL)
            $deletedAt = (new \DateTimeImmutable('now'))->format('Y-m-d H:i:s');
            $scheduledPermanentDelete = (new \DateTimeImmutable('now'))->modify('+30 days')->format('Y-m-d H:i:s');
            $insertStmt = $pdo->prepare("
                INSERT INTO blog_posts_trash
                (post_id, tenant_id, deleted_by, deleted_by_name, deleted_by_type, deleted_at, scheduled_permanent_delete, ip_address)
                VALUES (?, NULL, ?, ?, 'superadmin', ?, ?, ?)
            ");

            $insertStmt->execute([
                $post->id,
                $user['id'] ?? null,
                $user['name'] ?? 'Sistema',
                $deletedAt,
                $scheduledPermanentDelete,
                $_SERVER['REMOTE_ADDR'] ?? null
            ]);

            // 3. Actualizar el objeto en memoria para la revisión
            $post->status = 'trash';

            // 4. Crear revisión
            try {
                \Blog\Models\BlogPostRevision::createFromPost($post, 'manual', 'Movido a papelera');
            } catch (\Exception $revError) {
                error_log("Error al crear revisión de papelera: " . $revError->getMessage());
            }

            // 4. Actualizar contadores de categorías y etiquetas
            $this->updateAllCategoryCounts();
            $this->updateAllTagCounts();

            // Invalidar HTML cache del post eliminado
            HtmlCache::onPostSaved([
                'slug'   => $post->slug ?? '',
                'status' => 'trash',
            ], $post->tenant_id ? (int)$post->tenant_id : null);

            flash('success', __('blog.post.success_moved_to_trash'));
        } catch (\Exception $e) {
            error_log("Error al mover post a papelera: " . $e->getMessage());
            flash('error', __('blog.post.error_delete', ['error' => $e->getMessage()]));
        }

        header('Location: /musedock/blog/posts');
        exit;
    }

    public function bulk()
    {
        $this->checkPermission('blog.edit');
        $action = $_POST['action'] ?? null;
        $selected = $_POST['selected'] ?? [];

        if (empty($action) || empty($selected)) {
            flash('error', __('blog.post.error_bulk_no_selection'));
            header('Location: /musedock/blog/posts');
            exit;
        }

        // Verificar permisos según la acción
        if ($action === 'delete') {
            $this->checkPermission('blog.delete');
        } else {
            // edit, draft, published, etc. requieren permiso de editar
            $this->checkPermission('blog.edit.all');
        }

        if ($action === 'delete') {
            $deletedCount = 0;

            foreach ($selected as $id) {
                $post = BlogPost::find($id);

                if ($post) {
                    try {
                        $pdo = Database::connect();

                        // Eliminar imágenes
                        if (!empty($post->featured_image)) {
                            $fileName = basename($post->featured_image);
                            $fullPath = APP_ROOT . "/public/assets/uploads/blog/{$fileName}";
                            if (file_exists($fullPath)) {
                                @unlink($fullPath);
                            }
                        }

                        if (!empty($post->hero_image)) {
                            $fileName = basename($post->hero_image);
                            $fullPath = APP_ROOT . "/public/assets/uploads/blog/hero/{$fileName}";
                            if (file_exists($fullPath)) {
                                @unlink($fullPath);
                            }
                        }

                        // Eliminar relaciones
                        $stmt = $pdo->prepare("DELETE FROM blog_post_categories WHERE post_id = ?");
                        $stmt->execute([$id]);

                        $stmt = $pdo->prepare("DELETE FROM blog_post_tags WHERE post_id = ?");
                        $stmt->execute([$id]);

                        // Eliminar traducciones
                        BlogPostTranslation::where('post_id', $id)->delete();

                        // Eliminar slug
                        $stmt = $pdo->prepare("DELETE FROM slugs WHERE module = 'blog' AND reference_id = ?");
                        $stmt->execute([$id]);

                        // Eliminar post
                        $post->delete();
                        $deletedCount++;
                    } catch (\Exception $e) {
                        error_log("Error al eliminar post #{$id}: " . $e->getMessage());
                        continue;
                    }
                }
            }

            // Actualizar contadores
            $this->updateAllCategoryCounts();
            $this->updateAllTagCounts();

            flash('success', __('blog.post.success_bulk_deleted', ['count' => $deletedCount]));
            header('Location: /musedock/blog/posts');
            exit;
        }

        if (in_array($action, ['draft', 'published'])) {
            foreach ($selected as $id) {
                $post = BlogPost::find($id);
                if ($post) {
                    $post->status = $action;
                    $post->save();
                }
            }

            flash('success', __('blog.post.success_bulk_status_updated'));
            header('Location: /musedock/blog/posts');
            exit;
        }

        if (in_array($action, ['public', 'private', 'password'])) {
            foreach ($selected as $id) {
                $post = BlogPost::find($id);
                if ($post) {
                    $post->visibility = $action;
                    $post->save();
                }
            }

            flash('success', __('blog.post.success_bulk_visibility_updated'));
            header('Location: /musedock/blog/posts');
            exit;
        }

        flash('error', __('blog.post.error_bulk_invalid_action'));
        header('Location: /musedock/blog/posts');
        exit;
    }

    public function editTranslation($id, $locale)
    {
        $this->checkPermission('blog.edit');
        $post = BlogPost::find($id);
        if (!$post) {
            flash('error', __('blog.post.error_base_post_not_found'));
            header('Location: /musedock/blog/posts');
            exit;
        }

        // Intentar encontrar la traducción existente
        $translation = BlogPostTranslation::where('post_id', $id)
            ->where('locale', $locale)
            ->first();

        // Si no existe, creamos una instancia vacía para el formulario
        $isNewTranslation = false;
        if (!$translation) {
            $translation = new BlogPostTranslation([
                'post_id' => $id,
                'locale' => $locale,
                'tenant_id' => $post->tenant_id,
            ]);
            $isNewTranslation = true;
        }

        // Obtener el nombre del idioma
        $localeName = getAvailableLocales()[$locale] ?? strtoupper($locale);

        return View::renderSuperadmin('blog.posts.translation_edit', [
            'title'       => $isNewTranslation
                                ? "Crear Traducción ({$localeName}) para \"{$post->title}\""
                                : "Editar Traducción ({$localeName}) para \"{$post->title}\"",
            'post'        => $post,
            'translation' => $translation,
            'locale'      => $locale,
            'localeName'  => $localeName
        ]);
    }

    public function updateTranslation($id, $locale)
    {
        $this->checkPermission('blog.edit');
        $post = BlogPost::find($id);
        if (!$post) {
            flash('error', __('blog.post.error_base_post_not_found'));
            header('Location: /musedock/blog/posts');
            exit;
        }

        $data = $_POST;
        unset($data['_token'], $data['_method'], $data['_csrf']);

        $data['post_id'] = $id;
        $data['locale'] = $locale;

        // Limpiar campos opcionales vacíos
        $optionalFields = [
            'content', 'excerpt',
            'seo_title', 'seo_description', 'seo_keywords', 'seo_image',
            'canonical_url', 'robots_directive', 'twitter_title',
            'twitter_description', 'twitter_image'
        ];
        foreach ($optionalFields as $field) {
            if (isset($data[$field]) && $data[$field] === '') {
                $data[$field] = null;
            }
        }

        try {
            $pdo = Database::connect();
            $stmt = $pdo->prepare("SELECT * FROM blog_post_translations WHERE post_id = ? AND locale = ? LIMIT 1");
            $stmt->execute([$id, $locale]);
            $existingTranslation = $stmt->fetch(\PDO::FETCH_ASSOC);

            if ($existingTranslation) {
                // Actualizar traducción existente
                $allowedColumns = [
                    'title', 'excerpt', 'content', 'seo_title', 'seo_description',
                    'seo_keywords', 'seo_image', 'canonical_url',
                    'robots_directive', 'twitter_title', 'twitter_description',
                    'twitter_image'
                ];

                $setClauses = [];
                $params = [];

                foreach ($data as $key => $value) {
                    if (in_array($key, $allowedColumns)) {
                        $setClauses[] = "{$key} = ?";
                        $params[] = $value;
                    }
                }

                $setClauses[] = "updated_at = NOW()";
                $setString = implode(', ', $setClauses);

                $updateStmt = $pdo->prepare("UPDATE blog_post_translations SET {$setString} WHERE post_id = ? AND locale = ?");
                $params[] = $id;
                $params[] = $locale;
                $updateStmt->execute($params);

                flash('success', __('blog.post.success_translation_updated'));
            } else {
                // Crear nueva traducción
                $allowedColumns = [
                    'post_id', 'locale', 'tenant_id', 'title', 'excerpt', 'content',
                    'seo_title', 'seo_description', 'seo_keywords', 'seo_image',
                    'canonical_url', 'robots_directive', 'twitter_title',
                    'twitter_description', 'twitter_image', 'created_at', 'updated_at'
                ];

                $insertData = [
                    'post_id' => $id,
                    'locale' => $locale,
                    'tenant_id' => $post->tenant_id,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s')
                ];

                foreach ($data as $key => $value) {
                    if (in_array($key, $allowedColumns)) {
                        $insertData[$key] = $value;
                    }
                }

                $columns = implode(', ', array_keys($insertData));
                $placeholders = implode(', ', array_fill(0, count($insertData), '?'));

                $insertStmt = $pdo->prepare("INSERT INTO blog_post_translations ({$columns}) VALUES ({$placeholders})");
                $insertStmt->execute(array_values($insertData));

                flash('success', __('blog.post.success_translation_created'));
            }
        } catch (\Exception $e) {
            error_log("Error al guardar traducción para post {$id}, locale {$locale}: " . $e->getMessage());
            flash('error', __('blog.post.error_translation_save', ['error' => $e->getMessage()]));
            header("Location: /musedock/blog/posts/{$id}/translations/{$locale}");
            exit;
        }

        header("Location: /musedock/blog/posts/{$id}/translations/{$locale}");
        exit;
    }

    /**
     * Actualiza los contadores de todas las categorías
     */
    private function updateAllCategoryCounts()
    {
        try {
            $pdo = Database::connect();
            $stmt = $pdo->prepare("
                UPDATE blog_categories c
                SET post_count = (
                    SELECT COUNT(*)
                    FROM blog_post_categories pc
                    WHERE pc.category_id = c.id
                )
            ");
            $stmt->execute();
        } catch (\Exception $e) {
            error_log("Error al actualizar contadores de categorías: " . $e->getMessage());
        }
    }

    /**
     * Actualiza los contadores de todas las etiquetas
     */
    private function updateAllTagCounts()
    {
        try {
            $pdo = Database::connect();
            $stmt = $pdo->prepare("
                UPDATE blog_tags t
                SET post_count = (
                    SELECT COUNT(*)
                    FROM blog_post_tags pt
                    WHERE pt.tag_id = t.id
                )
            ");
            $stmt->execute();
        } catch (\Exception $e) {
            error_log("Error al actualizar contadores de etiquetas: " . $e->getMessage());
        }
    }

    // ================================================================
    // 📚 SISTEMA DE VERSIONES/REVISIONES
    // ================================================================

    /**
     * Mostrar historial de revisiones de un post
     */
    public function revisions($id)
    {
        $this->checkPermission('blog.view');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        $post = BlogPost::find($id);
        if (!$post) {
            flash('error', __('blog.post.error_not_found'));
            header("Location: /musedock/blog/posts");
            exit;
        }

        // Obtener revisiones
        $revisions = \Blog\Models\BlogPostRevision::getPostRevisions($id, 100);

        return View::renderSuperadmin('blog.posts.revisions', [
            'title' => 'Historial de revisiones: ' . e($post->title),
            'post' => $post,
            'revisions' => $revisions,
        ]);
    }

    /**
     * Restaurar una revisión específica
     */
    public function restoreRevision($postId, $revisionId)
    {
        $this->checkPermission('blog.edit');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        $revision = \Blog\Models\BlogPostRevision::findWithTenant((int)$revisionId, null);

        if (!$revision || $revision->post_id != $postId) {
            flash('error', __('blog.post.error_revision_not_found'));
            header("Location: /musedock/blog/posts/{$postId}/revisions");
            exit;
        }

        if ($revision->restore()) {
            flash('success', __('blog.post.success_revision_restored', ['date' => $revision->created_at]));
        } else {
            flash('error', __('blog.post.error_revision_restore'));
        }

        header("Location: /musedock/blog/posts/{$postId}/edit");
        exit;
    }

    /**
     * Eliminar permanentemente una revisión específica
     */
    public function deleteRevision($postId, $revisionId)
    {
        $this->checkPermission('blog.edit');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        $revision = \Blog\Models\BlogPostRevision::findWithTenant((int)$revisionId, null);

        if (!$revision || (int)$revision->post_id !== (int)$postId) {
            flash('error', __('blog.post.error_revision_not_found'));
            header("Location: /musedock/blog/posts/{$postId}/revisions");
            exit;
        }

        try {
            $pdo = Database::connect();
            $pdo->beginTransaction();

            $deleteStmt = $pdo->prepare("
                DELETE FROM blog_post_revisions
                WHERE id = ? AND post_id = ? AND (tenant_id IS NULL OR tenant_id = 0)
            ");
            $deleteStmt->execute([(int)$revisionId, (int)$postId]);

            $updateCountStmt = $pdo->prepare("
                UPDATE blog_posts
                SET revision_count = GREATEST(COALESCE(revision_count, 0) - 1, 0)
                WHERE id = ? AND (tenant_id IS NULL OR tenant_id = 0)
            ");
            $updateCountStmt->execute([(int)$postId]);

            $pdo->commit();

            flash('success', __('blog.post.success_revision_deleted'));
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo instanceof \PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error al eliminar revisión {$revisionId} del post {$postId}: " . $e->getMessage());
            flash('error', __('blog.post.error_revision_delete'));
        }

        header("Location: /musedock/blog/posts/{$postId}/revisions");
        exit;
    }

    /**
     * Acciones en lote sobre revisiones de un post (CMS global)
     * Acciones soportadas:
     * - delete_selected: elimina revisiones seleccionadas
     * - delete_all: elimina todas las revisiones del post
     */
    public function bulkRevisions($postId)
    {
        $this->checkPermission('blog.edit');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        $post = BlogPost::find((int)$postId);
        if (!$post) {
            flash('error', __('blog.post.error_not_found'));
            header("Location: /musedock/blog/posts");
            exit;
        }

        $action = $_POST['action'] ?? '';

        try {
            $pdo = Database::connect();
            $pdo->beginTransaction();

            $deletedCount = 0;

            if ($action === 'delete_selected') {
                $revisionIds = $_POST['revision_ids'] ?? [];
                if (!is_array($revisionIds)) {
                    $revisionIds = [];
                }

                $revisionIds = array_values(array_unique(array_filter(array_map('intval', $revisionIds), fn($v) => $v > 0)));

                if (empty($revisionIds)) {
                    $pdo->rollBack();
                    flash('error', __('blog.post.error_bulk_revision_no_selection'));
                    header("Location: /musedock/blog/posts/{$postId}/revisions");
                    exit;
                }

                $placeholders = implode(',', array_fill(0, count($revisionIds), '?'));
                $params = array_merge($revisionIds, [(int)$postId]);
                $deleteStmt = $pdo->prepare("
                    DELETE FROM blog_post_revisions
                    WHERE id IN ({$placeholders}) AND post_id = ? AND (tenant_id IS NULL OR tenant_id = 0)
                ");
                $deleteStmt->execute($params);
                $deletedCount = (int)$deleteStmt->rowCount();

                flash('success', __('blog.post.success_bulk_revisions_deleted', ['count' => $deletedCount]));
            } elseif ($action === 'delete_all') {
                $deleteStmt = $pdo->prepare("
                    DELETE FROM blog_post_revisions
                    WHERE post_id = ? AND (tenant_id IS NULL OR tenant_id = 0)
                ");
                $deleteStmt->execute([(int)$postId]);
                $deletedCount = (int)$deleteStmt->rowCount();

                flash('success', __('blog.post.success_bulk_revisions_deleted', ['count' => $deletedCount]));
            } else {
                $pdo->rollBack();
                flash('error', __('blog.post.error_bulk_revision_invalid_action'));
                header("Location: /musedock/blog/posts/{$postId}/revisions");
                exit;
            }

            $updateCountStmt = $pdo->prepare("
                UPDATE blog_posts
                SET revision_count = (
                    SELECT COUNT(*)
                    FROM blog_post_revisions
                    WHERE post_id = ? AND (tenant_id IS NULL OR tenant_id = 0)
                )
                WHERE id = ? AND (tenant_id IS NULL OR tenant_id = 0)
            ");
            $updateCountStmt->execute([(int)$postId, (int)$postId]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if (isset($pdo) && $pdo instanceof \PDO && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log("Error en bulkRevisions CMS post {$postId}: " . $e->getMessage());
            flash('error', __('blog.post.error_revision_delete'));
        }

        header("Location: /musedock/blog/posts/{$postId}/revisions");
        exit;
    }

    /**
     * Vista previa de una revisión
     */
    public function previewRevision($postId, $revisionId)
    {
        $this->checkPermission('blog.view');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        $revision = \Blog\Models\BlogPostRevision::find((int)$revisionId);

        if (!$revision || $revision->post_id != $postId) {
            flash('error', __('blog.post.error_revision_not_found'));
            header("Location: /musedock/blog/posts/{$postId}/revisions");
            exit;
        }

        return View::renderSuperadmin('blog.posts.preview-revision', [
            'title' => 'Preview: ' . e($revision->title),
            'revision' => $revision,
            'post' => BlogPost::find($postId),
        ]);
    }

    /**
     * Comparar dos revisiones
     */
    public function compareRevisions($postId, $id1, $id2)
    {
        $this->checkPermission('blog.view');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        $revision1 = \Blog\Models\BlogPostRevision::find((int)$id1);
        $revision2 = \Blog\Models\BlogPostRevision::find((int)$id2);

        if (!$revision1 || !$revision2 || $revision1->post_id != $postId || $revision2->post_id != $postId) {
            flash('error', __('blog.post.error_revisions_not_found'));
            header("Location: /musedock/blog/posts/{$postId}/revisions");
            exit;
        }

        $diff = $revision1->diffWith($revision2);

        return View::renderSuperadmin('blog.posts.compare-revisions', [
            'title' => 'Comparar revisiones',
            'post' => BlogPost::find($postId),
            'revision1' => $revision1,
            'revision2' => $revision2,
            'diff' => $diff,
        ]);
    }

    /**
     * Mostrar papelera de posts
     */
    public function trash()
    {
        $this->checkPermission('blog.view');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        // Obtener posts en papelera
        $posts = BlogPost::where('status', 'trash')
                        ->whereNull('tenant_id')
                        ->orderBy('updated_at', 'DESC')
                        ->get();

        // Obtener info de papelera
        $pdo = Database::connect();
        $trashInfo = [];
        foreach ($posts as $post) {
            $stmt = $pdo->prepare("SELECT * FROM blog_posts_trash WHERE post_id = ? LIMIT 1");
            $stmt->execute([$post->id]);
            $trashInfo[$post->id] = $stmt->fetch(\PDO::FETCH_ASSOC);
        }

        return View::renderSuperadmin('blog.posts.trash', [
            'title' => 'Papelera de posts',
            'posts' => $posts,
            'trashInfo' => $trashInfo,
        ]);
    }

    /**
     * Restaurar un post desde la papelera
     */
    public function restoreFromTrash($id)
    {
        $this->checkPermission('blog.edit');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        $pdo = Database::connect();
        $postId = (int)$id;

        // Verificar que el post existe en papelera
        $stmt = $pdo->prepare("SELECT id FROM blog_posts WHERE id = ? AND status = 'trash' AND (tenant_id IS NULL OR tenant_id = 0)");
        $stmt->execute([$postId]);
        $post = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$post) {
            flash('error', __('blog.post.error_not_found_in_trash'));
            header("Location: /musedock/blog/posts/trash");
            exit;
        }

        // Un enlace de vista previa anterior a la papelera no revive al restaurar
        \Screenart\Musedock\Services\BlogPreview::statusChanged($postId, 'trash');

        // Restaurar usando SQL directo
        $updateSql = "UPDATE blog_posts SET status = 'draft', updated_at = NOW() WHERE id = {$postId}";
        $pdo->exec($updateSql);

        // Eliminar de papelera
        $stmt = $pdo->prepare("DELETE FROM blog_posts_trash WHERE post_id = ?");
        $stmt->execute([$postId]);

        // Crear revisión - cargar el modelo BlogPost para esto
        $postModel = BlogPost::find($postId);
        if ($postModel) {
            \Blog\Models\BlogPostRevision::createFromPost($postModel, 'restored', 'Restaurado desde papelera');
        }

        flash('success', __('blog.post.success_restored'));
        header("Location: /musedock/blog/posts/{$postId}/edit");
        exit;
    }

    /**
     * Eliminar permanentemente un post
     */
    public function forceDelete($id)
    {
        $this->checkPermission('blog.delete');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        $post = BlogPost::where('id', $id)
                        ->where('status', 'trash')
                        ->first();

        if (!$post) {
            flash('error', __('blog.post.error_not_found_in_trash'));
            header("Location: /musedock/blog/posts/trash");
            exit;
        }

        try {
            $pdo = Database::connect();

            // Eliminar revisiones
            $stmt = $pdo->prepare("DELETE FROM blog_post_revisions WHERE post_id = ?");
            $stmt->execute([$id]);

            // Eliminar de papelera
            $stmt = $pdo->prepare("DELETE FROM blog_posts_trash WHERE post_id = ?");
            $stmt->execute([$id]);

            // Eliminar relaciones
            $stmt = $pdo->prepare("DELETE FROM blog_post_categories WHERE post_id = ?");
            $stmt->execute([$id]);

            $stmt = $pdo->prepare("DELETE FROM blog_post_tags WHERE post_id = ?");
            $stmt->execute([$id]);

            // Eliminar traducciones
            $stmt = $pdo->prepare("DELETE FROM blog_post_translations WHERE post_id = ?");
            $stmt->execute([$id]);

            // Eliminar post
            $stmt = $pdo->prepare("DELETE FROM blog_posts WHERE id = ?");
            $stmt->execute([$id]);

            flash('success', __('blog.post.success_permanently_deleted'));
        } catch (\Exception $e) {
            error_log("Error al eliminar permanentemente el post: " . $e->getMessage());
            flash('error', __('blog.post.error_delete', ['error' => '']));
        }

        header("Location: /musedock/blog/posts/trash");
        exit;
    }

    /**
     * Autoguardar un post (AJAX endpoint)
     */
    public function autosave($id)
    {
        $this->checkPermission('blog.edit');
        if (session_status() !== PHP_SESSION_ACTIVE) { session_start(); }

        header('Content-Type: application/json');

        $post = BlogPost::find($id);
        if (!$post) {
            echo json_encode(['success' => false, 'message' => 'Post no encontrado']);
            exit;
        }

        // Obtener datos JSON del body
        $rawData = file_get_contents('php://input');
        $data = json_decode($rawData, true);

        if (!$data) {
            echo json_encode(['success' => false, 'message' => 'Datos inválidos']);
            exit;
        }

        try {
            // Actualizar campos del post
            if (isset($data['title'])) $post->title = $data['title'];
            if (isset($data['content'])) $post->content = $data['content'];
            if (isset($data['excerpt'])) $post->excerpt = $data['excerpt'];

            $post->updated_at = date('Y-m-d H:i:s');
            $post->save();

            // Crear revisión de tipo autosave
            \Blog\Models\BlogPostRevision::createFromPost($post, 'autosave', 'Autoguardado');

            echo json_encode([
                'success' => true,
                'message' => 'Autoguardado exitoso',
                'timestamp' => date('Y-m-d H:i:s')
            ]);
        } catch (\Exception $e) {
            error_log("Error en autosave: " . $e->getMessage());
            echo json_encode(['success' => false, 'message' => 'Error al autoguardar']);
        }

        exit;
    }

    /**
     * Check if selected categories include a "docs" category (or child of docs).
     * Returns 'docs' prefix if applicable, null otherwise.
     */
    private function getDocsPrefixIfApplicable($pdo, array $categoryIds, $tenantId): ?string
    {
        if (empty($categoryIds)) return null;

        if ($tenantId) {
            $stmt = $pdo->prepare("SELECT id FROM blog_categories WHERE slug = 'docs' AND tenant_id = ? LIMIT 1");
            $stmt->execute([$tenantId]);
        } else {
            $stmt = $pdo->prepare("SELECT id FROM blog_categories WHERE slug = 'docs' AND tenant_id IS NULL LIMIT 1");
            $stmt->execute();
        }
        $docsRootId = $stmt->fetchColumn();
        if (!$docsRootId) return null;

        $placeholders = implode(',', array_fill(0, count($categoryIds), '?'));
        $stmt = $pdo->prepare("SELECT 1 FROM blog_categories WHERE id IN ($placeholders) AND (id = ? OR parent_id = ?) LIMIT 1");
        $params = array_merge($categoryIds, [$docsRootId, $docsRootId]);
        $stmt->execute($params);

        return $stmt->fetchColumn() ? 'docs' : null;
    }
}
