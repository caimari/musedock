@extends('layouts.app')
@section('title', 'News Aggregator')
@section('content')
@php
    $en = detectLanguage() === 'en';
    $statusLabels = $en ? ['pending' => 'Pending', 'ready' => 'Ready', 'approved' => 'Approved'] : ['pending' => 'Pendiente', 'ready' => 'Lista', 'approved' => 'Aprobada'];
    $labels = $en ? ['approve' => 'Approve', 'reject' => 'Reject', 'delete' => 'Delete'] : ['approve' => 'Aprobar', 'reject' => 'Rechazar', 'delete' => 'Borrar'];
    $actionIcons = ['approve' => 'check2', 'reject' => 'x-lg', 'delete' => 'trash3'];
    $confirmationStrings = $en ? [
        'approve' => ['singleTitle' => 'Approve this tip?', 'title' => 'Approve these tips?', 'text' => 'The selected tips will be marked as approved.', 'button' => 'Confirm approval'],
        'reject' => ['singleTitle' => 'Reject this tip?', 'title' => 'Reject these tips?', 'text' => 'The selected tips will leave the pending inbox.', 'button' => 'Confirm rejection'],
        'delete' => ['singleTitle' => 'Delete this tip?', 'title' => 'Delete these tips?', 'text' => 'The selected tips will be permanently deleted. This cannot be undone.', 'button' => 'Confirm deletion'],
        'selected' => 'Selected tips: ',
    ] : [
        'approve' => ['singleTitle' => '¿Aprobar este aviso?', 'title' => '¿Aprobar los avisos seleccionados?', 'text' => 'Los avisos seleccionados pasarán al estado aprobado.', 'button' => 'Confirmar aprobación'],
        'reject' => ['singleTitle' => '¿Rechazar este aviso?', 'title' => '¿Rechazar los avisos seleccionados?', 'text' => 'Los avisos seleccionados dejarán de aparecer en la bandeja de pendientes.', 'button' => 'Confirmar rechazo'],
        'delete' => ['singleTitle' => '¿Borrar este aviso?', 'title' => '¿Borrar los avisos seleccionados?', 'text' => 'Los avisos seleccionados se borrarán definitivamente. Esta acción no se puede deshacer.', 'button' => 'Confirmar borrado'],
        'selected' => 'Avisos seleccionados: ',
    ];
    $firstItem = $total ? (($page - 1) * 50) + 1 : 0;
    $lastItem = min($total, $page * 50);
@endphp
<div class="app-content na-panel"><div class="container-fluid">
    @include('plugins.news-aggregator._nav', ['activeTab' => 'pending', 'hideTenantSelector' => true, 'globalInbox' => true])

    <div class="na-page-heading">
        <div>
            <h1>{{ $en ? 'Global pending inbox' : 'Bandeja global de pendientes' }} <span class="na-count">{{ number_format($total, 0, $en ? '.' : ',', $en ? ',' : '.') }}</span></h1>
            <p>{{ $en ? 'Review news tips from your publications and decide which ideas to develop.' : 'Revisa los avisos de tus medios y decide qué ideas quieres desarrollar.' }}</p>
        </div>
    </div>

    <div class="card na-filter-card">
        <form method="GET" class="na-filters">
            <div class="na-filter-field">
                <label for="na-filter-tenant">{{ $en ? 'Publication' : 'Medio' }}</label>
                <select id="na-filter-tenant" name="tenant" class="form-select">
                    <option value="0">{{ $en ? 'All publications' : 'Todos los medios' }}</option>
                    @foreach($tenants as $tenant)
                    <option value="{{ $tenant->id }}" {{ $tenantId == $tenant->id ? 'selected' : '' }}>{{ $tenant->domain }}</option>
                    @endforeach
                </select>
            </div>
            <div class="na-filter-field">
                <label for="na-filter-status">{{ $en ? 'Status' : 'Estado' }}</label>
                <select id="na-filter-status" name="status" class="form-select">
                    <option value="">{{ $en ? 'All pending states' : 'Todos los estados pendientes' }}</option>
                    @foreach(['pending', 'ready', 'approved'] as $state)
                    <option {{ $status === $state ? 'selected' : '' }} value="{{ $state }}">{{ $statusLabels[$state] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="na-filter-actions">
                <button type="submit" class="btn btn-primary"><i class="bi bi-funnel" aria-hidden="true"></i>{{ $en ? 'Filter' : 'Filtrar' }}</button>
                @if($tenantId || $status)
                <a class="btn btn-outline-secondary" href="/musedock/news-aggregator/pending">{{ $en ? 'Clear' : 'Limpiar' }}</a>
                @endif
            </div>
        </form>
    </div>

    <div class="card na-inbox-card">
        <form id="pending-bulk" method="POST" action="/musedock/news-aggregator/pending/bulk" class="na-bulk-toolbar" data-confirm-news-action>
            @csrf
            <input type="hidden" name="filter_tenant" value="{{ $tenantId }}">
            <input type="hidden" name="filter_status" value="{{ $status }}">
            <input type="hidden" name="page" value="{{ $page }}">
            <div class="na-bulk-selection">
                <label class="na-checkbox-label" for="na-select-page"><input id="na-select-page" type="checkbox" {{ empty($items) ? 'disabled' : '' }}>{{ $en ? 'Select page' : 'Seleccionar página' }}</label>
                <span class="na-selection-count" aria-live="polite" data-selection-count>{{ $en ? '0 selected' : '0 seleccionados' }}</span>
            </div>
            <div class="na-actions">
                @foreach($labels as $action => $label)
                <button type="submit" class="btn na-btn-{{ $action }} {{ $action === 'delete' ? 'na-icon-button' : '' }}" name="action" value="{{ $action }}" title="{{ $label }}" aria-label="{{ $label }}" data-bulk-action disabled><i class="bi bi-{{ $actionIcons[$action] }}" aria-hidden="true"></i>@if($action !== 'delete'){{ $label }}@endif</button>
                @endforeach
            </div>
        </form>
        <div class="table-responsive">
            <table class="table na-inbox-table">
                <colgroup><col class="na-col-select"><col class="na-col-site"><col><col class="na-col-source"><col class="na-col-date"><col class="na-col-status"><col class="na-col-actions"></colgroup>
                <thead><tr><th scope="col"><span class="visually-hidden">{{ $en ? 'Select' : 'Seleccionar' }}</span></th><th scope="col">{{ $en ? 'Publication' : 'Medio' }}</th><th scope="col">{{ $en ? 'Title' : 'Título' }}</th><th scope="col">{{ $en ? 'Source' : 'Fuente' }}</th><th scope="col">{{ $en ? 'Date' : 'Fecha' }}</th><th scope="col">{{ $en ? 'Status' : 'Estado' }}</th><th scope="col">{{ $en ? 'Actions' : 'Acciones' }}</th></tr></thead>
                <tbody>
                    @forelse($items as $item)
                    @php
                        $itemTitle = $item->rewritten_title ?: $item->original_title;
                        $sourceLabel = $item->source_name ?? '';
                        if (preg_match('#^https?://#i', $sourceLabel)) $sourceLabel = parse_url($sourceLabel, PHP_URL_HOST) ?: $sourceLabel;
                        $itemDate = (new \DateTimeImmutable($item->created_at, new \DateTimeZone('UTC')))->setTimezone(new \DateTimeZone('Europe/Paris'));
                    @endphp
                    <tr>
                        <td><input aria-label="{{ ($en ? 'Select: ' : 'Seleccionar: ') . $itemTitle }}" class="pending-selection" form="pending-bulk" type="checkbox" name="selections[]" value="{{ $item->tenant_id }}:{{ $item->id }}"></td>
                        <td><a class="na-domain" href="/musedock/news-aggregator?tenant={{ $item->tenant_id }}">{{ $item->domain }}</a></td>
                        <td><a class="na-item-title" title="{{ $itemTitle }}" href="/musedock/news-aggregator/items/{{ $item->id }}?tenant={{ $item->tenant_id }}">{{ $itemTitle }}</a></td>
                        <td data-label="{{ $en ? 'Source' : 'Fuente' }}"><span class="na-source-name" title="{{ $item->source_name }}">{{ $sourceLabel }}</span></td>
                        <td class="na-date" data-label="{{ $en ? 'Date' : 'Fecha' }}"><time datetime="{{ $itemDate->format('c') }}" title="{{ $itemDate->format('d/m/Y H:i T') }}">{{ $itemDate->format($en ? 'd M Y' : 'd/m/Y') }}<small>{{ $itemDate->format('H:i') }}</small></time></td>
                        <td><span class="na-status na-status--{{ $item->status }}">{{ $statusLabels[$item->status] }}</span></td>
                        <td>
                            <form method="POST" action="/musedock/news-aggregator/pending/bulk" class="na-actions" data-confirm-news-action aria-label="{{ $en ? 'Tip actions' : 'Acciones del aviso' }}">
                                @csrf
                                <input type="hidden" name="selections[]" value="{{ $item->tenant_id }}:{{ $item->id }}">
                                <input type="hidden" name="filter_tenant" value="{{ $tenantId }}">
                                <input type="hidden" name="filter_status" value="{{ $status }}">
                                <input type="hidden" name="page" value="{{ $page }}">
                                @foreach($labels as $action => $label)
                                <button type="submit" class="btn na-btn-{{ $action }} {{ $action === 'delete' ? 'na-icon-button' : '' }}" name="action" value="{{ $action }}" title="{{ $label }}" aria-label="{{ $label }}"><i class="bi bi-{{ $actionIcons[$action] }}" aria-hidden="true"></i>@if($action !== 'delete'){{ $label }}@endif</button>
                                @endforeach
                            </form>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="na-empty"><i class="bi bi-inbox" aria-hidden="true"></i><strong>{{ $en ? 'No pending tips with these filters' : 'No hay avisos pendientes con estos filtros' }}</strong><p>{{ $en ? 'Choose another publication or status to continue reviewing.' : 'Elige otro medio o estado para seguir revisando.' }}</p></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="na-inbox-footer">
            <span>{{ $en ? 'Showing' : 'Mostrando' }} {{ $firstItem }}–{{ $lastItem }} {{ $en ? 'of' : 'de' }} {{ $total }}</span>
            <nav class="na-pagination" aria-label="{{ $en ? 'Inbox pagination' : 'Paginación de la bandeja' }}">
                @if($page > 1)
                <a class="btn btn-outline-secondary" href="?{{ http_build_query(['tenant' => $tenantId, 'status' => $status, 'page' => $page - 1]) }}"><i class="bi bi-chevron-left" aria-hidden="true"></i>{{ $en ? 'Previous' : 'Anterior' }}</a>
                @else
                <span class="btn btn-outline-secondary is-disabled" aria-disabled="true"><i class="bi bi-chevron-left" aria-hidden="true"></i>{{ $en ? 'Previous' : 'Anterior' }}</span>
                @endif
                <span class="na-page-number">{{ $en ? 'Page' : 'Página' }} {{ $page }} {{ $en ? 'of' : 'de' }} {{ $totalPages }}</span>
                @if($page < $totalPages)
                <a class="btn btn-outline-secondary" href="?{{ http_build_query(['tenant' => $tenantId, 'status' => $status, 'page' => $page + 1]) }}">{{ $en ? 'Next' : 'Siguiente' }}<i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                @else
                <span class="btn btn-outline-secondary is-disabled" aria-disabled="true">{{ $en ? 'Next' : 'Siguiente' }}<i class="bi bi-chevron-right" aria-hidden="true"></i></span>
                @endif
            </nav>
        </div>
    </div>
    <dialog class="na-confirm-dialog" id="na-confirm-action" aria-labelledby="na-confirm-title" aria-describedby="na-confirm-description">
        <div class="na-confirm-heading">
            <span class="na-confirm-icon" aria-hidden="true"><i class="bi bi-check2" data-confirm-icon></i></span>
            <button type="button" class="na-confirm-close" data-confirm-cancel aria-label="{{ $en ? 'Close' : 'Cerrar' }}"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
        </div>
        <h2 id="na-confirm-title"></h2>
        <p id="na-confirm-description"></p>
        <div class="na-confirm-summary" data-confirm-summary></div>
        <div class="na-confirm-footer">
            <button type="button" class="btn btn-outline-secondary" data-confirm-cancel>{{ $en ? 'Cancel' : 'Cancelar' }}</button>
            <button type="button" class="btn btn-primary" data-confirm-submit></button>
        </div>
    </dialog>
</div></div>
<script>
(() => {
    const selectPage = document.getElementById('na-select-page');
    const boxes = Array.from(document.querySelectorAll('.na-inbox-table .pending-selection'));
    const count = document.querySelector('[data-selection-count]');
    const update = () => {
        const selected = boxes.filter(box => box.checked).length;
        selectPage.checked = boxes.length > 0 && selected === boxes.length;
        selectPage.indeterminate = selected > 0 && selected < boxes.length;
        count.textContent = selected + '{{ $en ? ' selected' : ' seleccionados' }}';
        document.querySelectorAll('[data-bulk-action]').forEach(button => button.disabled = selected === 0);
        boxes.forEach(box => box.closest('tr').classList.toggle('is-selected', box.checked));
    };
    selectPage.addEventListener('change', () => { boxes.forEach(box => box.checked = selectPage.checked); update(); });
    boxes.forEach(box => box.addEventListener('change', update));
    update();

    const dialog = document.getElementById('na-confirm-action');
    const confirm = dialog.querySelector('[data-confirm-submit]');
    const messages = {!! json_encode($confirmationStrings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!};
    const icons = { approve: 'check2', reject: 'x-lg', delete: 'trash3' };
    let pendingForm = null;
    let pendingButton = null;
    let confirmed = false;
    document.querySelectorAll('form[data-confirm-news-action]').forEach(form => {
        form.addEventListener('submit', event => {
            if (confirmed) return;
            event.preventDefault();
            const button = event.submitter;
            const action = button?.value;
            if (!messages[action]) return;
            const selected = form.id === 'pending-bulk' ? boxes.filter(box => box.checked).length : 1;
            if (!selected) return;
            pendingForm = form;
            pendingButton = button;
            dialog.dataset.action = action;
            dialog.querySelector('#na-confirm-title').textContent = selected === 1 ? messages[action].singleTitle : messages[action].title;
            dialog.querySelector('#na-confirm-description').textContent = messages[action].text;
            dialog.querySelector('[data-confirm-summary]').textContent = selected === 1 && form.id !== 'pending-bulk'
                ? form.closest('tr').querySelector('.na-item-title').textContent.trim()
                : messages.selected + selected;
            dialog.querySelector('[data-confirm-icon]').className = 'bi bi-' + icons[action];
            confirm.textContent = messages[action].button;
            confirm.disabled = false;
            dialog.showModal();
            dialog.querySelector('[data-confirm-cancel]').focus();
        });
    });
    dialog.querySelectorAll('[data-confirm-cancel]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('click', event => {
        const bounds = dialog.getBoundingClientRect();
        if (event.target === dialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) dialog.close();
    });
    dialog.addEventListener('close', () => { pendingForm = null; pendingButton = null; });
    confirm.addEventListener('click', () => {
        if (!pendingForm || !pendingButton || confirm.disabled) return;
        const form = pendingForm;
        const button = pendingButton;
        confirm.disabled = true;
        dialog.close();
        confirmed = true;
        try { form.requestSubmit(button); }
        finally { confirmed = false; }
    });
})();
</script>
@endsection
