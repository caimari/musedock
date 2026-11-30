@extends('layouts.app')
@section('content')
<div class="container-fluid py-3">
  <div class="d-flex align-items-center gap-3 mb-4"><span class="d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:52px;height:52px;border-radius:14px;background:linear-gradient(135deg,#eaf1fd,#dce8fb);color:#2f6fd1;font-size:1.55rem;box-shadow:inset 0 0 0 1px #d3e1f7"><i class="bi bi-person-plus"></i></span><h1 class="h3 mb-0">{{ __('panel.users.invite') }}</h1></div>
  @include('users._alerts')
  <form method="post" action="{{ admin_url('users') }}" class="card card-body">
    {!! csrf_field() !!}
    <p>{{ __('panel.invitation.help') }}</p>
    <label class="form-label" for="name">{{ __('panel.field.name') }}</label><input class="form-control mb-3" id="name" name="name" maxlength="255" required>
    <label class="form-label" for="email">{{ __('panel.field.email') }}</label><input class="form-control mb-3" id="email" name="email" type="email" maxlength="254" required>
    <label class="form-label" for="role">{{ __('panel.field.role') }}</label><select class="form-select mb-3" name="role_ids[]" id="role" required>
      @foreach($roles as $role)<option value="{{ $role['id'] }}" @selected($role['slug'] === 'colaborador')>{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }}</option>@endforeach
    </select>
    <div><button class="btn btn-primary" type="submit">{{ __('panel.invitation.send') }}</button> <a class="btn btn-outline-secondary" href="{{ admin_url('users') }}">{{ __('common.cancel') }}</a></div>
  </form>
</div>
@endsection
