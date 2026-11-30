<div class="container-fluid py-3">
  <div class="d-flex align-items-center gap-3 mb-4"><span class="bg-primary text-white rounded p-3"><i class="bi bi-book"></i></span><h1 class="h3 mb-0">{{ __('panel.docs.title') }}</h1></div>
  @if($guide)
    <a class="btn btn-outline-secondary mb-3" href="{{ $docsUrl }}">{{ __('panel.docs.index') }}</a>
    <article class="card card-body internal-guide"><h2 class="h3">{{ $guide['title'] }}</h2>{!! $guide['html'] !!}</article>
  @else
    <form method="get" action="{{ $docsUrl }}" class="d-flex gap-2 mb-4" role="search"><label class="visually-hidden" for="docs-search">{{ __('panel.docs.search') }}</label><input class="form-control" id="docs-search" name="q" value="{{ $search }}" maxlength="100" placeholder="{{ __('panel.docs.search') }}"><button class="btn btn-primary" type="submit">{{ __('panel.docs.search') }}</button></form>
    <div class="row g-3">@forelse($guides as $entry)<div class="col-12 col-lg-6"><a class="card card-body text-decoration-none" href="{{ $docsUrl.'/'.$entry['slug'] }}"><h2 class="h5 mb-0">{{ $entry['title'] }}</h2></a></div>@empty<p>{{ __('panel.docs.empty') }}</p>@endforelse</div>
  @endif
</div>
<style>.internal-guide{max-width:960px;line-height:1.75;overflow-wrap:anywhere}.internal-guide h2,.internal-guide h3{margin-top:1.25rem}.internal-guide .table-responsive{max-width:100%;margin-bottom:1rem}.internal-guide th{min-width:125px}.internal-guide p{margin-bottom:1rem}</style>
