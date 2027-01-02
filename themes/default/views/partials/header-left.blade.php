@php
    $headerSticky = $headerSticky ?? false;
    $ctaEnabled = $ctaEnabled ?? false;
    $ctaUrl = $ctaUrl ?? '#';
    $ctaText = $ctaText ?? '';
    $langSelectorEnabled = $langSelectorEnabled ?? false;
    $headerSearchEnabled = $headerSearchEnabled ?? false;
    $showLangSelector = $showLangSelector ?? false;
    $currentLang = $currentLang ?? 'es';
    $languages = $languages ?? [];
@endphp

<header class="musedock-header {{ $headerSticky ? 'enable-sticky' : '' }} header-layout-left" id="main-header">
    <div class="container">
        <div class="header-container header-left-container">
            <div class="header-left-group">
                <div class="header-logo">
                    @php
                        $taglineEnabled = themeOption('header.header_tagline_enabled', true);
                        $showSubtitle = site_setting('show_subtitle', '1') === '1';
                        $siteTagline = site_setting('site_subtitle', '');
                    @endphp
                    <a href="{{ url('/') }}" class="header-brand-link">
                        @php
                            $showLogo = site_setting('show_logo', '1') === '1';
                            $showTitle = site_setting('show_title', '0') === '1';
                            $siteName = site_setting('site_name', '');
                            $logoPath = site_setting('site_logo', '');
                            $defaultLogo = asset('img/musedock_logo.png');
                        @endphp

                        <div class="header-brand-block">
                            <div class="header-brand-top">
                                @if($showLogo)
                                    <img src="{{ logo_variant_url($logoPath ? public_file_url($logoPath) : $defaultLogo, max(40, (int) themeOption('header.header_logo_max_height', '45'))) }}"
                                         alt="{{ $siteName }}"
                                         class="header-brand-logo"
                                         onerror="this.onerror=null; this.src='{{ $defaultLogo }}';">
                                @endif

                                @if($showTitle)
                                    @php
                                        $logoTextColor = themeOption('header.header_logo_text_color', '#111827');
                                        $logoFontFamily = themeOption('header.header_logo_font', 'inherit');
                                    @endphp
                                    <span class="site-title" style="font-size: 24px; font-weight: bold; color: {{ $logoTextColor }}; font-family: {!! $logoFontFamily !!};">
                                        {{ $siteName }}
                                    </span>
                                @endif
                            </div>

                            @if($taglineEnabled && $showSubtitle && !empty($siteTagline))
                                <div class="header-site-tagline">{{ $siteTagline }}</div>
                            @endif
                        </div>
                    </a>
                </div>

                <div class="header-menu">
                    <nav class="main-navigation">
                        @custommenu('nav', null, [
                            'ul_id' => 'main-menu',
                            'nav_class' => '',
                            'li_class' => '',
                            'a_class' => '',
                            'submenu_class' => 'submenu'
                        ])
                    </nav>
                </div>
            </div>

            <div class="header-actions">
                @include('partials._header-extras')

                @if($ctaEnabled)
                    <a href="{{ $ctaUrl }}" class="header-btn">
                        {{ $ctaText }}
                    </a>
                @endif

                @include('partials._header-search')

                @if($langSelectorEnabled && $showLangSelector)
                    <div class="lang-select">
                        <button type="button" class="lang-btn">
                            {{ strtoupper($currentLang) }}
                        </button>
                        <div class="lang-dropdown">
                            @foreach($languages as $lang)
                                <a href="{{ language_switch_url($lang['code']) }}"{!! language_switch_rel($lang['code']) !!} class="lang-option {{ $currentLang == $lang['code'] ? 'active' : '' }}">
                                    {{ $lang['name'] ?? strtoupper($lang['code']) }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
                @include('partials._user-menu')

                @if(menu_has_items('nav'))
                <button type="button" class="menu-toggle" id="menu-toggle" aria-label="{{ ['en' => 'Open menu', 'ca' => 'Obre el menú', 'fr' => 'Ouvrir le menu', 'it' => 'Apri il menu', 'de' => 'Menü öffnen', 'el' => 'Άνοιγμα μενού'][detectLanguage()] ?? 'Abrir menú' }}">
                    <span></span>
                    <span></span>
                    <span></span>
                </button>
                @endif
            </div>
        </div>
    </div>
</header>
