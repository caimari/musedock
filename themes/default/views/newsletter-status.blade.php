@extends('layouts.app')

@section('title')
{{ ($nl_title ?? 'Newsletter') . ' | ' . ($siteName ?? site_setting('site_name', 'Newsletter')) }}
@endsection

@section('description')
{{ $nl_message ?? '' }}
@endsection

@section('content')
@php
  $__nlL = in_array($nl_lang ?? 'es', ['es', 'en', 'de', 'ca', 'fr', 'it', 'el'], true) ? $nl_lang : 'es';
  $__t = [
    'es' => ['unsub_yes' => 'Sí, darme de baja', 'unsub_no' => 'No, seguir suscrito', 'confirm' => 'Sí, confirmar mi email', 'home' => 'Volver al inicio', 'again' => 'Volver a suscribirme', 'prefs' => 'Elegir medios'],
    'en' => ['unsub_yes' => 'Yes, unsubscribe me', 'unsub_no' => 'No, keep me subscribed', 'confirm' => 'Yes, confirm my email', 'home' => 'Back to home', 'again' => 'Subscribe again', 'prefs' => 'Choose outlets'],
    'de' => ['unsub_yes' => 'Ja, abmelden', 'unsub_no' => 'Nein, angemeldet bleiben', 'confirm' => 'Ja, meine E-Mail bestätigen', 'home' => 'Zur Startseite', 'again' => 'Erneut anmelden', 'prefs' => 'Medien wählen'],
    'ca' => ['unsub_yes' => 'Sí, donar-me de baixa', 'unsub_no' => 'No, continuar subscrit', 'confirm' => 'Sí, confirmar el meu email', 'home' => 'Tornar a l\'inici', 'again' => 'Tornar a subscriure\'m', 'prefs' => 'Triar mitjans'],
    'fr' => ['unsub_yes' => 'Oui, me désabonner', 'unsub_no' => 'Non, rester abonné', 'confirm' => 'Oui, confirmer mon e-mail', 'home' => 'Retour à l’accueil', 'again' => 'Me réabonner', 'prefs' => 'Choisir les médias'],
    'it' => ['unsub_yes' => 'Sì, annulla la mia iscrizione', 'unsub_no' => 'No, resto iscritto', 'confirm' => 'Sì, conferma la mia e-mail', 'home' => 'Torna alla home', 'again' => 'Iscriviti di nuovo', 'prefs' => 'Scegli le testate'],
    'el' => ['unsub_yes' => 'Ναι, διαγράψτε με', 'unsub_no' => 'Όχι, θέλω να παραμείνω εγγεγραμμένος/η', 'confirm' => 'Ναι, επιβεβαιώνω το e-mail μου', 'home' => 'Επιστροφή στην αρχική', 'again' => 'Νέα εγγραφή', 'prefs' => 'Επιλογή μέσων'],
  ][$__nlL];
@endphp
{{-- Página genérica de estado de la newsletter (confirmación / baja / error): respaldo para los temas que no traen la suya --}}
@php $state = $nl_state ?? 'error'; @endphp
<div style="min-height:55vh;display:flex;align-items:center;justify-content:center;padding:48px 16px">
  <div style="width:100%;max-width:520px;border:1px solid rgba(128,128,128,.25);border-radius:14px;padding:36px 30px;text-align:center">
    <h1 style="font-size:1.6rem;margin:0 0 .8rem">{{ $nl_title ?? 'Newsletter' }}</h1>
    <p style="margin:0 0 1.4rem;line-height:1.6">{{ $nl_message ?? '' }}</p>
    @if($state === 'confirm_unsubscribe')
    <form method="POST" action="{{ $nl_action ?? '' }}" style="display:flex;gap:.7rem;justify-content:center;flex-wrap:wrap">
      {!! csrf_field() !!}
      <input type="hidden" name="lang" value="{{ $__nlL }}">
      <button type="submit" style="padding:.65rem 1.2rem;border:0;border-radius:8px;background:#c0392b;color:#fff;cursor:pointer;font:inherit">{{ $__t['unsub_yes'] }}</button>
      <a href="{{ url('/') }}" style="padding:.65rem 1.2rem;border:1px solid rgba(128,128,128,.5);border-radius:8px;text-decoration:none;color:inherit">{{ $__t['unsub_no'] }}</a>
    </form>
    @elseif($state === 'confirm_subscribe')
    {{-- Paso de confirmación del alta: solo se confirma al pulsar (los antivirus del correo abren los enlaces solos) --}}
    <form method="POST" action="{{ $nl_action ?? '' }}" style="display:flex;gap:.7rem;justify-content:center;flex-wrap:wrap">
      {!! csrf_field() !!}
      <input type="hidden" name="lang" value="{{ $__nlL }}">
      <button type="submit" style="padding:.65rem 1.2rem;border:0;border-radius:8px;background:#1e8449;color:#fff;cursor:pointer;font:inherit">{{ $__t['confirm'] }}</button>
    </form>
    @else
    <div style="display:flex;gap:.7rem;justify-content:center;flex-wrap:wrap">
      @if(!empty($nl_prefs_url))
      <a href="{{ $nl_prefs_url }}" style="display:inline-block;padding:.65rem 1.2rem;border-radius:8px;background:#1e8449;color:#fff;text-decoration:none">{{ $nl_prefs_label ?? $__t['prefs'] }}</a>
      @endif
      <a href="{{ url('/') }}" style="display:inline-block;padding:.65rem 1.2rem;border-radius:8px;background:#222;color:#fff;text-decoration:none">{{ $__t['home'] }}</a>
    </div>
    @endif
  </div>
</div>
@endsection
