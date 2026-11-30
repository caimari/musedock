@extends('layouts.login-tabler')
@section('title', __('panel.invitation.title'))
@section('content')
<div class="container py-5" style="max-width:520px">
  <form class="card card-body" method="post" action="{{ admin_url('invitation') }}">
    {!! csrf_field() !!}<h1 class="h3">{{ __('panel.invitation.title') }}</h1><p>{{ __('panel.invitation.password_help') }}</p>
    @php $notice=consume_flash('error'); @endphp @if($notice)<div class="alert alert-danger">{{ $notice }}</div>@endif
    <label class="form-label" for="password">{{ __('panel.field.password') }}</label><input class="form-control mb-3" id="password" type="password" name="password" minlength="12" maxlength="4096" autocomplete="new-password" required>
    <label class="form-label" for="password_confirmation">{{ __('panel.field.password_confirmation') }}</label><input class="form-control mb-3" id="password_confirmation" type="password" name="password_confirmation" minlength="12" maxlength="4096" autocomplete="new-password" required>
    <button class="btn btn-primary" type="submit">{{ __('panel.invitation.accept') }}</button>
  </form>
</div>
@endsection
