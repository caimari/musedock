@extends('layouts.app')

@section('title', 'Etiquetas · Contactos editoriales')

@section('content')
@php
    $C = \EditorialContacts\Services\Contacts::class;
    $grouped = [];
    foreach ($tags as $tg) { $grouped[$tg['publisher']][] = $tg; }
@endphp
<div class="app-content">
<div class="container-fluid">
    @include('plugins.editorial-contacts._nav', ['activeTab' => 'tags'])
    @include('partials.alerts-sweetalert2')

    <form class="d-flex gap-2 align-items-center mb-3" method="GET" action="/musedock/editorial-contacts/tags">
        <select name="publisher" class="form-select form-select-sm" style="max-width:340px" onchange="this.form.submit()">
            <option value="">Todas las empresas</option>
            @foreach($publishers as $pub => $n)<option value="{{ $pub }}" @selected($publisher === $pub)>{{ $pub }}</option>@endforeach
        </select>
        <span class="ec-muted">Cada empresa tiene sus propias etiquetas. Se crean solas al escribirlas en la ficha de una persona o en el alta.</span>
    </form>

    @forelse($grouped as $pub => $list)
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-transparent fw-semibold"><i class="bi bi-building"></i> {{ $pub }}</div>
            <ul class="list-group list-group-flush">
                @foreach($list as $tg)
                    <li class="list-group-item d-flex flex-wrap align-items-center gap-2">
                        <a class="ec-tag" style="--tc:{{ $C::tagColor($tg['name']) }}" href="/musedock/editorial-contacts?publisher={{ rawurlencode($pub) }}&tag={{ $tg['id'] }}">{{ $tg['name'] }}</a>
                        <span class="ec-muted">{{ $tg['people_count'] }} {{ (int) $tg['people_count'] === 1 ? 'persona' : 'personas' }}</span>
                        <form method="POST" action="/musedock/editorial-contacts/tags/{{ $tg['id'] }}/update" class="ms-auto d-flex gap-1">
                            @csrf
                            <input type="hidden" name="return" value="{{ $_SERVER['REQUEST_URI'] ?? '/musedock/editorial-contacts/tags' }}">
                            <input name="name" class="form-control form-control-sm" value="{{ $tg['name'] }}" maxlength="80" aria-label="Nombre">
                            <button class="btn btn-sm btn-outline-primary" title="Renombrar"><i class="bi bi-check-lg"></i></button>
                            <button class="btn btn-sm btn-outline-danger" name="delete" value="1" title="Borrar etiqueta" onclick="return confirm('¿Borrar la etiqueta? Las personas siguen en la agenda.');"><i class="bi bi-trash"></i></button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </div>
    @empty
        <div class="card border-0 shadow-sm"><div class="card-body text-muted text-center py-5">
            Aún no hay etiquetas. Escríbelas en la ficha de una persona (por ejemplo «Screen Art Films», «Prensa», «Compositores»), separadas por comas.
        </div></div>
    @endforelse
</div>
</div>
@endsection
