<link rel="stylesheet" href="/assets/css/news-aggregator-panel.css?v={{ filemtime(APP_ROOT . '/public/assets/css/news-aggregator-panel.css') }}">
@php $naEnglish = detectLanguage() === 'en'; @endphp
<header class="na-header">
    <div class="na-heading">
        <span class="na-brand-icon" aria-hidden="true"><i class="bi bi-newspaper"></i></span>
        <div>
            <h2>News Aggregator</h2>
            <p>{{ $naEnglish ? 'Sources, tips and editorial work across your publications' : 'Fuentes, avisos y trabajo editorial de tus medios' }}</p>
        </div>
    </div>
    <div class="na-header-actions">
        <a class="btn btn-outline-secondary {{ ($activeTab ?? '') === 'guide' ? 'is-current' : '' }}" href="/musedock/news-aggregator/guide" @if(($activeTab ?? '') === 'guide') aria-current="page" @endif><i class="bi bi-book" aria-hidden="true"></i>{{ $naEnglish ? 'Guide' : 'Guía' }}</a>
        <a class="btn btn-outline-primary {{ ($activeTab ?? '') === 'pending' ? 'is-current' : '' }}" href="/musedock/news-aggregator/pending" @if(($activeTab ?? '') === 'pending') aria-current="page" @endif><i class="bi bi-inbox" aria-hidden="true"></i>{{ $naEnglish ? 'Global pending inbox' : 'Bandeja global de pendientes' }}</a>
        <a class="btn btn-outline-primary" href="/musedock/settings/mcp?resource=plugin%3Anews-aggregator"><i class="bi bi-robot" aria-hidden="true"></i>{{ $naEnglish ? 'MCP connections' : 'Conexiones MCP' }}</a>
    </div>
</header>

@if(!empty($tenantId) && empty($globalInbox))
<ul class="nav nav-pills na-tabs">
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'dashboard' ? 'active' : '' }}" href="/musedock/news-aggregator?tenant={{ $tenantId }}">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'sources' ? 'active' : '' }}" href="/musedock/news-aggregator/sources?tenant={{ $tenantId }}">
            <i class="bi bi-rss"></i> Fuentes
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'items' ? 'active' : '' }}" href="/musedock/news-aggregator/items?tenant={{ $tenantId }}">
            <i class="bi bi-file-text"></i> Noticias
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'logs' ? 'active' : '' }}" href="/musedock/news-aggregator/logs?tenant={{ $tenantId }}">
            <i class="bi bi-clock-history"></i> Logs
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'settings' ? 'active' : '' }}" href="/musedock/news-aggregator/settings?tenant={{ $tenantId }}">
            <i class="bi bi-gear"></i> Configuración
        </a>
    </li>
</ul>
@endif

@if(empty($hideTenantSelector))
@include('plugins.news-aggregator._tenant_selector', ['tenants' => $tenants ?? [], 'tenantId' => $tenantId ?? 0])
@endif
