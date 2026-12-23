{{-- Blog Single: Documentation Template --}}
{{-- Used when a post belongs to a category with slug "docs" or child of "docs" --}}
@extends('layouts.app')

@php
    // Versión en el idioma que se está viendo (el controlador ya aplica la traducción)
    $__doc = $translation ?? $post;
    $__lang = detectLanguage();
    $__isEn = $__lang === 'en';
    $__t = fn (string $es, string $en) => $__isEn ? $en : $es;
    // Índice de la documentación en el idioma de esta guía (/en/docs si hay índice en ese idioma)
    $__docsBase = ($__lang !== site_default_language() && blog_language_lists_enabled()
        && \Screenart\Musedock\Services\LanguageUrl::siteHasPostsIn($__lang, true)) ? '/' . $__lang . '/docs' : '/docs';
    // Nombres de secciones en inglés (las categorías no tienen traducciones propias)
    $__sectionEn = [
        'Documentación' => 'Documentation', 'Presentación' => 'Getting started', 'Configuración' => 'Configuration',
        'Temas' => 'Themes', 'Módulos y Plugins' => 'Modules & plugins', 'Plantillas Legales' => 'Legal templates',
        'API REST' => 'REST API', 'Multi-tenancy' => 'Multi-tenancy', 'Despliegue' => 'Deployment',
        'Certificados y DNS' => 'Certificates & DNS', 'Dominios y SSL' => 'Domains & SSL', 'Caddy y Despliegue' => 'Caddy & deployment',
        'Seguridad' => 'Security', 'Cluster y Alta Disponibilidad' => 'Cluster & high availability', 'Base de Datos' => 'Database',
        'Facturación y Pagos' => 'Billing & payments', 'Tenants y Sitios' => 'Tenants & sites',
    ];
    $__secLabel = fn (string $name) => $__isEn ? ($__sectionEn[$name] ?? $name) : $name;
    $seoTitle = $__doc->seo_title ?: $__doc->title;
    $seoDesc = $__doc->seo_description ?: ($__doc->excerpt ?: mb_substr(strip_tags((string) $__doc->content), 0, 160));
@endphp

@section('title', tenant_id() === null ? seo_title_with_suffix($seoTitle, ['Docs | ' . site_setting('site_name', ''), site_setting('site_name', '')]) : $seoTitle . ' | Docs | ' . site_setting('site_name', ''))
@section('description', $seoDesc)
@section('keywords', $post->seo_keywords ?? '')
@section('og_title', $seoTitle)
@section('og_description', $seoDesc)
@section('og_type', 'article')
@if(!empty($post->robots_directive))
@section('robots', $post->robots_directive)
@endif

{{-- SEO del sitio principal: datos estructurados de la guía (TechArticle + migas) --}}
@if(tenant_id() === null)
@php
    $__ldTs = fn ($d) => $d instanceof \DateTimeInterface ? $d->getTimestamp() : ($d ? (strtotime((string) $d) ?: null) : null);
    $__ldUrl = seo_language_canonical() ?: url(\Screenart\Musedock\Services\LanguageUrl::originalPath());
    $__ldPub = $__ldTs($post->published_at) ? date('c', $__ldTs($post->published_at)) : null;
    $__ldMod = $__ldTs($post->updated_at ?? null) ? date('c', $__ldTs($post->updated_at)) : $__ldPub;
    $__ldSite = site_setting('site_name', 'MuseDock');
    $__ldDocs = [
        '@context' => 'https://schema.org',
        '@graph' => [
            array_filter([
                '@type' => 'TechArticle',
                '@id' => $__ldUrl . '#article',
                'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $__ldUrl],
                'url' => $__ldUrl,
                'headline' => mb_substr((string) $__doc->title, 0, 110),
                'description' => (string) $seoDesc,
                'inLanguage' => $__lang,
                'datePublished' => $__ldPub,
                'dateModified' => $__ldMod,
                'keywords' => $__doc->seo_keywords ?: null,
                'author' => ['@type' => 'Organization', 'name' => $__ldSite, 'url' => url('/')],
                'publisher' => ['@type' => 'Organization', 'name' => $__ldSite, 'url' => url('/')],
            ]),
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => $__ldSite, 'item' => url('/')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => $__t('Documentación', 'Documentation'), 'item' => url($__docsBase)],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => (string) $__doc->title, 'item' => $__ldUrl],
                ],
            ],
        ],
    ];
@endphp
@section('head_extra')
  <meta property="article:published_time" content="{{ $__ldPub }}">
  <meta property="article:modified_time" content="{{ $__ldMod }}">
@endsection
@section('json_ld')
  <script type="application/ld+json">{!! json_encode($__ldDocs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection
@endif

@section('content')
@include('partials.article-table-spacing')
@php
    $pdo = \Screenart\Musedock\Database::connect();
    $tenantId = tenant_id();
    $__tf = $tenantId ? "p.tenant_id = $tenantId" : "p.tenant_id IS NULL";
    $__sf = $tenantId ? "s.tenant_id = $tenantId" : "s.tenant_id IS NULL";

    // Build navigation: all published docs posts grouped by docs tree
    // Structure: docsNav[product_slug] = { name, sections: { section_slug: { name, posts: [...] } } }
    $docsNav = [];
    $catTf = $tenantId ? "tenant_id = $tenantId" : "tenant_id IS NULL";

    $docsRootStmt = $pdo->query("SELECT id FROM blog_categories WHERE slug = 'docs' AND $catTf LIMIT 1");
    $docsRootId = (int)($docsRootStmt->fetchColumn() ?: 0);

    $allCategories = [];
    $catRowsStmt = $pdo->query("SELECT id, parent_id, name, slug, description, \"order\" FROM blog_categories WHERE $catTf");
    foreach ($catRowsStmt->fetchAll(\PDO::FETCH_OBJ) as $catRow) {
        $allCategories[(int)$catRow->id] = $catRow;
    }

    $__trLocale = $pdo->quote($__lang);
    $navStmt = $pdo->query("
        SELECT p.id, COALESCE(tr.title, p.title) AS title, p.slug, tr.id AS tr_id, sl.slug AS tr_slug,
               c.id as cat_id, c.slug as cat_slug,
               COALESCE(s.prefix, 'docs') as url_prefix
        FROM blog_posts p
        LEFT JOIN blog_post_categories bpc ON bpc.post_id = p.id
        LEFT JOIN blog_categories c ON c.id = bpc.category_id
        LEFT JOIN slugs s ON s.reference_id = p.id AND s.module = 'blog' AND $__sf
        LEFT JOIN blog_post_translations tr ON tr.post_id = p.id AND tr.locale = $__trLocale
        LEFT JOIN slugs sl ON sl.reference_id = p.id AND sl.module = 'blog' AND sl.locale = $__trLocale AND " . str_replace('s.', 'sl.', $__sf) . "
        WHERE p.post_type = 'docs'
        AND p.status = 'published' AND (p.visibility = 'public' OR p.visibility IS NULL) AND p.deleted_at IS NULL
        AND $__tf
        ORDER BY p.title ASC
    ");
    $navRows = $navStmt->fetchAll(\PDO::FETCH_OBJ);
    // Versión con prefijo de idioma (/en/...): enlazar a la URL traducida de cada doc que la tenga
    $__urlLang = \Screenart\Musedock\Services\LanguageUrl::prefixLanguage();
    if ($__urlLang !== null) {
        foreach ($navRows as $__row) {
            if (!empty($__row->tr_id)) {
                $__row->url_prefix = $__urlLang . '/' . $__row->url_prefix;
                $__row->slug = $__row->tr_slug ?: $__row->slug;
            }
        }
    }

    $ensureProduct = function (string $key, string $name = '', int $order = 99) use (&$docsNav): void {
        if (!isset($docsNav[$key])) {
            $docsNav[$key] = [
                'name' => $name !== '' ? $name : ucfirst($key),
                'slug' => $key,
                'order' => $order,
                'sections' => []
            ];
        }
    };

    $resolveDocsPath = function (int $catId) use ($docsRootId, $allCategories): ?array {
        if ($docsRootId <= 0 || $catId <= 0 || !isset($allCategories[$catId])) return null;

        $chain = [];
        $cursor = $catId;
        $guard = 0;
        while ($cursor > 0 && isset($allCategories[$cursor]) && $guard++ < 50) {
            $node = $allCategories[$cursor];
            $chain[] = $node;
            if ((int)$node->id === $docsRootId) break;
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

    $rowsByPost = [];
    foreach ($navRows as $row) {
        $rowsByPost[(int)$row->id][] = $row;
    }

    foreach ($rowsByPost as $__postId => $__rows) {
        $__primary = $__rows[0];
        $__chosenPath = null;
        foreach ($__rows as $__row) {
            $__path = $resolveDocsPath((int)($__row->cat_id ?? 0));
            if (!$__path) continue;
            $__chosenPath = $__path;
            if ($__path['section']) break;
        }

        $assigned = false;
        if ($__chosenPath) {
            $__productNode = $__chosenPath['product'];
            $__sectionNode = $__chosenPath['section'];

            $__productKey = (string)($__productNode->slug ?: ('product-' . (int)$__productNode->id));
            $ensureProduct($__productKey, (string)$__productNode->name, (int)($__productNode->order ?? 99));

            $__sectionKey = '_root';
            $__sectionName = '';
            $__sectionOrder = 0;
            if ($__sectionNode) {
                $__sectionKey = (string)($__sectionNode->slug ?: ('section-' . (int)$__sectionNode->id));
                $__sectionName = (string)$__sectionNode->name;
                $__sectionOrder = (int)($__sectionNode->order ?? 99);
            }

            if (!isset($docsNav[$__productKey]['sections'][$__sectionKey])) {
                $docsNav[$__productKey]['sections'][$__sectionKey] = [
                    'name' => $__sectionName,
                    'order' => $__sectionOrder,
                    'posts' => []
                ];
            }

            $docsNav[$__productKey]['sections'][$__sectionKey]['posts'][] = (object)[
                'id' => $__primary->id,
                'title' => $__primary->title,
                'slug' => $__primary->slug,
                'url' => '/' . $__primary->url_prefix . '/' . $__primary->slug,
                'active' => ($__primary->id == $post->id)
            ];
            $assigned = true;
        }

        if (!$assigned) {
            $__guessed = $guessProduct($__primary);
            if ($__guessed) {
                $ensureProduct($__guessed['key'], $__guessed['name'], $__guessed['order']);
                if (!isset($docsNav[$__guessed['key']]['sections']['_root'])) {
                    $docsNav[$__guessed['key']]['sections']['_root'] = ['name' => '', 'order' => 0, 'posts' => []];
                }
                $docsNav[$__guessed['key']]['sections']['_root']['posts'][] = (object)[
                    'id' => $__primary->id,
                    'title' => $__primary->title,
                    'slug' => $__primary->slug,
                    'url' => '/' . $__primary->url_prefix . '/' . $__primary->slug,
                    'active' => ($__primary->id == $post->id)
                ];
                $assigned = true;
            }
        }

        if (!$assigned) {
            $ensureProduct('_general', 'General', 999);
            if (!isset($docsNav['_general']['sections']['_root'])) {
                $docsNav['_general']['sections']['_root'] = ['name' => '', 'order' => 0, 'posts' => []];
            }
            $docsNav['_general']['sections']['_root']['posts'][] = (object)[
                'id' => $__primary->id,
                'title' => $__primary->title,
                'slug' => $__primary->slug,
                'url' => '/' . $__primary->url_prefix . '/' . $__primary->slug,
                'active' => ($__primary->id == $post->id)
            ];
        }
    }

    // Sort products and sections by order
    uasort($docsNav, fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
    foreach ($docsNav as &$product) {
        uasort($product['sections'], fn($a, $b) => ($a['order'] ?? 0) <=> ($b['order'] ?? 0));
        foreach ($product['sections'] as &$section) {
            if (empty($section['posts']) || !is_array($section['posts'])) {
                continue;
            }
            usort($section['posts'], function ($a, $b) {
                $aTitle = mb_strtolower(trim((string)($a->title ?? '')));
                $bTitle = mb_strtolower(trim((string)($b->title ?? '')));
                $aIsLicense = str_starts_with($aTitle, 'licencia');
                $bIsLicense = str_starts_with($bTitle, 'licencia');
                if ($aIsLicense !== $bIsLicense) {
                    return $aIsLicense ? 1 : -1; // licencia siempre al final
                }
                return $aTitle <=> $bTitle;
            });
        }
        unset($section);
    }
    unset($product);

    // Detect which product the current post belongs to
    $currentProduct = null;
    $currentSection = null;
    foreach ($docsNav as $pk => $pv) {
        foreach ($pv['sections'] as $sk => $sv) {
            foreach ($sv['posts'] as $p) {
                if ($p->active) { $currentProduct = $pk; $currentSection = $sk; break 3; }
            }
        }
    }

    // Resolve sidebar context: requested product from query or current post product.
    $multiProduct = count($docsNav) > 1;
    $requestedProduct = isset($_GET['product']) ? (string)$_GET['product'] : '';
    if ($requestedProduct !== '' && !isset($docsNav[$requestedProduct])) {
        $requestedProduct = '';
    }
    $selectedProduct = $requestedProduct !== '' ? $requestedProduct : $currentProduct;
    $sidebarNav = ($multiProduct && $selectedProduct && isset($docsNav[$selectedProduct]))
        ? [$selectedProduct => $docsNav[$selectedProduct]]
        : $docsNav;

    // Build product switcher URLs (first post of each product), preserving context.
    $productSwitcherUrls = [];
    foreach ($docsNav as $pk => $pv) {
        foreach ($pv['sections'] as $sv) {
            if (!empty($sv['posts'])) {
                $productSwitcherUrls[$pk] = $sv['posts'][0]->url . '?product=' . urlencode($pk);
                break;
            }
        }
        if (!isset($productSwitcherUrls[$pk])) $productSwitcherUrls[$pk] = $__docsBase . '/?product=' . urlencode($pk);
    }

    // Breadcrumb links (all clickable)
    $docsIndexUrl = $__docsBase . '/' . (!empty($selectedProduct) ? '?product=' . urlencode($selectedProduct) : '');
    $productCrumbUrl = null;
    $sectionCrumbUrl = null;
    $currentDocUrl = null;

    if (!empty($currentProduct) && isset($docsNav[$currentProduct])) {
        $productCrumbUrl = $productSwitcherUrls[$currentProduct] ?? ($__docsBase . '/?product=' . urlencode($currentProduct));

        if (!empty($currentSection) && $currentSection !== '_root' && isset($docsNav[$currentProduct]['sections'][$currentSection])) {
            $sectionPosts = $docsNav[$currentProduct]['sections'][$currentSection]['posts'] ?? [];
            if (!empty($sectionPosts)) {
                $sectionCrumbUrl = $sectionPosts[0]->url . '?product=' . urlencode($currentProduct);
            }
        }

        foreach (($docsNav[$currentProduct]['sections'] ?? []) as $__sec) {
            foreach (($__sec['posts'] ?? []) as $__p) {
                if (!empty($__p->active)) {
                    $currentDocUrl = $__p->url . '?product=' . urlencode($currentProduct);
                    break 2;
                }
            }
        }
    }

    if ($currentDocUrl === null) {
        $currentDocUrl = '/docs/' . ($post->slug ?? '');
        if (!empty($selectedProduct)) {
            $currentDocUrl .= '?product=' . urlencode($selectedProduct);
        }
    }

    // Build breadcrumb — use first category of the post
    $currentCat = null;
    foreach ($post->categories ?? [] as $cat) {
        if ($cat->slug !== 'docs') { // Skip the root "docs" category, use the subcategory
            $currentCat = $cat;
            break;
        }
    }
    if (!$currentCat && !empty($post->categories)) {
        $currentCat = $post->categories[0] ?? null;
    }

    $processedContent = apply_filters('the_content', $__doc->content ?? '');
@endphp

<div class="docs-layout">
    <div class="container pb-5" style="padding-top:0">
        <div class="row">
            {{-- Sidebar Navigation --}}
            <aside class="col-lg-3 docs-sidebar-col">
                <nav class="docs-sidebar" id="docs-sidebar">
                    <div class="docs-sidebar-header">
                        <a href="{{ $__docsBase }}/" class="docs-sidebar-title">
                            <i class="bi bi-book"></i> {{ $__t('Documentación', 'Documentation') }}
                        </a>
                    </div>

                    <div class="docs-search">
                        <input type="text" id="docs-search-input" placeholder="{{ $__t('Buscar en docs...', 'Search docs...') }}" class="docs-search-input">
                    </div>

                    <div class="docs-nav-sections" id="docs-nav-sections">
                        @if($multiProduct)
                        <div class="docs-product-switcher" style="margin-bottom:0.75rem;">
                            <select id="docs-product-select" class="docs-search-input" style="font-weight:600;font-size:0.8rem;" onchange="var urls=@json($productSwitcherUrls); if(urls[this.value]) window.location.href=urls[this.value];">
                                @foreach($docsNav as $pk => $pv)
                                <option value="{{ $pk }}" {{ $pk === $selectedProduct ? 'selected' : '' }}>{{ $pv['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        @endif

                        @foreach($sidebarNav as $productSlug => $product)
                            @foreach($product['sections'] as $sectionSlug => $section)
                                @if($sectionSlug === '_root' || empty($section['name']))
                                    {{-- Posts directly under product (no section) --}}
                                    @foreach($section['posts'] as $navPost)
                                    <div class="docs-nav-root-link">
                                        <a href="{{ $navPost->url }}?product={{ urlencode($productSlug) }}" class="{{ $navPost->active ? 'active' : '' }}">
                                            {{ $navPost->title }}
                                        </a>
                                    </div>
                                    @endforeach
                                @else
                                <div class="docs-nav-section" data-section="{{ $sectionSlug }}">
                                    @php $__hasActive = !empty(array_filter($section['posts'], fn($p) => $p->active)); @endphp
                                    <button class="docs-nav-section-title {{ $__hasActive ? 'active' : '' }}" type="button">
                                        {{ $__secLabel((string) $section['name']) }}
                                        <svg class="docs-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                    </button>
                                    <ul class="docs-nav-links {{ $__hasActive ? 'show' : '' }}">
                                        @foreach($section['posts'] as $navPost)
                                        <li>
                                            <a href="{{ $navPost->url }}?product={{ urlencode($productSlug) }}" class="{{ $navPost->active ? 'active' : '' }}">
                                                {{ $navPost->title }}
                                            </a>
                                        </li>
                                        @endforeach
                                    </ul>
                                </div>
                                @endif
                            @endforeach
                        @endforeach
                    </div>
                </nav>
            </aside>

            {{-- Main Content --}}
            <div class="col-lg-7 docs-content-col">
                {{-- Breadcrumbs --}}
                <nav class="docs-breadcrumb" aria-label="Breadcrumb">
                    <a href="{{ $docsIndexUrl }}">Docs</a>
                    @if($currentProduct && isset($docsNav[$currentProduct]))
                    <span class="docs-breadcrumb-sep">/</span>
                    <a href="{{ $productCrumbUrl }}" class="docs-breadcrumb-product" style="font-weight:700;">{{ $docsNav[$currentProduct]['name'] }}</a>
                    @endif
                    @if($currentSection && $currentSection !== '_root' && isset($docsNav[$currentProduct]['sections'][$currentSection]) && !empty($docsNav[$currentProduct]['sections'][$currentSection]['name']))
                    <span class="docs-breadcrumb-sep">/</span>
                    @if($sectionCrumbUrl)
                    <a href="{{ $sectionCrumbUrl }}">{{ $__secLabel((string) $docsNav[$currentProduct]['sections'][$currentSection]['name']) }}</a>
                    @else
                    <span>{{ $__secLabel((string) $docsNav[$currentProduct]['sections'][$currentSection]['name']) }}</span>
                    @endif
                    @endif
                    <span class="docs-breadcrumb-sep">/</span>
                    <a href="{{ $currentDocUrl }}" class="docs-breadcrumb-current">{{ $__doc->title }}</a>
                </nav>

                {{-- Article --}}
                <article class="docs-article">
                    @if(!($post->hide_title ?? 0))
                    <h1 class="docs-title">{{ $__doc->title }}</h1>
                    @endif

                    <div class="docs-body page-body">
                        {!! $processedContent !!}
                    </div>

                    {{-- Prev/Next navigation --}}
                    @php
                        // Find prev/next within docs nav
                        $allDocsPosts = [];
                        foreach ($sidebarNav as $cat) {
                            foreach (($cat['sections'] ?? []) as $sec) {
                                foreach (($sec['posts'] ?? []) as $p) {
                                    $allDocsPosts[] = $p;
                                }
                            }
                        }
                        $currentIdx = null;
                        foreach ($allDocsPosts as $idx => $p) {
                            if ($p->active) { $currentIdx = $idx; break; }
                        }
                        $prevDoc = $currentIdx !== null && $currentIdx > 0 ? $allDocsPosts[$currentIdx - 1] : null;
                        $nextDoc = $currentIdx !== null && $currentIdx < count($allDocsPosts) - 1 ? $allDocsPosts[$currentIdx + 1] : null;
                    @endphp
                    @if($prevDoc || $nextDoc)
                    <nav class="docs-pagination">
                        @if($prevDoc)
                        <a href="{{ $prevDoc->url }}{{ !empty($selectedProduct) ? '?product=' . urlencode($selectedProduct) : '' }}" class="docs-pagination-prev">
                            <span class="docs-pagination-label">&larr; {{ $__t('Anterior', 'Previous') }}</span>
                            <span class="docs-pagination-title">{{ $prevDoc->title }}</span>
                        </a>
                        @else
                        <span></span>
                        @endif
                        @if($nextDoc)
                        <a href="{{ $nextDoc->url }}{{ !empty($selectedProduct) ? '?product=' . urlencode($selectedProduct) : '' }}" class="docs-pagination-next">
                            <span class="docs-pagination-label">{{ $__t('Siguiente', 'Next') }} &rarr;</span>
                            <span class="docs-pagination-title">{{ $nextDoc->title }}</span>
                        </a>
                        @endif
                    </nav>
                    @endif
                </article>
            </div>

            {{-- Table of Contents (right sidebar) --}}
            <aside class="col-lg-2 docs-toc-col">
                <div class="docs-toc" id="docs-toc">
                    <div class="docs-toc-title">{{ $__t('En esta página', 'On this page') }}</div>
                    <nav id="docs-toc-nav">
                        {{-- Populated by JS from H2/H3 headings --}}
                    </nav>
                </div>
            </aside>
        </div>
    </div>
</div>

@include('blog.layouts._docs-styles')
@endsection
