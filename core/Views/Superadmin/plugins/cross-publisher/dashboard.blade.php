@extends('layouts.app')

@section('title', __('cross_publisher.dashboard.page_title'))

@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'dashboard'])
    @include('partials.alerts-sweetalert2')

    {{-- Stats Cards --}}
    <div class="row mb-4">
        <div class="col-6 col-xl-3 mb-3 mb-xl-0">
            <div class="card h-100 mb-0">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="bg-warning-subtle rounded-3 d-flex align-items-center justify-content-center" style="width:52px;height:52px;">
                                <i class="bi bi-clock-history text-warning" style="font-size: 1.5rem;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h2 class="mb-0">{{ $pendingCount }}</h2>
                            <p class="text-muted mb-0 small">{{ __('cross_publisher.dashboard.stat_queued') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3 mb-3 mb-xl-0">
            <div class="card h-100 mb-0">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="bg-success-subtle rounded-3 d-flex align-items-center justify-content-center" style="width:52px;height:52px;">
                                <i class="bi bi-check-circle text-success" style="font-size: 1.5rem;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h2 class="mb-0">{{ $publishedToday }}</h2>
                            <p class="text-muted mb-0 small">{{ __('cross_publisher.dashboard.stat_published_today') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3 mb-3 mb-xl-0">
            <div class="card h-100 mb-0">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="bg-info-subtle rounded-3 d-flex align-items-center justify-content-center" style="width:52px;height:52px;">
                                <i class="bi bi-link-45deg text-info" style="font-size: 1.5rem;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h2 class="mb-0">{{ $totalRelations }}</h2>
                            <p class="text-muted mb-0 small">{{ __('cross_publisher.dashboard.stat_relations') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3 mb-3 mb-xl-0">
            <div class="card h-100 mb-0">
                <div class="card-body">
                    <div class="d-flex align-items-center">
                        <div class="flex-shrink-0">
                            <div class="bg-primary-subtle rounded-3 d-flex align-items-center justify-content-center" style="width:52px;height:52px;">
                                <i class="bi bi-cpu text-primary" style="font-size: 1.5rem;"></i>
                            </div>
                        </div>
                        <div class="flex-grow-1 ms-3">
                            <h2 class="mb-0">{{ number_format($tokensToday) }}</h2>
                            <p class="text-muted mb-0 small">{{ __('cross_publisher.dashboard.stat_tokens_today') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        {{-- Recent Activity --}}
        <div class="col-12 mb-4">
            <div class="card h-100">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><h5 class="card-title mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>{{ __('cross_publisher.dashboard.recent_activity') }}</h5>
                    <div class="d-flex gap-2">
                        @if(!empty($activityHidden))
                        <form method="POST" action="/musedock/cross-publisher/activity">{!! csrf_field() !!}<input type="hidden" name="mode" value="show"><button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-counterclockwise me-1"></i>{{ __('cross_publisher.dashboard.activity_show') }}</button></form>
                        @endif
                        @if(!empty($recentLogs))
                        <form method="POST" action="/musedock/cross-publisher/activity" onsubmit="return confirm({{ json_encode(__('cross_publisher.dashboard.activity_clear_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})">{!! csrf_field() !!}<input type="hidden" name="mode" value="hide"><button type="submit" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eraser me-1"></i>{{ __('cross_publisher.dashboard.activity_clear') }}</button></form>
                        @endif
                    </div>
                </div>
                <div class="card-body p-0">
                    @if(empty($recentLogs))
                        <div class="text-center py-5">
                            <i class="bi bi-clock-history text-muted" style="font-size:2.5rem"></i><p class="text-muted mt-2 mb-0">{{ __(!empty($activityHidden) ? 'cross_publisher.dashboard.activity_empty_cleared' : 'cross_publisher.dashboard.no_activity') }}</p>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-striped table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>{{ __('cross_publisher.dashboard.col_action') }}</th>
                                        <th>{{ __('cross_publisher.dashboard.col_original') }}</th>
                                        <th>{{ __('cross_publisher.dashboard.col_created') }}</th>
                                        <th>{{ __('cross_publisher.common_a.status') }}</th>
                                        <th>{{ __('cross_publisher.common_a.date') }}</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($recentLogs as $log)
                                    <tr>
                                        <td>
                                            @switch($log->action)
                                                @case('publish')
                                                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">{{ __('cross_publisher.dashboard.action_publish') }}</span>
                                                    @break
                                                @case('sync')
                                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">{{ __('cross_publisher.dashboard.action_sync') }}</span>
                                                    @break
                                                @case('translate')
                                                    <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">{{ __('cross_publisher.dashboard.action_translate') }}</span>
                                                    @break
                                                @case('readapt')
                                                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">{{ __('cross_publisher.relations.action_readapt') }}</span>
                                                    @break
                                                @case('editorial_summary')
                                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ __('cross_publisher.dashboard.action_summary') }}</span>
                                                    @break
                                                @default
                                                    <span class="badge bg-light text-dark">{{ $log->action }}</span>
                                            @endswitch
                                        </td>
                                        <td style="min-width:240px">
                                            @if(!empty($log->source_url))<a class="fw-semibold" href="{{ $log->source_url }}" target="_blank" rel="noopener">{{ $log->post_title }}</a>@else<span class="{{ $log->post_title ? '' : 'text-muted' }}">{{ $log->post_title ?? '-' }}</span>@endif
                                            <div class="small text-muted"><i class="bi bi-globe2 me-1"></i>{{ $log->source_domain ?? '-' }}</div>
                                        </td>
                                        <td style="min-width:240px">
                                            @if(!empty($log->target_url))<a class="fw-semibold" href="{{ $log->target_url }}" target="_blank" rel="noopener">{{ $log->target_title }}</a>@else<span class="{{ $log->target_title ? '' : 'text-muted' }}">{{ $log->target_title ?? __($log->status === 'success' ? 'cross_publisher.dashboard.created_gone' : 'cross_publisher.dashboard.created_none') }}</span>@endif
                                            <div class="small text-muted"><i class="bi bi-globe2 me-1"></i>{{ $log->target_domain ?? '-' }} @if($log->target_title !== null && $log->target_status !== 'published')<span class="badge bg-light text-secondary border ms-1">{{ __('cross_publisher.common_b.draft') }}</span>@endif</div>
                                        </td>
                                        <td>
                                            @if($log->status === 'success')
                                                <i class="bi bi-check-circle text-success"></i>
                                            @else
                                                <i class="bi bi-x-circle text-danger" title="{{ $log->error_message }}"></i>
                                            @endif
                                        </td>
                                        <td class="text-nowrap"><small class="text-muted">{{ \CrossPublisherAdmin\Services\AdminNav::date($log->created_at) }}</small></td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
