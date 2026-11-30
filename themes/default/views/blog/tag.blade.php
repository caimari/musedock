@extends('layouts.app')

{{-- SEO --}}
@section('title')
    {{ $tag->name . ' | ' . blog_section_title() . ' | ' . site_setting('site_name', '') }}
@endsection

@section('description')
    {{ $tag->description ?? site_setting('site_description', '') }}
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
            'breadcrumbTitle'=>$tag->name,
            'breadcrumbSectionLabel'=>__('blog.tags'),
            'breadcrumbSectionUrl'=>blog_url('', 'tag'),
            'breadcrumbParents'=>blog_prefix() !== '' ? [['url'=>blog_url(), 'label'=>blog_section_title()]] : []
        ];
@endphp
<div class="container md-editorial-section md-taxonomy-section pt-3 pb-5">
@include('partials.editorial-breadcrumb-slot', ['breadcrumbSlot'=>'top','breadcrumbData'=>$editorialBreadcrumb])
    {{-- Cabecera de etiqueta --}}
    <div class="tag-header mb-4 border-bottom {{ $tag->description ? 'pb-3' : 'md-header-empty' }}">

        @if($tag->description)
        <p class="text-muted mb-0">{{ $tag->description }}</p>
        @endif
    </div>

    @include($blogLayoutPartial, [
        'posts' => $posts ?? [],
        'pagination' => $pagination ?? [],
        'categories' => $categories ?? [],
        'is_home' => false,
        'hide_hero' => true,
        'editorialBreadcrumb' => $editorialBreadcrumb,
    ])
</div>
@endsection
