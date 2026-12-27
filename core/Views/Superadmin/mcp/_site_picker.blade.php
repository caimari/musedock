{{-- Sitios de un acceso MCP. Variables: $sites, $groups, $siteDetails, $pickerSelected (ids) --}}
<input type="search" class="form-control mb-3" placeholder="Buscar por nombre o dominio…" aria-label="Buscar sitio" data-mcp-sites-search>
<div class="mcp-sites-list">
@foreach($groups as $pickerGroup)
  @php($pickerSites = array_filter($sites, fn($s) => (int)$s['group_id'] === (int)$pickerGroup['id']))
  @if(count($pickerSites))
  <div class="mb-3" data-mcp-sites-group>
    <div class="d-flex justify-content-between align-items-center gap-2 border-bottom pb-1"><strong>{{ $pickerGroup['name'] }}</strong><button type="button" class="btn btn-sm btn-link" data-mcp-sites-all>Marcar todos</button></div>
    @foreach($pickerSites as $site)
      @php($pickerAlias = $siteDetails[(int)$site['id']]['alias'] ?? '')
      <label class="mcp-site-choice"><input type="checkbox" name="sites[]" value="{{ $site['id'] }}" data-domain="{{ $pickerAlias ?: $site['domain'] }}" data-search="{{ mb_strtolower($site['name'].' '.$site['domain'].' '.$pickerAlias) }}" {{ in_array((int)$site['id'], $pickerSelected, true) ? 'checked' : '' }}><span>{{ $site['name'] }}<small class="d-block text-muted">{{ $pickerAlias ?: $site['domain'] }}@if(!empty($siteDetails[(int)$site['id']]['langs'])) · {{ $siteDetails[(int)$site['id']]['langs'] }}@endif</small></span></label>
    @endforeach
  </div>
  @endif
@endforeach
</div>
