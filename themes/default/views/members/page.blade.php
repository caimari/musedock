{{-- Páginas de socios/organizadores (/members, /organizer) dentro de la plantilla del sitio --}}
@extends('layouts.app')

@section('title', $title . ' | ' . site_setting('site_name', ''))


@section('content')
<meta name="robots" content="noindex, nofollow">
<style>
.md-themed{max-width:1425px;margin:40px auto 72px;padding:0 16px}
.md-themed.md-narrow{max-width:520px}.md-themed.md-narrow h1{text-align:center}
.md-themed h1{font-size:2rem;margin:0 0 18px}
.md-themed .md-card{background:#fff;border:1px solid rgba(0,0,0,.08);border-radius:14px;padding:28px;box-shadow:0 6px 24px rgba(0,0,0,.05)}
.md-themed nav{display:flex;flex-wrap:wrap;gap:8px;margin:0 0 22px}.md-themed form{margin:0}.md-themed p{margin:0 0 12px}
.md-themed nav a{padding:6px 14px;border-radius:999px;background:rgba(0,0,0,.05);color:inherit;text-decoration:none;font-size:.9rem}
.md-themed nav a:hover{background:rgba(0,0,0,.1)}
.md-themed label{display:block;margin:14px 0 6px;font-weight:600;font-size:.92rem}
.md-themed label input[type=checkbox]{display:inline-block;width:auto;margin-right:6px}
.md-themed input:not([type=checkbox]):not([type=file]),.md-themed select,.md-themed textarea{display:block;width:100%;padding:11px 13px;border:1px solid #c9ced6;border-radius:8px;font:inherit;background:#fff}
.md-themed select:not([multiple]):not([size]){-webkit-appearance:none!important;appearance:none!important;background-image:url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Cpath fill='none' stroke='%23495057' stroke-linecap='round' stroke-linejoin='round' stroke-width='2' d='m2 5 6 6 6-6'/%3E%3C/svg%3E")!important;background-repeat:no-repeat!important;background-position:right 1rem center!important;background-size:14px 11px!important;padding-right:2.6rem!important;text-overflow:ellipsis}
.md-themed textarea{min-height:110px}
.md-themed button{margin-top:18px;cursor:pointer;background:var(--md-accent,#e6334f);color:#fff;border:0;border-radius:999px;padding:12px 26px;font-weight:700;font-size:1rem}
.md-themed button:hover{filter:brightness(.92)}
.md-themed .md-trap{position:absolute;left:-10000px}
.md-themed table{width:100%;border-collapse:collapse}.md-themed td,.md-themed th{border:1px solid #ddd;padding:8px;text-align:left}
.md-themed img{max-width:100%;height:auto}
.md-themed .md-error{background:#fff1f2;border:1px solid #fecdd3;color:#9f1239;border-radius:10px;padding:12px 16px;margin:0 0 18px}
.md-themed .md-help{font-size:.88rem;opacity:.75;margin-top:14px}
.md-themed .md-lead{font-size:1.05rem;margin:0 0 18px}
.md-themed nav.md-tabs{border-bottom:1px solid rgba(0,0,0,.08);padding-bottom:14px}
.md-themed .md-btn,.md-themed .md-card a.md-btn{display:inline-block;background:var(--md-accent,#e6334f);color:#fff;border-radius:999px;padding:9px 20px;font-weight:700;font-size:.9rem;text-decoration:none;border:2px solid var(--md-accent,#e6334f)}
.md-themed .md-btn:hover{filter:brightness(.92)}
.md-themed .md-btn-ghost,.md-themed .md-card a.md-btn-ghost{background:transparent;color:inherit;border-color:rgba(0,0,0,.2)}
.md-themed .md-list{display:grid;grid-template-columns:repeat(auto-fill,minmax(440px,1fr));gap:14px;margin:0 0 22px}
.md-themed .md-item{display:flex;align-items:center;gap:16px;padding:14px 16px;border:1px solid rgba(0,0,0,.08);border-radius:12px;background:#fafbfc}
.md-themed .md-item img,.md-themed .md-ph{width:56px;height:56px;border-radius:10px;object-fit:contain;background:#0f172a;flex:0 0 56px}
.md-themed .md-ph{display:flex;align-items:center;justify-content:center;color:#fff;font-weight:800;font-size:1.3rem}
.md-themed .md-ph-l{width:100%;height:110px;font-size:.9rem;font-weight:600;background:#e5e7eb;color:#6b7280;flex:none}
.md-themed .md-item-t{flex:1;display:flex;flex-direction:column;gap:3px;min-width:0}
.md-themed .md-item-t small{opacity:.7}
.md-themed .md-item-a{display:flex;gap:8px;flex-wrap:wrap}
.md-themed .md-badge{display:inline-block;width:fit-content;padding:2px 10px;border-radius:999px;font-size:.75rem;font-weight:700}
.md-themed .md-badge-ok{background:#dcfce7;color:#166534}.md-themed .md-badge-wait{background:#fef3c7;color:#92400e}.md-themed .md-badge-off{background:#fee2e2;color:#991b1b}
.md-themed .md-empty{padding:26px;border:2px dashed rgba(0,0,0,.15);border-radius:12px;text-align:center;margin:0 0 18px}
.md-themed .md-top{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:0 0 20px}
.md-themed .md-sec{border:1px solid rgba(0,0,0,.08);border-radius:12px;padding:6px 20px 20px;margin:0 0 20px}
.md-themed .md-sec h2{font-size:1.1rem;margin:16px 0 4px}
.md-themed .md-cols{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:0 24px}
.md-themed .md-cols .md-field:has(textarea){grid-column:1/-1}
.md-themed .md-imgs{display:grid;grid-template-columns:1fr 1fr;gap:20px}
.md-themed .md-img{display:flex;flex-direction:column;gap:8px;margin-top:10px}
.md-themed .md-img img{width:100%;height:110px;object-fit:contain;background:#0f172a;border-radius:10px}
.md-themed .md-img button{margin-top:4px;align-self:flex-start}
@media(max-width:640px){.md-themed .md-cols,.md-themed .md-imgs{grid-template-columns:1fr}.md-themed .md-item{flex-wrap:wrap}}
.md-themed .md-pw{position:relative;display:block}
.md-themed .md-pw input{padding-right:46px!important}
.md-themed .md-themed button.md-eye,.md-themed .md-eye{position:absolute;right:6px;top:50%;transform:translateY(-50%);margin:0;padding:8px;background:transparent;color:#64748b;border-radius:8px;line-height:0;font-size:1rem}
.md-themed .md-eye:hover{filter:none;color:#0f172a}.md-themed .md-eye.on{color:var(--md-accent,#e6334f)}
.md-themed .md-row{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin:14px 0 0;font-size:.9rem}
.md-themed .md-row label.md-check{margin:0;font-weight:500;display:flex;align-items:center}
.md-themed button.md-block{display:block;width:100%;margin-top:18px}
.md-themed .md-center{text-align:center}
.md-themed input[type=file]{display:block;width:100%;padding:8px;border:1px dashed #c9ced6;border-radius:8px;background:#fafbfc;font:inherit}
.md-themed input[type=file]::file-selector-button{margin-right:12px;padding:7px 14px;border:0;border-radius:999px;background:#0f172a;color:#fff;font-weight:600;cursor:pointer}
@media(max-width:640px){.md-themed .md-list{grid-template-columns:1fr}}
</style>
<main class="md-themed{{ !empty($__narrow) ? ' md-narrow' : '' }}">
  <h1>{{ $title }}</h1>
  <div class="md-card">{!! $__body !!}</div>
</main>
@endsection
