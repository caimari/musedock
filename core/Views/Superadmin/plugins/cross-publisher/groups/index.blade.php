@extends('layouts.app')

@section('title', __('instruction_groups.publishing').' — Cross Publisher')

@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'groups-publishing'])
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <p class="text-muted mb-0">{{ __('instruction_groups.publishing_intro') }}</p>
        <a href="/musedock/cross-publisher/groups/create" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>{{ __('instruction_groups.new_publishing') }}
        </a>
    </div>

    @include('partials.alerts-sweetalert2')

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><h5 class="card-title mb-0"><i class="bi bi-collection me-2 text-primary"></i>{{ __('instruction_groups.publishing') }} <span class="badge rounded-pill bg-light text-dark border ms-1">{{ count($groups) }}</span></h5></div>
        <div class="card-body p-0">
            @if(empty($groups))
                <div class="text-center py-5">
                    <i class="bi bi-collection text-muted" style="font-size: 3rem;"></i>
                    <p class="text-muted mt-3">{{ __('instruction_groups.publishing_empty') }}</p>
                    <a href="/musedock/cross-publisher/groups/create" class="btn btn-outline-primary">
                        <i class="bi bi-plus-lg me-1"></i>{{ __('instruction_groups.first_publishing') }}
                    </a>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">{{ __('instruction_groups.name') }}</th>
                                <th>{{ __('instruction_groups.description') }}</th>
                                <th>{{ __('instruction_groups.language') }}</th>
                                <th>{{ __('instruction_groups.members') }}</th>
                                <th>{{ __('instruction_groups.auto_sync') }}</th>
                                <th class="text-end pe-3" width="150">{{ __('instruction_groups.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($groups as $group)
                            <tr>
                                <td class="ps-3">
                                    <a class="fw-semibold" href="/musedock/cross-publisher/groups/{{ $group->id }}/edit">{{ $group->name }}</a>
                                </td>
                                <td class="text-muted">{{ $group->description ? mb_substr($group->description, 0, 80) . (mb_strlen($group->description) > 80 ? '...' : '') : '-' }}</td>
                                <td><span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle">{{ strtoupper($group->default_language ?? 'es') }}</span></td>
                                <td><span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">{{ $group->member_count ?? 0 }}</span> {{ __('cross_publisher.groups.sites_suffix') }}</td>
                                <td>
                                    @if($group->auto_sync_enabled)
                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle"><i class="bi bi-check-circle me-1"></i>{{ __('instruction_groups.active') }}</span>
                                    @else
                                        <span class="badge bg-light text-secondary border">{{ __('instruction_groups.inactive') }}</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap pe-3">
                                    <a href="/musedock/cross-publisher/groups/{{ $group->id }}/edit" class="btn btn-sm btn-outline-primary" title="{{ __('instruction_groups.edit_publishing') }}">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    @if((int)($group->member_count ?? 0) > 0)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" title="{{ __('instruction_groups.publishing_delete_blocked_short') }}" onclick="alert({{ json_encode(__('instruction_groups.publishing_delete_blocked', ['name' => $group->name, 'count' => $group->member_count]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                    @else
                                    <form method="POST" action="/musedock/cross-publisher/groups/{{ $group->id }}/delete" class="d-inline" onsubmit="return confirm({{ json_encode(__('instruction_groups.publishing_delete_named', ['name' => $group->name]), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})">
                                        {!! csrf_field() !!}
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('instruction_groups.delete') }}">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                    @endif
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
