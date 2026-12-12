@extends('layouts.app')

@section('title', __('instruction_groups.publishing').' — Cross Publisher')

@section('content')
<div class="container-fluid px-4 pt-3"><p>{{ __('instruction_groups.publishing_intro') }}</p><a href="/musedock/cross-publisher/instruction-groups">{{ __('instruction_groups.title') }}</a></div>
<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1"><i class="bi bi-collection me-2"></i>{{ __('instruction_groups.publishing') }}</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="/musedock/cross-publisher">Cross-Publisher</a></li>
                    <li class="breadcrumb-item active">{{ __('instruction_groups.publishing') }}</li>
                </ol>
            </nav>
        </div>
        <a href="/musedock/cross-publisher/groups/create" class="btn btn-primary">
            <i class="bi bi-plus-lg me-1"></i>{{ __('instruction_groups.new_publishing') }}
        </a>
    </div>

    @include('partials.alerts-sweetalert2')

    <div class="card">
        <div class="card-body">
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
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th>{{ __('instruction_groups.name') }}</th>
                                <th>{{ __('instruction_groups.description') }}</th>
                                <th>{{ __('instruction_groups.language') }}</th>
                                <th>{{ __('instruction_groups.members') }}</th>
                                <th>{{ __('instruction_groups.auto_sync') }}</th>
                                <th width="150">{{ __('instruction_groups.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($groups as $group)
                            <tr>
                                <td>
                                    <strong>{{ $group->name }}</strong>
                                </td>
                                <td class="text-muted">{{ $group->description ? mb_substr($group->description, 0, 80) . (mb_strlen($group->description) > 80 ? '...' : '') : '-' }}</td>
                                <td><span class="badge bg-secondary">{{ strtoupper($group->default_language ?? 'es') }}</span></td>
                                <td><span class="badge bg-primary">{{ $group->member_count ?? 0 }}</span> tenants</td>
                                <td>
                                    @if($group->auto_sync_enabled)
                                        <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i>{{ __('instruction_groups.active') }}</span>
                                    @else
                                        <span class="badge bg-light text-muted">{{ __('instruction_groups.inactive') }}</span>
                                    @endif
                                </td>
                                <td>
                                    <a href="/musedock/cross-publisher/groups/{{ $group->id }}/edit" class="btn btn-sm btn-outline-primary" title="{{ __('instruction_groups.edit_publishing') }}">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <form method="POST" action="/musedock/cross-publisher/groups/{{ $group->id }}/delete" class="d-inline" data-confirm="{{ __('instruction_groups.publishing_delete') }}" onsubmit="return confirm(this.dataset.confirm)">
                                        {!! csrf_field() !!}
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('instruction_groups.delete') }}">
                                            <i class="bi bi-trash"></i>
                                        </button>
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
