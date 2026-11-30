{{-- Header extras: social icons, clock, search - modular elements for header-actions --}}
@php
    $__hdrSocialEnabled = themeOption('header.header_social_enabled', false);
    $__hdrClockEnabled = themeOption('header.header_clock_enabled', false);
    $__hdrSearchEnabled = themeOption('header.header_search_enabled', false);
@endphp

@if($__hdrSocialEnabled)
<div class="header-social-icons">
    @if(site_setting('social_facebook', ''))
        <a href="{{ site_setting('social_facebook') }}" target="_blank" rel="noopener"><i class="fab fa-facebook-f"></i></a>
    @endif
    @if(site_setting('social_twitter', ''))
        <a href="{{ site_setting('social_twitter') }}" target="_blank" rel="noopener"><i class="fab fa-twitter"></i></a>
    @endif
    @if(site_setting('social_instagram', ''))
        <a href="{{ site_setting('social_instagram') }}" target="_blank" rel="noopener"><i class="fab fa-instagram"></i></a>
    @endif
    @if(site_setting('social_linkedin', ''))
        <a href="{{ site_setting('social_linkedin') }}" target="_blank" rel="noopener"><i class="fab fa-linkedin-in"></i></a>
    @endif
    @if(site_setting('social_youtube', ''))
        <a href="{{ site_setting('social_youtube') }}" target="_blank" rel="noopener"><i class="fab fa-youtube"></i></a>
    @endif
    @if(site_setting('social_pinterest', ''))
        <a href="{{ site_setting('social_pinterest') }}" target="_blank" rel="noopener"><i class="fab fa-pinterest"></i></a>
    @endif
    @if(site_setting('social_tiktok', ''))
        <a href="{{ site_setting('social_tiktok') }}" target="_blank" rel="noopener"><i class="fab fa-tiktok"></i></a>
    @endif
    @if(site_setting('social_vimeo', ''))
        <a href="{{ site_setting('social_vimeo') }}" target="_blank" rel="noopener"><i class="fab fa-vimeo-v"></i></a>
    @endif
</div>
@endif

@if($__hdrClockEnabled)
<div class="header-clock" id="headerClockWrap">
    <span class="header-clock-display" id="headerLiveClock"></span>
</div>
<script>
(function(){
    var el = document.getElementById('headerLiveClock');
    if (!el) return;
    var tz = @json(themeOption('topbar.topbar_clock_timezone', 'Europe/Madrid'));
    var locale = @json((function_exists('detectLanguage') && function_exists('site_default_language') && detectLanguage() !== site_default_language()) ? detectLanguage() : themeOption('topbar.topbar_clock_locale', 'es'));
    var localeMap = {'es':'es-ES','en':'en-US','fr':'fr-FR','de':'de-DE','pt':'pt-PT','ca':'ca-ES'};
    var full = localeMap[locale] || 'es-ES';
    var opts = {weekday:'long',year:'numeric',month:'long',day:'numeric',timeZone:tz};
    var fmt;
    try { fmt = new Intl.DateTimeFormat(full, opts); } catch(e) { fmt = new Intl.DateTimeFormat('es-ES', opts); }
    function update() {
        var s = fmt.format(new Date());
        el.textContent = s.charAt(0).toUpperCase() + s.slice(1);
    }
    update();
    setInterval(update, 30000);
})();
</script>
@endif

{{-- Acceso de organizadores: botones Entrar/Registrarse, o menú de usuario si hay sesión (solo con el portal abierto) --}}
@if(site_setting('festival_organizer_portal_enabled', '0') === '1')
@php
    $__ho = null;
    // Solo se mira la sesión si el visitante ya tiene cookie de sesión: los anónimos no abren sesión ni rompen la caché.
    if (!empty($_COOKIE[session_name()])) {
        try {
            if (class_exists(\MuseDockMembers\Members::class) && ($__hm = \MuseDockMembers\Members::current())) {
                $__ho = ['kind' => 'member', 'name' => (string) $__hm['display_name']];
            } else {
                $__ha = \Screenart\Musedock\Security\SessionSecurity::getAuthenticatedUser();
                if (($__ha['type'] ?? '') === 'admin' && (int) ($__ha['tenant_id'] ?? 0) === (int) tenant_id()) {
                    $__ho = ['kind' => 'admin', 'name' => (string) ($__ha['name'] ?? $__ha['email'] ?? 'Admin')];
                }
            }
        } catch (\Throwable $__e) { $__ho = null; }
    }
    $__en = function_exists('app_locale') && app_locale() === 'en';
@endphp
<style>
.header-organizer-links{display:flex;gap:.6rem;align-items:center;margin-left:1rem;position:relative}
.header-organizer-links a.ho-btn{display:inline-block;padding:.5rem 1.15rem;border-radius:999px;font-size:.88rem;font-weight:700;line-height:1;text-decoration:none;white-space:nowrap;transition:all .2s}
.header-organizer-links .ho-login{color:#fff;border:2px solid rgba(255,255,255,.7)}
.header-organizer-links .ho-login:hover{background:#fff;color:#111827}
.header-organizer-links .ho-register{color:#fff;background:#f43f5e;border:2px solid #f43f5e}
.header-organizer-links .ho-register:hover{background:#e11d48;border-color:#e11d48}
.ho-user{position:relative}
.ho-user>summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:.55rem;padding:.3rem .8rem .3rem .3rem;border:2px solid rgba(255,255,255,.7);border-radius:999px;color:#fff;font-size:.88rem;font-weight:700}
.ho-user>summary::-webkit-details-marker{display:none}
.ho-user>summary .ho-av{width:30px;height:30px;border-radius:50%;background:#f43f5e;display:flex;align-items:center;justify-content:center;font-size:.85rem}
.ho-user>summary .ho-nm{max-width:130px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ho-user[open]>summary,.ho-user>summary:hover{background:rgba(255,255,255,.12)}
.ho-menu{position:absolute;right:0;top:calc(100% + 8px);min-width:220px;background:#fff;color:#111827;border-radius:12px;box-shadow:0 12px 32px rgba(0,0,0,.25);padding:8px;z-index:1200}
.ho-menu a,.ho-menu button{display:block;width:100%;text-align:left;padding:10px 12px;border:0;background:transparent;border-radius:8px;color:#111827;font:inherit;font-size:.92rem;text-decoration:none;cursor:pointer}
.ho-menu a:hover,.ho-menu button:hover{background:#f1f5f9}
.ho-menu hr{border:0;border-top:1px solid #e5e7eb;margin:6px 0}
.ho-menu .ho-out{color:#be123c;font-weight:700}
@media(max-width:575px){.header-organizer-links{margin-left:.4rem}.header-organizer-links a.ho-btn{padding:.45rem .8rem;font-size:.8rem}.ho-user>summary .ho-nm{display:none}}
</style>
<div class="header-organizer-links">
@if($__ho)
    <details class="ho-user">
        <summary><span class="ho-av">{{ mb_strtoupper(mb_substr($__ho['name'], 0, 1)) }}</span><span class="ho-nm">{{ $__ho['name'] }}</span><span aria-hidden="true">▾</span></summary>
        <div class="ho-menu">
            <a href="/organizer/festivals">{{ $__en ? 'My festivals' : 'Mis festivales' }}</a>
            @if($__ho['kind'] === 'member')
                <a href="/members/account">{{ $__en ? 'My account' : 'Mi cuenta' }}</a>
            @else
                <a href="/{{ admin_path() }}/dashboard">{{ $__en ? 'Admin panel' : 'Panel de administración' }}</a>
            @endif
            <hr>
            @if($__ho['kind'] === 'member')
                <form method="post" action="/members/logout">{!! csrf_field() !!}<button class="ho-out">{{ $__en ? 'Log out' : 'Cerrar sesión' }}</button></form>
            @else
                <a class="ho-out" href="/{{ admin_path() }}/logout">{{ $__en ? 'Log out' : 'Cerrar sesión' }}</a>
            @endif
        </div>
    </details>
    <script>document.addEventListener('click',function(e){document.querySelectorAll('details.ho-user[open]').forEach(function(d){if(!d.contains(e.target))d.removeAttribute('open')})});</script>
@else
    <a class="ho-btn ho-login" href="/members/login">{{ $__en ? 'Log in' : 'Entrar' }}</a>
    @if(site_setting('musedock_members_registration_enabled', '0') === '1')
        <a class="ho-btn ho-register" href="/members/register">{{ $__en ? 'Register' : 'Registrarse' }}</a>
    @endif
@endif
</div>
@endif
