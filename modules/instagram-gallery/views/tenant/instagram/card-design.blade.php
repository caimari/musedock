@extends('layouts::app')

@section('title', $en ? 'Instagram card design' : 'Diseño de láminas')

@section('content')
@php
    $L = fn (array $pair) => $pair[$en ? 'en' : 'es'] ?? reset($pair);
    $query = $isSuper && $site ? '?site=' . $site : '';
@endphp
<style>
.cd-tpl{border:2px solid #e9ecef;border-radius:10px;padding:12px 14px;cursor:pointer;background:#fff;height:100%;display:block}
.cd-tpl:hover{border-color:#adb5bd}
.cd-tpl.on{border-color:#dc2743;box-shadow:0 0 0 3px rgba(220,39,67,.12)}
.cd-tpl input{display:none}
.cd-slides{display:flex;gap:12px;overflow-x:auto;padding-bottom:6px}
.cd-slides img{width:260px;aspect-ratio:4/5;border-radius:8px;border:1px solid #dee2e6;flex:0 0 auto;background:#f1f3f5}
.cd-fields[hidden]{display:none!important}
</style>
<div class="app-content"><div class="container-fluid" style="max-width:1100px">

<div class="page-header" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:1.5rem;flex-wrap:wrap;gap:12px">
    <div class="d-flex align-items-center gap-3">
        <div style="width:48px;height:48px;border-radius:12px;background:linear-gradient(135deg,#f58529,#dd2a7b,#8134af);display:flex;align-items:center;justify-content:center;flex-shrink:0">
            <i class="bi bi-palette" style="font-size:1.35rem;color:#fff"></i>
        </div>
        <div>
            <h3 class="mb-0" style="font-size:1.25rem;font-weight:700">{{ $en ? 'Instagram card design' : 'Diseño de láminas' }}</h3>
            <div class="text-muted" style="font-size:.85rem">{{ $en ? 'How this site\'s posts look on Instagram, on any account that publishes them.' : 'Cómo salen en Instagram los artículos de este medio, en cualquier cuenta que los publique.' }}</div>
        </div>
    </div>
    <div class="d-flex gap-2">
        <a href="/{{ $basePath }}/social-publisher/queue" class="btn btn-outline-secondary btn-sm"><i class="bi bi-calendar2-check"></i> {{ $en ? 'Posts' : 'Publicaciones' }}</a>
        <a href="/{{ $basePath }}/social-publisher/guide" class="btn btn-outline-secondary btn-sm"><i class="bi bi-book"></i> {{ $en ? 'Guide' : 'Guía' }}</a>
    </div>
</div>

@if($isSuper)
<form method="get" class="bg-white border rounded p-3 mb-3 d-flex align-items-center gap-2 flex-wrap">
    <label class="mb-0 fw-semibold" for="cd-site">{{ $en ? 'Site' : 'Medio' }}</label>
    <select id="cd-site" name="site" class="form-select form-select-sm" style="max-width:360px" onchange="this.form.submit()">
        <option value="">{{ $en ? 'Choose a site…' : 'Elige un medio…' }}</option>
        @foreach($sites as $s)
            <option value="{{ $s['id'] }}" @selected($s['id'] === $site)>{{ $s['name'] }}@if($s['template'] !== 'classic') · {{ $L($templates[$s['template']]['label'] ?? ['es' => $s['template']]) }}@endif</option>
        @endforeach
    </select>
</form>
@endif

@if(!$site)
    <div class="alert alert-info">{{ $en ? 'Choose a site to see and change its design.' : 'Elige un medio para ver y cambiar su diseño.' }}</div>
@else
<form id="cd-form" class="bg-white border rounded p-4 mb-3">
    <input type="hidden" name="site" value="{{ $site }}">
    <h5 class="mb-3" style="font-size:1rem;font-weight:700">{{ $siteName }}</h5>
    <div class="row g-3 mb-3">
        @foreach($templates as $key => $tpl)
        <div class="col-md-6">
            <label class="cd-tpl {{ $config['template'] === $key ? 'on' : '' }}">
                <input type="radio" name="template" value="{{ $key }}" @checked($config['template'] === $key)>
                <strong>{{ $L($tpl['label']) }}</strong>@if($key === 'classic') <span class="badge bg-light text-dark border ms-1">{{ $en ? 'default' : 'por defecto' }}</span>@endif
                <div class="text-muted mt-1" style="font-size:.85rem">{{ $L($tpl['description']) }}</div>
            </label>
        </div>
        @endforeach
    </div>

    @foreach($templates as $key => $tpl)
        @if($tpl['fields'])
        <div class="cd-fields row g-3 mb-2" data-tpl="{{ $key }}" @if($config['template'] !== $key) hidden @endif>
            @foreach($tpl['fields'] as $name => [$type, $default, $label])
                @php $value = $config['template'] === $key ? ($config['options'][$name] ?? $default) : $default; @endphp
                <div class="{{ $type === 'text' ? 'col-md-6' : 'col-md-3' }}">
                    @if($type === 'bool')
                        <input type="hidden" name="options[{{ $name }}]" value="0" @disabled($config['template'] !== $key)>
                        <div class="form-check mt-4"><input class="form-check-input" type="checkbox" id="cd-{{ $key }}-{{ $name }}" name="options[{{ $name }}]" value="1" @checked($value === '1') @disabled($config['template'] !== $key)><label class="form-check-label" for="cd-{{ $key }}-{{ $name }}">{{ $L($label) }}</label></div>
                    @else
                        <label class="form-label mb-1" style="font-size:.82rem" for="cd-{{ $key }}-{{ $name }}">{{ $L($label) }}</label>
                        <input class="form-control form-control-sm {{ $type === 'color' ? 'form-control-color w-100' : '' }}" type="{{ $type === 'color' ? 'color' : 'text' }}" id="cd-{{ $key }}-{{ $name }}" name="options[{{ $name }}]" value="{{ $value }}" maxlength="40" @disabled($config['template'] !== $key)>
                    @endif
                </div>
            @endforeach
        </div>
        @endif
    @endforeach

    <div class="d-flex gap-2 mt-3">
        <button type="button" id="cd-preview" class="btn btn-outline-secondary btn-sm"><i class="bi bi-eye"></i> {{ $en ? 'Preview' : 'Ver muestra' }}</button>
        <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check2"></i> {{ $en ? 'Save design' : 'Guardar diseño' }}</button>
        <span id="cd-msg" class="align-self-center text-muted" style="font-size:.85rem"></span>
    </div>
</form>

<div class="bg-white border rounded p-4">
    <div class="d-flex justify-content-between align-items-baseline mb-2">
        <h6 class="mb-0" style="font-weight:700">{{ $en ? 'Preview' : 'Muestra' }}</h6>
        <span class="text-muted" style="font-size:.82rem">{{ $sample ? (($en ? 'With: ' : 'Con: ') . $sample['title']) : ($en ? 'This site has no published article with an image yet.' : 'Este medio aún no tiene artículos publicados con imagen.') }}</span>
    </div>
    <div id="cd-slides" class="cd-slides"></div>
    <p class="text-muted mt-2 mb-0" style="font-size:.8rem">{{ $en ? 'The preview is not saved. Posts already prepared keep their images; the design applies to the ones prepared from now on.' : 'La muestra no se guarda. Las publicaciones ya preparadas conservan sus láminas; el diseño se aplica a las que se preparen a partir de ahora.' }}</p>
</div>

<script>
(function () {
    const form = document.getElementById('cd-form');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const base = '/{{ $basePath }}/social-publisher/card-design';
    const msg = document.getElementById('cd-msg');
    const slides = document.getElementById('cd-slides');
    const body = () => { const fd = new FormData(form); fd.append('_csrf', csrf); return fd; };
    const post = (url) => fetch(url, { method: 'POST', credentials: 'same-origin', body: body(), headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf } }).then(r => r.json());

    form.querySelectorAll('input[name="template"]').forEach(r => r.addEventListener('change', () => {
        form.querySelectorAll('.cd-tpl').forEach(l => l.classList.toggle('on', l.contains(r) ? r.checked : false));
        form.querySelectorAll('.cd-fields').forEach(f => {
            const on = f.dataset.tpl === r.value;
            f.hidden = !on;
            f.querySelectorAll('input').forEach(i => i.disabled = !on);
        });
        preview();
    }));

    let busy = false;
    async function preview() {
        if (busy) return;
        busy = true;
        msg.textContent = '{{ $en ? 'Drawing…' : 'Dibujando…' }}';
        try {
            const d = await post(base + '/preview');
            if (!d.ok) { msg.textContent = d.message || 'Error'; return; }
            slides.innerHTML = '';
            d.slides.forEach(src => { const i = new Image(); i.src = src; i.alt = ''; slides.appendChild(i); });
            msg.textContent = '';
        } catch (e) { msg.textContent = '{{ $en ? 'Could not draw the preview.' : 'No se pudo dibujar la muestra.' }}'; }
        finally { busy = false; }
    }
    document.getElementById('cd-preview').addEventListener('click', preview);
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        msg.textContent = '…';
        try { const d = await post(base + '/save'); msg.textContent = d.message || (d.ok ? 'OK' : 'Error'); }
        catch (err) { msg.textContent = 'Error'; }
    });
    @if($sample) preview(); @endif
})();
</script>
@endif

</div></div>
@endsection
