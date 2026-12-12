{{-- Ficha privada «Fuentes y notas» (nunca se publica). Se guarda por fetch: no pierde lo que se esté escribiendo. --}}
@if(\Screenart\Musedock\Services\PostSources::available())
@php $__src = \Screenart\Musedock\Services\PostSources::find((int) $post->id); @endphp
<div class="card mb-4" id="post-sources-card" data-url="{{ $sourcesAction }}" data-csrf="{{ csrf_token() }}" data-save-error="{{ __('post_sources.error') }}">
    <div class="card-header"><strong>{{ __('post_sources.title') }}</strong> <span class="badge bg-secondary">{{ __('post_sources.private') }}</span></div>
    <div class="card-body">
        <p class="small text-muted">{{ __('post_sources.intro') }}</p>
        <textarea class="form-control" rows="6" maxlength="{{ max(\Screenart\Musedock\Services\PostSources::MAX, mb_strlen($__src['notes'] ?? '')) }}" data-sources-text aria-label="{{ __('post_sources.title') }}">{{ $__src['notes'] ?? '' }}</textarea>
        <label class="form-check mt-2"><input class="form-check-input" type="checkbox" data-sources-pending {{ !empty($__src['pending_checks']) ? 'checked' : '' }}> {{ __('post_sources.pending') }}</label>
        <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-sources-save>{{ __('post_sources.save') }}</button>
        <span class="small ms-2" data-sources-message role="status" aria-live="polite"></span>
    </div>
</div>
<script>
(function () {
    var card = document.getElementById('post-sources-card');
    if (!card) return;
    var text = card.querySelector('[data-sources-text]');
    var button = card.querySelector('[data-sources-save]');
    var message = card.querySelector('[data-sources-message]');
    function say(value, failed) {
        message.textContent = value;
        message.className = 'small ms-2 ' + (failed ? 'text-danger' : 'text-success');
    }
    // Sin atributo name: el formulario del artículo no envía este texto.
    button.addEventListener('click', function () {
        var data = new FormData();
        data.append('_token', card.dataset.csrf);
        data.append('_csrf', card.dataset.csrf);
        data.append('notes', text.value);
        data.append('pending_checks', card.querySelector('[data-sources-pending]').checked ? '1' : '0');
        button.disabled = true;
        fetch(card.dataset.url, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': card.dataset.csrf, 'Accept': 'application/json' } })
            .then(function (response) { return response.json(); })
            .then(function (result) { say(result.message || '', !result.success); })
            .catch(function () { say(card.dataset.saveError, true); })
            .then(function () { button.disabled = false; });
    });
})();
</script>
@endif
