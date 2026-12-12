@extends('layouts.app')
@section('title', __('post_sources.network_title').' — Cross Publisher')
@section('content')
<div class="container-fluid p-4">
  <h1 class="h3">{{ __('post_sources.network_title') }}</h1>
  @if($error)<div class="alert alert-danger">{{ $error }}</div>@endif
  @if($result['urgent_count'] > 0)<div class="alert alert-warning" role="alert">{{ __('post_sources.urgent') }} ({{ $result['urgent_count'] }})</div>@endif
  <form method="get" class="row g-2 mb-3">
    <div class="col-md-3"><label class="form-label" for="pending-group">{{ __('instruction_groups.publishing') }}</label><select class="form-select" name="group_id" id="pending-group"><option value="">{{ __('post_sources.all') }}</option>@foreach($groups as $group)<option value="{{ $group['id'] }}" {{ (int)($filters['group_id'] ?? 0) === (int)$group['id'] ? 'selected' : '' }}>{{ $group['name'] }}</option>@endforeach</select></div>
    <div class="col-md-3"><label class="form-label" for="pending-site">{{ __('post_sources.site') }}</label><select class="form-select" name="site_id" id="pending-site"><option value="">{{ __('post_sources.all') }}</option>@foreach($sites as $site)@if(empty($filters['group_id']) || (int)$filters['group_id'] === (int)$site['group_id'])<option value="{{ $site['id'] }}" {{ (int)($filters['site_id'] ?? 0) === (int)$site['id'] ? 'selected' : '' }}>{{ $site['name'] }}</option>@endif
@endforeach</select></div>
    <div class="col-md-3"><label class="form-label" for="pending-status">{{ __('post_sources.status') }}</label><select class="form-select" name="status" id="pending-status"><option value="">{{ __('post_sources.all') }}</option>@foreach(['draft','scheduled','published','pending'] as $status)<option value="{{ $status }}" {{ ($filters['status'] ?? '') === $status ? 'selected' : '' }}>{{ __('post_sources.'.($status === 'pending' ? 'pending_status' : $status)) }}</option>@endforeach</select></div>
    <div class="col-md-3 align-self-end"><button class="btn btn-primary">{{ __('post_sources.filter') }}</button></div>
  </form>
  <p>{{ __('post_sources.count',['count'=>$result['total']]) }}</p>
  <div class="table-responsive"><table class="table table-striped align-middle"><thead><tr><th>{{ __('post_sources.site') }}</th><th>{{ __('post_sources.article') }}</th><th>{{ __('post_sources.status') }}</th><th>{{ __('post_sources.updated') }}</th><th>{{ __('post_sources.via') }}</th></tr></thead><tbody>
  @forelse($result['items'] as $item)
    <tr class="{{ $item['urgent'] ? 'table-warning' : '' }}"><td>{{ $item['site_name'] }}</td><td><a href="{{ $item['edit_url'] }}" title="{{ __('post_sources.edit') }}">{{ $item['title'] }}</a></td><td>{{ __('post_sources.'.($item['status'] === 'pending' ? 'pending_status' : $item['status'])) }}</td><td>{{ $item['updated_at'] }}</td><td>{{ __('post_sources.'.($item['updated_via'] === 'mcp' ? 'mcp' : 'panel')) }}</td></tr>
  @empty
    <tr><td colspan="5">{{ __('post_sources.empty_list') }}</td></tr>
  @endforelse
  </tbody></table></div>
  <nav aria-label="{{ __('post_sources.network_title') }}">
    @if(($filters['offset'] ?? 0) > 0)<a class="btn btn-outline-secondary" href="?{{ http_build_query(array_merge($filters,['offset'=>max(0,$filters['offset']-50)])) }}">{{ __('post_sources.previous') }}</a>@endif
    @if(($filters['offset'] ?? 0) + count($result['items']) < $result['total'])<a class="btn btn-outline-secondary" href="?{{ http_build_query(array_merge($filters,['offset'=>($filters['offset'] ?? 0)+50])) }}">{{ __('post_sources.next') }}</a>@endif
  </nav>
</div>
@endsection
