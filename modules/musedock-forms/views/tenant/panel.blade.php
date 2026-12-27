@extends('layouts::app')

@section('title', $title)

@push('styles')
<style>
.md-panel{font-size:.95rem}
.md-panel nav{display:flex;flex-wrap:wrap;gap:.35rem;margin:0 0 1.5rem}
.md-panel nav a{padding:.45rem .9rem;border:1px solid #dee2e6;border-radius:.4rem;color:#495057;text-decoration:none;background:#fff}
.md-panel nav a:hover{background:#f1f3f5}
.md-panel nav a.active{background:#0d6efd;border-color:#0d6efd;color:#fff}
.md-panel .md-card-body h2{font-size:1.15rem;font-weight:600;margin:1.25rem 0 .75rem}
.md-panel .md-card-body>h2:first-child,.md-builder .md-card-body>.md-screen:first-child{margin-top:0}
.md-panel .md-card-body>nav:last-child{margin-bottom:0}
.md-panel h3{font-size:1rem;font-weight:600;margin:1rem 0 .5rem}
.md-panel table{width:100%;border-collapse:collapse}
.md-panel th{font-size:.8rem;color:#6c757d;font-weight:600;text-align:left;padding:.6rem .75rem;border-bottom:2px solid #e9ecef}
.md-panel td{padding:.6rem .75rem;border-bottom:1px solid #e9ecef;vertical-align:middle}
.md-panel .md-scroll{overflow-x:auto}
.md-panel label{display:block;margin:1rem 0 .35rem;font-weight:500}
.md-panel label>input:not([type=checkbox]):not([type=radio]),.md-panel label>select,.md-panel label>textarea{margin-top:.35rem}
.md-panel p{line-height:1.6}
.md-panel input:not([type=checkbox]):not([type=radio]):not([type=hidden]),.md-panel select,.md-panel textarea{display:block;width:100%;padding:.45rem .7rem;border:1px solid #ced4da;border-radius:.375rem;background-color:#fff;font:inherit;font-weight:400}
.md-panel input[type=checkbox]{margin-right:.35rem}
.md-panel textarea[rows]{max-width:100%;font-family:monospace;font-size:.85rem}
.md-panel button{margin-top:1rem;padding:.45rem 1rem;border:0;border-radius:.375rem;background:#0d6efd;color:#fff;font:inherit;cursor:pointer}
.md-panel button:hover{background:#0b5ed7}
.md-panel td form{display:flex;gap:.4rem;align-items:center;margin:0}
.md-panel td form select{width:auto;min-width:130px}
.md-panel td form button,.md-panel .md-actions button,.md-panel .md-savebar button,.md-panel .md-grid button{margin:0}
.md-panel fieldset{border:1px solid #e9ecef;border-radius:.5rem;padding:.75rem 1rem;margin:1rem 0}
.md-panel legend{float:none;width:auto;font-size:.95rem;font-weight:600;padding:0 .4rem;margin:0}
.md-panel article,.md-panel details:not(.md-card),.md-panel .md-block-row{border:1px solid #e9ecef;border-radius:.5rem;padding:.85rem 1rem;margin:.75rem 0}
.md-panel summary{cursor:pointer;font-weight:500}
.md-panel pre{white-space:pre-wrap;overflow-wrap:anywhere;background:#f8f9fa;border-radius:.4rem;padding:.85rem;font-size:.82rem}
.md-panel nav.mt-3{margin-top:1rem}
.md-builder .md-screen{background:#f8f9fa;border:1px solid #e3e6ea;border-left:4px solid #0d6efd;border-radius:.5rem;padding:1.1rem 1.25rem;margin:1.1rem 0}
.md-builder .md-screen.later{border-left-color:#f59f00}
.md-builder .md-screen-head{display:flex;align-items:center;gap:.75rem;margin-bottom:.6rem}
.md-builder .md-screen-head strong{white-space:nowrap}
.md-builder .md-q{background:#fff;border:1px solid #e3e6ea;border-radius:.4rem;margin:.6rem 0}
.md-builder .md-q-head{display:flex;align-items:center;gap:.35rem;padding:.3rem .5rem}
.md-builder .md-q-head select{width:auto;max-width:240px;font-size:.85rem;padding:.3rem .5rem}
.md-builder button.md-q-title{flex:1;min-width:0;margin:0;padding:.35rem;background:none;color:#212529;text-align:left}
.md-builder .md-q-title small{display:block;color:#6c757d}
.md-builder .md-q-body{padding:.25rem 1rem .9rem;border-top:1px solid #e9ecef}
.md-builder button.md-mini{margin:0;padding:.25rem .6rem;background:#eef0f3;color:#343a40}
.md-builder button.md-mini:hover{background:#dfe3e8}
.md-builder button.md-add{background:#fff;color:#0d6efd;border:1px dashed #9ec5fe;margin-top:.5rem}
@media(max-width:700px){.md-builder .md-q-head{flex-wrap:wrap}.md-builder button.md-q-title{flex-basis:100%}}
.md-panel .md-empty{padding:2rem 1rem;text-align:center;color:#6c757d}
.md-panel .md-state{display:inline-block;padding:.15rem .6rem;border-radius:1rem;font-size:.82rem;background:#fff3cd;color:#664d03}
.md-panel .md-state-approved{background:#d1e7dd;color:#0a3622}
.md-panel .md-state-rejected{background:#f8d7da;color:#58151c}
</style>
@endpush

@section('content')
<div class="app-content">
    <div class="container-fluid">
        <div class="mb-4">
            <h2 class="mb-1"><i class="bi {{ $icon }} me-2"></i>{{ $title }}</h2>
        </div>
        @php
        // Las pestañas van fuera; un contenido sin tarjetas propias se mete en una.
        $__tabs = '';
        if (preg_match('~^\s*<nav class="md-tabs">.*?</nav>~s', $__body, $__m)) { $__tabs = $__m[0]; $__body = substr($__body, strlen($__m[0])); }
        if (trim($__body) !== '' && !str_contains($__body, 'md-card')) $__body = '<section class="md-card"><div class="md-card-body">' . $__body . '</div></section>';
        @endphp
        <div class="md-panel">{!! $__tabs !!}<div class="md-stack">{!! $__body !!}</div></div>
    </div>
</div>
@endsection
