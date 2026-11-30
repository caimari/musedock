@extends('layouts.app')
@section('title', $title)
@section('content')
<div class="app-content"><div class="container-fluid">
<div class="d-flex justify-content-between align-items-center mb-3"><h1 class="h4">Colecciones editoriales</h1>
@if(userCan('pages.create'))<a class="btn btn-primary btn-sm" href="{{ admin_url('collections/create') }}">Crear colección</a>@endif</div>
<p><a href="{{ admin_url('collections') }}">Activas</a> · <a href="{{ admin_url('collections?status=trash') }}">Archivadas</a></p>
<p class="text-muted">Organiza artículos existentes en capítulos. Sus contenidos y direcciones se conservan.</p>
<div class="card"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Título</th><th>Estado</th><th>Visibilidad</th><th></th></tr></thead><tbody>
@forelse($collections as $item)<tr><td>{{ $item['title'] }}</td><td>{{ $item['status'] }}</td><td>{{ $item['visibility'] }}</td><td><a href="{{ admin_url('collections/'.$item['id'].'/edit') }}">Gestionar capítulos</a></td></tr>
@empty<tr><td colspan="4">Todavía no hay colecciones.</td></tr>@endforelse
</tbody></table></div></div>
<nav class="d-flex gap-3 mt-3" aria-label="Paginación de colecciones">
@if($currentPage>1)<a href="{{ admin_url('collections').'?page='.($currentPage-1).($filterStatus ? '&status='.$filterStatus : '') }}">← Anterior</a>@endif
<span>Página {{ $currentPage }}</span>
@if($hasMore)<a href="{{ admin_url('collections').'?page='.($currentPage+1).($filterStatus ? '&status='.$filterStatus : '') }}">Siguiente →</a>@endif
</nav></div></div>
@endsection
