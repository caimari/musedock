{{--
    Franja de Instagram antes del pie (2026-12-06). Genérica: cada sitio la activa con sus ajustes
      instagram_strip_connection = id de la cuenta en Redes sociales (vacío = no se muestra)
      instagram_strip_limit      = fotos (por defecto 12)
      instagram_strip_columns    = fotos visibles en escritorio, admite decimales (por defecto 7; menos = fotos más grandes)
    Tarjeta blanca dentro del ancho del contenido, fotos verticales 4:5 (la tarjeta entera, como en Instagram), carrusel con flechas,
    arrastre y deslizamiento (galería del módulo Redes sociales).
--}}
@php
    /* $igsConnection / $igsColumns: cuenta y fotos visibles pasadas en el include (webs sin medios) */
    $__igsId = (int) ($igsConnection ?? tenant_setting('instagram_strip_connection', 0));
    $__igsHtml = '';
    $__igsUser = '';
    $__igsCount = 0;
    if ($__igsId > 0 && function_exists('render_instagram_gallery')) {
        try {
            $__igsPdo = \Screenart\Musedock\Database::connect();
            $__igsQ = $__igsPdo->prepare('SELECT c.username, (SELECT COUNT(*) FROM instagram_posts p WHERE p.connection_id = c.id AND p.is_active = 1) AS n FROM instagram_connections c WHERE c.id = ? AND c.is_active = 1');
            $__igsQ->execute([$__igsId]);
            $__igsRow = $__igsQ->fetch(\PDO::FETCH_ASSOC);
            if ($__igsRow && (int) $__igsRow['n'] > 0) {
                $__igsUser = (string) $__igsRow['username'];
                $__igsLimit = max(3, min(24, (int) tenant_setting('instagram_strip_limit', 12)));
                $__igsCount = min($__igsLimit, (int) $__igsRow['n']);
                $__igsHtml = render_instagram_gallery([
                    'connection' => $__igsId, 'layout' => 'carousel', 'limit' => $__igsLimit,
                    'columns' => 7, 'gap' => 8, 'show_caption' => false,
                    'border_radius' => 4, 'aspect_ratio' => '4:5', 'hover_effect' => 'zoom',
                ]);
            }
        } catch (\Throwable $e) {
            $__igsHtml = '';
        }
    }
    $__igsCols = (float) str_replace(',', '.', (string) ($igsColumns ?? tenant_setting('instagram_strip_columns', '7')));
    $__igsCols = $__igsCols >= 3 && $__igsCols <= 10 ? $__igsCols : 7;
    $__igsLoc = strtolower(function_exists('app_locale') ? (string) app_locale() : 'es');
    $__igsFollow = ['es' => 'Síguenos', 'ca' => 'Segueix-nos', 'de' => 'Folge uns', 'fr' => 'Suivez-nous', 'it' => 'Seguici', 'pt' => 'Siga-nos', 'el' => 'Ακολουθήστε μας'][substr($__igsLoc, 0, 2)] ?? 'Follow us';
@endphp
@if($__igsHtml !== '' && !str_contains($__igsHtml, 'instagram-gallery-error') && !str_contains($__igsHtml, 'instagram-gallery-empty'))
<section class="ig-strip{{ $__igsCount <= $__igsCols ? ' ig-strip--few' : '' }}" aria-label="Instagram {{ '@' . $__igsUser }}">
    <div class="container">
        <div class="ig-strip-card">
            <div class="ig-strip-head">
                <a class="ig-strip-handle" href="https://www.instagram.com/{{ $__igsUser }}/" target="_blank" rel="noopener">
                    <svg class="ig-strip-logo" viewBox="0 0 24 24" width="22" height="22" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="5" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="12" cy="12" r="4.2" fill="none" stroke="currentColor" stroke-width="1.8"/><circle cx="17.4" cy="6.6" r="1.2" fill="currentColor"/></svg>
                    <span class="ig-strip-name">{{ '@' . $__igsUser }}</span>
                </a>
                <a class="ig-strip-follow" href="https://www.instagram.com/{{ $__igsUser }}/" target="_blank" rel="noopener">{{ $__igsFollow }}</a>
            </div>
            {!! $__igsHtml !!}
        </div>
    </div>
</section>
<style>
    .ig-strip { padding: 0 0 3.5rem; margin-top: -9px; transition: none; overflow: visible !important; }
    /* Mismo ancho que el contenido de la cabecera y el pie (1140 px + márgenes) */
    .ig-strip > .container { max-width: 1170px !important; }
    .ig-strip-card { background: #fff; border: 1px solid rgba(0,0,0,.07); border-radius: 10px; padding: 1.1rem 1.25rem 1.25rem; box-shadow: 0 1px 2px rgba(0,0,0,.03); }
    .ig-strip-head { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: .9rem; overflow: visible !important; }
    .ig-strip .ig-strip-handle, .ig-strip .ig-strip-handle:hover, .ig-strip .ig-strip-handle:focus { display: inline-flex; align-items: center; gap: .55rem; text-decoration: none !important; color: #1d1d1f !important; background: none !important; }
    .ig-strip .ig-strip-handle:hover .ig-strip-name { text-decoration: underline; text-underline-offset: 3px; }
    .ig-strip-name { font-family: var(--content-heading-font, var(--header-logo-font, inherit)); font-size: 1.15rem; line-height: 1.2; }
    .ig-strip .ig-strip-follow, .ig-strip .ig-strip-follow:focus { flex: 0 0 auto; font-size: .72rem; letter-spacing: .14em; text-transform: uppercase; text-decoration: none !important; color: #1d1d1f !important; background: transparent !important; border: 1px solid rgba(0,0,0,.35); padding: .45rem 1rem; border-radius: 999px; line-height: 1.2; transition: background .2s, color .2s, border-color .2s; }
    .ig-strip .ig-strip-follow:hover { background: #1d1d1f !important; border-color: #1d1d1f; color: #fff !important; }
    .ig-strip .instagram-gallery { margin: 0 !important; }
    .ig-strip .instagram-gallery-header { display: none !important; }
    .ig-strip .instagram-post img { object-fit: cover; }
    /* El ancho de cada foto sale siempre de --instagram-columns (la galería trae sus propios cortes para móvil) */
    .ig-strip .instagram-gallery .instagram-post { flex: 0 0 calc((100% - (var(--instagram-columns) - 1) * var(--instagram-gap)) / var(--instagram-columns)) !important; }
    .ig-strip--few .instagram-gallery-posts { justify-content: flex-start; }
    .ig-strip--few .ig-nav { display: none !important; }
    @media (min-width: 992px) { .ig-strip .instagram-gallery { --instagram-columns: {{ rtrim(rtrim(number_format($__igsCols, 2, '.', ''), '0'), '.') }} !important; } }
    @media (max-width: 991px) { .ig-strip .instagram-gallery { --instagram-columns: 4.5 !important; } }
    @media (max-width: 575px) { .ig-strip .instagram-gallery { --instagram-columns: 2.6 !important; } .ig-strip-card { padding: .9rem; } .ig-strip-name { font-size: 1rem; } }
    .ig-strip--onwhite .ig-strip-card { background: #f5f4f1; border-color: rgba(0,0,0,.05); box-shadow: none; }
</style>
<script>
/* Tarjeta blanca sobre fondos de color ; sobre página blanca, un gris muy suave para que se distinga */
(function () {
    document.querySelectorAll('.ig-strip').forEach(function (s) {
        /* Si el contenido tiene fondo propio (ArtAutor: main blanco sobre página beige), la franja lo continúa hasta el pie */
        var pv = s.previousElementSibling;
        while (pv && !pv.getBoundingClientRect().height) pv = pv.previousElementSibling;
        var pbg = pv ? getComputedStyle(pv).backgroundColor : '';
        if (pbg && pbg !== 'transparent' && !/rgba\([^)]*,\s*0\)$/.test(pbg)) s.style.backgroundColor = pbg;
        var el = s, bg = '';
        while (el && el !== document.documentElement) {
            bg = getComputedStyle(el).backgroundColor;
            if (bg && bg !== 'transparent' && !/rgba\([^)]*,\s*0\)$/.test(bg)) break;
            bg = ''; el = el.parentElement;
        }
        var m = (bg || getComputedStyle(document.body).backgroundColor || 'rgb(255,255,255)').match(/\d+(\.\d+)?/g);
        if (m && m.length >= 3 && (+m[0] + +m[1] + +m[2]) / 3 > 247) s.classList.add('ig-strip--onwhite');
    });
})();
/* Mismo hueco entre el final del contenido y la franja que entre la franja y el pie (2026-12-06).
   Cada diseño acaba distinto (paginación, márgenes pb-5…), así que se mide lo que se ve. */
(function () {
    function visible(el) { var r = el.getBoundingClientRect(); return r.height > 0 && r.width > 0 ? r : null; }
    function contentBottom(root, baseBg) {
        var max = 0, els = root.querySelectorAll('*');
        for (var i = 0; i < els.length; i++) {
            var el = els[i], r = visible(el);
            if (!r || r.bottom <= max) continue;
            var cs = getComputedStyle(el);
            if (cs.position === 'fixed' || cs.visibility === 'hidden' || cs.opacity === '0') continue;
            /* Solo cuenta lo que se ve: hojas (texto, imágenes, botones) o cajas con fondo o borde (tarjetas) */
            /* Un fondo igual al de alrededor no se ve como caja (p. ej. sección del mismo color con padding abajo) */
            var boxy = parseFloat(cs.borderBottomWidth) > 0 || (cs.backgroundColor && !/rgba\([^)]*,\s*0\)$|transparent/.test(cs.backgroundColor) && cs.backgroundColor !== baseBg) || cs.backgroundImage !== 'none';
            if (el.childElementCount === 0 || boxy || /^(IMG|SVG|VIDEO|IFRAME|PICTURE|BUTTON)$/i.test(el.tagName)) max = r.bottom;
        }
        return max;
    }
    function fit() {
        document.querySelectorAll('.ig-strip').forEach(function (s) {
            var card = s.querySelector('.ig-strip-card'); if (!card) return;
            var prev = s.previousElementSibling; while (prev && !visible(prev)) prev = prev.previousElementSibling;
            var next = s.nextElementSibling; while (next && !visible(next)) next = next.nextElementSibling;
            if (!prev || !next) return;
            /* Banner bajo la franja: el hueco de abajo se mide hasta la imagen (su caja empieza pegada a la tarjeta) */
            if (next.classList.contains('footer-promo-banner') && next.querySelector('img')) next = next.querySelector('img');
            /* Otra franja justo debajo (dos franjas seguidas): se deja el espacio natural del CSS, sin recolocar */
            if (next.classList.contains('ig-strip')) return;
            /* Fondo que se ve detrás de la franja (el suyo o el del primer padre con color) */
            var be = s, baseBg = '';
            while (be && be !== document.documentElement) { baseBg = getComputedStyle(be).backgroundColor; if (baseBg && !/rgba\([^)]*,\s*0\)$|transparent/.test(baseBg)) break; baseBg = ''; be = be.parentElement; }
            if (!baseBg) baseBg = getComputedStyle(document.body).backgroundColor;
            /* Bloque de newsletter encima: cuenta entero, con su propio margen */
            var cb = prev.classList.contains('mdnlb') ? prev.getBoundingClientRect().bottom : contentBottom(prev, baseBg); if (!cb) return;
            var c = card.getBoundingClientRect();
            var below = next.getBoundingClientRect().top - c.bottom, above = c.top - cb;
            var cs = getComputedStyle(s);
            var cur = (parseFloat(cs.marginTop) || 0) + (parseFloat(cs.paddingTop) || 0);
            /* --ig-gap-offset (px, opcional, por diseño o tenant): el hueco de arriba queda esos px más corto que el de abajo */
            var off = parseFloat(cs.getPropertyValue('--ig-gap-offset')) || 0;
            if (Math.abs(above - (below - off)) <= 1) return;
            var want = cur + below - off - above;
            /* Tope de seguridad (2026-12-22): el ajuste normal es de unas decenas de px. En algunos móviles la medida salía
               miles de px y la franja y el pie se montaban encima del artículo; ante una medida rara se deja el CSS tal cual */
            if (want < -160 || want > 240) { s.style.removeProperty('margin-top'); s.style.removeProperty('padding-top'); return; }
            /* Bajar con padding (el hueco lleva el fondo de la franja; con margen asomaba el fondo de la página, p. ej. Música Propia); */
            /* subir con margen negativo */
            s.style.setProperty('margin-top', (want < 0 ? want : 0) + 'px', 'important');
            s.style.setProperty('padding-top', (want > 0 ? want : 0) + 'px', 'important');
        });
    }
    /* En el móvil la barra del navegador cambia el alto al hacer scroll y dispara resize: solo se recoloca si cambia el ancho */
    var t, lastW = window.innerWidth; function later() { if (window.innerWidth === lastW) return; lastW = window.innerWidth; clearTimeout(t); t = setTimeout(fit, 120); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fit); else fit();
    window.addEventListener('load', fit);
    window.addEventListener('resize', later);
})();
</script>
@endif
