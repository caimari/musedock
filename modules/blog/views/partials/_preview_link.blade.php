{{-- Enlace privado de vista previa (solo borradores y pendientes). Va por fetch: no pierde lo que se esté escribiendo. --}}
@if(in_array($post->status, \Screenart\Musedock\Services\BlogPreview::STATUSES, true))
<div class="card mb-4" id="preview-link-card" data-url="{{ $previewAction }}" data-csrf="{{ csrf_token() }}" data-copied="{{ __('blog.preview_copied') }}" data-error="{{ __('blog.preview_error') }}">
    <div class="card-header"><strong>{{ __('blog.preview_title') }}</strong></div>
    <div class="card-body">
        <div data-preview-body>{!! \Screenart\Musedock\Services\BlogPreviewPanel::inner(['id' => (int) $post->id, 'tenant_id' => $post->tenant_id, 'base_locale' => $post->base_locale]) !!}</div>
        <div class="small mt-2" data-preview-message role="status" aria-live="polite"></div>
    </div>
</div>
<script>
(function () {
    var card = document.getElementById('preview-link-card');
    if (!card) return;
    var body = card.querySelector('[data-preview-body]');
    var message = card.querySelector('[data-preview-message]');
    function say(text, failed) {
        message.textContent = text || '';
        message.className = 'small mt-2 ' + (failed ? 'text-danger' : 'text-success');
    }
    function copy(button) {
        var input = document.getElementById(button.getAttribute('data-preview-copy'));
        if (!input) return;
        var done = function () { say(card.dataset.copied); };
        var fallback = function () { input.focus(); input.select(); if (document.execCommand('copy')) done(); };
        if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(input.value).then(done, fallback);
        else fallback();
    }
    function run(button) {
        var question = button.getAttribute('data-confirm');
        if (question && !window.confirm(question)) return;
        var data = new FormData();
        var days = body.querySelector('[data-preview-days]');
        data.append('_token', card.dataset.csrf);
        data.append('_csrf', card.dataset.csrf);
        data.append('preview_action', button.getAttribute('data-preview-action'));
        data.append('days', days ? days.value : '15');
        button.disabled = true;
        fetch(card.dataset.url, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': card.dataset.csrf, 'Accept': 'application/json' } })
            .then(function (response) { return response.json(); })
            .then(function (result) {
                if (result.success) body.innerHTML = result.html;
                else button.disabled = false;
                say(result.message || (result.success ? '' : card.dataset.error), !result.success);
            })
            .catch(function () { button.disabled = false; say(card.dataset.error, true); });
    }
    card.addEventListener('click', function (event) {
        var button = event.target.closest('button');
        if (!button) return;
        if (button.hasAttribute('data-preview-copy')) copy(button);
        else if (button.hasAttribute('data-preview-action')) run(button);
    });
    card.addEventListener('focusin', function (event) {
        if (event.target.hasAttribute('data-preview-url')) event.target.select();
    });
})();
</script>
@endif
