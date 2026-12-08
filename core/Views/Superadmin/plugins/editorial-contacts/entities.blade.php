@extends('layouts.app')

@section('title', 'Entidades · Contactos editoriales')

@section('content')
@php
    $kinds = \EditorialContacts\Services\Contacts::ENTITY_KINDS;
    $estatus = \EditorialContacts\Services\Contacts::ENTITY_STATUSES;
@endphp
<div class="app-content">
<div class="container-fluid">
    @include('plugins.editorial-contacts._nav', ['activeTab' => 'entities'])
    @include('partials.alerts-sweetalert2')

    <p class="ec-muted">Escuelas de interpretación, cine, danza o arte, agencias de modelos y festivales: una sola entidad puede proponer varias candidatas al año.</p>

    <form class="d-flex gap-2 mb-3" method="GET">
        <select name="publisher" class="form-select form-select-sm" style="max-width:320px" onchange="this.form.submit()">
            <option value="">Todas las editoras</option>
            @foreach($publishers as $pub => $n)<option value="{{ $pub }}" @selected($publisher === $pub)>{{ $pub }}</option>@endforeach
        </select>
    </form>

    <div class="row g-3">
        <div class="col-xl-9">
            <div class="card border-0 shadow-sm">
                <div class="table-responsive">
                    <table class="table mb-0 ec-table">
                        <thead class="table-light"><tr><th>Entidad</th><th>Tipo</th><th>Dónde</th><th>Personas</th><th>Estado</th><th>Notas</th><th></th></tr></thead>
                        <tbody>
                        @forelse($entities as $e)
                            @php $fid = 'ent-' . $e['id']; @endphp
                            <tr>
                                <td>
                                    <input form="{{ $fid }}" name="name" value="{{ $e['name'] }}" class="form-control form-control-sm" required>
                                    <input form="{{ $fid }}" name="website" value="{{ $e['website'] }}" class="form-control form-control-sm mt-1" placeholder="Web">
                                    <div class="ec-muted">{{ $e['publisher'] }}</div>
                                </td>
                                <td><select form="{{ $fid }}" name="kind" class="form-select form-select-sm">@foreach($kinds as $k => $l)<option value="{{ $k }}" @selected($e['kind'] === $k)>{{ $l }}</option>@endforeach</select></td>
                                <td>
                                    <input form="{{ $fid }}" name="city" value="{{ $e['city'] }}" class="form-control form-control-sm" placeholder="Ciudad">
                                    <input form="{{ $fid }}" name="country" value="{{ $e['country'] }}" class="form-control form-control-sm mt-1" placeholder="País">
                                </td>
                                <td class="text-center">{{ $e['people_count'] }}</td>
                                <td><select form="{{ $fid }}" name="contact_status" class="form-select form-select-sm">@foreach($estatus as $k => [$l])<option value="{{ $k }}" @selected($e['contact_status'] === $k)>{{ $l }}</option>@endforeach</select></td>
                                <td><textarea form="{{ $fid }}" name="notes" class="form-control form-control-sm" rows="2">{{ $e['notes'] }}</textarea></td>
                                <td>
                                    <form id="{{ $fid }}" method="POST" action="/musedock/editorial-contacts/entities/{{ $e['id'] }}/update">
                                        @csrf
                                        <input type="hidden" name="return" value="/musedock/editorial-contacts/entities?publisher={{ rawurlencode($publisher) }}">
                                        <button class="btn btn-sm btn-outline-primary" title="Guardar"><i class="bi bi-check-lg"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-5">Sin entidades todavía.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-xl-3">
            <form class="card border-0 shadow-sm" method="POST" action="/musedock/editorial-contacts/entities">
                @csrf
                <div class="card-header bg-transparent fw-semibold"><i class="bi bi-building-add"></i> Añadir entidad</div>
                <div class="card-body">
                    <div class="mb-2">
                        <select name="publisher" class="form-select form-select-sm" required>
                            <option value="">Editora *</option>
                            @foreach($publishers as $pub => $n)<option value="{{ $pub }}" @selected($publisher === $pub)>{{ $pub }}</option>@endforeach
                        </select>
                    </div>
                    <div class="mb-2"><input name="name" class="form-control form-control-sm" placeholder="Nombre *" required></div>
                    <div class="mb-2"><select name="kind" class="form-select form-select-sm">@foreach($kinds as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></div>
                    <div class="row g-2 mb-2">
                        <div class="col"><input name="city" class="form-control form-control-sm" placeholder="Ciudad"></div>
                        <div class="col"><input name="country" class="form-control form-control-sm" placeholder="País"></div>
                    </div>
                    <div class="mb-2"><input name="website" class="form-control form-control-sm" placeholder="Web"></div>
                    <div class="mb-2"><textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Persona de contacto, cursos, notas…"></textarea></div>
                    <button class="btn btn-sm btn-primary w-100">Guardar</button>
                </div>
            </form>
        </div>
    </div>
</div>
</div>
@endsection
