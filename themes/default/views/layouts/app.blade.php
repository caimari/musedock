@php
// Editorial metadata arrives as trusted controller data, before this layout reads its sections.
if(!empty($__editorialSeo))foreach($__editorialSeo as $__key=>$__value)\Screenart\Musedock\View::startSection($__key,$__value);
@endphp
<!doctype html>
@php
    // ========================================
    // CARGAR DATOS DEL SITIO (tenant o global)
    // ========================================
    // Detectar contexto - site_setting() ya maneja esto internamente:
    // - Si hay tenant (tenant_id() != null): usa tenant_settings
    // - Si no hay tenant: usa settings global
    $_tenantId = tenant_id();
    $_isTenant = $_tenantId !== null;

    // Cargar TODOS los settings del sitio una sola vez
    $_siteName = site_setting('site_name', '');
    $_siteDescription = site_setting('site_description', '');
    $_siteKeywords = site_setting('site_keywords', '');
    $_siteAuthor = site_setting('site_author', '');
    $_siteFavicon = site_setting('site_favicon', '');
    $_ogImage = site_setting('og_image', '');
    $_twitterSite = site_setting('twitter_site', '');
    $_twitterImage = site_setting('twitter_image', '');
    $_twitterDescription = site_setting('twitter_description', '');
    $_blogPublic = site_setting('blog_public', '1');
    // NYCultura institutional pages use the native query-language selector.
    if ((int)$_tenantId === 74 && isset($page->id) && !isset($post)) {
        $__pageQuery = \Screenart\Musedock\Database::connect()->prepare("SELECT slug,prefix FROM slugs WHERE tenant_id=74 AND module='pages' AND reference_id=? AND locale IS NULL ORDER BY id LIMIT 1");
        $__pageQuery->execute([$page->id]);
        $__pageRoute = $__pageQuery->fetch(\PDO::FETCH_ASSOC);
        if ($__pageRoute) {
            $__pagePath = '/' . trim(($__pageRoute['prefix'] ? $__pageRoute['prefix'].'/' : '') . $__pageRoute['slug'], '/');
            seo_set_language_urls(['en'=>$__pagePath,'es'=>'/es'.$__pagePath]);
        }
    }
@endphp
<html lang="{{ detectLanguage() }}" class="no-js">

<head>
    <!-- Configuración básica -->
    <meta charset="utf-8">
    <meta http-equiv="x-ua-compatible" content="ie=edge">

    {{-- Título dinámico - trim para evitar espacios --}}
    <title>{{ trim(\Screenart\Musedock\View::yieldSection('title') ?: $_siteName) }}</title>

    {{-- Metas dinámicas --}}
    @php
        // Intentar obtener description de View::sections O del blade engine
        $__yieldDesc = \Screenart\Musedock\View::yieldSection('description') ?? '';
        // Limpiar whitespace agresivamente (trim + strip non-breaking spaces + collapse)
        $__yieldDesc = preg_replace('/[\s\x{00A0}]+/u', ' ', $__yieldDesc);
        $__yieldDesc = trim($__yieldDesc);

        $metaDescription = !empty($__yieldDesc) ? $__yieldDesc : trim($_siteDescription ?? '');

        // Fallback: si no hay descripción, generar del nombre y subtítulo del tenant
        if (empty($metaDescription)) {
            $__sub = site_setting('site_subtitle', '');
            $metaDescription = !empty($__sub) ? $_siteName . ' — ' . $__sub : $_siteName;
        }
        $metaAuthor = $_siteAuthor;
    @endphp
    <meta name="description" content="{{ !empty(trim($metaDescription)) ? trim($metaDescription) : (!empty(site_setting('site_subtitle', '')) ? site_setting('site_name', '') . ' — ' . site_setting('site_subtitle', '') : site_setting('site_name', '')) }}">
    @if($metaAuthor)
    <meta name="author" content="{{ $metaAuthor }}">
    @endif

    <!-- Favicon dinámico -->
    @if($_siteFavicon)
        <link rel="icon" type="image/x-icon" href="{{ public_file_url($_siteFavicon) }}">
    @else
        <!-- Fallback favicon -->
        <link rel="shortcut icon" type="image/x-icon" href="{{ asset('img/favicon.png') }}">
    @endif

    <!-- SEO Meta Tags dinámicas -->
    @php
        $seoKeywords = \Screenart\Musedock\View::yieldSection('keywords') ?: $_siteKeywords;
        $ogTitle = trim(\Screenart\Musedock\View::yieldSection('og_title') ?: '') ?: $_siteName;
        $ogDescription = trim(\Screenart\Musedock\View::yieldSection('og_description') ?: '') ?: $metaDescription;
        $ogImage = trim(\Screenart\Musedock\View::yieldSection('og_image', ''));
        $ogType = trim(\Screenart\Musedock\View::yieldSection('og_type', '')) ?: 'website';
        $canonicalUrl = trim(\Screenart\Musedock\View::yieldSection('canonical_url', ''));
        $siteName = $_siteName;
        $robotsDirective = trim(\Screenart\Musedock\View::yieldSection('robots', ''));

        // Verificar setting de visibilidad en buscadores
        // Con «no indexar» activo manda sobre la directiva de cada página/entrada
        // (las importadas llegan todas con index,follow por defecto de la BD)
        if ($_blogPublic == '0') {
            $robotsDirective = 'noindex, nofollow';
        }

        $twitterTitle = trim(\Screenart\Musedock\View::yieldSection('twitter_title') ?: '') ?: $_siteName;
        $twitterDescription = trim(\Screenart\Musedock\View::yieldSection('twitter_description') ?: '') ?: $metaDescription;
        $twitterImage = trim(\Screenart\Musedock\View::yieldSection('twitter_image', ''));
    @endphp
    @if($seoKeywords)
    <meta name="keywords" content="{{ $seoKeywords }}">
    @endif
    <meta property="og:title" content="{{ $ogTitle ?: $siteName }}">
    <meta property="og:description" content="{{ $ogDescription ?: $siteName }}">
    {{-- og:url sigue al canonical: una copia sindicada comparte en redes la URL del original --}}
    <meta property="og:url" content="{{ $canonicalUrl ?: (seo_language_canonical() ?: seo_self_url()) }}">
    @if($siteName)
    <meta property="og:site_name" content="{{ $siteName }}">
    @endif
    <meta property="og:type" content="{{ $ogType }}">
    @if($ogImage)
    <meta property="og:image" content="{{ $ogImage }}">
    @elseif($_ogImage)
    <meta property="og:image" content="{{ public_file_url($_ogImage) }}">
    @endif
    @if($canonicalUrl)
    <link rel="canonical" href="{{ $canonicalUrl }}">
    @else
    {{-- Sin parámetros de consulta (?utm_*, ?fbclid…): solo ?page=N --}}
    <link rel="canonical" href="{{ seo_language_canonical() ?: seo_self_url() }}">
    @endif
    {!! seo_language_tags() !!}
    @if($_siteName)
    <link rel="alternate" type="application/rss+xml" title="{{ $_siteName }} RSS Feed" href="{{ url('/feed') }}">
    @endif
    <meta name="robots" content="{{ $robotsDirective ?: 'index, follow' }}">
    <meta name="twitter:card" content="summary_large_image">
    @if($twitterTitle)
    <meta name="twitter:title" content="{{ $twitterTitle }}">
    @endif
    @if($twitterDescription)
    <meta name="twitter:description" content="{{ $twitterDescription }}">
    @endif
    @if($twitterImage)
    <meta name="twitter:image" content="{{ $twitterImage }}">
    @endif
    @if($_twitterSite)
    <meta name="twitter:site" content="{{ $_twitterSite }}">
    @endif
    @if(!$twitterImage && $_twitterImage)
    <meta name="twitter:image" content="{{ public_file_url($_twitterImage) }}">
    @elseif(!$twitterImage && $_ogImage)
    <meta name="twitter:image" content="{{ public_file_url($_ogImage) }}">
    @endif

    {{-- JSON-LD Structured Data --}}
    {{-- JSON-LD: injected at end of <head> via push, or WebSite default --}}
    @php
        // Default WebSite schema (overridden by blog/single if it pushes Article schema)
        $__websiteJsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $_siteName,
            'url' => url('/'),
            'description' => $metaDescription,
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => url('/search?q={search_term_string}'),
                'query-input' => 'required name=search_term_string',
            ],
        ];
        // Otros nombres con que se busca la marca (ajuste «site_alternate_names», separados por comas)
        $__altNames = array_values(array_filter(array_map('trim', explode(',', (string) site_setting('site_alternate_names', '')))));
        if ($__altNames) {
            $__websiteJsonLd['alternateName'] = $__altNames;
        }
        // Quién publica el sitio (ajuste «site_parent_organization»: {"name","url","sameAs":[…]})
        $__parentOrg = json_decode((string) site_setting('site_parent_organization', ''), true);
        if (is_array($__parentOrg) && !empty($__parentOrg['name'])) {
            $__websiteJsonLd['publisher'] = [
                '@type' => 'Organization',
                'name' => $_siteName,
                'url' => url('/'),
                'parentOrganization' => ['@type' => 'Organization'] + array_intersect_key($__parentOrg, array_flip(['name', 'url', 'sameAs'])),
            ];
            $__orgLogo = (string) site_setting('site_logo', '');
            if ($__orgLogo !== '') $__websiteJsonLd['publisher']['logo'] = url(public_file_url($__orgLogo));
            if ($__altNames) $__websiteJsonLd['publisher']['alternateName'] = $__altNames;
        }
    @endphp
    {{-- JSON-LD Structured Data --}}
    @if(!empty($__jsonld_article))
    <script type="application/ld+json">{!! $__jsonld_article !!}</script>
    @else
    <script type="application/ld+json">{!! json_encode($__websiteJsonLd, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    @endif

    {{-- hreflang for multilingual tenants --}}
    @php
        $__langs = [];
        if (function_exists('tenant_setting')) {
            $__enableMultilang = site_setting('enable_multilang', '0');
            if ($__enableMultilang === '1') {
                try {
                    $__pdo = \Screenart\Musedock\Database::connect();
                    $__langStmt = $__pdo->query("SELECT code FROM languages WHERE active = 1 ORDER BY is_default DESC, code ASC");
                    $__langs = $__langStmt->fetchAll(\PDO::FETCH_COLUMN);
                } catch (\Exception $e) {}
            }
        }
    @endphp
    @if(count($__langs) > 1)
        @php $__hrefBase = url((string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/')); @endphp
        @foreach($__langs as $__lang)
    <link rel="alternate" hreflang="{{ $__lang }}" href="{{ $__hrefBase }}?lang={{ $__lang }}">
        @endforeach
    <link rel="alternate" hreflang="x-default" href="{{ $__hrefBase }}">
    @endif

    <!-- Responsive (igual en ambos) -->
    <meta name="viewport" content="width=device-width, initial-scale=1">

    {{-- Carga condicional de Bootstrap --}}
    @php
        $bootstrap = false;
        // ... (mismo código PHP para determinar $bootstrap) ...
         if (function_exists('themeConfig')) {
            $bootstrap = themeConfig('bootstrap', false);
        } elseif (isset($themeConfig) && isset($themeConfig['bootstrap'])) {
            $bootstrap = $themeConfig['bootstrap'];
        } elseif (isset($GLOBALS['themeConfigData']) && isset($GLOBALS['themeConfigData']['bootstrap'])) {
            $bootstrap = $GLOBALS['themeConfigData']['bootstrap'];
        }
    @endphp

    {{-- Google Fonts para tipografías del tema --}}
    @php
        $logoFont = themeOption('header.header_logo_font', 'inherit');
        $contentHeadingFont = themeOption('typography.content_heading_font', 'inherit');
        $contentBodyFont = themeOption('typography.content_body_font', 'inherit');

        // Mapa de fuentes de Google (las fuentes del sistema no necesitan carga)
        // Las claves deben coincidir EXACTAMENTE con los valores en theme.json
        $googleFonts = [
            "'Playfair Display', serif" => 'Playfair+Display:wght@400;700',
            "'Special Elite', cursive" => 'Special+Elite',
            "'Montserrat', sans-serif" => 'Montserrat:wght@400;500;600;700',
            "'Roboto', sans-serif" => 'Roboto:wght@400;500;700',
            "'Open Sans', sans-serif" => 'Open+Sans:wght@400;600;700',
            "'Lato', sans-serif" => 'Lato:wght@400;700',
            "'Poppins', sans-serif" => 'Poppins:wght@400;500;600;700',
            "'Oswald', sans-serif" => 'Oswald:wght@400;500;600;700',
            "'Raleway', sans-serif" => 'Raleway:wght@400;500;600;700',
            "'Merriweather', serif" => 'Merriweather:wght@400;700',
            "'Nunito', sans-serif" => 'Nunito:wght@400;600;700',
            "'Quicksand', sans-serif" => 'Quicksand:wght@400;500;600;700',
        ];

        // Collect unique Google Font families needed
        // Poppins es la fuente base de style.css (antes via @import bloqueante); se carga aquí async
        $fontsToLoad = ['Poppins:wght@300;400;500;600;700'];
        // También las fuentes del menú y del título del hero (antes solo se cargaban si coincidían con las de arriba)
        $menuFont = themeOption('header.header_menu_font', 'inherit');
        $heroTitleFont = themeOption('hero.hero_title_font', 'inherit');
        foreach ([$logoFont, $contentHeadingFont, $contentBodyFont, $menuFont, $heroTitleFont] as $f) {
            if (isset($googleFonts[$f]) && !in_array($googleFonts[$f], $fontsToLoad) && !str_starts_with($googleFonts[$f], 'Poppins:')) {
                $fontsToLoad[] = $googleFonts[$f];
            }
        }
    @endphp
    @if(!empty($fontsToLoad))
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link href="https://fonts.googleapis.com/css2?{{ implode('&', array_map(fn($f) => 'family=' . $f, $fontsToLoad)) }}&display=swap" rel="stylesheet" media="print" onload="this.media='all'">
        <noscript><link href="https://fonts.googleapis.com/css2?{{ implode('&', array_map(fn($f) => 'family=' . $f, $fontsToLoad)) }}&display=swap" rel="stylesheet"></noscript>
    @endif

    {{-- ====== PRELOAD FUENTES (descargar en paralelo para evitar FOIT) ====== --}}
    <link rel="preload" href="{{ asset('themes/default/fonts/fa-solid-900.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('themes/default/fonts/fa-brands-400.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('themes/default/fonts/fa-regular-400.woff2') }}" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="{{ asset('themes/default/fonts/themify.woff') }}?-fvbane" as="font" type="font/woff" crossorigin>

    {{-- ====== CSS CRÍTICO (render-blocking, necesario para first paint) ====== --}}
    <link rel="stylesheet" href="/assets/vendor/bootstrap/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ asset('themes/default/css/fontawesome-all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('themes/default/css/themify-icons.css') }}">
    {{-- Versión = fecha de modificación del fichero (antes time(): URL distinta cada segundo, el navegador nunca reutilizaba la caché) --}}
    @php $cssVer = fn(string $f) => @filemtime(public_path("assets/themes/default/css/{$f}")) ?: 1; @endphp
    <link rel="stylesheet" href="{{ asset('themes/default/css/style.css') }}?v={{ $cssVer('style.css') }}">

    <link rel="stylesheet" href="{{ asset('themes/default/css/responsive.css') }}?v={{ $cssVer('responsive.css') }}">

    {{-- CSS Personalizado - Espaciado y estilos del tema --}}
    <link rel="stylesheet" href="{{ asset('themes/default/css/template.css') }}?v={{ $cssVer('template.css') }}">

    {{-- CSS Custom global del tema (layout, anchos, header styles, etc.) --}}
    <link rel="stylesheet" href="{{ asset('themes/default/css/custom.css') }}?v={{ $cssVer('custom.css') }}">

    <link rel="stylesheet" href="{{ asset('themes/default/css/buttons.css') }}?v={{ $cssVer('buttons.css') }}">

    {{-- CSS Custom del tenant - se carga DESPUÉS del global para poder sobrescribir --}}
    @php
        $cssTenantId = tenant()['id'] ?? null;
        $cssThemeSlug = themeConfig('slug', 'default');
        $cssTenantPrefix = $cssTenantId ? "tenant_{$cssTenantId}/{$cssThemeSlug}" : $cssThemeSlug;
        $cssCustomPath = public_path("assets/themes/{$cssTenantPrefix}/css/custom.css");
        $cssTimestampPath = public_path("assets/themes/{$cssTenantPrefix}/css/custom.css.timestamp");
        $cssTimestamp = file_exists($cssTimestampPath) ? file_get_contents($cssTimestampPath) : time();
    @endphp
    @if($cssTenantId && file_exists($cssCustomPath))
        <link rel="stylesheet" href="{{ asset("themes/{$cssTenantPrefix}/css/custom.css") }}?v={{ $cssTimestamp }}">
    @endif
    {{-- extra.css del tenant (opcional): diseño propio del sitio; el personalizador del tema no lo regenera --}}
    @php $cssExtraPath = public_path("assets/themes/{$cssTenantPrefix}/css/extra.css"); @endphp
    @if($cssTenantId && file_exists($cssExtraPath))
        <link rel="stylesheet" href="{{ asset("themes/{$cssTenantPrefix}/css/extra.css") }}?v={{ filemtime($cssExtraPath) }}">
    @endif

    {{-- ====== CSS NO CRÍTICO (diferido — se carga async para no bloquear render) ====== --}}
    {{-- Patrón: media="print" + onload cambia a "all" = carga async sin bloquear --}}
    <link rel="stylesheet" href="{{ asset('themes/default/css/slicknav.css') }}" media="print" onload="this.media='all'">
    <link rel="stylesheet" href="{{ asset('themes/default/css/animate.min.css') }}" media="print" onload="this.media='all'">
    <link rel="stylesheet" href="{{ asset('themes/default/css/magnific-popup.css') }}?v={{ file_exists(public_path('assets/themes/default/css/magnific-popup.css')) ? filemtime(public_path('assets/themes/default/css/magnific-popup.css')) : time() }}" media="print" onload="this.media='all'">
    {{-- Swiper CSS (carousel) --}}
    <link rel="stylesheet" href="/assets/css/swiper-bundle.min.css?v={{ file_exists(public_path('assets/css/swiper-bundle.min.css')) ? filemtime(public_path('assets/css/swiper-bundle.min.css')) : time() }}" media="print" onload="this.media='all'">
    <link rel="stylesheet" href="{{ asset('themes/default/css/slider-themes.css') }}?v={{ file_exists(public_path('assets/themes/default/css/slider-themes.css')) ? filemtime(public_path('assets/themes/default/css/slider-themes.css')) : time() }}" media="print" onload="this.media='all'">
    {{-- Slick Carousel CSS --}}
    <link rel="stylesheet" href="{{ asset('vendor/slick/slick.min.css') }}" media="print" onload="this.media='all'">
    <link rel="stylesheet" href="{{ asset('vendor/slick/slick-theme.min.css') }}" media="print" onload="this.media='all'">
    {{-- Owl Carousel CSS --}}
    <link rel="stylesheet" href="{{ asset('vendor/owl-carousel/owl.carousel.min.css') }}" media="print" onload="this.media='all'">
    <link rel="stylesheet" href="{{ asset('vendor/owl-carousel/owl.theme.default.min.css') }}" media="print" onload="this.media='all'">
    {{-- Cookie consent CSS --}}
    <link rel="stylesheet" href="{{ asset('themes/default/css/cookie-consent.css') }}?v={{ filemtime(public_path('assets/themes/default/css/cookie-consent.css')) ?: time() }}" media="print" onload="this.media='all'">
    {{-- Nice Select 2 CSS --}}
    <link rel="stylesheet" href="/assets/vendor/nice-select2/nice-select2.min.css" media="print" onload="this.media='all'">
    {{-- Prism.js — syntax highlighting para bloques de código (codesample) --}}
    <link rel="stylesheet" href="/assets/vendor/prism/prism-tomorrow.min.css" media="print" onload="this.media='all'">
    {{-- Fallback noscript para CSS diferido --}}
    <noscript>
        <link rel="stylesheet" href="{{ asset('themes/default/css/slicknav.css') }}">
        <link rel="stylesheet" href="{{ asset('themes/default/css/animate.min.css') }}">
        <link rel="stylesheet" href="{{ asset('themes/default/css/magnific-popup.css') }}?v={{ file_exists(public_path('assets/themes/default/css/magnific-popup.css')) ? filemtime(public_path('assets/themes/default/css/magnific-popup.css')) : time() }}">
        <link rel="stylesheet" href="/assets/css/swiper-bundle.min.css">
        <link rel="stylesheet" href="{{ asset('themes/default/css/slider-themes.css') }}">
        <link rel="stylesheet" href="{{ asset('vendor/slick/slick.min.css') }}">
        <link rel="stylesheet" href="{{ asset('vendor/slick/slick-theme.min.css') }}">
        <link rel="stylesheet" href="{{ asset('vendor/owl-carousel/owl.carousel.min.css') }}">
        <link rel="stylesheet" href="{{ asset('vendor/owl-carousel/owl.theme.default.min.css') }}">
        <link rel="stylesheet" href="{{ asset('themes/default/css/cookie-consent.css') }}?v={{ filemtime(public_path('assets/themes/default/css/cookie-consent.css')) ?: time() }}">
        <link rel="stylesheet" href="/assets/vendor/nice-select2/nice-select2.min.css">
    </noscript>

	{{-- CSS Variables dinámicas desde la base de datos (tenant-aware) --}}
    <style>
    :root {
        --md-button-bg: {{ themeOption('buttons.button_bg_color', '#f1f3f5') }};
        --md-button-text: {{ themeOption('buttons.button_text_color', '#111111') }};
        --md-button-border: {{ themeOption('buttons.button_border_color', '#d1d5db') }};
        --md-button-hover: {{ themeOption('buttons.button_hover_color', '#e5e7eb') }};
        --md-button-focus: {{ themeOption('buttons.button_focus_color', '#64748b') }};
        --topbar-bg-color: {{ themeOption('topbar.topbar_bg_color', '#111827') }};
        --topbar-text-color: {{ themeOption('topbar.topbar_text_color', '#ffffff') }};
        /* Hero */
        --hero-title-color: {{ themeOption('hero.hero_title_color', '#ffffff') }};
        --hero-title-font: {!! themeOption('hero.hero_title_font', 'inherit') !!};
        --hero-subtitle-color: {{ themeOption('hero.hero_subtitle_color', '#ffffff') }};
        --hero-overlay-color: {{ themeOption('hero.hero_overlay_color', '#000000') }};
        --hero-overlay-opacity: {{ themeOption('hero.hero_overlay_opacity', '0.5') }};
        /* Header */
        --header-logo-max-height: {{ themeOption('header.header_logo_max_height', '45') }}px;
        --header-bg-color: {{ themeOption('header.header_bg_color', '#f8f9fa') }};
        --header-logo-text-color: {{ themeOption('header.header_logo_text_color', '#111827') }};
        --header-logo-font: {!! themeOption('header.header_logo_font', 'inherit') !!};
        --header-link-color: {{ themeOption('header.header_link_color', '#333333') }};
        --header-link-hover-color: {{ themeOption('header.header_link_hover_color', '#111827') }};
        --header-menu-font: {!! themeOption('header.header_menu_font', 'Poppins, sans-serif') !!};
        --header-menu-text-transform: {{ themeOption('header.header_menu_uppercase', true) ? 'uppercase' : 'none' }};
        --header-tagline-color: {{ themeOption('header.header_tagline_color', '#111827') }};
        --header-cta-bg-color: {{ themeOption('header.header_cta_bg_color', '#111827') }};
        --header-cta-text-color: {{ themeOption('header.header_cta_text_color', '#ffffff') }};
        --header-cta-hover-color: {{ themeOption('header.header_cta_hover_color', '#374151') }};
        --footer-bg-color: {{ themeOption('footer.footer_bg_color', '#f8fafe') }};
        --footer-text-color: {{ themeOption('footer.footer_text_color', '#333333') }};
        --footer-heading-color: {{ themeOption('footer.footer_heading_color', '#333333') }};
        --footer-link-color: {{ themeOption('footer.footer_link_color', '#333333') }};
        --footer-link-hover-color: {{ themeOption('footer.footer_link_hover_color', '#111827') }};
        --footer-icon-color: {{ themeOption('footer.footer_icon_color', '#333333') }};
        --footer-border-color: {{ themeOption('footer.footer_border_color', '#e5e5e5') }};
        --footer-bottom-bg-color: {{ themeOption('footer.footer_bottom_bg_color', '#ffffff') }};
        /* Scroll to top button */
        @php
            // Botón «volver arriba»: si su color se confunde con el del pie, se usa el color de acento del sitio
            $__stBg = (string) themeOption('scroll_to_top.scroll_to_top_bg_color', '#111827');
            $__stHover = (string) themeOption('scroll_to_top.scroll_to_top_hover_bg_color', '#374151');
            $__stRgb = static function (string $h): ?array { $h = ltrim(trim($h), '#'); if (strlen($h) === 3) { $h = $h[0].$h[0].$h[1].$h[1].$h[2].$h[2]; } return preg_match('/^[0-9a-f]{6}$/i', $h) ? array_map('hexdec', str_split($h, 2)) : null; };
            $__stNear = static function (string $a, string $b) use ($__stRgb): bool { $x = $__stRgb($a); $y = $__stRgb($b); return $x && $y && sqrt(($x[0]-$y[0])**2 + ($x[1]-$y[1])**2 + ($x[2]-$y[2])**2) < 60; };
            $__stFooters = [(string) themeOption('footer.footer_bg_color', '#f8fafe'), (string) themeOption('footer.footer_bottom_bg_color', '#ffffff')];
            $__stClash = static function (string $c) use ($__stNear, $__stFooters): bool { foreach ($__stFooters as $f) { if ($__stNear($c, $f)) { return true; } } return false; };
            if ($__stClash($__stBg)) {
                foreach ([(string) themeOption('typography.content_link_color', ''), (string) themeOption('header.header_link_hover_color', ''), (string) themeOption('header.header_cta_bg_color', '')] as $__stAlt) {
                    if ($__stRgb($__stAlt) && !$__stClash($__stAlt)) { $__stBg = $__stAlt; $__stHover = $__stAlt; break; }
                }
            }
        @endphp
        --scroll-to-top-bg-color: {{ $__stBg }};
        --scroll-to-top-icon-color: {{ themeOption('scroll_to_top.scroll_to_top_icon_color', '#ffffff') }};
        --scroll-to-top-hover-bg-color: {{ $__stHover }};
        /* Tipografía del contenido */
        --content-heading-font: {!! themeOption('typography.content_heading_font', 'inherit') !!};
        --content-body-font: {!! themeOption('typography.content_body_font', 'inherit') !!};
        --content-text-color: {{ themeOption('typography.content_text_color', '#334155') }};
        --content-heading-color: {{ themeOption('typography.content_heading_color', '#0f172a') }};
        --content-link-color: {{ themeOption('typography.content_link_color', '#1d4ed8') }};
        @php
            $__typoScale = themeOption('typography.content_type_scale', 'normal');
            $__typoScales = [
                'compact' => ['h1' => '28px', 'h2' => '24px', 'h3' => '20px', 'h4' => '18px', 'h5' => '16px', 'h6' => '14px', 'body' => '15px', 'lh' => '1.6'],
                'normal'  => ['h1' => '36px', 'h2' => '28px', 'h3' => '24px', 'h4' => '20px', 'h5' => '18px', 'h6' => '16px', 'body' => '16px', 'lh' => '1.7'],
                'large'   => ['h1' => '48px', 'h2' => '36px', 'h3' => '28px', 'h4' => '24px', 'h5' => '20px', 'h6' => '18px', 'body' => '17px', 'lh' => '1.8'],
            ];
            $__ts = $__typoScales[$__typoScale] ?? $__typoScales['normal'];
        @endphp
        --content-h1-size: {{ $__ts['h1'] }};
        --content-h2-size: {{ $__ts['h2'] }};
        --content-h3-size: {{ $__ts['h3'] }};
        --content-h4-size: {{ $__ts['h4'] }};
        --content-h5-size: {{ $__ts['h5'] }};
        --content-h6-size: {{ $__ts['h6'] }};
        --content-body-size: {{ $__ts['body'] }};
        --content-line-height: {{ $__ts['lh'] }};
    }

    /* ===== Estilos del Header usando CSS Variables ===== */
    /* Logo texto */
    .header-logo span,
    .header-logo .site-title {
        color: var(--header-logo-text-color) !important;
        font-family: var(--header-logo-font) !important;
    }
    /* Sidebar mobile header: use sidebar-specific colors/fonts, not header colors */
    .musedock-sidebar-mobile-header .header-logo span {
        color: inherit !important;
        font-family: inherit !important;
    }

    /* Enlaces del menú de navegación */
    .main-navigation a,
    .header-menu a {
        color: var(--header-link-color) !important;
        font-family: var(--header-menu-font) !important;
        text-transform: var(--header-menu-text-transform) !important;
    }

    .main-navigation a:hover,
    .header-menu a:hover {
        color: var(--header-link-hover-color) !important;
    }

    /* ===== Estilos del Footer usando CSS Variables ===== */
    .footer-area,
    .footer-padding {
        background-color: var(--footer-bg-color) !important;
    }

    /* Textos del footer (excluyendo selectores de idioma) */
    .footer-area p,
    .footer-area .footer-pera p,
    .footer-copy-right p,
    .footer-bottom-area p {
        color: var(--footer-text-color) !important;
    }

    .footer-area span {
        color: var(--footer-text-color) !important;
    }

    /* Títulos del footer - tamaño uniforme */
    .footer-area h4,
    .footer-area .footer-tittle h4,
    .footer-tittle h4,
    .single-footer-caption h4,
    .footer-area .footer-heading,
    .footer-tittle .footer-heading,
    .single-footer-caption .footer-heading {
        color: var(--footer-heading-color) !important;
        font-size: 16px !important;
        font-weight: 600 !important;
        margin-bottom: 12px !important;
    }

    /* Enlaces del footer - SIN decoración */
    .footer-area a,
    .footer-tittle ul li a,
    .footer-area .footer-tittle a {
        color: var(--footer-link-color) !important;
        text-decoration: none !important;
    }

    .footer-area a:hover,
    .footer-tittle ul li a:hover,
    .footer-area .footer-tittle a:hover {
        color: var(--footer-link-hover-color) !important;
        text-decoration: none !important;
    }

    /* Mantener subrayado solo en enlace de cookies */
    .cookie-settings-link a,
    .cookie-settings-link button {
        text-decoration: underline !important;
    }

    /* Iconos sociales del footer */
    .footer-social a,
    .footer-social a i,
    .footer-area .footer-social a {
        color: var(--footer-icon-color) !important;
    }

    .footer-social a:hover,
    .footer-social a:hover i {
        color: var(--footer-link-hover-color) !important;
    }

    /* Línea divisoria del footer */
    .footer-border,
    .footer-bottom-area {
        border-top-color: var(--footer-border-color) !important;
    }

    .footer-border {
        border-top: 1px solid var(--footer-border-color) !important;
    }

    /* ===============================================
       BOTÓN VOLVER ARRIBA (SCROLL TO TOP)
       =============================================== */
    #scrollUp {
        background-color: var(--scroll-to-top-bg-color) !important;
        color: var(--scroll-to-top-icon-color) !important;
        text-decoration: none !important;
        border: none !important;
        border-radius: 50%;
        width: 50px;
        height: 50px;
        display: flex !important;
        align-items: center;
        justify-content: center;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        transition: all 0.3s ease;
    }

    #scrollUp:hover {
        background-color: var(--scroll-to-top-hover-bg-color) !important;
        transform: translateY(-3px);
        box-shadow: 0 6px 16px rgba(0,0,0,0.2);
    }

    #scrollUp i {
        color: var(--scroll-to-top-icon-color) !important;
        font-size: 18px;
    }

    /* ===============================================
       ESPACIADO PROFESIONAL DE CONTENIDO
       =============================================== */
    .page-content p, .page-body p, .content p, article p {
        margin-top: 0;
        margin-bottom: 1.2rem;
        line-height: 1.7;
    }
    /* Párrafos vacíos: preservar como salto de línea visible
       (antes se ocultaban con display:none lo cual eliminaba saltos que el usuario añadía en TinyMCE) */
    .page-content p:empty, .page-body p:empty, .content p:empty, article p:empty {
        min-height: 1.5em;
        margin-bottom: 1.2rem;
    }
    /* Editor spacing - preserved from TinyMCE (uses div to avoid p nesting issues) */
    .editor-spacing {
        display: block !important;
        height: 24px !important;
        min-height: 24px !important;
        margin: 0 !important;
        padding: 0 !important;
        visibility: visible !important;
    }
    .page-content h2, .page-body h2, .content h2, article h2 {
        margin-top: 2.5rem !important;
        margin-bottom: 1.25rem !important;
        font-weight: 700;
        line-height: 1.3;
    }
    .page-content h2:first-child, .page-body h2:first-child, .content h2:first-child {
        margin-top: 0 !important;
    }
    .page-content h3, .page-body h3, .content h3, article h3 {
        margin-top: 2rem !important;
        margin-bottom: 1rem !important;
        font-weight: 600;
        line-height: 1.4;
    }
    .page-content h3:first-child, .page-body h3:first-child, .content h3:first-child {
        margin-top: 0 !important;
    }
    .page-content hr, .page-body hr, .content hr, article hr {
        margin: 2rem 0 !important;
        border: 0 !important;
        border-top: 1px solid #aaa !important;
        height: 0 !important;
        opacity: 1 !important;
    }
    .page-content hr + h2, .page-body hr + h2, .content hr + h2,
    .page-content hr + h3, .page-body hr + h3, .content hr + h3 {
        margin-top: 1.5rem !important;
    }
    .page-content ul, .page-body ul, .content ul,
    .page-content ol, .page-body ol, .content ol, article ul, article ol {
        margin: 1.2rem 0 !important;
        padding-left: 2.5rem !important;
        list-style-position: outside !important;
    }
    .page-content ul, .page-body ul, .content ul, article ul {
        list-style-type: disc !important;
        list-style: disc !important;
    }
    .page-content ol, .page-body ol, .content ol, article ol {
        list-style-type: decimal !important;
        list-style: decimal !important;
    }
    .page-content li, .page-body li, .content li, article li {
        margin-bottom: 0.35rem !important;
        margin-left: 0 !important;
        padding-left: 0.5rem !important;
        line-height: 1.6;
        display: list-item !important;
        list-style-position: outside !important;
    }
    .page-content ul li, .page-body ul li, .content ul li, article ul li {
        list-style-type: disc !important;
    }
    .page-content ol li, .page-body ol li, .content ol li, article ol li {
        list-style-type: decimal !important;
    }
    .page-content li:last-child, .page-body li:last-child, .content li:last-child {
        margin-bottom: 0;
    }
    .page-content li p, .page-body li p, .content li p, article li p {
        margin: 0 !important;
    }
    .page-content strong, .page-body strong, .content strong {
        font-weight: 700;
        color: #333;
    }
    /* === ENLACES - Links tradicionales azules === */
    .page-content a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])), .page-body a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])), .content a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])), article a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])) {
        color: #0066cc !important;
        text-decoration: underline;
    }
    .page-content a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])):hover, .page-body a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])):hover, .content a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])):hover, article a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])):hover {
        color: #0052a3 !important;
        text-decoration: underline;
    }
    .page-content a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])):visited, .page-body a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])):visited, .content a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])):visited, article a:not(:where(.btn,[class*="btn-"],[class*="-btn"],.button,[role="button"],.md-cta-link,.element-button a,[style*="background"])):visited {
        color: #551a8b !important;
    }
    /* Enlaces que contienen imágenes: sin decoración ni color heredado */
    .page-content a:has(> img), .page-body a:has(> img), .content a:has(> img), article a:has(> img) {
        text-decoration: none !important;
        color: inherit !important;
        border: none !important;
    }
    .page-content a:has(> img):visited, .page-body a:has(> img):visited {
        color: inherit !important;
    }

    /* === EMBEDS DE VIDEO RESPONSIVE === */
    .page-content iframe, .page-body iframe, .content iframe, article iframe,
    .post-content iframe {
        max-width: 100%;
        border: 0;
    }
    .page-content iframe[src*="youtube"], .page-body iframe[src*="youtube"],
    .page-content iframe[src*="vimeo"], .page-body iframe[src*="vimeo"],
    .content iframe[src*="youtube"], .content iframe[src*="vimeo"],
    .post-content iframe[src*="youtube"], .post-content iframe[src*="vimeo"],
    article iframe[src*="youtube"], article iframe[src*="vimeo"] {
        width: 100%;
        aspect-ratio: 16 / 9;
        height: auto;
    }
    .page-content video, .page-body video, .content video, article video,
    .post-content video {
        max-width: 100%;
        height: auto;
    }

    /* === EVITAR BARRAS DE DESPLAZAMIENTO NO DESEADAS === */
    /* Prevenir scroll en Nice Select y todos sus componentes */
    .nice-select,
    .nice-select .list,
    .nice-select-dropdown {
        overflow: visible !important;
        overflow-y: visible !important;
        overflow-x: visible !important;
        max-height: none !important;
    }

    /* ====== NICE SELECT DROPDOWN — siempre neutro cuando se abre ====== */
    /* El dropdown abierto SIEMPRE es blanco con texto negro, independiente del tema */
    .nice-select .list,
    .nice-select .nice-select-dropdown,
    .nice-select-dropdown {
        background: #ffffff !important;
        color: #1f2937 !important;
        border: 1px solid #e5e7eb !important;
        box-shadow: 0 4px 16px rgba(0,0,0,0.12) !important;
        border-radius: 6px !important;
    }
    .nice-select .option,
    .nice-select .list li {
        color: #374151 !important;
        background: #fff !important;
    }
    .nice-select .option:hover,
    .nice-select .list li:hover {
        background: #f3f4f6 !important;
        color: #111827 !important;
    }
    .nice-select .option.selected,
    .nice-select .option.focus,
    .nice-select .list li.selected {
        color: #2563eb !important;
        font-weight: 600;
        background: #eff6ff !important;
    }

    /* Nice Select CERRADO en header: adaptar al header */
    .musedock-header .nice-select {
        color: var(--header-link-color, #333) !important;
        border-color: var(--header-link-color, rgba(255,255,255,0.3)) !important;
        background: transparent !important;
        border-radius: 6px !important;
    }
    .musedock-header .nice-select .current {
        color: var(--header-link-color, #333) !important;
    }
    .musedock-header .nice-select::after {
        border-color: var(--header-link-color, #333) transparent transparent transparent !important;
    }

    /* Nice Select CERRADO en footer: adaptar al footer */
    .footer-area .nice-select,
    footer .nice-select {
        color: var(--footer-text-color, #333) !important;
        border-color: var(--footer-text-color, rgba(0,0,0,0.2)) !important;
        background: transparent !important;
        border-radius: 6px !important;
    }
    .footer-area .nice-select .current,
    footer .nice-select .current {
        color: var(--footer-text-color, #333) !important;
    }
    .footer-area .nice-select::after,
    footer .nice-select::after {
        border-color: var(--footer-text-color, #333) transparent transparent transparent !important;
    }

    /* Forzar todos los divs del header y footer a no tener scroll */
    header, header *,
    .header-area, .header-area *,
    .main-header, .main-header *,
    .header-bottom, .header-bottom *,
    footer, footer *,
    .footer-area, .footer-area *,
    .footer-padding, .footer-padding *,
    .single-footer-caption, .single-footer-caption * {
        overflow: visible !important;
        overflow-y: visible !important;
        overflow-x: visible !important;
    }

    /* Excepción: permitir scroll solo en el menú móvil */
    .mobile-menu {
        overflow-y: auto !important;
    }

    /* Prevenir scroll en lang-dropdown */
    .lang-dropdown {
        overflow: visible !important;
    }

    /* Evitar doble scrollbar: SOLO html scrollea */
    html {
        overflow-x: hidden !important;
        overflow-y: auto !important;
    }

    body {
        overflow-x: hidden !important;
        overflow-y: visible !important;
    }

    /* Cuando el menú móvil está abierto, bloquear scroll del body */
    body.mobile-menu-open {
        overflow: hidden !important;
    }

    /* ===============================================
       ESTILOS PARA ELEMENT-HERO (sobrescribir módulo elements)
       =============================================== */
    /* Altura del Hero controlada por CSS (no inline) */
    .page-content-wrapper .page-body .element-hero,
    .page-body .element-hero,
    section.element-hero {
        min-height: unset !important;
    }

    /* Reducir espacio del divider que sigue al hero */
    .element-divider,
    .element-hero + .element-divider,
    .page-body > .element-hero + .element-divider {
        margin-top: 0 !important;
        padding-top: 0 !important;
    }
    </style>
	
    {{-- Modernizr retirado: ningún CSS/JS usa sus clases ni su API (tarea larga de ~340 ms en móvil).
         Solo se conserva su efecto útil: cambiar no-js → js en <html>. --}}
    <script>document.documentElement.className=document.documentElement.className.replace(/\bno-js\b/,'js');</script>

    {{-- Manifiesto web generado por sitio (ManifestController): nombre, icono y color al instalarlo en el móvil --}}
    <link rel="manifest" href="/site.webmanifest">
    <meta name="theme-color" content="{{ preg_match('/^#[0-9a-f]{3}([0-9a-f]{3})?$/i', (string) themeOption('topbar.topbar_bg_color', '')) ? themeOption('topbar.topbar_bg_color') : '#ffffff' }}">

<style>
body.mobile-menu-open {
    overflow: hidden;
}

html.mobile-menu-open {
    overflow: hidden !important;
}

/* ================================================ */
/* === Estilos para el Topbar (.header-top) === */
/* ================================================ */

.header-top {
    background-color: var(--topbar-bg-color, #111827);
    padding: 10px 0;
    color: var(--topbar-text-color, white);
    font-size: 14px;
    line-height: 1.5;
}

/* Topbar flex layout: contact | ticker | social */
.topbar-flex {
    display: flex;
    align-items: center;
    gap: 0;
}
.topbar-flex .header-info-left {
    flex-shrink: 0;
}
.topbar-flex .header-info-right {
    flex-shrink: 0;
    margin-left: auto;
}

/* Topbar inline ticker */
.topbar-ticker-zone {
    flex: 1;
    min-width: 0;
    display: flex;
    align-items: center;
    overflow: hidden;
    margin: 0 16px;
    border-left: 1px solid rgba(255,255,255,0.15);
    border-right: 1px solid rgba(255,255,255,0.15);
}
.topbar-ticker-label {
    background: rgba(255,255,255,0.13);
    color: var(--topbar-text-color, #fff);
    font-weight: 700;
    font-size: 0.68rem;
    padding: 4px 12px;
    white-space: nowrap;
    letter-spacing: 0.4px;
    text-transform: uppercase;
    flex-shrink: 0;
}
.topbar-ticker-marquee-wrap {
    flex: 1;
    overflow: hidden;
    position: relative;
    mask-image: linear-gradient(to right, transparent 0%, black 3%, black 97%, transparent 100%);
    -webkit-mask-image: linear-gradient(to right, transparent 0%, black 3%, black 97%, transparent 100%);
}
.topbar-ticker-marquee {
    display: flex;
    white-space: nowrap;
    animation: topbarTickerScroll 35s linear infinite;
}
.topbar-ticker-marquee:hover {
    animation-play-state: paused;
}
.topbar-ticker-item {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 2px 20px;
    font-size: 0.78rem;
    font-weight: 500;
    color: var(--topbar-text-color, #fff) !important;
    text-decoration: none !important;
    white-space: nowrap;
    flex-shrink: 0;
    opacity: 0.8;
}
.topbar-ticker-item:hover {
    opacity: 1;
}
.topbar-ticker-item i {
    color: var(--topbar-text-color, #fff);
    font-size: 0.28rem;
    opacity: 0.35;
}
@keyframes topbarTickerScroll {
    0% { transform: translateX(0); }
    100% { transform: translateX(-50%); }
}

/* Contenedor dentro del topbar (ya tiene estilos de Bootstrap) */
/* .header-top .container-fluid { ... } */

/* Fila dentro del topbar (ya tiene estilos de Bootstrap) */
/* .header-top .row { ... } */

/* --- Información Izquierda (Contacto) --- */
.header-info-left ul {
    list-style: none;       /* Quitar viñetas */
    padding: 0;             /* Quitar padding por defecto */
    margin: 0;              /* Quitar margen por defecto */
    display: flex;          /* Alinear elementos horizontalmente */
    align-items: center;    /* Centrar verticalmente los items */
    gap: 25px;              /* Espacio entre los elementos <li> (dirección, email, etc.) */
}

.header-info-left li {
    color: white;           /* Asegurar color blanco para el texto del <li> */
    display: flex;          /* Alinear icono y texto dentro del <li> */
    align-items: center;    /* Centrar verticalmente icono y texto */
}

.header-info-left li i {
    color: white;           /* Asegurar color blanco para el icono <i class="fas..."> */
    margin-right: 8px;      /* Espacio entre el icono y el texto */
    font-size: 1em;         /* Tamaño del icono similar al texto */
}

/* --- Información Derecha (Redes Sociales) --- */
/* .header-info-right tiene text-right de Bootstrap, pero el ul interno controla el final */

.header-info-right .header-social {
    list-style: none;       /* Quitar viñetas */
    padding: 0;             /* Quitar padding por defecto */
    margin: 0;              /* Quitar margen por defecto */
    /* Las clases d-flex y justify-content-end ya están en el HTML */
    gap: 18px;              /* Espacio entre los iconos sociales <li> */
}

.header-info-right .header-social li {
    /* No necesita estilos específicos si usamos gap en el ul */
}

.header-info-right .header-social a {
    color: var(--topbar-text-color, #fff);           /* Color blanco para el enlace (y el icono dentro) */
    text-decoration: none;  /* Quitar subrayado */
    display: inline-block;  /* Para que el hover funcione bien */
    transition: color 0.3s ease, opacity 0.3s ease; /* Transición suave para el hover */
}

.header-info-right .header-social a:hover {
    /* Mismo color del texto de la barra superior, algo atenuado: el color de hover del menú
       (pensado para la cabecera clara) dejaba el icono negro e invisible sobre la barra oscura */
    color: var(--topbar-text-color, #fff);
    opacity: .7;
}

.header-info-right .header-social a i {
   font-size: 1.1em;        /* Hacer los iconos sociales ligeramente más grandes */
   /* El color se hereda del 'a' */
}

/* ================================================ */
/* === Fin Estilos Topbar === */
/* ================================================ */

/* RESET Y FORZADO - Elimina estilos conflictivos (Opcional pero recomendado) */
.navbar-toggler,
.mobile-menu-toggle,
.mobile-menu-toggle-btn,
.mobile-toggle,
.navbar-toggle,
.hamburger-menu {
    display: none !important;
    visibility: hidden !important;
    opacity: 0 !important;
    pointer-events: none !important;
}

/* Estilos base del header */
.musedock-header {
    padding: 0;
    min-height: 80px;
    display: flex;
    align-items: center;
    position: relative;
    background-color: var(--header-bg-color, #f8f9fa); /* Color de fondo dinámico */
    border-bottom: 1px solid #eee; /* Borde sutil */
    z-index: 999; /* Asegura que esté sobre otro contenido */
}

/* Cuando no hay topbar, el header es mas alto para compensar */
.no-topbar .musedock-header {
    min-height: 90px;
}
.no-topbar .musedock-header.header-layout-logo-above,
.no-topbar .musedock-header.header-layout-logo-above-left {
    display: block !important;
    padding: 0;
    min-height: auto !important;
}
/* Asegurar que las filas del layout logo-above ocupen todo el ancho */
.musedock-header.header-layout-logo-above .header-logo-above-brand,
.musedock-header.header-layout-logo-above-left .header-logo-above-brand,
.musedock-header.header-layout-logo-above .header-logo-above-nav,
.musedock-header.header-layout-logo-above-left .header-logo-above-nav {
    width: 100%;
}

/* Logo-above brand row: 3-column layout for logo centered + social right */
.logo-above-brand-row {
    display: flex;
    align-items: center;
    min-height: 80px;
}
.logo-above-brand-side {
    flex: 1;
    min-width: 0;
    align-self: center;
}
.logo-above-brand-center {
    flex: 0 0 auto;
    display: flex;
    justify-content: center;
    align-self: center;
}
.logo-above-brand-right {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    align-self: center;
    gap: 10px;
}
.header-search-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 34px;
    height: 34px;
    color: var(--header-link-color, #333);
    font-size: 15px;
    text-decoration: none;
    transition: color 0.2s;
}
.header-search-icon:hover {
    color: var(--header-link-hover-color, #111827);
}
.logo-above-brand-left {
    /* empty spacer for balance (centered layout) */
}
.logo-above-brand-left-logo {
    flex: 1;
    min-width: 0;
}

/* Logo-above nav bar: menu left, actions right */
.header-logo-above-nav-inner {
    display: flex;
    align-items: center;
    justify-content: space-between;
}
.logo-above-nav-left {
    flex: 1;
    min-width: 0;
}
.header-layout-logo-above .logo-above-nav-left,
.header-layout-logo-above-left .logo-above-nav-left {
    text-align: left;
}
.header-layout-logo-above .logo-above-nav-left .main-navigation,
.header-layout-logo-above-left .logo-above-nav-left .main-navigation {
    display: flex;
    justify-content: flex-start;
}
.header-layout-logo-above .logo-above-nav-left .main-navigation ul,
.header-layout-logo-above-left .logo-above-nav-left .main-navigation ul {
    justify-content: flex-start !important;
}

/* Header inline search input */
.header-inline-search {
    display: flex;
    align-items: center;
    border: 1px solid #ddd;
    border-radius: 4px;
    overflow: hidden;
    background: #fff;
    height: 32px;
}
.header-inline-search input {
    border: none;
    padding: 4px 10px;
    font-size: 0.8rem;
    outline: none;
    background: transparent;
    font-family: inherit;
    color: #333;
    width: 140px;
}
.header-inline-search input::placeholder { color: #aaa; }
.header-inline-search button {
    border: none;
    background: transparent;
    color: #888;
    padding: 4px 10px;
    cursor: pointer;
    font-size: 0.8rem;
}
.header-inline-search button:hover { color: #333; }

@media (max-width: 991px) {
    .logo-above-brand-row { justify-content: center; }
    /* Logo-above-left: keep space-between on mobile (logo left, hamburger right) */
    .header-layout-logo-above-left .logo-above-brand-row { justify-content: space-between !important; }
    .logo-above-brand-side { display: none; }
    .header-inline-search { display: none; }
}

/* ============================================================
   LAYOUT SIDEBAR: Portfolio/personal — fixed sidebar left
   Uses CSS variables so any tenant can customize colors
   ============================================================ */

/* --- Fixed dark background column behind sidebar --- */
body.layout-sidebar { background: var(--header-bg-color, #292929) !important; }
body.layout-sidebar::before {
    content: ""; position: fixed; top: 0; left: 0;
    width: calc(15% + 280px); height: 100%;
    background: var(--header-bg-color, #292929); z-index: 999;
}
body.layout-sidebar::after {
    content: ""; position: fixed; top: 0; left: 0;
    width: calc(15% + 280px); height: 100%;
    background: #000; opacity: 0.3; z-index: 999;
}

/* --- Sidebar nav: fixed, positioned inside the dark column --- */
.musedock-sidebar-nav {
    position: fixed !important; top: 50px; left: 15%;
    width: 280px !important; height: auto !important;
    max-height: calc(100vh - 80px);
    background: var(--header-bg-color, #292929) !important;
    z-index: 1000 !important; overflow-y: auto; overflow-x: visible;
}
.sidebar-nav-inner {
    width: 100%; display: flex; flex-direction: column;
    position: relative; min-height: 100%;
}
/* Yellow line on top */
.sidebar-nav-inner::before {
    content: ""; display: block; height: 4px;
    background: var(--header-link-hover-color, #f1c311);
    flex-shrink: 0;
}

/* --- Logo holder: dashed border, centered --- */
.sidebar-nav-brand {
    margin: 30px 20px !important;
    border: 1px dashed rgba(255,255,255,0.35) !important;
    background: rgba(255,255,255,0.03) !important;
    overflow: hidden;
}
.sidebar-nav-brand-link {
    text-decoration: none !important;
    display: block;
    padding: 25px 15px;
    text-align: center;
}
.sidebar-nav-brand-centered { margin-top: auto !important; margin-bottom: auto !important; }
.sidebar-nav-logo { max-height: 80px; max-width: 100%; width: auto; margin: 0 auto; display: block; object-fit: contain; }
.sidebar-nav-title {
    display: block; margin-top: 10px; font-weight: 300;
    text-align: center; line-height: 1.25;
    color: var(--header-link-hover-color, #f1c311);
}
.sidebar-nav-subtitle {
    display: block; margin-top: 4px;
    text-align: center; font-weight: 300;
    color: var(--header-link-color, #999);
    opacity: 0.65; letter-spacing: 0.5px;
}

/* --- Navigation items --- */
.sidebar-nav-menu { flex: 1; padding: 0 !important; }
.sidebar-nav-list { list-style: none; padding: 0; margin: 0; width: 100%; }
.sidebar-nav-item {
    background: rgba(255,255,255,0.08) !important;
    border-bottom: 1px solid rgba(255,255,255,0.12) !important;
    border-left: none !important; position: relative;
}
.sidebar-nav-item:first-child { border-top: 1px solid rgba(255,255,255,0.12) !important; }
/* Active indicator bar */
.sidebar-nav-item::before {
    content: ""; position: absolute; top: 0; left: 0;
    width: 4px; height: 0; background: var(--header-link-hover-color, #f1c311);
    transition: height 0.2s ease; z-index: 2;
}
.sidebar-nav-item:hover::before, .sidebar-nav-item.active::before { height: 100%; }
.sidebar-nav-link {
    display: block !important; padding: 14px 10px 14px 40px !important;
    color: var(--header-link-color, #fff) !important; text-decoration: none !important;
    font-size: 12px !important; font-weight: 600 !important;
    text-transform: uppercase !important; letter-spacing: 1px !important;
    font-family: var(--header-menu-font, inherit) !important;
    transition: color 0.1s linear !important;
}
.sidebar-nav-link:hover { color: rgba(255,255,255,0.6) !important; background: none !important; }

/* --- Submenu popup --- */
.sidebar-nav-item .sidebar-nav-submenu { display: none; }
.sidebar-nav-item:hover > .sidebar-nav-submenu { display: block; }
.sidebar-nav-submenu {
    position: absolute !important; top: 0 !important; left: 100% !important;
    width: 200px !important; background: var(--header-bg-color, #333) !important;
    padding: 20px 0 !important; margin: 0 !important;
    border-right: 4px solid var(--header-link-hover-color, #f1c311) !important;
    z-index: 1000 !important; list-style: none;
    box-shadow: 5px 5px 15px rgba(0,0,0,0.3);
}
.sidebar-nav-submenu .sidebar-nav-item {
    background: none !important; border: none !important; padding: 8px 20px !important;
}
.sidebar-nav-submenu .sidebar-nav-item::before { display: none !important; }
/* El panel lateral tenía overflow-y:auto y recortaba el desplegable (left:100%).
   Con altura de pantalla suficiente se deja visible; en pantallas bajas sigue con scroll. */
@media (min-height: 640px) {
    .musedock-sidebar-nav { overflow: visible !important; max-height: none !important; }
}
.sidebar-nav-submenu .sidebar-nav-link {
    font-size: 11px !important; padding: 0 0 10px 0 !important;
    text-transform: none !important; border-bottom: 1px dashed rgba(255,255,255,0.15) !important;
    letter-spacing: 0 !important; font-weight: 400 !important;
}

/* --- Sidebar footer --- */
.sidebar-nav-footer {
    padding: 15px 25px 20px;
    border-top: 1px solid rgba(128,128,128,0.15) !important;
    background: rgba(0,0,0,0.06);
    margin-top: auto;
}
.sidebar-nav-lang-select {
    width: 100%; padding: 8px 10px;
    border: 1px solid rgba(128,128,128,0.25);
    background: transparent;
    color: var(--header-link-color, #ccc);
    border-radius: 4px;
    font-size: 0.85rem; margin-bottom: 10px;
    outline: none;
    -webkit-appearance: none;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 12 12'%3E%3Cpath fill='%23999' d='M6 8L1 3h10z'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 10px center;
    padding-right: 30px;
}
.sidebar-nav-lang-select:focus {
    border-color: rgba(128,128,128,0.4);
    box-shadow: 0 0 0 2px rgba(128,128,128,0.1);
}
.sidebar-nav-lang-select option {
    background: #fff;
    color: #333;
}
.sidebar-nav-cta {
    display: block; padding: 10px 15px;
    background: var(--header-cta-bg-color, #f1c311);
    color: var(--header-cta-text-color, #fff) !important;
    text-align: center; text-decoration: none !important;
    border-radius: 4px; font-weight: 600; font-size: 0.85rem;
    transition: opacity 0.2s;
}
.sidebar-nav-cta:hover { opacity: 0.9; }

/* --- Content area: 85% width, shifted right --- */
.sidebar-layout-content {
    float: right !important; margin-left: 0 !important;
    width: 85% !important; padding-left: 280px !important;
    position: relative; z-index: 1; min-height: 100vh;
    box-sizing: border-box; display: flex; flex-direction: column;
}
.sidebar-layout-content main { flex: 1; background: #fff; }
.sidebar-layout-content main .container { max-width: 980px; }
.sidebar-layout-content .footer-sidebar-layout { margin-top: auto; }
.sidebar-layout-content .footer-sidebar-layout .container { max-width: 980px; }

/* Hide mobile header on desktop */
.layout-sidebar .musedock-sidebar-mobile-header { display: none !important; }
/* Mobile header style for sidebar layout */
.musedock-sidebar-mobile-header {
    background: var(--header-bg-color, #292929);
    border-bottom: 3px solid var(--header-link-hover-color, #f1c311);
    padding: 10px 0;
    position: sticky; top: 0; z-index: 999;
}
.musedock-sidebar-mobile-header .menu-toggle { display: block !important; }
.musedock-sidebar-mobile-header .menu-toggle span { background: var(--header-link-color, #ccc); }

/* --- Footer sidebar layout --- */
.footer-sidebar-layout {
    background: var(--footer-bg-color, #292929) !important;
    border-bottom: 5px solid var(--header-link-hover-color, #f1c311);
}
.footer-sidebar-main { padding: 70px 50px 20px !important; }
.footer-sidebar-heading {
    font-size: 12px !important; font-weight: 700 !important;
    text-transform: uppercase !important; letter-spacing: 1px !important;
    color: var(--footer-heading-color, #fff) !important;
    margin-bottom: 45px !important; padding-bottom: 10px !important;
    position: relative !important;
}
.footer-sidebar-heading::after {
    content: ""; position: absolute; bottom: -10px; left: 0;
    width: 100%; height: 1px; background: rgba(255,255,255,0.15);
}
.footer-sidebar-accent {
    position: absolute !important; bottom: -9px !important; left: 0 !important;
    width: 30px !important; height: 4px !important; margin-top: 0 !important; z-index: 1;
}
.footer-sidebar-text { color: var(--footer-text-color, #fff) !important; font-size: 12px; }
.footer-sidebar-contact-list { list-style: none; padding: 0; margin: 0; }
.footer-sidebar-contact-list li {
    color: var(--footer-text-color, #aaa); padding: 6px 0; font-size: 0.85rem;
}
.footer-sidebar-menu {
    list-style: none; padding: 0; margin: 0;
    column-count: 2; column-gap: 20px;
}
.footer-sidebar-menu li {
    margin-bottom: 8px; position: relative; padding-left: 10px;
}
.footer-sidebar-menu li::before {
    content: ""; position: absolute; top: 50%; left: 0; margin-top: -1px;
    width: 5px; height: 1px; background: var(--header-link-hover-color, #f1c311);
}
.footer-sidebar-menu a {
    color: var(--footer-link-color, #eee) !important;
    text-decoration: none !important; font-size: 12px; font-weight: 700;
}
.footer-sidebar-menu a::before { content: "" !important; }
.footer-sidebar-menu a:hover { color: var(--footer-link-hover-color, #f1c311) !important; }
.footer-sidebar-copyright {
    background: rgba(255,255,255,0.05) !important; border-top: none !important; padding: 0;
}
.footer-sidebar-copyright p {
    font-size: 10px !important; letter-spacing: 1px; font-weight: 600;
    color: rgba(255,255,255,0.6) !important;
}
.footer-sidebar-social { display: flex; gap: 15px; }
.footer-sidebar-social a {
    color: var(--footer-icon-color, #fff) !important;
    text-decoration: none !important; font-size: 12px; transition: color 0.2s;
}
.footer-sidebar-social a:hover { color: var(--footer-link-hover-color, #f1c311) !important; }

/* Scroll-to-top */
body.layout-sidebar #scrollUp { border-radius: 0 !important; }

/* --- Responsive: hide sidebar, show mobile header --- */
@media (max-width: 991px) {
    body.layout-sidebar::before, body.layout-sidebar::after { display: none !important; }
    .musedock-sidebar-nav { display: none !important; }
    .layout-sidebar .musedock-sidebar-mobile-header { display: flex !important; }
    .sidebar-layout-content {
        margin-left: 0 !important; width: 100% !important;
        float: none !important; padding-left: 0 !important;
    }
}
body.layout-sidebar .header-top { display: none !important; }

/* ============================================================
   LAYOUT BANNER: Logo with accent flag + menu right
   The logo text aligns with page content; the flag extends left
   ============================================================ */
.header-layout-banner {
    display: block !important;
    min-height: auto !important;
    padding: 0 !important;
    background: var(--header-bg-color, #fff) !important;
    position: relative;
    overflow: visible;
}
.header-banner-wrap {
    display: flex;
    align-items: stretch;
    max-width: 1140px;
    margin: 0 auto;
    padding: 0 12px;
    position: relative;
    z-index: 1;
}
/* Logo banner — sits on top of the accent bar */
.header-banner-logo {
    display: flex;
    align-items: center;
    flex-shrink: 0;
    position: relative;
    z-index: 2;
    background: var(--header-cta-bg-color, #f3595b);
}
/* Flag extends LEFT from the logo to the edge of screen */
.header-banner-logo::before {
    content: "";
    position: absolute;
    top: 0; bottom: 0;
    right: 100%;
    width: 100vw;
    background: var(--header-cta-bg-color, #f3595b);
}
.header-banner-logo-inner {
    padding: 18px 50px 18px 0;
    margin-left: -6px;
    position: relative;
    z-index: 1;
}
.header-banner-link {
    text-decoration: none !important;
    display: flex;
    align-items: center;
    gap: 15px;
}
.header-banner-logo-img {
    max-height: var(--header-logo-max-height, 50px);
    width: auto;
}
.header-banner-text { }
.header-banner-title {
    font-size: 2.2rem;
    font-weight: 300;
    color: var(--header-cta-text-color, #fff) !important;
    margin: 0;
    line-height: 1.1;
    text-transform: uppercase;
    letter-spacing: 1px;
}
.header-banner-subtitle {
    font-size: 0.6rem;
    color: var(--header-cta-text-color, #fff) !important;
    opacity: 0.9;
    margin: 6px 0 0;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    font-weight: 300;
    line-height: 1.3;
}
/* Dropdown arrow for menu items with children */
.header-layout-banner .main-navigation li:has(> .submenu) > a::after {
    content: " \25BE";
    font-size: 0.7em;
    margin-left: 4px;
    opacity: 0.6;
}
/* Right side: two rows — social icons float above, menu area matches banner height */
.header-banner-right {
    flex: 1;
    position: relative;
    background: var(--header-bg-color, #fff);
}
/* Social icons — absolutely positioned above the banner, flush to top */
.header-banner-social {
    position: absolute;
    top: -44px;
    right: 0;
    display: flex;
    gap: 0;
    z-index: 5;
}
.header-banner-social a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    color: #bbb !important;
    text-decoration: none !important;
    border: 1px solid #ddd;
    border-right: none;
    border-top: none;
    font-size: 18px;
    transition: color 0.2s, background 0.2s;
}
.header-banner-social a:last-child { border-right: 1px solid #ddd; }
.header-banner-social a:hover {
    color: var(--header-link-hover-color, #f3595b) !important;
    background: #f8f8f8;
}
/* Top line — extends full width above the banner */
.header-layout-banner::after {
    content: "";
    position: absolute;
    top: 0; left: 0; right: 0;
    height: 1px;
    background: #eee;
    z-index: 4;
}
/* Menu row — fills the full height of the banner, bottom line */
.header-banner-nav-row {
    display: flex;
    align-items: center;
    height: 100%;
    border-bottom: 1px solid #eee;
    padding: 0 0 0 25px;
}
.header-layout-banner .header-menu {
    flex: 1;
}
.header-layout-banner .main-navigation ul {
    justify-content: flex-start;
    gap: 30px;
}
/* Space above header for the social icons — flush to browser top */
.header-layout-banner {
    margin-top: 44px;
}
/* Remove any body/html margin that creates gap at top */
body:has(.header-layout-banner) { padding-top: 0 !important; margin-top: 0 !important; }
body:has(.header-layout-banner) .header-top:not(.md-topbar-visible) { display: none !important; }
body .header-top.md-topbar-visible {display:block!important;padding:14px 0!important;}
body .header-top.md-topbar-visible .topbar-flex {display:flex!important;align-items:center;justify-content:space-between;gap:14px;padding:0!important;}
body .header-top.md-topbar-visible .header-info-left {display:flex!important;align-items:center;min-width:0;}
body .header-top.md-topbar-visible .header-info-right {display:flex!important;margin-left:auto;flex-shrink:0;}
body .header-top.md-topbar-visible .header-social {display:flex!important;visibility:visible!important;}
/* A real utility bar replaces the banner's old reserved social-icon gap. */
body:has(.header-top.md-topbar-visible) .header-layout-banner {margin-top:0!important;}
body .header-top.md-topbar-visible {border-bottom:0!important;}


.header-layout-banner .main-navigation ul { gap: 30px; }
.header-layout-banner .main-navigation a {
    font-size: 13px !important;
    font-weight: 600 !important;
    text-transform: uppercase !important;
    letter-spacing: 0.5px !important;
    color: var(--header-link-color, #666) !important;
}
.header-layout-banner .main-navigation a:hover {
    color: var(--header-link-hover-color, #f3595b) !important;
}

/* Responsive */
@media (max-width: 1199px) {
    .header-banner-logo-inner { padding-left: 15px; }
}
@media (max-width: 991px) {
    .header-banner-wrap { flex-wrap: wrap; }
    .header-banner-logo { width: 100%; }
    .header-banner-logo::before { width: 50vw; }
    .header-banner-logo::after {
        content: "";
        position: absolute;
        top: 0; bottom: 0;
        left: 100%;
        width: 100vw;
        background: var(--header-cta-bg-color, #f3595b);
    }
    .header-banner-logo-inner { padding-left: 20px; }
    .header-banner-right { padding: 10px 15px; width: 100%; }
    .header-layout-banner .header-menu { display: none; }
    .header-layout-banner .menu-toggle {
        display: block;
        margin-left: auto;
    }
    .header-layout-banner .header-banner-nav-row {
        display: flex;
        justify-content: flex-end;
        width: 100%;
    }
    .header-layout-banner .header-actions {
        margin-left: auto;
    }
}
@media (max-width: 575px) {
    .header-banner-title { font-size: 1.4rem; }
    .header-banner-logo-inner { padding: 12px 20px; }
    .header-banner-subtitle { font-size: 0.55rem; }
}

/* === LAYOUT BOXED: header/footer contenido alineado al contenido de pagina === */
/* En boxed, tanto header, footer como contenido comparten el mismo max-width */
body.header-boxed .musedock-header > .container,
body.header-boxed .musedock-header .container,
body.header-boxed .header-top > .container,
body.header-boxed .header-top > .container-fluid {
    max-width: var(--content-max-width, 1140px) !important;
    margin: 0 auto !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
}
body.footer-boxed .footer-area > .container,
body.footer-boxed .footer-bottom-area > .container,
body.footer-boxed .footer-minimal-copyright > .container,
body.footer-boxed .footer-minimal-legal > .container {
    max-width: var(--content-max-width, 1140px) !important;
    margin: 0 auto !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
}
/* En boxed, la capa interna del header no añade margen: logo y menú alineados con el contenido */
body.header-boxed .musedock-header .header-container {
    max-width: none !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
}
/* El contenido de pagina tambien se limita al mismo ancho en modo boxed */
body.header-boxed main > .container:not(.has-full-width-slider):not(:has(.festival-inner-hero)):not(:has(.element-hero.full-width)),
body.header-boxed main > .container-fluid:not(.has-full-width-slider):not(:has(.festival-inner-hero)):not(:has(.element-hero.full-width)) {
    max-width: var(--content-max-width, 1140px) !important;
    margin: 0 auto !important;
    padding-left: 0 !important;
    padding-right: 0 !important;
}

/* === RESPONSIVE PADDING — prevent content touching edges === */
@media (max-width: 1199px) {
    body.header-boxed .musedock-header > .container,
    body.header-boxed .musedock-header .container,
    body.header-boxed .header-top > .container,
    body.header-boxed .header-top > .container-fluid,
    body.footer-boxed .footer-area > .container,
    body.footer-boxed .footer-bottom-area > .container,
    body.footer-boxed .footer-minimal-copyright > .container,
    body.footer-boxed .footer-minimal-legal > .container,
    body.header-boxed main > .container:not(.has-full-width-slider):not(:has(.festival-inner-hero)):not(:has(.element-hero.full-width)),
    body.header-boxed main > .container-fluid:not(.has-full-width-slider):not(:has(.festival-inner-hero)):not(:has(.element-hero.full-width)),
    .sidebar-layout-content main .container,
    .sidebar-layout-content .footer-sidebar-layout .container,
    .musedock-sidebar-mobile-header .container,
    .film-carousel-container {
        padding-left: 20px !important;
        padding-right: 20px !important;
    }
}
@media (max-width: 767px) {
    body.header-boxed .musedock-header > .container,
    body.header-boxed .musedock-header .container,
    body.header-boxed .header-top > .container,
    body.header-boxed .header-top > .container-fluid,
    body.footer-boxed .footer-area > .container,
    body.footer-boxed .footer-bottom-area > .container,
    body.footer-boxed .footer-minimal-copyright > .container,
    body.footer-boxed .footer-minimal-legal > .container,
    body.header-boxed main > .container:not(.has-full-width-slider):not(:has(.festival-inner-hero)):not(:has(.element-hero.full-width)),
    body.header-boxed main > .container-fluid:not(.has-full-width-slider):not(:has(.festival-inner-hero)):not(:has(.element-hero.full-width)),
    .sidebar-layout-content main .container,
    .sidebar-layout-content .footer-sidebar-layout .container,
    .musedock-sidebar-mobile-header .container,
    .footer-sidebar-main,
    .film-carousel-container,
    .container, .container-fluid {
        padding-left: 15px !important;
        padding-right: 15px !important;
    }
}

/* Contenedor principal dentro del header */
/* Usa 1320px y padding 2rem para alinear con Hero y Highlight */
.container-fluid { /* O tu clase de contenedor principal (.container) */
    max-width: 1320px; /* Alineado con Hero y Highlight */
    margin: 0 auto;
    padding: 0 2rem; /* Alineado con Hero y Highlight (32px) */
}

/* Contenedor Flex para alinear Logo (izquierda) y Contenido Derecho (derecha) */
.header-container {
    display: flex;
    align-items: center;
    justify-content: space-between; /* Separa logo y contenido derecho */
    width: 100%;
}

/* Logo */
.header-logo {
    flex: 0 0 auto; /* No crece, no se encoge, tamaño basado en contenido */
    margin-right: 20px; /* Espacio entre logo y el resto del contenido derecho */
}

.header-logo img {
    max-height: var(--header-logo-max-height, 45px); /* Controlable desde apariencia */
    display: block; /* Evita espacio extra debajo de la imagen */
}

/* Contenedor para agrupar Menu + Acciones en el lado derecho */
.header-right-content {
    display: flex;
    align-items: center;
    /* Espacio entre el menú y el bloque de acciones */
    gap: 25px; /* Ajusta este valor para acercar/alejar menú y acciones */
}

/* Menú principal (contenedor de la navegación) */
.header-menu {
    /* No necesita flex aquí si solo contiene la nav */
    /* margin-right: auto; <- Esto lo alejaría de las acciones, lo quitamos */
}

/* Estilos de la navegación principal (ul, li, a) */
.main-navigation {
    margin: 0;
    padding: 0;
}

.main-navigation ul {
    display: flex;
    list-style: none;
    margin: 0;
    padding: 0;
    /* Espacio entre los ítems del menú */
    gap: 20px; /* Ajusta el espacio entre elementos li */
}

.main-navigation li {
    margin: 0; /* El gap se encarga del espaciado */
    position: relative; /* Para posicionar submenús */
}

.main-navigation a {
    color: #333;
    text-decoration: none;
    font-size: 15px;
    font-weight: 500;
    padding: 5px 0; /* Padding vertical para el área de click */
    display: block;
    transition: color 0.3s ease;
    white-space: nowrap; /* Evita que textos largos del menú se partan */
}

.main-navigation a:hover {
    color: var(--header-link-hover-color, #111827);
}

/* Estilos básicos para submenús desplegables */
.main-navigation .submenu {
    display: none;
    position: absolute;
    top: 100%;
    left: 0;
    background-color: var(--header-bg-color, #fff);
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    min-width: 200px;
    z-index: 1000;
    list-style: none;
    padding: 6px 0;
    border-radius: 6px;
    border: none;
    box-shadow: 0 8px 24px rgba(0,0,0,0.15);
    overflow: hidden;
}
/* El desplegable usa el color de fondo de la cabecera (sin capa oscura encima) */
.main-navigation .submenu::before {
    display: none;
}
.main-navigation li:hover > .submenu {
    display: block;
}
/* Dropdown arrow indicator for items with children */
.main-navigation > ul > li:has(> .submenu) > a::after {
    content: " \25BE";
    font-size: 0.65em;
    margin-left: 4px;
    opacity: 0.5;
}
.main-navigation .submenu li {
    margin: 0;
    position: relative;
    z-index: 1;
    /* línea sutil entre elementos, del color del texto del menú */
    border-bottom: 1px solid rgba(128,128,128,0.22);
    border-bottom-color: color-mix(in srgb, var(--header-link-color, #333) 14%, transparent);
}
.main-navigation .submenu li:last-child {
    border-bottom: 0;
}
.main-navigation .submenu a {
    padding: 10px 18px;
    font-size: 13px;
    white-space: nowrap;
    color: var(--header-link-color, #fff);
    transition: background 0.15s, color 0.15s;
    display: block;
}
.main-navigation .submenu a:hover {
    background: rgba(128,128,128,0.10);
    color: var(--header-link-hover-color, #111827);
}
/* Nested submenus (sub-sub) */
.main-navigation .submenu .submenu {
    top: 0;
    left: 100%;
    margin-top: -6px;
}

/* Contenedor de las acciones (botón + idiomas + toggle) */
.header-actions {
    display: flex;
    align-items: center;
    gap: 15px;
}

/* Header social icons */
.header-social-icons {
    display: flex;
    align-items: center;
    gap: 4px;
}
.header-social-icons a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    color: var(--header-link-color, #333);
    font-size: 14px;
    text-decoration: none;
    border-radius: 50%;
    transition: color 0.2s, background 0.2s;
}
.header-social-icons a:hover {
    color: var(--header-link-hover-color, #111827);
    background: rgba(0,0,0,0.04);
}

/* Header clock/date */
.header-clock {
    white-space: nowrap;
}
.header-clock-display {
    font-size: 0.82rem;
    color: var(--header-link-color, #555);
    font-weight: 400;
    letter-spacing: 0.01em;
}

@media (max-width: 991px) {
    .header-social-icons,
    .header-clock { display: none; }
}

/* Botón de acción principal (Ej: Inscríbete) */
.header-btn {
    display: inline-block;
    padding: 8px 20px; /* Tamaño del botón */
    background-color: var(--header-cta-bg-color, #111827); /* Color dinámico */
    color: var(--header-cta-text-color, #fff) !important; /* Color texto dinámico */
    text-decoration: none !important; /* Quitar subrayado */
    border-radius: 4px;
    font-size: 14px;
    font-weight: 500;
    transition: background-color 0.3s ease;
    white-space: nowrap; /* Evitar que el texto se parta */
    border: none; /* Asegurar que no tenga borde por defecto */
    cursor: pointer;
}

.header-btn:hover {
    background-color: var(--header-cta-hover-color, #374151); /* Color hover dinámico */
    color: var(--header-cta-text-color, #fff) !important;
}

/* Selector de idioma de escritorio */
.lang-select {
    position: relative; /* Para posicionar el dropdown */
}

/* Selector de idioma neutro compartido por las cabeceras modulares. */
.lang-select .lang-btn {
    display: inline-flex; align-items: center; gap: 7px;
    border: 1px solid color-mix(in srgb, currentColor 22%, transparent);
    background: transparent; padding: 7px 28px 7px 10px;
    border-radius: 8px; cursor: pointer; position: relative;
    min-width: 84px; min-height: 38px; text-align: left;
    font-family: inherit; font-size: 13px; font-weight: 500; line-height: 1.4;
    color: var(--header-link-color, #374151); opacity: 1;
    transition: background-color .15s ease;
}
footer .lang-select .lang-btn, .footer-area .lang-select .lang-btn { color: var(--footer-text-color, #374151); }
/* Hueco fijo para la flecha (::after, a la derecha): ningún CSS de tenant debe poder pisarlo y montar la flecha sobre el texto. */
html body .lang-select .lang-btn { padding-right: 32px !important; }
.lang-select .lang-btn::before {
    content: ''; display: inline-block; width: 16px; height: 16px; flex-shrink: 0;
    background: currentColor;
    mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='black' stroke-width='1.6'%3E%3Ccircle cx='12' cy='12' r='9'/%3E%3Cellipse cx='12' cy='12' rx='4' ry='9'/%3E%3Cpath d='M3 12h18'/%3E%3C/svg%3E") center / contain no-repeat;
}
.lang-select .lang-btn::after {
    content: ''; position: absolute; right: 11px; top: 50%; width: 6px; height: 6px;
    border: 0; border-right: 1.5px solid currentColor; border-bottom: 1.5px solid currentColor;
    transform: translateY(-70%) rotate(45deg); pointer-events: none;
}
.lang-select .lang-btn:hover { background: color-mix(in srgb, currentColor 5%, transparent); }
.lang-select .lang-btn:focus-visible { outline: 2px solid currentColor; outline-offset: 3px; }
.lang-select .lang-dropdown {
    position: absolute; top: calc(100% + 6px); right: 0; left: auto;
    min-width: 148px; max-width: calc(100vw - 24px); background: #fff !important;
    color: #374151 !important; border: 1px solid #e5e7eb !important;
    border-radius: 8px; box-shadow: 0 6px 20px rgba(15,23,42,.09) !important;
    z-index: 1000; display: none; padding: 4px; overflow: hidden !important;
}
.lang-select .lang-option {
    display: flex; align-items: center; justify-content: space-between; gap: 16px;
    padding: 9px 10px; min-height: 38px; border-radius: 5px; text-decoration: none;
    color: #374151 !important; background: transparent !important;
    font-size: 14px; white-space: nowrap; text-align: left; line-height: 1.4;
    transition: background-color .15s ease;
}
/* El desplegable siempre es blanco: sus opciones no heredan el color de los enlaces de la zona
   (en el pie, «.footer-area .footer-tittle a» con !important las dejaba gris claro sobre blanco). */
.lang-select .lang-dropdown .lang-option,
.footer-area .lang-select .lang-dropdown .lang-option { color: #374151 !important; -webkit-text-fill-color: #374151; }
.lang-select .lang-option.active,
.lang-select .lang-dropdown .lang-option.active,
.footer-area .lang-select .lang-dropdown .lang-option.active { color: #111827 !important; -webkit-text-fill-color: #111827; font-weight: 600; }
.lang-select .lang-option.active::after { content: '\2713'; font-size: 14px; }
.lang-select .lang-option:hover, .lang-select .lang-option:focus-visible,
.footer-area .lang-select .lang-dropdown .lang-option:hover,
.footer-area .lang-select .lang-dropdown .lang-option:focus-visible { background: #f3f4f6 !important; color: #111827 !important; -webkit-text-fill-color: #111827; }
@media(prefers-reduced-motion: reduce) { .lang-select .lang-btn, .lang-select .lang-option { transition: none; } }

.footer-language-select .lang-dropdown { top: auto; bottom: calc(100% + 6px); left: 0; right: auto; }

/* Botón "Hamburguesa" para menú móvil */
.menu-toggle {
    display: none; /* Oculto en escritorio por defecto */
    border: none;
    background: transparent;
    width: 28px;
    height: 22px; /* Altura total basada en las barras y espacios */
    position: relative;
    cursor: pointer;
    padding: 0; /* Quitar padding por defecto de button */
    margin-left: 5px; /* Pequeño margen si está muy pegado al idioma */
}

.menu-toggle span {
    display: block;
    position: absolute;
    height: 3px; /* Grosor de las barras */
    width: 100%;
    background: #333; /* Color de las barras */
    border-radius: 3px;
    opacity: 1;
    left: 0;
    transform: rotate(0deg);
    transition: .25s ease-in-out;
}
/* Posición de cada barra */
.menu-toggle span:nth-child(1) { top: 0px; }
.menu-toggle span:nth-child(2) { top: 9px; } /* (altura barra + espacio) */
.menu-toggle span:nth-child(3) { top: 18px; } /* (altura barra + espacio) * 2 */


/* --- Media Query para Responsive (Tablets y Móviles) --- */
@media (max-width: 991px) { /* Punto de quiebre común para tablets */

    /* Ocultar menú de escritorio */
    .header-menu {
        display: none;
    }

    /* Logo-above layouts: hide nav bar, show only hamburger in brand row */
    .header-logo-above-nav {
        display: none !important;
    }
    .logo-above-brand-right {
        display: none !important;
    }
    /* Show hamburger in brand row for logo-above layouts */
    .logo-above-mobile-toggle {
        display: block !important;
    }
    /* Add breathing room on smaller screens */
    .header-logo-above-brand .container,
    .header-logo-above-nav .container {
        padding-left: 22px !important;
        padding-right: 22px !important;
    }
    .logo-above-brand-row {
        padding: 0 5px;
    }
    /* Logo centrado: la hamburguesa va al borde derecho (no pegada al logo) y el logo
       deja hueco a ambos lados para seguir centrado sin montarse con ella */
    .header-layout-logo-above .logo-above-brand-row {
        position: relative;
    }
    .header-layout-logo-above .logo-above-brand-center {
        padding: 0 48px;
        max-width: 100%;
        min-width: 0;
        box-sizing: border-box;
    }
    /* El logo nunca más ancho que el hueco entre márgenes: si no, la fila crece y la
       hamburguesa se sale de la pantalla (logos anchos o CSS del sitio con width fijo) */
    .musedock-header.header-layout-logo-above .logo-above-brand-center > a,
    .musedock-header.header-layout-logo-above .logo-above-brand-center > a > div {
        max-width: 100%;
    }
    .musedock-header.header-layout-logo-above .logo-above-brand-center .header-brand-logo {
        max-width: 100% !important;
        height: auto !important;
    }
    /* La barra de búsqueda/idioma no debe recortar el desplegable de idiomas (quedaba tapado e impulsable) */
    .musedock-header .header-logo-above-nav .container {
        overflow: visible !important;
    }
    /* Barra de buscador (+ idioma) en móvil: el buscador ocupa todo el ancho libre, sin hueco en blanco */
    .musedock-header .header-logo-above-nav .header-actions {
        flex-wrap: nowrap !important;
    }
    .musedock-header .header-logo-above-nav .header-actions .md-header-inline-search {
        flex: 1 1 auto !important;
        width: auto !important;
        max-width: none !important;
        min-width: 0 !important;
    }
    .musedock-header .header-logo-above-nav .header-actions .md-nav-language {
        flex: 0 0 auto;
    }
    .header-layout-logo-above .logo-above-mobile-toggle {
        position: absolute;
        right: 0;
        top: 50%;
        transform: translateY(-50%);
        margin: 0 !important;
    }

    /* Ocultar botón de acción y selector de idioma de escritorio */
    .header-actions .header-btn,
    .header-actions .lang-select {
        display: none;
    }

    /* Mostrar el botón hamburguesa */
    .menu-toggle {
        display: block;
    }

    /* Ajustar el contenedor derecho */
    .header-right-content {
        gap: 0;
    }

    /* Ensure padding on all header containers */
    .musedock-header > .container {
        padding-left: 22px !important;
        padding-right: 22px !important;
    }

    /* Ajustar el contenedor principal si el logo y toggle quedan mal */
    .header-container {
        /* Puedes necesitar ajustar algo aquí si el logo y el toggle no se alinean bien */
    }
}

/* Ajustes adicionales para móviles muy pequeños (Opcional) */
 @media (max-width: 480px) {
     .header-logo img {
         max-height: 35px; /* Logo aún más pequeño */
     }
     .container-fluid {
        padding: 0 10px; /* Menos padding lateral */
     }
 }

 /* --- Estilos para el Menú Móvil (el que se desliza) --- */
 /* Estos estilos van fuera del media query principal */

 .mobile-menu {
    position: fixed;
    top: 0;
    right: -320px; /* Empieza fuera de la pantalla (ancho + un poco más) */
    width: 300px; /* Ancho del menú lateral */
    height: 100%;
    background: white;
    z-index: 9999; /* Encima de todo, incluido el overlay */
    transition: right 0.35s cubic-bezier(0.77, 0, 0.175, 1); /* Transición suave */
    box-shadow: -3px 0 15px rgba(0,0,0,0.15); /* Sombra lateral */
    overflow-y: auto; /* Scroll si el contenido es largo */
    display: flex;
    flex-direction: column; /* Para alinear header, content y footer */
}

.mobile-menu.active {
    right: 0; /* Se desliza hacia adentro */
}

.mobile-menu-header {
    display: flex;
    justify-content: flex-end; /* Botón de cierre a la derecha */
    padding: 10px 15px;
    border-bottom: 1px solid #eee;
    flex-shrink: 0; /* Evita que se encoja si el contenido es largo */
}

.close-menu {
    background: transparent;
    border: none;
    font-size: 28px;
    line-height: 1;
    padding: 5px;
    cursor: pointer;
    color: #555;
}
.close-menu:hover {
    color: #000;
}

.mobile-menu-content {
    padding: 25px 20px;
    flex-grow: 1; /* Ocupa el espacio vertical disponible */
    display: flex;
    flex-direction: column; /* Para posicionar CTA al final */
}

/* Navegación dentro del menú móvil */
.mobile-nav {
    margin: 0 0 30px 0; /* Margen inferior antes de idiomas/CTA */
    padding: 0;
    list-style: none;
}

.mobile-nav li {
    border-bottom: 1px solid #f0f0f0;
}
.mobile-nav li:last-child {
    border-bottom: none;
}

.mobile-nav a {
 display: block;
 padding: 12px 0;
 color: #333;
 text-decoration: none;
 font-weight: 500;
 font-size: 16px;
 transition: color 0.2s ease;
 text-transform: var(--header-menu-text-transform);
 font-family: var(--header-menu-font);
}
.mobile-nav a:hover {
    color: var(--header-link-hover-color, #111827);
}

/* Submenús móviles: colapsados por defecto, expandibles */
.mobile-submenu {
    padding-left: 15px;
    list-style: none;
    display: none;
    margin: 0;
}
.mobile-submenu.active {
    display: block;
}
/* Indicador de flecha para items con hijos */
.mobile-item.has-children > a {
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.mobile-item.has-children > a::after {
    content: '';
    width: 8px; height: 8px;
    border-right: 2px solid #999;
    border-bottom: 2px solid #999;
    transform: rotate(45deg);
    transition: transform 0.2s;
    flex-shrink: 0;
    margin-left: 10px;
}
.mobile-item.has-children.open > a::after {
    transform: rotate(-135deg);
}
.mobile-submenu a {
    padding: 10px 15px;
    font-size: 14px;
    color: #666;
}
.mobile-submenu .mobile-submenu {
    padding-left: 15px;
}
.mobile-submenu .mobile-submenu a {
    font-size: 13px;
    color: #888;
}
.mobile-submenu a {
    font-size: 15px;
    font-weight: 400;
    color: #555;
    padding: 8px 0; /* Menos padding vertical */
}

/* Sección de idiomas en el menú móvil */
.mobile-languages {
    margin-top: auto; /* Empuja hacia abajo si hay espacio */
    padding-top: 20px;
    margin-bottom: 20px; /* Espacio antes del CTA */
    border-top: 1px solid #eee;
}

.mobile-languages h4,
.mobile-languages .mobile-languages-heading {
    margin-bottom: 15px;
    font-size: 15px;
    font-weight: 600;
    color: #555;
}

/* Estilos para el SELECT de idiomas móvil */
.mobile-lang-select select {
    width: 100%;
    padding: 10px 35px 10px 12px; /* Espacio derecha para flecha custom */
    border: 1px solid #ccc;
    border-radius: 4px;
    background-color: #fff;
    font-size: 15px;
    cursor: pointer;
    /* Ocultar flecha nativa y poner una custom */
    appearance: none;
    -webkit-appearance: none;
    -moz-appearance: none;
    background-image: url('data:image/svg+xml;utf8,<svg fill="%23666" height="24" viewBox="0 0 24 24" width="24" xmlns="http://www.w3.org/2000/svg"><path d="M7 10l5 5 5-5z"/><path d="M0 0h24v24H0z" fill="none"/></svg>');
    background-repeat: no-repeat;
    background-position: right 10px center;
    background-size: 18px;
}
/* Estilo focus para el select */
 .mobile-lang-select select:focus {
     outline: none;
     border-color: var(--header-link-hover-color, #111827);
     box-shadow: 0 0 0 2px rgba(17,24,39,0.2); /* Sombra suave */
 }

/* Botón de acción (CTA) en el menú móvil */
.mobile-cta {
    margin-top: 10px; /* Pequeño espacio sobre el CTA si idiomas están justo antes */
    padding-top: 20px;
    border-top: 1px solid #eee;
    flex-shrink: 0; /* Evitar que se encoja */
}
.mobile-cta .header-btn {
    width: 100%; /* Botón ocupa todo el ancho */
    text-align: center;
    padding: 12px 20px; /* Padding botón móvil */
    font-size: 16px;
}

/* Menú móvil con la personalidad de cada web: toma los colores de la cabecera
   (--header-bg-color, --header-link-color, --header-link-hover-color). Sin ajustes, queda blanco/gris como antes. */
.mobile-menu {
    background: var(--header-bg-color, #fff);
    color: var(--header-link-color, #333);
    --mm-line: rgba(127,127,127,.18);
    --mm-line: color-mix(in srgb, var(--header-link-color, #333) 16%, transparent);
}
.mobile-menu-header,
.mobile-nav li,
.mobile-languages,
.mobile-cta { border-color: var(--mm-line) !important; }
.mobile-menu .close-menu,
.mobile-menu .mobile-nav a,
.mobile-menu .mobile-languages h4,
.mobile-menu .mobile-languages .mobile-languages-heading { color: var(--header-link-color, #333); }
.mobile-menu .mobile-submenu a { color: var(--header-link-color, #555); opacity: .85; }
.mobile-menu .close-menu:hover,
.mobile-menu .mobile-nav a:hover,
.mobile-menu .mobile-submenu a:hover { color: var(--header-link-hover-color, #111827); opacity: 1; }
.mobile-menu .mobile-item.has-children > a::after { border-color: currentColor; opacity: .55; }
.mobile-menu .mobile-lang-select select {
    background-color: transparent;
    color: var(--header-link-color, #333);
    border-color: var(--mm-line);
}
.mobile-menu .mobile-lang-select select option { color: #222; background: #fff; }
.mobile-menu .mobile-lang-select .nice-select {
    width: 100%;
    background-color: transparent !important;
    color: var(--header-link-color, #333) !important;
    border-color: var(--mm-line) !important;
}
.mobile-menu .mobile-lang-select .nice-select::after { border-color: currentColor !important; }
.mobile-menu .mobile-lang-select .nice-select .nice-select-dropdown { width: 100%; background: #fff; }
.mobile-menu .mobile-lang-select .nice-select .option { color: #222; }
.mobile-menu .mobile-menu-search form > div { border-color: var(--mm-line) !important; }
.mobile-menu .mobile-menu-search input { background: transparent !important; color: var(--header-link-color, #333); }

/* Enlaces sin subrayado en todas las webs (también al pasar el ratón).
   El :not(#__md) sube la especificidad para ganar a reglas antiguas de temas y personalizaciones. */
html body a:not(#__md),
html body a:not(#__md):hover,
html body a:not(#__md):focus,
html body a:not(#__md):visited { text-decoration: none !important; }

/* Overlay oscuro detrás del menú móvil */
.mobile-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.6); /* Fondo semi-transparente */
    z-index: 9998; /* Justo debajo del menú móvil */
    opacity: 0;
    visibility: hidden;
    transition: opacity 0.35s ease, visibility 0.35s ease; /* Transición suave */
}

.mobile-overlay.active {
    opacity: 1;
    visibility: visible;
}

/* Evitar scroll del body cuando el menú móvil está abierto */
body.mobile-menu-open {
    overflow: hidden;
}
        </style>


    {{-- Google Fonts detectadas en el contenido de la página (inline font-family) --}}
    @if(!empty($__contentFontsLink))
    {!! $__contentFontsLink !!}
    @endif

    {{-- Estilos adicionales --}}
    @stack('styles')

    {{-- Codigo personalizado del tenant en <head> --}}
    @php $_customHeadCode = site_setting('custom_head_code', ''); @endphp
    @if(!empty($_customHeadCode))
    {!! $_customHeadCode !!}
    @endif
<style>
/* Ads — minimal styling, invisible when empty */
.musedock-ad { text-align: center; margin: 1rem auto; max-width: 100%; }
.musedock-ad:empty { display: none; }
.musedock-ad img { max-width: 100%; height: auto; }
.musedock-ad--in-feed { margin: 1.5rem 0; width: 100%; }
.musedock-ad--in-article { margin: 2rem auto; text-align: center; }
.musedock-ad--sidebar-top,
.musedock-ad--sidebar-bottom { margin-bottom: 1rem; }
</style>
@include('partials.editorial-breadcrumb-styles')
<link rel="stylesheet" href="{{ asset('themes/default/css/editorial-alignment.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/editorial-alignment.css') }}">
</head>
@php
    $__ps = themeOption('structure.page_structure', 'classic');
    $__hl = themeOption('header.header_layout', 'default');
    $__isSidebar = ($__ps === 'sidebar' || ($__ps === 'classic' && $__hl === 'sidebar'));
    // Ancho de cabecera/pie: full | boxed | boxed_inner (boxed salvo en la portada, para portadas con slider a todo el ancho)
    $__reqPath = trim((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
    $__isHomeReq = $__reqPath === '' || preg_match('#^[a-z]{2}$#', $__reqPath) === 1;
    $__boxedFor = fn($w) => $w === 'boxed' || ($w === 'boxed_inner' && !$__isHomeReq);
    $__headerBoxed = $__boxedFor(themeOption('header.header_content_width', 'full'));
    $__footerBoxed = $__boxedFor(themeOption('footer.footer_content_width', 'full'));
@endphp
<body class="{{ in_array(themeOption('header.header_layout', 'default'), ['logo-above','logo-above-left'], true) && themeOption('structure.page_structure', 'classic') !== 'sidebar' ? 'md-editorial-aligned' : '' }} {{ themeOption('topbar.topbar_enabled', true) && !$__isSidebar ? '' : 'no-topbar' }} {{ $__headerBoxed ? 'header-boxed' : '' }} {{ $__footerBoxed ? 'footer-boxed' : '' }} {{ $__isSidebar ? 'layout-sidebar' : '' }} {{ preg_replace('/[^A-Za-z0-9_ -]/', '', (string) site_setting('body_class', '')) }}">
{{-- Codigo personalizado del tenant despues de <body> --}}
@php $_customBodyStartCode = site_setting('custom_body_start_code', ''); @endphp
@if(!empty($_customBodyStartCode))
{!! $_customBodyStartCode !!}
@endif

@php
    // Cargar traducciones del tenant para el frontend
    \Screenart\Musedock\Services\TranslationService::setContext('tenant');
    $currentLangLayout = function_exists('detectLanguage') ? detectLanguage() : ($_SESSION['lang'] ?? site_setting('language', 'es'));
    \Screenart\Musedock\Services\TranslationService::load($currentLangLayout, 'tenant');
@endphp

    {{-- Preloader desactivado (comentario Blade: no se envía al navegador)
    <div id="preloader-active">
        <div class="preloader d-flex align-items-center justify-content-center">
            <div class="preloader-inner position-relative">
                <div class="preloader-circle"></div>
                <div class="preloader-img pere-text">
                    <img src="assets/img/logo/logo.png" alt="">
                </div>
            </div>
        </div>
    </div>
    --}}



@php
    // Obtener opciones del tema para topbar
    $topbarEnabled = themeOption('topbar.topbar_enabled', true);
    $showAddress = themeOption('topbar.topbar_show_address', false);
    $showEmail = themeOption('topbar.topbar_show_email', true);
    $showWhatsapp = themeOption('topbar.topbar_show_whatsapp', true);
    $whatsappIcon = themeOption('topbar.topbar_whatsapp_icon', 'whatsapp');
@endphp

@php
    $__topbarTickerOn = themeOption('blog.blog_topbar_ticker', false);
    $__topbarPosts = [];
    if ($__topbarTickerOn) {
        try {
            $__pdo = \Screenart\Musedock\Database::connect();
            $__tid = tenant_id();
            if ($__tid) {
                $__st = $__pdo->prepare("SELECT id, tenant_id, title, slug, base_locale FROM blog_posts WHERE tenant_id = ? AND status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL ORDER BY published_at DESC LIMIT 8");
                $__st->execute([$__tid]);
            } else {
                $__st = $__pdo->query("SELECT id, tenant_id, title, slug, base_locale FROM blog_posts WHERE tenant_id IS NULL AND status = 'published' AND (visibility = 'public' OR visibility IS NULL) AND deleted_at IS NULL ORDER BY published_at DESC LIMIT 8");
            }
            $__topbarPosts = $__st->fetchAll(\PDO::FETCH_OBJ);
            // Sitio multilingüe viendo otro idioma: título traducido y enlace a la URL de ese idioma
            $__tpLang = function_exists('detectLanguage') ? detectLanguage() : null;
            if ($__topbarPosts && $__tpLang && function_exists('site_default_language') && $__tpLang !== site_default_language()) {
                $__tpIds = array_map(fn ($p) => (int) $p->id, $__topbarPosts);
                $__tpSt = $__pdo->prepare('SELECT post_id, title FROM blog_post_translations WHERE locale = ? AND post_id IN (' . implode(',', $__tpIds) . ')');
                $__tpSt->execute([$__tpLang]);
                $__tpTitles = $__tpSt->fetchAll(\PDO::FETCH_KEY_PAIR);
                $__tpPaths = \Screenart\Musedock\Services\LanguageUrl::postPathsBatch($__topbarPosts);
                foreach ($__topbarPosts as $__tpp) {
                    if (!empty($__tpTitles[$__tpp->id])) {
                        $__tpp->title = $__tpTitles[$__tpp->id];
                        if (!empty($__tpPaths[$__tpp->id][$__tpLang])) {
                            $__tpp->__url = $__tpPaths[$__tpp->id][$__tpLang];
                        }
                    }
                }
            }
        } catch (\Exception $e) {}
    }
    $__hasTopbarTicker = !empty($__topbarPosts);
@endphp
@if($topbarEnabled && ($headerLayout ?? null) !== 'sidebar'){{-- Auditoría 2026-10-05: misma lógica, sin aviso de variable indefinida --}}
    <div class="header-top top-bg d-none d-lg-block{{ themeOption('topbar.topbar_search_enabled', false) ? ' md-topbar-visible' : '' }}">
   <div class="container">
       <div class="topbar-flex">
           <div class="header-info-left">
               @if(themeOption('topbar.topbar_search_enabled', false))
                   @include('partials._header-search', ['headerSearchEnabled'=>true])
               @endif
               <ul>
                   @if($showAddress && site_setting('contact_address', ''))
                       <li><i class="fas fa-map-marker-alt"></i>{{ site_setting('contact_address') }}</li>
                   @endif
                   @if($showEmail && site_setting('contact_email', ''))
                       <li><i class="fas fa-envelope"></i>{{ site_setting('contact_email') }}</li>
                   @endif
                   @if($showWhatsapp && site_setting('contact_whatsapp', ''))
                       <li><i class="fab fa-{{ $whatsappIcon == 'whatsapp' ? 'whatsapp' : 'phone' }}"></i>{{ site_setting('contact_whatsapp') }}</li>
                   @endif
               </ul>
           </div>

           @if($__hasTopbarTicker)
           <div class="topbar-ticker-zone">
               <span class="topbar-ticker-label">Latest Post</span>
               <div class="topbar-ticker-marquee-wrap">
                   <div class="topbar-ticker-marquee">
                       @foreach($__topbarPosts as $__tp)
                       <a href="{{ $__tp->__url ?? blog_url($__tp->slug) }}" class="topbar-ticker-item">
                           <i class="fas fa-circle"></i> {{ $__tp->title }}
                       </a>
                       @endforeach
                       @foreach($__topbarPosts as $__tp)
                       <a href="{{ $__tp->__url ?? blog_url($__tp->slug) }}" class="topbar-ticker-item">
                           <i class="fas fa-circle"></i> {{ $__tp->title }}
                       </a>
                       @endforeach
                   </div>
               </div>
           </div>
           @endif

           <div class="header-info-right d-flex align-items-center">
               @php
                   $topbarClock = themeOption('topbar.topbar_clock', false);
               @endphp
               @if($topbarClock)
               <span class="topbar-clock-display" id="topbarLiveClock" style="margin-right: 15px; font-size: 13px; opacity: 0.9; white-space: nowrap;"><i class="fas fa-clock" style="margin-right: 5px; font-size: 11px;"></i></span>
               @endif
               @if(themeOption('topbar.topbar_show_social', true))
               <ul class="header-social d-flex">
                    {{-- «social_order_ig» = 1: Instagram, Facebook y LinkedIn, en ese orden, los primeros --}}
                    @php $__socIg = tenant_setting('social_order_ig', '0') === '1'; @endphp
                    @if($__socIg)
                    @if(site_setting('social_instagram', ''))
                        <li><a href="{{ site_setting('social_instagram') }}" target="_blank"><i class="fab fa-instagram"></i></a></li>
                    @endif
                    @if(site_setting('social_facebook', ''))
                        <li><a href="{{ site_setting('social_facebook') }}" target="_blank"><i class="fab fa-facebook-f"></i></a></li>
                    @endif
                    @if(site_setting('social_linkedin', ''))
                        <li><a href="{{ site_setting('social_linkedin') }}" target="_blank"><i class="fab fa-linkedin-in"></i></a></li>
                    @endif
                    @endif
                    @if(!$__socIg && site_setting('social_linkedin', ''))
                        <li><a href="{{ site_setting('social_linkedin') }}" target="_blank"><i class="fab fa-linkedin-in"></i></a></li>
                    @endif
                    @if(site_setting('social_twitter', ''))
                        <li><a href="{{ site_setting('social_twitter') }}" target="_blank"><i class="fab fa-twitter"></i></a></li>
                    @endif
                    @if(!$__socIg && site_setting('social_facebook', ''))
                        <li><a href="{{ site_setting('social_facebook') }}" target="_blank"><i class="fab fa-facebook-f"></i></a></li>
                    @endif
                    @if(!$__socIg && site_setting('social_instagram', ''))
                        <li><a href="{{ site_setting('social_instagram') }}" target="_blank"><i class="fab fa-instagram"></i></a></li>
                    @endif
                    @if(site_setting('social_pinterest', ''))
                        <li><a href="{{ site_setting('social_pinterest') }}" target="_blank"><i class="fab fa-pinterest"></i></a></li>
                    @endif
                    @if(site_setting('social_youtube', ''))
                        <li><a href="{{ site_setting('social_youtube') }}" target="_blank"><i class="fab fa-youtube"></i></a></li>
                    @endif
                    @if(site_setting('social_tiktok', ''))
                        <li><a href="{{ site_setting('social_tiktok') }}" target="_blank"><i class="fab fa-tiktok"></i></a></li>
                    @endif
                </ul>
                @endif
           </div>
       </div>
   </div>
</div>
@endif



@php
    // Page structure (retrocompatible: if page_structure not set but header_layout is sidebar, treat as sidebar)
    $pageStructure = themeOption('structure.page_structure', 'classic');
    $headerLayout = themeOption('header.header_layout', 'default');

    // Retrocompatibility: old tenants with header_layout=sidebar but no page_structure
    if ($pageStructure === 'classic' && $headerLayout === 'sidebar') {
        $pageStructure = 'sidebar';
    }
    // If page_structure is sidebar, force headerLayout for the template system
    if ($pageStructure === 'sidebar') {
        $headerLayout = 'sidebar';
    }

    // Opciones de header/footer
    $headerSticky = themeOption('header.header_sticky', false);
    $footerLayout = themeOption('footer.footer_layout', 'default');

    // CTA y selector de idioma
    $ctaEnabled = themeOption('header.header_cta_enabled', false);
    $currentLangCta = function_exists('detectLanguage') ? detectLanguage() : ($_SESSION['lang'] ?? site_setting('language', 'es'));
    $ctaTextEs = themeOption('header.header_cta_text_es', __('header.login_button'));
    $ctaTextEn = themeOption('header.header_cta_text_en', 'Login');
    $ctaText = ($currentLangCta === 'en') ? $ctaTextEn : $ctaTextEs;
    $ctaUrl = themeOption('header.header_cta_url', '#');
    $headerSearchEnabled = themeOption('header.header_search_enabled', false);
    $langSelectorEnabled = themeOption('header.header_lang_selector_enabled', true);
    // Tenant puede desactivar selector de idioma desde /admin/settings
    if ($langSelectorEnabled && function_exists('tenant_setting')) {
        $showLangSwitcherSetting = tenant_setting('show_language_switcher', '1');
        if ($showLangSwitcherSetting === '0') {
            $langSelectorEnabled = false;
        }
    }

    try {
        $pdo = \Screenart\Musedock\Database::connect();
        $tenantId = tenant_id();
        if ($tenantId) {
            $stmt = $pdo->prepare("SELECT code, name FROM languages WHERE tenant_id = ? AND active = 1 ORDER BY order_position ASC, id ASC");
            $stmt->execute([$tenantId]);
        } else {
            $stmt = $pdo->prepare("SELECT code, name FROM languages WHERE tenant_id IS NULL AND active = 1 ORDER BY order_position ASC, id ASC");
            $stmt->execute();
        }
        $languages = $stmt->fetchAll(\PDO::FETCH_ASSOC);
    } catch (\Exception $e) {
        $languages = [['code' => 'es', 'name' => 'Español'], ['code' => 'en', 'name' => 'English']];
    }

    $currentLang = function_exists('detectLanguage') ? detectLanguage() : ($_SESSION['lang'] ?? setting('language', 'es'));
    $showLangSelector = count($languages) > 1;

    $headerPartial = 'partials.header-' . $headerLayout;
    // Comprobar si el partial existe EN LA RUTA REAL DE VISTAS DEL TEMA (tenant override o tema compartido).
    $themeSlug = get_active_theme_slug();
    $tenantId = tenant_id();
    $themeBase = APP_ROOT . "/themes/{$themeSlug}";
    if ($tenantId && is_dir(APP_ROOT . "/themes/tenant_{$tenantId}/{$themeSlug}/views")) {
        $themeBase = APP_ROOT . "/themes/tenant_{$tenantId}/{$themeSlug}";
    }
    $headerPartialPath = $themeBase . '/views/partials/header-' . $headerLayout . '.blade.php';
    // Un tenant con alguna vista propia (themes/tenant_N/…) sigue usando los partials del tema compartido.
    $sharedHeaderPartialPath = APP_ROOT . "/themes/{$themeSlug}/views/partials/header-{$headerLayout}.blade.php";
    if (!file_exists($headerPartialPath) && !file_exists($sharedHeaderPartialPath)) {
        $headerPartial = 'partials.header-default';
    }
@endphp

@include($headerPartial, [
    'headerSticky' => $headerSticky,
    'ctaEnabled' => $ctaEnabled,
    'ctaUrl' => $ctaUrl,
    'ctaText' => $ctaText,
    'headerSearchEnabled' => $headerSearchEnabled,
    'langSelectorEnabled' => $langSelectorEnabled,
    'showLangSelector' => $showLangSelector,
    'currentLang' => $currentLang,
    'languages' => $languages,
])


<!-- Menú móvil completamente nuevo -->
<div class="mobile-menu" id="mobile-menu">
    <div class="mobile-menu-header">
        {{-- Re-obtener idiomas si no están en scope --}}
        @php
             try {
                 if (!isset($languages) || !isset($showLangSelector)) {
                     $pdo = \Screenart\Musedock\Database::connect();
                     $tenantId = tenant_id();
                     if ($tenantId) {
                         // Tenant: obtener idiomas del tenant
                         $stmt = $pdo->prepare("SELECT code, name FROM languages WHERE tenant_id = ? AND active = 1 ORDER BY order_position ASC, id ASC");
                         $stmt->execute([$tenantId]);
                     } else {
                         // Global/Superadmin: obtener idiomas globales
                         $stmt = $pdo->prepare("SELECT code, name FROM languages WHERE tenant_id IS NULL AND active = 1 ORDER BY order_position ASC, id ASC");
                         $stmt->execute();
                     }
                     $languages = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                     $currentLang = function_exists('detectLanguage') ? detectLanguage() : ($_SESSION['lang'] ?? site_setting('language', 'es'));
                     $showLangSelector = count($languages) > 1;
                 }
             } catch (\Exception $e) {
                 if (!isset($languages)) {
                     $languages = [['code' => 'es', 'name' => 'Español'], ['code' => 'en', 'name' => 'English']];
                     $currentLang = function_exists('detectLanguage') ? detectLanguage() : ($_SESSION['lang'] ?? site_setting('language', 'es'));
                     $showLangSelector = true;
                 }
             }
         @endphp
        <button type="button" class="close-menu" id="close-menu" aria-label="{{ ['en' => 'Close menu', 'ca' => 'Tanca el menú', 'fr' => 'Fermer le menu', 'it' => 'Chiudi il menu', 'de' => 'Menü schließen', 'el' => 'Κλείσιμο μενού'][detectLanguage()] ?? 'Cerrar menú' }}">×</button>
    </div>

    <div class="mobile-menu-content">
        {!! function_exists('apply_filters') ? apply_filters('theme_user_menu', '', true) : '' !!}
        @if($headerSearchEnabled ?? false)
        <div class="mobile-menu-search" style="padding: 0 20px 16px;">
            <form action="{{ url('/search') }}" method="GET">
                <div style="display:flex; border: 1px solid #e0e0e0; border-radius: 8px; overflow: hidden;">
                    <input type="text" name="q" placeholder="{{ ['en' => 'Search...', 'ca' => 'Cercar...', 'de' => 'Suchen...', 'fr' => 'Rechercher...', 'it' => 'Cerca...', 'el' => 'Αναζήτηση...'][$currentLang ?? 'es'] ?? 'Buscar...' }}" required minlength="2" style="flex:1; border:none; padding: 10px 14px; font-size: 15px; outline:none; background: #f8f8f8;">
                    <button type="submit" aria-label="{{ ['en' => 'Search', 'fr' => 'Rechercher', 'it' => 'Cerca', 'de' => 'Suchen', 'el' => 'Αναζήτηση'][$currentLang ?? 'es'] ?? 'Buscar' }}" style="border:none; background: var(--header-link-hover-color, #111827); color:#fff; padding: 10px 14px; cursor:pointer;">
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                    </button>
                </div>
            </form>
        </div>
        @endif
        <nav>
             {{-- Renderiza tu menú móvil aquí. Asegúrate que @custommenu funciona correctamente --}}
             @if($headerLayout === 'centered')
                 @php
                     $mobileLeftMenuHtml = \Screenart\Musedock\Helpers\MenuHelper::renderCustomMenu('nav_left', null, [
                         'ul_id' => 'mobile-menu-items-left',
                         'nav_class' => 'mobile-nav',
                         'li_class' => 'mobile-item',
                         'a_class' => 'mobile-link',
                         'submenu_class' => 'mobile-submenu'
                     ]);
                     if (trim($mobileLeftMenuHtml) === '') {
                         $mobileLeftMenuHtml = \Screenart\Musedock\Helpers\MenuHelper::renderCustomMenu('nav', null, [
                             'ul_id' => 'mobile-menu-items-left',
                             'nav_class' => 'mobile-nav',
                             'li_class' => 'mobile-item',
                             'a_class' => 'mobile-link',
                             'submenu_class' => 'mobile-submenu'
                         ]);
                     }
                     $mobileRightMenuHtml = \Screenart\Musedock\Helpers\MenuHelper::renderCustomMenu('nav_right', null, [
                         'ul_id' => 'mobile-menu-items-right',
                         'nav_class' => 'mobile-nav',
                         'li_class' => 'mobile-item',
                         'a_class' => 'mobile-link',
                         'submenu_class' => 'mobile-submenu'
                     ]);
                 @endphp

                 {!! $mobileLeftMenuHtml !!}
                 {!! $mobileRightMenuHtml !!}
             @else
                 @custommenu('nav', null, [
                     'ul_id' => 'mobile-menu-items',
                     'nav_class' => 'mobile-nav',
                     'li_class' => 'mobile-item',
                     'a_class' => 'mobile-link',
                     'submenu_class' => 'mobile-submenu'
                 ])
             @endif
        </nav>

        @php
            // También en el menú móvil cuando el sitio usa el selector de idioma de la barra (header.nav_language_select)
            $__mobileLangOn = ($langSelectorEnabled ?? true)
                || (themeOption('header.nav_language_select', false) && site_setting('force_lang', '') === '' && site_setting('show_language_switcher', '1') !== '0');
        @endphp
        @if($showLangSelector && $__mobileLangOn)
        <div class="mobile-languages">
            <div class="mobile-languages-heading">{{ __('mobile_menu.select_language') }}</div>
            <div class="mobile-lang-select">
                <select id="mobile-lang-switcher" aria-label="{{ __('mobile_menu.select_language') }}" onchange="window.location.href='?lang=' + this.value;" style="
                    border: 1px solid #000;
                    border-radius: 4px;
                    padding: 10px 14px;
                    font-size: 15px;
                    color: #000;
                    background-color: transparent;
                    cursor: pointer;
                    width: 100%;
                ">
                    @foreach($languages as $lang)
                        <option value="{{ $lang['code'] }}" {{ $currentLang == $lang['code'] ? 'selected' : '' }}>
                            {{ $lang['name'] ?? strtoupper($lang['code']) }}
                        </option>
                    @endforeach
                </select>
            </div>
        </div>
        @endif

        {{-- Botón CTA móvil - usa la misma config que el navbar --}}
        @if($ctaEnabled)
        <div class="mobile-cta">
            <a href="{{ $ctaUrl }}" class="header-btn">
                {{ $ctaText }}
            </a>
        </div>
        @endif
    </div>
</div>

<!-- Overlay oscuro para el menú móvil -->
<div class="mobile-overlay" id="mobile-overlay"></div>




    <script>
        document.addEventListener('DOMContentLoaded', function() {

// --- Fix: preserve spacing paragraphs from TinyMCE editor ---
document.querySelectorAll('.page-content-wrapper p, .blog-post-single p, .page-body p').forEach(function(p) {
    // Skip paragraphs that contain images, links with images, or other media
    if (p.querySelector('img, video, iframe, canvas, svg')) return;
    // Get raw text content
    var text = p.textContent;
    var trimmed = text.replace(/\s/g, '').replace(/\u00A0/g, '');
    // Check if paragraph only contains whitespace/nbsp (no real content)
    var hasOnlySpacing = (trimmed === '' && text.length > 0);
    // Also check spans that only contain nbsp
    if (!hasOnlySpacing && p.children.length > 0) {
        var innerText = '';
        p.querySelectorAll('span, strong, em, b, i').forEach(function(el) { innerText += el.textContent; });
        hasOnlySpacing = (innerText.replace(/\s/g, '').replace(/\u00A0/g, '') === '' && innerText.length > 0);
    }
    if (hasOnlySpacing) {
        p.style.setProperty('display', 'block', 'important');
        p.style.setProperty('height', '1.5em', 'important');
        p.style.setProperty('min-height', '1.5em', 'important');
    }
});

// (Image width fix moved to server-side PHP for instant rendering without flash)

// --- Opcional: Eliminar Toggles Conflictivos ---
// Intenta eliminar otros botones de menú que puedan venir de temas/plugins
var oldToggles = document.querySelectorAll('.navbar-toggler, .mobile-menu-toggle, .mobile-menu-toggle-btn, .navbar-toggle, .hamburger-menu');
oldToggles.forEach(function(toggle) {
    // IMPORTANTE: No eliminar nuestro toggle principal
    if (toggle.id !== 'menu-toggle') {
        console.log('Removing potentially conflicting toggle:', toggle); // Para depuración
        if (toggle.parentNode) {
            toggle.parentNode.removeChild(toggle);
        }
    }
});

// --- Control del Menú Móvil ---
var menuToggle = document.getElementById('menu-toggle');
var closeMenuBtn = document.getElementById('close-menu');
var mobileMenu = document.getElementById('mobile-menu');
var overlay = document.getElementById('mobile-overlay');
var body = document.body; // Referencia al body

// Función para abrir el menú
function openMobileMenu() {
 if (mobileMenu && overlay && body) {
 mobileMenu.classList.add('active');
 overlay.classList.add('active');
 body.classList.add('mobile-menu-open'); // Añade clase al body
 document.documentElement.classList.add('mobile-menu-open'); // Evita scroll del documento (doble scrollbar)
 // body.style.overflow = 'hidden'; // Alternativa directa (menos preferida que la clase)
 }
}

// Función para cerrar el menú
function closeMobileMenu() {
 if (mobileMenu && overlay && body) {
 mobileMenu.classList.remove('active');
 overlay.classList.remove('active');
 body.classList.remove('mobile-menu-open'); // Quita clase del body
 document.documentElement.classList.remove('mobile-menu-open');
 // body.style.overflow = ''; // Alternativa directa
 }
}

// Event listeners para abrir/cerrar menú móvil
if (menuToggle) {
    menuToggle.addEventListener('click', openMobileMenu);
}
if (closeMenuBtn) {
    closeMenuBtn.addEventListener('click', closeMobileMenu);
}
if (overlay) {
    overlay.addEventListener('click', closeMobileMenu);
}

// --- Submenús móviles: acordeón colapsable ---
document.querySelectorAll('.mobile-nav .mobile-item').forEach(function(item) {
    var submenu = item.querySelector('.mobile-submenu');
    if (submenu) {
        item.classList.add('has-children');
        // El enlace padre solo abre/cierra el submenú: su propia página va como primer elemento del submenú
        // (si no, en móvil no hay forma de llegar a «Historia», «Retiros y Eventos», etc.)
        var parentLink = item.querySelector('a');
        var parentHref = parentLink ? (parentLink.getAttribute('href') || '') : '';
        if (parentHref && parentHref !== '#' && parentHref.indexOf('javascript:') !== 0 && !submenu.querySelector(':scope > .mobile-item-parent-link')) {
            var selfLi = document.createElement('li');
            selfLi.className = 'mobile-item mobile-item-parent-link';
            var selfA = document.createElement('a');
            selfA.href = parentHref;
            selfA.className = parentLink.className;
            if (parentLink.target) selfA.target = parentLink.target;
            selfA.textContent = (parentLink.textContent || '').trim();
            selfLi.appendChild(selfA);
            submenu.insertBefore(selfLi, submenu.firstChild);
        }
        item.querySelector('a').addEventListener('click', function(e) {
            // Only toggle if clicking the parent link, not submenu links
            if (e.target.closest('.mobile-submenu')) return;
            e.preventDefault();
            item.classList.toggle('open');
            submenu.classList.toggle('active');
        });
    }
});

// --- Control del Dropdown de Idioma (Escritorio) ---
document.querySelectorAll('.lang-select').forEach(function(selector) {
    var button = selector.querySelector('.lang-btn');
    var dropdown = selector.querySelector('.lang-dropdown');
    if (!button || !dropdown) return;
    button.setAttribute('aria-expanded', 'false');
    button.setAttribute('aria-label', {!! json_encode(__('mobile_menu.select_language'), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!});
    selector.querySelectorAll('.lang-option.active').forEach(function(link) { link.setAttribute('aria-current', 'true'); });
    function closeLanguageMenu() {
        dropdown.style.display = 'none';
        button.setAttribute('aria-expanded', 'false');
    }
    button.addEventListener('click', function(event) {
        event.stopPropagation();
        var open = button.getAttribute('aria-expanded') === 'true';
        document.querySelectorAll('.lang-select .lang-btn[aria-expanded="true"]').forEach(function(other) { if (other !== button) other.click(); });
        dropdown.style.display = open ? 'none' : 'block';
        button.setAttribute('aria-expanded', String(!open));
    });
    dropdown.addEventListener('click', closeLanguageMenu);
    document.addEventListener('click', function(event) { if (!selector.contains(event.target)) closeLanguageMenu(); });
    selector.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') { closeLanguageMenu(); button.focus(); }
    });
    selector.addEventListener('focusout', function(event) { if (!selector.contains(event.relatedTarget)) closeLanguageMenu(); });
});

// --- Control del Select de Idioma (Móvil) ---
// La lógica principal ya está en el atributo `onchange` del HTML:
// <select id="mobile-lang-switcher" onchange="window.location.href='?lang=' + this.value;">
// Por lo tanto, no se necesita JS adicional aquí para esa funcionalidad básica.

// Si prefirieras manejarlo con JS en lugar de 'onchange':
/*
var mobileLangSelect = document.getElementById('mobile-lang-switcher');
if (mobileLangSelect) {
    mobileLangSelect.addEventListener('change', function() {
        var selectedLang = this.value;
        if (selectedLang) {
            // Construye la URL actual añadiendo o reemplazando el parámetro 'lang'
            var currentUrl = new URL(window.location.href);
            currentUrl.searchParams.set('lang', selectedLang);
            window.location.href = currentUrl.toString();
        }
    });
}
*/

// --- Opcional: Añadir CSS para la clase del body ---
// Es mejor poner esto en tu archivo CSS principal, pero si no puedes,
// puedes inyectarlo aquí (menos ideal).
/*
var style = document.createElement('style');
style.textContent = `
    body.mobile-menu-open {
        overflow: hidden;
    }
`;
document.head.appendChild(style);
*/

// --- Sticky Header ---
const header = document.getElementById('main-header');
if (header && header.classList.contains('enable-sticky')) {
    const applySticky = function() {
        const headerHeight = header.offsetHeight || 0;
        document.documentElement.style.setProperty('--sticky-header-height', headerHeight + 'px');
        header.classList.add('sticky');
        document.body.classList.add('has-sticky-header');
    };

    applySticky();
    window.addEventListener('resize', applySticky);
    window.addEventListener('load', applySticky);
}

// Limpiar párrafos y nodos residuales en page-body (importación WP)
document.querySelectorAll('.page-body').forEach(function(pageBody) {
    // 1. Eliminar párrafos sin contenido visible
    pageBody.querySelectorAll('p').forEach(function(p) {
        // Una línea en blanco hecha con Enter en el editor lleva &nbsp;: es contenido y se conserva
        if (p.textContent.indexOf('\u00A0') !== -1) return;
        var text = p.textContent.replace(/\u00A0/g, '').trim();
        if (text === '' && !p.querySelector('img, video, iframe, embed, object, svg, canvas, table')) {
            p.remove();
        }
    });
    // 2. Limpiar nodos de texto whitespace entre elementos block
    Array.from(pageBody.childNodes).forEach(function(node) {
        if (node.nodeType === 3 && node.textContent.trim() === '') {
            node.remove();
        }
    });
    // 3. Colapsar margen del primer y último hijo directo
    var firstChild = pageBody.firstElementChild;
    if (firstChild) firstChild.style.marginTop = '0';
});

// Marcar columnas del footer vacías (solo ocultar en móvil vía CSS)
document.querySelectorAll('.footer-area .widget-area').forEach(function(wa) {
    if (wa.children.length === 0) {
        var col = wa.closest('[class*="col-"]');
        if (!col) return;
        var hasOtherContent = false;
        col.querySelectorAll('.footer-tittle, .footer-logo, .footer-social, .footer-pera, .language-selector').forEach(function(el) {
            if (el.offsetHeight > 0 || el.textContent.trim()) hasOtherContent = true;
        });
        if (!hasOtherContent) col.classList.add('footer-col-empty');
    }
});

}); // Fin de DOMContentLoaded
</script>

    {!! render_ad_slot('header-below') !!}

    {{-- Newsletter común (ajuste newsletter_band): «top» solo en la portada; «footer» encima de la franja de Instagram y del pie --}}
    @if(!empty($__isHomeReq))
        @include('partials._newsletter-band', ['nbPlace' => 'top'])
    @endif

    {{-- Contenedor principal para el contenido yield --}}
    @if($headerLayout === 'sidebar')
    <div class="sidebar-layout-content">
    @endif
    <main>
        @yield('content')
    </main>

    {!! render_ad_slot('content-below') !!}

    {!! render_ad_slot('footer-above') !!}

    @include('partials._newsletter-band', ['nbPlace' => 'footer'])

    {{-- Franjas de Instagram: varias cuentas con «instagram_strip_connections» (ids separados por comas; también en una
         instalación principal, p. ej. muselayer.com) o una sola con «instagram_strip_connection» (tenants, como hasta ahora) --}}
    @php $__igsList = array_values(array_filter(array_map('intval', explode(',', (string) site_setting('instagram_strip_connections', ''))))); @endphp
    {{-- «instagram_strip_exclude»: rutas sin franja, separadas por comas y sin idioma (p. ej. participate,privacy); vale también para lo que cuelga de ellas --}}
    @php
        $__igsPath = preg_replace('#^[a-z]{2}(?:/|$)#', '', $__reqPath ?? '');
        $__igsSkip = false;
        foreach (array_filter(array_map('trim', explode(',', (string) tenant_setting('instagram_strip_exclude', '')))) as $__igsEx) {
            if ($__igsPath === $__igsEx || strpos($__igsPath . '/', $__igsEx . '/') === 0) { $__igsSkip = true; break; }
        }
    @endphp
    @if($__igsList)
        @foreach($__igsList as $__igsConn)
            @include('partials._instagram-strip', ['igsConnection' => $__igsConn, 'igsColumns' => site_setting('instagram_strip_columns', '') ?: null])
        @endforeach
    @elseif(empty($__igsSkip))
        @include('partials._instagram-strip')
    @endif
    {{-- Segunda franja solo en la portada (ajuste instagram_strip_home_connection; MuseDiary → muselayermedia, 2026-12-07) --}}
    @if(!empty($__isHomeReq) && (int) tenant_setting('instagram_strip_home_connection', 0) > 0)
        @include('partials._instagram-strip', ['igsConnection' => (int) tenant_setting('instagram_strip_home_connection', 0)])
    @endif

    {{-- Banner centrado entre la franja de Instagram y el pie (ajustes footer_banner_*) --}}
    @include('partials._promo-banner', ['bnPrefix' => 'footer_banner'])

    @if($headerLayout === 'sidebar')
        @include('partials.footer-sidebar')
    </div>
    @elseif($footerLayout === 'minimal')
        @include('partials.footer-minimal')
    @elseif($footerLayout === 'banner')
        @include('partials.footer-banner')
    @else
        @include('partials.footer')
    @endif
    
    {{-- COOKIES  --}}
    @if(site_setting('cookies_enabled', '1') == '1')
        @php
            $cookieLayout = themeOption('footer.footer_cookie_banner_layout', site_setting('cookies_banner_layout', 'card'));
            $cookieBg     = site_setting('cookies_bg_color', '#ffffff');
            $cookieText   = site_setting('cookies_text_color', '#333333');
            $cookieBtnAccept = site_setting('cookies_btn_accept_bg', '#111827');
            $cookieBtnReject = site_setting('cookies_btn_reject_bg', '#374151');
            // Los antiguos valores por defecto no llegan a contraste AA con texto blanco
            if (strcasecmp($cookieBtnAccept, '#4CAF50') === 0) $cookieBtnAccept = '#111827';
            if (strcasecmp($cookieBtnReject, '#f44336') === 0) $cookieBtnReject = '#374151';

            // Resolver URLs legales inteligentemente (buscar páginas reales del tenant)
            $cookiePdo = \Screenart\Musedock\Database::connect();
            $cookieTenantId = tenant_id();
            $cookieLegalPageUrl = function(array $slugCandidates, string $defaultSlug, string $settingKey, string $settingDefault) use ($cookiePdo, $cookieTenantId) {
                // 1. Si el usuario configuró una URL custom en settings, respetar eso
                $customUrl = site_setting($settingKey, '');
                if (!empty($customUrl) && $customUrl !== $settingDefault) {
                    return url($customUrl);
                }
                // 2. Buscar página publicada por slugs candidatos
                $placeholders = implode(',', array_fill(0, count($slugCandidates), '?'));
                if ($cookieTenantId) {
                    $stmt = $cookiePdo->prepare("
                        SELECT s.slug, s.prefix
                        FROM slugs s
                        JOIN pages p ON p.id = s.reference_id
                        WHERE s.module = 'pages'
                          AND s.slug IN ($placeholders)
                          AND s.tenant_id = ?
                          AND p.status = 'published'
                    ");
                    $stmt->execute(array_merge($slugCandidates, [$cookieTenantId]));
                } else {
                    $stmt = $cookiePdo->prepare("
                        SELECT s.slug, s.prefix
                        FROM slugs s
                        JOIN pages p ON p.id = s.reference_id
                        WHERE s.module = 'pages'
                          AND s.slug IN ($placeholders)
                          AND s.tenant_id IS NULL
                          AND p.status = 'published'
                    ");
                    $stmt->execute($slugCandidates);
                }
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                foreach ($slugCandidates as $candidate) {
                    foreach ($rows as $row) {
                        if ($row['slug'] === $candidate) {
                            $prefix = $row['prefix'] ? '/' . $row['prefix'] . '/' : '/';
                            return url($prefix . $row['slug']);
                        }
                    }
                }
                return url(page_url($defaultSlug));
            };

            $bannerCookiesUrl  = $cookieLegalPageUrl(
                ['cookie-policy', 'cookies', 'politica-de-cookies', 'politica-cookies'],
                'cookie-policy',
                'cookies_policy_url',
                '/p/cookie-policy'
            );
            $bannerTermsUrl = $cookieLegalPageUrl(
                ['terms-and-conditions', 'terminos-y-condiciones', 'terminos-y-condiciones-de-uso', 'terminos', 'terms', 'condiciones-de-uso'],
                'terms-and-conditions',
                'cookies_terms_url',
                '/p/terms-and-conditions'
            );
        @endphp
        {{-- Páginas del enlace del correo (confirmar, baja, preferencias): el aviso tapaba el botón de confirmar y se perdían altas.
             No se enseña ahí; sin elección las cookies opcionales siguen apagadas y se preguntará en la siguiente página. --}}
        @if(preg_match('#^/(?:[a-z]{2}/)?newsletter/(confirm|unsubscribe|preferences)/#', (string) ($_SERVER['REQUEST_URI'] ?? '')))
        <style>#cookie-consent-popup{display:none !important}</style>
        @endif
        <!-- ===== Cookie Consent Popup ===== -->
        <div id="cookie-consent-popup" class="cookie-consent-popup cookie-layout-{{ $cookieLayout }}" data-google-cmp="{{ site_setting('cookies_google_cmp', '0') == '1' ? '1' : '0' }}" style="display: none; --cookie-bg: {{ $cookieBg }}; --cookie-text: {{ $cookieText }}; --cookie-btn-accept: {{ $cookieBtnAccept }}; --cookie-btn-reject: {{ $cookieBtnReject }};">
        <div class="cookie-popup-content">
            <h4 aria-level="2">{{ __('cookies.title') }}</h4>
            <p>{{ __('cookies.text') }}</p>
            <div class="cookie-popup-actions">
                <button id="cookie-manage-prefs" class="cookie-btn cookie-btn-manage">{{ __('cookies.manage_preferences') }}</button>
                <button id="cookie-reject-all" class="cookie-btn cookie-btn-reject">{{ __('cookies.reject_all') }}</button>
                <button id="cookie-accept-all" class="cookie-btn cookie-btn-accept">{{ __('cookies.accept_all') }}</button>
            </div>
            <div class="cookie-popup-links">
                <a href="{{ $bannerCookiesUrl }}">{{ __('cookies.policy_link') }}</a>
                <a href="{{ $bannerTermsUrl }}">{{ __('cookies.terms_link') }}</a>
            </div>
        </div>
    </div>

    <!-- ===== Cookie Preferences Modal ===== -->
    <div id="cookie-preferences-modal" class="cookie-preferences-modal" style="display: none; --cookie-bg: {{ $cookieBg }}; --cookie-text: {{ $cookieText }}; --cookie-btn-accept: {{ $cookieBtnAccept }}; --cookie-btn-reject: {{ $cookieBtnReject }};">
        <div class="modal-content">
            <div class="modal-header">
                <h3 aria-level="2">{{ __('cookies.modal_title') }}</h3>
                <button id="cookie-modal-close" class="modal-close-btn">×</button>
            </div>
            <div class="modal-body">
                <p>{{ __('cookies.modal_intro') }}</p>

                <!-- Strictly Necessary Cookies -->
                <div class="cookie-category">
                    <div class="category-header">
                        <h4 aria-level="3">{{ __('cookies.cat_necessary_title') }}</h4>
                        <label class="switch always-on">
                            <input type="checkbox" checked disabled>
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <p>{{ __('cookies.cat_necessary_desc') }}</p>
                </div>

                <!-- Analytics Cookies -->
                <div class="cookie-category">
                    <div class="category-header">
                        <h4 aria-level="3">{{ __('cookies.cat_analytics_title') ?: 'Cookies de Analítica' }}</h4>
                        <label class="switch">
                            <input type="checkbox" id="cookie-pref-analytics">
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <p>{{ __('cookies.cat_analytics_desc') ?: 'Nos permiten medir el tráfico y analizar tu comportamiento para mejorar nuestro servicio.' }}</p>
                </div>

                {{-- Publicidad: solo en los sitios que cargan etiquetas de anuncios (ajuste cookies_targeting_enabled).
                     Sin casilla, «Guardar» deja la publicidad apagada y solo «Aceptar todo» la activa. --}}
                @if(site_setting('cookies_targeting_enabled', '0') == '1')
                <div class="cookie-category">
                    <div class="category-header">
                        <h4 aria-level="3">{{ __('cookies.cat_targeting_title') }}</h4>
                        <label class="switch">
                            <input type="checkbox" id="cookie-pref-targeting">
                            <span class="slider round"></span>
                        </label>
                    </div>
                    <p>{{ __('cookies.cat_targeting_desc') }}</p>
                </div>
                @endif
            </div>
            <div class="modal-footer">
                <button id="cookie-modal-accept-all" class="cookie-btn cookie-btn-accept">{{ __('cookies.accept_all') }}</button>
                <button id="cookie-modal-save" class="cookie-btn cookie-btn-manage">{{ __('cookies.save_preferences') }}</button>
                <button id="cookie-modal-reject-all" class="cookie-btn cookie-btn-reject">{{ __('cookies.reject_all') }}</button>
            </div>
        </div>
    </div>
    @endif

    <script src="{{ asset('themes/default/js/vendor/jquery-1.12.4.min.js') }}"></script>

{{-- Nice Select 2 JS --}}
<script src="/assets/vendor/nice-select2/nice-select2.min.js"></script>

<script src="{{ asset('themes/default/js/popper.min.js') }}"></script>
<script src="{{ asset('themes/default/js/bootstrap.min.js') }}"></script>
<script src="{{ asset('themes/default/js/jquery.slicknav.min.js') }}"></script>
<!-- <script src="{{ asset('themes/default/js/owl.carousel.min.js') }}"></script> -->
<!-- <script src="{{ asset('themes/default/js/slick.min.js') }}"></script> -->
<script src="{{ asset('themes/default/js/wow.min.js') }}"></script>
<script src="{{ asset('themes/default/js/animated.headline.js') }}"></script>
<script src="{{ asset('themes/default/js/jquery.magnific-popup.js') }}"></script>
@php
    $scrollToTopEnabled = themeOption('scroll_to_top.scroll_to_top_enabled', true);
    $showScrollToTop = $scrollToTopEnabled === true || $scrollToTopEnabled === 1 || $scrollToTopEnabled === '1' || $scrollToTopEnabled === null;
@endphp
@if($showScrollToTop)
<script src="{{ asset('themes/default/js/jquery.scrollUp.min.js') }}"></script>
@endif
{{-- DESACTIVADO - nice-select interfiere con selectores de idioma --}}
{{-- <script src="{{ asset('themes/default/js/jquery.nice-select.min.js') }}"></script> --}}
<script src="{{ asset('themes/default/js/jquery.sticky.js') }}"></script>
<script src="{{ asset('themes/default/js/contact.js') }}"></script>
<script src="{{ asset('themes/default/js/jquery.form.js') }}"></script>
<script src="{{ asset('themes/default/js/jquery.validate.min.js') }}"></script>
<script src="{{ asset('themes/default/js/mail-script.js') }}"></script>
<script src="{{ asset('themes/default/js/jquery.ajaxchimp.min.js') }}"></script>
<script src="{{ asset('themes/default/js/plugins.js') }}"></script>
<script src="{{ asset('themes/default/js/main.js') }}"></script>

{{-- Fix para data-background - ejecuta inmediatamente --}}
<script>
(function($) {
    // Aplicar background images inmediatamente
    $("[data-background]").each(function() {
        var bg = $(this).attr("data-background");
        if (bg) {
            $(this).css({
                "background-image": "url(" + bg + ")",
                "background-size": "cover",
                "background-position": "center center",
                "background-repeat": "no-repeat"
            });
        }
    });
})(jQuery);
</script>

	{{-- Swiper JS local: los sliders (SliderHelper) ya incluyen el suyo; aquí solo si hay un .swiper sin inicializar --}}
<script>if(!window.Swiper&&document.querySelector('.swiper,.swiper-container')){var s=document.createElement('script');s.src='/assets/js/swiper-bundle.min.js';document.body.appendChild(s);}</script>
{{-- Slick Carousel JS (local) --}}
<script src="{{ asset('vendor/slick/slick.min.js') }}"></script>
{{-- Owl Carousel JS (local) --}}
<script src="{{ asset('vendor/owl-carousel/owl.carousel.min.js') }}"></script>




	
	
{{-- Web Analytics - debe cargarse ANTES que cookie-consent para que window.MuseDockAnalytics exista --}}
<script src="{{ asset('js/analytics.js') }}?v={{ @filemtime(APP_ROOT . '/public/assets/js/analytics.js') ?: '1' }}" data-consent-required="{{ \Screenart\Musedock\Services\WebAnalytics::consentRequired() ? '1' : '0' }}"></script>

@if(site_setting('cookies_enabled', '1') == '1')
<script src="{{ asset('themes/default/js/cookie-consent.js') }}?v={{ filemtime(public_path('assets/themes/default/js/cookie-consent.js')) ?: time() }}"></script>
@endif

{{-- Prism.js — syntax highlighting para bloques de código (solo si hay <pre> en la página) --}}
<script>
if (document.querySelector('pre code[class*="language-"]')) {
    var ps = document.createElement('script');
    ps.src = '/assets/vendor/prism/prism.min.js';
    ps.onload = function() {
        ['markup','css','javascript','php','bash','sql','json','python'].forEach(function(l) {
            var s = document.createElement('script');
            s.src = '/assets/vendor/prism/prism-' + l + '.min.js';
            document.head.appendChild(s);
        });
    };
    document.head.appendChild(ps);
}
</script>

@php
    $tenantId = tenant()['id'] ?? null;
    $themeSlug = themeConfig('slug', 'default');
    $tenantThemePrefix = $tenantId ? "tenant_{$tenantId}/{$themeSlug}" : $themeSlug;
    $customJsPath = public_path("assets/themes/{$tenantThemePrefix}/js/custom.js");
    $customJsContent = file_exists($customJsPath) ? trim(file_get_contents($customJsPath)) : '';
@endphp

@if(!empty($customJsContent))
    {{-- 2026-11-30: antes bastaba con que el texto contuviera «<script» (p. ej. en un comentario) para
         imprimirlo sin etiqueta y el código salía como texto en la página (screenai.es). Ahora solo se
         inyecta tal cual si EMPIEZA por <script; si no, se envuelve y se neutraliza un «</script» interno. --}}
    @if(preg_match('/^\s*<script\b/i', $customJsContent))
        {!! $customJsContent !!}
    @else
        <script>{!! preg_replace('#</(script)#i', '<\\/$1', $customJsContent) !!}</script>
    @endif
@endif

<script>
// Forzar lightbox en enlaces con data-lightbox o clase .lightbox aunque no haya galería previa
document.addEventListener('DOMContentLoaded', function() {
    if (typeof jQuery === 'undefined' || !jQuery.fn.magnificPopup || window.lightbox || window.musedockGalleryLightbox) {
        return;
    }
    var $ = jQuery;
    var $links = $('a[data-lightbox]:not([data-lightbox^="gallery-"]), a.lightbox').not('.md-mfp-bound');
    if ($links.length) {
        $links.magnificPopup({
            type: 'image',
            gallery: { enabled: true }
        });
        $links.addClass('md-mfp-bound');
    }

    // Lightbox automático para imágenes en el contenido de la página
    // 1. Convertir enlaces a imágenes (target="_blank") en lightbox
    $('.page-body a[href]').each(function() {
        var $a = $(this);
        // Solo enlaces que contienen una imagen y apuntan a un archivo de imagen
        var href = $a.attr('href') || '';
        if (!$a.find('img').length) return;
        if (!href.match(/\.(jpg|jpeg|png|gif|webp|svg)(\/[a-z]*)?(\?.*)?$/i) && !href.match(/\/media\//)) return;
        // Saltar si está dentro de slider, gallery, hero, nav
        if ($a.closest('.swiper, .gallery-container, .portrait-lightbox, .element-hero, header, footer, nav').length) return;
        // Saltar si ya es lightbox
        if ($a.hasClass('md-mfp-bound') || $a.hasClass('page-content-lightbox')) return;
        // Convertir: quitar target="_blank" y marcar como lightbox
        $a.removeAttr('target').removeAttr('rel');
        $a.addClass('page-content-lightbox');
        $a.css('cursor', 'zoom-in');
    });

    // 2. Imágenes sueltas sin enlace: envolverlas en <a> para lightbox
    //    Configurable via panel de apariencia (typography.content_auto_lightbox)
    //    Solo para imágenes suficientemente grandes (>400px) — laureles, badges e iconos no se amplían
    @php $__autoLightbox = themeOption('typography.content_auto_lightbox', true); @endphp
    @if($__autoLightbox)
    $('.page-body img').each(function() {
        var $img = $(this);
        if ($img.closest('a, .swiper, .gallery-container, .portrait-lightbox, .element-hero, header, footer, nav').length) return;
        var w = parseInt($img.attr('width') || $img.prop('naturalWidth') || 0);
        var h = parseInt($img.attr('height') || $img.prop('naturalHeight') || 0);
        if (w < 400 || h < 250) return;
        var src = $img.attr('src');
        if (!src) return;
        // Heredar el display de la imagen para no romper centrado ni layouts inline
        var imgDisplay = window.getComputedStyle(this).display;
        var linkCss = { cursor: 'zoom-in', textDecoration: 'none' };
        if (imgDisplay === 'block') {
            linkCss.display = 'block';
        } else {
            linkCss.display = 'inline';
        }
        var $link = $('<a>', {
            href: src,
            'class': 'page-content-lightbox',
            css: linkCss
        });
        $img.wrap($link);
    });
    @endif

    // 3. Inicializar Magnific Popup en todos los lightbox del contenido
    // Incluye los enlaces de imagen de entrevistas/reportajes (a.interview-lb), que llevan
    // md-mfp-bound para que no se envuelvan solos y por eso nadie más los activaba.
    var $contentLinks = $('.page-body .page-content-lightbox, .page-body a.interview-lb').addClass('page-content-lightbox');
    if ($contentLinks.length) {
        $contentLinks.magnificPopup({
            type: 'image',
            gallery: { enabled: true, tCounter: '%curr% / %total%' },
            zoom: { enabled: true, duration: 300, easing: 'ease-in-out' },
            image: { titleSrc: function(item) { return item.el.find('img').attr('alt') || ''; } },
            callbacks: {
                open: function() { $('html, body').addClass('mfp-helper'); },
                close: function() { $('html, body').removeClass('mfp-helper'); }
            }
        });
    }

    // Aplicar mfp-helper a TODOS los magnificPopup del sitio
    $(document).on('mfpOpen', function() { $('html, body').addClass('mfp-helper'); });
    $(document).on('mfpClose', function() { $('html, body').removeClass('mfp-helper'); });
});
</script>

{{-- Nice Select 2 Initialization --}}
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Inicializar Nice Select 2 en el select de idiomas del footer
    var footerLangSelect = document.getElementById('language-select');
    if (footerLangSelect && typeof NiceSelect !== 'undefined') {
        NiceSelect.bind(footerLangSelect, {
            searchable: false,
            placeholder: 'select'
        });
    }

    // Inicializar Nice Select 2 en el select de idiomas móvil
    var mobileLangSelect = document.getElementById('mobile-lang-switcher');
    if (mobileLangSelect && typeof NiceSelect !== 'undefined') {
        NiceSelect.bind(mobileLangSelect, {
            searchable: false,
            placeholder: 'select'
        });
    }
});
</script>


{{-- Topbar live clock --}}
@if(themeOption('topbar.topbar_clock', false) && themeOption('topbar.topbar_enabled', true))
<script>
(function() {
    var el = document.getElementById('topbarLiveClock');
    if (!el) return;
    var tz = @json(themeOption('topbar.topbar_clock_timezone', 'Europe/Madrid'));
    var locale = @json((function_exists('detectLanguage') && function_exists('site_default_language') && detectLanguage() !== site_default_language()) ? detectLanguage() : themeOption('topbar.topbar_clock_locale', 'es'));
    var localeMap = {'es':'es-ES','en':'en-US','fr':'fr-FR','it':'it-IT','de':'de-DE','pt':'pt-PT','ca':'ca-ES','el':'el-GR'};
    var fullLocale = localeMap[locale] || 'es-ES';
    var dateOpts = {weekday:'short',year:'numeric',month:'short',day:'numeric',timeZone:tz};
    var timeOpts = {hour:'numeric',minute:'2-digit',second:'2-digit',timeZone:tz,hour12:locale==='en'};
    var dateFmt, timeFmt;
    try { dateFmt = new Intl.DateTimeFormat(fullLocale, dateOpts); timeFmt = new Intl.DateTimeFormat(fullLocale, timeOpts); }
    catch(e) { dateFmt = new Intl.DateTimeFormat('es-ES', dateOpts); timeFmt = new Intl.DateTimeFormat('es-ES', timeOpts); }
    function tick() {
        var now = new Date();
        var d = dateFmt.format(now); d = d.charAt(0).toUpperCase() + d.slice(1);
        el.innerHTML = '<i class="fas fa-clock" style="margin-right:5px;font-size:11px;"></i>' + d + ' \u00B7 ' + timeFmt.format(now);
    }
    tick(); setInterval(tick, 1000);
})();
</script>
@endif

{{-- Search Overlay --}}
@include('partials._search-overlay')

{{-- Codigo personalizado del tenant antes de </body> --}}
@php $_customBodyEndCode = site_setting('custom_body_end_code', ''); @endphp
@if(!empty($_customBodyEndCode))
{!! $_customBodyEndCode !!}
@endif

{{-- Scripts adicionales  --}}
@stack('scripts')


  {{-- Refresco de token CSRF: las páginas servidas desde html-cache llevan un token de otra sesión --}}
  <script>
  document.addEventListener('DOMContentLoaded', function() {
    if (window.MuseDockCachedCsrf) return;
    var inputs = document.querySelectorAll('input[name="_csrf"], input[name="_token"]');
    if (!inputs.length) return;
    fetch('/csrf-token', { credentials: 'same-origin', cache: 'no-store' })
      .then(function(r) { return r.json(); })
      .then(function(d) {
        if (d && d.token) inputs.forEach(function(i) { i.value = d.token; });
        if (d && d.ft) {
          // Formularios de newsletter pegados en widgets o páginas sin el campo antispam: se les añade
          document.querySelectorAll('form[action$="/newsletter/subscribe"]').forEach(function(f) {
            if (!f.querySelector('input[name="_ft"]')) { var h = document.createElement('input'); h.type = 'hidden'; h.name = '_ft'; f.appendChild(h); }
          });
          document.querySelectorAll('input[name="_ft"]').forEach(function(i) { i.value = d.ft; });
        }
      })
      .catch(function() {});
  });
  // Altas a la newsletter por fetch: la respuesta se ve en el propio formulario (widgets, páginas y
  // html-cache no pueden pintar el aviso flash). Si fetch falla, envío normal.
  document.addEventListener('submit', function(ev) {
    var f = ev.target;
    if (!f || !f.matches || !f.matches('form[action$="/newsletter/subscribe"]') || !window.fetch || !window.FormData) return;
    ev.preventDefault();
    var btn = f.querySelector('button[type="submit"]'); if (btn) btn.disabled = true;
    var msg = f.querySelector('.md-nl-msg');
    if (!msg) { msg = document.createElement('p'); msg.className = 'md-nl-msg'; msg.setAttribute('role', 'status'); msg.style.cssText = 'margin:.8rem 0 0;font-size:.9rem;font-weight:600'; f.appendChild(msg); }
    fetch(f.action, { method: 'POST', body: new FormData(f), credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
      .then(function(r) { return r.json(); })
      .then(function(d) {
        msg.textContent = (d && d.message) || '';
        msg.style.color = d && d.ok ? '#1e8449' : '#c0392b';
        if (d && d.ok) { var em = f.querySelector('input[name="email"]'); if (em) em.value = ''; }
        if (btn) btn.disabled = false;
      })
      .catch(function() { if (btn) btn.disabled = false; f.submit(); });
  });
  </script>
  {{-- Antispam de la newsletter (2026-12-12): prueba de JavaScript en TODOS los formularios de alta. El navegador
       añade _jsv=1 y _js = sello de tiempo al revés al escribir o enviar; el servidor descarta las altas sin ella. --}}
  <script>
  (function () {
    function proof(f) {
      if (!f || !f.matches || !f.matches('form[action$="/newsletter/subscribe"]')) return;
      ['_jsv', '_js'].forEach(function (n) { if (!f.querySelector('input[name="' + n + '"]')) { var h = document.createElement('input'); h.type = 'hidden'; h.name = n; f.appendChild(h); } });
      var t = f.querySelector('input[name="_ft"]');
      f.querySelector('input[name="_jsv"]').value = '1';
      f.querySelector('input[name="_js"]').value = t ? String(t.value).split('').reverse().join('') : '';
    }
    document.addEventListener('submit', function (ev) { proof(ev.target); }, true);
    document.addEventListener('input', function (ev) { proof(ev.target && ev.target.form); }, true);
  })();
  </script>
  {!! function_exists('turnstile_newsletter_script') ? turnstile_newsletter_script() : '' !!}
</body>
</html>
