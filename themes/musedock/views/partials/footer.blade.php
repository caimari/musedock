@php
$currentLang = detectLanguage();
$footerDesc = translatable_site_setting('footer_short_description', $currentLang, '');
$footerCopyright = site_setting('footer_copyright', '© Copyright ' . date('Y') . ' ' . site_setting('site_name', '') . '.');
$contactEmail = site_setting('contact_email', '');
$contactPhone = site_setting('contact_phone', '');
$contactAddress = site_setting('contact_address', '');
$siteName = site_setting('site_name', 'MuseDock');
$showLogo = site_setting('show_logo', '1') === '1';
$showTitle = site_setting('show_title', '0') === '1';
$logoPath = site_setting('site_logo', '');
// Logo por defecto de MuseDock para el footer
$defaultLogo = '/assets/logo2_footer.png';

// Redes sociales
$socialFacebook = site_setting('social_facebook');
$socialTwitter = site_setting('social_twitter');
$socialInstagram = site_setting('social_instagram');
$socialLinkedIn = site_setting('social_linkedin');
$socialYoutube = site_setting('social_youtube');
$socialPinterest = site_setting('social_pinterest');
$socialTiktok = site_setting('social_tiktok');
$socialGithub = site_setting('social_github', '') ?: setting('social_github', '');

// Opciones del tema footer - MuseDock defaults
$footerBgColor = themeOption('footer.footer_bg_color', '#0C112A');
$footerBorderColor = themeOption('footer.footer_border_color', '#181d35');
$footerBottomBgColor = themeOption('footer.footer_bottom_bg_color', '#ffffff');
$footerBottomBorderColor = themeOption('footer.footer_bottom_border_color', '#e5e5e5');
@endphp

<style>
/* Estilos para footer_bottom con fondo blanco - tema MuseDock */
.ziph-footer_bottom {
    color: #333 !important;
}

.ziph-footer_bottom .ziph-copyright,
.ziph-footer_bottom .ziph-copyright a {
    color: #666 !important;
}

.ziph-footer_bottom a:hover {
    color: #0066cc !important;
}

/* Evitar checkbox gigante en formularios del footer */
.ziph-footer_area .ziph-footer_conform input[type="checkbox"] {
    width: 16px !important;
    height: 16px !important;
    min-width: 16px !important;
    min-height: 16px !important;
    max-width: 16px !important;
    max-height: 16px !important;
    display: inline-block !important;
    flex: 0 0 16px !important;
    margin: 2px 0 0 0 !important;
    accent-color: #2f7bd9;
}

/* Estética fina newsletter footer */
.ziph-footer_area .ziph-footer_conform .wpcf7-form-control:not(.wpcf7-submit) {
    border: 1px solid rgba(255, 255, 255, 0.28) !important;
    background: rgba(10, 16, 48, 0.45) !important;
    color: #e8efff !important;
    box-shadow: none !important;
}

.ziph-footer_area .ziph-footer_conform .wpcf7-form-control::placeholder {
    color: rgba(215, 226, 252, 0.72) !important;
}

.ziph-footer_area .ziph-footer_conform .wpcf7-form-control:not(.wpcf7-submit):focus {
    border-color: rgba(115, 176, 255, 0.95) !important;
    box-shadow: 0 0 0 2px rgba(75, 145, 245, 0.15) !important;
}

.ziph-footer_area .ziph-footer_conform .ziph-privacy-link {
    color: #8ec0ff !important;
    text-decoration: underline;
    text-underline-offset: 2px;
}
</style>

<!-- Footer -->
<footer class="ziph-footer_area">
  <!-- Footer Widgets -->
  <div class="ziph-footer_top" @if($footerBgColor) style="background-color: {{ $footerBgColor }};" @endif>
    <div class="container">
      <div class="row ziph-footer_widgets">
        <!-- Footer Column 1/2/3 -->
        <div class="col-md-8">
          <div class="row">
            <div class="col-md-4 col-sm-6">
              <!-- Productos (dynamic menu footer1) -->
              @php
                  $__pdo = $__pdo ?? \Screenart\Musedock\Database::connect();
                  $__tid = tenant_id();
                  $__tq = $__tid ? "AND m.tenant_id = $__tid" : "AND m.tenant_id IS NULL";
                  $__f1s = $__pdo->query("SELECT m.id, m.show_title FROM site_menus m WHERE m.location = 'footer1' $__tq LIMIT 1");
                  $__f1 = $__f1s->fetch(\PDO::FETCH_ASSOC);
                  $__f1Title = '';
                  if ($__f1) { $__ts = $__pdo->prepare("SELECT title FROM site_menu_translations WHERE menu_id = ? AND locale = ? LIMIT 1"); $__ts->execute([$__f1['id'], $currentLang]); $__f1Title = $__ts->fetchColumn() ?: ''; }
              @endphp
              @if($__f1)
              <div class="ziph-footer_widget zipprich-link-widget">
                @if($__f1Title && ($__f1['show_title'] ?? 1))
                <h2 class="ziph-footrwidget_title">{{ $__f1Title }}</h2>
                @endif
                @custommenu('footer1', null, ['nav_class' => '', 'li_class' => '', 'a_class' => ''])
              </div>
              @endif

              <!-- Hosting (dynamic menu footer2) -->
              @php
                  $__f2s = $__pdo->query("SELECT m.id, m.show_title FROM site_menus m WHERE m.location = 'footer2' $__tq LIMIT 1");
                  $__f2 = $__f2s->fetch(\PDO::FETCH_ASSOC);
                  $__f2Title = '';
                  if ($__f2) { $__ts = $__pdo->prepare("SELECT title FROM site_menu_translations WHERE menu_id = ? AND locale = ? LIMIT 1"); $__ts->execute([$__f2['id'], $currentLang]); $__f2Title = $__ts->fetchColumn() ?: ''; }
              @endphp
              @if($__f2)
              <div class="ziph-footer_widget zipprich-link-widget">
                @if($__f2Title && ($__f2['show_title'] ?? 1))
                <h2 class="ziph-footrwidget_title">{{ $__f2Title }}</h2>
                @endif
                @custommenu('footer2', null, ['nav_class' => '', 'li_class' => '', 'a_class' => ''])
              </div>
              @endif
            </div>
            
            <div class="col-md-4 col-sm-6">
              <!-- Recursos (dynamic menu footer3) -->
              @php
                  $__f3s = $__pdo->query("SELECT m.id, m.show_title FROM site_menus m WHERE m.location = 'footer3' $__tq LIMIT 1");
                  $__f3 = $__f3s->fetch(\PDO::FETCH_ASSOC);
                  $__f3Title = '';
                  if ($__f3) { $__ts = $__pdo->prepare("SELECT title FROM site_menu_translations WHERE menu_id = ? AND locale = ? LIMIT 1"); $__ts->execute([$__f3['id'], $currentLang]); $__f3Title = $__ts->fetchColumn() ?: ''; }
              @endphp
              @if($__f3)
              <div class="ziph-footer_widget zipprich-link-widget">
                @if($__f3Title && ($__f3['show_title'] ?? 1))
                <h2 class="ziph-footrwidget_title">{{ $__f3Title }}</h2>
                @endif
                @custommenu('footer3', null, ['nav_class' => '', 'li_class' => '', 'a_class' => ''])
              </div>
              @endif

              <!-- Contact Details Widget -->
              @php
                  $__legalName = site_setting('legal_name', '') ?: $siteName;
                  $__legalAddress = site_setting('legal_address', '') ?: $contactAddress;
                  $__legalNif = site_setting('legal_nif', '');
                  $__legalRegistry = site_setting('legal_registry_data', '');
                  $__entityType = site_setting('legal_entity_type', 'personal');
              @endphp
              <div class="ziph-footer_widget vt-text-widget">
                <h2 class="ziph-footrwidget_title">
                  {{ __('footer.contact_details') }}
                </h2>
                <div>
                  @if($__legalName && $__legalName !== $siteName)
                  <div class="ziph-footrwidget_loc">
                    <i class="fa fa-building"></i> {{ $__legalName }}
                  </div>
                  @endif

                  @if($__legalNif && $__entityType !== 'personal')
                  <div class="ziph-footrwidget_loc">
                    <i class="fa fa-briefcase"></i> {{ $__legalNif }}
                  </div>
                  @endif

                  @if($__legalAddress)
                  <div class="ziph-footrwidget_loc">
                    <i class="fa fa-map-marker"></i> {{ $__legalAddress }}
                  </div>
                  @endif


                  @if($contactPhone)
                  <div class="ziph-footrwidget_loc">
                    <i class="fa fa-phone"></i>
                    <a class="" href="tel:{{ $contactPhone }}">{{ $contactPhone }}</a>
                  </div>
                  @endif

                  @if($contactEmail)
                  <div class="ziph-footrwidget_loc">
                    <i class="fa fa-envelope"></i>
                    <a class="" href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>
                  </div>
                  @endif
                </div>
              </div>
            </div>

            <div class="col-md-4 col-sm-6">
              <!-- Legal (dynamic menu footer4) -->
              @php
                  $__f4s = $__pdo->query("SELECT m.id, m.show_title FROM site_menus m WHERE m.location = 'footer4' $__tq LIMIT 1");
                  $__f4 = $__f4s->fetch(\PDO::FETCH_ASSOC);
                  $__f4Title = '';
                  if ($__f4) { $__ts = $__pdo->prepare("SELECT title FROM site_menu_translations WHERE menu_id = ? AND locale = ? LIMIT 1"); $__ts->execute([$__f4['id'], $currentLang]); $__f4Title = $__ts->fetchColumn() ?: ''; }
              @endphp
              @if($__f4)
              <div class="ziph-footer_widget zipprich-link-widget">
                @if($__f4Title && ($__f4['show_title'] ?? 1))
                <h2 class="ziph-footrwidget_title">{{ $__f4Title }}</h2>
                @endif
                @custommenu('footer4', null, ['nav_class' => '', 'li_class' => '', 'a_class' => ''])
              </div>
              @endif

              <!-- Social Media Widget -->
              <div class="ziph-footer_widget zipprich-social-widget">
                <h2 class="ziph-footrwidget_title">
                  {{ __('footer.follow_us') }}
                </h2>
                <ul class="textwidget list-inline ziph-footrwidget_social">
                  @if($socialFacebook)<li><a href="{{ $socialFacebook }}" target="_blank" rel="noopener" aria-label="Facebook"><i class="fa fa-facebook" aria-hidden="true"></i></a></li>@endif
                  @if($socialTwitter)<li><a href="{{ $socialTwitter }}" target="_blank" rel="noopener" aria-label="X (Twitter)"><i class="fa fa-twitter" aria-hidden="true"></i></a></li>@endif
                  @if($socialInstagram)<li><a href="{{ $socialInstagram }}" target="_blank" rel="noopener" aria-label="Instagram"><i class="fa fa-instagram" aria-hidden="true"></i></a></li>@endif
                  @if($socialLinkedIn)<li><a href="{{ $socialLinkedIn }}" target="_blank" rel="noopener" aria-label="LinkedIn"><i class="fa fa-linkedin" aria-hidden="true"></i></a></li>@endif
                  @if($socialYoutube)<li><a href="{{ $socialYoutube }}" target="_blank" rel="noopener" aria-label="YouTube"><i class="fa fa-youtube" aria-hidden="true"></i></a></li>@endif
                  @if($socialPinterest)<li><a href="{{ $socialPinterest }}" target="_blank" rel="noopener" aria-label="Pinterest"><i class="fa fa-pinterest" aria-hidden="true"></i></a></li>@endif
                  @if($socialTiktok)<li><a href="{{ $socialTiktok }}" target="_blank" rel="noopener" aria-label="TikTok"><i class="fa fa-music" aria-hidden="true"></i></a></li>@endif
                  @if($socialGithub)<li><a href="{{ $socialGithub }}" target="_blank" rel="noopener" aria-label="GitHub"><i class="fa fa-github" aria-hidden="true"></i></a></li>@endif
                </ul>
                <div class="clear"></div>
              </div>
            </div>
          </div>
        </div>
        
        <!-- Footer Newsletter -->
        <div class="col-md-4">
        <div class="ziph-footer_widget ziph-get-contactform">
            <div class="ziph-footer_conform">
              @php
                $__privacyUrl = function_exists('legal_page_url')
                  ? legal_page_url(['privacy', 'privacidad', 'politica-de-privacidad', 'politica-privacidad'], 'privacy')
                  : '/p/privacy';
                // Textos del boletín en el idioma de la página
                $__nlEn = (function_exists('detectLanguage') ? detectLanguage() : 'es') === 'en';
              @endphp
              <h2 class="ziph-footrwidget_title">Newsletter</h2>
              <div class="ziph-ftrform_warp">
                <form action="{{ url('/newsletter/subscribe') }}" method="POST" class="wpcf7-form">
                  {!! csrf_field() !!}
                  <input type="hidden" name="_page_url" value="{{ $_SERVER['REQUEST_URI'] ?? '/' }}">
                  {{-- Antispam sin captcha (hora de carga firmada + campo trampa) --}}
                  <input type="hidden" name="_ft" value="{{ form_time_token() }}">
                  <div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true"><input type="text" name="_hp_web" value="" tabindex="-1" autocomplete="off"></div>
                  <div class="ziph-input_single ziph-m-0">
                    <input size="40" class="wpcf7-form-control wpcf7-text" placeholder="{{ $__nlEn ? 'Your name (optional)' : 'Tu nombre (opcional)' }}" value="" type="text" name="name">
                  </div>
                  <div class="ziph-input_single ziph-m-0">
                    <input size="40" class="wpcf7-form-control wpcf7-email wpcf7-validates-as-required wpcf7-text wpcf7-validates-as-email" aria-required="true" aria-invalid="false" placeholder="{{ $__nlEn ? 'Your email' : 'Tu email' }}" value="" type="email" name="email" required>
                  </div>
                  <div class="ziph-input_single ziph-m-0" style="margin-top:10px;">
                    <label style="display:flex;align-items:center;gap:10px;font-size:12px;line-height:1.4;color:#ddd;">
                      <input type="checkbox" name="newsletter_consent" value="1" required style="margin:0;flex:0 0 auto;width:16px;height:16px;">
                      @php $__nc = newsletter_consent_parts($__nlEn ? 'en' : 'es'); @endphp
                      <span>{{ sprintf($__nc['lead'], site_setting('site_name', 'MuseDock')) }} {{ $__nc['privacy_lead'] }} <a class="ziph-privacy-link" href="{{ $__privacyUrl }}" target="_blank" rel="noopener noreferrer">{{ $__nc['privacy'] }}</a>.</span>
                    </label>
                  </div>
                  <small style="display:block;color:#c9d3ef;line-height:1.4;margin:8px 0 12px;">
                    {{ $__nlEn ? 'You will only be subscribed once you confirm your email (double opt-in).' : 'Solo quedarás suscrito cuando confirmes el email (doble opt-in).' }}
                  </small>
                  <p><input class="wpcf7-form-control wpcf7-submit has-spinner ziph-submit-btn" type="submit" value="{{ $__nlEn ? 'Subscribe' : 'Suscribirme' }}"><span class="wpcf7-spinner"></span></p>
                </form>
              </div>
              <p style="margin-top:12px;">
                <a href="{{ url('/contact') }}" style="display:inline-block;color:#fff;text-decoration:underline;">{{ $__nlEn ? 'Go to the contact form' : 'Ir al formulario de contacto' }}</a>
              </p>
            </div>
            <div class="clear"></div>
          </div>
        </div>
      </div>
    </div>
  </div><!-- Footer Widgets -->
  
  <!-- Footer Bottom -->
  <div class="ziph-footer_bottom" @if($footerBottomBgColor || $footerBottomBorderColor) style="@if($footerBottomBgColor)background-color: {{ $footerBottomBgColor }};@endif @if($footerBottomBorderColor)border-top: 1px solid {{ $footerBottomBorderColor }};@endif" @endif>
    <div class="container">
      <div class="row">
        <div class="col-sm-4">
          @if($showLogo || $showTitle)
            <a href="{{ url('/') }}" style="display:flex; align-items:center; gap:12px; text-decoration:none;">
              @if($showLogo)
                @php
                  // Logo del footer: SIEMPRE usar logo2_footer.png (versión pequeña)
                  $footerLogoFinal = url('/') . '/assets/logo2_footer.png';
                  $footerLogoImg = \Screenart\Musedock\Helpers\ImageVariant::forHeight($footerLogoFinal, 60);
                @endphp
                <img src="{{ $footerLogoImg['url'] }}"
                     @if($footerLogoImg['width']) width="{{ $footerLogoImg['width'] }}" height="{{ $footerLogoImg['height'] }}" @endif
                     loading="lazy" decoding="async"
                     alt="{{ $siteName }}"
                     style="max-height: 60px; width: auto;"
                     onerror="this.onerror=null; this.src='{{ url('/') }}/assets/logo2_footer.png';">
              @endif
              @if($showTitle)
                <span style="font-size: 18px; font-weight: 700; color: #333;">
                  {{ $siteName }}
                </span>
              @endif
            </a>
          @endif
        </div>
        <div class="text-right col-sm-8">
          @php
            // Selector de idiomas en el footer
            $pdo = \Screenart\Musedock\Database::connect();
            $tenantId = tenant_id();
            if ($tenantId) {
                $stmt = $pdo->prepare("SELECT code, name FROM languages WHERE tenant_id = ? AND active = 1 ORDER BY order_position ASC, id ASC");
                $stmt->execute([$tenantId]);
            } else {
                $stmt = $pdo->prepare("SELECT code, name FROM languages WHERE tenant_id IS NULL AND active = 1 ORDER BY order_position ASC, id ASC");
                $stmt->execute();
            }
            $activeLanguages = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $currentLang = function_exists('detectLanguage') ? detectLanguage() : ($_SESSION['lang'] ?? site_setting('language', 'es'));
            $forceLang = site_setting('force_lang', '');
            $showFooterLangSelector = count($activeLanguages) > 1 && empty($forceLang);
          @endphp

          <p class="ziph-copyright">
            {!! $footerCopyright !!}
          </p>

          @if($showFooterLangSelector)
          <div class="footer-language-selector" style="margin-top: 10px;">
            <form action="" method="get" id="footer-language-form" style="display: inline-block;">
              <label for="footer-language-select" class="sr-only">{{ __('Idioma') }}</label>
              <select name="lang" id="footer-language-select" aria-label="{{ __('Idioma') }}" onchange="this.form.submit();">
                @foreach($activeLanguages as $lang)
                  <option value="{{ $lang['code'] }}" {{ $currentLang == $lang['code'] ? 'selected' : '' }}>
                    {{ $lang['name'] }}
                  </option>
                @endforeach
              </select>
            </form>
          </div>
          @endif
        </div>
      </div>
    </div>
  </div><!--/ Footer Bottom -->
</footer>
