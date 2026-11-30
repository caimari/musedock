@extends('layouts.app')
@section('title', __('roles_ui.title'))
@section('content')
<style>
  .rl-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:22px}
  .rl-head h1{margin:0}
  .rl-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:16px}
  .rl-card{background:#fff;border:1px solid #e6e9ee;border-radius:12px;padding:18px 20px;display:flex;flex-direction:column;gap:12px}
  .rl-card.is-admin{border-color:#c9d8f2;background:linear-gradient(180deg,#f6f9ff,#fff 60%)}
  .rl-top{display:flex;gap:12px;align-items:flex-start}
  .rl-ico{width:42px;height:42px;border-radius:10px;background:#eef3fb;color:#2f6fd1;display:flex;align-items:center;justify-content:center;font-size:1.25rem;flex-shrink:0}
  .rl-card.is-admin .rl-ico{background:#2f6fd1;color:#fff}
  .rl-name{font-weight:600;font-size:1.05rem;color:#1f2937;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
  .rl-desc{color:#6b7280;font-size:.9rem;line-height:1.4;margin-top:2px}
  .rl-meta{display:flex;gap:14px;color:#4b5563;font-size:.85rem}
  .rl-meta i{color:#9aa4b2;margin-right:4px}
  .rl-actions{display:flex;gap:8px;margin-top:auto;padding-top:4px}
  .rl-actions .btn{flex:1}
  .rl-lock{font-size:.72rem;font-weight:600;letter-spacing:.3px;background:#e7effc;color:#2f6fd1;border-radius:20px;padding:2px 9px}
</style>
<div class="container-fluid py-3">
  <div class="rl-head">
    <div><h1 class="h3">{{ __('roles_ui.title') }}</h1><p class="mb-0 text-muted">{{ __('roles_ui.subtitle') }}</p></div>
    <div class="d-flex gap-2">
      @if(userCan('users.view'))<a href="{{ admin_url('users') }}" class="btn btn-outline-secondary">{{ __('roles_ui.panel_users') }}</a>@endif
      @if(userCan('roles.create'))<a href="{{ admin_url('roles/create') }}" class="btn btn-primary">{{ __('roles_ui.create') }}</a>@endif
      <a href="{{ admin_url('roles/permissions') }}" class="btn btn-outline-primary">{{ __('roles_ui.advanced') }}</a>
    </div>
  </div>
  @if($message=consume_flash('success'))<div class="alert alert-success">{{ $message }}</div>@endif
  @if($message=consume_flash('error'))<div class="alert alert-danger">{{ $message }}</div>@endif
  <div class="alert alert-light border">{{ __('roles_ui.help') }} <a href="{{ admin_url('docs/users-and-roles') }}">{{ __('roles_ui.help_link') }}</a></div>
  <div class="rl-grid">
    @forelse($roles as $role)
      @php($isAdmin=($role['slug']??'')==='admin')
      <div class="rl-card {{ $isAdmin?'is-admin':'' }}">
        <div class="rl-top"><div class="rl-ico"><i class="bi {{ $isAdmin?'bi-shield-lock-fill':'bi-person-badge' }}"></i></div>
          <div><div class="rl-name">{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }} @if($isAdmin)<span class="rl-lock">{{ __('roles_ui.protected') }}</span>@endif</div><p class="rl-desc mb-0">{{ $role['summary'] ?? \Screenart\Musedock\Services\Panel\PermissionCatalog::summary($role,$role['permission_slugs']??[]) }}</p></div>
        </div>
        <div class="rl-meta"><span>{{ __('roles_ui.accounts',['count'=>($role['account_count']??0)]) }}</span><span>{{ $isAdmin?__('roles_ui.full_badge'):__('roles_ui.permission_count',['count'=>count($role['permission_slugs']??[])]) }}</span></div>
        <div class="rl-actions">
          @if(!$isAdmin && userCan('roles.edit'))<a href="{{ admin_url('roles/'.$role['id'].'/edit') }}" class="btn btn-outline-secondary btn-sm">{{ __('roles_ui.edit') }}</a>@endif
          <a href="{{ admin_url('roles/'.$role['id'].'/permissions') }}" class="btn btn-primary btn-sm">{{ __('roles_ui.details') }}</a>
        </div>
      </div>
    @empty<div class="text-muted">{{ __('roles_ui.empty') }}</div>@endforelse
  </div>
</div>
@endsection
