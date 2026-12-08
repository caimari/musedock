@extends('layouts::app')

@section('title', 'Sitios de la cuenta')

@section('content')
<div class="app-content"><div class="container-fluid">
    <h3 style="font-size:1.25rem;font-weight:700"><i class="bi bi-globe2"></i> Sitios que usan {{ '@' . $account->username }}</h3>
    <p class="text-muted" style="font-size:.88rem">Marca los sitios que pueden publicar en esta cuenta{{ $account->facebook_page_name ? ' y en la Página «' . $account->facebook_page_name . '»' : '' }}. Los demás ni la ven. Con «Preparar solo», cada artículo nuevo queda en «Por aprobar»; nunca sale sin tu visto bueno y no toca los artículos antiguos.</p>
    <form method="post" action="/musedock/social-publisher/{{ $account->id }}/sites">
        {!! csrf_field() !!}
        <div class="mb-3" style="max-width:420px">
            <label class="form-label">Minutos entre publicaciones de esta cuenta</label>
            <input type="number" class="form-control" name="min_gap_minutes" min="0" max="1440" value="{{ $account->min_gap_minutes }}">
        </div>
        @if($isNew)<div class="alert alert-info">Están marcados los sitios que ya enlazan {{ '@' . $account->username }} en sus redes. Revísalos y guarda.</div>@endif
        <div class="table-responsive bg-white border rounded">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th style="width:60px">Usa</th><th>Sitio</th><th>Preparar solo</th><th>Idioma</th><th>Redes</th></tr></thead>
            <tbody>
            @foreach($sites as $s)
            @php $__on = $s['assigned'] !== null || ($isNew && $s['suggested']); @endphp
            <tr>
                <td class="text-center"><input type="checkbox" name="sites[]" value="{{ $s['id'] }}" {{ $__on ? 'checked' : '' }} aria-label="{{ $s['domain'] }}"></td>
                <td><strong>{{ $s['site_name'] ?: $s['name'] }}</strong> <small class="text-muted">{{ $s['domain'] }}</small>
                    @if($s['suggested'])<span class="badge bg-success">enlaza esta cuenta</span>@endif
                    @if(!(int) $s['module_on'])<span class="badge bg-warning text-dark" title="El sitio no verá el botón en su panel; tú sí puedes publicar desde aquí">módulo apagado</span>@endif</td>
                <td><input type="checkbox" name="auto[]" value="{{ $s['id'] }}" {{ $s['assigned'] !== null ? ((int) $s['assigned']['auto_propose'] ? 'checked' : '') : 'checked' }} aria-label="Preparar solo: {{ $s['domain'] }}"></td>
                <td><select class="form-select form-select-sm" style="width:140px" name="locale[{{ $s['id'] }}]" aria-label="Idioma: {{ $s['domain'] }}">
                    <option value="">El del artículo</option>
                    @foreach(array_filter(explode(',', (string) $s['langs'])) as $__l)<option value="{{ $__l }}" {{ ($s['assigned']['locale'] ?? '') === $__l ? 'selected' : '' }}>{{ strtoupper($__l) }}</option>@endforeach
                </select></td>
                {{-- Redes que usa este sitio con esta cuenta (2026-12-07): p. ej. MuseDiary solo Facebook aquí --}}
                <td><select class="form-select form-select-sm" style="width:170px" name="networks[{{ $s['id'] }}]" aria-label="Redes: {{ $s['domain'] }}">
                    @foreach(['' => 'Instagram y Facebook', 'instagram' => 'Solo Instagram', 'facebook' => 'Solo Facebook'] as $__nv => $__nl)<option value="{{ $__nv }}" {{ (string) ($s['assigned']['networks'] ?? '') === $__nv ? 'selected' : '' }}>{{ $__nl }}</option>@endforeach
                </select></td>
            </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        <div class="mt-3 d-flex gap-2"><button class="btn btn-primary">Guardar</button><a href="/musedock/social-publisher" class="btn btn-outline-secondary">Volver</a></div>
    </form>
</div></div>
@endsection
