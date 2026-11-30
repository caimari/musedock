@extends('layouts::app')

@section('title', $title)

@section('content')
<div class="app-content">
  <div class="container-fluid">
    <h2 class="mb-3"><i class="bi bi-gear me-2"></i>{{ $title }}</h2>

    @if (session('success'))
    <script>document.addEventListener('DOMContentLoaded', function () { Swal.fire({ icon: 'success', title: {!! json_encode(session('success')) !!}, toast: true, position: 'top-end', showConfirmButton: false, timer: 3000, timerProgressBar: true }); });</script>
    @endif

    <form method="POST" action="{{ admin_url('shop/settings') }}">
      @csrf
      <div class="row">
        <div class="col-lg-8">
          <div class="card mb-3">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-credit-card me-2"></i>Stripe</h5></div>
            <div class="card-body">
              {{-- Los secretos nunca se devuelven al navegador: se muestra solo si hay uno guardado (cifrado) --}}
              <div class="mb-3">
                <label class="form-label">Stripe Secret Key</label>
                <input type="password" class="form-control" name="stripe_secret_key" value="" autocomplete="new-password" placeholder="{{ $shopSettings['stripe_secret_key_mask'] !== '' ? 'Guardada ' . $shopSettings['stripe_secret_key_mask'] . ' (déjalo vacío para conservarla)' : 'sk_live_...' }}">
                @if($shopSettings['stripe_secret_key_mask'] !== '')
                <div class="form-text">Guardada {{ $shopSettings['stripe_secret_key_mask'] }}. Escribe una nueva solo si quieres cambiarla.</div>
                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="clear_stripe_secret_key" value="1" id="clear_stripe_secret_key"><label class="form-check-label" for="clear_stripe_secret_key">Borrar la clave guardada</label></div>
                @endif
              </div>
              <div class="mb-3">
                <label class="form-label">Stripe Publishable Key</label>
                <input type="text" class="form-control" name="stripe_publishable_key" value="{{ e($shopSettings['stripe_publishable_key']) }}" placeholder="pk_live_...">
              </div>
              <div class="mb-3">
                <label class="form-label">Stripe Webhook Secret</label>
                <input type="password" class="form-control" name="stripe_webhook_secret" value="" autocomplete="new-password" placeholder="{{ $shopSettings['stripe_webhook_secret_mask'] !== '' ? 'Guardado ' . $shopSettings['stripe_webhook_secret_mask'] . ' (déjalo vacío para conservarlo)' : 'whsec_...' }}">
                @if($shopSettings['stripe_webhook_secret_mask'] !== '')
                <div class="form-text">Guardado {{ $shopSettings['stripe_webhook_secret_mask'] }}. Escribe uno nuevo solo si quieres cambiarlo.</div>
                <div class="form-check mt-1"><input class="form-check-input" type="checkbox" name="clear_stripe_webhook_secret" value="1" id="clear_stripe_webhook_secret"><label class="form-check-label" for="clear_stripe_webhook_secret">Borrar el secreto guardado</label></div>
                @endif
              </div>
            </div>
          </div>
          <div class="card mb-3">
            <div class="card-header"><h5 class="mb-0"><i class="bi bi-sliders me-2"></i>General</h5></div>
            <div class="card-body">
              <div class="row">
                <div class="col-md-4 mb-3">
                  <label class="form-label">Moneda</label>
                  <select class="form-select" name="default_currency">
                    <option value="eur" {{ $shopSettings['default_currency'] === 'eur' ? 'selected' : '' }}>EUR</option>
                    <option value="usd" {{ $shopSettings['default_currency'] === 'usd' ? 'selected' : '' }}>USD</option>
                  </select>
                </div>
                <div class="col-md-4 mb-3">
                  <label class="form-label">IVA (%)</label>
                  <input type="number" class="form-control" name="default_tax_rate" value="{{ e($shopSettings['default_tax_rate']) }}" step="0.01">
                </div>
                <div class="col-md-4 mb-3">
                  <label class="form-label">Email notificaciones</label>
                  <input type="email" class="form-control" name="order_email" value="{{ e($shopSettings['order_email']) }}">
                </div>
              </div>
            </div>
          </div>
          <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1"></i> Guardar</button>
        </div>
      </div>
    </form>
  </div>
</div>
@endsection
