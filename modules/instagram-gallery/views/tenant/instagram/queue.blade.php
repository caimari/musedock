@extends('layouts::app')

@section('title', 'Publicaciones en redes')

@section('content')
<style>
.sp-row{display:flex;gap:16px;border:1px solid #e9ecef;border-radius:10px;background:#fff;padding:14px;margin-bottom:12px}
.sp-thumbs{display:flex;gap:6px;flex-shrink:0;width:210px;overflow-x:auto}
.sp-thumbs img{height:120px;border-radius:6px;border:1px solid #eee}
.sp-cap{white-space:pre-line;font-size:.85rem;color:#495057;max-height:118px;overflow:auto}
.sp-actions{display:flex;flex-direction:column;gap:6px;min-width:190px}
@media(max-width:767px){.sp-row{flex-direction:column}.sp-thumbs{width:100%}}
</style>
<div class="app-content"><div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-0" style="font-size:1.25rem;font-weight:700"><i class="bi bi-calendar2-check"></i> Publicaciones en redes</h3>
            <p class="text-muted mb-0" style="font-size:.85rem">Nada sale en Instagram ni Facebook hasta que alguien lo aprueba aquí. Las horas son de España.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="/{{ $basePath }}/social-publisher" class="btn btn-outline-secondary btn-sm"><i class="bi bi-person-badge"></i> Cuentas</a>
            <a href="/{{ $basePath }}/social-publisher/guide" class="btn btn-outline-secondary btn-sm"><i class="bi bi-book"></i> Guía</a>
        </div>
    </div>

    <ul class="nav nav-pills mb-3" style="font-size:.88rem">
        @foreach(['pending' => 'Por aprobar', 'scheduled' => 'Programadas', 'problems' => 'Con problemas', 'done' => 'Publicadas', 'discarded' => 'Descartadas'] as $__k => $__label)
        <li class="nav-item"><a class="nav-link {{ $view === $__k ? 'active' : '' }}" href="?view={{ $__k }}">{{ $__label }} <span class="badge bg-light text-dark">{{ $counts[$__k] }}</span></a></li>
        @endforeach
    </ul>

    @if(empty($rows))
        <div class="text-center text-muted py-5 border rounded bg-white">No hay nada aquí.</div>
    @endif

    @foreach($rows as $row)
    <div class="sp-row" data-id="{{ $row['id'] }}">
        @if($row['network'] === 'instagram')
        <div class="sp-thumbs">
            @foreach($row['slides'] as $__s)<img src="{{ $__s['path'] }}" alt="{{ $__s['alt'] }}" loading="lazy" onerror="this.style.display='none'">@endforeach
        </div>
        @endif
        <div class="flex-grow-1" style="min-width:0">
            <div class="mb-1">
                <i class="bi bi-{{ $row['network'] }}" style="color:{{ $row['network'] === 'instagram' ? '#dc2743' : '#1877f2' }}"></i>
                <strong>{{ $row['network'] === 'instagram' ? '@' . $row['username'] : ($row['facebook_page_name'] ?: 'Facebook') }}</strong>
                <span class="badge bg-light text-dark border">{{ strtoupper($row['locale']) }}</span>
                @if($isSuper)<span class="badge bg-light text-dark border">{{ $row['domain'] }}</span>@endif
                @if($row['source'] === 'auto')<span class="badge bg-info text-dark">automática</span>@endif
                @if($row['source'] === 'mcp')<span class="badge bg-info text-dark">IA (MCP)</span>@endif
            </div>
            <div class="mb-1"><a href="{{ $row['link'] }}" target="_blank" rel="noopener">{{ $row['post_title'] }}</a></div>
            <div class="sp-cap">{{ $row['caption'] }}</div>
            @php $__collab = \Modules\InstagramGallery\Services\SocialQueue::collaboratorsOf($row); @endphp
            @if($row['network'] === 'instagram' && ($__collab || in_array($row['status'], ['proposed', 'approved', 'failed'], true)))
            <div class="mt-1" style="font-size:.82rem"><i class="bi bi-people"></i> Colaboradores:
                {{ $__collab ? '@' . implode(', @', $__collab) : 'ninguno' }}
                @if(in_array($row['status'], ['proposed', 'approved', 'failed'], true) && empty($row['remote_container']))
                · <a href="#" class="sp-collab" data-current="{{ $__collab ? '@' . implode(', @', $__collab) : '' }}">cambiar</a>
                @endif
            </div>
            @endif
            @if(!empty($row['last_error']))<div class="text-danger mt-1" style="font-size:.82rem"><i class="bi bi-exclamation-triangle"></i> {{ $row['last_error'] }}</div>@endif
            <div class="text-muted mt-1" style="font-size:.78rem">
                Preparada el {{ $row['made'] }}
                @if($row['status'] === 'approved') · <strong>sale el {{ $row['when'] }}</strong> o en cuanto le toque @endif
                @if($row['status'] === 'publishing') · <strong>publicándose…</strong> @endif
                @if($row['status'] === 'proposed' && $row['when']) · hora propuesta: {{ $row['when'] }} @endif
                @if($row['status'] === 'published') · <strong>publicada el {{ $row['when'] }}</strong> @endif
            </div>
        </div>
        <div class="sp-actions">
            @if(in_array($row['status'], ['proposed', 'failed'], true))
                @if($canApprove)
                <button class="btn btn-success btn-sm sp-act" data-act="approve" data-mode="now" data-ask="Saldrá en un minuto en la cuenta real. ¿Publicar ahora?"><i class="bi bi-send"></i> Publicar ahora</button>
                <button class="btn btn-outline-success btn-sm sp-act" data-act="approve" data-mode="schedule">Aprobar (cuando le toque)</button>
                @endif
                <a class="btn btn-outline-primary btn-sm" href="/{{ $basePath }}/social-publisher/compose?post_id={{ $row['post_id'] }}&amp;locale={{ $row['locale'] }}"><i class="bi bi-pencil"></i> Editar</a>
                <button class="btn btn-outline-secondary btn-sm sp-act" data-act="cancel" data-ask="¿Descartar esta publicación?">Descartar</button>
            @elseif($row['status'] === 'approved')
                <button class="btn btn-outline-danger btn-sm sp-act" data-act="cancel" data-ask="¿Cancelar esta publicación programada?">Cancelar</button>
            @elseif($row['status'] === 'uncertain' && $canApprove)
                <div style="font-size:.8rem" class="text-muted">Meta no confirmó. Míralo en la cuenta y di qué pasó:</div>
                <button class="btn btn-outline-success btn-sm sp-act" data-act="resolve" data-published="1" data-ask="¿Confirmas que SÍ está publicada en la cuenta?">Sí se publicó</button>
                <button class="btn btn-outline-danger btn-sm sp-act" data-act="resolve" data-published="0" data-ask="¿Confirmas que NO está publicada? Volverá a «Por aprobar».">No se publicó</button>
            @elseif($row['status'] === 'published' && !empty($row['permalink']))
                <a class="btn btn-outline-primary btn-sm" href="{{ $row['permalink'] }}" target="_blank" rel="noopener">Ver publicación</a>
            @endif
        </div>
    </div>
    @endforeach
</div></div>
@endsection

@push('scripts')
<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    document.addEventListener('click', async (e) => {
        const c = e.target.closest('.sp-collab');
        if (c) {
            e.preventDefault();
            const v = prompt('Cuentas de Instagram colaboradoras (hasta {{ \Modules\InstagramGallery\Services\SocialComposer::COLLABORATORS_MAX }}), separadas por comas. Vacío = ninguna.', c.dataset.current || '');
            if (v === null) return;
            const fd = new FormData();
            fd.append('_csrf', csrf);
            fd.append('collaborators', v);
            try {
                const r = await fetch('/{{ $basePath }}/social-publisher/queue/' + c.closest('.sp-row').dataset.id + '/collaborators', {
                    method: 'POST', credentials: 'same-origin', body: fd,
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf }
                });
                const d = await r.json();
                alert(d.message || (d.ok ? 'Hecho.' : 'No se pudo completar.'));
                if (d.ok) location.reload();
            } catch (err) { alert('Error de red. Inténtalo otra vez.'); }
            return;
        }
        const b = e.target.closest('.sp-act');
        if (!b) return;
        if (b.dataset.ask && !confirm(b.dataset.ask)) return;
        const row = b.closest('.sp-row');
        const fd = new FormData();
        fd.append('_csrf', csrf);
        if (b.dataset.mode) fd.append('mode', b.dataset.mode);
        if (b.dataset.published) fd.append('published', b.dataset.published);
        row.querySelectorAll('button').forEach(x => x.disabled = true);
        try {
            const r = await fetch('/{{ $basePath }}/social-publisher/queue/' + row.dataset.id + '/' + b.dataset.act, {
                method: 'POST', credentials: 'same-origin', body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf }
            });
            const d = await r.json();
            alert(d.message || (d.ok ? 'Hecho.' : 'No se pudo completar.'));
            if (d.ok) { location.reload(); return; }
        } catch (err) { alert('Error de red. Inténtalo otra vez.'); }
        row.querySelectorAll('button').forEach(x => x.disabled = false);
    });
})();
</script>
@endpush
