@extends('layouts::app')

@section('title', 'Publicaciones en redes')

@section('content')
<style>
.sp-row{display:flex;gap:16px;border:1px solid #e9ecef;border-radius:10px;background:#fff;padding:14px;margin-bottom:12px}
.sp-thumbs{flex-shrink:0;width:190px}
.sp-profile{color:inherit;text-decoration:none}.sp-profile:hover{color:#dc2743;text-decoration:underline;text-underline-offset:3px}
/* Carrusel como en Instagram (2026-12-07): una foto 4:5 cada vez, flechas, puntos, arrastre; clic = galería grande */
.sp-car{position:relative;width:100%;aspect-ratio:4/5;overflow:hidden;border-radius:8px;border:1px solid #e9ecef;background:#f1f3f5;touch-action:pan-y;user-select:none}
.sp-track{display:flex;height:100%;transition:transform .3s ease}
.sp-track img{flex:0 0 100%;width:100%;height:100%;object-fit:cover;cursor:zoom-in;-webkit-user-drag:none}
.sp-nav{position:absolute;top:50%;transform:translateY(-50%);width:26px;height:26px;border-radius:50%;border:0;background:rgba(255,255,255,.92);color:#212529;display:flex;align-items:center;justify-content:center;box-shadow:0 1px 4px rgba(0,0,0,.25);font-size:.8rem;opacity:0;transition:opacity .2s;z-index:2;padding:0}
.sp-car:hover .sp-nav{opacity:1}.sp-nav[hidden]{display:none}
.sp-prev{left:6px}.sp-next{right:6px}
.sp-dots{position:absolute;bottom:7px;left:50%;transform:translateX(-50%);display:flex;gap:4px;z-index:2;background:rgba(0,0,0,.38);padding:3px 6px;border-radius:10px}.sp-dots:empty{display:none}
.sp-dots span{width:6px;height:6px;border-radius:50%;background:rgba(255,255,255,.55);box-shadow:0 0 2px rgba(0,0,0,.4)}
.sp-dots span.on{background:#fff}
.sp-count{position:absolute;top:7px;right:7px;background:rgba(0,0,0,.6);color:#fff;font-size:.7rem;padding:1px 7px;border-radius:10px;z-index:2}
@media(hover:none){.sp-nav{opacity:1}}
.sp-lb{position:fixed;inset:0;background:rgba(0,0,0,.92);z-index:2000;display:none;align-items:center;justify-content:center}
.sp-lb.open{display:flex}
.sp-lb img{max-width:92vw;max-height:88vh;border-radius:6px;box-shadow:0 10px 40px rgba(0,0,0,.5);user-select:none}
.sp-lb button{position:absolute;border:0;background:rgba(255,255,255,.12);color:#fff;width:46px;height:46px;border-radius:50%;font-size:1.3rem;display:flex;align-items:center;justify-content:center}
.sp-lb button:hover{background:rgba(255,255,255,.25)}
.sp-lb .lb-prev{left:18px;top:50%;transform:translateY(-50%)}.sp-lb .lb-next{right:18px;top:50%;transform:translateY(-50%)}
.sp-lb .lb-close{top:16px;right:16px}
.sp-lb .lb-count{position:absolute;bottom:18px;left:0;right:0;text-align:center;color:#ddd;font-size:.9rem}
.sp-cap{white-space:pre-line;font-size:.85rem;color:#495057;max-height:118px;overflow:auto}
.sp-actions{display:flex;flex-direction:column;gap:6px;min-width:190px}
@media(max-width:767px){.sp-row{flex-direction:column}.sp-thumbs{width:100%;max-width:280px}}
</style>
<div class="app-content"><div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-0" style="font-size:1.25rem;font-weight:700"><i class="bi bi-calendar2-check"></i> Publicaciones en redes</h3>
            <p class="text-muted mb-0" style="font-size:.85rem">Nada sale en Instagram ni Facebook hasta que alguien lo aprueba aquí. Las horas son de España.</p>
        </div>
        <div class="d-flex gap-2">
            <a href="/{{ $basePath }}/social-publisher" class="btn btn-outline-secondary btn-sm"><i class="bi bi-person-badge"></i> Cuentas</a>
            <a href="/{{ $basePath }}/social-publisher/card-design" class="btn btn-outline-secondary btn-sm"><i class="bi bi-palette"></i> Diseño de láminas</a>
            <a href="/{{ $basePath }}/social-publisher/guide" class="btn btn-outline-secondary btn-sm"><i class="bi bi-book"></i> Guía</a>
        </div>
    </div>

    @php $__net = $network ?? ''; $__netQs = $__net !== '' ? '&network=' . $__net : ''; @endphp
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
        <ul class="nav nav-pills mb-0" style="font-size:.88rem">
            @foreach(['pending' => 'Por aprobar', 'scheduled' => 'Programadas', 'problems' => 'Con problemas', 'done' => 'Publicadas', 'discarded' => 'Descartadas'] as $__k => $__label)
            <li class="nav-item"><a class="nav-link {{ $view === $__k ? 'active' : '' }}" href="?view={{ $__k }}{{ $__netQs }}">{{ $__label }} <span class="badge bg-light text-dark">{{ $counts[$__k] }}</span></a></li>
            @endforeach
        </ul>
        {{-- Filtro por red (2026-12-07) --}}
        <div class="btn-group btn-group-sm" role="group" aria-label="Red">
            @foreach(['' => ['Todas', 'bi-collection', '#6c757d'], 'instagram' => ['Instagram', 'bi-instagram', '#dc2743'], 'facebook' => ['Facebook', 'bi-facebook', '#1877f2']] as $__nk => [$__nl, $__ni, $__nc])
            <a href="?view={{ $view }}{{ $__nk !== '' ? '&network=' . $__nk : '' }}" class="btn {{ $__net === $__nk ? 'btn-secondary' : 'btn-outline-secondary' }}"><i class="bi {{ $__ni }}" style="{{ $__net === $__nk ? '' : 'color:' . $__nc }}"></i> {{ $__nl }}</a>
            @endforeach
        </div>
    </div>

    @if(empty($rows))
        <div class="text-center text-muted py-5 border rounded bg-white">No hay nada aquí.</div>
    @endif

    @foreach($rows as $row)
    <div class="sp-row" data-id="{{ $row['id'] }}"@if(!empty($row['busy'])) data-busy="1" data-status="{{ $row['status'] }}" data-attempts="{{ (int) $row['attempts'] }}"@endif>
        @if($row['network'] === 'instagram')
        <div class="sp-thumbs">
            <div class="sp-car">
                <div class="sp-track">
                    @foreach($row['slides'] as $__s)<img src="{{ $__s['path'] }}" alt="{{ $__s['alt'] }}" loading="lazy" draggable="false">@endforeach
                </div>
                <button type="button" class="sp-nav sp-prev" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>
                <button type="button" class="sp-nav sp-next" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button>
                <div class="sp-dots"></div><span class="sp-count"></span>
            </div>
        </div>
        @endif
        <div class="flex-grow-1" style="min-width:0">
            <div class="mb-1">
                <i class="bi bi-{{ $row['network'] }}" style="color:{{ $row['network'] === 'instagram' ? '#dc2743' : '#1877f2' }}"></i>
                {{-- Cuenta enlazada a su perfil, en pestaña nueva (2026-12-07) --}}
                @php $__profile = $row['network'] === 'instagram' ? (!empty($row['username']) ? 'https://www.instagram.com/' . rawurlencode($row['username']) . '/' : '') : (!empty($row['facebook_page_id']) ? 'https://www.facebook.com/' . rawurlencode($row['facebook_page_id']) : ''); @endphp
                @if($__profile)<a href="{{ $__profile }}" target="_blank" rel="noopener" class="sp-profile" title="Abrir en {{ $row['network'] === 'instagram' ? 'Instagram' : 'Facebook' }}">@endif<strong>{{ $row['network'] === 'instagram' ? '@' . $row['username'] : ($row['facebook_page_name'] ?: 'Facebook') }}</strong>@if($__profile)</a>@endif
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
                @forelse($__collab as $__ci => $__cu)<a href="https://www.instagram.com/{{ rawurlencode($__cu) }}/" target="_blank" rel="noopener" class="sp-profile" title="Abrir en Instagram">{{ '@' . $__cu }}</a>{{ $__ci < count($__collab) - 1 ? ',' : '' }} @empty ninguno @endforelse
                @if(in_array($row['status'], ['proposed', 'approved', 'failed'], true) && empty($row['remote_container']))
                · <a href="#" class="sp-collab" data-current="{{ $__collab ? '@' . implode(', @', $__collab) : '' }}">cambiar</a>
                @endif
            </div>
            @endif
            @if(!empty($row['last_error']))<div class="text-danger mt-1" style="font-size:.82rem"><i class="bi bi-exclamation-triangle"></i> {{ $row['last_error'] }}</div>@endif
            <div class="text-muted mt-1" style="font-size:.78rem">
                Preparada el {{ $row['made'] }}
                @if($row['status'] === 'approved' && empty($row['busy'])) · <strong>sale el {{ $row['when'] }}</strong> o en cuanto le toque @endif
                @if(!empty($row['busy'])) · <strong class="text-success">publicándose ahora…</strong> @endif
                @if($row['status'] === 'proposed' && $row['when']) · hora propuesta: {{ $row['when'] }} @endif
                @if($row['status'] === 'published') · <strong>publicada el {{ $row['when'] }}</strong> @endif
            </div>
        </div>
        <div class="sp-actions">
            @if(in_array($row['status'], ['proposed', 'failed'], true))
                @if($canApprove)
                <button class="btn btn-success btn-sm sp-now" data-endpoint="approve" data-network="{{ $row['network'] }}" data-account="{{ $row['network'] === 'instagram' ? '@' . $row['username'] : ($row['facebook_page_name'] ?: 'Facebook') }}" data-title="{{ $row['post_title'] }}"><i class="bi bi-send"></i> Publicar ahora</button>
                <button class="btn btn-outline-success btn-sm sp-act" data-act="approve" data-mode="schedule" data-kind="approve" data-title="¿Aprobar esta publicación?" data-ask="Saldrá a su hora o en cuanto le toque a la cuenta (respetando el tiempo entre publicaciones).">Aprobar (cuando le toque)</button>
                @endif
                <a class="btn btn-outline-primary btn-sm" href="/{{ $basePath }}/social-publisher/compose?post_id={{ $row['post_id'] }}&amp;locale={{ $row['locale'] }}"><i class="bi bi-pencil"></i> Editar</a>
                <button class="btn btn-outline-secondary btn-sm sp-act" data-act="cancel" data-kind="danger" data-title="¿Descartar esta publicación?" data-ask="No saldrá en la cuenta. La encontrarás en «Descartadas».">Descartar</button>
            @elseif(!empty($row['busy']))
                {{-- Ya forzada o subiéndose: nada que pulsar; la página se actualiza sola al terminar --}}
                <button class="btn btn-success btn-sm" disabled><span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Publicándose…</button>
                <div class="text-muted" style="font-size:.78rem">Se actualiza sola al terminar.</div>
            @elseif($row['status'] === 'approved')
                @if($canApprove)
                <button class="btn btn-success btn-sm sp-now" data-network="{{ $row['network'] }}" data-account="{{ $row['network'] === 'instagram' ? '@' . $row['username'] : ($row['facebook_page_name'] ?: 'Facebook') }}" data-title="{{ $row['post_title'] }}"><i class="bi bi-send"></i> Publicar ahora</button>
                @endif
                <button class="btn btn-outline-danger btn-sm sp-act" data-act="cancel" data-kind="danger" data-title="¿Cancelar esta publicación programada?" data-ask="No saldrá en la cuenta. La encontrarás en «Descartadas».">Cancelar</button>
            @elseif($row['status'] === 'uncertain' && $canApprove)
                <div style="font-size:.8rem" class="text-muted">Meta no confirmó. Míralo en la cuenta y di qué pasó:</div>
                <button class="btn btn-outline-success btn-sm sp-act" data-act="resolve" data-published="1" data-kind="approve" data-title="¿Sí está publicada?" data-ask="Confirmas que la has visto en la cuenta. Pasará a «Publicadas».">Sí se publicó</button>
                <button class="btn btn-outline-danger btn-sm sp-act" data-act="resolve" data-published="0" data-kind="danger" data-title="¿No está publicada?" data-ask="Confirmas que NO salió. Volverá a «Por aprobar».">No se publicó</button>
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
            editCollaborators(c);
            return;
        }
        const n = e.target.closest('.sp-now');
        if (n) { publishNow(n); return; }
        const b = e.target.closest('.sp-act');
        if (!b) return;
        const row = b.closest('.sp-row');
        const danger = b.dataset.kind === 'danger';
        const who = row.querySelector('strong') ? row.querySelector('strong').textContent.trim() : '';
        const ttl = row.querySelector('.flex-grow-1 > .mb-1 + .mb-1 a') ? row.querySelector('.flex-grow-1 > .mb-1 + .mb-1 a').textContent.trim() : '';
        const ask = await Swal.fire({
            title: b.dataset.title || b.textContent.trim(),
            html: (who ? '<div style="font-size:.95rem"><strong>' + esc(who) + '</strong></div>' : '') + (ttl ? '<div style="margin:8px 0 4px;font-weight:600">' + esc(ttl) + '</div>' : '') +
                  (b.dataset.ask ? '<div class="text-muted" style="font-size:.85rem">' + esc(b.dataset.ask) + '</div>' : ''),
            icon: danger ? 'warning' : 'question', showCancelButton: true, focusCancel: danger, reverseButtons: true,
            confirmButtonText: b.textContent.trim(), cancelButtonText: 'Volver',
            confirmButtonColor: danger ? '#dc3545' : '#198754', cancelButtonColor: '#6c757d',
            showLoaderOnConfirm: true, allowOutsideClick: () => !Swal.isLoading(),
            preConfirm: async () => {
                const fd2 = new FormData();
                fd2.append('_csrf', csrf);
                if (b.dataset.mode) fd2.append('mode', b.dataset.mode);
                if (b.dataset.published) fd2.append('published', b.dataset.published);
                try {
                    const r = await fetch('/{{ $basePath }}/social-publisher/queue/' + row.dataset.id + '/' + b.dataset.act, { method: 'POST', credentials: 'same-origin', body: fd2, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf } });
                    const d = await r.json();
                    if (!d.ok) { Swal.showValidationMessage(d.message || 'No se pudo completar.'); return false; }
                    return d;
                } catch (err) { Swal.showValidationMessage('Error de red. Inténtalo otra vez.'); return false; }
            }
        });
        if (!ask.isConfirmed) return;
        await Swal.fire({ icon: 'success', title: 'Hecho', text: ask.value.message || '', confirmButtonColor: '#198754', timer: 2200 });
        location.reload();
    });

    /* Carrusel de cada publicación (2026-12-07): una foto cada vez, flechas, puntos y arrastre; clic abre la galería grande */
    const lb = document.createElement('div');
    lb.className = 'sp-lb';
    lb.innerHTML = '<button type="button" class="lb-close" aria-label="Cerrar"><i class="bi bi-x-lg"></i></button>' +
        '<button type="button" class="lb-prev" aria-label="Anterior"><i class="bi bi-chevron-left"></i></button>' +
        '<img alt=""><button type="button" class="lb-next" aria-label="Siguiente"><i class="bi bi-chevron-right"></i></button><div class="lb-count"></div>';
    document.body.appendChild(lb);
    let lbList = [], lbI = 0;
    const lbShow = (i) => {
        lbI = (i + lbList.length) % lbList.length;
        const im = lbList[lbI];
        lb.querySelector('img').src = im.src; lb.querySelector('img').alt = im.alt;
        const many = lbList.length > 1;
        lb.querySelector('.lb-prev').style.display = lb.querySelector('.lb-next').style.display = many ? '' : 'none';
        lb.querySelector('.lb-count').textContent = many ? (lbI + 1) + ' / ' + lbList.length : '';
    };
    const lbOpen = (list, i) => { lbList = list; lbShow(i); lb.classList.add('open'); document.body.style.overflow = 'hidden'; };
    const lbClose = () => { lb.classList.remove('open'); document.body.style.overflow = ''; };
    lb.addEventListener('click', (e) => {
        if (e.target.closest('.lb-prev')) lbShow(lbI - 1);
        else if (e.target.closest('.lb-next')) lbShow(lbI + 1);
        else if (e.target.closest('.lb-close') || e.target === lb) lbClose();
    });
    document.addEventListener('keydown', (e) => {
        if (!lb.classList.contains('open')) return;
        if (e.key === 'Escape') lbClose();
        if (e.key === 'ArrowLeft') lbShow(lbI - 1);
        if (e.key === 'ArrowRight') lbShow(lbI + 1);
    });
    let lbX = null;
    lb.addEventListener('touchstart', (e) => { lbX = e.touches[0].clientX; }, { passive: true });
    lb.addEventListener('touchend', (e) => { if (lbX === null) return; const dx = e.changedTouches[0].clientX - lbX; if (Math.abs(dx) > 40) lbShow(lbI + (dx < 0 ? 1 : -1)); lbX = null; });

    document.querySelectorAll('.sp-car').forEach((car) => {
        const track = car.querySelector('.sp-track');
        let i = 0;
        const imgs = () => [...track.querySelectorAll('img')];
        const paint = () => {
            const n = imgs().length;
            if (!n) { car.closest('.sp-thumbs').style.display = 'none'; return; }
            i = Math.max(0, Math.min(i, n - 1));
            track.style.transform = 'translateX(' + (-100 * i) + '%)';
            car.querySelector('.sp-prev').hidden = i === 0;
            car.querySelector('.sp-next').hidden = i >= n - 1;
            car.querySelector('.sp-dots').innerHTML = n > 1 ? Array.from({ length: n }, (_, k) => '<span' + (k === i ? ' class="on"' : '') + '></span>').join('') : '';
            car.querySelector('.sp-count').textContent = n > 1 ? (i + 1) + '/' + n : '';
            car.querySelector('.sp-count').style.display = n > 1 ? '' : 'none';
        };
        imgs().forEach((im) => im.addEventListener('error', () => { im.remove(); paint(); }));
        car.querySelector('.sp-prev').addEventListener('click', (e) => { e.stopPropagation(); i--; paint(); });
        car.querySelector('.sp-next').addEventListener('click', (e) => { e.stopPropagation(); i++; paint(); });
        // Arrastre (ratón y dedo): pasa de foto; un toque sin arrastrar abre la galería
        let x0 = null, moved = false;
        const start = (x) => { x0 = x; moved = false; track.style.transition = 'none'; };
        const move = (x) => { if (x0 === null) return; const dx = x - x0; if (Math.abs(dx) > 5) moved = true; track.style.transform = 'translateX(calc(' + (-100 * i) + '% + ' + dx + 'px))'; };
        const end = (x) => {
            if (x0 === null) return;
            const dx = x - x0; x0 = null; track.style.transition = '';
            if (moved && Math.abs(dx) > 35) i += dx < 0 ? 1 : -1;
            paint();
        };
        car.addEventListener('mousedown', (e) => { if (e.target.closest('.sp-nav')) return; e.preventDefault(); start(e.clientX); });
        window.addEventListener('mousemove', (e) => move(e.clientX));
        window.addEventListener('mouseup', (e) => end(e.clientX));
        car.addEventListener('touchstart', (e) => start(e.touches[0].clientX), { passive: true });
        car.addEventListener('touchmove', (e) => move(e.touches[0].clientX), { passive: true });
        car.addEventListener('touchend', (e) => end(e.changedTouches[0].clientX));
        track.addEventListener('click', (e) => {
            const im = e.target.closest('img');
            if (!im || moved) return;
            const list = imgs();
            lbOpen(list, list.indexOf(im));
        });
        paint();
    });

    /* Filas en marcha (forzadas o subiéndose): se consultan cada 5 s y la página se recarga cuando acaban */
    const busy = [...document.querySelectorAll('.sp-row[data-busy="1"]')].map(r => ({ id: r.dataset.id, status: r.dataset.status, attempts: Number(r.dataset.attempts || 0) }));
    if (busy.length) {
        const t0 = Date.now();
        const poll = async () => {
            if (Swal.isVisible()) { setTimeout(poll, 5000); return; } /* el modal ya lo sigue */
            for (const b of busy) {
                try {
                    const s = await (await fetch('/{{ $basePath }}/social-publisher/queue/' + b.id + '/status', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json();
                    if (s && s.ok && (s.status !== b.status || Number(s.attempts) !== b.attempts)) { location.reload(); return; }
                } catch (err) {}
            }
            if (Date.now() - t0 < 10 * 60 * 1000) setTimeout(poll, 5000);
        };
        setTimeout(poll, 5000);
    }

    /* Colaboradores con modal (2026-12-07): con o sin @, comas o espacios, o el enlace del perfil; vista previa en vivo */
    const COLLAB_MAX = {{ \Modules\InstagramGallery\Services\SocialComposer::COLLABORATORS_MAX }};
    const parseCollab = (v) => {
        const out = [], bad = [];
        String(v || '').split(/[\s,;]+/).forEach((raw) => {
            let u = raw.trim(); if (!u) return;
            const m = u.match(/instagram\.com\/([^\/?#\s]+)/i); if (m) u = m[1];
            u = u.replace(/^@+/, '').toLowerCase();
            if (/^(?!.*\.\.)(?!\.)[a-z0-9._]{1,30}$/.test(u) && !u.endsWith('.')) { if (!out.includes(u)) out.push(u); } else bad.push(raw);
        });
        return { out, bad };
    };
    async function editCollaborators(link) {
        const row = link.closest('.sp-row');
        const account = row.querySelector('strong') ? row.querySelector('strong').textContent.trim() : '';
        const res = await Swal.fire({
            title: 'Colaboradores de Instagram',
            html: '<div style="text-align:left;font-size:.9rem">' +
                '<p class="text-muted" style="margin:0 0 10px">Cuentas que salen como coautoras de la publicación de <strong>' + esc(account) + '</strong>. Reciben una invitación al publicarse; si no la aceptan, la publicación sale igual.</p>' +
                '<input id="sp-collab-in" class="swal2-input" style="margin:0;width:100%;font-size:.95rem" placeholder="nycinfest, musediary.press" value="' + esc(link.dataset.current || '') + '" autocomplete="off">' +
                '<div id="sp-collab-prev" style="display:flex;flex-wrap:wrap;gap:6px;margin-top:10px;min-height:26px"></div>' +
                '<div class="text-muted" style="font-size:.8rem;margin-top:8px">Hasta ' + COLLAB_MAX + ' cuentas. Con o sin @, separadas por comas o espacios; también vale el enlace del perfil (instagram.com/usuario). Ejemplo: <code>nycinfest, musediary.press</code></div>' +
                '</div>',
            showCancelButton: true, showDenyButton: !!link.dataset.current,
            confirmButtonText: 'Guardar', denyButtonText: 'Quitar todos', cancelButtonText: 'Cancelar',
            confirmButtonColor: '#198754', denyButtonColor: '#dc3545', cancelButtonColor: '#6c757d', reverseButtons: true, focusConfirm: false,
            didOpen: () => {
                const inp = document.getElementById('sp-collab-in'), prev = document.getElementById('sp-collab-prev');
                const draw = () => {
                    const { out, bad } = parseCollab(inp.value);
                    prev.innerHTML = out.map((u, k) => '<span class="badge ' + (k < COLLAB_MAX ? 'bg-light text-dark border' : 'bg-warning text-dark') + '" style="font-size:.82rem;font-weight:500"><i class="bi bi-instagram" style="color:#dc2743"></i> @' + esc(u) + '</span>').join('') +
                        bad.map((b) => '<span class="badge bg-danger" style="font-size:.82rem;font-weight:500">' + esc(b) + ' ✗</span>').join('') +
                        (!out.length && !bad.length ? '<span class="text-muted" style="font-size:.82rem">Sin colaboradores.</span>' : '');
                };
                inp.addEventListener('input', draw); draw(); inp.focus(); inp.setSelectionRange(inp.value.length, inp.value.length);
            },
            preConfirm: () => {
                const { out, bad } = parseCollab(document.getElementById('sp-collab-in').value);
                if (bad.length) { Swal.showValidationMessage('No parece un usuario de Instagram: ' + bad.join(', ')); return false; }
                if (out.length > COLLAB_MAX) { Swal.showValidationMessage('Como mucho ' + COLLAB_MAX + ' cuentas.'); return false; }
                return out.join(', ');
            }
        });
        if (res.isDismissed) return;
        const fd = new FormData();
        fd.append('_csrf', csrf);
        fd.append('collaborators', res.isDenied ? '' : res.value);
        try {
            const r = await fetch('/{{ $basePath }}/social-publisher/queue/' + row.dataset.id + '/collaborators', { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf } });
            const d = await r.json();
            await Swal.fire({ icon: d.ok ? 'success' : 'error', title: d.ok ? 'Guardado' : 'No se pudo', text: d.message || '', confirmButtonColor: '#198754', timer: d.ok ? 2200 : undefined });
            if (d.ok) location.reload();
        } catch (err) { Swal.fire({ icon: 'error', title: 'Error de red', text: 'Inténtalo otra vez.' }); }
    }

    /* «Publicar ahora» con modal (2026-12-07): confirmar, mandarla a la cola y seguirla hasta que Meta responda */
    const base = '/{{ $basePath }}/social-publisher/queue/';
    const esc = (s) => String(s || '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const netName = (n) => n === 'facebook' ? 'Facebook' : 'Instagram';
    const netIcon = (n) => n === 'facebook' ? '<i class="bi bi-facebook" style="color:#1877f2"></i>' : '<i class="bi bi-instagram" style="color:#dc2743"></i>';
    const steps = (active, n) => {
        const list = [['queued', 'En la cola: sale en menos de un minuto'], ['publishing', 'Subiendo a ' + netName(n) + '…'], ['done', 'Confirmada por Meta']];
        const idx = list.findIndex(s => s[0] === active);
        return '<ol style="list-style:none;padding:0;margin:14px auto 0;text-align:left;max-width:330px;font-size:.92rem">' + list.map((s, i) =>
            '<li style="display:flex;align-items:center;gap:10px;padding:5px 0;color:' + (i <= idx ? '#212529' : '#adb5bd') + '">' +
            (i < idx ? '<i class="bi bi-check-circle-fill" style="color:#198754"></i>' : i === idx ? '<span class="spinner-border spinner-border-sm text-success" role="status"></span>' : '<i class="bi bi-circle"></i>') +
            '<span>' + s[1] + '</span></li>').join('') + '</ol>';
    };

    async function publishNow(btn) {
        const n = btn.dataset.network, id = btn.closest('.sp-row').dataset.id;
        const ok = await Swal.fire({
            title: 'Publicar ahora',
            html: '<div style="font-size:.95rem">' + netIcon(n) + ' <strong>' + esc(btn.dataset.account) + '</strong></div>' +
                  '<div style="margin:10px 0 4px;font-weight:600">' + esc(btn.dataset.title) + '</div>' +
                  '<div class="text-muted" style="font-size:.85rem">Sale en la cuenta real en menos de un minuto, sin esperar su hora ni el turno de la cuenta.</div>',
            icon: 'question', showCancelButton: true, focusCancel: true,
            confirmButtonText: '<i class="bi bi-send"></i> Publicar ahora', cancelButtonText: btn.dataset.endpoint === 'approve' ? 'Volver' : 'No, esperar a su hora',
            confirmButtonColor: '#198754', cancelButtonColor: '#6c757d', reverseButtons: true
        });
        if (!ok.isConfirmed) return;

        const fd = new FormData();
        fd.append('_csrf', csrf);
        const ep = btn.dataset.endpoint === 'approve' ? 'approve' : 'now';
        if (ep === 'approve') fd.append('mode', 'now');
        let d;
        try {
            const r = await fetch(base + id + '/' + ep, { method: 'POST', credentials: 'same-origin', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf } });
            d = await r.json();
        } catch (err) { d = { ok: false, message: 'Error de red. Inténtalo otra vez.' }; }
        if (!d.ok) { Swal.fire({ icon: 'error', title: 'No se pudo', text: d.message || 'No se pudo completar.' }); return; }

        const started = Date.now();
        let stage = 'queued', stop = false;
        Swal.fire({
            title: 'Publicando en ' + netName(n),
            html: '<div style="font-size:.9rem">' + netIcon(n) + ' ' + esc(btn.dataset.account) + '</div>' + '<div id="sp-steps">' + steps(stage, n) + '</div>' +
                  '<div id="sp-elapsed" class="text-muted" style="font-size:.8rem;margin-top:10px">0 s</div>',
            allowOutsideClick: false, showConfirmButton: true, confirmButtonText: 'Cerrar (sigue en segundo plano)', confirmButtonColor: '#6c757d',
            didOpen: () => {
                const tick = setInterval(() => {
                    const el = document.getElementById('sp-elapsed');
                    if (!el || stop) { clearInterval(tick); return; }
                    el.textContent = Math.round((Date.now() - started) / 1000) + ' s';
                }, 1000);
            },
            willClose: () => { stop = true; }
        }).then(() => { stop = true; if (!finished) location.reload(); });

        let finished = false;
        const baseAttempts = Number(d.attempts || 0);
        const finish = (opts) => { stop = true; finished = true; Swal.fire(Object.assign({ confirmButtonText: 'Vale', confirmButtonColor: '#198754' }, opts)).then(() => location.reload()); };
        while (!stop) {
            await new Promise(res => setTimeout(res, 3000));
            if (stop) break;
            let s;
            try { s = await (await fetch(base + id + '/status', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })).json(); } catch (err) { continue; }
            if (!s || !s.ok) continue;
            if (s.status === 'published') {
                finish({ icon: 'success', title: '¡Publicada!', html: netIcon(n) + ' ' + esc(btn.dataset.account) + (s.permalink ? '<div style="margin-top:12px"><a href="' + esc(s.permalink) + '" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">Ver publicación</a></div>' : '') + (s.last_error ? '<div class="text-muted" style="font-size:.82rem;margin-top:10px">' + esc(s.last_error) + '</div>' : '') });
                break;
            }
            if (s.status === 'failed' || s.status === 'cancelled') {
                finish({ icon: 'error', title: 'No se publicó', text: s.last_error || 'Meta no aceptó la publicación.', confirmButtonColor: '#dc3545' });
                break;
            }
            if (s.status === 'uncertain') {
                finish({ icon: 'warning', title: 'Meta no lo confirmó', text: 'Puede que haya salido. Míralo en la cuenta y márcalo en «Con problemas».' + (s.last_error ? ' (' + s.last_error + ')' : '') });
                break;
            }
            if (s.status === 'approved' && s.attempts > baseAttempts && s.last_error) {
                finish({ icon: 'warning', title: 'Meta falló, se reintentará', text: s.last_error });
                break;
            }
            const next = s.status === 'publishing' ? 'publishing' : 'queued';
            if (next !== stage) { stage = next; const el = document.getElementById('sp-steps'); if (el) el.innerHTML = steps(stage, n); }
            if (Date.now() - started > 4 * 60 * 1000) {
                finish({ icon: 'info', title: 'Sigue en marcha', text: 'Está tardando más de lo normal. Seguirá sola; mira «Publicadas» o «Con problemas» en un rato.' });
                break;
            }
        }
    }
})();
</script>
@endpush
