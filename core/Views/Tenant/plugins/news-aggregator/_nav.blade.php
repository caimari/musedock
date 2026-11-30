<link rel="stylesheet" href="/assets/css/news-aggregator-panel.css?v={{ filemtime(APP_ROOT . '/public/assets/css/news-aggregator-panel.css') }}">
@php $naEnglish = detectLanguage() === 'en'; @endphp
<header class="na-header">
    <div class="na-heading">
        <span class="na-brand-icon" aria-hidden="true"><i class="bi bi-newspaper"></i></span>
        <div><h2>News Aggregator</h2><p>{{ $naEnglish ? 'News tips for your next original article' : 'Avisos para tu próximo artículo propio' }}</p></div>
    </div>
    <div class="na-header-actions">
        <a class="btn btn-outline-primary" href="{{ '/' . admin_path() . '/mcp/direct?resource=plugin%3Anews-aggregator' }}"><i class="bi bi-robot" aria-hidden="true"></i>{{ $naEnglish ? 'MCP connections' : 'Conexiones MCP' }}</a>
        <a href="{{ admin_url('/plugins') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left" aria-hidden="true"></i>Plugins</a>
    </div>
</header>

<ul class="nav nav-pills na-tabs">
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'dashboard' ? 'active' : '' }}" href="{{ admin_url('/plugins/news-aggregator') }}">
            <i class="bi bi-speedometer2"></i> Dashboard
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'sources' ? 'active' : '' }}" href="{{ admin_url('/plugins/news-aggregator/sources') }}">
            <i class="bi bi-rss"></i> Fuentes
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'items' ? 'active' : '' }}" href="{{ admin_url('/plugins/news-aggregator/items') }}">
            <i class="bi bi-file-text"></i> Noticias
            @if(($stats['pending_count'] ?? 0) > 0)
                <span class="badge bg-warning text-dark ms-1">{{ $stats['pending_count'] }}</span>
            @endif
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'logs' ? 'active' : '' }}" href="{{ admin_url('/plugins/news-aggregator/logs') }}">
            <i class="bi bi-clock-history"></i> Logs
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'settings' ? 'active' : '' }}" href="{{ admin_url('/plugins/news-aggregator/settings') }}">
            <i class="bi bi-gear"></i> Configuración
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link {{ ($activeTab ?? '') === 'guide' ? 'active' : '' }}" href="{{ admin_url('/plugins/news-aggregator/guide') }}">
            <i class="bi bi-book"></i> {{ detectLanguage() === 'en' ? 'Guide' : 'Guía' }}
        </a>
    </li>
</ul>
