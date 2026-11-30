@extends('layouts.app')

@section('title', (detectLanguage() === 'en' ? 'Guide' : 'Guía') . ' - News Aggregator')

@section('content')
<div class="app-content na-panel">
    <div class="container-fluid">

        @include('plugins.news-aggregator._nav', ['activeTab' => 'guide'])

        @php
            $guideMcpUrl = '/' . admin_path() . '/mcp/direct?resource=plugin%3Anews-aggregator';
            $guideMaster = false;
            $guideFile = rtrim((string) (defined('PRIVATE_PLUGINS_PATH') ? PRIVATE_PLUGINS_PATH : (env('PRIVATE_PLUGINS_PATH') ?: dirname(APP_ROOT) . '/private-plugins')), '/') . '/tenant-shared/news-aggregator/views/guide-content.php';
            if (is_file($guideFile)) { include $guideFile; }
        @endphp

    </div>
</div>
@endsection
