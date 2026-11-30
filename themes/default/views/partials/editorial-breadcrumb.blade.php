@php
$breadcrumbSectionLabel = $breadcrumbSectionLabel ?? ($breadcrumbEnglish ? 'Collections' : 'Colecciones');
$breadcrumbSectionUrl = $breadcrumbSectionUrl ?? '/collections';
@endphp
<nav class="md-collection-breadcrumb" aria-label="{{ $breadcrumbEnglish ? 'Breadcrumb' : 'Ruta de navegación' }}">
<a href="/" class="md-crumb-home"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 10 9-7 9 7v10a1 1 0 0 1-1 1h-5v-7H9v7H4a1 1 0 0 1-1-1Z"/></svg>{{ $breadcrumbEnglish ? 'Home' : 'Inicio' }}</a>
<svg class="md-crumb-separator" width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg>
@foreach(($breadcrumbParents ?? []) as $crumb)
<a href="{{ $crumb['url'] }}">{{ $crumb['label'] }}</a>
<svg class="md-crumb-separator" width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg>
@endforeach
@if($breadcrumbTitle)
<a href="{{ $breadcrumbSectionUrl }}">{{ $breadcrumbSectionLabel }}</a>
<svg class="md-crumb-separator" width="12" height="12" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m6 3 5 5-5 5"/></svg>
<span aria-current="page">{{ $breadcrumbTitle }}</span>
@else
<span aria-current="page">{{ $breadcrumbSectionLabel }}</span>
@endif
</nav>
