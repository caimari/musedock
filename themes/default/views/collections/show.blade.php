@extends('layouts.app')
@section('content')
@php
$editorialBreadcrumb=['breadcrumbEnglish'=>$collection['locale']==='en', 'breadcrumbTitle'=>$collection['title']];
@endphp
<article class="container md-editorial-section md-collection py-5">
@include('partials.editorial-breadcrumb-slot', ['breadcrumbSlot'=>'top','breadcrumbData'=>$editorialBreadcrumb])
@if($preview)<p class="alert alert-secondary">Previsualización privada · no indexable. El índice muestra únicamente capítulos públicos.</p>@endif
<header class="md-collection-heading"><h1>{{ $collection['title'] }}</h1>
@if(!empty($collection['summary']))<p class="md-collection-summary">{{ $collection['summary'] }}</p>@endif
<ul class="md-collection-facts"><li>{{ count($chapters) }} {{ $collection['locale']==='en' ? 'published chapters' : 'capítulos publicados' }}</li>@if(!empty($collection['level']))<li>{{ $collection['level'] }}</li>@endif @if(!empty($collection['duration']))<li>{{ $collection['duration'] }}</li>@endif @if(!empty($collection['editor_name']))<li>{{ $collection['editor_name'] }}</li>@endif</ul>
@if(!empty($collection['cover_image']) && $collection['show_hero'])<img class="md-collection-cover" src="{{ $collection['cover_image'] }}" alt="{{ $collection['title'] }}">@endif
</header>
@if(!empty($collection['introduction']))<div class="page-body md-collection-intro">{!! $collection['introduction'] !!}</div>@endif
<section aria-labelledby="collection-index"><h2 id="collection-index">{{ $collection['locale']==='en' ? 'Chapter index' : 'Índice de capítulos' }}</h2>
<div class="md-chapter-list" role="list">
@forelse($chapters as $ch)
<div role="listitem" class="md-chapter-item"><a class="md-chapter-link" href="{{ $ch['path'] }}">
<span class="md-chapter-badge">{{ $ch['chapter_number'] ?: $ch['position'] }}</span>
<div class="md-chapter-copy"><h3>{{ $ch['display_title'] ?: $ch['title'] }}</h3>@if(!empty($ch['summary']) || !empty($ch['excerpt']))<p>{{ $ch['summary'] ?: $ch['excerpt'] }}</p>@endif</div>
<span class="md-chapter-arrow" aria-hidden="true">→</span></a></div>
@empty<p>{{ $collection['locale']==='en' ? 'No chapters published yet.' : 'Todavía no hay capítulos publicados.' }}</p>@endforelse
</div></section>
@if(count($related))<aside class="mt-4"><h2>{{ $collection['locale']==='en' ? 'Related collections' : 'Otras colecciones relacionadas' }}</h2><ul>@foreach($related as $item)<li><a href="/collections/{{ $item['slug'] }}">{{ $item['title'] }}</a></li>@endforeach</ul></aside>@endif
@include('partials.editorial-breadcrumb-slot', ['breadcrumbSlot'=>'bottom','breadcrumbData'=>$editorialBreadcrumb])
</article>
<style>

.md-collection { color:var(--content-text-color,#334155); }
.md-collection .md-collection-heading h1 { font-size:clamp(1.8rem,4vw,2.8rem);line-height:1.2;color:var(--content-heading-color,#0f172a);margin-bottom:20px; }
.md-collection .md-collection-summary { font-size:1.1rem;line-height:1.7; }
.md-collection .md-collection-facts { display:flex;flex-wrap:wrap;gap:10px 28px;padding-left:20px;margin:20px 0; }
.md-collection .md-collection-cover { display:block;width:100%;max-height:430px;object-fit:cover;border-radius:8px;margin:24px 0; }
.md-collection .md-collection-intro { margin:28px 0; }
.md-collection section h2,.md-collection aside h2 { font-size:1.35rem;margin:32px 0 20px; }
.md-collection .md-chapter-list { display:grid;gap:12px;margin:0;padding:0; }
.md-collection .md-chapter-link,.md-collection .md-chapter-link:visited { display:grid!important;grid-template-columns:44px minmax(0,1fr) 20px;gap:18px;align-items:start;padding:20px 22px;border:1px solid #e2e8f0;border-radius:12px;background:#fff;color:var(--content-heading-color,#172033)!important;text-decoration:none!important;transition:border-color .15s,background .15s; }
.md-collection .md-chapter-link:hover,.md-collection .md-chapter-link:focus-visible { background:#f8fafc;border-color:#94a3b8; }
.md-collection .md-chapter-link:focus-visible { outline:2px solid #64748b;outline-offset:3px; }
.md-collection .md-chapter-badge { display:grid;place-items:center;min-height:44px;border-radius:10px;background:#eef2f6;color:#334155;font-size:16px;font-weight:600;line-height:1.3; }
.md-collection .md-chapter-copy { min-width:0; }
.md-collection .md-chapter-copy h3 { font-size:1.05rem!important;font-weight:600;line-height:1.5!important;margin:0 0 6px!important;color:inherit!important;overflow-wrap:anywhere; }
.md-collection .md-chapter-copy p { margin:0!important;font-size:.9rem;line-height:1.65;color:#64748b; }
.md-collection .md-chapter-arrow { color:#64748b;padding-top:8px; }
@media(max-width:575px){.md-collection .md-chapter-link{padding:16px;gap:12px;grid-template-columns:34px minmax(0,1fr);}.md-collection .md-chapter-badge{min-height:34px;}.md-collection .md-chapter-arrow{display:none;}}
@media(prefers-reduced-motion:reduce){.md-collection .md-chapter-link{transition:none;}}
</style>
@endsection
