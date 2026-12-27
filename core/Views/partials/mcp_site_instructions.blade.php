<div class="container-fluid p-4">
  <h1 class="h3">{{ __('mcp_instructions.title_site', ['site' => $siteName]) }}</h1>
  <p>{{ __('mcp_instructions.intro') }}</p>
  <a class="btn btn-outline-secondary mb-3" href="{{ $back }}"><i class="bi bi-arrow-left me-1"></i>{{ __('mcp_instructions.back') }}</a>
  @foreach($managers as $manager)
    <a class="btn btn-outline-primary mb-3" href="{{ $manager['url'] }}"><i class="bi bi-journal-text me-1"></i>{{ __('mcp_instructions.other_sites', ['name' => $manager['label']]) }}</a>
  @endforeach
  @if($error)<div class="alert alert-danger p-3">{{ $error }}</div>@endif
  @if(!$available)<p class="alert alert-info p-3">{{ __('mcp_instructions.migration') }}</p>@endif
  <form method="post" action="{{ $url }}" class="card mb-4"><div class="card-body">
    {!! csrf_field() !!}
    <fieldset {{ !$canEdit || !$available ? 'disabled' : '' }}>
      <label class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" name="enabled" value="1" {{ !empty($instructions['enabled']) ? 'checked' : '' }}> {{ __('mcp_instructions.enabled') }}</label>
      <label class="form-label" for="site-instructions-body">{{ __('mcp_instructions.body') }}</label>
      <textarea class="form-control mb-3" id="site-instructions-body" name="body" rows="18" maxlength="200000" placeholder="{{ __('mcp_instructions.placeholder') }}">{{ $instructions['body'] }}</textarea>
      <button class="btn btn-primary">{{ __('mcp_instructions.save') }}</button>
    </fieldset>
  </div></form>
  @include('partials.mcp_ai_receives', ['layers' => $layers])
  <details class="card mt-4"><summary class="card-header">{{ __('mcp_instructions.help') }}</summary><div class="card-body"><p>{{ __('mcp_instructions.help_body') }}</p><p>{{ __('mcp_instructions.example') }}</p></div></details>
</div>
