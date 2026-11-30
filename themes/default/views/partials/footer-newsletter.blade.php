@php
$nlEn=detectLanguage()==='en';
$nlSuccess=flash('success');$nlError=flash('error');
@endphp
{{-- Estilo base neutro (especificidad 0 con :where): hereda los colores del pie; el custom.css de cada sitio manda --}}
<style>
:where(.md-footer-newsletter h3){font-size:18px;line-height:1.3;margin:0 0 10px;font-weight:600;color:var(--footer-heading-color,inherit)}
:where(.md-footer-newsletter>p){font-size:13px;line-height:1.6;margin:0 0 14px;color:var(--footer-text-color,inherit)}
:where(.md-footer-newsletter .md-nl-label){position:absolute;left:-9999px}
:where(.md-footer-newsletter .md-nl-fields){display:flex;gap:6px}
:where(.md-footer-newsletter .md-nl-fields input){flex:1;min-width:0;height:40px;padding:0 10px;border:1px solid rgba(127,127,127,.5);border-radius:4px;background:#fff;color:#111;font-size:13px}
:where(.md-footer-newsletter .md-nl-fields button){flex-shrink:0;height:40px;padding:0 14px;border:1px solid currentColor;border-radius:4px;background:transparent;color:var(--footer-text-color,inherit);font-size:13px;font-weight:600;cursor:pointer;white-space:nowrap}
:where(.md-footer-newsletter .md-nl-consent){display:flex;gap:8px;align-items:flex-start;margin:10px 0 0;font-size:11.5px;line-height:1.45;color:var(--footer-text-color,inherit)}
:where(.md-footer-newsletter .md-nl-consent input){margin-top:2px;flex:0 0 auto}
:where(.md-footer-newsletter .md-nl-consent a){text-decoration:underline;color:inherit}
:where(.md-footer-newsletter small){display:block;margin-top:10px;font-size:11px;line-height:1.5;opacity:.8;color:var(--footer-text-color,inherit)}
</style>
<section class="md-footer-newsletter" id="footer-newsletter" aria-labelledby="footer-newsletter-title">
@php
  // Título y frase por idioma (Ajustes → Footer); vacíos = «Newsletter de <sitio>» y frase genérica
  $nlL = detectLanguage();
  $nlSiteName = (string) site_setting('site_name', '');
  $nlTitle = trim((string) site_setting('footer_newsletter_title_' . $nlL, '')) ?: ($nlEn ? trim($nlSiteName . ' newsletter') : 'Newsletter' . ($nlSiteName !== '' ? ' de ' . $nlSiteName : ''));
  $nlIntro = trim((string) site_setting('footer_newsletter_intro_' . $nlL, '')) ?: ($nlEn ? 'Our news in your inbox. Unsubscribe whenever you want.' : 'Nuestras novedades en tu correo. Te das de baja cuando quieras.');
@endphp
<h3 id="footer-newsletter-title">{{ $nlTitle }}</h3>
<p>{{ $nlIntro }}</p>
@if($nlSuccess)<p class="md-newsletter-status" role="status">{{ $nlSuccess }}</p>@endif
@if($nlError)<p class="md-newsletter-status md-newsletter-error" role="alert">{{ $nlError }}</p>@endif
<form method="POST" action="{{ url('/newsletter/subscribe') }}">
{!! csrf_field() !!}
<input type="hidden" name="_page_url" value="{{ $_SERVER['REQUEST_URI'] ?? '/' }}">
{{-- Antispam sin captcha (hora de carga firmada + campo trampa) --}}
<input type="hidden" name="_ft" value="{{ form_time_token() }}">
<div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true"><input type="text" name="_hp_web" value="" tabindex="-1" autocomplete="off"></div>
<input type="hidden" name="lang" value="{{ in_array(detectLanguage(), ['es','en','de','ca'], true) ? detectLanguage() : 'es' }}">
<label class="md-nl-label" for="footer-newsletter-email">Email</label>
<div class="md-nl-fields"><input id="footer-newsletter-email" type="email" name="email" required maxlength="254" autocomplete="email" placeholder="{{ $nlEn?'Your email address':'Tu correo electrónico' }}"><button type="submit">{{ $nlEn?'Subscribe':'Suscribirme' }} <span aria-hidden="true">→</span></button></div>
<label class="md-nl-consent"><input type="checkbox" name="newsletter_consent" value="1" required><span>{{ $nlEn?'I want to receive the '.site_setting('site_name','').' newsletter. How we handle your data:':'Quiero recibir la newsletter de '.site_setting('site_name','').'. Cómo tratamos tus datos:' }} <a href="{{ page_url('privacy') }}">{{ $nlEn?'privacy policy':'política de privacidad' }}</a>.</span></label>
@php
  // Sitio de una red (lista única, p. ej. Screen Editorial): ofrecer conocer los otros medios
  $nlTid = tenant_id();
  $nlOwner = $nlTid ? \Screenart\Musedock\Services\NewsletterNetwork::ownerFor((int) $nlTid) : null;
  $nlNet = null;
  if ($nlOwner !== null && $nlOwner !== (int) $nlTid) {
    foreach (\Screenart\Musedock\Services\NewsletterNetwork::sites($nlOwner) as $__s) { if ($__s['owner']) { $nlNet = $__s; } }
    $nlNetUrl = \Screenart\Musedock\Database::connect()->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'newsletter_network_url'");
    $nlNetUrl->execute([$nlOwner]);
    $nlNetUrl = (string) ($nlNetUrl->fetchColumn() ?: ('https://' . ($nlNet['domain'] ?? '')));
  }
@endphp
@if($nlNet)
<label class="md-nl-consent"><input type="checkbox" name="newsletter_more" value="1"><span>{{ $nlEn?'I also want to discover the other outlets of the':'Quiero conocer también los otros medios de la red' }} <a href="{{ $nlNetUrl }}" target="_blank" rel="noopener">{{ $nlNet['name'] }}</a> {{ $nlEn?'(I will choose them later).':'(podrás elegirlos después).' }}</span></label>
@endif
<small>{{ $nlEn?'Confirm your email to complete your subscription. Unsubscribe whenever you wish.':'Confirma tu correo para completar la suscripción. Puedes darte de baja cuando quieras.' }}</small>
</form>
</section>
