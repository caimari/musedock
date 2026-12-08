@extends('layouts.app')

@section('title', 'Contactos editoriales')

@section('content')
@php
    $C = \EditorialContacts\Services\Contacts::class;
    $statuses = $C::STATUSES;
    $sources = $C::SOURCES;
    $all = $choice === '*';
    // Los enlaces conservan la empresa elegida («*» = todas)
    $qs = function (array $over) use ($filters, $choice) {
        $p = array_merge($filters, ['publisher' => $choice], $over);
        return '/musedock/editorial-contacts?' . http_build_query(array_filter($p, fn($v) => $v !== '' && $v !== 0 && $v !== null));
    };
    $total = array_sum($counts);
    $byPublisher = [];
    foreach ($tenants as $t) { $byPublisher[$t['publisher']][] = $t; }
    $visiblePublishers = $all ? $byPublisher : array_intersect_key($byPublisher, [$choice => 1]);

    // Una fila por persona. En «Todas», la misma persona de varias editoras (cada una guarda su ficha) se junta
    // por su Instagram o, si no tiene, por su nombre.
    $people = [];
    foreach ($rows as $r) {
        $key = $all ? $C::identityKey($r) : 'p' . (int) $r['person_id'];
        if (!isset($people[$key])) {
            $people[$key] = ['p' => $r, 'ids' => [], 'pubs' => [], 'c' => [], 'tags' => [], 'email' => false, 'phone' => false];
        }
        $g = &$people[$key];
        $g['ids'][$r['publisher']] = (int) $r['person_id'];
        $g['pubs'][$r['publisher']] = true;
        $g['email'] = $g['email'] || !empty($r['has_email']);
        $g['phone'] = $g['phone'] || !empty($r['has_phone']);
        foreach ($rowTags[(int) $r['person_id']] ?? [] as $tg) { $g['tags'][mb_strtolower($tg['name'])] = $tg; }
        if ($r['candidacy_id']) { $g['c'][(int) $r['candidacy_id']] = $r; }
        unset($g);
    }
    $badge = function (string $status) use ($statuses) {
        [$sl, $sc] = $statuses[$status] ?? ['Contacto', 'secondary'];
        return '<span class="badge bg-' . e($sc) . (in_array($sc, ['light', 'warning']) ? ' text-dark' : '') . '">' . e($sl) . '</span>';
    };
    $initials = function (string $name): string {
        $parts = preg_split('/\s+/', trim($name)) ?: [];
        $i = mb_substr($parts[0] ?? '', 0, 1) . mb_substr(count($parts) > 1 ? end($parts) : '', 0, 1);
        return mb_strtoupper($i ?: '?');
    };
    $pubShort = fn(string $pub) => trim(preg_replace('/\s+(S\.?L\.?|LLC|S\.?A\.?|Inc\.?)$/i', '', $pub));
@endphp
<style>
/* Un solo tamaño de letra en selector y contadores; sin bordes de color */
.ec-picker{display:flex;align-items:center;gap:.6rem;position:relative;font-size:.875rem}
.ec-picker-label{color:var(--bs-secondary-color,#6c757d)}
.ec-picker-btn{display:inline-flex;align-items:center;gap:.6rem;padding:.45rem .8rem;border:1px solid var(--bs-border-color,#dee2e6);border-radius:8px;background:var(--bs-body-bg,#fff);font-size:.875rem;font-weight:500;color:inherit;min-width:18rem;max-width:100%}
.ec-picker-btn .ec-picker-name{flex:1;text-align:left;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.ec-picker-btn:hover,.ec-picker-btn[aria-expanded="true"]{background:var(--bs-tertiary-bg,#f8f9fa)}
.ec-picker-pop{position:absolute;top:calc(100% + .35rem);left:4.2rem;z-index:1050;width:min(30rem,90vw);background:var(--bs-body-bg,#fff);border:1px solid var(--bs-border-color,#dee2e6);border-radius:10px;box-shadow:0 12px 32px rgba(15,23,42,.14);padding:.5rem}
.ec-picker-list{list-style:none;margin:.4rem 0 0;padding:0;max-height:20rem;overflow:auto}
.ec-picker-list a{display:flex;align-items:center;gap:.6rem;padding:.45rem .6rem;border-radius:6px;color:inherit;text-decoration:none;font-size:.875rem}
.ec-picker-list a:hover,.ec-picker-list a.is-focus{background:var(--bs-tertiary-bg,#f1f3f5)}
.ec-picker-list [aria-selected="true"] a{font-weight:600;background:var(--bs-secondary-bg,#e9ecef)}
.ec-picker-opt{flex:1;min-width:0}
.ec-picker-opt small{font-size:.8rem}
.ec-n{display:inline-block;min-width:1.6rem;text-align:center;font-size:.8rem;font-weight:600;padding:.05rem .45rem;border-radius:999px;background:var(--bs-secondary-bg,#e9ecef);color:var(--bs-body-color,#212529)}
.ec-stat,.ec-stat strong{font-size:.875rem !important}
.ec-stat .badge{font-size:.8rem;font-weight:600;min-width:1.6rem}
.ec-stat.is-active{border-color:var(--bs-border-color,#dee2e6) !important;box-shadow:none !important;background:var(--bs-secondary-bg,#e9ecef);font-weight:600}
.ec-person{display:flex;gap:.75rem;align-items:flex-start}
.ec-avatar{width:40px;height:40px;border-radius:50%;flex:none;display:flex;align-items:center;justify-content:center;font-weight:600;font-size:.85rem;
  background:color-mix(in srgb,var(--tc) 16%,#fff);color:color-mix(in srgb,var(--tc) 80%,#000)}
.ec-person .ec-name{font-weight:600;text-decoration:none}
.ec-ig{color:var(--bs-secondary-color,#6c757d);text-decoration:none;font-size:.85rem}
.ec-ig:hover{text-decoration:underline}
.ec-pub{display:inline-block;font-size:.7rem;padding:.05rem .45rem;border-radius:6px;background:var(--bs-secondary-bg,#e9ecef);color:var(--bs-secondary-color,#495057);margin:.15rem .2rem 0 0;text-decoration:none}
.ec-media>summary{cursor:pointer;list-style:none;display:flex;align-items:center;gap:.4rem;flex-wrap:wrap}
.ec-media>summary::-webkit-details-marker{display:none}
.ec-media>summary .bi-chevron-down{transition:transform .15s}
.ec-media[open]>summary .bi-chevron-down{transform:rotate(180deg)}
.ec-media-list{margin:.5rem 0 0;padding:0;list-style:none;border-top:1px solid var(--bs-border-color,#dee2e6)}
.ec-media-list li{display:flex;align-items:center;gap:.6rem;padding:.4rem 0;border-bottom:1px solid var(--bs-border-color-translucent,#eee)}
.ec-media-list .ec-mname{flex:1;min-width:0}
.ec-media-list select{width:auto;min-width:8.5rem}
.ec-table thead th{font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:var(--bs-secondary-color,#6c757d);font-weight:600}
.ec-table tbody td{padding-top:.85rem;padding-bottom:.85rem}
#ec-add-dialog{border:0;border-radius:12px;padding:0;width:min(580px,94vw);box-shadow:0 20px 60px rgba(0,0,0,.25)}
#ec-add-dialog::backdrop{background:rgba(15,23,42,.45)}
#ec-add-dialog .ec-modal-head{display:flex;justify-content:space-between;align-items:center;padding:1rem 1.25rem;border-bottom:1px solid var(--bs-border-color,#dee2e6)}
#ec-add-dialog .ec-modal-body{padding:1rem 1.25rem}
</style>
<div class="app-content">
<div class="container-fluid">
    @include('plugins.editorial-contacts._nav', ['activeTab' => 'people'])
    @include('partials.alerts-sweetalert2')

    {{-- Empresa editora (cada una tiene su propia agenda): selector con buscador --}}
    @php
        $pubList = [];
        foreach ($publishers as $pub => $nMedia) { $pubList[] = ['v' => $pub, 'name' => $pub, 'n' => (int) ($peopleCount[$pub] ?? 0), 'media' => $nMedia]; }
        usort($pubList, fn($a, $b) => $b['n'] <=> $a['n'] ?: strcmp($a['name'], $b['name']));   // primero las que tienen gente
        array_unshift($pubList, ['v' => '*', 'name' => 'Todas las empresas', 'n' => array_sum($peopleCount), 'media' => null]);
        $current = $all ? 'Todas las empresas' : $choice;
        $currentN = $all ? array_sum($peopleCount) : (int) ($peopleCount[$choice] ?? 0);
    @endphp
    <div class="ec-picker mb-3" id="ec-picker">
        <span class="ec-picker-label">Empresa</span>
        <button type="button" class="ec-picker-btn" aria-haspopup="listbox" aria-expanded="false">
            <span class="ec-picker-name">{{ $current }}</span><span class="ec-n">{{ $currentN }}</span><i class="bi bi-chevron-down"></i>
        </button>
        <div class="ec-picker-pop" hidden>
            <input type="search" class="form-control form-control-sm" placeholder="Buscar empresa…" aria-label="Buscar empresa" autocomplete="off">
            <ul class="ec-picker-list" role="listbox">
                @foreach($pubList as $o)
                    <li role="option" aria-selected="{{ ($o['v'] === '*' ? $all : $choice === $o['v']) ? 'true' : 'false' }}">
                        <a href="/musedock/editorial-contacts?publisher={{ rawurlencode($o['v']) }}" data-q="{{ mb_strtolower($o['name']) }}">
                            <span class="ec-picker-opt">{{ $o['name'] }}@if($o['media'] !== null)<small class="ec-muted"> · {{ $o['media'] }} {{ $o['media'] === 1 ? 'medio' : 'medios' }}</small>@endif</span>
                            <span class="ec-n">{{ $o['n'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>

    {{-- Estados --}}
    <div class="d-flex flex-wrap gap-2 mb-3">
        <a class="ec-stat {{ $filters['status'] === '' && !$filters['only_contact'] ? 'is-active' : '' }}" href="{{ $qs(['status' => '', 'only_contact' => 0]) }}"><strong>{{ $total }}</strong> candidaturas</a>
        <a class="ec-stat {{ $filters['only_contact'] ? 'is-active' : '' }}" href="{{ $qs(['status' => '', 'only_contact' => 1]) }}"><span class="badge rounded-pill bg-secondary">{{ $onlyContactCount }}</span> Solo contacto</a>
        @foreach($statuses as $key => [$label, $color])
            <a class="ec-stat {{ $filters['status'] === $key ? 'is-active' : '' }}" href="{{ $qs(['status' => $key, 'only_contact' => 0]) }}">
                <span class="badge rounded-pill bg-{{ $color }} {{ in_array($color, ['light','warning']) ? 'text-dark' : '' }}">{{ $counts[$key] ?? 0 }}</span> {{ $label }}
            </a>
        @endforeach
    </div>

    {{-- Filtros (dentro de la empresa elegida) --}}
    <form class="card border-0 shadow-sm mb-3" method="GET" action="/musedock/editorial-contacts">
        <input type="hidden" name="publisher" value="{{ $choice }}">
        @if($filters['status'])<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
        @if($filters['only_contact'])<input type="hidden" name="only_contact" value="1">@endif
        <div class="card-body row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small mb-1">Buscar</label>
                <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="Nombre, Instagram, disciplina, ciudad o correo exacto">
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1">Medio</label>
                <select name="tenant" class="form-select form-select-sm">
                    <option value="">Todos los medios</option>
                    @foreach($visiblePublishers as $pub => $list)
                        @if($all)<optgroup label="{{ $pub }}">@endif
                        @foreach($list as $t)
                            <option value="{{ $t['id'] }}" @selected($filters['tenant'] === (int) $t['id'])>{{ $t['name'] }}</option>
                        @endforeach
                        @if($all)</optgroup>@endif
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Etiqueta</label>
                <select name="tag" class="form-select form-select-sm">
                    <option value="">Todas</option>
                    @foreach($tags as $tg)
                        <option value="{{ $tg['id'] }}" @selected($filters['tag'] === (int) $tg['id'])>{{ $tg['name'] }}{{ $all ? ' · ' . $pubShort($tg['publisher']) : '' }} ({{ $tg['people_count'] }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1">Origen</label>
                <select name="source" class="form-select form-select-sm">
                    <option value="">Todos</option>
                    @foreach($sources as $k => $label)
                        <option value="{{ $k }}" @selected($filters['source'] === $k)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button class="btn btn-sm btn-primary flex-fill" title="Filtrar"><i class="bi bi-funnel"></i></button>
                @if($filters['q'] || $filters['tenant'] || $filters['tag'] || $filters['source'])
                    <a class="btn btn-sm btn-outline-secondary" href="{{ $qs(['q' => '', 'tenant' => 0, 'tag' => 0, 'source' => '']) }}" title="Quitar filtros"><i class="bi bi-x-lg"></i></a>
                @endif
            </div>
        </div>
    </form>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent d-flex justify-content-between align-items-center py-3">
            <span><strong>{{ count($people) }}</strong> {{ count($people) === 1 ? 'persona' : 'personas' }}{{ $all ? ' en todas las editoras' : ' · ' . $choice }}</span>
            <button type="button" class="btn btn-sm btn-primary" onclick="document.getElementById('ec-add-dialog').showModal()"><i class="bi bi-person-plus"></i> Añadir persona</button>
        </div>
        <div class="table-responsive">
            <table class="table table-hover mb-0 ec-table">
                <thead class="table-light">
                    <tr><th style="min-width:17rem">Persona</th><th>Disciplina</th><th>Dónde</th><th style="min-width:22rem">Medios y estado</th><th>Origen</th></tr>
                </thead>
                <tbody>
                @forelse($people as $g)
                    @php
                        $p = $g['p'];
                        $cands = array_values($g['c']);
                        $firstId = reset($g['ids']);
                        $igUser = ltrim((string) $p['instagram'], '@');
                    @endphp
                    <tr>
                        <td>
                            <div class="ec-person">
                                <span class="ec-avatar" style="--tc:{{ $C::tagColor($p['full_name']) }}" aria-hidden="true">{{ $initials($p['full_name']) }}</span>
                                <div class="min-w-0">
                                    <a href="/musedock/editorial-contacts/people/{{ $firstId }}" class="ec-name">{{ $p['full_name'] }}</a>
                                    @if($g['email'])<i class="bi bi-envelope-check text-success small ms-1" title="Tenemos su correo"></i>@endif
                                    @if($g['phone'])<i class="bi bi-telephone text-success small" title="Tenemos su teléfono"></i>@endif
                                    @if($igUser !== '')<div><a class="ec-ig" href="https://www.instagram.com/{{ rawurlencode($igUser) }}/" target="_blank" rel="noopener"><i class="bi bi-instagram"></i> {{ '@' . $igUser }}</a></div>@endif
                                    @if($g['tags'])<div>@foreach($g['tags'] as $tg)<a class="ec-tag" style="--tc:{{ $C::tagColor($tg['name']) }}" href="{{ $qs(['tag' => $tg['id']]) }}">{{ $tg['name'] }}</a>@endforeach</div>@endif
                                    @if($all)
                                        <div>@foreach($g['ids'] as $pub => $pid)<a class="ec-pub" href="/musedock/editorial-contacts/people/{{ $pid }}" title="Ficha en {{ $pub }}">{{ $pubShort($pub) }}</a>@endforeach</div>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td>{{ $p['field'] ?: '—' }}</td>
                        <td>{{ trim(($p['city'] ? $p['city'] . ', ' : '') . ($p['country'] ?? ''), ', ') ?: '—' }}</td>
                        <td>
                            @if(!$cands)
                                <span class="ec-muted">Solo contacto</span>
                            @else
                                <details class="ec-media">
                                    <summary>
                                        @if(count($cands) === 1)
                                            <span>{{ $cands[0]['tenant_name'] }}</span>
                                        @else
                                            <span class="fw-semibold">{{ count($cands) }} medios</span>
                                        @endif
                                        @foreach(array_unique(array_column($cands, 'status')) as $st){!! $badge($st) !!}@endforeach
                                        <i class="bi bi-chevron-down ec-muted"></i>
                                    </summary>
                                    <ul class="ec-media-list">
                                        @foreach($cands as $c)
                                            <li>
                                                <span class="ec-mname">{{ $c['tenant_name'] }}<span class="ec-muted"> · {{ $c['format'] === 'profile' ? 'Perfil' : 'Entrevista' }}{{ $all ? ' · ' . $pubShort($c['publisher']) : '' }}</span></span>
                                                <form method="POST" action="/musedock/editorial-contacts/candidacies/{{ $c['candidacy_id'] }}/status" class="m-0">
                                                    @csrf
                                                    <input type="hidden" name="return" value="{{ $_SERVER['REQUEST_URI'] ?? '/musedock/editorial-contacts' }}">
                                                    <select name="status" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Estado en {{ $c['tenant_name'] }}">
                                                        @foreach($statuses as $k => [$label])
                                                            <option value="{{ $k }}" @selected($c['status'] === $k)>{{ $label }}</option>
                                                        @endforeach
                                                    </select>
                                                </form>
                                            </li>
                                        @endforeach
                                    </ul>
                                </details>
                            @endif
                        </td>
                        <td class="ec-muted">{{ $sources[$p['source']] ?? $p['source'] }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-5">
                        No hay nadie con estos filtros. Guarda candidatos desde la ficha de un chivato («Guardar como candidato») o pulsa «Añadir persona».
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Alta manual (ventana) --}}
    <dialog id="ec-add-dialog" aria-labelledby="ec-add-title">
        <div class="ec-modal-head">
            <strong id="ec-add-title"><i class="bi bi-person-plus"></i> Añadir persona{{ $all ? '' : ' · ' . $choice }}</strong>
            <button type="button" class="btn-close" aria-label="Cerrar" onclick="this.closest('dialog').close()"></button>
        </div>
        <form class="ec-modal-body" method="POST" action="/musedock/editorial-contacts/people">
            @csrf
            <div class="mb-2"><input name="full_name" class="form-control" placeholder="Nombre y apellidos *" required maxlength="255"></div>
            <div class="mb-2">
                <select name="tenant_id" class="form-select" required>
                    <option value="">Medio o empresa *</option>
                    @foreach($visiblePublishers as $pub => $list)
                        <optgroup label="{{ $pub }}">
                            <option value="pub:{{ $pub }}">Solo contacto · {{ $pub }}</option>
                            @foreach($list as $t)<option value="{{ $t['id'] }}" @selected($filters['tenant'] === (int) $t['id'])>{{ $t['name'] }}</option>@endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="mb-2"><input name="field" class="form-control" placeholder="Disciplina (actriz, fotógrafo, bailarina…)"></div>
            <div class="row g-2 mb-2">
                <div class="col"><input name="city" class="form-control" placeholder="Ciudad"></div>
                <div class="col"><input name="country" class="form-control" placeholder="País"></div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col"><input name="instagram" class="form-control" placeholder="@instagram o enlace"></div>
                <div class="col"><input name="website" class="form-control" placeholder="Web o portfolio"></div>
            </div>
            <div class="row g-2 mb-2">
                <div class="col"><input name="email" type="email" class="form-control" placeholder="Correo (si nos lo ha dado)" autocomplete="off"></div>
                <div class="col"><input name="phone" class="form-control" placeholder="Teléfono" autocomplete="off"></div>
            </div>
            <div class="mb-2"><input name="contact_origin" class="form-control" placeholder="Cómo nos llegó el contacto (DM de Instagram, correo…)" maxlength="255"></div>
            <div class="row g-2 mb-2">
                <div class="col">
                    <label class="form-label small mb-1">Origen</label>
                    <select name="source" class="form-select">
                        @foreach($sources as $k => $label)<option value="{{ $k }}" @selected($k === 'instagram')>{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="col">
                    <label class="form-label small mb-1">Formato</label>
                    <select name="format" class="form-select">
                        <option value="interview">Entrevista</option>
                        <option value="profile">Perfil</option>
                    </select>
                </div>
            </div>
            @if(!empty($entities))
            <div class="mb-2">
                <select name="entity_id" class="form-select">
                    <option value="">Sin entidad</option>
                    @foreach($entities as $e)<option value="{{ $e['id'] }}">{{ $e['name'] }}</option>@endforeach
                </select>
            </div>
            @endif
            <div class="mb-2">
                <input name="tags" class="form-control" placeholder="Etiquetas, separadas por comas" list="ec-tag-list" autocomplete="off">
                <datalist id="ec-tag-list">@foreach($tags as $tg)<option value="{{ $tg['name'] }}">@endforeach</datalist>
            </div>
            <div class="mb-3"><textarea name="notes" class="form-control" rows="2" placeholder="Por qué interesa (obra, premio, proyecto…)"></textarea></div>
            <div class="d-flex gap-2 justify-content-end">
                <button type="button" class="btn btn-outline-secondary" onclick="this.closest('dialog').close()">Cancelar</button>
                <button class="btn btn-primary">Guardar</button>
            </div>
            <p class="ec-muted mt-3 mb-0">Correo y teléfono se guardan cifrados y solo sirven para hablar de su entrevista; para premios o promociones hace falta su permiso aparte.</p>
        </form>
    </dialog>
</div>
</div>
<script>
// Cerrar la ventana al pulsar fuera de ella
document.getElementById('ec-add-dialog')?.addEventListener('click', function (e) { if (e.target === this) this.close(); });

// Selector de empresa con buscador: escribir filtra, flechas mueven, Intro abre la marcada, Esc cierra
(function () {
    const root = document.getElementById('ec-picker');
    if (!root) return;
    const btn = root.querySelector('.ec-picker-btn'), pop = root.querySelector('.ec-picker-pop');
    const input = pop.querySelector('input'), links = Array.from(pop.querySelectorAll('a'));
    let focus = -1;
    const visible = () => links.filter(a => !a.parentElement.hidden);
    const mark = (i) => { const v = visible(); links.forEach(a => a.classList.remove('is-focus')); focus = Math.max(0, Math.min(i, v.length - 1)); if (v[focus]) { v[focus].classList.add('is-focus'); v[focus].scrollIntoView({block: 'nearest'}); } };
    const open = () => { pop.hidden = false; btn.setAttribute('aria-expanded', 'true'); input.value = ''; filter(); input.focus(); };
    const close = () => { pop.hidden = true; btn.setAttribute('aria-expanded', 'false'); };
    const filter = () => {
        const q = input.value.trim().toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
        links.forEach(a => { a.parentElement.hidden = q !== '' && !a.dataset.q.normalize('NFD').replace(/[̀-ͯ]/g, '').includes(q); });
        mark(0);
    };
    btn.addEventListener('click', () => pop.hidden ? open() : close());
    input.addEventListener('input', filter);
    input.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown') { e.preventDefault(); mark(focus + 1); }
        else if (e.key === 'ArrowUp') { e.preventDefault(); mark(focus - 1); }
        else if (e.key === 'Enter') { e.preventDefault(); const v = visible()[focus]; if (v) location.href = v.href; }
        else if (e.key === 'Escape') { close(); btn.focus(); }
    });
    document.addEventListener('click', (e) => { if (!root.contains(e.target)) close(); });
})();
</script>
@endsection
