@extends('layouts.app')
@section('content')
<div class="container-fluid py-3"><h1 class="h3">{{ $post->title }}</h1><div class="alert alert-info">{{ __('panel.review.published_readonly') }}</div><article class="card card-body">{!! (string)new \Screenart\Musedock\SafeHtml((string)$post->content) !!}</article><a class="btn btn-link" href="{{ admin_url('blog/posts') }}">{{ __('panel.review.back') }}</a></div>
@endsection
