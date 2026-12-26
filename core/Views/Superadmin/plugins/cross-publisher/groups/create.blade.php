@extends('layouts.app')

@section('title', __('instruction_groups.new_publishing').' — Cross Publisher')

@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'groups-publishing', 'cpPage' => __('instruction_groups.new_publishing')])
    @include('partials.alerts-sweetalert2')

    <div class="row">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2"><h5 class="card-title mb-0"><i class="bi bi-collection me-2 text-primary"></i>{{ __('instruction_groups.publishing_data') }}</h5></div>
                <div class="card-body">
                    <form method="POST" action="/musedock/cross-publisher/groups">
                        {!! csrf_field() !!}
                        <div class="mb-3">
                            <label for="name" class="form-label">{{ __('instruction_groups.name') }} <span class="text-danger">*</span></label>
                            <input type="text" class="form-control" id="name" name="name" required placeholder="{{ __('instruction_groups.name') }}">
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">{{ __('instruction_groups.description') }}</label>
                            <textarea class="form-control" id="description" name="description" rows="3" placeholder="{{ __('instruction_groups.description') }}"></textarea>
                        </div>

                        <div class="mb-3">
                            <label for="default_language" class="form-label">{{ __('instruction_groups.language') }}</label>
                            <select class="form-select" id="default_language" name="default_language">
                                <option value="es">Español</option>
                                <option value="en">English</option>
                                <option value="ca">Català</option>
                                <option value="fr">Français</option>
                                <option value="de">Deutsch</option>
                                <option value="it">Italiano</option>
                                <option value="pt">Português</option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="auto_sync_enabled" name="auto_sync_enabled" value="1">
                                <label class="form-check-label" for="auto_sync_enabled">
                                    {{ __('instruction_groups.auto_sync') }}
                                </label>
                            </div>
                            <small class="text-muted">{{ __('instruction_groups.publishing_intro') }}</small>
                        </div>

                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-lg me-1"></i>{{ __('instruction_groups.new_publishing') }}
                            </button>
                            <a href="/musedock/cross-publisher/groups" class="btn btn-outline-secondary">{{ __('instruction_groups.cancel') }}</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
