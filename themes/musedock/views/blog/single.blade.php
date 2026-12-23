@extends('layouts.app')

{{-- SEO --}}
@php
    $postTitle = $translation->title ?? $post->title;
    $postExcerpt = $translation->excerpt ?? $post->excerpt ?? mb_substr(strip_tags($translation->content ?? $post->content), 0, 160);
    $seoTitle = $post->seo_title ?: $postTitle;
    $seoDesc = $post->seo_description ?: $postExcerpt;
    $twTitle = $post->twitter_title ?: $seoTitle;
    $twDesc = $post->twitter_description ?: $seoDesc;
    $postImage = $post->featured_image
        ? (str_starts_with($post->featured_image, 'http') ? $post->featured_image : url($post->featured_image))
        : '';
    $twImage = $post->twitter_image
        ? (str_starts_with($post->twitter_image, 'http') ? $post->twitter_image : url($post->twitter_image))
        : $postImage;
@endphp

@section('title', tenant_id() === null ? seo_title_with_suffix($seoTitle, [site_setting('site_name', '')]) : $seoTitle . ' | ' . site_setting('site_name', ''))
@section('description', $seoDesc)
@section('keywords', $post->seo_keywords ?? '')
@section('og_title', $seoTitle)
@section('og_description', $seoDesc)
@section('og_type', 'article')
@if($postImage)
@section('og_image', $postImage)
@endif
@section('twitter_title', $twTitle)
@section('twitter_description', $twDesc)
@if($twImage)
@section('twitter_image', $twImage)
@endif
@if($post->canonical_url)
@section('canonical_url', $post->canonical_url)
@endif
@if($post->robots_directive)
@section('robots', $post->robots_directive)
@endif

{{-- SEO del sitio principal: imagen social por idioma, metadatos de artículo y datos estructurados (BlogPosting + migas) --}}
@if(tenant_id() === null)
@php
    $__abs = fn ($u) => $u ? (str_starts_with($u, 'http') ? $u : url($u)) : '';
    $__ldLang = detectLanguage();
    $__ldUrl = seo_language_canonical() ?: url(\Screenart\Musedock\Services\LanguageUrl::originalPath());
    $__ldImage = $__abs($post->seo_image) ?: $postImage;
    // El modelo entrega las fechas como DateTime o como texto, según de dónde venga el artículo
    $__ldTs = fn ($d) => $d instanceof \DateTimeInterface ? $d->getTimestamp() : ($d ? (strtotime((string) $d) ?: null) : null);
    $__ldPublished = $__ldTs($post->published_at) ? date('c', $__ldTs($post->published_at)) : null;
    $__ldModified = $__ldTs($post->updated_at ?? null) ? date('c', $__ldTs($post->updated_at)) : $__ldPublished;
    $__ldSite = site_setting('site_name', 'MuseDock');
    $__ldLogo = $__abs(site_setting('site_logo', ''));
    $__ldBlog = (blog_language_lists_enabled() && $__ldLang !== site_default_language()) ? '/' . $__ldLang . '/blog' : '/blog';
    $__ld = [
        '@context' => 'https://schema.org',
        '@graph' => [
            array_filter([
                '@type' => 'BlogPosting',
                '@id' => $__ldUrl . '#article',
                'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $__ldUrl],
                'url' => $__ldUrl,
                'headline' => mb_substr((string) $postTitle, 0, 110),
                'description' => (string) $seoDesc,
                'inLanguage' => $__ldLang,
                'image' => $__ldImage ?: null,
                'datePublished' => $__ldPublished,
                'dateModified' => $__ldModified,
                'keywords' => $post->seo_keywords ?: null,
                'author' => ['@type' => 'Organization', 'name' => $__ldSite, 'url' => url('/')],
                'publisher' => array_filter(['@type' => 'Organization', 'name' => $__ldSite, 'url' => url('/'),
                    'logo' => $__ldLogo ? ['@type' => 'ImageObject', 'url' => $__ldLogo] : null]),
            ]),
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => $__ldSite, 'item' => url('/')],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => __('blog.title'), 'item' => url($__ldBlog)],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => (string) $postTitle, 'item' => $__ldUrl],
                ],
            ],
        ],
    ];
@endphp
@if($__ldImage && $__ldImage !== $postImage)
@section('og_image', $__ldImage)
@endif
@section('head_extra')
  @if($__ldPublished)<meta property="article:published_time" content="{{ $__ldPublished }}">@endif
  @if($__ldModified)<meta property="article:modified_time" content="{{ $__ldModified }}">@endif
@endsection
@section('json_ld')
  <script type="application/ld+json">{!! json_encode($__ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
@endsection
@endif

@section('content')
@include('partials.article-table-spacing')

<div class="container py-5">
    <div class="row">
        {{-- Contenido principal --}}
        <div class="col-lg-8">
            <article class="blog-post">
                {{-- Hero --}}
                @if(!empty($post->show_hero))
                    @php
                        $heroPath = !empty($post->hero_image) ? $post->hero_image : 'themes/default/img/hero/contact_hero.jpg';
                        $heroUrl = (str_starts_with($heroPath, '/') || str_starts_with($heroPath, 'http')) ? $heroPath : asset($heroPath);
                        $heroTitle = $post->hero_title ?: ($translation->title ?? $post->title);
                    @endphp
                    <div class="slider-area mb-4">
                        <div class="single-slider slider-height2 d-flex align-items-center" data-background="{{ $heroUrl }}">
                            <div class="container">
                                <div class="row">
                                    <div class="col-xl-12">
                                        <div class="hero-cap text-center">
                                            <h1>{{ $heroTitle }}</h1>
                                            @if(!empty($post->hero_content))
                                                <div class="hero-subtitle mt-3">
                                                    {!! $post->hero_content !!}
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Título --}}
                @if(empty($post->hide_title) && empty($post->show_hero))
                    <h1 class="mb-3">{{ $translation->title ?? $post->title }}</h1>
                @endif

                {{-- Meta información --}}
                <div class="post-meta mb-4 text-muted">
                    @php
                        $dateVal = $post->published_at ?? $post->created_at;
                        $dateStr = $dateVal instanceof \DateTime ? $dateVal->format('d/m/Y') : date('d/m/Y', strtotime($dateVal));
                        $postAuthorName = null;
                        if (!empty($post->user_id)) {
                            if (($post->user_type ?? '') === 'superadmin' && !empty($post->tenant_id)) {
                                $__pdo = \Screenart\Musedock\Database::connect();
                                $__stmt = $__pdo->prepare("SELECT name FROM admins WHERE tenant_id = ? AND is_root_admin = 1 LIMIT 1");
                                $__stmt->execute([$post->tenant_id]);
                                $__ra = $__stmt->fetch(\PDO::FETCH_OBJ);
                                $postAuthorName = $__ra ? $__ra->name : null;
                            }
                            if (!$postAuthorName) {
                                $__author = match($post->user_type ?? 'admin') {
                                    'superadmin' => \Screenart\Musedock\Models\SuperAdmin::find($post->user_id),
                                    'admin' => \Screenart\Musedock\Models\Admin::find($post->user_id),
                                    'user' => \Screenart\Musedock\Models\User::find($post->user_id),
                                    default => null,
                                };
                                $postAuthorName = $__author ? $__author->name : null;
                            }
                        }
                        $postAuthorUrl = null;
                        if ($postAuthorName && ($post->user_type ?? '') === 'admin') {
                            $__pdo = $__pdo ?? \Screenart\Musedock\Database::connect();
                            $__aStmt = $__pdo->prepare("SELECT author_slug, author_page_enabled FROM admins WHERE id = ? LIMIT 1");
                            $__aStmt->execute([$post->user_id]);
                            $__aData = $__aStmt->fetch(\PDO::FETCH_OBJ);
                            if ($__aData && $__aData->author_page_enabled && $__aData->author_slug) {
                                $postAuthorUrl = blog_url($__aData->author_slug, 'author');
                            }
                        }
                    @endphp
                    <span><i class="fa fa-calendar"></i> {{ $dateStr }}</span>
                    @if($postAuthorName)
                        <span class="ms-3"><i class="far fa-user"></i> @if($postAuthorUrl)<a href="{{ $postAuthorUrl }}" class="text-muted">{{ $postAuthorName }}</a>@else{{ $postAuthorName }}@endif</span>
                    @endif
                    @if(!empty($post->show_views) && $post->view_count > 0 && site_setting('blog_show_views', '1') === '1')
                        <span class="ms-3"><i class="fa fa-eye"></i> {{ $post->view_count }} {{ __('blog.views') }}</span>
                    @endif
                </div>

                {{-- Imagen destacada --}}
                @if($post->featured_image && !$post->hide_featured_image)
                    @php
                        $imageUrl = (str_starts_with($post->featured_image, '/') || str_starts_with($post->featured_image, 'http'))
                            ? $post->featured_image
                            : asset($post->featured_image);
                    @endphp
                    <img src="{{ $imageUrl }}" alt="{{ $post->title }}" class="img-fluid rounded mb-4" loading="lazy" style="width: 100%; max-height: 500px; object-fit: cover;">
                @endif

                {{-- Contenido --}}
                <div class="post-content">
                    {!! $translation->content ?? $post->content !!}
                </div>
                <style>
                /* Enlaces del texto: azul suave para que se vean como enlaces (antes heredaban el negro del texto) */
                .post-content a:not(.btn) { color: #2b6cb0; text-decoration: underline; text-decoration-color: rgba(43,108,176,.35); text-underline-offset: 3px; transition: color .15s, text-decoration-color .15s; }
                .post-content a:not(.btn):hover, .post-content a:not(.btn):focus { color: #1e4e8c; text-decoration-color: currentColor; }
                .post-content a:not(.btn) strong, .post-content strong a:not(.btn) { color: inherit; }
                </style>

                {{-- Categorías y etiquetas --}}
                @if(!empty($post->categories) || !empty($post->tags))
                <div class="mt-5 pt-4 border-top">
                    @if(!empty($post->categories))
                    <div class="mb-2">
                        <span class="tx-section-label">{{ __('blog.categories') }}</span>
                        @foreach($post->categories as $__cat)
                        @php
                            $__cc = !empty($__cat->color) ? trim($__cat->color) : null;
                            if ($__cc) {
                                $__ch = ltrim($__cc, '#');
                                if (strlen($__ch) === 3) { $__ch = $__ch[0].$__ch[0].$__ch[1].$__ch[1].$__ch[2].$__ch[2]; }
                                $__cr = hexdec(substr($__ch,0,2)); $__cg = hexdec(substr($__ch,2,2)); $__cb = hexdec(substr($__ch,4,2));
                                $__cs = "background:rgba({$__cr},{$__cg},{$__cb},0.12);color:{$__cc};border-color:rgba({$__cr},{$__cg},{$__cb},0.35);";
                            } else {
                                $__cs = 'background:#fff8e6;color:#c47a00;border-color:rgba(240,208,128,0.8);';
                            }
                        @endphp
                        <a href="{{ blog_url($__cat->slug, 'category') }}" class="tx-chip tx-chip-cat" style="{{ $__cs }}">{{ $__cat->name }}</a>
                        @endforeach
                    </div>
                    @endif
                    @if(!empty($post->tags))
                    <div>
                        <span class="tx-section-label">{{ __('blog.tags') }}</span>
                        @foreach($post->tags as $__tag)
                        @php
                            $__tc = !empty($__tag->color) ? trim($__tag->color) : null;
                            if ($__tc) {
                                $__th = ltrim($__tc, '#');
                                if (strlen($__th) === 3) { $__th = $__th[0].$__th[0].$__th[1].$__th[1].$__th[2].$__th[2]; }
                                $__tr = hexdec(substr($__th,0,2)); $__tg = hexdec(substr($__th,2,2)); $__tb = hexdec(substr($__th,4,2));
                                $__ts = "background:rgba({$__tr},{$__tg},{$__tb},0.10);color:{$__tc};border-color:rgba({$__tr},{$__tg},{$__tb},0.32);";
                            } else {
                                $__ts = 'background:#eaf0fb;color:#1a4fa0;border-color:rgba(154,184,232,0.8);';
                            }
                        @endphp
                        <a href="{{ blog_url($__tag->slug, 'tag') }}" class="tx-chip tx-chip-tag" style="{{ $__ts }}">{{ $__tag->name }}</a>
                        @endforeach
                    </div>
                    @endif
                    <style>
                    .tx-section-label {
                        display: inline-block;
                        font-size: 10px;
                        font-weight: 600;
                        text-transform: uppercase;
                        letter-spacing: 0.1em;
                        color: #9ca3af;
                        margin-right: 6px;
                        vertical-align: middle;
                    }
                    .tx-chip {
                        display: inline-block;
                        padding: 2px 8px;
                        font-family: 'JetBrains Mono', 'Fira Mono', 'Courier New', monospace;
                        font-size: 10.5px;
                        font-weight: 500;
                        letter-spacing: 0.07em;
                        text-transform: uppercase;
                        border-radius: 3px;
                        border: 1px solid;
                        text-decoration: none;
                        white-space: nowrap;
                        transition: filter 0.15s ease, opacity 0.15s ease;
                        line-height: 1.7;
                    }
                    .tx-chip:hover { filter: brightness(0.88); opacity: 0.9; text-decoration: none; }
                    .tx-chip:visited { color: inherit; }
                    @media (max-width: 575px) {
                        .tx-chip { font-size: 9.5px; padding: 2px 6px; }
                    }
                    </style>
                </div>
                @endif

                {{-- Navegación prev/next --}}
                @if(!empty($prevPost) || !empty($nextPost))
                <nav class="blog-post-nav mt-5 pt-4 border-top">
                    <div class="row">
                        @if(!empty($prevPost))
                        <div class="col-md-6 mb-3 mb-md-0">
                            <a href="{{ $prevPost->public_url ?? blog_url($prevPost->slug) }}" class="text-decoration-none">
                                <div class="d-flex align-items-center">
                                    <i class="fas fa-arrow-left me-2"></i>
                                    <div>
                                        <small class="text-muted d-block">{{ __('blog.previous_post') }}</small>
                                        <strong>{{ $prevPost->title }}</strong>
                                    </div>
                                </div>
                            </a>
                        </div>
                        @endif

                        @if(!empty($nextPost))
                        <div class="col-md-6 text-md-end">
                            <a href="{{ $nextPost->public_url ?? blog_url($nextPost->slug) }}" class="text-decoration-none">
                                <div class="d-flex align-items-center justify-content-md-end">
                                    <div>
                                        <small class="text-muted d-block">{{ __('blog.next_post') }}</small>
                                        <strong>{{ $nextPost->title }}</strong>
                                    </div>
                                    <i class="fas fa-arrow-right ms-2"></i>
                                </div>
                            </a>
                        </div>
                        @endif
                    </div>
                </nav>
                @endif
            </article>
        </div>

        {{-- Sidebar --}}
        <div class="col-lg-4">
            @include('blog.layouts._blog-sidebar-extras', ['post' => $post])
            @include('partials.sidebar')
        </div>
    </div>
</div>

@endsection
