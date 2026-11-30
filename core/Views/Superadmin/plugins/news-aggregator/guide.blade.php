@extends('layouts.app')

@section('title', (detectLanguage() === 'en' ? 'Guide' : 'Guía') . ' - News Aggregator')

@section('content')
<div class="app-content na-panel">
<div class="container-fluid">

    @include('plugins.news-aggregator._nav', ['tenants' => [], 'tenantId' => 0, 'activeTab' => 'guide'])

    @php
        $guideMcpUrl = '/musedock/settings/mcp?resource=plugin%3Anews-aggregator';
        $guideMaster = true;
        $guideFile = rtrim((string) (defined('PRIVATE_PLUGINS_PATH') ? PRIVATE_PLUGINS_PATH : (env('PRIVATE_PLUGINS_PATH') ?: dirname(APP_ROOT) . '/private-plugins')), '/') . '/tenant-shared/news-aggregator/views/guide-content.php';
        if (is_file($guideFile)) { include $guideFile; }
    @endphp

</div>
</div>
@endsection
