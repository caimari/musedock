@extends('layouts.app')

@section('title', $person['full_name'] . ' · Contactos editoriales')

@section('content')
@php
    $statuses = \EditorialContacts\Services\Contacts::STATUSES;
    $sources = \EditorialContacts\Services\Contacts::SOURCES;
    $usedTenants = array_map('intval', array_column($candidacies, 'tenant_id'));
@endphp
<div class="app-content">
<div class="container-fluid">
    @include('plugins.editorial-contacts._nav', ['activeTab' => 'people'])
    @include('partials.alerts-sweetalert2')

    <div class="d-flex align-items-center gap-2 mb-3">
        <a href="/musedock/editorial-contacts" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i></a>
        <h3 class="mb-0">{{ $person['full_name'] }}</h3>
        <span class="ec-muted">· {{ $person['publisher'] }}</span>
    </div>

    @if(count($candidacies) > 1)
        <div class="alert alert-warning py-2">
            <i class="bi bi-exclamation-triangle"></i>
            Tiene candidatura en {{ count($candidacies) }} medios. Regla de la red: <strong>una persona, una entrevista principal en un solo medio</strong>; en los demás, como mucho una mención o un derivado distinto.
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-7">
            {{-- Candidaturas --}}
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-transparent fw-semibold"><i class="bi bi-diagram-2"></i> Candidaturas @if(!$candidacies)<span class="ec-muted fw-normal">· solo contacto, sin candidatura en ningún medio</span>@endif</div>
                <div class="card-body">
                    @foreach($candidacies as $c)
                        @php [$sl, $sc] = $statuses[$c['status']] ?? [$c['status'], 'secondary']; @endphp
                        <div class="border rounded p-2 mb-2">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <strong>{{ $c['tenant_name'] }}</strong>
                                    <span class="ec-muted">{{ $c['format'] === 'profile' ? 'Perfil' : 'Entrevista' }}</span>
                                    <span class="badge bg-{{ $sc }} {{ in_array($sc, ['light','warning']) ? 'text-dark' : '' }}">{{ $sl }}</span>
                                    @if($c['post_id'])
                                        <a class="ms-1 small" href="/musedock/blog/posts/{{ $c['post_id'] }}/edit">artículo #{{ $c['post_id'] }}</a>
                                    @endif
                                </div>
                                <span class="ec-muted">desde {{ date('d/m/Y', strtotime($c['created_at'])) }}</span>
                            </div>
                            <form method="POST" action="/musedock/editorial-contacts/candidacies/{{ $c['id'] }}/status" class="row g-2 mt-1">
                                @csrf
                                <div class="col-sm-4">
                                    <select name="status" class="form-select form-select-sm">
                                        @foreach($statuses as $k => [$label])<option value="{{ $k }}" @selected($c['status'] === $k)>{{ $label }}</option>@endforeach
                                    </select>
                                </div>
                                <div class="col-sm-5"><input name="note" class="form-control form-control-sm" placeholder="Nota (p. ej. «escrito por Instagram»)"></div>
                                <div class="col-sm-2"><input name="post_id" type="number" min="1" class="form-control form-control-sm" placeholder="Post ID" value="{{ $c['post_id'] }}"></div>
                                <div class="col-sm-1 d-grid"><button class="btn btn-sm btn-primary" title="Guardar"><i class="bi bi-check-lg"></i></button></div>
                            </form>
                        </div>
                    @endforeach

                    @php $free = array_filter($ownTenants, fn($t) => !in_array((int) $t['id'], $usedTenants, true)); @endphp
                    @if($free)
                    <form method="POST" action="/musedock/editorial-contacts/people/{{ $person['id'] }}/candidacy" class="row g-2 mt-2">
                        @csrf
                        <div class="col-sm-6">
                            <select name="tenant_id" class="form-select form-select-sm" required>
                                <option value="">Añadir candidatura en otro medio…</option>
                                @foreach($free as $t)<option value="{{ $t['id'] }}">{{ $t['name'] }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <select name="format" class="form-select form-select-sm">
                                <option value="interview">Entrevista</option>
                                <option value="profile">Perfil</option>
                            </select>
                        </div>
                        <div class="col-sm-2 d-grid"><button class="btn btn-sm btn-outline-primary">Añadir</button></div>
                    </form>
                    @endif
                </div>
            </div>

            {{-- Historial --}}
            <div class="card border-0 shadow-sm">
                <div class="card-header bg-transparent fw-semibold"><i class="bi bi-clock-history"></i> Historial</div>
                <ul class="list-group list-group-flush">
                    @forelse($events as $e)
                        <li class="list-group-item small">
                            <span class="ec-muted">{{ date('d/m/Y H:i', strtotime($e['created_at'])) }}</span> ·
                            <strong>{{ $e['tenant_name'] }}</strong>:
                            @if($e['from_status']){{ $statuses[$e['from_status']][0] ?? $e['from_status'] }} → @endif{{ $statuses[$e['to_status']][0] ?? $e['to_status'] }}
                            @if($e['note'])<span class="ec-muted">— {{ $e['note'] }}</span>@endif
                        </li>
                    @empty
                        <li class="list-group-item ec-muted">Sin movimientos.</li>
                    @endforelse
                </ul>
            </div>
        </div>

        {{-- Ficha --}}
        <div class="col-lg-5">
            <form class="card border-0 shadow-sm mb-3" method="POST" action="/musedock/editorial-contacts/people/{{ $person['id'] }}/update">
                @csrf
                <div class="card-header bg-transparent fw-semibold"><i class="bi bi-person-vcard"></i> Ficha</div>
                <div class="card-body">
                    <div class="mb-2"><label class="form-label small mb-1">Nombre</label><input name="full_name" class="form-control form-control-sm" value="{{ $person['full_name'] }}" required maxlength="255"></div>
                    <div class="mb-2">
                        <label class="form-label small mb-1">Etiquetas <span class="ec-muted">(de {{ $person['publisher'] }}, separadas por comas)</span></label>
                        <input name="tags" class="form-control form-control-sm" value="{{ implode(', ', array_column($personTags, 'name')) }}" list="ec-tag-list" autocomplete="off" placeholder="p. ej. Screen Art Films, Prensa, Compositores">
                        <datalist id="ec-tag-list">@foreach($allTags as $tg)<option value="{{ $tg['name'] }}">@endforeach</datalist>
                        @if($personTags)<div class="mt-1">@foreach($personTags as $tg)<a class="ec-tag" style="--tc:{{ \EditorialContacts\Services\Contacts::tagColor($tg['name']) }}" href="/musedock/editorial-contacts?publisher={{ rawurlencode($person['publisher']) }}&tag={{ $tg['id'] }}">{{ $tg['name'] }}</a>@endforeach</div>@endif
                    </div>
                    <div class="mb-2"><label class="form-label small mb-1">Disciplina</label><input name="field" class="form-control form-control-sm" value="{{ $person['field'] }}"></div>
                    <div class="row g-2 mb-2">
                        <div class="col"><label class="form-label small mb-1">Ciudad</label><input name="city" class="form-control form-control-sm" value="{{ $person['city'] }}"></div>
                        <div class="col"><label class="form-label small mb-1">País</label><input name="country" class="form-control form-control-sm" value="{{ $person['country'] }}"></div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small mb-1">Instagram</label>
                        <div class="input-group input-group-sm">
                            <input name="instagram" class="form-control" value="{{ $person['instagram'] }}">
                            @if($person['instagram'])<a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="https://www.instagram.com/{{ $person['instagram'] }}/"><i class="bi bi-box-arrow-up-right"></i></a>@endif
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small mb-1">Web / portfolio</label>
                        <div class="input-group input-group-sm">
                            <input name="website" class="form-control" value="{{ $person['website'] }}">
                            @if($person['website'])<a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="{{ $person['website'] }}"><i class="bi bi-box-arrow-up-right"></i></a>@endif
                        </div>
                    </div>
                    <div class="row g-2 mb-2">
                        <div class="col">
                            <label class="form-label small mb-1">Origen</label>
                            <select name="source" class="form-select form-select-sm">
                                @foreach($sources as $k => $label)<option value="{{ $k }}" @selected($person['source'] === $k)>{{ $label }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col">
                            <label class="form-label small mb-1">Entidad</label>
                            <select name="entity_id" class="form-select form-select-sm">
                                <option value="">—</option>
                                @foreach($entities as $e)<option value="{{ $e['id'] }}" @selected((int) $person['entity_id'] === (int) $e['id'])>{{ $e['name'] }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <div class="mb-2"><label class="form-label small mb-1">Notas internas</label><textarea name="notes" class="form-control form-control-sm" rows="5">{{ $person['notes'] }}</textarea></div>
                    @if($newsItem)
                        <p class="small mb-2"><i class="bi bi-newspaper"></i> Chivato de origen:
                            <a href="/musedock/news-aggregator/items/{{ $newsItem['id'] }}?tenant={{ $newsItem['tenant_id'] }}">{{ $newsItem['original_title'] }}</a>
                        </p>
                    @endif
                    <button class="btn btn-sm btn-primary">Guardar ficha</button>
                </div>
            </form>

            <form class="card border-0 shadow-sm mb-3" method="POST" action="/musedock/editorial-contacts/people/{{ $person['id'] }}/contact">
                @csrf
                <div class="card-header bg-transparent fw-semibold"><i class="bi bi-shield-lock"></i> Contacto <span class="ec-muted fw-normal">· cifrado</span></div>
                <div class="card-body">
                    <div class="mb-2">
                        <label class="form-label small mb-1">Correo</label>
                        <div class="input-group input-group-sm">
                            <input name="email" type="email" class="form-control" value="{{ $contact['email'] }}" autocomplete="off">
                            @if($contact['email'])<a class="btn btn-outline-secondary" href="mailto:{{ $contact['email'] }}" title="Escribir"><i class="bi bi-envelope"></i></a>@endif
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small mb-1">Teléfono / WhatsApp</label>
                        <div class="input-group input-group-sm">
                            <input name="phone" class="form-control" value="{{ $contact['phone'] }}" autocomplete="off" placeholder="+1 513 884 4996">
                            @if($contact['phone'])<a class="btn btn-outline-secondary" target="_blank" rel="noopener" href="https://wa.me/{{ preg_replace('/\D/', '', $contact['phone']) }}" title="WhatsApp"><i class="bi bi-whatsapp"></i></a>@endif
                        </div>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small mb-1">Cómo nos llegó</label>
                        <input name="contact_origin" class="form-control form-control-sm" value="{{ $person['contact_origin'] }}" maxlength="255" placeholder="p. ej. Nos lo dio por DM de Instagram al aceptar la entrevista">
                    </div>
                    @if(!empty($person['contact_given_at']))<p class="ec-muted small mb-2">Guardado el {{ date('d/m/Y', strtotime($person['contact_given_at'])) }}.</p>@endif
                    <p class="small ec-muted mb-2">Solo para hablar de su entrevista o perfil. Para premios, promociones u otros medios de la red hace falta su permiso aparte (fase 2). Nunca se publica.</p>
                    <button class="btn btn-sm btn-outline-primary">Guardar contacto</button>
                </div>
            </form>

            <form method="POST" action="/musedock/editorial-contacts/people/{{ $person['id'] }}/delete" onsubmit="return confirm('¿Borrar a esta persona y todas sus candidaturas?');">
                @csrf
                <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i> Borrar de la agenda</button>
            </form>
        </div>
    </div>
</div>
</div>
@endsection
