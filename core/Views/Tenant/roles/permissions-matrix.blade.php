@extends('layouts.app')
@section('title', __('roles_ui.matrix_title'))
@section('content')
<div class="container-fluid py-3">
  <h1 class="h3">{{ __('roles_ui.matrix_title') }}</h1><p class="text-muted">{{ __('roles_ui.subtitle') }}</p>
  @if($message=consume_flash('success'))<div class="alert alert-success">{{ $message }}</div>@endif
  @if($message=consume_flash('error'))<div class="alert alert-danger">{{ $message }}</div>@endif
  <div class="row">
    @foreach($roles as $role)<div class="col-md-6 mb-3"><div class="card card-body h-100"><h2 class="h5">{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }}</h2><p class="mb-0">{{ $role['summary'] ?? \Screenart\Musedock\Services\Panel\PermissionCatalog::summary($role,$role['permission_slugs']??[]) }}</p></div></div>@endforeach
  </div>
  <details class="card card-body mb-3"><summary class="fw-semibold">{{ __('roles_ui.advanced') }}</summary><p class="text-muted mt-3">{{ __('roles_ui.advanced_help') }}</p>
    @php($groups=[])
    @foreach($permissions as $perm) @php($groups[$perm['category']][]=$perm) @endforeach
    <form action="{{ admin_url('roles/permissions') }}" method="post">{!! csrf_field() !!}
      @foreach($roles as $role)
        <section class="border rounded p-3 mb-3"><h2 class="h5">{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }}</h2>
          @if(($role['slug']??'')==='admin')<p class="mb-0">{{ __('roles_ui.full_access') }}</p>
          @else
            @php($canEdit=in_array((int)$role['id'],$editableRoles,true))
            @if($canEdit)<input type="hidden" name="role_ids[]" value="{{ $role['id'] }}">@else<p class="text-muted">{{ __('roles_ui.read_only') }}</p>@endif
            <div class="row">
              @foreach($groups as $category=>$items)<fieldset class="col-md-6 col-xl-4 mb-3"><legend class="h6">{{ \Screenart\Musedock\Services\Panel\PermissionCatalog::categoryLabel($category) }}</legend>
                @foreach($items as $perm)<div class="form-check"><input class="form-check-input" type="checkbox" name="permissions[{{ $role['id'] }}][]" id="role{{ $role['id'] }}_perm{{ $perm['id'] }}" value="{{ $perm['id'] }}" @disabled(!$canEdit || !userCan($perm['slug'])) {{ in_array($perm['slug'],$role['permission_slugs']??[],true)?'checked':'' }}><label class="form-check-label" for="role{{ $role['id'] }}_perm{{ $perm['id'] }}">{{ $perm['label'] }}</label>
                @if($canEdit && !userCan($perm['slug']) && in_array($perm['slug'],$role['permission_slugs']??[],true))<input type="hidden" name="permissions[{{ $role['id'] }}][]" value="{{ $perm['id'] }}">@endif</div>@endforeach
              </fieldset>@endforeach
            </div>
          @endif
        </section>
      @endforeach
      @if($editableRoles)<button type="submit" class="btn btn-primary">{{ __('roles_ui.save_all') }}</button>@endif
    </form>
  </details>
  <p>{{ __('roles_ui.help') }}</p><a href="{{ admin_url('roles') }}" class="btn btn-outline-secondary">{{ __('roles_ui.back') }}</a>
</div>
@endsection
