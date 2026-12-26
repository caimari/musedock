@extends('layouts.app')

@section('title', __('cross_publisher.common_a.queue_title').' - Cross-Publisher')

@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'queue'])
    @include('partials.alerts-sweetalert2')

    {{-- Status Tabs --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <ul class="nav nav-pills">
        <li class="nav-item"><a class="nav-link {{ $currentStatus === '' ? 'active' : '' }}" href="/musedock/cross-publisher/queue">{{ __('cross_publisher.queue.tab_all') }} <span class="badge bg-secondary">{{ array_sum($counts) }}</span></a></li>
        <li class="nav-item"><a class="nav-link {{ $currentStatus === 'pending' ? 'active' : '' }}" href="/musedock/cross-publisher/queue?status=pending">{{ __('cross_publisher.queue.tab_pending') }} <span class="badge bg-warning text-dark">{{ $counts['pending'] ?? 0 }}</span></a></li>
        <li class="nav-item"><a class="nav-link {{ $currentStatus === 'processing' ? 'active' : '' }}" href="/musedock/cross-publisher/queue?status=processing">{{ __('cross_publisher.queue.tab_processing') }} <span class="badge bg-info">{{ $counts['processing'] ?? 0 }}</span></a></li>
        <li class="nav-item"><a class="nav-link {{ $currentStatus === 'completed' ? 'active' : '' }}" href="/musedock/cross-publisher/queue?status=completed">{{ __('cross_publisher.queue.tab_completed') }} <span class="badge bg-success">{{ $counts['completed'] ?? 0 }}</span></a></li>
        <li class="nav-item"><a class="nav-link {{ $currentStatus === 'failed' ? 'active' : '' }}" href="/musedock/cross-publisher/queue?status=failed">{{ __('cross_publisher.queue.tab_failed') }} <span class="badge bg-danger">{{ $counts['failed'] ?? 0 }}</span></a></li>
    </ul>
        @if(($counts['pending'] ?? 0) > 0)
        <form method="POST" action="/musedock/cross-publisher/queue/process">
            {!! csrf_field() !!}
            <button type="submit" class="btn btn-success" onclick="return confirm({{ json_encode(__('cross_publisher.queue.process_all_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})">
                <i class="bi bi-play-fill me-1"></i>{{ __('cross_publisher.queue.process_pending', ['count' => $counts['pending'] ?? 0]) }}
            </button>
        </form>
        @endif
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><h5 class="card-title mb-0"><i class="bi bi-list-task me-2 text-primary"></i>{{ __('cross_publisher.common_a.queue_title') }} <span class="badge rounded-pill bg-light text-dark border ms-1">{{ $currentStatus === '' ? array_sum($counts) : ($counts[$currentStatus] ?? 0) }}</span></h5></div>
        <div class="card-body p-0">
            @if(empty($items))
                <div class="text-center py-5"><i class="bi bi-inbox text-muted" style="font-size:2.5rem"></i><p class="text-muted mt-2 mb-0">{{ __('cross_publisher.queue.empty') }}</p></div>
            @else
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">#</th>
                            <th>{{ __('cross_publisher.common_a.article') }}</th>
                            <th>{{ __('cross_publisher.common_a.source') }}</th>
                            <th>{{ __('cross_publisher.common_a.target') }}</th>
                            <th>{{ __('cross_publisher.queue.col_translate') }}</th>
                            <th>{{ __('cross_publisher.common_a.status') }}</th>
                            <th>{{ __('cross_publisher.common_a.date') }}</th>
                            <th class="text-end pe-3">{{ __('cross_publisher.common_a.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $item)
                        <tr>
                            <td class="ps-3 text-muted small">{{ $item->id }}</td>
                            <td class="text-truncate" style="max-width: 200px;">
                                <strong>{{ $item->post_title ?? __('cross_publisher.queue.post_number', ['id' => $item->source_post_id]) }}</strong>
                            </td>
                            <td><small>{{ $item->source_tenant_name ?? '' }}<br><span class="text-muted">{{ $item->source_domain ?? '' }}</span></small></td>
                            <td><small>{{ $item->target_tenant_name ?? '' }}<br><span class="text-muted">{{ $item->target_domain ?? '' }}</span></small></td>
                            <td>
                                @if($item->translate)
                                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">{{ strtoupper($item->target_language ?? '?') }}</span>
                                @else
                                    <span class="text-muted">{{ __('cross_publisher.common_a.no') }}</span>
                                @endif
                            </td>
                            <td>
                                @switch($item->status)
                                    @case('pending')<span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ __('cross_publisher.queue.status_pending') }}</span>@break
                                    @case('processing')<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">{{ __('cross_publisher.queue.status_processing') }}</span>@break
                                    @case('completed')<span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">{{ __('cross_publisher.queue.status_completed') }}</span>@break
                                    @case('failed')
                                        <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle" title="{{ $item->error_message }}">{{ __('cross_publisher.queue.status_failed') }}</span>
                                        @if($item->error_message)
                                            <br><small class="text-danger">{{ mb_substr($item->error_message, 0, 60) }}...</small>
                                        @endif
                                    @break
                                    @default<span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">{{ $item->status }}</span>
                                @endswitch
                            </td>
                            <td><small class="text-nowrap">{{ \CrossPublisherAdmin\Services\AdminNav::date($item->created_at) }}</small></td>
                            <td class="text-end text-nowrap pe-3">
                                @if($item->status === 'pending')
                                <form method="POST" action="/musedock/cross-publisher/queue/{{ $item->id }}/process" class="d-inline">
                                    {!! csrf_field() !!}
                                    <button type="submit" class="btn btn-sm btn-success" title="{{ __('cross_publisher.queue.process') }}"><i class="bi bi-play-fill"></i></button>
                                </form>
                                @endif
                                @if($item->status === 'failed')
                                <form method="POST" action="/musedock/cross-publisher/queue/{{ $item->id }}/retry" class="d-inline">
                                    {!! csrf_field() !!}
                                    <button type="submit" class="btn btn-sm btn-warning" title="{{ __('cross_publisher.queue.retry') }}"><i class="bi bi-arrow-clockwise"></i></button>
                                </form>
                                @endif
                                <form method="POST" action="/musedock/cross-publisher/queue/{{ $item->id }}/delete" class="d-inline" onsubmit="return confirm({{ json_encode(__('cross_publisher.queue.delete_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})">
                                    {!! csrf_field() !!}
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('cross_publisher.common_a.delete') }}"><i class="bi bi-trash"></i></button>
                                </form>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @endif
        </div>
    </div>
</div>
@endsection
