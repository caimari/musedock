@extends('layouts.app')

@section('title', __('instruction_groups.edit_publishing').': '.$group->name.' — Cross Publisher')

@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'groups-publishing', 'cpPage' => $group->name])
    @include('partials.alerts-sweetalert2')

    <form method="POST" action="/musedock/cross-publisher/groups/{{ $group->id }}/update" id="groupForm">
        {!! csrf_field() !!}
        <input type="hidden" name="confirmed_removals" id="confirmedRemovals" value="">
        @if(!empty($clientMembers))
        <div class="alert alert-warning p-3" role="alert">
            <p class="mb-2"><i class="bi bi-person-lock me-1"></i>{{ __('instruction_groups.client_members', ['names' => implode(', ', array_column($clientMembers, 'name'))]) }}</p>
            <label class="form-check mb-0"><input class="form-check-input" type="checkbox" name="remove_clients" value="1"> {{ __('instruction_groups.client_members_remove') }}</label>
        </div>
        @endif
        <div class="row">
            <div class="col-lg-6">
                <div class="card mb-4">
                    <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-collection me-2 text-primary"></i>{{ __('instruction_groups.publishing_data') }}</h5></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="name" class="form-label">{{ __('instruction_groups.name') }} <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" value="{{ $group->name }}" required>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">{{ __('instruction_groups.description') }}</label>
                            <textarea class="form-control" id="description" name="description" rows="3">{{ $group->description }}</textarea>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="card-title mb-0"><i class="bi bi-globe2 me-2 text-primary"></i>{{ __('instruction_groups.members') }} <span class="badge rounded-pill bg-light text-dark border ms-1" id="membersCount">{{ count((array)$members) }}</span></h5>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small">{{ __('instruction_groups.publishing_intro') }}</p>
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <button type="button" class="btn btn-sm btn-outline-primary" data-members-all="1"><i class="bi bi-check2-square me-1"></i>{{ __('instruction_groups.select_all') }}</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-members-all="0"><i class="bi bi-square me-1"></i>{{ __('instruction_groups.select_none') }}</button>
                        </div>
                        <div style="max-height: 400px; overflow-y: auto;">
                            @foreach($availableTenants as $tenant)
                            <div class="form-check py-2 mb-0 border-bottom">
                                <input class="form-check-input" type="checkbox" name="members[]" value="{{ $tenant->id }}" data-name="{{ $tenant->name }}" data-member="{{ in_array($tenant->id, array_column((array)$members, 'id')) ? '1' : '0' }}" id="tenant_{{ $tenant->id }}"
                                    {{ in_array($tenant->id, array_column((array)$members, 'id')) ? 'checked' : '' }}>
                                <label class="form-check-label" for="tenant_{{ $tenant->id }}">
                                    <strong>{{ $tenant->name }}</strong>
                                    @if(!empty($siteDetails[$tenant->id]['alias']))
                                    <a class="ms-1" href="https://{{ $siteDetails[$tenant->id]['alias'] }}" target="_blank" rel="noopener" title="{{ __('instruction_groups.main_alias') }}">{{ $siteDetails[$tenant->id]['alias'] }}</a>
                                    @endif
                                    @if(!empty($siteDetails[$tenant->id]['langs']))<span class="badge bg-light text-dark border ms-1" title="{{ __('instruction_groups.site_languages') }}">{{ $siteDetails[$tenant->id]['langs'] }}</span>@endif
                                    <small class="text-muted d-block">{{ $tenant->domain }}</small>
                                </label>
                            </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg me-1"></i>{{ __('instruction_groups.save') }}
            </button>
            <a href="/musedock/cross-publisher/groups" class="btn btn-outline-secondary">{{ __('instruction_groups.cancel') }}</a>
        </div>
    </form>
</div>

<script>
(function () {
    var form = document.getElementById('groupForm');
    var field = document.getElementById('confirmedRemovals');
    var texts = {
        title: {!! json_encode(__('instruction_groups.members_remove_title'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!},
        one: {!! json_encode(__('instruction_groups.members_remove_one'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!},
        many: {!! json_encode(__('instruction_groups.members_remove_many'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!},
        button: {!! json_encode(__('instruction_groups.members_remove_button'), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}
    };
    var asking = false;
    var boxes = form.querySelectorAll('input[name="members[]"]');
    var count = document.getElementById('membersCount');
    function refresh() { count.textContent = Array.prototype.filter.call(boxes, function (c) { return c.checked; }).length; }
    form.addEventListener('change', function (e) { if (e.target.name === 'members[]') { refresh(); } });
    form.querySelectorAll('[data-members-all]').forEach(function (b) {
        b.addEventListener('click', function () {
            boxes.forEach(function (c) { c.checked = b.dataset.membersAll === '1'; });
            refresh();
        });
    });
    refresh();
    form.addEventListener('submit', function (e) {
        // Se comprueba en cada envío: medios que estaban en el grupo y ahora están desmarcados
        var out = Array.prototype.filter.call(form.querySelectorAll('input[name="members[]"][data-member="1"]'), function (c) { return !c.checked; });
        var ids = out.map(function (c) { return c.value; }).join(',');
        if (!out.length) { field.value = ''; return; }
        if (field.value === ids) { return; }
        e.preventDefault();
        if (asking) { return; }
        asking = true;
        var names = out.map(function (c) { return c.dataset.name; }).join(', ');
        var msg = (out.length === 1 ? texts.one : texts.many).split('[count]').join(out.length).split('[names]').join(names);
        var ask = window.mdConfirm
            ? window.mdConfirm(msg, { title: texts.title, confirmText: texts.button, danger: true })
            : Promise.resolve(window.confirm(msg));
        ask.then(function (ok) {
            asking = false;
            if (!ok) { return; }
            field.value = ids;
            form.requestSubmit();
            field.value = '';
        });
    });
})();
</script>

@endsection
