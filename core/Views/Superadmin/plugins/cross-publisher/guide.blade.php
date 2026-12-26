@extends('layouts.app')

@section('title', __('cross_publisher.guide.page_title'))

@section('content')
<style>
    .cp-guide h2 { font-size: 1.15rem; margin-top: 2rem; margin-bottom: .75rem; padding-bottom: .35rem; border-bottom: 1px solid var(--bs-border-color, #dee2e6); }
    .cp-guide h3 { font-size: 1rem; margin-top: 1.25rem; }
    .cp-guide p, .cp-guide li { line-height: 1.6; }
    .cp-guide .cp-toc a { text-decoration: none; }
    .cp-guide .cp-flow { display: flex; flex-wrap: wrap; gap: .5rem; align-items: stretch; }
    .cp-guide .cp-flow .cp-step { flex: 1 1 160px; border: 1px solid var(--bs-border-color, #dee2e6); border-radius: .5rem; padding: .75rem; background: var(--bs-body-bg, #fff); }
    .cp-guide .cp-flow .cp-step strong { display: block; margin-bottom: .25rem; }
    .cp-guide .cp-step .cp-num { display: inline-flex; width: 1.6rem; height: 1.6rem; border-radius: 50%; align-items: center; justify-content: center; background: #0d6efd; color: #fff; font-size: .8rem; margin-bottom: .35rem; }
    .cp-guide pre { background: #f6f8fa; border-radius: .4rem; padding: .75rem 1rem; white-space: pre-wrap; font-size: .85rem; }
    .cp-guide table { font-size: .9rem; }
</style>

<div class="container-fluid p-4 cp-guide">
    @include('plugins.cross-publisher._header', ['cpActive' => 'guide'])
    <div class="row g-4">
        <div class="col-lg-3 order-lg-2">
            <div class="card position-sticky" style="top: 1rem;">
                <div class="card-body cp-toc small">
                    <strong class="d-block mb-2">{{ __('cross_publisher.guide.toc.title') }}</strong>
                    <ol class="ps-3 mb-0">
                        <li><a href="#para-que">{{ __('cross_publisher.guide.toc.purpose') }}</a></li>
                        <li><a href="#conceptos">{{ __('cross_publisher.guide.toc.concepts') }}</a></li>
                        <li><a href="#paso-a-paso">{{ __('cross_publisher.guide.toc.steps') }}</a></li>
                        <li><a href="#ia">{{ __('cross_publisher.guide.toc.ai') }}</a></li>
                        <li><a href="#citas">{{ __('cross_publisher.guide.toc.quotes') }}</a></li>
                        <li><a href="#idiomas">{{ __('cross_publisher.guide.toc.languages') }}</a></li>
                        <li><a href="#sugerencias">{{ __('cross_publisher.guide.toc.suggestions') }}</a></li>
                        <li><a href="#espera">{{ __('cross_publisher.guide.toc.delay') }}</a></li>
                        <li><a href="#imagenes">{{ __('cross_publisher.guide.toc.images') }}</a></li>
                        <li><a href="#revision">{{ __('cross_publisher.guide.toc.review') }}</a></li>
                        <li><a href="#mcp">{{ __('cross_publisher.guide.toc.mcp') }}</a></li>
                        <li><a href="#cola">{{ __('cross_publisher.guide.toc.queue') }}</a></li>
                        <li><a href="#no-hace">{{ __('cross_publisher.guide.toc.limits') }}</a></li>
                        <li><a href="#problemas">{{ __('cross_publisher.guide.toc.problems') }}</a></li>
                    </ol>
                </div>
            </div>
        </div>

        <div class="col-lg-9 order-lg-1">
            <div class="card"><div class="card-body">

            <h2 id="para-que" class="mt-0">{{ __('cross_publisher.guide.purpose.title') }}</h2>
            <p>{!! __('cross_publisher.guide.purpose.intro') !!}</p>
            <div class="alert alert-primary mb-3">
                {!! __('cross_publisher.guide.purpose.golden_rule') !!}
            </div>
            <p class="mb-0">{{ __('cross_publisher.guide.purpose.outcome') }}</p>

            <h2 id="conceptos">{{ __('cross_publisher.guide.concepts.title') }}</h2>
            <table class="table table-sm table-striped align-middle">
                <tbody>
                    <tr><th style="width:28%">{{ __('cross_publisher.guide.concepts.source') }}</th><td>{{ __('cross_publisher.guide.concepts.source_desc') }}</td></tr>
                    <tr><th>{{ __('cross_publisher.guide.concepts.target') }}</th><td>{{ __('cross_publisher.guide.concepts.target_desc') }} <a href="/musedock/cross-publisher/groups">{{ __('instruction_groups.publishing') }}</a>.</td></tr>
                    <tr><th>{{ __('cross_publisher.guide.concepts.summary') }}</th><td>{!! __('cross_publisher.guide.concepts.summary_desc') !!}</td></tr>
                    <tr><th>{{ __('cross_publisher.guide.concepts.copy') }}</th><td>{{ __('cross_publisher.guide.concepts.copy_desc') }}</td></tr>
                    <tr><th>{{ __('cross_publisher.guide.concepts.queue') }}</th><td>{{ __('cross_publisher.guide.concepts.queue_desc') }}</td></tr>
                    <tr><th>{{ __('cross_publisher.guide.concepts.relation') }}</th><td>{{ __('cross_publisher.guide.concepts.relation_desc') }}</td></tr>
                    <tr><th>{!! __('cross_publisher.guide.concepts.source_url') !!}</th><td>{!! __('cross_publisher.guide.concepts.source_url_desc') !!}</td></tr>
                </tbody>
            </table>

            <h2 id="paso-a-paso">{{ __('cross_publisher.guide.steps.title') }}</h2>
            <div class="cp-flow mb-3">
                <div class="cp-step"><span class="cp-num">1</span><strong>{{ __('cross_publisher.guide.steps.step1_title') }}</strong>{{ __('cross_publisher.guide.steps.step1_body') }}</div>
                <div class="cp-step"><span class="cp-num">2</span><strong>{{ __('cross_publisher.guide.steps.step2_title') }}</strong>{{ __('cross_publisher.guide.steps.step2_body') }}</div>
                <div class="cp-step"><span class="cp-num">3</span><strong>{{ __('cross_publisher.guide.steps.step3_title') }}</strong>{{ __('cross_publisher.guide.steps.step3_body_before') }} <i class="bi bi-share"></i> {{ __('cross_publisher.guide.steps.step3_body_after') }}</div>
                <div class="cp-step"><span class="cp-num">4</span><strong>{{ __('cross_publisher.guide.steps.step4_title') }}</strong>{{ __('cross_publisher.guide.steps.step4_body', ['hours' => $delayHours]) }}</div>
                <div class="cp-step"><span class="cp-num">5</span><strong>{{ __('cross_publisher.guide.steps.step5_title') }}</strong>{{ __('cross_publisher.guide.steps.step5_body') }}</div>
                <div class="cp-step"><span class="cp-num">6</span><strong>{{ __('cross_publisher.guide.steps.step6_title') }}</strong>{{ __('cross_publisher.guide.steps.step6_body') }}</div>
            </div>
            <h3>{{ __('cross_publisher.guide.steps.modal_title') }}</h3>
            <ul>
                <li>{!! __('cross_publisher.guide.steps.modal_mode') !!}</li>
                <li>{!! __('cross_publisher.guide.steps.modal_angle') !!}</li>
                <li>{!! __('cross_publisher.guide.steps.modal_skip_delay') !!}</li>
                <li>{!! __('cross_publisher.guide.steps.modal_targets') !!}</li>
                <li>{!! __('cross_publisher.guide.steps.modal_languages') !!}</li>
            </ul>
            <p class="mb-0">{!! __('cross_publisher.guide.steps.one_job_per_site') !!}</p>

            <h2 id="ia">{{ __('cross_publisher.guide.ai.title') }}</h2>
            <p>{{ __('cross_publisher.guide.ai.intro') }}</p>
            <ul>
                <li>{!! __('cross_publisher.guide.ai.item_title_body') !!}</li>
                <li>{!! __('cross_publisher.guide.ai.item_quotes') !!}</li>
                <li>{{ __('cross_publisher.guide.ai.item_seo') }}</li>
                <li>{{ __('cross_publisher.guide.ai.item_no_invent') }}</li>
            </ul>
            <p>{!! __('cross_publisher.guide.ai.code_adds_link') !!}</p>
            <h3>{{ __('cross_publisher.guide.ai.checks_title') }}</h3>
            <ul class="mb-0">
                <li>{!! __('cross_publisher.guide.ai.check_literal') !!}</li>
                <li>{!! __('cross_publisher.guide.ai.check_alphabet') !!}</li>
                <li>{{ __('cross_publisher.guide.ai.check_html') }}</li>
                <li>{!! __('cross_publisher.guide.ai.check_tags') !!}</li>
                <li>{!! __('cross_publisher.guide.ai.check_category') !!}</li>
            </ul>

            <h2 id="citas">{{ __('cross_publisher.guide.quotes.title') }}</h2>
            <p>{!! __('cross_publisher.guide.quotes.intro') !!}</p>
            <table class="table table-sm table-striped align-middle">
                <thead class="table-light"><tr><th style="width:34%">{{ __('cross_publisher.guide.quotes.col_case') }}</th><th>{{ __('cross_publisher.guide.quotes.col_action') }}</th></tr></thead>
                <tbody>
                    <tr><td>{{ __('cross_publisher.guide.quotes.same_lang_case') }}</td><td>{!! __('cross_publisher.guide.quotes.same_lang_action') !!}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.quotes.other_lang_case') }}</td><td>{!! __('cross_publisher.guide.quotes.other_lang_action') !!}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.quotes.inline_case') }}</td><td>{{ __('cross_publisher.guide.quotes.inline_action') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.quotes.opinions_case') }}</td><td>{{ __('cross_publisher.guide.quotes.opinions_action') }}</td></tr>
                </tbody>
            </table>
            <p class="mb-0">{!! __('cross_publisher.guide.quotes.review_note') !!}</p>

            <h2 id="idiomas">{{ __('cross_publisher.guide.languages.title') }}</h2>
            <p>{!! __('cross_publisher.guide.languages.intro') !!}</p>
            <ol>
                <li>{!! __('cross_publisher.guide.languages.step_main') !!}</li>
                <li>{!! __('cross_publisher.guide.languages.step_translate') !!}</li>
                <li>{!! __('cross_publisher.guide.languages.step_quotes') !!}</li>
                <li>{{ __('cross_publisher.guide.languages.step_fields') }}</li>
            </ol>
            <ul class="mb-0">
                <li>{!! __('cross_publisher.guide.languages.forced_language') !!}</li>
                <li>{!! __('cross_publisher.guide.languages.drafts') !!}</li>
                <li>{{ __('cross_publisher.guide.languages.timing') }}</li>
                <li>{{ __('cross_publisher.guide.languages.atomic') }}</li>
                @if (empty($extraLanguagesAvailable))
                    <li class="text-warning-emphasis">{!! __('cross_publisher.guide.languages.missing_migration') !!}</li>
                @endif
            </ul>

            <h2 id="sugerencias">{{ __('cross_publisher.guide.suggestions.title') }}</h2>
            <p>{!! __('cross_publisher.guide.suggestions.intro') !!}</p>
            <ul>
                <li>{!! __('cross_publisher.guide.suggestions.where') !!}</li>
                <li>{!! __('cross_publisher.guide.suggestions.match') !!}</li>
                <li>{!! __('cross_publisher.guide.suggestions.example') !!}</li>
            </ul>
            <p class="mb-0">{{ __('cross_publisher.guide.suggestions.tip') }}</p>

            <h2 id="espera">{{ __('cross_publisher.guide.delay.title', ['hours' => $delayHours]) }}</h2>
            <p>{!! __('cross_publisher.guide.delay.intro', ['hours' => $delayHours]) !!}</p>
            <ul>
                <li>{!! __('cross_publisher.guide.delay.skip_delay') !!}</li>
                <li>{!! __('cross_publisher.guide.delay.must_be_published') !!}</li>
                <li>{{ __('cross_publisher.guide.delay.process_button') }}</li>
                <li>{!! __('cross_publisher.guide.delay.mcp') !!}</li>
            </ul>
            <h3>{{ __('cross_publisher.guide.delay.timing_title') }}</h3>
            <table class="table table-sm table-striped align-middle">
                <thead class="table-light"><tr><th style="width:38%">{{ __('cross_publisher.guide.delay.col_case') }}</th><th>{{ __('cross_publisher.guide.delay.col_time') }}</th></tr></thead>
                <tbody>
                    <tr><td>{{ __('cross_publisher.guide.delay.row_single_case') }}</td><td>{{ __('cross_publisher.guide.delay.row_single_time') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.delay.row_translations_case') }}</td><td>{{ __('cross_publisher.guide.delay.row_translations_time') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.delay.row_multi_case') }}</td><td>{{ __('cross_publisher.guide.delay.row_multi_time') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.delay.row_busy_case') }}</td><td>{{ __('cross_publisher.guide.delay.row_busy_time') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.delay.row_default_case') }}</td><td>{{ __('cross_publisher.guide.delay.row_default_time', ['hours' => $delayHours]) }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.delay.row_process_case') }}</td><td>{{ __('cross_publisher.guide.delay.row_process_time') }}</td></tr>
                </tbody>
            </table>
            @if (!$skipDelayAvailable)
                <div class="alert alert-warning mb-0 small">
                    {!! __('cross_publisher.guide.delay.missing_migration', ['hours' => $delayHours]) !!}
                </div>
            @endif

            <h2 id="imagenes">{{ __('cross_publisher.guide.images.title') }}</h2>
            <ul class="mb-0">
                <li>{!! __('cross_publisher.guide.images.featured') !!}</li>
                <li>{!! __('cross_publisher.guide.images.body') !!}</li>
                <li>{!! __('cross_publisher.guide.images.links') !!}</li>
                <li>{!! __('cross_publisher.guide.images.bio') !!}</li>
                <li>{!! __('cross_publisher.guide.images.mcp') !!}</li>
            </ul>

            <h2 id="revision">{{ __('cross_publisher.guide.review.title') }}</h2>
            <p>{!! __('cross_publisher.guide.review.intro') !!}</p>
            <ol>
                <li>{{ __('cross_publisher.guide.review.item_quotes') }}</li>
                <li>{{ __('cross_publisher.guide.review.item_translations') }}</li>
                <li>{{ __('cross_publisher.guide.review.item_invented') }}</li>
                <li>{{ __('cross_publisher.guide.review.item_seo') }}</li>
                <li>{{ __('cross_publisher.guide.review.item_images') }}</li>
                <li>{!! __('cross_publisher.guide.review.item_source') !!}</li>
            </ol>
            <p class="mb-0">{{ __('cross_publisher.guide.review.outro') }}</p>

            <h2 id="mcp">{{ __('cross_publisher.guide.mcp.title') }}</h2>
            <p>{!! __('cross_publisher.guide.mcp.intro') !!}</p>
            <h3>{{ __('cross_publisher.guide.mcp.requirements_title') }}</h3>
            <ul>
                <li>{{ __('cross_publisher.guide.mcp.req_connection_before') }} <a href="/musedock/settings/mcp?resource=plugin%3Across-publisher">{{ __('cross_publisher.guide.mcp.settings_link') }}</a>{{ __('cross_publisher.guide.mcp.req_connection_after') }}</li>
                <li>{{ __('cross_publisher.guide.mcp.req_client') }}</li>
            </ul>
            <h3>{{ __('cross_publisher.guide.mcp.writer_title') }}</h3>
            <table class="table table-sm table-striped align-middle">
                <thead class="table-light"><tr><th style="width:24%">{{ __('cross_publisher.guide.mcp.col_mode') }}</th><th>{{ __('cross_publisher.guide.mcp.col_how') }}</th><th style="width:26%">{{ __('cross_publisher.guide.mcp.col_cost') }}</th></tr></thead>
                <tbody>
                    <tr><td>{!! __('cross_publisher.guide.mcp.connected_mode') !!}</td><td>{!! __('cross_publisher.guide.mcp.connected_how') !!}</td><td>{{ __('cross_publisher.guide.mcp.connected_cost') }}</td></tr>
                    <tr><td>{!! __('cross_publisher.guide.mcp.cms_mode') !!}</td><td>{!! __('cross_publisher.guide.mcp.cms_how') !!}</td><td>{{ __('cross_publisher.guide.mcp.cms_cost') }}</td></tr>
                </tbody>
            </table>
            <h3>{{ __('cross_publisher.guide.mcp.tools_title') }}</h3>
            <table class="table table-sm table-striped align-middle">
                <thead class="table-light"><tr><th style="width:30%">{{ __('cross_publisher.guide.mcp.col_tool') }}</th><th>{{ __('cross_publisher.guide.mcp.col_does') }}</th></tr></thead>
                <tbody>
                    <tr><td><code>list_sites</code></td><td>{!! __('cross_publisher.guide.mcp.tool_list_sites') !!}</td></tr>
                    <tr><td><code>get_editorial_brief</code></td><td>{!! __('cross_publisher.guide.mcp.tool_brief', ['hours' => $delayHours]) !!}</td></tr>
                    <tr><td><code>create_editorial_summary</code></td><td>{!! __('cross_publisher.guide.mcp.tool_create', ['hours' => $delayHours]) !!}</td></tr>
                    <tr><td><code>queue_editorial_summary</code></td><td>{!! __('cross_publisher.guide.mcp.tool_queue') !!}</td></tr>
                    <tr><td><code>copy_draft</code></td><td>{!! __('cross_publisher.guide.mcp.tool_copy') !!}</td></tr>
                </tbody>
            </table>
            <h3>{{ __('cross_publisher.guide.mcp.publish_title') }}</h3>
            <ul>
                <li>{!! __('cross_publisher.guide.mcp.publish_default') !!}</li>
                <li>{!! __('cross_publisher.guide.mcp.publish_direct') !!}</li>
                <li>{!! __('cross_publisher.guide.mcp.publish_req_before') !!} <a href="/musedock/settings/mcp?resource=plugin%3Across-publisher">{{ __('cross_publisher.guide.mcp.settings_link') }}</a>{!! __('cross_publisher.guide.mcp.publish_req_after') !!}</li>
                <li>{!! __('cross_publisher.guide.mcp.publish_checks', ['hours' => $delayHours]) !!}</li>
            </ul>
            <h3>{{ __('cross_publisher.guide.mcp.delay_title', ['hours' => $delayHours]) }}</h3>
            <ul>
                <li>{!! __('cross_publisher.guide.mcp.delay_default', ['hours' => $delayHours]) !!}</li>
                <li>{!! __('cross_publisher.guide.mcp.delay_skip') !!}</li>
                <li>{!! __('cross_publisher.guide.mcp.delay_ask') !!}</li>
                <li>{!! __('cross_publisher.guide.mcp.delay_plan') !!}</li>
            </ul>
            <p>{!! __('cross_publisher.guide.mcp.plan_apply') !!}</p>
            <h3>{{ __('cross_publisher.guide.mcp.example_title') }}</h3>
            <pre>{{ __('cross_publisher.guide.mcp.example_request') }}</pre>
            <p>{!! __('cross_publisher.guide.mcp.example_explained') !!}</p>
            <p class="mb-0">{{ __('cross_publisher.guide.mcp.example_cms') }}</p>

            <h2 id="cola">{{ __('cross_publisher.guide.queue.title') }}</h2>
            <ul>
                <li>{!! __('cross_publisher.guide.queue.cron') !!}</li>
                <li>{!! __('cross_publisher.guide.queue.states') !!}</li>
                <li>{{ __('cross_publisher.guide.queue.no_duplicates') }}</li>
                <li>{{ __('cross_publisher.guide.queue.relations_before') }} <a href="/musedock/cross-publisher/relations">{{ __('cross_publisher.guide.queue.relations_link') }}</a> {{ __('cross_publisher.guide.queue.relations_after') }}</li>
            </ul>

            <h2 id="no-hace">{{ __('cross_publisher.guide.limits.title') }}</h2>
            <ul class="mb-0">
                <li>{!! __('cross_publisher.guide.limits.no_autopublish') !!}</li>
                <li>{{ __('cross_publisher.guide.limits.no_full_copy') }}</li>
                <li>{{ __('cross_publisher.guide.limits.no_rewrite') }}</li>
                <li>{{ __('cross_publisher.guide.limits.only_groups', ['groups' => __('instruction_groups.publishing')]) }}</li>
                <li>{{ __('cross_publisher.guide.limits.no_festival') }}</li>
            </ul>

            <h2 id="problemas">{{ __('cross_publisher.guide.problems.title') }}</h2>
            <table class="table table-sm table-striped align-middle mb-0">
                <thead class="table-light"><tr><th style="width:38%">{{ __('cross_publisher.guide.problems.col_symptom') }}</th><th>{{ __('cross_publisher.guide.problems.col_fix') }}</th></tr></thead>
                <tbody>
                    <tr><td>{{ __('cross_publisher.guide.problems.pending_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.pending_fix', ['hours' => $delayHours]) }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.rules_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.rules_fix_before') }} <i class="bi bi-arrow-clockwise"></i> {{ __('cross_publisher.guide.problems.rules_fix_after') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.translation_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.translation_fix') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.rejected_symptom') }}</td><td>{!! __('cross_publisher.guide.problems.rejected_fix') !!}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.language_symptom') }}</td><td>{!! __('cross_publisher.guide.problems.language_fix') !!}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.alphabet_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.alphabet_fix_before') }} <i class="bi bi-arrow-clockwise"></i> {{ __('cross_publisher.guide.problems.alphabet_fix_after') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.literal_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.literal_fix') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.copy_symptom') }}</td><td>{!! __('cross_publisher.guide.problems.copy_fix') !!}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.timeout_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.timeout_fix') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.no_provider_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.no_provider_fix') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.no_target_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.no_target_fix', ['groups' => __('instruction_groups.publishing')]) }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.no_skip_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.no_skip_fix') }}</td></tr>
                    <tr><td>{{ __('cross_publisher.guide.problems.no_lang_symptom') }}</td><td>{{ __('cross_publisher.guide.problems.no_lang_fix') }}</td></tr>
                </tbody>
            </table>

            </div></div>
        </div>
    </div>
<div class="mt-4"><section class="card"><div class="card-body"><h2 class="h5">{{ __('instruction_groups.help_title') }}</h2><p>{{ __('instruction_groups.help_body') }}</p><p>{{ __('instruction_groups.help_actions') }}</p><a href="/musedock/cross-publisher/instruction-groups">{{ __('instruction_groups.title') }}</a></div></section></div>
<div class="mt-4"><section class="card" id="sources-pending-checks"><div class="card-body"><h2 class="h5">{{ __('post_sources.help_title') }}</h2><p>{{ __('post_sources.help_body') }}</p><a href="/musedock/cross-publisher/pending-checks">{{ __('post_sources.network_title') }}</a></div></section></div>
</div>
@endsection
