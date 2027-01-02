{{--
    Banner promocional (imagen enlazada) configurable por ajustes del sitio, sin tocar plantillas.
    $bnPrefix: 'header_banner' (junto al logo) o 'footer_banner' (entre la franja de Instagram y el pie).
    Ajustes: {prefijo}_image_{idioma} (o {prefijo}_image), {prefijo}_url y {prefijo}_alt.
    Tamaño de referencia 728x90; la imagen se sirve a 2x y se escala.
--}}
@php
    $__bnPrefix = $bnPrefix ?? 'header_banner';
    $__bnLang = function_exists('detectLanguage') ? detectLanguage() : '';
    $__bnImg = trim((string) (site_setting($__bnPrefix . '_image_' . $__bnLang, '') ?: site_setting($__bnPrefix . '_image', '')));
    $__bnUrl = trim((string) site_setting($__bnPrefix . '_url', ''));
    $__bnAlt = (string) site_setting($__bnPrefix . '_alt', '');

    // Rotación: {prefijo}_rotation = claves del catálogo global «promo_banners» (JSON en settings:
    // clave → {url, alt, image_en, image_es…}). Se descarta el banner que apunta al propio sitio.
    // Opcionales: url_{idioma} y until (fecha ISO con zona; pasada esa hora el banner deja de salir).
    // La página puede salir de la caché HTML, así que elige el navegador al cargar (sin JS: el primero).
    $__bnPool = [];
    $__bnKeys = array_filter(array_map('trim', explode(',', (string) site_setting($__bnPrefix . '_rotation', ''))));
    if ($__bnKeys) {
        $__bnCatalog = json_decode((string) setting('promo_banners', ''), true);
        $__bnHost = preg_replace('#^www\.#', '', strtolower((string) ($_SERVER['HTTP_HOST'] ?? '')));
        foreach ($__bnKeys as $__k) {
            $__c = is_array($__bnCatalog) ? ($__bnCatalog[$__k] ?? null) : null;
            if (!is_array($__c)) { continue; }
            $__t = !empty($__c['until']) ? (int) strtotime((string) $__c['until']) : 0;
            if ($__t > 0 && $__t <= time()) { continue; }
            $__u = (string) ($__c['url_' . $__bnLang] ?? ($__c['url'] ?? ''));
            $__i = (string) ($__c['image_' . $__bnLang] ?? ($__c['image_en'] ?? ($__c['image'] ?? '')));
            if (!preg_match('#^https?://#', $__u) || !preg_match('#^(https?://|/)#', $__i)) { continue; }
            if (preg_replace('#^www\.#', '', strtolower((string) parse_url($__u, PHP_URL_HOST))) === $__bnHost) { continue; }
            $__bnPool[] = ['u' => $__u, 'i' => $__i, 'a' => (string) ($__c['alt'] ?? '')] + ($__t > 0 ? ['t' => $__t] : []);
        }
        if ($__bnPool) {
            [$__bnUrl, $__bnImg, $__bnAlt] = [$__bnPool[0]['u'], $__bnPool[0]['i'], $__bnPool[0]['a']];
        }
    }
    $__bnOk = $__bnImg !== '' && $__bnUrl !== '' && preg_match('#^(https?://|/)#', $__bnImg) && preg_match('#^https?://#', $__bnUrl);
    $__bnId = 'promo-' . $__bnPrefix;
@endphp
@if($__bnOk)
    @if($__bnPrefix === 'footer_banner')
    <div class="footer-promo-banner" id="{{ $__bnId }}">
        <a href="{{ $__bnUrl }}" target="_blank" rel="noopener">
            <img src="{{ $__bnImg }}" alt="{{ $__bnAlt }}" width="728" height="90" loading="lazy" decoding="async">
        </a>
    </div>
    <style>
        .footer-promo-banner { display: flex; justify-content: center; padding: 32px 16px; line-height: 0; }
        /* Justo después de la franja de Instagram: sin doble margen entre la tarjeta y el banner */
        .ig-strip:has(~ .footer-promo-banner) { padding-bottom: 0; }
        .ig-strip ~ .footer-promo-banner { padding-top: 35px; }
        .footer-promo-banner a { display: block; width: 100%; max-width: 728px; }
        .footer-promo-banner img { display: block; width: 100%; height: auto; }
    </style>
    @else
    <div class="header-top-banner" id="{{ $__bnId }}">
        <a href="{{ $__bnUrl }}" target="_blank" rel="noopener">
            <img src="{{ $__bnImg }}" alt="{{ $__bnAlt }}" width="728" height="90" loading="eager" decoding="async">
        </a>
    </div>
    <style>
        .header-top-banner { margin-left: auto; padding: 0 24px; flex: 0 1 776px; min-width: 0; line-height: 0; }
        .header-top-banner:has(+ .logo-above-brand-right) { margin-right: auto; }
        .header-top-banner img { display: block; width: 100%; max-width: 728px; height: auto; margin: 0 auto; }
        @media (max-width: 991px) { .header-top-banner { display: none; } }
    </style>
    @endif
    @if(count($__bnPool) > 1)
    <script>
    (function () {
        var pool = {!! json_encode($__bnPool, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
        var box = document.getElementById('{{ $__bnId }}');
        /* La página puede venir de la caché: aquí también se quitan los caducados */
        pool = pool.filter(function (p) { return !p.t || Date.now() < p.t * 1000; });
        if (!box || !pool.length) return;
        /* «Mazo barajado» por navegador: salen todos antes de repetir uno (Math.random a secas daba rachas) */
        var key = 'mdPromo:' + '{{ $__bnPrefix }}' + ':' + pool.map(function (p) { return p.u; }).join('|');
        var deck = [], last = -1;
        try { var st = JSON.parse(localStorage.getItem(key) || '{}'); deck = st.d || []; last = st.l; } catch (e) {}
        deck = deck.filter(function (i) { return i >= 0 && i < pool.length; });
        if (!deck.length) {
            for (var i = 0; i < pool.length; i++) deck.push(i);
            for (var j = deck.length - 1; j > 0; j--) { var r = Math.floor(Math.random() * (j + 1)), x = deck[j]; deck[j] = deck[r]; deck[r] = x; }
            if (deck.length > 1 && deck[0] === last) { deck.push(deck.shift()); }
        }
        var idx = deck.shift();
        try { localStorage.setItem(key, JSON.stringify({ d: deck, l: idx })); } catch (e) {}
        var b = pool[idx];
        var a = box.querySelector('a'), img = box.querySelector('img');
        a.href = b.u; img.src = b.i; img.alt = b.a;
    })();
    </script>
    @endif
@endif
