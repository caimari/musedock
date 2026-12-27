{{-- Lo que recibe la IA al pedir las instrucciones de un sitio, tal cual y en orden. Uso: ['layers' => SiteInstructions::layers($site)] --}}
<div class="card mb-4" id="recibe">
  <div class="card-header"><h5 class="card-title mb-0"><i class="bi bi-robot me-2 text-primary"></i>{{ __('mcp_instructions.receives') }}</h5></div>
  <div class="card-body">
    <p class="text-muted">{{ __('mcp_instructions.receives_help') }}</p>
    @forelse($layers as $i => $layer)
      <h6 class="mt-3"><span class="badge bg-primary me-1">{{ $i + 1 }}</span> {{ $layer['source'] === 'site' ? __('mcp_instructions.receives_own') : __('mcp_instructions.receives_group', ['name' => $layer['title']]) }}</h6>
      <pre class="border rounded bg-light p-3 mb-0" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:420px;overflow-y:auto">{{ $layer['body'] }}</pre>
    @empty
      <p class="alert alert-info mb-0 p-3">{{ __('mcp_instructions.receives_none') }}</p>
    @endforelse
  </div>
</div>
