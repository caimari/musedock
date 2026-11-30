@extends('layouts.app')
@section('content')
@php
  $status = $user['panel_status'] ?? 'active';
  $statusClass = ['active' => 'success', 'invited' => 'warning', 'disabled' => 'secondary'][$status] ?? 'secondary';
  $lastAdmin = !empty($lastAdmin);
  $initial = mb_strtoupper(mb_substr(trim((string) $user['name']) ?: '?', 0, 1));
@endphp
<style>
  .ue-card{border:1px solid #e6e9ee;border-radius:12px;background:#fff;margin-bottom:20px}
  .ue-card>.ue-h{display:flex;align-items:center;gap:10px;padding:16px 22px;border-bottom:1px solid #eef0f3;font-weight:600;font-size:1.02rem}
  .ue-card>.ue-h i{color:#3a7bd5}
  .ue-card>.ue-b{padding:20px 22px}
  .ue-role{display:flex;gap:12px;align-items:flex-start;border:1.5px solid #e3e7ed;border-radius:10px;padding:12px 14px;height:100%;cursor:pointer;transition:border-color .15s,background .15s}
  .ue-role:hover{border-color:#b8c9e6}
  .ue-role input{margin-top:3px;flex-shrink:0}
  .ue-role:has(input:checked){border-color:#3a7bd5;background:#f3f7fd}
  .ue-role.is-locked{cursor:not-allowed;opacity:.85}
  .ue-role strong{display:block;font-size:.95rem}
  .ue-role small{color:#6b7280;line-height:1.35;display:block;margin-top:2px}
  .ue-lock{display:flex;gap:10px;align-items:flex-start;background:#fff8e6;border:1px solid #f3dfa6;color:#6b5200;border-radius:10px;padding:10px 14px;font-size:.9rem;margin-bottom:14px}
  .ue-avatar{width:88px;height:88px;border-radius:50%;object-fit:cover;background:#e9eef6;color:#3a7bd5;display:flex;align-items:center;justify-content:center;font-size:2rem;font-weight:600;flex-shrink:0}
  .ue-side .ue-avatar{width:96px;height:96px;margin:0 auto 12px}
  .ue-pw{border:1px dashed #b8c9e6;background:#f7faff;border-radius:10px;padding:14px}
  .ue-save{position:sticky;bottom:0;z-index:5;background:rgba(248,249,251,.95);backdrop-filter:blur(4px);border-top:1px solid #e6e9ee;padding:12px 0;margin-top:4px;display:flex;gap:10px}
</style>

<div class="container-fluid py-3">
  <div class="d-flex align-items-center gap-3 mb-4">
    <span class="d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:52px;height:52px;border-radius:14px;background:linear-gradient(135deg,#eaf1fd,#dce8fb);color:#2f6fd1;font-size:1.55rem;box-shadow:inset 0 0 0 1px #d3e1f7"><i class="bi bi-person-gear"></i></span>
    <div><h1 class="h3 mb-0">{{ __('panel.users.edit') }}</h1><p class="mb-0 text-muted">{{ $user['name'] }}</p></div>
  </div>
  @include('users._alerts')

  <div class="row g-4">
    <div class="col-lg-8">
      <form method="post" action="{{ admin_url('users/'.$user['id']) }}" enctype="multipart/form-data" id="user-edit-form" autocomplete="off">
        {!! csrf_field() !!}

        {{-- Cuenta --}}
        <div class="ue-card">
          <div class="ue-h"><i class="bi bi-person-vcard"></i> {{ __('panel.field.section_account') }}</div>
          <div class="ue-b">
            <div class="row g-3">
              <div class="col-md-6">
                <label class="form-label" for="name">{{ __('panel.field.name') }}</label>
                <input class="form-control" id="name" name="name" value="{{ $user['name'] }}" maxlength="255" required autocomplete="off">
              </div>
              <div class="col-md-6">
                <label class="form-label" for="email">{{ __('panel.field.email') }}</label>
                <input class="form-control" id="email" name="email" type="email" value="{{ $user['email'] }}" data-original="{{ $user['email'] }}" maxlength="254" required autocomplete="off">
              </div>
            </div>
            @if($self)
            {{-- Solo aparece si cambias tu propio correo; el navegador no la rellena sola --}}
            <div class="ue-pw mt-3 d-none" id="pw-block">
              <label class="form-label" for="current_password"><i class="bi bi-lock-fill me-1"></i>{{ __('panel.field.current_password') }}</label>
              <div class="input-group">
                <span class="input-group-text"><i class="bi bi-shield-lock"></i></span>
                <input class="form-control" id="current_password" name="current_password" type="password" autocomplete="new-password" readonly data-lpignore="true" data-1p-ignore>
              </div>
              <div class="form-text">{{ __('panel.field.email_change_password') }}</div>
            </div>
            @endif
          </div>
        </div>

        {{-- Rol y permisos --}}
        <div class="ue-card">
          <div class="ue-h"><i class="bi bi-shield-check"></i> {{ __('panel.field.section_access') }}</div>
          <div class="ue-b">
            @if($self)
              <div class="ue-lock"><i class="bi bi-lock-fill"></i><span>{{ __('panel.field.roles_locked_self') }}</span></div>
            @elseif(!empty($principal))
              <div class="ue-lock"><i class="bi bi-lock-fill"></i><span>{{ __('roles_ui.principal_help') }}</span></div>
            @elseif($lastAdmin)
              <div class="ue-lock"><i class="bi bi-lock-fill"></i><span>{{ __('panel.field.roles_locked_last_admin') }}</span></div>
            @endif
            <div class="row g-2">
              @foreach($roles as $role)
                @php
                  $checked = in_array($role['id'], $selectedRoles);
                  $locked = $self || !empty($principal) || ($lastAdmin && ($role['slug'] ?? '') === 'admin' && $checked);
                  $descKey = 'panel.role_description.'.($role['slug'] ?? '');
                  $desc = __($descKey); if ($desc === $descKey) $desc = '';
                @endphp
                <div class="col-md-6">
                  <label class="ue-role {{ $locked ? 'is-locked' : '' }}">
                    <input class="form-check-input" type="checkbox" name="role_ids[]" value="{{ $role['id'] }}" @checked($checked) @disabled($locked)>
                    @if($locked && $checked)<input type="hidden" name="role_ids[]" value="{{ $role['id'] }}">@endif
                    <span><strong>{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }} @if($locked)<i class="bi bi-lock-fill text-muted small"></i>@endif</strong>@if($desc)<small>{{ $desc }}</small>@endif</span>
                  </label>
                </div>
              @endforeach
            </div>
            @if(!$self)
            <hr class="my-4">
            <div class="fw-semibold mb-2">{{ __('panel.field.extra_permissions') }}</div>
            <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="can_publish" name="can_publish" value="1" @checked(in_array('blog.publish',$direct))><label class="form-check-label" for="can_publish">{{ __('panel.field.can_publish') }}</label></div>
            <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="can_create_terms" name="can_create_terms" value="1" @checked(in_array('blog.categories.create',$direct) && in_array('blog.tags.create',$direct))><label class="form-check-label" for="can_create_terms">{{ __('panel.field.can_create_terms') }}</label></div>
            <div class="form-text">{{ __('panel.field.role_permissions_remain') }}</div>
            @endif
          </div>
        </div>

        {{-- Perfil público --}}
        <div class="ue-card">
          <div class="ue-h"><i class="bi bi-person-badge"></i> {{ __('panel.field.section_profile') }}</div>
          <div class="ue-b">
            <div class="d-flex gap-3 align-items-center mb-3">
              @if(!empty($user['avatar']))
                <img src="{{ admin_url('avatar/'.$user['avatar']) }}" class="ue-avatar" alt="{{ $user['name'] }}" id="avatar-preview">
              @else
                <div class="ue-avatar" id="avatar-initial">{{ $initial }}</div>
                <img class="ue-avatar d-none" alt="" id="avatar-preview">
              @endif
              <div class="flex-grow-1">
                <label class="form-label" for="avatar_file">{{ __('panel.field.avatar') }}</label>
                <input class="form-control" id="avatar_file" name="avatar_file" type="file" accept="image/jpeg,image/png,image/gif,image/webp">
                @if(!empty($user['avatar']))<div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="remove_avatar" name="remove_avatar" value="1"><label class="form-check-label" for="remove_avatar">{{ __('panel.field.remove_avatar') }}</label></div>@endif
              </div>
            </div>
            <label class="form-label" for="bio">{{ __('panel.field.bio') }}</label>
            <textarea class="form-control mb-3" id="bio" name="bio" rows="4" maxlength="10000">{{ $user['bio'] ?? '' }}</textarea>
            <div class="row g-3 align-items-end mb-3">
              <div class="col-md-7">
                <label class="form-label" for="author_slug">{{ __('panel.field.author_slug') }}</label>
                <input class="form-control" id="author_slug" name="author_slug" value="{{ $user['author_slug'] ?? '' }}" pattern="[a-z0-9][a-z0-9-]*" maxlength="180" autocomplete="off">
              </div>
              <div class="col-md-5">
                <div class="form-check form-switch mb-2"><input class="form-check-input" type="checkbox" role="switch" id="author_page_enabled" name="author_page_enabled" value="1" @checked(!empty($user['author_page_enabled']))><label class="form-check-label" for="author_page_enabled">{{ __('panel.field.author_page') }}</label></div>
              </div>
            </div>
            <div class="row g-3">
              @foreach(['social_twitter'=>'bi-twitter-x','social_linkedin'=>'bi-linkedin','social_github'=>'bi-github','social_website'=>'bi-globe'] as $field => $icon)
              <div class="col-md-6">
                <label class="form-label" for="{{ $field }}">{{ __('panel.field.'.$field) }}</label>
                <div class="input-group"><span class="input-group-text"><i class="bi {{ $icon }}"></i></span><input class="form-control" type="url" name="{{ $field }}" id="{{ $field }}" value="{{ $user[$field] ?? '' }}" maxlength="500" autocomplete="off"></div>
              </div>
              @endforeach
            </div>
          </div>
        </div>

        <div class="ue-save">
          <button class="btn btn-primary px-4" type="submit"><i class="bi bi-check2 me-1"></i>{{ __('common.save') }}</button>
          <a class="btn btn-outline-secondary" href="{{ admin_url('users') }}">{{ __('common.cancel') }}</a>
        </div>
      </form>
    </div>

    {{-- Resumen --}}
    <div class="col-lg-4">
      <div class="ue-card ue-side">
        <div class="ue-b text-center">
          @if(!empty($user['avatar']))<img src="{{ admin_url('avatar/'.$user['avatar']) }}" class="ue-avatar d-block" alt="{{ $user['name'] }}">@else<div class="ue-avatar">{{ $initial }}</div>@endif
          <div class="fw-semibold fs-5">{{ $user['name'] }}</div>
          <div class="text-muted small mb-2">{{ $user['email'] }}</div>
          <span class="badge text-bg-{{ $statusClass }}">{{ __('panel.field.status_'.$status) }}</span>
          <div class="mt-2 d-flex flex-wrap justify-content-center gap-1">
            @foreach($roles as $role)@if(in_array($role['id'], $selectedRoles))<span class="badge rounded-pill border" style="background:#f1f5f9;color:#334155">{{ \Screenart\Musedock\Services\Panel\EditorialRoles::label($role) }}</span>@endif @endforeach
          </div>
        </div>
        @if(userCan('blog.edit.all') || (($user['panel_status'] ?? '') === 'invited' && userCan('users.create')))
        <div class="ue-b border-top d-grid gap-2">
          @if(userCan('blog.edit.all'))<a class="btn btn-outline-primary" href="{{ admin_url('users/'.$user['id'].'/posts') }}"><i class="bi bi-arrow-left-right me-1"></i>{{ __('panel.author.assign') }}</a>@endif
          @if(($user['panel_status'] ?? '') === 'invited' && userCan('users.create'))<form method="post" action="{{ admin_url('users/'.$user['id'].'/resend') }}" class="d-grid">{!! csrf_field() !!}<button type="submit" class="btn btn-outline-secondary"><i class="bi bi-envelope me-1"></i>{{ __('panel.invitation.resend') }}</button></form>@endif
        </div>
        @endif
      </div>
    </div>
  </div>
</div>

<script>
(function () {
  var email = document.getElementById('email'), block = document.getElementById('pw-block'), pw = document.getElementById('current_password');
  if (email && block && pw) {
    var sync = function () {
      var changed = email.value.trim().toLowerCase() !== (email.dataset.original || '').trim().toLowerCase();
      block.classList.toggle('d-none', !changed);
      pw.required = changed;
      if (!changed) { pw.value = ''; pw.setAttribute('readonly', 'readonly'); }
    };
    // Solo se puede escribir al tocarla: así el navegador no mete la contraseña guardada
    pw.addEventListener('focus', function () { pw.removeAttribute('readonly'); });
    email.addEventListener('input', sync); sync();
  }
  var file = document.getElementById('avatar_file'), prev = document.getElementById('avatar-preview'), ini = document.getElementById('avatar-initial');
  if (file && prev) file.addEventListener('change', function () {
    if (!file.files || !file.files[0]) return;
    prev.src = URL.createObjectURL(file.files[0]); prev.classList.remove('d-none'); if (ini) ini.classList.add('d-none');
  });
})();
</script>
@endsection
