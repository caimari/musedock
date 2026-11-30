@extends('layouts.app')

@section('title')
{{ ($nl_title ?? 'Newsletter') . ' | ' . ($siteName ?? site_setting('site_name', 'MuseDock')) }}
@endsection

@section('description')
{{ $nl_message ?? '' }}
@endsection

@push('styles')
<style>
  .nl-status-area {
    min-height: 62vh;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 60px 18px;
    background: #f6f9fe;
  }
  .nl-status-card {
    width: 100%;
    max-width: 520px;
    background: #ffffff;
    border: 1px solid #e6ecf5;
    border-radius: 16px;
    box-shadow: 0 12px 40px rgba(24, 39, 75, 0.08);
    padding: 40px 36px;
    text-align: center;
  }
  .nl-status-icon {
    width: 74px;
    height: 74px;
    border-radius: 50%;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 34px;
    margin-bottom: 20px;
  }
  .nl-status-icon.ok      { background: #e7f7ee; color: #1a9c5b; }
  .nl-status-icon.bye     { background: #eef2f9; color: #52627a; }
  .nl-status-icon.error   { background: #fdecec; color: #d3453f; }
  .nl-status-card h1 {
    font-size: 1.5rem;
    font-weight: 700;
    color: #1f2a3d;
    margin: 0 0 10px;
  }
  .nl-status-card p {
    font-size: 0.98rem;
    color: #5a6a80;
    line-height: 1.55;
    margin: 0 0 26px;
  }
  .nl-status-actions {
    display: flex;
    gap: 10px;
    justify-content: center;
    flex-wrap: wrap;
  }
  .nl-btn {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 11px 22px;
    border-radius: 9px;
    font-size: 0.9rem;
    font-weight: 600;
    text-decoration: none;
    transition: all .15s ease;
    border: 1px solid transparent;
  }
  .nl-btn-primary { background: #2f6df6; color: #fff; }
  .nl-btn-primary:hover { background: #2159d8; color: #fff; }
  .nl-btn-ghost { background: #fff; color: #2f4a6b; border-color: #d3dded; }
  .nl-btn-ghost:hover { background: #f2f6fc; color: #1f3350; }
</style>
@endpush

@section('content')
@php
  $__nlL = in_array($nl_lang ?? 'es', ['es', 'en', 'de', 'ca'], true) ? $nl_lang : 'es';
  $__t = [
    'es' => ['unsub_yes' => 'Sí, darme de baja', 'unsub_no' => 'No, seguir suscrito', 'confirm' => 'Sí, confirmar mi email', 'home' => 'Volver al inicio', 'again' => 'Volver a suscribirme', 'prefs' => 'Elegir medios'],
    'en' => ['unsub_yes' => 'Yes, unsubscribe me', 'unsub_no' => 'No, keep me subscribed', 'confirm' => 'Yes, confirm my email', 'home' => 'Back to home', 'again' => 'Subscribe again', 'prefs' => 'Choose outlets'],
    'de' => ['unsub_yes' => 'Ja, abmelden', 'unsub_no' => 'Nein, angemeldet bleiben', 'confirm' => 'Ja, meine E-Mail bestätigen', 'home' => 'Zur Startseite', 'again' => 'Erneut anmelden', 'prefs' => 'Medien wählen'],
    'ca' => ['unsub_yes' => 'Sí, donar-me de baixa', 'unsub_no' => 'No, continuar subscrit', 'confirm' => 'Sí, confirmar el meu email', 'home' => 'Tornar a l\'inici', 'again' => 'Tornar a subscriure\'m', 'prefs' => 'Triar mitjans'],
  ][$__nlL];
@endphp
@php
  $state = $nl_state ?? 'error';
  $iconClass = in_array($state, ['confirmed', 'confirm_subscribe'], true) ? 'ok' : ($state === 'unsubscribed' ? 'bye' : 'error');
  $iconFa    = $state === 'confirmed' ? 'fa-check' : ($state === 'confirm_subscribe' ? 'fa-envelope' : ($state === 'unsubscribed' ? 'fa-envelope-o' : 'fa-exclamation'));
@endphp
<div class="nl-status-area">
  <div class="nl-status-card">
    <div class="nl-status-icon {{ $iconClass }}"><i class="fa {{ $iconFa }}"></i></div>
    <h1>{{ $nl_title ?? 'Newsletter' }}</h1>
    <p>{{ $nl_message ?? '' }}</p>
    @if($state === 'confirm_unsubscribe')
    {{-- Paso de confirmación: la baja solo se hace al pulsar el botón --}}
    <form method="POST" action="{{ $nl_action ?? '' }}" class="nl-status-actions">
      {!! csrf_field() !!}
      <input type="hidden" name="lang" value="{{ $__nlL }}">
      <button type="submit" class="nl-btn nl-btn-primary" style="background:#c0392b;cursor:pointer;">{{ $__t['unsub_yes'] }}</button>
      <a href="{{ url('/') }}" class="nl-btn nl-btn-ghost">{{ $__t['unsub_no'] }}</a>
    </form>
    @elseif($state === 'confirm_subscribe')
    {{-- Paso de confirmación del alta: solo se confirma al pulsar (los antivirus del correo abren los enlaces solos) --}}
    <form method="POST" action="{{ $nl_action ?? '' }}" class="nl-status-actions">
      {!! csrf_field() !!}
      <input type="hidden" name="lang" value="{{ $__nlL }}">
      <button type="submit" class="nl-btn nl-btn-primary" style="background:#1e8449;cursor:pointer;">{{ $__t['confirm'] }}</button>
    </form>
    @else
    <div class="nl-status-actions">
      @if(!empty($nl_prefs_url))
      <a href="{{ $nl_prefs_url }}" class="nl-btn nl-btn-primary" style="background:#1e8449;">{{ $nl_prefs_label ?? $__t['prefs'] }}</a>
      @endif
      <a href="{{ url('/') }}" class="nl-btn nl-btn-primary">{{ $__t['home'] }}</a>
      @if(($nl_showResubscribe ?? false))
      <a href="{{ url('/') }}#newsletter" class="nl-btn nl-btn-ghost">{{ $__t['again'] }}</a>
      @endif
    </div>
    @endif
  </div>
</div>
@endsection
