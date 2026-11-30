@extends('layouts.app')
@section('title', __('roles_ui.edit'))
@section('content')
<div class="container-fluid py-3">
  <h1 class="h3">{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }}</h1><p class="lead">{{ $role['summary'] ?? \Screenart\Musedock\Services\Panel\PermissionCatalog::summary($role,$role['permission_slugs']??[]) }}</p>
  @if(($role['slug']??'')==='admin')<div class="alert alert-info">{{ __('roles_ui.admin_help') }}</div>
  @else
    <form action="{{ admin_url('roles/'.$role['id'].'/edit') }}" method="post">{!! csrf_field() !!}
      <div class="mb-3"><label class="form-label" for="name">{{ __('roles_ui.name') }}</label>
        @if((int)($role['is_system']??0))
          <input id="name" class="form-control" value="{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }}" readonly>
          <input type="hidden" name="name" value="{{ $role['name'] }}">
        @else
          <input id="name" name="name" class="form-control" value="{{ $role['name'] }}" required>
        @endif
      </div>
      <div class="mb-3"><label class="form-label" for="description">{{ __('roles_ui.description') }}</label><textarea id="description" name="description" class="form-control" rows="4">{{ str_starts_with($role['description']??'','panel.')?__($role['description']):$role['description'] }}</textarea></div>
      <button type="submit" class="btn btn-primary">{{ __('roles_ui.save') }}</button>
    </form>
  @endif
  <a href="{{ admin_url('roles') }}" class="btn btn-outline-secondary mt-3">{{ __('roles_ui.back') }}</a>
</div>
@endsection
