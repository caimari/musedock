@extends('layouts.app')
@section('content')
<style>
  .ul-card{background:#fff;border:1px solid #e6e9ee;border-radius:12px;overflow:hidden}
  .ul-card table{margin:0}
  .ul-card thead th{background:#f8f9fb;color:#6b7280;font-size:.75rem;font-weight:600;letter-spacing:.5px;text-transform:uppercase;border-bottom:1px solid #e6e9ee;padding:12px 16px}
  .ul-card tbody td{padding:14px 16px;border-color:#f0f2f5;vertical-align:middle}
  .ul-who{display:flex;align-items:center;gap:12px}
  .ul-av{width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,#eaf1fd,#dce8fb);color:#2f6fd1;display:flex;align-items:center;justify-content:center;font-weight:600;flex-shrink:0;object-fit:cover}
  .ul-name{font-weight:600;color:#1f2937}
  .ul-mail{color:#6b7280;font-size:.85rem}
  .ul-role{display:inline-block;font-size:.78rem;font-weight:500;padding:3px 10px;border-radius:20px;background:#eef3fb;color:#2f5fa8;margin:0 4px 4px 0}
  .ul-st{display:inline-flex;align-items:center;gap:6px;font-size:.82rem;font-weight:500}
  .ul-st::before{content:'';width:8px;height:8px;border-radius:50%;background:currentColor}
  .ul-st.active{color:#1e8e4e}.ul-st.invited{color:#b7791f}.ul-st.disabled{color:#9aa4b2}
  .ul-help{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:10px;background:#fff;border:1px solid #e6e9ee;border-radius:12px;padding:12px 16px;margin-bottom:16px;color:#6b7280;font-size:.9rem}
</style>
<div class="container-fluid py-3">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
    <div class="d-flex align-items-center gap-3">
      <span class="d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:52px;height:52px;border-radius:14px;background:linear-gradient(135deg,#eaf1fd,#dce8fb);color:#2f6fd1;font-size:1.55rem;box-shadow:inset 0 0 0 1px #d3e1f7"><i class="bi bi-people"></i></span>
      <div><h1 class="h3 mb-0">{{ __('panel.users.title') }}</h1><p class="mb-0 text-muted small">{{ count($users) }} {{ count($users) === 1 ? 'cuenta' : 'cuentas' }}</p></div>
    </div>
    <div class="d-flex gap-2">
      @if(userCan('roles.view'))<a class="btn btn-outline-secondary" href="{{ admin_url('roles') }}"><i class="bi bi-shield-check me-1"></i> Roles</a>@endif
      @if(userCan('users.create'))<a class="btn btn-primary" href="{{ admin_url('users/create') }}"><i class="bi bi-person-plus me-1"></i> {{ __('panel.users.invite') }}</a>@endif
    </div>
  </div>
  @include('users._alerts')
  <div class="ul-help">
    <span><i class="bi bi-info-circle me-1"></i>{{ __('panel.users.separate') }}</span>
    @php
      // Solo se enseña si el sitio conserva cuentas antiguas de la web (tabla users); si no hay, el botón llevaba a una lista vacía.
      $__legacyUsers = 0;
      try { $__q = \Screenart\Musedock\Database::connect()->prepare('SELECT COUNT(*) FROM users WHERE tenant_id=?'); $__q->execute([(int) tenant_id()]); $__legacyUsers = (int) $__q->fetchColumn(); } catch (\Throwable $e) {}
    @endphp
    @if($__legacyUsers > 0)
    <a class="btn btn-sm btn-outline-secondary" href="{{ admin_url('website-users') }}"><i class="bi bi-person-badge me-1"></i>{{ __('panel.users.website') }} ({{ $__legacyUsers }})</a>
    @endif
  </div>
  <div class="ul-card"><div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>{{ __('panel.field.name') }}</th><th>{{ __('panel.field.role') }}</th><th>{{ __('panel.field.status') }}</th><th class="text-end">{{ __('panel.field.actions') }}</th></tr></thead>
    <tbody>
    @foreach($users as $user)
      @php $st = $user['panel_status'] ?? 'active'; $ini = mb_strtoupper(mb_substr(trim((string) $user['name']) ?: '?', 0, 1)); $isMe = (int) $user['id'] === (int) ($_SESSION['admin']['id'] ?? 0); @endphp
      <tr>
        <td><div class="ul-who">
          @if(!empty($user['avatar']))<img class="ul-av" src="{{ admin_url('avatar/'.$user['avatar']) }}" alt="">@else<span class="ul-av">{{ $ini }}</span>@endif
          <div><div class="ul-name">{{ $user['name'] }} @if($isMe)<span class="badge rounded-pill border fw-normal" style="background:#f1f5f9;color:#334155">{{ detectLanguage()==='en' ? 'You' : 'Tú' }}</span>@endif</div><div class="ul-mail">{{ $user['email'] }}</div></div>
        </div></td>
        <td>@forelse($user['roles'] as $role)<span class="ul-role">{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }}</span>@empty<span class="text-muted small">—</span>@endforelse</td>
        <td><span class="ul-st {{ $st }}">{{ __('panel.status.'.$st) }}</span></td>
        <td class="text-end"><div class="d-inline-flex flex-wrap gap-2 justify-content-end">
          @if(userCan('users.edit'))<a class="btn btn-sm btn-outline-secondary" href="{{ admin_url('users/'.$user['id'].'/edit') }}"><i class="bi bi-pencil me-1"></i>{{ __('common.edit') }}</a>@endif
          @if(userCan('users.delete') && !$isMe && empty($user['is_root_admin']))<form method="post" action="{{ admin_url('users/'.$user['id'].'/toggle') }}">{!! csrf_field() !!}<input type="hidden" name="active" value="{{ $st === 'disabled' ? '1' : '0' }}"><button type="submit" class="btn btn-sm {{ $st === 'disabled' ? 'btn-outline-success' : 'btn-outline-danger' }}"><i class="bi {{ $st === 'disabled' ? 'bi-play-circle' : 'bi-pause-circle' }} me-1"></i>{{ $st === 'disabled' ? __('panel.users.activate') : __('panel.users.deactivate') }}</button></form>@endif
        </div></td>
      </tr>
    @endforeach
    </tbody>
  </table></div></div>
</div>
@endsection
