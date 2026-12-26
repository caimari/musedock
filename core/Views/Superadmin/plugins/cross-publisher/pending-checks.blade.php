@extends('layouts.app')
@section('title', __('post_sources.network_title').' — Cross Publisher')
@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'checks'])
  @if($error)<div class="alert alert-danger">{{ $error }}</div>@endif
  @if($result['urgent_count'] > 0)<div class="alert alert-warning" role="alert">{{ __('post_sources.urgent') }} ({{ $result['urgent_count'] }})</div>@endif
  <div class="card mb-4"><div class="card-body">
  <form method="get" class="row g-3">
    <div class="col-md-3"><label class="form-label" for="pending-group">{{ __('instruction_groups.publishing') }}</label><select class="form-select" name="group_id" id="pending-group"><option value="">{{ __('post_sources.all') }}</option>@foreach($groups as $group)<option value="{{ $group['id'] }}" {{ (int)($filters['group_id'] ?? 0) === (int)$group['id'] ? 'selected' : '' }}>{{ $group['name'] }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label" for="pending-site">{{ __('post_sources.site') }}</label><select class="form-select" name="site_id" id="pending-site"><option value="">{{ __('post_sources.all') }}</option>@foreach($sites as $site)@if(empty($filters['group_id']) || (int)$filters['group_id'] === (int)$site['group_id'])<option value="{{ $site['id'] }}" {{ (int)($filters['site_id'] ?? 0) === (int)$site['id'] ? 'selected' : '' }}>{{ $site['name'] }}</option>@endif
@endforeach</select></div>
    <div class="col-md-3"><label class="form-label" for="pending-status">{{ __('post_sources.status') }}</label><select class="form-select" name="status" id="pending-status"><option value="">{{ __('post_sources.all') }}</option>@foreach(['draft','scheduled','published','pending'] as $status)<option value="{{ $status }}" {{ ($filters['status'] ?? '') === $status ? 'selected' : '' }}>{{ __('post_sources.'.($status === 'pending' ? 'pending_status' : $status)) }}</option>@endforeach</select></div>
    <div class="col-md-3 align-self-end"><button class="btn btn-primary"><i class="bi bi-funnel me-1"></i>{{ __('post_sources.filter') }}</button></div>
  </form>
  </div></div>
  <div class="card mb-4">
  <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><h5 class="card-title mb-0"><i class="bi bi-patch-question me-2 text-warning"></i>{{ __('post_sources.network_title') }} <span class="badge rounded-pill bg-light text-dark border ms-1">{{ $result['total'] }}</span></h5></div>
  <div class="table-responsive"><table class="table table-striped table-hover align-middle mb-0"><thead class="table-light"><tr><th class="ps-3">{{ __('post_sources.site') }}</th><th>{{ __('post_sources.article') }}</th><th>{{ __('post_sources.status') }}</th><th>{{ __('post_sources.updated') }}</th><th>{{ __('post_sources.via') }}</th><th class="text-end pe-3">{{ __('post_sources.actions') }}</th></tr></thead><tbody>
  @forelse($result['items'] as $item)
    <tr><td class="ps-3 fw-semibold"@if($item['urgent']) style="border-left:4px solid #fcb92c"@endif>{{ $item['site_name'] }}</td><td><a href="{{ $item['edit_url'] }}" title="{{ __('post_sources.edit') }}">{{ $item['title'] }}</a></td><td><span class="badge {{ $item['urgent'] ? 'bg-warning-subtle text-warning-emphasis border border-warning-subtle' : 'bg-light text-secondary border' }}">{{ __('post_sources.'.($item['status'] === 'pending' ? 'pending_status' : $item['status'])) }}</span></td><td class="text-nowrap">{{ panel_format_datetime($item['updated_at']) }}</td><td>{{ __('post_sources.'.($item['updated_via'] === 'mcp' ? 'mcp' : 'panel')) }}</td>
      <td class="text-end text-nowrap pe-3">
        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#pending-notes-{{ $item['post_id'] }}"><i class="bi bi-journal-text"></i> {{ __('post_sources.view_notes') }}</button>
        <a class="btn btn-sm btn-outline-secondary" href="{{ $item['edit_url'] }}"><i class="bi bi-pencil"></i> {{ __('post_sources.edit') }}</a>
      </td></tr>
  @empty
    <tr><td colspan="6" class="text-center text-muted py-5"><i class="bi bi-check2-circle d-block mb-2 text-success" style="font-size:2.5rem"></i>{{ __('post_sources.empty_list') }}</td></tr>
  @endforelse
  </tbody></table></div>
  </div>
  @foreach($result['items'] as $item)
  <div class="modal fade" id="pending-notes-{{ $item['post_id'] }}" tabindex="-1" aria-labelledby="pending-notes-title-{{ $item['post_id'] }}" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
      <div class="modal-header">
        <div>
          <h5 class="modal-title" id="pending-notes-title-{{ $item['post_id'] }}">{{ $item['title'] }}</h5>
          <div class="small text-muted">{{ $item['site_name'] }} · {{ __('post_sources.'.($item['status'] === 'pending' ? 'pending_status' : $item['status'])) }} · {{ __('post_sources.notes_meta', ['date' => panel_format_datetime($item['updated_at']), 'via' => __('post_sources.'.($item['updated_via'] === 'mcp' ? 'mcp' : 'panel'))]) }}</div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('post_sources.close') }}"></button>
      </div>
      <div class="modal-body">
        <p class="small text-muted mb-2">{{ __('post_sources.notes_modal_help') }}</p>
        @if(($item['notes_html'] ?? '') !== '')
          <div class="border rounded p-3 bg-light" style="white-space:normal;overflow-wrap:anywhere">{!! $item['notes_html'] !!}</div>
        @else
          <div class="alert alert-secondary mb-0">{{ __('post_sources.notes_none') }}</div>
        @endif
      </div>
      <div class="modal-footer">
        <a class="btn btn-outline-secondary" href="{{ $item['edit_url'] }}"><i class="bi bi-pencil"></i> {{ __('post_sources.edit') }}</a>
        <form method="post" action="/musedock/cross-publisher/pending-checks/{{ $item['post_id'] }}/resolve" class="d-inline" onsubmit="return confirm({{ json_encode(__('post_sources.resolve_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})">
          @csrf
          <button class="btn btn-success"><i class="bi bi-check2-circle"></i> {{ __('post_sources.resolve') }}</button>
        </form>
      </div>
    </div></div>
  </div>
  @endforeach
  <nav aria-label="{{ __('post_sources.network_title') }}">
    @if(($filters['offset'] ?? 0) > 0)<a class="btn btn-outline-secondary" href="?{{ http_build_query(array_merge($filters,['offset'=>max(0,$filters['offset']-50)])) }}">{{ __('post_sources.previous') }}</a>@endif
    @if(($filters['offset'] ?? 0) + count($result['items']) < $result['total'])<a class="btn btn-outline-secondary" href="?{{ http_build_query(array_merge($filters,['offset'=>($filters['offset'] ?? 0)+50])) }}">{{ __('post_sources.next') }}</a>@endif
  </nav>
</div>
@endsection
