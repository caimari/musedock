@extends('layouts.app')
@section('title', __('instruction_groups.title').' — Cross Publisher')
@section('content')
<div class="container-fluid p-4">
  <h1 class="h3">{{ __('instruction_groups.title') }}</h1><p>{{ __('instruction_groups.intro') }}</p>
  @include('partials.alerts-sweetalert2')
  <p><a class="btn btn-primary" href="/musedock/cross-publisher/instruction-groups/create">{{ __('instruction_groups.new') }}</a> <a class="btn btn-outline-secondary" href="/musedock/cross-publisher/groups">{{ __('instruction_groups.publishing') }}</a></p>
  <p class="small text-muted">{{ __('instruction_groups.duplicate_help') }}</p>
  <div class="table-responsive"><table class="table align-middle"><thead><tr><th>{{ __('instruction_groups.name') }}</th><th>{{ __('instruction_groups.description') }}</th><th>{{ __('instruction_groups.enabled') }}</th><th>{{ __('instruction_groups.members') }}</th><th>{{ __('instruction_groups.actions') }}</th></tr></thead><tbody>
  @forelse($groups as $group)
    <tr><td><a href="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/edit">{{ $group['name'] }}</a></td><td>{{ $group['description'] }}</td><td>{{ __('instruction_groups.'.((int)$group['enabled'] ? 'active' : 'inactive')) }}</td><td>{{ $group['member_count'] }}</td><td>
    <div class="d-flex flex-wrap gap-2">
      <form method="post" action="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/duplicate">{!! csrf_field() !!}<button class="btn btn-sm btn-outline-secondary">{{ __('instruction_groups.duplicate') }}</button></form>
      <form method="post" action="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/toggle">{!! csrf_field() !!}<button class="btn btn-sm btn-outline-secondary">{{ __('instruction_groups.toggle') }}</button></form>
      <form method="post" action="/musedock/cross-publisher/instruction-groups/{{ $group['id'] }}/delete" data-instruction-delete data-confirm="{{ __('instruction_groups.delete_confirm') }}">{!! csrf_field() !!}<input type="hidden" name="confirmed" value="0"><button class="btn btn-sm btn-outline-danger">{{ __('instruction_groups.delete') }}</button></form>
    </div></td></tr>
  @empty
    <tr><td colspan="5">{{ __('instruction_groups.no_groups') }}</td></tr>
  @endforelse
  </tbody></table></div>
  <h2 class="h5 mt-4">{{ __('instruction_groups.drafts') }}</h2>
  @foreach($drafts as $draft)
    <details class="card mb-3"><summary class="card-header">{{ $draft['name'] }} ({{ $draft['locale'] }})</summary><div class="card-body"><textarea class="form-control mb-3" readonly rows="12">{{ $draft['body'] }}</textarea><form method="post" action="/musedock/cross-publisher/instruction-groups/from-draft/{{ $draft['id'] }}">{!! csrf_field() !!}<button class="btn btn-outline-primary">{{ __('instruction_groups.from_draft') }}</button></form></div></details>
  @endforeach
  <h2 class="h5 mt-4">{{ __('instruction_groups.sites') }}</h2>
  <div class="table-responsive"><table class="table"><thead><tr><th>{{ __('instruction_groups.site') }}</th><th>{{ __('instruction_groups.domain') }}</th><th>{{ __('instruction_groups.publishing') }}</th><th>{{ __('instruction_groups.current') }}</th></tr></thead><tbody>
  @foreach($sites as $site)
    <tr><td>{{ $site['name'] }}</td><td>{{ $site['domain'] }}</td><td>{{ $site['publishing_group_name'] ?? '—' }}</td><td>{{ $site['instruction_group_name'] ?? __('instruction_groups.none') }}</td></tr>
  @endforeach
  </tbody></table></div>
  <details class="card"><summary class="card-header">{{ __('instruction_groups.help_title') }}</summary><div class="card-body"><p>{{ __('instruction_groups.help_body') }}</p><p>{{ __('instruction_groups.help_actions') }}</p></div></details>
</div>
<script>
document.querySelectorAll('[data-instruction-delete]').forEach(form => form.addEventListener('submit', event => {
  if (!window.confirm(form.dataset.confirm)) {event.preventDefault();return;}
  form.elements.confirmed.value = '1';
}));
</script>
@endsection
