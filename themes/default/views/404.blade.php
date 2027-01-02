@php
    // Textos en el idioma del sitio (inglés si es «en»; español en cualquier otro caso, como hasta ahora)
    $__en = function_exists('detectLanguage') && detectLanguage() === 'en';
    $__t = $__en
        ? ['title' => '404 - Page not found', 'h' => 'Page not found', 'p' => 'Sorry, the page you are looking for does not exist or has been moved.', 'home' => 'Back to home', 'back' => 'Go back']
        : ['title' => '404 - Página no encontrada', 'h' => 'Página no encontrada', 'p' => 'Lo sentimos, la página que buscas no existe o ha sido movida.', 'home' => 'Volver al inicio', 'back' => 'Volver atrás'];
    $__t = [
        'fr' => ['title' => '404 - Page introuvable', 'h' => 'Page introuvable', 'p' => 'Désolé, la page que vous cherchez n’existe pas ou a été déplacée.', 'home' => 'Retour à l’accueil', 'back' => 'Retour'],
        'it' => ['title' => '404 - Pagina non trovata', 'h' => 'Pagina non trovata', 'p' => 'La pagina che cerchi non esiste o è stata spostata.', 'home' => 'Torna alla home', 'back' => 'Indietro'],
        'de' => ['title' => '404 - Seite nicht gefunden', 'h' => 'Seite nicht gefunden', 'p' => 'Die gesuchte Seite existiert leider nicht oder wurde verschoben.', 'home' => 'Zur Startseite', 'back' => 'Zurück'],
        'el' => ['title' => '404 - Η σελίδα δεν βρέθηκε', 'h' => 'Η σελίδα δεν βρέθηκε', 'p' => 'Δυστυχώς, η σελίδα που αναζητάτε δεν υπάρχει ή έχει μετακινηθεί.', 'home' => 'Επιστροφή στην αρχική', 'back' => 'Πίσω'],
    ][function_exists('detectLanguage') ? detectLanguage() : 'es'] ?? $__t;
@endphp
@extends('layouts.app')

@section('title')
    {{ $__t['title'] }} | {{ site_setting('site_name', '') }}
@endsection

@section('robots')
    noindex, nofollow
@endsection

@section('content')
<style>
.md-not-found{padding:56px 20px 64px}.md-not-found-card{max-width:650px;margin:auto;padding:38px;border:1px solid #e1e3e7;border-radius:14px;background:#fff;color:#26313e;box-shadow:0 12px 35px #17223808}.md-not-found-code{display:inline-block;padding:6px 12px;border-radius:6px;background:#f1f2f4;color:#626874;font-size:13px;font-weight:600;letter-spacing:.08em}.md-not-found-card h1{font-size:clamp(25px,4vw,34px)!important;line-height:1.2!important;color:#26313e!important;margin:20px 0 14px!important}.md-not-found-card p{font-size:16px;line-height:1.7;color:#626874}.md-not-found-actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:26px}.md-not-found-actions a{display:inline-flex;align-items:center;gap:12px;padding:11px 18px;border:1px solid #dadddf;border-radius:7px;font-size:14px;font-weight:600;text-decoration:none!important;color:#26313e!important;background:#f4f5f6}.md-not-found-actions a:hover{background:#e7eaed}.md-not-found-actions a:focus-visible{outline:2px solid currentColor;outline-offset:3px}@media(max-width:575px){.md-not-found{padding:30px 15px 40px}.md-not-found-card{padding:25px}}
</style>
<section class="md-not-found">
 <div class="md-not-found-card">
  <span class="md-not-found-code">404</span>
  <h1>{{ $__t['h'] }}</h1>
  <p>{{ $__t['p'] }}</p>
  <div class="md-not-found-actions"><a href="{{ url('/') }}">{{ $__t['home'] }} <span aria-hidden="true">→</span></a></div>
 </div>
</section>
@endsection
