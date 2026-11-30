@php
$__collectionNavigation=[];
try { $__collectionNavigation=(new \Screenart\Musedock\Services\Editorial\CollectionPresenter(new \Screenart\Musedock\Services\Editorial\EditorialService(\Screenart\Musedock\Database::connect())))->navigation((int)(tenant_id()??0),(int)$post->id); }
catch(\PDOException $e) { if(!in_array($e->getCode(),['42P01','42S02'],true))throw $e; }
@endphp
@if(count($__collectionNavigation))
<aside class="md-collection-navigation mb-4" aria-label="{{ detectLanguage()==='en' ? 'Collections' : 'Colecciones' }}">
@foreach($__collectionNavigation as $nav)
<div class="p-3 mb-2" style="border:1px solid #e2e8f0;border-radius:8px">
<p class="mb-2"><a href="{{ $nav['path'] }}"><strong>{{ $nav['title'] }}</strong></a> · {{ detectLanguage()==='en' ? 'Chapter' : 'Capítulo' }} {{ $nav['chapter']['chapter_number'] ?: $nav['chapter']['position'] }}</p>
<nav class="d-flex flex-wrap gap-3" aria-label="{{ $nav['title'] }}">
@if($nav['previous'])<a href="{{ $nav['previous']['path'] }}">← {{ $nav['previous']['display_title'] ?: $nav['previous']['title'] }}</a>@endif
<a href="{{ $nav['path'] }}">{{ detectLanguage()==='en' ? 'Index' : 'Índice' }}</a>
@if($nav['next'])<a href="{{ $nav['next']['path'] }}">{{ $nav['next']['display_title'] ?: $nav['next']['title'] }} →</a>@endif
</nav></div>
@endforeach
</aside>
@endif
