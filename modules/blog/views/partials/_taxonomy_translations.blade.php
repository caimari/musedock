@php
    $__term = $translationTerm;
    $__scope = !empty($__term->id) ? ($__term->tenant_id ? (int)$__term->tenant_id : null) : ($translationTenant ?? null);
    $__base = \Screenart\Musedock\Services\TaxonomyTranslations::baseLocale($__scope);
    $__langs = array_filter(\Screenart\Musedock\Services\TaxonomyTranslations::languages($__scope), fn($l)=>$l['code']!==$__base);
    $__saved = !empty($__term->id) ? (\Screenart\Musedock\Services\TaxonomyTranslations::readMany($translationKind,[(int)$__term->id],$__scope)[(int)$__term->id] ?? []) : [];
    $__old = old('translations', $__saved);
@endphp
@if(count($__langs))
<section class="card my-3 taxonomy-translations">
    <div class="card-header"><strong>{{ __('blog.taxonomy_translations') }}</strong></div>
    <div class="card-body">
        <p class="text-muted small">{{ __('blog.taxonomy_translation_help') }}</p>
        @foreach($__langs as $__language)
        @php $__code=$__language['code']; $__row=$__old[$__code] ?? []; @endphp
        <fieldset class="border rounded p-3 mb-3">
            <legend class="float-none w-auto px-2 fs-6">{{ $__language['name'] }} ({{ $__code }})</legend>
            <label class="form-label" for="tax-name-{{ $__code }}">{{ __('blog.taxonomy_translation_name') }}</label>
            <input class="form-control mb-3" id="tax-name-{{ $__code }}" name="translations[{{ $__code }}][name]" value="{{ $__row['name'] ?? '' }}" maxlength="{{ $translationKind==='tags' ? 100 : 255 }}">
            <label class="form-label" for="tax-description-{{ $__code }}">{{ __('blog.taxonomy_translation_description') }}</label>
            <textarea class="form-control" id="tax-description-{{ $__code }}" name="translations[{{ $__code }}][description]" rows="2" maxlength="20000">{{ $__row['description'] ?? '' }}</textarea>
        </fieldset>
        @endforeach
    </div>
</section>
@endif
