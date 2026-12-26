@extends('layouts.app')

@section('title', __('cross_publisher.relations.breadcrumb') . ' - Cross-Publisher')

@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'relations'])
    @include('partials.alerts-sweetalert2')

    {{-- Filtros --}}
    <div class="card mb-4">
        <div class="card-body py-3">
            <form class="row g-2 align-items-center">
                <div class="col-auto">
                    <select class="form-select form-select-sm" name="source_tenant_id">
                        <option value="">{{ __('cross_publisher.relations.filter_source_all') }}</option>
                        @foreach($tenants as $t)
                        <option value="{{ $t->id }}" {{ ($_GET['source_tenant_id'] ?? '') == $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-auto">
                    <select class="form-select form-select-sm" name="sync_enabled">
                        <option value="">{{ __('cross_publisher.relations.filter_sync_all') }}</option>
                        <option value="1" {{ ($_GET['sync_enabled'] ?? '') === '1' ? 'selected' : '' }}>{{ __('cross_publisher.relations.filter_sync_on') }}</option>
                        <option value="0" {{ ($_GET['sync_enabled'] ?? '') === '0' ? 'selected' : '' }}>{{ __('cross_publisher.relations.filter_sync_off') }}</option>
                    </select>
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1"></i>{{ __('cross_publisher.relations.filter') }}</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><h5 class="card-title mb-0"><i class="bi bi-diagram-3 me-2 text-primary"></i>{{ __('cross_publisher.relations.title') }} <span class="badge rounded-pill bg-light text-dark border ms-1">{{ count($relations) }}</span></h5></div>
        <div class="card-body p-0">
            @if(empty($relations))
                <div class="text-center py-5"><i class="bi bi-diagram-3 text-muted" style="font-size:2.5rem"></i><p class="text-muted mt-2 mb-0">{{ __('cross_publisher.relations.empty') }}</p></div>
            @else

            {{-- Barra de acciones masivas --}}
            {{-- El formulario va aparte: cada fila tiene los suyos y HTML no admite formularios anidados (form="bulkForm") --}}
            <form method="POST" action="/musedock/cross-publisher/relations/bulk-action" id="bulkForm">{!! csrf_field() !!}</form>

                <div class="d-flex align-items-center gap-2 px-3 py-2 bg-light border-bottom" id="bulkBar">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="selectAll">
                        <label class="form-check-label small" for="selectAll">{{ __('cross_publisher.common_b.all') }}</label>
                    </div>
                    <span class="text-muted small" id="selectedCount">{{ __('cross_publisher.relations.selected_count', ['count' => 0]) }}</span>
                    <select class="form-select form-select-sm" name="bulk_action" id="bulkAction" form="bulkForm" style="width: 200px;">
                        <option value="">{{ __('cross_publisher.relations.bulk_placeholder') }}</option>
                        <option value="sync">{{ __('cross_publisher.relations.sync_from_source') }}</option>
                        <option value="readapt">{{ __('cross_publisher.relations.action_readapt') }}</option>
                        <option value="delete">{{ __('cross_publisher.relations.bulk_delete') }}</option>
                    </select>
                    <button type="submit" class="btn btn-sm btn-primary" id="bulkSubmit" form="bulkForm" disabled>
                        <i class="bi bi-play-fill"></i> {{ __('cross_publisher.relations.run') }}
                    </button>
                </div>

                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3" style="width: 40px;"></th>
                                <th style="min-width:220px">{{ __('cross_publisher.relations.source_post') }}</th>
                                <th style="min-width:220px">{{ __('cross_publisher.relations.target_post') }}</th>
                                <th>{{ __('cross_publisher.relations.sync_column') }}</th>
                                <th>{{ __('cross_publisher.relations.last_sync') }}</th>
                                <th>{{ __('cross_publisher.common_b.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($relations as $rel)
                            <tr>
                                <td class="ps-3">
                                    <input type="checkbox" class="form-check-input row-check"
                                           name="relation_ids[]" value="{{ $rel->id }}" form="bulkForm">
                                </td>
                                <td>
                                    <strong>{{ $rel->source_title ?? __('cross_publisher.relations.post_number', ['id' => $rel->source_post_id]) }}</strong>
                                    <div class="small text-muted mt-1"><i class="bi bi-globe2 me-1"></i>{{ $rel->source_domain ?? $rel->source_tenant_name ?? '' }}</div>
                                    @if($rel->source_status ?? false)
                                    <span class="badge {{ $rel->source_status === 'published' ? 'bg-success-subtle text-success-emphasis border border-success-subtle' : 'bg-light text-secondary border' }}">{{ $rel->source_status === 'published' ? __('cross_publisher.common_b.published') : ($rel->source_status === 'draft' ? __('cross_publisher.common_b.draft') : $rel->source_status) }}</span>
                                    @endif
                                </td>
                                <td>
                                    <strong>{{ $rel->target_title ?? __('cross_publisher.relations.post_number', ['id' => $rel->target_post_id]) }}</strong>
                                    <div class="small text-muted mt-1"><i class="bi bi-globe2 me-1"></i>{{ $rel->target_domain ?? $rel->target_tenant_name ?? '' }}</div>
                                    @if($rel->target_status ?? false)
                                    <span class="badge {{ $rel->target_status === 'published' ? 'bg-success-subtle text-success-emphasis border border-success-subtle' : 'bg-light text-secondary border' }}">{{ $rel->target_status === 'published' ? __('cross_publisher.common_b.published') : ($rel->target_status === 'draft' ? __('cross_publisher.common_b.draft') : $rel->target_status) }}</span>
                                    @endif
                                </td>
                                <td>
                                    <form method="POST" action="/musedock/cross-publisher/relations/{{ $rel->id }}/toggle-sync" class="d-inline">
                                        {!! csrf_field() !!}
                                        <button type="submit" class="btn btn-sm {{ $rel->sync_enabled ? 'btn-success' : 'btn-outline-secondary' }}" title="{{ __('cross_publisher.relations.toggle_sync') }}">
                                            <i class="bi bi-{{ $rel->sync_enabled ? 'check-circle-fill' : 'circle' }}"></i>
                                            {{ $rel->sync_enabled ? __('cross_publisher.relations.sync_on') : __('cross_publisher.relations.sync_off') }}
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    @if($rel->last_synced_at)
                                        <small class="text-nowrap">{{ \CrossPublisherAdmin\Services\AdminNav::date($rel->last_synced_at) }}</small>
                                        @php
                                            $needsSync = $rel->source_updated_at && $rel->last_synced_at && $rel->source_updated_at > $rel->last_synced_at;
                                        @endphp
                                        @if($needsSync)
                                            <br><span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ __('cross_publisher.relations.outdated') }}</span>
                                        @endif
                                    @else
                                        <small class="text-muted">{{ __('cross_publisher.relations.never') }}</small>
                                    @endif
                                </td>
                                <td>
                                    <div class="btn-group btn-group-sm">
                                        {{-- Sincronizar (copiar del origen) --}}
                                        <button type="button" class="btn btn-sm btn-outline-info btn-action-sync"
                                                data-id="{{ $rel->id }}"
                                                data-title="{{ $rel->source_title ?? __('cross_publisher.relations.post_number', ['id' => $rel->source_post_id]) }}"
                                                title="{{ __('cross_publisher.relations.sync_from_source') }}">
                                            <i class="bi bi-arrow-repeat"></i>
                                        </button>

                                        {{-- Readaptar con IA --}}
                                        <button type="button" class="btn btn-sm btn-outline-success btn-action-readapt"
                                                data-id="{{ $rel->id }}"
                                                data-title="{{ $rel->source_title ?? __('cross_publisher.relations.post_number', ['id' => $rel->source_post_id]) }}"
                                                title="{{ __('cross_publisher.relations.readapt_title') }}">
                                            <i class="bi bi-stars"></i>
                                        </button>

                                        {{-- Eliminar relacion --}}
                                        <form method="POST" action="/musedock/cross-publisher/relations/{{ $rel->id }}/delete" class="d-inline" onsubmit="return confirm({{ json_encode(__('cross_publisher.relations.delete_confirm'), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }})">
                                            {!! csrf_field() !!}
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="{{ __('cross_publisher.relations.delete_title') }}">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Leyenda --}}
    <div class="mt-3 small text-muted">
        <i class="bi bi-arrow-repeat text-info"></i> {{ __('cross_publisher.relations.legend_sync') }}
        &nbsp;|&nbsp;
        <i class="bi bi-stars text-success"></i> {{ __('cross_publisher.relations.legend_readapt') }}
        &nbsp;|&nbsp;
        <i class="bi bi-trash text-danger"></i> {{ __('cross_publisher.relations.legend_delete') }}
    </div>
</div>

@push('scripts')
<script>
(function() {
    var T = {
        selectedCount: {!! json_encode(__('cross_publisher.relations.selected_count')) !!},
        yesContinue: {!! json_encode(__('cross_publisher.relations.yes_continue')) !!},
        cancel: {!! json_encode(__('cross_publisher.common_b.cancel')) !!},
        processing: {!! json_encode(__('cross_publisher.relations.processing')) !!},
        mayTakeSeconds: {!! json_encode(__('cross_publisher.relations.may_take_seconds')) !!},
        elapsed: {!! json_encode(__('cross_publisher.relations.elapsed')) !!},
        sessionExpired: {!! json_encode(__('cross_publisher.relations.session_expired')) !!},
        sessionOrServer: {!! json_encode(__('cross_publisher.relations.session_or_server_error')) !!},
        done: {!! json_encode(__('cross_publisher.relations.done')) !!},
        error: {!! json_encode(__('cross_publisher.common_b.error')) !!},
        unknownError: {!! json_encode(__('cross_publisher.relations.unknown_error')) !!},
        connectionError: {!! json_encode(__('cross_publisher.relations.connection_error')) !!},
        couldNotComplete: {!! json_encode(__('cross_publisher.relations.could_not_complete')) !!},
        sync: {!! json_encode(__('cross_publisher.relations.action_sync')) !!},
        syncConfirm: {!! json_encode(__('cross_publisher.relations.sync_confirm')) !!},
        readapt: {!! json_encode(__('cross_publisher.relations.action_readapt')) !!},
        readaptConfirm: {!! json_encode(__('cross_publisher.relations.readapt_confirm')) !!},
        delete: {!! json_encode(__('cross_publisher.relations.action_delete')) !!},
        bulkSyncConfirm: {!! json_encode(__('cross_publisher.relations.bulk_sync_confirm')) !!},
        bulkReadaptConfirm: {!! json_encode(__('cross_publisher.relations.bulk_readapt_confirm')) !!},
        bulkDeleteConfirm: {!! json_encode(__('cross_publisher.relations.bulk_delete_confirm')) !!},
        deleteRelations: {!! json_encode(__('cross_publisher.relations.bulk_delete')) !!},
        yesDelete: {!! json_encode(__('cross_publisher.relations.yes_delete')) !!},
        bulkTitle: {!! json_encode(__('cross_publisher.relations.bulk_title')) !!},
        processingCount: {!! json_encode(__('cross_publisher.relations.processing_count')) !!},
        mayTakeMinutes: {!! json_encode(__('cross_publisher.relations.may_take_minutes')) !!},
        partialResult: {!! json_encode(__('cross_publisher.relations.partial_result')) !!}
    };
    function escapeHtml(text) {
        var div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    var csrfEl = document.querySelector('input[name="_csrf"]') || document.querySelector('input[name="_token"]');
    var csrfToken = csrfEl ? csrfEl.value : '';

    // ═══════════════════════════════════════
    // Checkboxes y seleccion masiva
    // ═══════════════════════════════════════
    var selectAll = document.getElementById('selectAll');
    var rowChecks = document.querySelectorAll('.row-check');
    var selectedCount = document.getElementById('selectedCount');
    var bulkAction = document.getElementById('bulkAction');
    var bulkSubmit = document.getElementById('bulkSubmit');

    function updateCount() {
        var checked = document.querySelectorAll('.row-check:checked').length;
        selectedCount.textContent = T.selectedCount.replace(':count', checked);
        bulkSubmit.disabled = (checked === 0 || !bulkAction.value);
    }

    if (selectAll) {
        selectAll.addEventListener('change', function() {
            rowChecks.forEach(function(cb) { cb.checked = selectAll.checked; });
            updateCount();
        });
    }

    rowChecks.forEach(function(cb) {
        cb.addEventListener('change', function() {
            var allChecked = document.querySelectorAll('.row-check:checked').length === rowChecks.length;
            if (selectAll) selectAll.checked = allChecked;
            updateCount();
        });
    });

    if (bulkAction) {
        bulkAction.addEventListener('change', updateCount);
    }

    // ═══════════════════════════════════════
    // AJAX con SweetAlert2 - Accion individual
    // ═══════════════════════════════════════
    function doAction(url, actionLabel, confirmMsg, iconType) {
        Swal.fire({
            title: actionLabel,
            text: confirmMsg,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: T.yesContinue,
            cancelButtonText: T.cancel,
            confirmButtonColor: '#198754'
        }).then(function(result) {
            if (!result.isConfirmed) return;

            // Mostrar modal de procesando con spinner CSS inline
            Swal.fire({
                title: actionLabel,
                html: '<style>'
                    + '@keyframes swal-spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }'
                    + '</style>'
                    + '<div style="display:flex;flex-direction:column;align-items:center;padding:10px 0;">'
                    + '<div style="width:56px;height:56px;border:5px solid #e9ecef;border-top:5px solid #0d6efd;border-radius:50%;animation:swal-spin 1s linear infinite;margin-bottom:20px;"></div>'
                    + '<p style="margin:0 0 5px;font-size:16px;">' + escapeHtml(T.processing) + '</p>'
                    + '<small style="color:#6c757d;">' + escapeHtml(T.mayTakeSeconds) + '</small>'
                    + '<div id="swal-timer" style="margin-top:10px;color:#6c757d;font-size:13px;">' + escapeHtml(T.elapsed.replace(':seconds', 0)) + '</div>'
                    + '</div>',
                allowOutsideClick: false,
                allowEscapeKey: false,
                showConfirmButton: false,
                didOpen: function() {
                    var startTime = Date.now();
                    var interval = setInterval(function() {
                        var elapsed = Math.floor((Date.now() - startTime) / 1000);
                        var el = document.getElementById('swal-timer');
                        if (el) {
                            el.textContent = T.elapsed.replace(':seconds', elapsed);
                        } else {
                            clearInterval(interval);
                        }
                    }, 1000);
                    Swal.getHtmlContainer().dataset.interval = interval;
                }
            });

            // Peticion AJAX
            fetch(url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-CSRF-TOKEN': csrfToken
                },
                body: '_csrf=' + encodeURIComponent(csrfToken)
            })
            .then(function(response) {
                if (!response.ok && response.status === 419) {
                    throw new Error(T.sessionExpired);
                }
                var contentType = response.headers.get('content-type') || '';
                if (contentType.indexOf('application/json') === -1) {
                    throw new Error(T.sessionOrServer);
                }
                return response.json();
            })
            .then(function(data) {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: T.done,
                        text: data.message,
                        confirmButtonColor: '#198754'
                    }).then(function() {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: T.error,
                        text: data.message || data.error || T.unknownError,
                        confirmButtonColor: '#dc3545'
                    });
                }
            })
            .catch(function(err) {
                Swal.fire({
                    icon: 'error',
                    title: T.connectionError,
                    text: T.couldNotComplete.replace(':error', err.message),
                    confirmButtonColor: '#dc3545'
                });
            });
        });
    }

    // Boton Sincronizar individual
    document.querySelectorAll('.btn-action-sync').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = this.dataset.id;
            var title = this.dataset.title;
            doAction(
                '/musedock/cross-publisher/relations/' + id + '/resync',
                T.sync,
                T.syncConfirm.replace(':title', title),
                'info'
            );
        });
    });

    // Boton Readaptar individual
    document.querySelectorAll('.btn-action-readapt').forEach(function(btn) {
        btn.addEventListener('click', function() {
            var id = this.dataset.id;
            var title = this.dataset.title;
            doAction(
                '/musedock/cross-publisher/relations/' + id + '/readapt',
                T.readapt,
                T.readaptConfirm.replace(':title', title),
                'warning'
            );
        });
    });

    // ═══════════════════════════════════════
    // AJAX con SweetAlert2 - Accion masiva
    // ═══════════════════════════════════════
    if (bulkSubmit) {
        bulkSubmit.addEventListener('click', function(e) {
            e.preventDefault();
            var action = bulkAction.value;
            var checkedBoxes = document.querySelectorAll('.row-check:checked');
            var count = checkedBoxes.length;

            if (!action || count === 0) return;

            var actionLabels = {
                'sync': T.sync,
                'readapt': T.readapt,
                'delete': T.delete
            };
            var confirmMsgs = {
                'sync': T.bulkSyncConfirm.replace(':count', count),
                'readapt': T.bulkReadaptConfirm.replace(':count', count),
                'delete': T.bulkDeleteConfirm.replace(':count', count)
            };
            var label = actionLabels[action] || action;
            var msg = confirmMsgs[action] || '';

            // Para delete usamos confirm simple y form submit normal
            if (action === 'delete') {
                Swal.fire({
                    title: T.deleteRelations,
                    text: msg,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: T.yesDelete,
                    cancelButtonText: T.cancel,
                    confirmButtonColor: '#dc3545'
                }).then(function(result) {
                    if (result.isConfirmed) {
                        document.getElementById('bulkForm').submit();
                    }
                });
                return;
            }

            // Para sync/readapt usamos AJAX
            Swal.fire({
                title: T.bulkTitle.replace(':action', label),
                text: msg,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: T.yesContinue,
                cancelButtonText: T.cancel,
                confirmButtonColor: '#198754'
            }).then(function(result) {
                if (!result.isConfirmed) return;

                // Mostrar modal de procesando con spinner CSS inline
                Swal.fire({
                    title: T.bulkTitle.replace(':action', label),
                    html: '<style>'
                        + '@keyframes swal-spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }'
                        + '</style>'
                        + '<div style="display:flex;flex-direction:column;align-items:center;padding:10px 0;">'
                        + '<div style="width:56px;height:56px;border:5px solid #e9ecef;border-top:5px solid #0d6efd;border-radius:50%;animation:swal-spin 1s linear infinite;margin-bottom:20px;"></div>'
                        + '<p style="margin:0 0 5px;font-size:16px;">' + escapeHtml(T.processingCount.replace(':count', count)) + '</p>'
                        + '<small style="color:#6c757d;">' + escapeHtml(T.mayTakeMinutes) + '</small>'
                        + '<div id="swal-timer" style="margin-top:10px;color:#6c757d;font-size:13px;">' + escapeHtml(T.elapsed.replace(':seconds', 0)) + '</div>'
                        + '</div>',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: function() {
                        var startTime = Date.now();
                        setInterval(function() {
                            var elapsed = Math.floor((Date.now() - startTime) / 1000);
                            var el = document.getElementById('swal-timer');
                            if (el) el.textContent = T.elapsed.replace(':seconds', elapsed);
                        }, 1000);
                    }
                });

                // Construir body con los IDs seleccionados
                var params = '_csrf=' + encodeURIComponent(csrfToken);
                params += '&bulk_action=' + encodeURIComponent(action);
                checkedBoxes.forEach(function(cb) {
                    params += '&relation_ids[]=' + encodeURIComponent(cb.value);
                });

                fetch('/musedock/cross-publisher/relations/bulk-action', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-CSRF-TOKEN': csrfToken
                    },
                    body: params
                })
                .then(function(response) {
                    if (!response.ok && response.status === 419) {
                        throw new Error(T.sessionExpired);
                    }
                    var contentType = response.headers.get('content-type') || '';
                    if (contentType.indexOf('application/json') === -1) {
                        throw new Error(T.sessionOrServer);
                    }
                    return response.json();
                })
                .then(function(data) {
                    if (data.success) {
                        Swal.fire({
                            icon: 'success',
                            title: T.done,
                            text: data.message,
                            confirmButtonColor: '#198754'
                        }).then(function() {
                            location.reload();
                        });
                    } else {
                        Swal.fire({
                            icon: 'warning',
                            title: T.partialResult,
                            text: data.message,
                            confirmButtonColor: '#ffc107'
                        }).then(function() {
                            location.reload();
                        });
                    }
                })
                .catch(function(err) {
                    Swal.fire({
                        icon: 'error',
                        title: T.connectionError,
                        text: T.couldNotComplete.replace(':error', err.message),
                        confirmButtonColor: '#dc3545'
                    });
                });
            });
        });
    }
})();
</script>
@endpush
@endsection
