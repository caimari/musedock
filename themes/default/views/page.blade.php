{{-- themes/default/page.blade.php --}}
@extends('layouts.app') 

{{-- === SECCIONES SEO (Usando $translation que ya tiene el fallback) === --}}
@section('title')
    {{-- Usar el título SEO si existe, si no el título normal. Añadir nombre del sitio. --}}
    {{-- Si el título ya lleva el nombre del sitio, no se repite al final. --}}
    @php
        $__pgTitle = (string) ($translation->seo_title ?: $translation->title ?: 'Página');
        $__pgSite = (string) site_setting('site_name', '');
    @endphp
    {{ $__pgSite !== '' && stripos($__pgTitle, $__pgSite) === false ? $__pgTitle . ' | ' . $__pgSite : $__pgTitle }}
@endsection

@section('keywords')
    {{ $translation->seo_keywords ?? site_setting('site_keywords', '') }}
@endsection

@php
    $__desc = trim($translation->seo_description ?? '');
    if (empty($__desc) && !empty($translation->content)) {
        $__desc = mb_substr(strip_tags(html_entity_decode($translation->content)), 0, 160);
        $__desc = trim(preg_replace('/\s+/', ' ', $__desc));
    }
    if (empty($__desc)) {
        $__desc = ($translation->title ?: '') . ' — ' . site_setting('site_name', '');
    }
@endphp
@php \Screenart\Musedock\View::startSection('description', $__desc); @endphp

@section('og_title')
    {{ $translation->seo_title ?: $translation->title ?: site_setting('site_name', '') }}
@endsection

@php \Screenart\Musedock\View::startSection('og_description', $__desc); @endphp

{{-- Añadir más metas SEO si es necesario (imagen, canónica, robots, twitter) --}}
@section('extra_head')
@if(empty($__editorialSeo))
    @if(!empty($translation->canonical_url))
        <link rel="canonical" href="{{ $translation->canonical_url }}" />
    @endif
    @if(!empty($translation->robots_directive) && $translation->robots_directive !== 'index,follow') {{-- Solo si no es el default --}}
        <meta name="robots" content="{{ $translation->robots_directive }}" />
    @endif
    @if(!empty($translation->seo_image))
        <meta property="og:image" content="{{ $translation->seo_image }}" />
    @endif
    @if(isset($post) && !empty($translation->featured_image))
        @php
            // Si la URL ya empieza con /media/ o es absoluta (http), usarla directamente
            $ogImageUrl = (str_starts_with($translation->featured_image, '/') || str_starts_with($translation->featured_image, 'http'))
                ? $translation->featured_image
                : asset($translation->featured_image);
        @endphp
        <meta property="og:image" content="{{ $ogImageUrl }}" />
    @endif
    {{-- Twitter Cards (Ejemplo básico) --}}
    <meta name="twitter:card" content="summary_large_image"> {{-- O 'summary' --}}
    @if(!empty($translation->twitter_title))
        <meta name="twitter:title" content="{{ $translation->twitter_title }}">
    @elseif(!empty($translation->seo_title ?: $translation->title))
         <meta name="twitter:title" content="{{ $translation->seo_title ?: $translation->title }}">
    @endif
    @if(!empty($translation->twitter_description))
        <meta name="twitter:description" content="{{ $translation->twitter_description }}">
     @elseif(!empty($translation->seo_description))
         <meta name="twitter:description" content="{{ $translation->seo_description }}">
    @endif
     @if(!empty($translation->twitter_image))
        <meta name="twitter:image" content="{{ $translation->twitter_image }}">
    @elseif(!empty($translation->seo_image))
        <meta name="twitter:image" content="{{ $translation->seo_image }}">
    @endif

@endif
@endsection


@section('content')
@php
$__legalSlug=(string)($page->slug??$translation->slug??'');
$__isLegalDocument=!isset($post) && (!empty($isDefaultLegalPage) || \Screenart\Musedock\Services\DefaultLegalPagesService::isLegalPageSlug($__legalSlug) || in_array($__legalSlug,['legal-notice','privacy-policy','terms-of-use'],true));
@endphp


{{-- El slider/cabecera solo se muestra para páginas, no para posts de blog --}}
@if(!$__isLegalDocument && !isset($post) && isset($customizations))
    {{-- Verificar si se debe mostrar la cabecera para esta página --}}
    @if($customizations->show_slider === true || $customizations->show_slider === 1 || $customizations->show_slider === "1")
    @php
        // Seleccionar imagen hero con rotación automática si no hay imagen personalizada
        // Solo usar imagen personalizada si el campo tiene contenido Y no es una de las imágenes por defecto
        $defaultHeroImages = [
            'themes/default/img/hero/contact_hero.jpg',
            'themes/default/img/hero/about_hero.jpg',
            'themes/default/img/hero/services_hero.jpg',
            'themes/default/img/hero/gallery_hero.jpg',
            'themes/default/img/hero/Industries_hero.jpg',
            'themes/default/img/hero/h1_hero.jpg',
        ];

        $hasCustomImage = !empty($customizations->slider_image) &&
                          !in_array($customizations->slider_image, $defaultHeroImages) &&
                          !str_ends_with($customizations->slider_image, '/contact_hero.jpg') &&
                          !str_ends_with($customizations->slider_image, '/about_hero.jpg') &&
                          !str_ends_with($customizations->slider_image, '/services_hero.jpg') &&
                          !str_ends_with($customizations->slider_image, '/gallery_hero.jpg') &&
                          !str_ends_with($customizations->slider_image, '/Industries_hero.jpg') &&
                          !str_ends_with($customizations->slider_image, '/h1_hero.jpg');

        if ($hasCustomImage) {
            $sliderPath = $customizations->slider_image;
        } else {
            // Seleccionar imagen aleatoria en cada carga de página
            $sliderPath = $defaultHeroImages[array_rand($defaultHeroImages)];
        }

        $sliderUrl = (str_starts_with($sliderPath, '/') || str_starts_with($sliderPath, 'http')) ? $sliderPath : asset($sliderPath);
    @endphp
    <!-- Cabecera Area Start-->
    <div class="slider-area">
        <div class="single-slider slider-height2 d-flex align-items-center"
             data-background="{{ $sliderUrl }}">
            <div class="container">
                <div class="row">
                    <div class="col-xl-12">
                        <div class="hero-cap text-center">
                            @php $__heroTag = (!empty($customizations->hide_title) && empty($page->is_homepage)) ? 'h1' : 'h2'; @endphp
                            {{-- Si la página oculta su título, el de la cabecera es el h1 (el que lee Google) --}}
                            <{!! $__heroTag !!}>{{ !empty($customizations->slider_title) ? $customizations->slider_title : ($translation->title ?? '') }}</{!! $__heroTag !!}>
                            @if(!empty($customizations->slider_content))
                            <div class="hero-subtitle mt-3">
                                {!! $customizations->slider_content !!}
                            </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <!-- Cabecera Area End-->
    @endif
@endif

{{-- Hero para posts de blog (usa show_hero/hero_*) --}}
@if(isset($post) && ($post->show_hero === true || $post->show_hero === 1 || $post->show_hero === "1"))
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
        $heroTitle = $post->hero_title ?: ($translation->title ?? $post->title);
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

{{-- Contenido principal de la página --}}
@php
    // Pre-procesar contenido para detectar y extraer slider a sangre
    $rawContent = $translation->content ?? '';
    $processedContent = apply_filters('the_content', $rawContent);

    // Limpiar <p> que envuelven sliders/divs (HTML inválido de importación WP o shortcodes)
    $processedContent = preg_replace('/<p>\s*((<link[^>]*>\s*)*)\s*(<div\s)/s', '$1$3', $processedContent);
    $processedContent = preg_replace('/(<\/div>)\s*<\/p>/s', '$1', $processedContent);
    $processedContent = preg_replace('/<p>\s*(<script\b)/s', '$1', $processedContent);
    $processedContent = preg_replace('/(<\/script>)\s*<\/p>/s', '$1', $processedContent);
    $processedContent = preg_replace('/<p>\s*(&nbsp;|\xC2\xA0|\s)*<\/p>/i', '', $processedContent);

    // Detectar y extraer slider a sangre (full-width) del contenido
    $fullWidthSliderHtml = '';
    $pageHasFullWidthSlider = false;

    if (strpos($processedContent, 'slider-full-width-wrapper') !== false) {
        // Intentar extraer el bloque completo del slider (link CSS + wrapper + script)
        if (preg_match('/(<link[^>]*swiper[^>]*>.*?<div class="slider-full-width-wrapper"[^>]*>.*?<script>.*?<\/script>\s*<\/div>)/s', $processedContent, $fullMatch)) {
            $fullWidthSliderHtml = $fullMatch[1];
            $processedContent = str_replace($fullMatch[1], '', $processedContent);
            $pageHasFullWidthSlider = true;
        } elseif (preg_match('/(<div class="slider-full-width-wrapper"[^>]*>.*?<\/div>\s*<\/div>\s*<\/div>)/s', $processedContent, $simpleMatch)) {
            // Fallback: extraer solo el wrapper sin link/script
            $fullWidthSliderHtml = $simpleMatch[1];
            $processedContent = str_replace($simpleMatch[1], '', $processedContent);
            $pageHasFullWidthSlider = true;
        }

        // Limpiar párrafos vacíos que puedan quedar al inicio
        $processedContent = preg_replace('/^(\s*<p>\s*<\/p>\s*)+/', '', $processedContent);
    }

@endphp

{{-- Slider a sangre FUERA del contenedor --}}
@if($pageHasFullWidthSlider)
    {!! $fullWidthSliderHtml !!}
@endif

@if($__isLegalDocument)
    @include('partials.legal-document')
@else
<div class="{{ isset($post) ? 'container py-4' : ((isset($customizations) ? $customizations->container_class : null) ?? 'container pb-4 page-container') }} has-slider-content">
    <article class="{{ isset($post) ? 'blog-post-single' : ((isset($customizations) ? $customizations->content_class : null) ?? 'page-content-wrapper') }}">
        @if(isset($post))
            {{-- Es un post de blog - mostrar imagen destacada si no está oculta --}}
            @if($translation->featured_image && !$post->hide_featured_image)
            <div class="featured-image mb-4">
                @php
                    // Si la URL ya empieza con /media/ o es absoluta (http), usarla directamente
                    $imageUrl = (str_starts_with($translation->featured_image, '/') || str_starts_with($translation->featured_image, 'http'))
                        ? $translation->featured_image
                        : asset($translation->featured_image);
                @endphp
                <img src="{{ $imageUrl }}" alt="{{ $translation->title }}" class="img-fluid rounded">
            </div>
            @endif

            {{-- Título del post - Ocultar solo si hide_title está activado --}}
            @if(!$post->hide_title || $post->hide_title != 1)
                <h1 class="post-title mb-3">{{ $translation->title }}</h1>
            @endif

            {{-- Meta información del post --}}
            <div class="post-meta mb-4 text-muted">
                @php
                    $dateVal = $translation->published_at;
                    $dateStr = $dateVal instanceof \DateTime ? $dateVal->format('d/m/Y') : date('d/m/Y', strtotime($dateVal));
                @endphp
                <span><i class="far fa-calendar"></i> {{ $dateStr }}</span>
            </div>

            {{-- Contenido del post --}}
            <div class="post-content">
                {!! $translation->content ?? '<p class="text-muted">Contenido no disponible.</p>' !!}
            </div>
        @else
            {{-- Es una página --}}
            {{-- Mostrar el título H1 solo si NO está oculto mediante hide_title Y no es la página de inicio --}}
            @if(isset($customizations) && !$customizations->hide_title && isset($page) && !$page->is_homepage)
                <h1 class="page-title" style="font-size:1.6rem; padding-bottom:0.6rem; margin-top:0; margin-bottom:1.5rem; border-bottom:2px solid var(--header-link-hover-color, #2563eb); display:inline-block;">{{ $translation->title ?? '' }}</h1>
            @endif

            {{-- Renderizar el contenido HTML con filtros aplicados (shortcodes, etc.) --}}
            <div class="page-body">
                {!! $processedContent !!}
            </div>
        @endif
    </article>
</div>

@endif

@endsection
