@extends('layouts.app')
@section('content')
<div class="container-fluid py-3">
  <div class="d-flex align-items-center gap-3 mb-4"><span class="d-inline-flex align-items-center justify-content-center flex-shrink-0" style="width:52px;height:52px;border-radius:14px;background:linear-gradient(135deg,#eaf1fd,#dce8fb);color:#2f6fd1;font-size:1.55rem;box-shadow:inset 0 0 0 1px #d3e1f7"><i class="bi bi-person-lines-fill"></i></span><div><h1 class="h3 mb-0">{{ __('panel.author.assign') }}</h1><p class="mb-0">{{ $target['name'] }}</p></div></div>
  @include('users._alerts')
  <form class="card card-body mb-3" method="post" action="{{ admin_url('users/'.$target['id'].'/posts/preview') }}">
    {!! csrf_field() !!}
    <label class="form-label" for="filter">{{ __('panel.author.scope') }}</label><select class="form-select mb-3" name="filter" id="filter"><option value="all">{{ __('panel.author.all') }}</option><option value="category">{{ __('panel.author.category') }}</option><option value="author">{{ __('panel.author.source') }}</option></select>
    <label class="form-label" for="category_id">{{ __('panel.author.category') }}</label><select class="form-select mb-3" name="category_id" id="category_id">@foreach($categories as $category)<option value="{{ $category['id'] }}">{{ $category['name'] }}</option>@endforeach</select>
    <label class="form-label" for="source-author">{{ __('panel.author.source') }}</label><select class="form-select mb-3" id="source-author" name="source_author">@foreach($sources as $source)<option value="{{ $source['user_type'].':'.$source['user_id'] }}">{{ $source['author_name'] ?: '#'.$source['user_id'] }} · {{ __('panel.author.type.'.$source['user_type']) }}</option>@endforeach</select>
    <input type="hidden" name="author_id" id="source-id"><input type="hidden" name="author_type" id="source-type">
    <div><button class="btn btn-primary" type="submit">{{ __('panel.author.preview') }}</button></div>
  </form>
  @if($preview && ($preview['expires'] ?? 0) > time())<form class="card card-body border-warning" method="post" action="{{ admin_url('users/'.$target['id'].'/posts/assign') }}">
    {!! csrf_field() !!}<input type="hidden" name="confirmation" value="{{ $preview['nonce'] }}"><p>{{ __('panel.author.preview_count',['count'=>$preview['count'],'name'=>$target['name']]) }}</p><div><button class="btn btn-warning" type="submit">{{ __('panel.author.confirm') }}</button></div>
  </form>@endif
  <a class="btn btn-link" href="{{ admin_url('users/'.$target['id'].'/edit') }}">{{ __('panel.users.edit') }}</a>
</div>
<script>function updateSourceAuthor(){const p=document.getElementById('source-author').value.split(':');document.getElementById('source-type').value=p[0]||'admin';document.getElementById('source-id').value=p[1]||'';}document.getElementById('source-author').addEventListener('change',updateSourceAuthor);updateSourceAuthor();</script>
@endsection
