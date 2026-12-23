@extends('layouts.app')

{{-- SEO --}}
@section('title')
    {{ $category->name . ' | ' . ((int) tenant_id() === 43 && detectLanguage() === 'en' ? 'Articles' : blog_section_title()) . ' | ' . site_setting('site_name', '') }}
@endsection

@section('description')
    {{ $category->description ?? site_setting('site_description', '') }}
@endsection

{{-- Un archivo sin artículos no se indexa (thin content) --}}
@section('robots', ((int) ($pagination['total_posts'] ?? 1)) === 0 ? 'noindex, follow' : '')

@section('content')
@php
    $blogLayout = themeOption('blog.blog_layout', 'grid');
    $allowedLayouts = ['grid', 'list', 'magazine', 'minimal', 'newspaper', 'fashion', 'mosaic', 'technical', 'urban', 'forum', 'atelier', 'score', 'notebook','frame','production','dispatch','cinematheque','journal'];
    if (!in_array($blogLayout, $allowedLayouts)) {
        $blogLayout = 'grid';
    }
    $blogLayoutPartial = 'blog.layouts.blog-' . $blogLayout;
    $themeSlug = get_active_theme_slug();
    $tenantId = tenant_id();
    $showCategoryHeading = in_array((int) $tenantId, [28, 43], true);
    $themeBase = APP_ROOT . "/themes/{$themeSlug}";
    if ($tenantId && is_dir(APP_ROOT . "/themes/tenant_{$tenantId}/{$themeSlug}/views")) {
        $themeBase = APP_ROOT . "/themes/tenant_{$tenantId}/{$themeSlug}";
    }
    $blogLayoutPath = $themeBase . '/views/blog/layouts/blog-' . $blogLayout . '.blade.php';
    if (!file_exists($blogLayoutPath)) {
        $defaultPath = APP_ROOT . '/themes/default/views/blog/layouts/blog-' . $blogLayout . '.blade.php';
        if (!file_exists($defaultPath)) {
            $blogLayoutPartial = 'blog.layouts.blog-grid';
        }
    }
@endphp

@php
$editorialBreadcrumb=[
            'breadcrumbEnglish'=>detectLanguage()==='en',
            'breadcrumbTitle'=>$category->name,
            'breadcrumbSectionLabel'=>__('blog.categories'),
            'breadcrumbSectionUrl'=>blog_url('', 'category'),
            'breadcrumbParents'=>blog_prefix() !== '' ? [['url'=>blog_url(), 'label'=>blog_section_title()]] : []
        ];
@endphp
<div class="container md-editorial-section md-category-section pt-3 pb-5">
@include('partials.editorial-breadcrumb-slot', ['breadcrumbSlot'=>'top','breadcrumbData'=>$editorialBreadcrumb])
    {{-- Cabecera de categoria --}}
    <div class="category-header mb-4 border-bottom {{ ($category->description || $showCategoryHeading) ? 'pb-3' : 'md-header-empty' }}">

        @if($showCategoryHeading)
        <h1 class="h2 mb-3">{{ $category->name }}</h1>
        @endif

        @if($category->description)
        <p class="text-muted mb-0">{{ $category->description }}</p>
        @endif
    </div>

    @php
        $categoryGuides = [];
        if ((int) $tenantId === 28 && (int) $category->id === 129
            && detectLanguage() === 'es' && (int) ($pagination['current_page'] ?? 1) === 1) {
            try {
                $guideQuery = \Screenart\Musedock\Database::connect()->prepare(
                    "SELECT p.title, p.slug FROM blog_posts p
                     INNER JOIN blog_post_categories pc ON pc.post_id = p.id
                     WHERE p.tenant_id = ? AND pc.category_id = ? AND p.featured = 1
                       AND p.status = 'published' AND p.deleted_at IS NULL
                       AND (p.visibility = 'public' OR p.visibility IS NULL)
                       AND p.published_at <= CURRENT_TIMESTAMP
                     ORDER BY p.updated_at DESC, p.id DESC LIMIT 4"
                );
                $guideQuery->execute([$tenantId, $category->id]);
                $categoryGuides = $guideQuery->fetchAll(\PDO::FETCH_OBJ);
            } catch (\Throwable $e) {
                $categoryGuides = [];
            }
        }
    @endphp
    @if($categoryGuides)
    <nav class="md-category-guides" aria-label="Guías de programación para empezar">
        <p class="md-category-guides__label">Guías para empezar</p>
        <ul class="md-category-guides__list">
            @foreach($categoryGuides as $guide)
            <li><a href="{{ blog_url($guide->slug) }}"><span class="md-category-guides__num">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span><span class="md-category-guides__title">{{ $guide->title }}</span><span class="md-category-guides__arrow" aria-hidden="true">→</span></a></li>
            @endforeach
        </ul>
    </nav>
    <style>
    .md-category-guides{margin:0 0 28px;padding:18px 20px;background:#f7f8fa;border:1px solid #e6e8ec;border-left:4px solid var(--header-link-hover-color,#4f46e5);border-radius:10px;}
    .md-category-guides .md-category-guides__label{margin:0 0 10px;font-size:.75rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#5b6472!important;}
    .md-category-guides .md-category-guides__list{list-style:none;margin:0;padding:0;display:grid;gap:2px;}
    .md-category-guides .md-category-guides__list li{margin:0;padding:0;}
    .md-category-guides .md-category-guides__list a,.md-category-guides .md-category-guides__list a:visited{display:flex;align-items:center;gap:12px;padding:10px 8px;border-radius:8px;color:#1f2937!important;background:transparent!important;font-weight:600;font-size:1rem;line-height:1.4;text-decoration:none!important;}
    .md-category-guides .md-category-guides__list a:hover,.md-category-guides .md-category-guides__list a:focus-visible{background:#fff!important;color:var(--header-link-hover-color,#4f46e5)!important;}
    .md-category-guides .md-category-guides__num{flex:0 0 auto;font-size:.8rem;font-weight:700;color:var(--header-link-hover-color,#4f46e5)!important;opacity:.85;}
    .md-category-guides .md-category-guides__title{flex:1 1 auto;min-width:0;}
    .md-category-guides .md-category-guides__arrow{flex:0 0 auto;color:#9aa3af!important;transition:transform .15s;}
    .md-category-guides .md-category-guides__list a:hover .md-category-guides__arrow{transform:translateX(3px);color:inherit!important;}
    </style>
    @endif

    @include($blogLayoutPartial, [
        'posts' => $posts ?? [],
        'pagination' => $pagination ?? [],
        'categories' => $categories ?? [],
        'is_home' => false,
        'hide_hero' => true,
        'urbanBriefArchive' => ($category->slug ?? '') === 'brief',
        'editorialBreadcrumb' => $editorialBreadcrumb,
    ])
</div>
@endsection
