@extends('layouts.app')

{{-- SEO --}}
@php
    $seoTitle = $post->seo_title ?: $post->title;
    $seoDesc = $post->seo_description ?: ($post->excerpt ?? mb_substr(strip_tags($post->content), 0, 160));
    $twTitle = $post->twitter_title ?: $seoTitle;
    $twDesc = $post->twitter_description ?: $seoDesc;
    $postImage = $post->featured_image
        ? (str_starts_with($post->featured_image, 'http') ? $post->featured_image : url($post->featured_image))
        : '';
    $twImage = $post->twitter_image
        ? (str_starts_with($post->twitter_image, 'http') ? $post->twitter_image : url($post->twitter_image))
        : $postImage;
@endphp

@section('title', $seoTitle . ' | ' . site_setting('site_name', ''))
@section('description', $seoDesc)
@section('keywords', $post->seo_keywords ?? '')
@section('og_title', $seoTitle)
@section('og_description', $seoDesc)
@section('og_type', 'article')
@php \Screenart\Musedock\View::startSection('og_type', 'article'); @endphp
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

{{-- JSON-LD Article + BreadcrumbList generated in BlogController via View::addGlobalData --}}

@section('content')
@include('partials.article-table-spacing')

@php
    $showHero = !empty($post->show_hero);
@endphp

{{-- Hero (a lo ancho, pegado al header) --}}
@if($showHero)
    @php
        // Seleccionar imagen hero con rotación automática si no hay imagen personalizada
        $defaultHeroImages = [
            'themes/default/img/hero/contact_hero.jpg',
            'themes/default/img/hero/about_hero.jpg',
            'themes/default/img/hero/services_hero.jpg',
            'themes/default/img/hero/gallery_hero.jpg',
            'themes/default/img/hero/Industries_hero.jpg',
            'themes/default/img/hero/h1_hero.jpg',
        ];

        $hasCustomImage = !empty($post->hero_image) &&
                          !in_array($post->hero_image, $defaultHeroImages) &&
                          !str_ends_with($post->hero_image, '/contact_hero.jpg') &&
                          !str_ends_with($post->hero_image, '/about_hero.jpg') &&
                          !str_ends_with($post->hero_image, '/services_hero.jpg') &&
                          !str_ends_with($post->hero_image, '/gallery_hero.jpg') &&
                          !str_ends_with($post->hero_image, '/Industries_hero.jpg') &&
                          !str_ends_with($post->hero_image, '/h1_hero.jpg');

        if ($hasCustomImage) {
            $heroPath = $post->hero_image;
        } else {
            // Seleccionar imagen aleatoria en cada carga de página
            $heroPath = $defaultHeroImages[array_rand($defaultHeroImages)];
        }

        $heroUrl = (str_starts_with($heroPath, '/') || str_starts_with($heroPath, 'http')) ? $heroPath : asset($heroPath);
        $heroTitle = $post->hero_title ?: $post->title;
    @endphp
    <div class="slider-area">
        <div class="single-slider slider-height2 d-flex align-items-center" data-background="{{ $heroUrl }}">
            <div class="container">
                <div class="row">
                    <div class="col-xl-12">
                        <div class="hero-cap text-center">
                            <h2>{{ $heroTitle }}</h2>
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

@php
    $containerPaddingClass = $showHero ? 'pt-0 pb-5' : 'pb-5';
    // Determine post template
    $postTemplate = $post->template ?: 'template-sidebar-right';
    // Normalize old values: 'single', null, empty → sidebar-right (retrocompatibility)
    if (in_array($postTemplate, ['single', ''])) {
        $postTemplate = 'template-sidebar-right';
    }
    // Sidebar page structure → force full width (the sidebar nav IS the sidebar)
    $__pageStructure = themeOption('structure.page_structure', 'classic');
    $__isSidebarStructure = ($__pageStructure === 'sidebar' || themeOption('header.header_layout', '') === 'sidebar');
    if ($__isSidebarStructure) {
        $postTemplate = 'page';
    }
    $hasSidebar = !in_array($postTemplate, ['page', 'full-width']);
    $sidebarLeft = ($postTemplate === 'template-sidebar-left');
    $contentCol = $hasSidebar ? 'col-lg-8' : 'col-lg-12';
@endphp

<div class="container {{ $containerPaddingClass }}" style="padding-top:0">
    <div class="row">
        {{-- Sidebar left --}}
        @if($hasSidebar && $sidebarLeft)
        <div class="col-lg-4" style="padding-top:26px">
            @include('blog.layouts._blog-sidebar-extras', ['post' => $post])
            @include('partials.sidebar')
        </div>
        @endif

        {{-- Contenido principal --}}
        @php $__hideTitle = ($post->hide_title ?? 0) == 1; @endphp
        <div class="{{ $contentCol }}" style="margin-top:{{ $__hideTitle ? '20px' : '-12px' }}">
            <article class="blog-post-single page-content-wrapper">

                {{-- Título - Ocultar solo si hide_title está activado --}}
                @if(!$post->hide_title || $post->hide_title != 1)
                    <h1 class="mb-4">{{ $post->title }}</h1>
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
                        if ($postAuthorName && blog_author_admin_id($post) !== null) {
                            $__pdo = $__pdo ?? \Screenart\Musedock\Database::connect();
                            $__aStmt = $__pdo->prepare("SELECT author_slug, author_page_enabled FROM admins WHERE id = ? LIMIT 1");
                            $__aStmt->execute([blog_author_admin_id($post)]);
                            $__aData = $__aStmt->fetch(\PDO::FETCH_OBJ);
                            if ($__aData && $__aData->author_page_enabled && $__aData->author_slug) {
                                $postAuthorUrl = blog_url($__aData->author_slug, 'author');
                            }
                        }
                    @endphp
                    <span><i class="far fa-calendar"></i> {{ $dateStr }}</span>
                    @if($postAuthorName)
                        <span class="ms-3"><i class="far fa-user"></i> @if($postAuthorUrl)<a href="{{ $postAuthorUrl }}" class="text-muted" style="color:inherit !important;text-decoration:none">{{ $postAuthorName }}</a>@else{{ $postAuthorName }}@endif</span>
                    @endif
                    @if(!empty($post->show_views) && $post->view_count > 0 && site_setting('blog_show_views', '1') === '1')
                        <span class="ms-3"><i class="far fa-eye"></i> {{ $post->view_count }} {{ __('blog.views') }}</span>
                    @endif
                </div>

                {{-- Imagen destacada (no se repite si la misma foto ya está en el contenido; sigue valiendo para listados y redes) --}}
                @php
                    $__featDup = false;
                    if ($post->featured_image && str_contains($post->featured_image, '/media/p/')) {
                        $__featStem = preg_replace('#-[A-Za-z0-9]{16}/(jpg|jpeg|png|webp|gif)$#i', '', $post->featured_image);
                        $__bodyImgs = preg_replace('#<div class="cross-publish-source".*?</a></div>#s', '', (string) $post->content);
                        $__featDup = $__featStem !== $post->featured_image
                            && preg_match('#' . preg_quote($__featStem, '#') . '-[A-Za-z0-9]{16}/#', $__bodyImgs) === 1;
                    }
                @endphp
                @if($post->featured_image && !$post->hide_featured_image && !$__featDup)
                    @php
                        $imageUrl = (str_starts_with($post->featured_image, '/') || str_starts_with($post->featured_image, 'http'))
                            ? $post->featured_image
                            : asset($post->featured_image);
                        $__priorityCover = in_array((int) $post->tenant_id, [28, 29, 43], true);
                    @endphp
                    <img src="{{ $imageUrl }}" alt="{{ $post->title }}" class="img-fluid rounded mb-4" loading="{{ $__priorityCover ? 'eager' : 'lazy' }}" @if($__priorityCover)fetchpriority="high"@endif style="width: 100%; max-height: 500px; object-fit: cover;">
                @endif

                {{-- Este artículo existe en varios idiomas: avisarlo aquí, aparte del selector general --}}
                @php
                    $__pl = [];
                    try { $__pl = \Screenart\Musedock\Services\LanguageUrl::postPaths($post); } catch (\Throwable $e) {}
                    $__cur = function_exists('detectLanguage') ? detectLanguage() : 'es';
                    $__names = ['es' => 'Español', 'en' => 'English', 'ca' => 'Català', 'fr' => 'Français', 'it' => 'Italiano', 'pt' => 'Português', 'de' => 'Deutsch', 'el' => 'Ελληνικά'];
                    $__lead = ['es' => 'Este artículo también está en', 'en' => 'This article is also available in', 'ca' => 'Aquest article també és en', 'fr' => 'Cet article existe aussi en', 'it' => 'Questo articolo è disponibile anche in', 'pt' => 'Este artigo também está em', 'de' => 'Dieser Artikel ist auch auf', 'el' => 'Αυτό το άρθρο διατίθεται επίσης στα'];
                @endphp
                @if(count($__pl) > 1)
                <div class="post-language-versions" style="display:flex;flex-wrap:wrap;align-items:center;gap:.5rem;margin:0 0 1.5rem;font-size:.9rem">
                    <span style="opacity:.75">{{ $__lead[$__cur] ?? $__lead['en'] }}{{ $__cur === 'fr' ? ' :' : ':' }}</span>
                    @foreach($__pl as $__code => $__path)
                        @if($__code !== $__cur)
                        {{-- Versión con prefijo (/es/…): enlace directo, sin redirección. Idioma por defecto: ?lang= para guardar la elección; nofollow --}}
                        @php $__toDefault = $__code === site_default_language(); @endphp
                        <a href="{{ $__path }}{{ $__toDefault ? '?lang=' . $__code : '' }}" hreflang="{{ $__code }}" lang="{{ $__code }}"{!! $__toDefault ? ' rel="nofollow"' : (preg_match('/^[a-z]{2}$/', $__code) ? ' onclick="document.cookie=\'lang=' . $__code . ';path=/;max-age=31536000;SameSite=Lax' . (!empty($_SERVER['HTTPS']) ? ';Secure' : '') . '\'"' : '') !!} style="display:inline-block;padding:.3rem .85rem;border:1px solid rgba(127,127,127,.35);border-radius:999px;text-decoration:none;color:inherit;font-weight:600">{{ $__names[$__code] ?? strtoupper($__code) }}</a>
                        @endif
                    @endforeach
                </div>
                @endif

                {{-- Contenido --}}
                @include('collections.navigation', ['post' => $post])
                <div class="post-content page-body">
                    {!! \Screenart\Musedock\Helpers\AdHelper::injectInArticle($post->content, tenant_id(), (int) $post->id) !!}
                </div>

                {{-- Categorías y etiquetas: van con el artículo, antes de los comentarios --}}
                @include('blog.layouts._post-taxonomy')

                {{-- Newsletter común al final del artículo (ajuste newsletter_band) --}}
                @include('partials._newsletter-band', ['nbPlace' => 'article'])

                {{-- Comentarios --}}
                @if($post->allow_comments)
                <div id="comments" class="mt-5 pt-4 border-top">
                    <style>
                    #comments .md-comments-heading { display: flex; align-items: center; gap: 9px; font-size: 1.125rem !important; font-weight: 600; line-height: 1.5; margin: 0 0 18px; letter-spacing: normal; text-transform: none; }
                    #comments .md-comments-count { display: inline-flex; align-items: center; justify-content: center; min-width: 25px; height: 25px; padding: 0 7px; border-radius: 20px; background: #f1f3f5; color: #596273; font-size: .75rem; font-weight: 500; line-height: 1; }
                    #comments .md-comments-empty { font-size: .875rem; margin-bottom: 20px; }
                    #comments .md-comments-form-heading { font-size: 1rem !important; font-weight: 500; line-height: 1.5; }
                    </style>
                    <h3 class="md-comments-heading">{{ __('blog.comments') }} <span class="md-comments-count">{{ (int)($commentsCount ?? 0) }}</span></h3>

                    {{-- flash() y no session(): el controlador guarda el aviso con flash() y antes no se veía nunca --}}
                    @php $cmOk = flash('success'); $cmErr = flash('error'); @endphp
                    @if ($cmOk)
                        <div class="alert alert-success" role="status">{{ $cmOk }}</div>
                    @endif
                    @if ($cmErr)
                        <div class="alert alert-danger" role="alert">{{ $cmErr }}</div>
                    @endif

                    @if(!empty($comments) && count($comments) > 0)
                        <div class="d-flex flex-column gap-3 mb-4">
                            @foreach($comments as $comment)
                                @php
                                    $commentDate = $comment->created_at ?? null;
                                    $commentDateStr = $commentDate ? date('d/m/Y H:i', strtotime((string)$commentDate)) : '';
                                @endphp
                                <article class="p-3 border rounded bg-light">
                                    <div class="d-flex justify-content-between align-items-center mb-2">
                                        <strong>{{ e($comment->author_name ?? 'Anónimo') }}</strong>
                                        <small class="text-muted">{{ $commentDateStr }}</small>
                                    </div>
                                    <div style="white-space: pre-wrap;">{!! nl2br(e($comment->content ?? '')) !!}</div>
                                </article>
                            @endforeach
                        </div>
                    @else
                        <p class="text-muted md-comments-empty">{{ __('blog.no_comments') }}</p>
                    @endif

                    <div class="mt-4">
                        <h4 class="md-comments-form-heading mb-3">{{ __('blog.leave_comment') }}</h4>
                        @php
                            $commentAccent = (string) themeOption('blog.comment_button_bg', '#f1f3f5');
                            if (!preg_match('/^#[0-9a-f]{6}$/i', $commentAccent)) $commentAccent = '#f1f3f5';
                            $commentRgb = sscanf($commentAccent, '#%02x%02x%02x');
                            $commentLuminance = 0;
                            foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
                                $channel = $commentRgb[$i] / 255;
                                $commentLuminance += $weight * ($channel <= 0.04045 ? $channel / 12.92 : pow(($channel + 0.055) / 1.055, 2.4));
                            }
                            $commentInk = $commentLuminance > 0.179 ? '#111111' : '#ffffff';
                            $commentText = (string) themeOption('blog.comment_button_text', '');
                            // Respect an explicit tenant text color; otherwise use automatic contrast.
                            if (preg_match('/^#[0-9a-f]{6}$/i', $commentText)) $commentInk = $commentText;
                        @endphp
                        <style>
                        .md-comment-form { --comment-accent: {{ $commentAccent }}; --comment-ink: {{ $commentInk }}; }
                        .md-comment-form .form-label { font-size: .875rem; margin-bottom: 6px; }
                        .md-comment-form .form-control { min-height: 42px; padding: 9px 12px; font-size: .9375rem; border-radius: 8px; }
                        .md-comment-form textarea.form-control { min-height: 120px; height: 120px; resize: vertical; }
                        .md-comment-form .form-control:focus { border-color: var(--comment-accent); box-shadow: 0 0 0 2px color-mix(in srgb, var(--comment-accent) 20%, transparent); }
                        .md-comment-website summary { cursor: pointer; font-size: .875rem; width: fit-content; }
                        .md-comment-form .form-check-label { font-size: .875rem; line-height: 1.5; }
                        .md-comment-form small { font-size: .8125rem; }
                        .md-comment-form .md-comment-submit { appearance: none; display: inline-flex; align-items: center; justify-content: center; min-height: 42px; padding: 10px 20px; border: 1px solid color-mix(in srgb, var(--comment-accent) 65%, #64748b); border-radius: 6px; background: var(--comment-accent); color: var(--comment-ink); font: inherit; font-size: .875rem; font-weight: 500; line-height: 1.4; text-transform: none; letter-spacing: normal; cursor: pointer; transition: box-shadow .15s ease; }
                        .md-comment-form .md-comment-submit:hover { background: var(--comment-accent); color: var(--comment-ink); box-shadow: inset 0 0 0 100px rgba(0,0,0,.04); }
                        .md-comment-form .md-comment-submit::before, .md-comment-form .md-comment-submit::after { content: none !important; display: none !important; }
                        .md-comment-form .md-comment-submit:focus-visible { outline: 2px solid var(--comment-accent); outline-offset: 3px; }
                        @media(max-width: 575px) { .md-comment-form .md-comment-submit { width: 100%; } }
                        @media(prefers-reduced-motion: reduce) { .md-comment-form .md-comment-submit { transition: none; } }
                        </style>
                        <form method="POST" action="/blog/comments" class="row g-3 md-comment-form">
                            @csrf
                            <input type="hidden" name="post_id" value="{{ (int)$post->id }}">
                            <div style="position:absolute;left:-9999px;" aria-hidden="true">
                                <input type="text" name="_comment_hp" tabindex="-1" autocomplete="off">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">{{ __('blog.comment_name') }}</label>
                                <input type="text" name="author_name" class="form-control" maxlength="120" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">{{ __('blog.comment_email') }}</label>
                                <input type="email" name="author_email" class="form-control" maxlength="190" required>
                            </div>
                            <div class="col-12">
                                <details class="md-comment-website">
                                    <summary>{{ __('blog.comment_website_optional') }}</summary>
                                    <input type="url" name="author_url" aria-label="{{ __('blog.comment_website_optional') }}" class="form-control mt-2" maxlength="500" placeholder="https://">
                                </details>
                            </div>
                            <div class="col-12">
                                <label class="form-label">{{ __('blog.your_comment') }}</label>
                                <textarea name="content" rows="4" class="form-control" maxlength="3000" required></textarea>
                            </div>
                            @if(!empty($commentsCaptchaRequired))
                            <div class="col-12">
                                <label class="form-label">{{ __('blog.captcha') }}</label>
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <img src="/blog/comments/captcha?t={{ time() }}" alt="{{ __('blog.captcha') }}" class="border rounded" style="height: 60px;" id="blogCommentCaptchaImage">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" id="blogCommentCaptchaRefresh">{{ __('blog.captcha_refresh') }}</button>
                                </div>
                                <input type="text" name="comment_captcha" class="form-control mt-2" maxlength="10" required autocomplete="off">
                                <small class="text-muted">{{ __('blog.captcha_help') }}</small>
                            </div>
                            @endif
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" value="1" id="comment_legal_accept" name="comment_legal_accept" required>
                                    <label class="form-check-label" for="comment_legal_accept">
                                        {!! __('blog.comment_legal_consent', [
                                            'privacy_url' => e($commentsPrivacyUrl ?? page_url('privacy')),
                                            'terms_url' => e($commentsTermsUrl ?? page_url('terms-and-conditions')),
                                        ]) !!}
                                    </label>
                                </div>
                                <small class="text-muted d-block mt-1">{{ __('blog.comment_email_privacy_notice') }}</small>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="md-comment-submit">{{ __('blog.post_comment') }}</button>
                            </div>
                        </form>
                    </div>
                </div>
                @endif

                {{-- Navegación prev/next --}}
                @if(!empty($prevPost) || !empty($nextPost))
                @php
                    $isBriefNav = ($post->post_type ?? 'post') === 'brief';
                    $navLabel = $isBriefNav ? 'brief' : '';
                @endphp
                <nav class="post-nav mt-5">
                    <div class="post-nav-inner">
                        @if(!empty($prevPost))
                        <a href="{{ $prevPost->public_url ?? blog_url($prevPost->slug) }}" class="post-nav-link post-nav-prev">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
                            <div class="post-nav-text">
                                <span class="post-nav-label">{{ __('blog.previous_post') }}</span>
                                <span class="post-nav-title">{{ $prevPost->title }}</span>
                            </div>
                        </a>
                        @else
                        <span class="post-nav-link post-nav-placeholder"></span>
                        @endif

                        @if(!empty($nextPost))
                        <a href="{{ $nextPost->public_url ?? blog_url($nextPost->slug) }}" class="post-nav-link post-nav-next">
                            <div class="post-nav-text">
                                <span class="post-nav-label">{{ __('blog.next_post') }}</span>
                                <span class="post-nav-title">{{ $nextPost->title }}</span>
                            </div>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                        </a>
                        @else
                        <span class="post-nav-link post-nav-placeholder"></span>
                        @endif
                    </div>
                </nav>
                <style>
                .post-nav { border-top: 1px solid #eee; padding-top: 1.5rem; }
                .post-nav-inner { display: flex; justify-content: space-between; gap: 1rem; }
                .post-nav-link { display: flex; align-items: center; gap: 12px; text-decoration: none; color: #333; padding: 12px 16px; border-radius: 8px; transition: all 0.2s; flex: 1; min-width: 0; }
                .post-nav-link:hover { background: #f8f8f8; color: #333; }
                .post-nav-link:hover svg { color: var(--header-link-hover-color, #111827); }
                .post-nav-link svg { flex-shrink: 0; color: #aaa; transition: color 0.2s; }
                .post-nav-next { justify-content: flex-end; text-align: right; }
                .post-nav-text { display: flex; flex-direction: column; min-width: 0; }
                .post-nav-label { font-size: 12px; color: #999; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 2px; }
                .post-nav-title { font-weight: 600; font-size: 14px; line-height: 1.3; overflow: hidden; text-overflow: ellipsis; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
                .post-nav-placeholder { flex: 1; }
                @media (max-width: 575px) {
                    .post-nav-inner { flex-direction: column; gap: 0; }
                    .post-nav-next { text-align: left; justify-content: flex-start; flex-direction: row-reverse; }
                    .post-nav-link { border-radius: 0; border-bottom: 1px solid #f0f0f0; }
                    .post-nav-link:last-child { border-bottom: none; }
                }
                </style>
                @endif
            </article>

            {{-- Code blocks styling --}}
            <style>
            /* Inline code */
            .post-content code:not(pre code) {
                background: #f3f4f6;
                color: #e11d48;
                padding: 2px 6px;
                border-radius: 4px;
                font-size: 0.88em;
                font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
                word-break: break-word;
            }
            /* Code block container */
            .code-block {
                background: #1e1e2e;
                border-radius: 8px;
                margin: 1.5rem 0;
                overflow: hidden;
                font-size: 0.88rem;
            }
            .code-block-header {
                display: flex;
                justify-content: space-between;
                align-items: center;
                padding: 8px 16px;
                background: #313244;
                color: #a6adc8;
                font-size: 0.78rem;
                font-family: inherit;
            }
            .code-block-lang {
                font-weight: 600;
                text-transform: capitalize;
            }
            .code-block-copy {
                display: flex;
                align-items: center;
                gap: 4px;
                background: none;
                border: none;
                color: #a6adc8;
                cursor: pointer;
                padding: 2px 8px;
                border-radius: 4px;
                font-size: 0.78rem;
                transition: all 0.15s;
            }
            .code-block-copy:hover {
                background: rgba(255,255,255,0.1);
                color: #cdd6f4;
            }
            .code-block pre {
                margin: 0;
                padding: 16px;
                overflow-x: auto;
                color: #cdd6f4;
                line-height: 1.6;
            }
            .code-block pre code {
                background: none !important;
                color: inherit !important;
                padding: 0 !important;
                border-radius: 0 !important;
                font-size: inherit !important;
                font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', Menlo, monospace;
            }
            </style>
            <script>
            document.addEventListener('DOMContentLoaded', function() {
                var container = document.querySelector('.post-content');
                if (!container) return;

                var captchaRefresh = document.getElementById('blogCommentCaptchaRefresh');
                var captchaImage = document.getElementById('blogCommentCaptchaImage');
                if (captchaRefresh && captchaImage) {
                    captchaRefresh.addEventListener('click', function() {
                        captchaImage.src = '/blog/comments/captcha?t=' + new Date().getTime();
                    });
                }

                // 0. Clean ChatGPT pasted code blocks (CodeMirror divs with token classes)
                container.querySelectorAll('.cm-content, [id="code-block-viewer"]').forEach(function(cm) {
                    var wrapper = cm.closest('.relative.w-full') || cm.closest('[class*="border-radius-3xl"]')?.closest('.relative');
                    if (!wrapper) wrapper = cm.closest('div.relative');
                    var text = cm.textContent.trim();
                    if (text && wrapper) {
                        var target = wrapper;
                        // Walk up to find the outermost ChatGPT wrapper
                        while (target.parentElement && target.parentElement !== container &&
                               !target.parentElement.matches('p, h1, h2, h3, h4, h5, h6, ul, ol, blockquote, article')) {
                            if (target.parentElement.classList.contains('relative') && target.parentElement.classList.contains('w-full')) {
                                target = target.parentElement;
                                break;
                            }
                            target = target.parentElement;
                        }
                        makeCodeBlock(target, text);
                    }
                });

                // 1. Wrap existing <pre><code> blocks
                container.querySelectorAll('pre').forEach(function(pre) {
                    if (pre.closest('.code-block')) return;
                    makeCodeBlock(pre, pre.textContent);
                });

                // 2. Detect standalone <code> that look like code blocks
                container.querySelectorAll('code').forEach(function(code) {
                    if (code.closest('pre') || code.closest('.code-block') || code.closest('table') || code.closest('li')) return;
                    var text = code.textContent;
                    var isBlock = (text.includes('\n') && text.length > 40) || text.length > 120;
                    if (isBlock) {
                        makeCodeBlock(code, text);
                    }
                });

                function makeCodeBlock(el, text) {
                    var lang = detectLang(text);
                    var wrapper = document.createElement('div');
                    wrapper.className = 'code-block';
                    wrapper.innerHTML =
                        '<div class="code-block-header">' +
                            '<span class="code-block-lang">' + lang + '</span>' +
                            '<button class="code-block-copy" onclick="copyCode(this)" title="' + ((document.documentElement.lang || 'es').slice(0, 2) === 'es' ? 'Copiar' : 'Copy') + '">' +
                            '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 01-2-2V4a2 2 0 012-2h9a2 2 0 012 2v1"/></svg> ' + ((document.documentElement.lang || 'es').slice(0, 2) === 'es' ? 'Copiar' : 'Copy') + '</button>' +
                        '</div>' +
                        '<pre><code></code></pre>';
                    wrapper.querySelector('code').textContent = text.trim();
                    el.replaceWith(wrapper);
                }

                function detectLang(text) {
                    if (/<\?php|namespace |use |function .*\(.*\$/.test(text)) return 'PHP';
                    if (/tinymce\.init|toolbar_mode|selector:|addEventListener|querySelector|document\.|function\s*\(|const |let |=>|\.then\(/.test(text)) return 'JavaScript';
                    if (/[\{][\s\S]*?[a-z-]+\s*:\s*[^;]+;/.test(text) && !/function/.test(text)) return 'CSS';
                    if (/<[a-z][\s\S]*>/i.test(text) && /<\/[a-z]+>/i.test(text)) return 'HTML';
                    if (/^(SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER)\b/i.test(text.trim())) return 'SQL';
                    if (/^\s*\$\s|apt |npm |composer |php |git |curl /m.test(text)) return 'Bash';
                    if (/def |import |class .*:$|print\(/m.test(text)) return 'Python';
                    return (document.documentElement.lang || 'es').slice(0, 2) === 'es' ? 'Código' : 'Code';
                }

                // 3. Clean leftover empty ChatGPT divs
                container.querySelectorAll('[class*="token-"], [class*="corner-superellipse"], [class*="clipPathFallback"]').forEach(function(el) {
                    var parent = el.closest('.relative.w-full');
                    if (parent && !parent.querySelector('.code-block') && parent.textContent.trim() === '') {
                        parent.remove();
                    }
                });
            });

            function copyCode(btn) {
                var code = btn.closest('.code-block').querySelector('code');
                navigator.clipboard.writeText(code.textContent).then(function() {
                    var orig = btn.innerHTML;
                    btn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#a6e3a1" stroke-width="2"><polyline points="20 6 9 17 4 12"/></svg> ' + ((document.documentElement.lang || 'es').slice(0, 2) === 'es' ? 'Copiado' : 'Copied');
                    setTimeout(function() { btn.innerHTML = orig; }, 1500);
                });
            }
            </script>
        </div>

        {{-- Sidebar right --}}
        @if($hasSidebar && !$sidebarLeft)
        <div class="col-lg-4" style="padding-top:26px">
            @include('blog.layouts._blog-sidebar-extras', ['post' => $post])
            @include('partials.sidebar')
        </div>
        @endif
    </div>
</div>

@endsection
