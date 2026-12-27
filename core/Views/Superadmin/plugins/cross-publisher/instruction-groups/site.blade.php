@extends('layouts.app')
@section('title', $site['name'].' — '.__('instruction_groups.sites_title'))
@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'groups-instructions', 'cpPage' => $site['name']])
  @include('partials.alerts-sweetalert2')
  <p><a class="btn btn-sm btn-outline-secondary" href="/musedock/cross-publisher/instruction-groups"><i class="bi bi-arrow-left me-1"></i>{{ __('instruction_groups.back') }}</a></p>
  <div class="alert {{ $site['receives'] === 'none' ? 'alert-warning' : 'alert-success' }} p-3"><i class="bi bi-robot me-1"></i>{{ __('instruction_groups.now') }} <strong>{{ __('instruction_groups.receives_'.$site['receives']) }}</strong>. <a href="#recibe">{{ __('instruction_groups.see_text') }}</a></div>
  <form method="post" action="/musedock/cross-publisher/instruction-groups/site/{{ $site['id'] }}">
    {!! csrf_field() !!}
    <input type="hidden" name="old_guide" value="{{ (int)($site['instruction_group_id'] ?? 0) }}">
    <div class="card mb-4"><div class="card-header"><h5 class="card-title mb-0"><span class="badge bg-primary me-1">1</span> {{ __('instruction_groups.step_guide') }}</h5></div><div class="card-body">
      <label class="form-label" for="site-guide">{{ __('instruction_groups.choose_guide') }}</label>
      <select class="form-select mb-2" id="site-guide" name="guide" style="max-width:480px">
        <option value="0">{{ __('instruction_groups.none') }}</option>
        @foreach($groups as $group)
          <option value="{{ $group['id'] }}" {{ (int)$group['id'] === (int)($site['instruction_group_id'] ?? 0) ? 'selected' : '' }}>{{ $group['name'] }}{{ (int)$group['enabled'] ? '' : ' · '.__('instruction_groups.off') }}</option>
        @endforeach
      </select>
      @if($guide)
        @if($site['guide'] === 'off')<p class="text-warning-emphasis mb-2"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('instruction_groups.guide_off') }}</p>@endif
        <a href="/musedock/cross-publisher/instruction-groups/{{ $guide['id'] }}/edit"><i class="bi bi-pencil me-1"></i>{{ __('instruction_groups.edit_guide', ['name' => $guide['name']]) }}</a>
      @endif
    </div></div>
    <div class="card mb-4"><div class="card-header"><h5 class="card-title mb-0"><span class="badge bg-primary me-1">2</span> <label class="mb-0" for="site-own">{{ __('instruction_groups.own_of', ['site' => $site['name']]) }}</label></h5></div><div class="card-body">
      <p class="text-muted">{{ __('instruction_groups.own_help') }}</p>
      <label class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="enabled" value="1" {{ !empty($own['enabled']) ? 'checked' : '' }}> {{ __('instruction_groups.own_enabled') }}</label>
      <textarea class="form-control" id="site-own" name="body" maxlength="200000" rows="14" placeholder="{{ __('instruction_groups.own_placeholder') }}">{{ $own['body'] }}</textarea>
      <p class="small text-muted mt-2 mb-0">{{ __('instruction_groups.own_same') }}</p>
    </div></div>
    <button class="btn btn-primary mb-4"><i class="bi bi-check-lg me-1"></i>{{ __('instruction_groups.save_site') }}</button>
  </form>
  @include('partials.mcp_ai_receives', ['layers' => $layers])
</div>
@endsection
