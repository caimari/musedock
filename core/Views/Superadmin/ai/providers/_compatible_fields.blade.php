<script>
document.addEventListener('DOMContentLoaded', () => {
    const type = document.getElementById('provider_type');
    const endpoint = document.getElementById('endpoint');
    const model = document.getElementById('model');
    const key = document.getElementById('api_key');
    const endpointLabel = document.querySelector('label[for="endpoint"]');
    const modelLabel = document.querySelector('label[for="model"]');
    const keyLabel = document.querySelector('label[for="api_key"]');
    const keyHelp = key.nextElementSibling;
    const defaults = { endpointLabel: endpointLabel.textContent, modelLabel: modelLabel.textContent, keyLabel: keyLabel.textContent, keyHelp: keyHelp.innerHTML };
    const text = {!! json_encode(detectLanguage() === 'en' ? [
        'endpoint' => 'Endpoint (required)', 'model' => 'Model (required)', 'key' => 'API key (optional)',
        'help' => 'Required base URL: http://equipo:1234/v1 or https://openrouter.ai/api/v1. Accepts URLs with or without /v1 and /chat/completions.',
        'modelHelp' => 'Enter the exact model ID configured on your server; there is no default model.',
        'keyHelp' => 'Optional. Leave empty or use none if the server does not require authentication. When editing, an empty field keeps the stored key; use none to disable Bearer authentication.',
    ] : [
        'endpoint' => 'Endpoint (obligatorio)', 'model' => 'Modelo (obligatorio)', 'key' => 'Clave API (opcional)',
        'help' => 'URL base obligatoria: http://equipo:1234/v1 o https://openrouter.ai/api/v1. Acepta URL con o sin /v1 y /chat/completions.',
        'modelHelp' => 'Introduce el ID exacto del modelo configurado en tu servidor; no hay modelo predeterminado.',
        'keyHelp' => 'Opcional. Déjala vacía o usa none si el servidor no requiere autenticación. Al editar, un campo vacío conserva la clave guardada; usa none para desactivar la autenticación Bearer.',
    ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!};
    const update = () => {
        const compatible = type.value === 'openai_compatible';
        endpoint.required = compatible;
        model.required = compatible;
        key.required = false;
        endpointLabel.textContent = compatible ? text.endpoint : defaults.endpointLabel;
        modelLabel.textContent = compatible ? text.model : defaults.modelLabel;
        keyLabel.textContent = compatible || type.value === 'ollama' ? text.key : defaults.keyLabel;
        keyHelp.innerHTML = compatible || type.value === 'ollama' ? '' : defaults.keyHelp;
        if (compatible || type.value === 'ollama') keyHelp.textContent = text.keyHelp;
        if (compatible) {
            document.getElementById('endpoint-hint').textContent = text.help;
            document.getElementById('model-suggestions').textContent = text.modelHelp;
            endpoint.placeholder = 'https://openrouter.ai/api/v1';
        }
        document.getElementById('ai-private-endpoint-warning').hidden = !compatible && type.value !== 'ollama';
    };
    type.addEventListener('change', update);
    update();
});
</script>
