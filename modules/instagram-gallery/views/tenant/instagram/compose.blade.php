@extends('layouts::app')

@section('title', 'Publicar en redes')

@section('content')
<style>
.sc-img{position:relative;width:104px;cursor:pointer;border:3px solid transparent;border-radius:8px;overflow:hidden;background:#f1f3f5}
.sc-img img{width:100%;height:104px;object-fit:contain;display:block}
.sc-img.on{border-color:#0d6efd}
.sc-img b{position:absolute;top:4px;left:4px;background:#0d6efd;color:#fff;border-radius:50%;width:22px;height:22px;font-size:12px;display:none;align-items:center;justify-content:center}
.sc-img.on b{display:flex}
.sc-slides{display:flex;gap:10px;overflow-x:auto;padding-bottom:8px}
.sc-slides img{height:330px;border:1px solid #dee2e6;border-radius:6px}
.sc-box{border:1px solid #e9ecef;border-radius:10px;background:#fff;padding:16px;margin-bottom:14px}
</style>
<div class="app-content"><div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-0" style="font-size:1.25rem;font-weight:700"><i class="bi bi-megaphone"></i> Publicar en redes</h3>
            <p class="text-muted mb-0" style="font-size:.88rem">{{ $site }} · {{ $title }}</p>
        </div>
        <a href="/{{ $basePath }}/social-publisher/queue" class="btn btn-outline-secondary btn-sm"><i class="bi bi-calendar2-check"></i> Publicaciones</a>
    </div>

    @if(!$publishable)
        <div class="alert alert-warning">Este artículo no está publicado y visible para todos. Publícalo antes de llevarlo a redes.</div>
    @elseif(empty($accounts))
        <div class="alert alert-info">Este sitio no tiene ninguna cuenta. Conecta una en <a href="/{{ $basePath }}/social-publisher">Redes sociales</a>{{ $isSuper ? ' o asígnale una cuenta compartida con el botón «Sitios».' : ' o pide que te asignen una cuenta compartida.' }}</div>
    @else
    @if(!empty($history))
    <div class="sc-box">
        <strong>Este artículo en redes</strong>
        @foreach($history as $__h)
        <div style="font-size:.85rem"><i class="bi bi-{{ $__h['network'] }}"></i> {{ $__h['network'] === 'instagram' ? '@' . $__h['username'] : $__h['facebook_page_name'] }} · {{ strtoupper($__h['locale']) }} ·
            {{ ['proposed' => 'por aprobar', 'approved' => 'programada', 'publishing' => 'publicándose', 'published' => 'publicada', 'failed' => 'falló', 'uncertain' => 'sin confirmar'][$__h['status']] ?? $__h['status'] }} {{ $__h['when'] }}
            @if(!empty($__h['permalink']))<a href="{{ $__h['permalink'] }}" target="_blank" rel="noopener">ver</a>@endif</div>
        @endforeach
    </div>
    @endif

    <form id="sc-form" autocomplete="off">
    <div class="row">
        <div class="col-lg-7">
            <div class="sc-box">
                <div class="row g-2">
                    <div class="col-md-7">
                        <label class="form-label">Cuenta</label>
                        <select class="form-select" name="connection_id" id="sc-account">
                            @foreach($accounts as $__a)
                            <option value="{{ $__a['id'] }}" data-ig="{{ $__a['instagram'] ? 1 : 0 }}" data-fb="{{ $__a['facebook'] ? 1 : 0 }}" data-page="{{ $__a['page'] }}" data-gap="{{ $__a['gap'] }}">{{ '@' . $__a['username'] }}{{ $__a['shared'] ? ' (compartida)' : '' }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">Idioma</label>
                        <select class="form-select" name="locale" id="sc-locale">
                            @foreach($links as $__l => $__u)<option value="{{ $__l }}" {{ $__l === $locale ? 'selected' : '' }}>{{ strtoupper($__l) }}</option>@endforeach
                        </select>
                    </div>
                </div>
                <div class="mt-3 d-flex gap-4 flex-wrap">
                    <label><input type="checkbox" name="networks[]" value="instagram" id="sc-ig" checked> <i class="bi bi-instagram" style="color:#dc2743"></i> Instagram <span class="text-danger" id="sc-ig-why" style="font-size:.8rem"></span></label>
                    <label><input type="checkbox" name="networks[]" value="facebook" id="sc-fb" checked> <i class="bi bi-facebook" style="color:#1877f2"></i> Facebook <span class="text-muted" id="sc-fb-why" style="font-size:.8rem"></span></label>
                </div>
            </div>

            <div class="sc-box" id="sc-ig-box">
                <label class="form-label"><i class="bi bi-instagram"></i> Texto de Instagram <small class="text-muted"><span id="sc-count"></span></small></label>
                <textarea class="form-control" name="caption_instagram" id="sc-cap-ig" rows="10">{{ $captionIg }}</textarea>
                <small class="text-muted">Las menciones (con arroba) salen de los enlaces del artículo: comprueba que son correctas. En Instagram los enlaces no se pueden pulsar.</small>
                <div class="mt-3">
                    <label class="form-label mb-1" for="sc-collab"><i class="bi bi-people"></i> Colaboradores <small class="text-muted">(hasta {{ \Modules\InstagramGallery\Services\SocialComposer::COLLABORATORS_MAX }}, opcional)</small></label>
                    <input type="text" class="form-control" name="collaborators" id="sc-collab" maxlength="300" placeholder="@artista, @festival" value="{{ $collaborators ?? '' }}">
                    <small class="text-muted">Reciben una invitación; si la aceptan, la publicación sale también en su perfil con los dos nombres. Avísales: a veces Instagram no se lo notifica.@if(!empty($mentionsIg)) Del artículo: @foreach($mentionsIg as $__m)<a href="#" class="sc-collab-add" data-u="{{ $__m }}">{{ $__m }}</a> @endforeach @endif</small>
                </div>
                <hr>
                <label class="form-label">Imágenes <small class="text-muted">(pulsa para elegir; el orden es el del carrusel, hasta 10)</small></label>
                @if(empty($images))
                <div class="alert alert-warning mb-2">El artículo no tiene imágenes en la biblioteca: solo se puede publicar en Facebook.</div>
                @endif
                <div class="d-flex gap-2 flex-wrap mb-3" id="sc-images">
                    @foreach($images as $__i)<div class="sc-img" data-url="{{ $__i['url'] }}" title="{{ $__i['alt'] }}"><b></b><img src="{{ media_thumb_url($__i['url'], 'thumb') }}" alt="{{ $__i['alt'] }}" loading="lazy"></div>@endforeach
                </div>
                <label class="mb-2"><input type="checkbox" id="sc-cover" checked> Primera lámina con titular y logotipo</label>
                <input type="text" class="form-control" name="headline" id="sc-headline" maxlength="200" value="{{ $title }}" aria-label="Titular de la portada">
            </div>

            <div class="sc-box" id="sc-fb-box">
                <label class="form-label"><i class="bi bi-facebook"></i> Texto de Facebook</label>
                <textarea class="form-control" name="caption_facebook" id="sc-cap-fb" rows="5">{{ $captionFb }}</textarea>
                <small class="text-muted">Debajo va el enlace del artículo con su foto y su titular: <span id="sc-link">{{ $links[$locale] }}</span></small>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="sc-box">
                <div class="d-flex justify-content-between mb-2"><strong>Así queda en Instagram</strong><button type="button" class="btn btn-outline-primary btn-sm" id="sc-refresh">Ver láminas</button></div>
                <div class="sc-slides" id="sc-slides"><span class="text-muted" style="font-size:.85rem">Pulsa «Ver láminas».</span></div>
            </div>
            <div class="sc-box">
                <label class="form-label">Cuándo (hora de España)</label>
                <input type="datetime-local" class="form-control mb-2" name="scheduled_at" id="sc-when">
                <small class="text-muted d-block mb-3">Sin hora: en cuanto le toque. Esta cuenta deja al menos <span id="sc-gap"></span> min entre publicaciones; «Publicar ahora» no espera.</small>
                <label class="d-block mb-3"><input type="checkbox" name="again" value="1"> Publicar otra vez aunque ya saliera</label>
                <div class="d-grid gap-2">
                    @if($canApprove)
                    <button type="button" class="btn btn-success sc-send" data-mode="now"><i class="bi bi-send"></i> Publicar ahora</button>
                    <button type="button" class="btn btn-outline-success sc-send" data-mode="schedule">Programar</button>
                    @endif
                    @if($canPropose)<button type="button" class="btn btn-outline-secondary sc-send" data-mode="save">Guardar por aprobar</button>@endif
                </div>
                <div id="sc-msg" class="mt-2" role="status" style="font-size:.88rem"></div>
            </div>
        </div>
    </div>
    </form>
    @endif
</div></div>
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('sc-form');
    if (!form) return;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const base = '/{{ $basePath }}/social-publisher/compose/';
    const postId = '{{ (int) $post['id'] }}';
    const links = @json($links);
    const $ = id => document.getElementById(id);
    const picked = [];
    const touched = { ig: false, fb: false };

    function paintImages() {
        document.querySelectorAll('.sc-img').forEach(el => {
            const n = picked.indexOf(el.dataset.url);
            el.classList.toggle('on', n >= 0);
            el.querySelector('b').textContent = n >= 0 ? n + 1 : '';
        });
    }
    document.querySelectorAll('.sc-img').forEach((el, i) => {
        if (i < 5) picked.push(el.dataset.url);
        el.addEventListener('click', () => {
            const n = picked.indexOf(el.dataset.url);
            if (n >= 0) picked.splice(n, 1); else if (picked.length < 10) picked.push(el.dataset.url);
            paintImages();
        });
    });
    paintImages();

    function data(extra) {
        const fd = new FormData(form);
        fd.append('_csrf', csrf);
        fd.append('post_id', postId);
        fd.append('cover', $('sc-cover').checked ? '1' : '0');
        picked.forEach(u => fd.append('images[]', u));
        Object.entries(extra || {}).forEach(([k, v]) => fd.append(k, v));
        return fd;
    }
    async function send(path, extra) {
        const r = await fetch(base + path, { method: 'POST', credentials: 'same-origin', body: data(extra), headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf } });
        return r.json();
    }
    function account() { return $('sc-account').selectedOptions[0]; }
    function sync() {
        const a = account();
        const ig = a.dataset.ig === '1' && document.querySelectorAll('.sc-img').length > 0, fb = a.dataset.fb === '1';
        $('sc-ig').disabled = !ig; if (!ig) $('sc-ig').checked = false;
        $('sc-fb').disabled = !fb; if (!fb) $('sc-fb').checked = false;
        $('sc-ig-why').textContent = a.dataset.ig === '1' ? '' : 'hay que volver a autorizarla';
        $('sc-fb-why').textContent = fb ? a.dataset.page : 'sin Página vinculada';
        $('sc-gap').textContent = a.dataset.gap;
        $('sc-ig-box').style.display = $('sc-ig').checked ? '' : 'none';
        $('sc-fb-box').style.display = $('sc-fb').checked ? '' : 'none';
        $('sc-link').textContent = links[$('sc-locale').value] || '';
        count();
    }
    function count() {
        const t = $('sc-cap-ig').value;
        const tags = (t.match(/(^|[^\p{L}\p{N}&])#[\p{L}\p{N}_]+/gu) || []).length;
        $('sc-count').textContent = [...t].length + ' / 2200 · ' + tags + ' / {{ \Modules\InstagramGallery\Services\SocialComposer::IG_HASHTAGS_MAX }} hashtags';
        $('sc-count').className = [...t].length > 2200 || tags > {{ \Modules\InstagramGallery\Services\SocialComposer::IG_HASHTAGS_MAX }} ? 'text-danger' : '';
    }
    async function captions() {
        try {
            const d = await send('preview', { what: 'captions' });
            if (!d.ok) return;
            if (!touched.ig) $('sc-cap-ig').value = d.instagram;
            if (!touched.fb) $('sc-cap-fb').value = d.facebook;
            count();
        } catch (e) { /* se queda el texto que había */ }
    }
    $('sc-cap-ig').addEventListener('input', () => { touched.ig = true; count(); });
    document.querySelectorAll('.sc-collab-add').forEach(a => a.addEventListener('click', (e) => {
        e.preventDefault();
        const f = $('sc-collab'), u = a.dataset.u;
        const have = f.value.split(/[\s,;]+/).filter(Boolean).map(x => x.replace(/^@/, '').toLowerCase());
        if (!have.includes(u.replace(/^@/, '').toLowerCase())) f.value = (f.value.trim() ? f.value.trim().replace(/,$/, '') + ', ' : '') + u;
    }));
    $('sc-cap-fb').addEventListener('input', () => { touched.fb = true; });
    $('sc-ig').addEventListener('change', sync);
    $('sc-fb').addEventListener('change', sync);
    $('sc-account').addEventListener('change', () => { $('sc-ig').checked = $('sc-fb').checked = true; sync(); captions(); });
    $('sc-locale').addEventListener('change', () => {
        if ((touched.ig || touched.fb) && !confirm('Se cambiarán los textos por los de ese idioma. ¿Seguir?')) { location.reload(); return; }
        location.href = '?post_id=' + postId + '&locale=' + encodeURIComponent($('sc-locale').value);
    });
    $('sc-refresh').addEventListener('click', async () => {
        const box = $('sc-slides');
        box.textContent = 'Dibujando…';
        try {
            const d = await send('preview', { what: 'slides' });
            box.textContent = d.ok ? '' : d.message;
            (d.slides || []).forEach(s => { const i = document.createElement('img'); i.src = s.path; i.alt = s.alt; box.appendChild(i); });
        } catch (e) { box.textContent = 'Error de red.'; }
    });
    document.querySelectorAll('.sc-send').forEach(b => b.addEventListener('click', async () => {
        if (b.dataset.mode === 'now' && !confirm('Se publicará en la cuenta real en un minuto. ¿Seguir?')) return;
        document.querySelectorAll('.sc-send').forEach(x => x.disabled = true);
        $('sc-msg').textContent = 'Preparando…';
        try {
            const d = await send('save', { mode: b.dataset.mode });
            $('sc-msg').className = 'mt-2 ' + (d.ok ? 'text-success' : 'text-danger');
            $('sc-msg').textContent = d.message || 'No se pudo completar.';
            if (d.ok) { setTimeout(() => location.href = d.redirect, 1400); return; }
        } catch (e) { $('sc-msg').textContent = 'Error de red. Mira en «Publicaciones» si llegó a guardarse.'; }
        document.querySelectorAll('.sc-send').forEach(x => x.disabled = false);
    }));
    sync();
})();
</script>
@endpush
