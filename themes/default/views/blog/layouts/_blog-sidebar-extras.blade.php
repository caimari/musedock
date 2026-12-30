{{-- Blog Sidebar Extras: Search, Related Posts, Popular Tags, Popular Categories (orderable) --}}
@php
    $showSidebarSearch = themeOption('blog.blog_sidebar_search', false);
    $showRelatedPosts = themeOption('blog.blog_sidebar_related_posts', true);
    $relatedPostsCount = (int) themeOption('blog.blog_sidebar_related_posts_count', 4);
    $showSidebarTags = themeOption('blog.blog_sidebar_tags', true);
    $showSidebarCategories = themeOption('blog.blog_sidebar_categories', true);

    $urbanSidebar = themeOption('blog.blog_layout', 'grid') === 'urban';
    // Orden configurable
    $__sidebarBlocks = [];
    if ($showSidebarSearch) $__sidebarBlocks[] = ['type' => 'search', 'order' => (int) themeOption('blog.blog_sidebar_search_order', 1)];
    if ($showRelatedPosts) $__sidebarBlocks[] = ['type' => 'related', 'order' => (int) themeOption('blog.blog_sidebar_related_posts_order', 2)];
    if ($showSidebarCategories) $__sidebarBlocks[] = ['type' => 'categories', 'order' => (int) themeOption('blog.blog_sidebar_categories_order', 3)];
    if ($showSidebarTags) $__sidebarBlocks[] = ['type' => 'tags', 'order' => (int) themeOption('blog.blog_sidebar_tags_order', 4)];
    usort($__sidebarBlocks, fn($a, $b) => $a['order'] - $b['order']);
@endphp

{!! render_ad_slot('sidebar-top') !!}

@if(!empty($__sidebarBlocks))
@php
    $sidebarRelatedPosts = [];
    $sidebarPopularTags = [];
    $sidebarPopularCategories = [];

    try {
        $pdo = \Screenart\Musedock\Database::connect();
        $tenantId = tenant_id();
        $currentPostId = $post->id ?? 0;
        // Las guías (docs) viven en /docs/ y van en su propio bloque: los «posts relacionados» de una entrada del blog son solo del blog
        $__isDocs = ($post->post_type ?? 'post') === 'docs';
        $__relTypeSql = $__isDocs ? "AND bp.post_type = 'docs'" : "AND COALESCE(bp.post_type, 'post') <> 'docs'";
        $__relTypeSqlNoAlias = $__isDocs ? "AND post_type = 'docs'" : "AND COALESCE(post_type, 'post') <> 'docs'";

        // Entrevistas en su propio bloque (2026-12-29): si el sitio tiene categoría «Interviews/Entrevistas» Y además publica
        // otros artículos, «Posts relacionados» deja fuera las entrevistas y estas salen aparte. Si todo son entrevistas, nada cambia.
        $sidebarInterviews = [];
        $__intCatIds = [];
        if ($showRelatedPosts && $currentPostId && !$__isDocs && !$urbanSidebar && $tenantId) {
            $__ic = $pdo->prepare("SELECT id FROM blog_categories WHERE tenant_id = ? AND slug ~* '^(interviews?|entrevistas?|entrevistes)$'");
            $__ic->execute([(int) $tenantId]);
            $__intCatIds = array_map('intval', $__ic->fetchAll(\PDO::FETCH_COLUMN));
            if ($__intCatIds) {
                $__intIn = implode(',', $__intCatIds);
                $__others = $pdo->prepare("SELECT 1 FROM blog_posts p WHERE p.tenant_id = ? AND p.id <> ? AND p.status = 'published' AND p.deleted_at IS NULL
                    AND COALESCE(p.post_type, 'post') <> 'docs' AND NOT EXISTS (SELECT 1 FROM blog_post_categories pc WHERE pc.post_id = p.id AND pc.category_id IN ({$__intIn})) LIMIT 1");
                $__others->execute([(int) $tenantId, (int) $currentPostId]);
                if ($__others->fetchColumn()) {
                    $__notInt = " AND NOT EXISTS (SELECT 1 FROM blog_post_categories __pc WHERE __pc.post_id = %s AND __pc.category_id IN ({$__intIn}))";
                    $__relTypeSql .= sprintf($__notInt, 'bp.id');
                    $__relTypeSqlNoAlias .= sprintf($__notInt, 'blog_posts.id');
                } else {
                    $__intCatIds = [];
                }
            }
        }

        // --- Related Posts ---
        if ($showRelatedPosts && $currentPostId && !$urbanSidebar) {
            $limit = max(1, min(12, $relatedPostsCount));

            $catIds = [];
            $tagIds = [];
            if (!empty($post->categories)) {
                foreach ($post->categories as $c) {
                    $catIds[] = $c->id;
                }
            }
            if (!empty($post->tags)) {
                foreach ($post->tags as $t) {
                    $tagIds[] = $t->id;
                }
            }

            $relatedIds = [];

            // First: posts sharing categories or tags
            if (!empty($catIds) || !empty($tagIds)) {
                $unionParts = [];
                $unionParams = [];

                if (!empty($catIds)) {
                    $catPlaceholders = implode(',', array_fill(0, count($catIds), '?'));
                    $unionParts[] = "SELECT DISTINCT pc.post_id FROM blog_post_categories pc WHERE pc.category_id IN ({$catPlaceholders})";
                    $unionParams = array_merge($unionParams, $catIds);
                }
                if (!empty($tagIds)) {
                    $tagPlaceholders = implode(',', array_fill(0, count($tagIds), '?'));
                    $unionParts[] = "SELECT DISTINCT pt.post_id FROM blog_post_tags pt WHERE pt.tag_id IN ({$tagPlaceholders})";
                    $unionParams = array_merge($unionParams, $tagIds);
                }

                $unionSql = implode(' UNION ', $unionParts);

                if ($tenantId) {
                    $sql = "SELECT bp.id, bp.tenant_id, bp.base_locale, bp.title, bp.slug, bp.featured_image, bp.hide_featured_image, bp.published_at, bp.created_at
                            FROM blog_posts bp
                            WHERE bp.id IN ({$unionSql})
                              AND bp.id != ?
                              AND bp.tenant_id = ?
                              AND bp.status = 'published' AND (bp.visibility = 'public' OR bp.visibility IS NULL) AND bp.deleted_at IS NULL {$__relTypeSql}
                            ORDER BY RANDOM()
                            LIMIT {$limit}";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(array_merge($unionParams, [$currentPostId, $tenantId]));
                } else {
                    $sql = "SELECT bp.id, bp.tenant_id, bp.base_locale, bp.title, bp.slug, bp.featured_image, bp.hide_featured_image, bp.published_at, bp.created_at
                            FROM blog_posts bp
                            WHERE bp.id IN ({$unionSql})
                              AND bp.id != ?
                              AND bp.tenant_id IS NULL
                              AND bp.status = 'published' AND (bp.visibility = 'public' OR bp.visibility IS NULL) AND bp.deleted_at IS NULL {$__relTypeSql}
                            ORDER BY RANDOM()
                            LIMIT {$limit}";
                    $stmt = $pdo->prepare($sql);
                    $stmt->execute(array_merge($unionParams, [$currentPostId]));
                }
                $sidebarRelatedPosts = $stmt->fetchAll(\PDO::FETCH_OBJ);
                foreach ($sidebarRelatedPosts as $rp) {
                    $relatedIds[] = $rp->id;
                }
            }

            // Fill remaining slots with recent posts
            $remaining = $limit - count($sidebarRelatedPosts);
            if ($remaining > 0) {
                $excludeIds = array_merge([$currentPostId], $relatedIds);
                $excludePlaceholders = implode(',', array_fill(0, count($excludeIds), '?'));
                if ($tenantId) {
                    $stmt = $pdo->prepare("
                        SELECT id, tenant_id, base_locale, title, slug, featured_image, hide_featured_image, published_at, created_at
                        FROM blog_posts
                        WHERE id NOT IN ({$excludePlaceholders})
                          AND tenant_id = ?
                          AND status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL {$__relTypeSqlNoAlias}
                        ORDER BY RANDOM()
                        LIMIT {$remaining}
                    ");
                    $stmt->execute(array_merge($excludeIds, [$tenantId]));
                } else {
                    $stmt = $pdo->prepare("
                        SELECT id, tenant_id, base_locale, title, slug, featured_image, hide_featured_image, published_at, created_at
                        FROM blog_posts
                        WHERE id NOT IN ({$excludePlaceholders})
                          AND tenant_id IS NULL
                          AND status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL {$__relTypeSqlNoAlias}
                        ORDER BY RANDOM()
                        LIMIT {$remaining}
                    ");
                    $stmt->execute($excludeIds);
                }
                $fillPosts = $stmt->fetchAll(\PDO::FETCH_OBJ);
                $sidebarRelatedPosts = array_merge($sidebarRelatedPosts, $fillPosts);
            }

            // Entrevistas: las más recientes, sin la que se está leyendo
            if ($__intCatIds) {
                $__iq = $pdo->prepare("SELECT bp.id, bp.tenant_id, bp.base_locale, bp.title, bp.slug, bp.featured_image, bp.hide_featured_image, bp.published_at, bp.created_at
                    FROM blog_posts bp
                    WHERE bp.tenant_id = ? AND bp.id <> ? AND bp.status = 'published' AND (bp.visibility = 'public' OR bp.visibility IS NULL) AND bp.deleted_at IS NULL
                      AND (bp.published_at IS NULL OR bp.published_at <= now())
                      AND EXISTS (SELECT 1 FROM blog_post_categories pc WHERE pc.post_id = bp.id AND pc.category_id IN (" . implode(',', $__intCatIds) . "))
                    ORDER BY COALESCE(bp.published_at, bp.created_at) DESC
                    LIMIT {$limit}");
                $__iq->execute([(int) $tenantId, (int) $currentPostId]);
                $sidebarInterviews = $__iq->fetchAll(\PDO::FETCH_OBJ);
            }

            // En /es/… (u otro idioma no base): título y enlace de la traducción, como «Anterior/Siguiente»
            $__relLang = function_exists('detectLanguage') ? (string) detectLanguage() : '';
            $__localize = function (array $__list) use ($pdo, $__relLang) {
                if (!$__list || $__relLang === '') {
                    return;
                }
                $__relPaths = \Screenart\Musedock\Services\LanguageUrl::postPathsBatch($__list);
                $__relTr = [];
                $__relIds = array_map(fn ($p) => (int) $p->id, $__list);
                $__q = $pdo->prepare('SELECT post_id, title FROM blog_post_translations WHERE locale = ? AND post_id = ANY (?::int[])');
                $__q->execute([$__relLang, '{' . implode(',', $__relIds) . '}']);
                foreach ($__q->fetchAll(\PDO::FETCH_OBJ) as $__r) {
                    $__relTr[(int) $__r->post_id] = trim((string) $__r->title);
                }
                foreach ($__list as $__rp) {
                    $__own = $__relPaths[(int) $__rp->id] ?? [];
                    if (count($__own) < 2 || empty($__own[$__relLang])) {
                        continue;
                    }
                    $__rp->public_url = $__own[$__relLang];
                    if ($__relLang !== (string) ($__rp->base_locale ?: site_default_language()) && !empty($__relTr[(int) $__rp->id])) {
                        $__rp->title = $__relTr[(int) $__rp->id];
                    }
                }
            };
            $__localize($sidebarRelatedPosts);
            $__localize($sidebarInterviews);
        }

        // --- Guías relacionadas (docs), en una entrada del blog: sin imagen, enlazando a /docs/… en el idioma de la página ---
        $sidebarRelatedGuides = [];
        if ($showRelatedPosts && $currentPostId && !$__isDocs) {
            $__urlLang = \Screenart\Musedock\Services\LanguageUrl::prefixLanguage();
            $__stmt = $pdo->prepare("SELECT p.id, p.tenant_id, p.slug, p.base_locale, p.title, p.published_at, p.created_at, tr.title AS tr_title
                FROM blog_posts p
                LEFT JOIN blog_post_translations tr ON tr.post_id = p.id AND tr.locale = ?
                WHERE p.post_type = 'docs' AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL AND " . ($tenantId ? 'p.tenant_id = ' . (int) $tenantId : 'p.tenant_id IS NULL') . "
                ORDER BY COALESCE(p.published_at, p.created_at) DESC LIMIT 300");
            $__stmt->execute([(string) ($__urlLang ?? '')]);
            $__docs = $__stmt->fetchAll(\PDO::FETCH_OBJ);
            if ($__urlLang !== null) {
                $__docs = array_values(array_filter($__docs, fn ($d) => !empty($d->tr_title))); // en /en/…, solo guías traducidas
            }
            if ($__docs) {
                // Relevancia: palabras de 5+ letras del título y las palabras clave de la entrada que aparecen en el título de la guía
                $__norm = fn ($s) => strtr(mb_strtolower((string) $s), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
                $__words = array_unique(array_filter(preg_split('/[^a-z0-9]+/', $__norm(($post->title ?? '') . ' ' . ($post->seo_keywords ?? ''))), fn ($w) => strlen($w) >= 5));
                foreach ($__docs as $__i => $__d) {
                    $__t = $__norm($__d->title . ' ' . $__d->tr_title . ' ' . $__d->slug);
                    $__d->score = 0;
                    foreach ($__words as $__w) {
                        $__d->score += str_contains($__t, $__w) ? 1 : 0;
                    }
                    $__d->rank = $__i;
                }
                usort($__docs, fn ($a, $b) => [$b->score, $a->rank] <=> [$a->score, $b->rank]);
                foreach (array_slice($__docs, 0, max(1, min(12, $relatedPostsCount))) as $__d) {
                    $__paths = \Screenart\Musedock\Services\LanguageUrl::postPaths($__d);
                    $__base = (string) ($__d->base_locale ?: site_default_language());
                    $__d->url = ($__urlLang !== null && isset($__paths[$__urlLang])) ? $__paths[$__urlLang] : ($__paths[$__base] ?? ('/docs/' . $__d->slug));
                    $__d->label = ($__urlLang !== null && $__d->tr_title) ? $__d->tr_title : $__d->title;
                    $sidebarRelatedGuides[] = $__d;
                }
            }
        }

        // --- Popular Tags ---
        if ($showSidebarTags) {
            if ($tenantId) {
                $stmt = $pdo->prepare("
                    SELECT t.id, t.name, t.slug, t.color, COUNT(pt.post_id) as post_count
                    FROM blog_tags t
                    INNER JOIN blog_post_tags pt ON t.id = pt.tag_id
                    INNER JOIN blog_posts bp ON bp.id = pt.post_id
                    WHERE bp.tenant_id = ? AND bp.status = 'published' AND (bp.visibility = 'public' OR bp.visibility IS NULL) AND bp.deleted_at IS NULL
                    GROUP BY t.id, t.name, t.slug, t.color
                    ORDER BY post_count DESC
                    LIMIT 10
                ");
                $stmt->execute([$tenantId]);
            } else {
                $stmt = $pdo->query("
                    SELECT t.id, t.name, t.slug, t.color, COUNT(pt.post_id) as post_count
                    FROM blog_tags t
                    INNER JOIN blog_post_tags pt ON t.id = pt.tag_id
                    INNER JOIN blog_posts bp ON bp.id = pt.post_id
                    WHERE bp.tenant_id IS NULL AND bp.status = 'published' AND (bp.visibility = 'public' OR bp.visibility IS NULL) AND bp.deleted_at IS NULL
                    GROUP BY t.id, t.name, t.slug, t.color
                    ORDER BY post_count DESC
                    LIMIT 10
                ");
            }
            $sidebarPopularTags = $stmt->fetchAll(\PDO::FETCH_OBJ);
            \Screenart\Musedock\Services\TagTranslation::apply($sidebarPopularTags);
        }

        // --- Popular Categories ---
        if ($showSidebarCategories) {
            if ($tenantId) {
                $stmt = $pdo->prepare("
                    SELECT c.id, c.name, c.slug, COUNT(pc.post_id) as post_count
                    FROM blog_categories c
                    INNER JOIN blog_post_categories pc ON c.id = pc.category_id
                    INNER JOIN blog_posts bp ON bp.id = pc.post_id
                    WHERE bp.tenant_id = ? AND bp.status = 'published' AND (bp.visibility = 'public' OR bp.visibility IS NULL) AND bp.deleted_at IS NULL
                    GROUP BY c.id, c.name, c.slug
                    ORDER BY post_count DESC
                    LIMIT 10
                ");
                $stmt->execute([$tenantId]);
            } else {
                $stmt = $pdo->query("
                    SELECT c.id, c.name, c.slug, COUNT(pc.post_id) as post_count
                    FROM blog_categories c
                    INNER JOIN blog_post_categories pc ON c.id = pc.category_id
                    INNER JOIN blog_posts bp ON bp.id = pc.post_id
                    WHERE bp.tenant_id IS NULL AND bp.status = 'published' AND (bp.visibility = 'public' OR bp.visibility IS NULL) AND bp.deleted_at IS NULL
                    GROUP BY c.id, c.name, c.slug
                    ORDER BY post_count DESC
                    LIMIT 10
                ");
            }
            $sidebarPopularCategories = $stmt->fetchAll(\PDO::FETCH_OBJ);

            \Screenart\Musedock\Services\CategoryTranslation::apply($sidebarPopularCategories);
        }

    } catch (\Exception $e) {
        // Silent fallback
    }
@endphp

{{-- Render blocks in configured order --}}
@foreach($__sidebarBlocks as $__block)
@if($__block['type'] === 'related' && $urbanSidebar && !empty($post->id))
@include('blog.layouts._urban-sidebar-data')
@endif

    @if($__block['type'] === 'search')
    <div class="sidebar-extras-section mb-4">
        <h5 class="sidebar-extras-title">{{ __('search.search') }}</h5>
        <form action="{{ url('/search') }}" method="GET">
            <div style="display:flex; border: 1px solid #e0e0e0; border-radius: 8px; overflow: hidden;">
                <input type="text" name="q" placeholder="{{ __('search.search') }}..." required minlength="2" style="flex:1; border:none; padding: 10px 14px; font-size: 14px; outline:none;">
                <button type="submit" style="border:none; background: var(--header-link-hover-color, #111827); color: #fff; padding: 10px 16px; cursor:pointer;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                </button>
            </div>
        </form>
    </div>
    @endif

    @if($__block['type'] === 'related' && !$urbanSidebar)
    @foreach([[__('blog.related_posts'), $sidebarRelatedPosts, 'related'], [__('blog.sidebar_interviews'), $sidebarInterviews ?? [], 'interviews']] as [$__relBlockTitle, $__relBlockPosts, $__relBlockKind])
    @if(!empty($__relBlockPosts))
    <div class="sidebar-extras-section mb-4 sidebar-block-{{ $__relBlockKind }}">
        <h5 class="sidebar-extras-title">{{ $__relBlockTitle }}</h5>
        @foreach($__relBlockPosts as $relatedPost)
        <div class="sidebar-related-card mb-3">
            <a href="{{ $relatedPost->public_url ?? blog_url($relatedPost->slug) }}" class="d-flex text-decoration-none">
                @php
                    if ($relatedPost->featured_image && !($relatedPost->hide_featured_image ?? false)) {
                        $relImgOrig = (str_starts_with($relatedPost->featured_image, '/') || str_starts_with($relatedPost->featured_image, 'http'))
                            ? $relatedPost->featured_image
                            : asset($relatedPost->featured_image);
                        $relImg = media_thumb_url($relImgOrig);
                    } else {
                        $relImg = '/assets/themes/default/img/blog-default.svg';
                    }
                    $relDate = $relatedPost->published_at ?? $relatedPost->created_at;
                    $relDateStr = $relDate instanceof \DateTime ? $relDate->format('d/m/Y') : date('d/m/Y', strtotime($relDate));
                @endphp
                @if(!empty($relatedPost->featured_image) && !($relatedPost->hide_featured_image ?? false))
                <div class="sidebar-related-img flex-shrink-0" style="width: 80px; height: 80px; overflow: hidden; border-radius: 6px; background: #f0f2f5; display: flex; align-items: center; justify-content: center;">
                    <img src="{{ $relImg }}" alt="{{ $relatedPost->title }}" loading="lazy" style="width: 100% !important; height: 100% !important; object-fit: cover; object-position: center;">
                </div>
                @endif
                <div class="d-flex flex-column justify-content-center" style="margin-left: {{ !empty($relatedPost->featured_image) && !($relatedPost->hide_featured_image ?? false) ? '14px' : '0' }}; min-width: 0;">
                    <h6 class="mb-1 sidebar-related-title">{{ $relatedPost->title }}</h6>
                    <small class="text-muted" style="font-size: .75rem;"><i class="far fa-calendar"></i> {{ $relDateStr }}</small>
                </div>
            </a>
        </div>
        @endforeach
    </div>
    @endif
    @endforeach
    @endif

    @if($__block['type'] === 'related' && !empty($sidebarRelatedGuides))
    <div class="sidebar-extras-section mb-4">
        <h5 class="sidebar-extras-title">{{ __('blog.related_guides') }}</h5>
        <ul class="list-unstyled mb-0 sidebar-related-guides">
            @foreach($sidebarRelatedGuides as $relatedGuide)
            <li style="padding: 9px 0; border-bottom: 1px solid #eef0f3;">
                <a href="{{ $relatedGuide->url }}" class="text-decoration-none d-flex" style="gap: 10px; align-items: flex-start;">
                    <i class="far fa-file-alt" style="margin-top: 4px; opacity: .55;"></i>
                    <span class="sidebar-related-title" style="font-weight: 600; line-height: 1.35;">{{ $relatedGuide->label }}</span>
                </a>
            </li>
            @endforeach
        </ul>
    </div>
    @endif

    @if($__block['type'] === 'tags' && !empty($sidebarPopularTags))
    <div class="sidebar-extras-section mb-4">
        <h5 class="sidebar-extras-title">{{ __('blog.popular_tags') }}</h5>
        <div class="sidebar-tags-cloud">
            @foreach($sidebarPopularTags as $sTag)
            @php
                $__sc = !empty($sTag->color) ? trim($sTag->color) : null;
                if ($__sc) {
                    $__sh = ltrim($__sc, '#');
                    if (strlen($__sh) === 3) { $__sh = $__sh[0].$__sh[0].$__sh[1].$__sh[1].$__sh[2].$__sh[2]; }
                    $__sr = hexdec(substr($__sh,0,2)); $__sg = hexdec(substr($__sh,2,2)); $__sb = hexdec(substr($__sh,4,2));
                    $__ss = "background:rgba({$__sr},{$__sg},{$__sb},0.10);color:{$__sc};border-color:rgba({$__sr},{$__sg},{$__sb},0.32);";
                } else {
                    $__ss = '';
                }
            @endphp
            <a href="{{ blog_url($sTag->slug, 'tag') }}" class="sidebar-tag-pill" {!! $__ss ? 'style="'.$__ss.'"' : '' !!}>{{ $sTag->name }} <span class="sidebar-tag-count">{{ $sTag->post_count }}</span></a>
            @endforeach
        </div>
    </div>
    @endif

    @if($__block['type'] === 'categories' && !empty($sidebarPopularCategories))
    <div class="sidebar-extras-section mb-4">
        <h5 class="sidebar-extras-title">{{ __('blog.popular_categories') }}</h5>
        <ul class="sidebar-categories-list list-unstyled mb-0">
            @foreach($sidebarPopularCategories as $sCat)
            <li class="sidebar-category-item">
                <a href="{{ blog_url($sCat->slug, 'category') }}" class="d-flex justify-content-between align-items-center">
                    <span>{{ $sCat->name }}</span>
                    <span class="sidebar-cat-count">{{ $sCat->post_count }}</span>
                </a>
            </li>
            @endforeach
        </ul>
    </div>
    @endif

@endforeach

<style>
.sidebar-extras-section {
    background: #fff;
    padding: 20px;
    border-radius: 8px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.05);
}
.sidebar-extras-title {
    font-size: 1rem;
    font-weight: 600;
    color: #333;
    margin-bottom: 15px;
    padding-bottom: 10px;
    border-bottom: 2px solid #f0f0f0;
}
.sidebar-related-title {
    font-size: .85rem;
    line-height: 1.3;
    font-weight: 600;
    color: #333;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.sidebar-related-card a:hover .sidebar-related-title {
    color: #e74c3c !important;
}
.sidebar-tags-cloud {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.sidebar-tag-pill {
    display: inline-flex;
    align-items: center;
    padding: 5px 14px;
    font-size: .78rem;
    font-weight: 500;
    letter-spacing: 0.02em;
    text-transform: uppercase;
    color: #4a5568;
    background: #f7fafc;
    border: 1px solid #e2e8f0;
    border-radius: 4px;
    text-decoration: none;
    transition: all .2s;
    white-space: nowrap;
}
.sidebar-tag-pill:hover {
    color: #fff;
    background: var(--header-link-hover-color, #e74c3c);
    border-color: var(--header-link-hover-color, #e74c3c);
    text-decoration: none;
}
.sidebar-tag-pill:visited {
    color: #4a5568;
}
.sidebar-tag-pill:hover:visited {
    color: #fff;
}
.sidebar-tag-count {
    font-size: .65rem;
    color: #a0aec0;
    margin-left: 5px;
}
.sidebar-tag-pill:hover .sidebar-tag-count {
    color: rgba(255,255,255,0.8);
}
.sidebar-categories-list .sidebar-category-item {
    border-bottom: 1px solid #f0f0f0;
}
.sidebar-categories-list .sidebar-category-item:last-child {
    border-bottom: none;
}
.sidebar-categories-list .sidebar-category-item a {
    display: flex;
    padding: 10px 0;
    color: #4a5568;
    text-decoration: none;
    font-size: .9rem;
    transition: color .2s;
}
.sidebar-categories-list .sidebar-category-item a:hover {
    color: #e74c3c;
}
.sidebar-categories-list .sidebar-category-item a:visited {
    color: #4a5568;
}
.sidebar-categories-list .sidebar-category-item a:hover:visited {
    color: #e74c3c;
}
.sidebar-cat-count {
    background: #f0f2f5;
    color: #666;
    font-size: .75rem;
    font-weight: 600;
    padding: 2px 8px;
    border-radius: 12px;
    min-width: 28px;
    text-align: center;
}
</style>
@endif

{!! render_ad_slot('sidebar-bottom') !!}
