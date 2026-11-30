@extends('layouts.app')
@section('title', __('roles_ui.details'))
@section('content')
@php($canEdit=$canEdit??false)
<div class="container-fluid py-3">
  <h1 class="h3">{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }}</h1>
  <p class="lead">{{ $role['summary'] ?? \Screenart\Musedock\Services\Panel\PermissionCatalog::summary($role,$role['permission_slugs']??[]) }}</p>
  @if($message=consume_flash('success'))<div class="alert alert-success">{{ $message }}</div>@endif
  @if($message=consume_flash('error'))<div class="alert alert-danger">{{ $message }}</div>@endif
  @if(($role['slug']??'')==='admin')
    <div class="alert alert-info"><i class="bi bi-shield-lock me-2"></i>{{ __('roles_ui.admin_help') }}</div>
  @else
    @if(!$canEdit)<p class="text-muted">{{ __('roles_ui.read_only') }}</p>@endif
    <details class="card card-body mb-3"><summary class="fw-semibold">{{ __('roles_ui.advanced') }}</summary>
      <p class="text-muted mt-3">{{ __('roles_ui.advanced_help') }}</p>
      <form action="{{ admin_url('roles/'.$role['id'].'/permissions') }}" method="post">{!! csrf_field() !!}
        @php($groups=[])
        @foreach($permissions as $perm) @php($groups[$perm['category']][]=$perm) @endforeach
        <div class="row">
          @foreach($groups as $category=>$items)
            <fieldset class="col-md-6 col-xl-4 mb-4"><legend class="h6">{{ \Screenart\Musedock\Services\Panel\PermissionCatalog::categoryLabel($category) }}</legend>
              @foreach($items as $perm)
                <div class="form-check"><input class="form-check-input" type="checkbox" name="permissions[]" id="perm_{{ $perm['id'] }}" value="{{ $perm['id'] }}" @disabled(!$canEdit || !userCan($perm['slug'])) {{ in_array($perm['slug'],$role['permission_slugs']??[],true)?'checked':'' }}><label class="form-check-label" for="perm_{{ $perm['id'] }}">{{ $perm['label'] }}</label>
                @if($canEdit && !userCan($perm['slug']) && in_array($perm['slug'],$role['permission_slugs']??[],true))<input type="hidden" name="permissions[]" value="{{ $perm['id'] }}">@endif</div>
              @endforeach
            </fieldset>
          @endforeach
        </div>
        @if($canEdit)<button class="btn btn-primary" type="submit">{{ __('roles_ui.save') }}</button>@endif
      </form>
    </details>
  @endif
  <a href="{{ admin_url('roles') }}" class="btn btn-outline-secondary">{{ __('roles_ui.back') }}</a>
</div>
@endsection
