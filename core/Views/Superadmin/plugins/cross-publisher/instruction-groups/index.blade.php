@extends('layouts.app')
@section('title', __('instruction_groups.title').' — Cross Publisher')
@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'groups-instructions'])
  @include('partials.alerts-sweetalert2')
  <div class="card mb-4"><div class="card-body">
    <p class="mb-3">{{ __('instruction_groups.intro') }}</p>
    <div class="row g-3">
      <div class="col-md-4"><div class="border rounded p-3 h-100"><strong><span class="badge bg-primary me-1">1</span> {{ __('instruction_groups.step_guide') }}</strong><div class="small text-muted mt-1">{{ __('instruction_groups.step_guide_help') }}</div></div></div>
      <div class="col-md-4"><div class="border rounded p-3 h-100"><strong><span class="badge bg-primary me-1">2</span> {{ __('instruction_groups.step_own') }}</strong><div class="small text-muted mt-1">{{ __('instruction_groups.step_own_help') }}</div></div></div>
      <div class="col-md-4"><div class="border rounded p-3 h-100"><strong><i class="bi bi-robot me-1 text-primary"></i> {{ __('instruction_groups.step_ai') }}</strong><div class="small text-muted mt-1">{{ __('instruction_groups.step_ai_help') }}</div></div></div>
    </div>
  </div></div>
  <div class="card mb-4">
    <div class="card-header d-flex align-items-center justify-content-between gap-2">
      <h5 class="card-title mb-0"><i class="bi bi-journal-text me-2 text-primary"></i>{{ __('instruction_groups.title') }} <span class="badge rounded-pill bg-light text-dark border ms-1">{{ count($groups) }}</span></h5>
      <a class="btn btn-sm btn-primary text-nowrap" href="/musedock/cross-publisher/instruction-groups/create"><i class="bi bi-plus-lg me-1"></i>{{ __('instruction_groups.new') }}</a>
    </div>
    <div class="card-body p-0">
      <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th class="ps-3">{{ __('instruction_groups.name') }}</th><th>{{ __('instruction_groups.description') }}</th><th>{{ __('instruction_groups.state') }}</th><th class="text-center">{{ __('instruction_groups.members') }}</th><th class="text-end pe-3">{{ __('instruction_groups.actions') }}</th></tr></thead>
        <tbody>
        @forelse($groups as $group)
          <tr>
            <td class="ps-3 fw-semibold"><a href="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/edit">{{ $group['name'] }}</a></td>
            <td class="text-muted small">{{ $group['description'] }}</td>
            <td>@if((int)$group['enabled'])<span class="badge bg-success-subtle text-success border border-success-subtle"><i class="bi bi-check-circle me-1"></i>{{ __('instruction_groups.active') }}</span>@else<span class="badge bg-light text-secondary border"><i class="bi bi-pause-circle me-1"></i>{{ __('instruction_groups.inactive') }}</span>@endif</td>
            <td class="text-center"><span class="badge rounded-pill {{ (int)$group['member_count'] > 0 ? 'bg-primary' : 'bg-light text-secondary border' }}">{{ $group['member_count'] }}</span></td>
            <td class="text-end pe-3">
              <div class="d-inline-flex justify-content-end gap-1 text-nowrap">
                <a class="btn btn-sm btn-outline-primary" href="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/edit" title="{{ __('instruction_groups.edit') }}"><i class="bi bi-pencil"></i></a>
                <form method="post" action="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/duplicate">{!! csrf_field() !!}<button class="btn btn-sm btn-outline-secondary" title="{{ __('instruction_groups.duplicate') }}"><i class="bi bi-copy me-1"></i>{{ __('instruction_groups.duplicate') }}</button></form>
                <form method="post" action="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/toggle">{!! csrf_field() !!}<button class="btn btn-sm btn-outline-secondary" ><i class="bi bi-toggle-{{ (int)$group['enabled'] ? 'on' : 'off' }} me-1"></i>{{ __((int)$group['enabled'] ? 'instruction_groups.deactivate' : 'instruction_groups.activate') }}</button></form>
                <form method="post" action="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/delete" data-instruction-delete onsubmit="return confirm({{ json_encode(__('instruction_groups.delete_named', ['name' => $group['name'], 'count' => $group['member_count']]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})">{!! csrf_field() !!}<input type="hidden" name="confirmed" value="0"><button class="btn btn-sm btn-outline-danger" title="{{ __('instruction_groups.delete') }}"><i class="bi bi-trash"></i></button></form>
              </div>
            </td>
          </tr>
        @empty
          <tr><td colspan="5" class="text-center text-muted py-4">{{ __('instruction_groups.no_groups') }}</td></tr>
        @endforelse
        </tbody>
      </table></div>
    </div>
  </div>

  <div class="card mb-4">
    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
      <h5 class="card-title mb-0"><i class="bi bi-globe2 me-2 text-primary"></i>{{ __('instruction_groups.sites_title') }} <span class="badge rounded-pill bg-light text-dark border ms-1">{{ count($sites) }}</span></h5>
      <input class="form-control form-control-sm" style="max-width:260px" type="search" data-site-search aria-label="{{ __('instruction_groups.search') }}" placeholder="{{ __('instruction_groups.search') }}">
    </div>
    <div class="card-body p-0">
      <div class="table-responsive"><table class="table table-hover align-middle mb-0">
        <thead class="table-light"><tr><th class="ps-3">{{ __('instruction_groups.site') }}</th><th>{{ __('instruction_groups.current') }}</th><th>{{ __('instruction_groups.own') }}</th><th>{{ __('instruction_groups.receives') }}</th><th class="text-end pe-3">{{ __('instruction_groups.actions') }}</th></tr></thead>
        <tbody>
        @foreach($sites as $site)
          <tr data-site-row="{{ mb_strtolower($site['name'].' '.$site['domain'].' '.($siteDetails[$site['id']]['alias'] ?? '')) }}">
            <td class="ps-3"><a class="fw-semibold" href="/musedock/cross-publisher/instruction-groups/site/{{ $site['id'] }}">{{ $site['name'] }}</a> @if(!empty($siteDetails[$site['id']]['langs']))<span class="badge bg-light text-dark border ms-1" title="{{ __('instruction_groups.site_languages') }}">{{ $siteDetails[$site['id']]['langs'] }}</span>@endif<div class="small text-muted">{{ ($siteDetails[$site['id']]['alias'] ?? '') ?: $site['domain'] }}</div></td>
            <td>@if($site['guide'] === 'none')<span class="text-muted">—</span>@else<span class="badge {{ $site['guide'] === 'on' ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-light text-secondary border' }}">{{ $site['instruction_group_name'] }}{{ $site['guide'] === 'off' ? ' · '.__('instruction_groups.off') : '' }}</span>@endif</td>
            <td>@if($site['own'] === 'empty')<span class="text-muted">—</span>@else<span class="badge {{ $site['own'] === 'on' ? 'bg-success-subtle text-success border border-success-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' }}">{{ __('instruction_groups.own_'.$site['own']) }}</span>@endif</td>
            <td class="small {{ $site['receives'] === 'none' ? 'text-muted' : 'fw-semibold' }}">{{ __('instruction_groups.receives_'.$site['receives']) }}</td>
            <td class="text-end pe-3 text-nowrap"><a class="btn btn-sm btn-outline-primary" href="/musedock/cross-publisher/instruction-groups/site/{{ $site['id'] }}"><i class="bi bi-pencil me-1"></i>{{ __('instruction_groups.edit_site') }}</a> <a class="btn btn-sm btn-outline-secondary" href="/musedock/cross-publisher/instruction-groups/site/{{ $site['id'] }}#recibe" title="{{ __('mcp_instructions.receives') }}"><i class="bi bi-eye"></i></a></td>
          </tr>
        @endforeach
        </tbody>
      </table></div>
    </div>
  </div>

  @if(!empty($drafts))
  <div class="card mb-4 border-warning-subtle">
    <div class="card-header bg-warning-subtle">
      <h5 class="card-title mb-0"><i class="bi bi-file-earmark-text me-2 text-warning"></i>{{ __('instruction_groups.drafts') }} <span class="badge rounded-pill bg-warning text-dark ms-1">{{ count($drafts) }}</span></h5>
    </div>
    <div class="list-group list-group-flush">
      @foreach($drafts as $draft)
        <details class="list-group-item">
          <summary class="d-flex align-items-center gap-2" style="cursor:pointer"><i class="bi bi-chevron-right small text-muted"></i><span class="fw-semibold">{{ $draft['name'] }}</span><span class="badge bg-light text-dark border text-uppercase">{{ $draft['locale'] }}</span></summary>
          <div class="pt-3"><textarea class="form-control mb-3 font-monospace small" readonly rows="12">{{ $draft['body'] }}</textarea><form method="post" action="/musedock/cross-publisher/instruction-groups/from-draft/{{ $draft['id'] }}">{!! csrf_field() !!}<button class="btn btn-outline-primary"><i class="bi bi-plus-lg me-1"></i>{{ __('instruction_groups.from_draft') }}</button></form></div>
        </details>
      @endforeach
    </div>
  </div>
  @endif

  <details class="card"><summary class="card-header" style="cursor:pointer"><i class="bi bi-question-circle me-2"></i>{{ __('instruction_groups.help_title') }}</summary><div class="card-body"><p>{{ __('instruction_groups.help_body') }}</p><p class="mb-0">{{ __('instruction_groups.help_actions') }}</p></div></details>
</div>
<script>
document.querySelectorAll('[data-instruction-delete]').forEach(form => form.addEventListener('submit', () => {
  form.elements.confirmed.value = '1';
}));
document.querySelector('[data-site-search]').addEventListener('input', event => {
  const text = event.target.value.trim().toLowerCase();
  document.querySelectorAll('[data-site-row]').forEach(row => { row.hidden = !row.dataset.siteRow.includes(text); });
});
</script>
@endsection
