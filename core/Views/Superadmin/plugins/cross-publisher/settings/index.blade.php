@extends('layouts.app')

@section('title', __('cross_publisher.settings.title'))

@section('content')
<div class="container-fluid p-4">
    @include('plugins.cross-publisher._header', ['cpActive' => 'settings'])
    @include('partials.alerts-sweetalert2')

    <form method="POST" action="/musedock/cross-publisher/settings">
        {!! csrf_field() !!}
        <div class="row">
            <div class="col-lg-6">
                <div class="card mb-4">
                    <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-send me-2 text-primary"></i>{{ __('cross_publisher.settings.publishing') }}</h5></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="default_target_status" class="form-label">{{ __('cross_publisher.settings.default_status') }}</label>
                            <select class="form-select" id="default_target_status" name="default_target_status">
                                <option value="draft" {{ ($settings['default_target_status'] ?? '') === 'draft' ? 'selected' : '' }}>{{ __('cross_publisher.settings.draft') }}</option>
                                <option value="published" {{ ($settings['default_target_status'] ?? '') === 'published' ? 'selected' : '' }}>{{ __('cross_publisher.settings.published') }}</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="include_featured_image" name="include_featured_image" value="1" {{ !empty($settings['include_featured_image']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="include_featured_image">{{ __('cross_publisher.settings.featured_image') }}</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="include_categories" name="include_categories" value="1" {{ !empty($settings['include_categories']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="include_categories">{{ __('cross_publisher.settings.categories') }}</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="include_tags" name="include_tags" value="1" {{ !empty($settings['include_tags']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="include_tags">{{ __('cross_publisher.settings.tags') }}</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-search me-2 text-primary"></i>{{ __('cross_publisher.settings.seo_title') }}</h5></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="add_canonical_link" name="add_canonical_link" value="1" {{ !empty($settings['add_canonical_link']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="add_canonical_link">{{ __('cross_publisher.settings.canonical') }}</label>
                            </div>
                            <small class="text-muted">{{ __('cross_publisher.settings.canonical_help') }}</small>
                        </div>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="add_source_credit" name="add_source_credit" value="1" {{ !empty($settings['add_source_credit']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="add_source_credit">{{ __('cross_publisher.settings.source_credit') }}</label>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="source_credit_template" class="form-label">{{ __('cross_publisher.settings.credit_template') }}</label>
                            <input type="text" class="form-control" id="source_credit_template" name="source_credit_template" value="{{ $settings['source_credit_template'] ?? '' }}">
                            <small class="text-muted">{{ __('cross_publisher.settings.credit_variables') }}</small>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card mb-4">
                    <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-stars me-2 text-primary"></i>{{ __('cross_publisher.settings.ai_title') }}</h5></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label for="ai_provider_id" class="form-label">{{ __('cross_publisher.settings.ai_provider') }}</label>
                            <select class="form-select" id="ai_provider_id" name="ai_provider_id">
                                <option value="">{{ __('cross_publisher.settings.no_ai') }}</option>
                                @foreach($providers as $provider)
                                <option value="{{ $provider->id }}" {{ ($settings['ai_provider_id'] ?? '') == $provider->id ? 'selected' : '' }}>
                                    {{ $provider->name }} ({{ $provider->provider_type }})
                                </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="auto_translate" name="auto_translate" value="1" {{ !empty($settings['auto_translate']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="auto_translate">{{ __('cross_publisher.settings.auto_translate') }}</label>
                            </div>
                            <small class="text-muted">{!! __('cross_publisher.settings.auto_translate_help') !!}</small>
                        </div>
                    </div>
                </div>

                <div class="card mb-4">
                    <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-arrow-repeat me-2 text-primary"></i>{{ __('cross_publisher.settings.sync_title') }}</h5></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" id="sync_enabled" name="sync_enabled" value="1" {{ !empty($settings['sync_enabled']) ? 'checked' : '' }}>
                                <label class="form-check-label" for="sync_enabled">{{ __('cross_publisher.settings.sync_enabled') }}</label>
                            </div>
                            <small class="text-muted">{{ __('cross_publisher.settings.sync_help') }}</small>
                        </div>
                        <div class="mb-3">
                            <label for="sync_cron_interval" class="form-label">{{ __('cross_publisher.settings.sync_interval') }}</label>
                            <input type="number" class="form-control" id="sync_cron_interval" name="sync_cron_interval" value="{{ $settings['sync_cron_interval'] ?? 15 }}" min="5" max="1440">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if(isset($routingRules, $routingTargets))
        <div class="card mb-4">
            <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-signpost-split me-2 text-primary"></i>{{ __('cross_publisher.settings.routing_title') }}</h5></div>
            <div class="card-body">
                <p class="text-muted small mb-3">{!! __('cross_publisher.settings.routing_help') !!}</p>
                <div class="row g-2">
                    @foreach($routingTargets as $t)
                    <div class="col-md-6">
                        <label class="form-label small mb-1" for="rule_{{ $t->id }}"><strong>{{ $t->name }}</strong> <span class="text-muted">({{ $t->domain }})</span></label>
                        <input type="text" class="form-control form-control-sm" id="rule_{{ $t->id }}" name="routing_rules[{{ $t->id }}]" value="{{ $routingRules[$t->id] ?? '' }}" placeholder="{{ __('cross_publisher.settings.routing_placeholder') }}">
                    </div>
                    @endforeach
                </div>
            </div>
        </div>
        @endif

        @if(isset($summaryCategories, $routingTargets))
        <div class="card mb-4">
            <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-file-earmark-text me-2 text-primary"></i>{{ __('cross_publisher.settings.summary_title') }}</h5></div>
            <div class="card-body">
                <p class="text-muted small mb-3">{!! __('cross_publisher.settings.summary_help') !!}</p>
                <div class="row g-2 mb-3">
                    <div class="col-md-6">
                        <label class="form-label small mb-1" for="sc_interview"><strong>{{ __('cross_publisher.settings.summary_general_interview') }}</strong></label>
                        <input type="text" class="form-control form-control-sm" id="sc_interview" name="summary_categories[interview]" value="{{ $summaryCategories['interview'] }}" maxlength="80" placeholder="{{ __('cross_publisher.settings.summary_interview_placeholder') }}">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small mb-1" for="sc_other"><strong>{{ __('cross_publisher.settings.summary_general_other') }}</strong></label>
                        <input type="text" class="form-control form-control-sm" id="sc_other" name="summary_categories[other]" value="{{ $summaryCategories['other'] }}" maxlength="80" placeholder="{{ __('cross_publisher.settings.summary_other_placeholder') }}">
                    </div>
                </div>
                <div class="table-responsive"><table class="table table-sm table-striped align-middle mb-0">
                    <thead class="table-light"><tr><th>{{ __('cross_publisher.settings.col_medium') }}</th><th style="width:32%">{{ __('cross_publisher.settings.col_interviews') }}</th><th style="width:32%">{{ __('cross_publisher.settings.col_other') }}</th></tr></thead>
                    <tbody>
                    @foreach($routingTargets as $t)
                        <tr>
                            <td class="small"><strong>{{ $t->name }}</strong> <span class="text-muted">({{ $t->domain }})</span></td>
                            <td><input type="text" class="form-control form-control-sm" name="summary_categories[media][{{ $t->id }}][interview]" value="{{ $summaryCategories['media'][$t->id]['interview'] ?? '' }}" maxlength="80" placeholder="{{ $summaryCategoryDefaults[$t->id]['interview'] ?? '' }}" aria-label="{{ __('cross_publisher.settings.aria_interview', ['medium' => $t->name]) }}"></td>
                            <td><input type="text" class="form-control form-control-sm" name="summary_categories[media][{{ $t->id }}][other]" value="{{ $summaryCategories['media'][$t->id]['other'] ?? '' }}" maxlength="80" placeholder="{{ $summaryCategoryDefaults[$t->id]['other'] ?? '' }}" aria-label="{{ __('cross_publisher.settings.aria_other', ['medium' => $t->name]) }}"></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        </div>
        @endif

        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg me-1"></i>{{ __('cross_publisher.settings.save') }}
        </button>
    </form>
    <div class="card mt-4">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <h5 class="card-title mb-1"><i class="bi bi-robot me-2 text-primary"></i>{{ __('cross_publisher.nav.mcp_title') }}</h5>
                <p class="text-muted small mb-0">{{ __('cross_publisher.nav.mcp_help') }}</p>
            </div>
            <a class="btn btn-outline-primary" href="/musedock/settings/mcp?resource=plugin%3Across-publisher">{{ __('cross_publisher.nav.mcp_open') }} <i class="bi bi-box-arrow-up-right ms-1"></i></a>
        </div>
    </div>
</div>
@endsection
