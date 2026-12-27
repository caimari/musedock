@extends('layouts.app')
@section('title', __('instruction_groups.edit').' — Cross Publisher')
@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'groups-instructions', 'cpPage' => ($group['id'] ? $group['name'] : __('instruction_groups.new'))])
  <p class="text-muted">{{ __('instruction_groups.intro') }}</p>
  @include('partials.alerts-sweetalert2')
  <p><a class="btn btn-sm btn-outline-secondary" href="/musedock/cross-publisher/instruction-groups"><i class="bi bi-arrow-left me-1"></i>{{ __('instruction_groups.back') }}</a></p>
  <form method="post" action="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/save" data-instruction-editor data-group-id="{{ $group['id'] }}" data-move-message="{{ __('instruction_groups.move_confirm') }}" data-preview-error="{{ __('instruction_groups.preview_error') }}">
    {!! csrf_field() !!}
    <div class="card mb-4"><div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><h5 class="card-title mb-0"><i class="bi bi-journal-text me-2 text-primary"></i>{{ __($group['id'] ? 'instruction_groups.edit' : 'instruction_groups.new') }}</h5></div><div class="card-body">
    <label class="form-label" for="instruction-group-name">{{ __('instruction_groups.name') }}</label><input class="form-control mb-3" id="instruction-group-name" name="name" maxlength="255" required value="{{ $group['name'] }}">
    <label class="form-label" for="instruction-group-description">{{ __('instruction_groups.description') }}</label><textarea class="form-control mb-3" id="instruction-group-description" name="description" maxlength="2000" rows="2">{{ $group['description'] }}</textarea>
    <label class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="enabled" value="1" {{ (int)$group['enabled'] ? 'checked' : '' }}> {{ __('instruction_groups.enabled') }}</label>
    </div></div>
    <div class="card mb-4"><div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-robot me-2 text-primary"></i><label for="instruction-group-body">{{ __('instruction_groups.body') }}</label></h5></div><div class="card-body">
    <textarea class="form-control font-monospace small mb-3" id="instruction-group-body" name="body" maxlength="200000" rows="16">{{ $group['body'] }}</textarea>
    <button class="btn btn-outline-secondary mb-2" type="button" data-instruction-preview><i class="bi bi-eye me-1"></i>{{ __('instruction_groups.preview') }}</button>
    <iframe title="{{ __('instruction_groups.preview') }}" sandbox="" hidden style="width:100%;height:400px" data-instruction-preview-frame></iframe><p role="status" data-instruction-preview-status></p>
    </div></div>
    <div class="card mb-4"><div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><h5 class="card-title mb-0"><i class="bi bi-globe2 me-2 text-primary"></i>{{ __('instruction_groups.sites') }} <span class="badge rounded-pill bg-light text-dark border ms-1">{{ count($sites) }}</span></h5></div><div class="card-body">
    <label class="form-label" for="instruction-site-search">{{ __('instruction_groups.search') }}</label><div class="d-flex flex-wrap gap-2 mb-3"><input class="form-control" style="max-width:360px" id="instruction-site-search" type="search" data-instruction-search><button class="btn btn-outline-secondary" type="button" data-instruction-all="1">{{ __('instruction_groups.select_free') }}</button><button class="btn btn-outline-secondary" type="button" data-instruction-all="0">{{ __('instruction_groups.select_none') }}</button></div>
    <div class="table-responsive" style="max-height:480px;overflow:auto"><table class="table table-striped table-hover align-middle mb-0"><thead class="table-light"><tr><th>{{ __('instruction_groups.site') }}</th><th>{{ __('instruction_groups.current') }}</th></tr></thead><tbody>
    @foreach($sites as $site)
      <tr data-instruction-site-row data-search="{{ mb_strtolower($site['name'].' '.$site['domain'].' '.($siteDetails[$site['id']]['alias'] ?? '')) }}"><td><label class="form-check"><input class="form-check-input" type="checkbox" name="sites[]" value="{{ $site['id'] }}" data-instruction-site data-old-group="{{ (int)($site['instruction_group_id'] ?? 0) }}" data-old-name="{{ $site['instruction_group_name'] ?? '' }}" data-site-name="{{ $site['name'] }}" {{ (int)$group['id'] > 0 && (int)($site['instruction_group_id'] ?? 0) === (int)$group['id'] ? 'checked' : '' }}> <strong>{{ $site['name'] }}</strong>@if(!empty($siteDetails[$site['id']]['alias'])) <a class="ms-1" href="https://{{ $siteDetails[$site['id']]['alias'] }}" target="_blank" rel="noopener" title="{{ __('instruction_groups.main_alias') }}">{{ $siteDetails[$site['id']]['alias'] }}</a>@endif @if(!empty($siteDetails[$site['id']]['langs']))<span class="badge bg-light text-dark border ms-1" title="{{ __('instruction_groups.site_languages') }}">{{ $siteDetails[$site['id']]['langs'] }}</span>@endif <small class="text-muted d-block">{{ $site['domain'] }}</small></label></td><td>{{ $site['instruction_group_name'] ?? __('instruction_groups.none') }}</td></tr>
    @endforeach
    </tbody></table></div>
    </div></div>
    <button class="btn btn-primary"><i class="bi bi-check-lg me-1"></i>{{ __('instruction_groups.save') }}</button>
  </form>
</div>
<script>
(function () {
  const form=document.querySelector('[data-instruction-editor]'); if(!form)return;
  form.querySelector('[data-instruction-search]').addEventListener('input',event=>{
    const search=event.target.value.trim().toLowerCase();form.querySelectorAll('[data-instruction-site-row]').forEach(row=>row.hidden=!row.dataset.search.includes(search));
  });
  form.querySelectorAll('[data-instruction-site]').forEach(input=>input.addEventListener('change',()=>{
    form.querySelectorAll('[data-move-for]').forEach(item=>{if(item.dataset.moveFor===input.value)item.remove();});
    if(!input.checked||input.dataset.oldGroup==='0'||input.dataset.oldGroup===form.dataset.groupId)return;
    const message=form.dataset.moveMessage.replace(':site',input.dataset.siteName).replace(':group',input.dataset.oldName);
    if(!window.confirm(message)){input.checked=false;return;}
    const confirmed=document.createElement('input');confirmed.type='hidden';confirmed.name='moves['+input.value+']';confirmed.value=input.dataset.oldGroup;confirmed.dataset.moveFor=input.value;form.appendChild(confirmed);
  }));
  // «Marcar libres» solo toca los medios a la vista que no usan otra guía: un traslado se confirma uno a uno.
  form.querySelectorAll('[data-instruction-all]').forEach(button=>button.addEventListener('click',()=>{
    const on=button.dataset.instructionAll==='1';
    form.querySelectorAll('[data-instruction-site-row]:not([hidden]) [data-instruction-site]').forEach(input=>{
      if(input.checked===on||(on&&input.dataset.oldGroup!=='0'&&input.dataset.oldGroup!==form.dataset.groupId))return;
      input.checked=on;input.dispatchEvent(new Event('change'));
    });
  }));
  const preview=form.querySelector('[data-instruction-preview]');preview.addEventListener('click',async()=>{
    const status=form.querySelector('[data-instruction-preview-status]');status.textContent='';preview.disabled=true;
    try{
      const response=await fetch('/musedock/cross-publisher/instruction-groups/preview',{method:'POST',body:new FormData(form),credentials:'same-origin'});
      const result=await response.json();if(!response.ok||typeof result.html!=='string')throw new Error(result.error||form.dataset.previewError);
      const frame=form.querySelector('[data-instruction-preview-frame]');frame.srcdoc='<!doctype html><meta charset="utf-8"><style>body{font:16px/1.6 system-ui;padding:16px;overflow-wrap:anywhere}</style>'+result.html;frame.hidden=false;
    }catch(error){status.textContent=form.dataset.previewError;}finally{preview.disabled=false;}
  });
})();
</script>
@endsection
