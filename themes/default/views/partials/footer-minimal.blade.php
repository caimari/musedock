{{-- Footer Layout: Minimal (copyright + legal links) --}}
@php
    \Screenart\Musedock\Services\TranslationService::setContext('tenant');
    $currentLang = function_exists('detectLanguage') ? detectLanguage() : ($_SESSION['lang'] ?? site_setting('language', 'es'));
    \Screenart\Musedock\Services\TranslationService::load($currentLang, 'tenant');
    $__bl = $currentLang;
@endphp
<footer class="footer-minimal">
    @if(site_setting('footer_newsletter_enabled', '0') === '1')
    {{-- Newsletter (solo si el sitio la activa; 2026-12-13, Angeles Fest/Post) --}}
    {{-- El pie minimal no usa color de títulos: título y entradilla con el color del texto del pie, para que se lean --}}
    @php
        // Texto blanco sobre fondo oscuro y casi negro sobre fondo claro (luminancia del color de fondo del pie)
        $__fnBg = ltrim((string) themeOption('footer.footer_bg_color', '#1a1a1a'), '#');
        if (strlen($__fnBg) === 3) { $__fnBg = $__fnBg[0].$__fnBg[0].$__fnBg[1].$__fnBg[1].$__fnBg[2].$__fnBg[2]; }
        $__fnLum = ctype_xdigit($__fnBg) && strlen($__fnBg) === 6 ? (0.299 * hexdec(substr($__fnBg, 0, 2)) + 0.587 * hexdec(substr($__fnBg, 2, 2)) + 0.114 * hexdec(substr($__fnBg, 4, 2))) / 255 : 0.1;
        $__fnText = $__fnLum < 0.5 ? '#ffffff' : '#1f1f1f';
    @endphp
    <style>.footer-minimal-newsletter .md-footer-newsletter h3{color:{{ $__fnText }} !important}.footer-minimal-newsletter .md-footer-newsletter p,.footer-minimal-newsletter .md-footer-newsletter small,.footer-minimal-newsletter .md-nl-consent{color:{{ $__fnText }} !important;opacity:.85}.footer-minimal-newsletter .md-nl-consent a{color:{{ $__fnText }} !important}</style>
    <div class="footer-minimal-newsletter" style="background-color: var(--footer-bg-color, #1a1a1a); color: var(--footer-text-color, #ddd); padding: 34px 0 8px; border-bottom: 1px solid rgba(255,255,255,.08);">
        <div class="container" style="max-width: 560px;">
            @include('partials.footer-newsletter', ['nlForceColor' => $__fnText])
        </div>
    </div>
    @endif
    {{-- Copyright bar: site name + year left, social icons right --}}
    <div class="footer-minimal-copyright" style="background-color: var(--footer-bg-color, #1a1a1a);">
        <div class="container">
            <div class="footer-minimal-copyright-inner">
                @php
                    $footerCopyright = site_setting('footer_copyright', '');
                    if (empty(trim($footerCopyright))) {
                        $footerCopyright = '&copy; ' . date('Y') . ' ' . site_setting('site_name', 'MuseDock');
                    }
                @endphp
                <p style="color: var(--footer-text-color, #ccc); margin: 0;">
                    {!! $footerCopyright !!}
                </p>
                <div class="footer-minimal-social">
                    @if(site_setting('social_facebook', ''))
                        <a href="{{ site_setting('social_facebook') }}" target="_blank" rel="noopener" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>
                    @endif
                    @if(site_setting('social_twitter', ''))
                        <a href="{{ site_setting('social_twitter') }}" target="_blank" rel="noopener" aria-label="Twitter"><i class="fab fa-twitter"></i></a>
                    @endif
                    @if(site_setting('social_instagram', ''))
                        <a href="{{ site_setting('social_instagram') }}" target="_blank" rel="noopener" aria-label="Instagram"><i class="fab fa-instagram"></i></a>
                    @endif
                    @if(site_setting('social_linkedin', ''))
                        <a href="{{ site_setting('social_linkedin') }}" target="_blank" rel="noopener" aria-label="LinkedIn"><i class="fab fa-linkedin-in"></i></a>
                    @endif
                    @if(site_setting('social_youtube', ''))
                        <a href="{{ site_setting('social_youtube') }}" target="_blank" rel="noopener" aria-label="YouTube"><i class="fab fa-youtube"></i></a>
                    @endif
                    @if(site_setting('social_tiktok', ''))
                        <a href="{{ site_setting('social_tiktok') }}" target="_blank" rel="noopener" aria-label="TikTok"><i class="fab fa-tiktok"></i></a>
                    @endif
                    @if(site_setting('social_vimeo', ''))
                        <a href="{{ site_setting('social_vimeo') }}" target="_blank" rel="noopener" aria-label="Vimeo"><i class="fab fa-vimeo-v"></i></a>
                    @endif
                    @if(site_setting('social_pinterest', ''))
                        <a href="{{ site_setting('social_pinterest') }}" target="_blank" rel="noopener" aria-label="Pinterest"><i class="fab fa-pinterest"></i></a>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Legal links bar --}}
    <div class="footer-minimal-legal">
        <div class="container">
            @php
                $pdo = \Screenart\Musedock\Database::connect();
                $tenantId = tenant_id();

                // Verificar menú footer-legal personalizado
                if ($tenantId) {
                    $stmt = $pdo->prepare("SELECT id FROM site_menus WHERE location = 'footer-legal' AND tenant_id = ? LIMIT 1");
                    $stmt->execute([$tenantId]);
                } else {
                    $stmt = $pdo->prepare("SELECT id FROM site_menus WHERE location = 'footer-legal' AND tenant_id IS NULL LIMIT 1");
                    $stmt->execute();
                }
                $hasFooterLegalMenu = !empty($stmt->fetch(\PDO::FETCH_ASSOC));

                // Resolver URLs legales
                $legalPageUrl = function(array $slugCandidates, string $defaultSlug) use ($pdo, $tenantId) {
                    $prefix = function_exists('page_prefix') ? page_prefix() : 'p';
                    $prefix = $prefix ? '/' . ltrim($prefix, '/') . '/' : '/';
                    // Mismo criterio de antes (primer nombre, por prioridad, con página publicada o slug de páginas),
                    // pero todos los nombres se consultan de una vez en lugar de 2 consultas por nombre
                    $found = \Screenart\Musedock\Helpers\LegalPageUrl::firstExisting($pdo, $tenantId ? (int) $tenantId : null, $slugCandidates);
                    if ($found !== null) return url($prefix . $found);
                    return url(page_url($defaultSlug));
                };

                \Screenart\Musedock\Helpers\LegalPageUrl::preload($pdo, $tenantId ? (int) $tenantId : null, [
                    'aviso-legal', 'legal', 'aviso_legal', 'privacy', 'privacidad', 'politica-de-privacidad',
                    'cookie-policy', 'cookies', 'politica-de-cookies', 'terms-and-conditions', 'terminos-y-condiciones', 'terminos', 'terms',
                ]);
                $urlAvisoLegal = $legalPageUrl(['aviso-legal', 'legal', 'aviso_legal'], 'aviso-legal');
                $urlPrivacidad = $legalPageUrl(['privacy', 'privacidad', 'politica-de-privacidad'], 'privacy');
                $urlCookies    = $legalPageUrl(['cookie-policy', 'cookies', 'politica-de-cookies'], 'cookie-policy');
                $urlTerminos   = $legalPageUrl(['terms-and-conditions', 'terminos-y-condiciones', 'terminos', 'terms'], 'terms-and-conditions');

                // Diario ilustrado: en una visita con prefijo de idioma (/es/…), el enlace lleva a esa versión si la ruta la tiene
                $__legalLang = themeOption('blog.blog_layout', 'grid') === 'journal' ? \Screenart\Musedock\Services\LanguageUrl::prefixLanguage() : null;
                if ($__legalLang) {
                    $__legalLocal = function (string $u) use ($__legalLang): string {
                        $path = (string) parse_url($u, PHP_URL_PATH);
                        return \Screenart\Musedock\Services\LanguageUrl::isMultilingualPath($path) && !str_starts_with($path, "/{$__legalLang}/") ? url("/{$__legalLang}{$path}") : $u;
                    };
                    $urlAvisoLegal = $__legalLocal($urlAvisoLegal);
                    $urlPrivacidad = $__legalLocal($urlPrivacidad);
                    $urlCookies = $__legalLocal($urlCookies);
                    $urlTerminos = $__legalLocal($urlTerminos);
                }
            @endphp

            @if($hasFooterLegalMenu)
                @custommenu('footer-legal', null, [
                    'nav_class' => 'footer-minimal-nav',
                    'li_class' => 'footer-minimal-nav-item',
                    'a_class' => 'footer-minimal-nav-link',
                ])
            @else
                <ul class="footer-minimal-nav">
                    <li class="footer-minimal-nav-item">
                        <a href="{{ $urlAvisoLegal }}" class="footer-minimal-nav-link">{{ ['en' => 'Legal Notice', 'ca' => 'Avís legal', 'de' => 'Impressum', 'fr' => 'Mentions légales', 'it' => 'Note legali', 'el' => 'Νομική σημείωση'][$__bl] ?? 'Aviso Legal' }}</a>
                    </li>
                    <li class="footer-minimal-nav-item">
                        <a href="{{ $urlPrivacidad }}" class="footer-minimal-nav-link">{{ ['en' => 'Privacy Policy', 'ca' => 'Política de privadesa', 'de' => 'Datenschutzerklärung', 'fr' => 'Politique de confidentialité', 'it' => 'Informativa sulla privacy', 'el' => 'Πολιτική απορρήτου'][$__bl] ?? 'Política de Privacidad' }}</a>
                    </li>
                    <li class="footer-minimal-nav-item">
                        <a href="{{ $urlCookies }}" class="footer-minimal-nav-link">{{ ['en' => 'Cookie Policy', 'ca' => 'Política de galetes', 'de' => 'Cookie-Richtlinie', 'fr' => 'Politique de cookies', 'it' => 'Cookie policy', 'el' => 'Πολιτική cookies'][$__bl] ?? 'Política de Cookies' }}</a>
                    </li>
                    <li class="footer-minimal-nav-item">
                        <a href="{{ $urlTerminos }}" class="footer-minimal-nav-link">{{ ['en' => 'Terms & Conditions', 'ca' => 'Termes i condicions', 'de' => 'Nutzungsbedingungen', 'fr' => 'Conditions générales', 'it' => 'Termini e condizioni', 'el' => 'Όροι και προϋποθέσεις'][$__bl] ?? 'Términos y Condiciones' }}</a>
                    </li>
                    @php
                        $cookieIconEnabled = themeOption('footer.footer_cookie_icon_enabled', site_setting('cookies_show_icon', '1') == '1');
                    @endphp
                    @if(site_setting('cookies_enabled', '1') == '1' && $cookieIconEnabled)
                    @php
                        $cookieIconType = themeOption('footer.footer_cookie_icon', 'emoji');
                        switch ($cookieIconType) {
                            case 'fa-cookie':       $cookieIconHtml = '<i class="fas fa-cookie me-1"></i>'; break;
                            case 'fa-cookie-bite':   $cookieIconHtml = '<i class="fas fa-cookie-bite me-1"></i>'; break;
                            case 'fa-shield-alt':    $cookieIconHtml = '<i class="fas fa-shield-alt me-1"></i>'; break;
                            case 'fa-cog':           $cookieIconHtml = '<i class="fas fa-cog me-1"></i>'; break;
                            case 'none':             $cookieIconHtml = ''; break;
                            default:                 $cookieIconHtml = ''; break;
                        }
                    @endphp
                    <li class="footer-minimal-nav-item">
                        <button type="button" id="open-cookie-settings" class="footer-minimal-nav-link" style="background: none; border: none; cursor: pointer; padding: 0; font-family: inherit;">{!! $cookieIconHtml !!}{{ ['en' => 'Cookie Settings', 'ca' => 'Configuració de galetes', 'de' => 'Cookie-Einstellungen', 'fr' => 'Paramètres des cookies', 'it' => 'Impostazioni dei cookie', 'el' => 'Ρυθμίσεις cookies'][$__bl] ?? 'Configuración de Cookies' }}</button>
                    </li>
                    @endif
                </ul>
            @endif

            {{-- Selector de idioma en el pie (opción del tema «footer.footer_lang_selector», desactivada por defecto) --}}
            @php
                $__footLangs = [];
                if (themeOption('footer.footer_lang_selector', false) && site_setting('force_lang', '') === '' && site_setting('show_language_switcher', '1') !== '0') {
                    try {
                        $stmt = $pdo->prepare($tenantId
                            ? "SELECT code, name FROM languages WHERE tenant_id = ? AND active = 1 ORDER BY order_position ASC, id ASC"
                            : "SELECT code, name FROM languages WHERE tenant_id IS NULL AND active = 1 ORDER BY order_position ASC, id ASC");
                        $stmt->execute($tenantId ? [$tenantId] : []);
                        $__footLangs = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                    } catch (\Throwable $e) {
                        $__footLangs = [];
                    }
                }
            @endphp
            @if(count($__footLangs) > 1)
                <div class="footer-minimal-lang">
                    <label for="footer-lang-select"><i class="fas fa-globe" aria-hidden="true"></i> <span class="visually-hidden">{{ ['en' => 'Language', 'ca' => 'Llengua', 'de' => 'Sprache', 'fr' => 'Langue', 'it' => 'Lingua', 'el' => 'Γλώσσα'][$__bl] ?? 'Idioma' }}</span></label>
                    <select id="footer-lang-select" onchange="if(this.value){window.location.href='?lang='+encodeURIComponent(this.value);}" aria-label="{{ ['en' => 'Language', 'ca' => 'Llengua', 'de' => 'Sprache', 'fr' => 'Langue', 'it' => 'Lingua', 'el' => 'Γλώσσα'][$__bl] ?? 'Idioma' }}">
                        @foreach($__footLangs as $__fl)
                            <option value="{{ $__fl['code'] }}" {{ $__bl === $__fl['code'] ? 'selected' : '' }}>{{ $__fl['name'] }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
    </div>
</footer>

<style>
.footer-minimal-copyright {
    padding: 18px 0;
}
.footer-minimal-copyright-inner {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 16px;
}
.footer-minimal-copyright p {
    margin: 0 !important;
    padding: 0 !important;
    font-size: 0.85rem;
}
.footer-minimal-social {
    display: flex;
    align-items: center;
    gap: 2px;
    flex-shrink: 0;
}
.footer-minimal-social a {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 32px;
    height: 32px;
    color: var(--footer-icon-color, var(--footer-text-color, #ccc)) !important;
    text-decoration: none !important;
    font-size: 14px;
    border-radius: 50%;
    transition: color 0.2s, background 0.2s;
}
.footer-minimal-social a:hover {
    color: var(--footer-link-hover-color, #fff) !important;
    background: rgba(255,255,255,0.1);
}
.footer-minimal-legal {
    background: #fff;
    padding: 14px 0;
    border-top: 1px solid #eee;
    text-align: center;
}
.footer-minimal-lang {
    margin-top: 12px;
    display: flex;
    justify-content: center;
    align-items: center;
    gap: 8px;
    color: #666;
    font-size: 0.8rem;
}
.footer-minimal-lang select {
    font: inherit;
    color: #444;
    background: #fff;
    border: 1px solid #ddd;
    border-radius: 999px;
    padding: 4px 12px;
    cursor: pointer;
}
.footer-minimal-nav {
    list-style: none;
    padding: 0;
    margin: 0;
    display: inline-flex;
    flex-wrap: wrap;
    gap: 6px 20px;
    justify-content: center;
}
.footer-minimal-nav-link {
    color: #666;
    font-size: 0.8rem;
    text-decoration: none;
    transition: color 0.2s;
}
.footer-minimal-nav-link:hover {
    color: #333;
    text-decoration: underline;
}
@media (max-width: 575px) {
    .footer-minimal-copyright-inner {
        flex-direction: column;
        text-align: center;
        gap: 12px;
    }
    .footer-minimal-nav {
        flex-direction: column;
        gap: 8px;
    }
}
</style>
