@extends('layouts.app')
@section('content')
@php
$editorialBreadcrumb=['breadcrumbEnglish'=>$en, 'breadcrumbTitle'=>null];
@endphp
<div class="container md-editorial-section md-collection-catalog py-5">
@include('partials.editorial-breadcrumb-slot', ['breadcrumbSlot'=>'top','breadcrumbData'=>$editorialBreadcrumb])
<header class="md-catalog-heading"><h1>{{ $en ? 'Editorial collections' : 'Colecciones editoriales' }}</h1><p>{{ $en ? 'Explore our guides and article series, organised into chapters. Choose a collection and read at your own pace.' : 'Guías y series de artículos organizadas por capítulos. Elige una colección y avanza a tu ritmo.' }}</p></header>
<div class="md-catalog-grid">
@forelse($items as $item)
<a class="md-catalog-card" href="/collections/{{ $item['slug'] }}">
@if(!empty($item['cover_image']) && $item['show_hero'])<img loading="lazy" src="{{ $item['cover_image'] }}" alt="">@endif
<div class="md-catalog-copy"><span class="md-catalog-count">{{ $item['chapter_count'] }} {{ $en ? 'chapters' : 'capítulos' }}</span><h2>{{ $item['title'] }}</h2>@if($item['summary'])<p>{{ $item['summary'] }}</p>@endif
@if($item['level'])<span class="md-catalog-level">{{ $item['level'] }}</span>@endif
<span class="md-catalog-open">{{ $en ? 'Explore collection' : 'Explorar colección' }} <span aria-hidden="true">→</span></span></div></a>
@empty<p>{{ $en ? 'No collections published yet.' : 'Todavía no hay colecciones publicadas.' }}</p>@endforelse
</div>
@include('partials.editorial-breadcrumb-slot', ['breadcrumbSlot'=>'bottom','breadcrumbData'=>$editorialBreadcrumb])
@if($page>1 || $hasNext)<nav class="md-catalog-pagination" aria-label="{{ $en ? 'Pagination' : 'Paginación' }}">@if($page>1)<a href="/collections{{ $page>2 ? '?page='.($page-1) : '' }}">← {{ $en ? 'Previous' : 'Anterior' }}</a>@endif @if($hasNext)<a href="/collections?page={{ $page+1 }}">{{ $en ? 'Next' : 'Siguiente' }} →</a>@endif</nav>@endif
</div>
<style>

.md-collection-catalog .md-catalog-heading{max-width:100%;margin:22px 0 26px;}.md-collection-catalog .md-catalog-heading h1{font-size:clamp(1.4rem,2.2vw,1.75rem)!important;font-weight:600;line-height:1.3;letter-spacing:-.015em;margin:0 0 10px;}.md-collection-catalog .md-catalog-heading p{color:#64748b;font-size:1rem;line-height:1.65;margin:0;}
.md-collection-catalog .md-catalog-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));gap:24px;}
.md-collection-catalog .md-catalog-card,.md-collection-catalog .md-catalog-card:visited{display:flex;flex-direction:column;min-width:0;border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;color:#172033!important;text-decoration:none!important;background:#fff;}.md-collection-catalog .md-catalog-card:hover{border-color:#94a3b8;background:#f8fafc;}.md-collection-catalog .md-catalog-card:focus-visible{outline:2px solid #64748b;outline-offset:3px;}.md-collection-catalog .md-catalog-card img{width:100%;aspect-ratio:16/9;object-fit:cover;}.md-collection-catalog .md-catalog-copy{padding:26px;display:flex;flex-direction:column;flex:1;}.md-collection-catalog .md-catalog-copy h2{font-size:1.35rem;line-height:1.4;margin:14px 0;color:inherit!important;overflow-wrap:anywhere;}.md-collection-catalog .md-catalog-copy p{font-size:1rem;line-height:1.65;color:#64748b;margin-bottom:18px;}.md-collection-catalog .md-catalog-count{font-size:.8rem;font-weight:600;color:#475569;}.md-collection-catalog .md-catalog-level{font-size:.85rem;color:#64748b;margin-bottom:22px;}.md-collection-catalog .md-catalog-open{display:flex;justify-content:space-between;gap:16px;margin-top:auto;padding-top:18px;border-top:1px solid #e2e8f0;font-size:.9rem;font-weight:600;}.md-collection-catalog .md-catalog-pagination{display:flex;gap:24px;margin-top:28px;}
</style>
@endsection
