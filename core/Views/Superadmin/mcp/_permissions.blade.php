{{-- Permisos de un acceso MCP por bloques, cada uno con su «sin pedirme aprobación».
     Variables: $permResource (conexión), $permSelected (permisos marcados), $permClient (acceso o []) --}}
<fieldset class="mb-3" data-mcp-permissions>
  <legend class="h6">Qué puede hacer</legend>
  <p class="small text-muted mb-2">En cada bloque marcas lo que <strong>puede hacer</strong>. El interruptor azul decide si lo hace <strong>directamente</strong>; si está apagado, cada cambio espera tu visto bueno.</p>
  <div class="d-flex flex-wrap align-items-center gap-2 mb-3"><span class="small text-muted">Empezar por:</span>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-mcp-permission-preset="read">Solo leer</button>
    <button type="button" class="btn btn-sm btn-outline-primary" data-mcp-permission-preset="editorial">Escribir y publicar artículos</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-mcp-permission-preset="all">Todo</button>
  </div>
  <div class="mcp-permission-blocks">
  @foreach(\Screenart\Musedock\Services\Mcp\Direct\Policy::blocks($permResource['id']) as $block)
    <section class="mcp-permission-block" data-mcp-block>
      <h4><i class="bi {{ $block['icon'] }}" aria-hidden="true"></i> {{ $block['title'] }}</h4>
      <p class="small text-muted">{{ $block['help'] }}</p>
      @foreach($block['scopes'] as $permScope => $permLabel)
        <label class="form-check"><input class="form-check-input" type="checkbox" name="scopes[]" value="{{ $permScope }}" data-preset="{{ $block['presets'][$permScope] ?? '' }}" {{ in_array($permScope, $permSelected, true) ? 'checked' : '' }}> {{ $permLabel }}</label>
      @endforeach
      @foreach($block['auto'] as $permKey => $permLabel)
        <div class="mcp-permission-auto form-check form-switch"><label class="form-check-label"><input class="form-check-input" type="checkbox" role="switch" name="{{ $permKey }}" data-mcp-auto {{ !empty($permClient[$permKey]) ? 'checked' : '' }}> {{ $permLabel }}</label></div>
      @endforeach
      @if($block['note'] !== '')<p class="mcp-permission-note small">{{ $block['note'] }}</p>@endif
      @if(!empty($block['approval']))<p class="mcp-permission-note small">Interruptor general en «Servicio»: <strong>{{ !empty($permResource['allow_mcp_approval']) ? 'encendido' : 'apagado, así que este permiso todavía no tiene efecto' }}</strong>.</p>@endif
    </section>
  @endforeach
  </div>
  <p class="small text-muted mt-3 mb-1">Al guardar, si has encendido algún interruptor azul, se activa también esta conexión y lo que necesite en «Servicio». Los interruptores valen para los cambios nuevos; lo que ya esté pendiente lo apruebas tú. La imagen destacada se sigue exigiendo.</p>
  <details class="small"><summary>Nombres técnicos de los permisos</summary><ul class="mt-2 mb-0">@foreach(\Screenart\Musedock\Services\Mcp\Direct\Policy::scopes($permResource['id']) as $permScope)<li>{{ \Screenart\Musedock\Services\Mcp\Direct\Policy::label($permScope) }}: <code>{{ $permScope }}</code></li>@endforeach</ul></details>
</fieldset>
