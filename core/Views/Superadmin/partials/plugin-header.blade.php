{{--
  Cabecera común de plugins del panel: nombre, descripción, contadores, enlaces y pestañas.
  Uso: @include('partials.plugin-header', ['nav' => [...]])
  $nav = [
    'title' => 'Mi plugin', 'icon' => 'bi-share', 'subtitle' => 'Qué hace',
    'active' => 'queue',            // clave de la pestaña activa (o de un hijo)
    'page' => 'Editar: X',           // opcional: subpágina dentro de la pestaña
    'badges' => [['label' => '3 en cola', 'class' => 'warning', 'url' => '/…', 'icon' => 'bi-…']],
    'links' => [['label' => 'Guía', 'icon' => 'bi-book', 'url' => '/…', 'key' => 'guide', 'external' => false]],
    'tabs' => [['key' => 'queue', 'label' => 'Cola', 'icon' => 'bi-list-task', 'url' => '/…', 'badge' => 3, 'badge_class' => 'warning',
                'children' => [['key' => 'x', 'label' => 'X', 'url' => '/…', 'icon' => 'bi-…']]]],
  ]
  Sin dependencias del plugin: cada plugin construye su $nav.
--}}
@php
  $nav = $nav ?? [];
  $navActive = (string) ($nav['active'] ?? '');
  $navTabActive = function (array $tab) use ($navActive): bool {
      if (($tab['key'] ?? null) === $navActive) return true;
      foreach ($tab['children'] ?? [] as $child) if (($child['key'] ?? null) === $navActive) return true;
      return false;
  };
@endphp
<style>
  .md-plugin-header { margin-bottom: 1.25rem; }
  .md-plugin-header .md-ph-top { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: .75rem; margin-bottom: .9rem; }
  .md-plugin-header .md-ph-title { display: flex; align-items: center; gap: .75rem; min-width: 0; }
  .md-plugin-header .md-ph-icon { width: 44px; height: 44px; border-radius: .6rem; display: inline-flex; align-items: center; justify-content: center; background: rgba(59,125,221,.12); color: #3b7ddd; font-size: 1.35rem; flex-shrink: 0; }
  .md-plugin-header h1 { font-size: 1.35rem; margin: 0; line-height: 1.2; }
  .md-plugin-header .md-ph-sub { color: #6c757d; font-size: .9rem; margin: .15rem 0 0; }
  .md-plugin-header .md-ph-page { color: #495057; font-weight: 500; }
  .md-plugin-header .md-ph-right { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
  .md-plugin-header .md-ph-badge { display: inline-flex; align-items: center; gap: .35rem; padding: .3rem .65rem; border-radius: 999px; font-size: .8rem; font-weight: 500; text-decoration: none; border: 1px solid transparent; }
  .md-plugin-header .md-ph-badge.warning { background: #fff3cd; color: #8a6100; border-color: #ffe08a; }
  .md-plugin-header .md-ph-badge.danger { background: #f8d7da; color: #842029; border-color: #f1aeb5; }
  .md-plugin-header .md-ph-badge.info { background: #e7f1ff; color: #0b4fb3; border-color: #b6d4fe; }
  .md-plugin-header .md-ph-badge.success { background: #d1e7dd; color: #0f5132; border-color: #a3cfbb; }
  .md-plugin-header .md-ph-tabs { display: flex; gap: .15rem; border-bottom: 1px solid #dee2e6; flex-wrap: wrap; list-style: none; padding: 0; margin: 0; }
  .md-plugin-header .md-ph-tabs > li { flex-shrink: 0; position: relative; }
  .md-plugin-header .md-ph-tab { display: inline-flex; align-items: center; gap: .4rem; padding: .6rem .9rem; color: #495057; text-decoration: none; border-bottom: 2px solid transparent; margin-bottom: -1px; font-size: .92rem; white-space: nowrap; background: none; border-top: 0; border-left: 0; border-right: 0; }
  .md-plugin-header .md-ph-tab:hover { color: #3b7ddd; }
  .md-plugin-header .md-ph-tab.active { color: #3b7ddd; border-bottom-color: #3b7ddd; font-weight: 600; }
  .md-plugin-header .md-ph-tab .badge { font-size: .7rem; }
  .md-plugin-header .dropdown-menu .dropdown-item.active { background: #3b7ddd; }
  .md-plugin-header .md-ph-tabs .dropdown-menu { top: 100%; left: 0; margin-top: .25rem; }
  .md-plugin-header ~ .card .card-title, .md-plugin-header ~ * .card .card-title { color: #343a40; }
  .md-plugin-header ~ .card > .card-header, .md-plugin-header ~ * .card > .card-header { border-bottom: 1px solid #e9ecef; }
  @media (max-width: 767.98px) { .md-plugin-header .md-ph-tabs { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: thin; } .md-plugin-header .md-ph-tabs .dropdown-menu { position: fixed; top: auto; left: auto; } }
</style>
<div class="md-plugin-header">
  <div class="md-ph-top">
    <div class="md-ph-title">
      <span class="md-ph-icon"><i class="bi {{ $nav['icon'] ?? 'bi-plug' }}"></i></span>
      <div class="min-w-0">
        <h1>{{ $nav['title'] ?? '' }}@if(!empty($nav['page']))<span class="md-ph-page"> · {{ $nav['page'] }}</span>@endif</h1>
        @if(!empty($nav['subtitle']))<p class="md-ph-sub">{{ $nav['subtitle'] }}</p>@endif
      </div>
    </div>
    <div class="md-ph-right">
      @foreach($nav['badges'] ?? [] as $b)
        <a class="md-ph-badge {{ $b['class'] ?? 'info' }}" href="{{ $b['url'] ?? '#' }}">@if(!empty($b['icon']))<i class="bi {{ $b['icon'] }}"></i>@endif{{ $b['label'] }}</a>
      @endforeach
      @foreach($nav['links'] ?? [] as $l)
        <a class="btn btn-sm {{ ($l['key'] ?? null) === $navActive ? 'btn-primary' : 'btn-outline-secondary' }}" href="{{ $l['url'] }}"@if(!empty($l['external'])) title="{{ $l['title'] ?? '' }}"@endif><i class="bi {{ $l['icon'] ?? 'bi-link-45deg' }} me-1"></i>{{ $l['label'] }}@if(!empty($l['external'])) <i class="bi bi-box-arrow-up-right ms-1 small"></i>@endif</a>
      @endforeach
    </div>
  </div>
  <ul class="md-ph-tabs" role="tablist">
    @foreach($nav['tabs'] ?? [] as $tab)
      @php $isActive = $navTabActive($tab); @endphp
      @if(!empty($tab['children']))
        <li class="dropdown">
          <a class="md-ph-tab dropdown-toggle {{ $isActive ? 'active' : '' }}" href="#" data-bs-toggle="dropdown" data-bs-display="static" aria-expanded="false">@if(!empty($tab['icon']))<i class="bi {{ $tab['icon'] }}"></i>@endif{{ $tab['label'] }}@if(!empty($tab['badge']))<span class="badge rounded-pill bg-{{ $tab['badge_class'] ?? 'secondary' }}">{{ $tab['badge'] }}</span>@endif</a>
          <ul class="dropdown-menu">
            @foreach($tab['children'] as $child)
              <li><a class="dropdown-item {{ ($child['key'] ?? null) === $navActive ? 'active' : '' }}" href="{{ $child['url'] }}">@if(!empty($child['icon']))<i class="bi {{ $child['icon'] }} me-2"></i>@endif{{ $child['label'] }}</a></li>
            @endforeach
          </ul>
        </li>
      @else
        <li><a class="md-ph-tab {{ $isActive ? 'active' : '' }}" href="{{ $tab['url'] }}"{!! $isActive ? ' aria-current="page"' : '' !!}>@if(!empty($tab['icon']))<i class="bi {{ $tab['icon'] }}"></i>@endif{{ $tab['label'] }}@if(!empty($tab['badge']))<span class="badge rounded-pill bg-{{ $tab['badge_class'] ?? 'secondary' }}">{{ $tab['badge'] }}</span>@endif</a></li>
      @endif
    @endforeach
  </ul>
</div>
