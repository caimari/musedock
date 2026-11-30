@extends('layouts.app')
@section('title', $title)
@section('content')
<div class="app-content"><div class="container-fluid"><div class="alert alert-warning" role="alert">{{ $error }}</div><a href="{{ admin_url('collections') }}">Volver a colecciones</a><p>Si otra persona ha editado la colección, vuelve a abrirla antes de guardar.</p></div></div>
@endsection
