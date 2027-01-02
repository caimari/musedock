@php
$nlEn=detectLanguage()==='en';
// Textos del formulario por idioma (es, en, de, ca); otros idiomas → es
$nlLg = in_array(detectLanguage(), ['es','en','de','ca','fr','it','el'], true) ? detectLanguage() : 'es';
$nlTx = [
  'es' => ['title' => 'Newsletter de %s', 'intro' => 'Nuestras novedades en tu correo. Te das de baja cuando quieras.', 'ph' => 'Tu correo electrónico', 'btn' => 'Suscribirme', 'consent' => 'Quiero recibir la newsletter de %s. Cómo tratamos tus datos:', 'privacy' => 'política de privacidad', 'net' => 'Quiero conocer también los otros medios de la red', 'net2' => '(podrás elegirlos después).', 'small' => 'Confirma tu correo para completar la suscripción. Puedes darte de baja cuando quieras.'],
  'en' => ['title' => '%s newsletter', 'intro' => 'Our news in your inbox. Unsubscribe whenever you want.', 'ph' => 'Your email address', 'btn' => 'Subscribe', 'consent' => 'I want to receive the %s newsletter. How we handle your data:', 'privacy' => 'privacy policy', 'net' => 'I also want to discover the other outlets in the', 'net2' => 'network (I will choose them later).', 'small' => 'Confirm your email to complete your subscription. Unsubscribe whenever you wish.'],
  'de' => ['title' => '%s-Newsletter', 'intro' => 'Unsere Neuigkeiten in deinem Postfach. Du kannst dich jederzeit abmelden.', 'ph' => 'Deine E-Mail-Adresse', 'btn' => 'Abonnieren', 'consent' => 'Ich möchte den Newsletter von %s erhalten. Wie wir deine Daten verarbeiten:', 'privacy' => 'Datenschutzerklärung', 'net' => 'Ich möchte auch die anderen Medien des Netzwerks', 'net2' => 'kennenlernen (Auswahl später).', 'small' => 'Bestätige deine E-Mail-Adresse, um das Abonnement abzuschließen. Du kannst dich jederzeit abmelden.'],
  'ca' => ['title' => 'Newsletter de %s', 'intro' => 'Les nostres novetats al teu correu. Et pots donar de baixa quan vulguis.', 'ph' => 'El teu correu electrònic', 'btn' => 'Subscriu-m\'hi', 'consent' => 'Vull rebre la newsletter de %s. Com tractam les teves dades:', 'privacy' => 'política de privacitat', 'net' => 'Vull conèixer també els altres mitjans de la xarxa', 'net2' => '(els podràs triar després).', 'small' => 'Confirma el teu correu per completar la subscripció. Et pots donar de baixa quan vulguis.'],
  'fr' => ['title' => 'Newsletter de %s', 'intro' => 'Nos nouveautés dans votre boîte mail. Désabonnez-vous quand vous voulez.', 'ph' => 'Votre adresse e-mail', 'btn' => 'S’abonner', 'consent' => 'Je souhaite recevoir la newsletter de %s. Comment nous traitons vos données :', 'privacy' => 'politique de confidentialité', 'net' => 'Je souhaite aussi découvrir les autres médias du réseau', 'net2' => '(je les choisirai plus tard).', 'small' => 'Confirmez votre adresse e-mail pour finaliser l’abonnement. Vous pouvez vous désabonner à tout moment.'],
  'it' => ['title' => 'Newsletter di %s', 'intro' => 'Le nostre novità nella tua casella di posta. Puoi annullare l’iscrizione quando vuoi.', 'ph' => 'Il tuo indirizzo e-mail', 'btn' => 'Iscriviti', 'consent' => 'Voglio ricevere la newsletter di %s. Come trattiamo i tuoi dati:', 'privacy' => 'informativa sulla privacy', 'net' => 'Voglio scoprire anche le altre testate della rete', 'net2' => '(le sceglierò più tardi).', 'small' => 'Conferma la tua e-mail per completare l’iscrizione. Puoi annullarla quando vuoi.'],
  'el' => ['title' => 'Newsletter του %s', 'intro' => 'Τα νέα μας στο e-mail σας. Μπορείτε να διαγραφείτε όποτε θέλετε.', 'ph' => 'Η διεύθυνση e-mail σας', 'btn' => 'Εγγραφή', 'consent' => 'Θέλω να λαμβάνω το newsletter του %s. Πώς χειριζόμαστε τα δεδομένα σας:', 'privacy' => 'πολιτική απορρήτου', 'net' => 'Θέλω να γνωρίσω και τα άλλα μέσα του δικτύου', 'net2' => '(θα τα επιλέξω αργότερα).', 'small' => 'Επιβεβαιώστε το e-mail σας για να ολοκληρωθεί η εγγραφή. Μπορείτε να διαγραφείτε όποτε θέλετε.'],
][$nlLg];
// Texto de consentimiento único (v4, core/helpers.php newsletter_consent_parts): noticias, convocatorias, ofertas e invitaciones
$__nc = newsletter_consent_parts($nlLg);
$nlTx['consent'] = $__nc['lead'] . ' ' . $__nc['privacy_lead'];
$nlTx['privacy'] = $__nc['privacy'];
$nlSuccess=flash('success');$nlError=flash('error');
// Texto del botón: blanco si el fondo (color de títulos del pie) es oscuro; color del pie si es claro (p. ej. dorado sobre azul)
$nlBtnBg=ltrim((string)themeOption('footer.footer_heading_color','#222222'),'#');
$nlBtnTx='#fff';
if(preg_match('/^[0-9a-f]{6}$/i',$nlBtnBg)){[$nlR,$nlG,$nlB]=array_map('hexdec',str_split($nlBtnBg,2));if((0.299*$nlR+0.587*$nlG+0.114*$nlB)>150){$nlBtnTx=(string)themeOption('footer.footer_bg_color','#111111');}}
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
/* Botón siempre visible: los estilos generales de botón del tema lo dejaban blanco sobre blanco (2026-12-12).
   Especificidad baja a propósito: el custom.css de cada sitio puede seguir cambiándolo. */
.md-footer-newsletter .md-nl-fields button{background:var(--footer-heading-color,#222);border-color:var(--footer-heading-color,#222);color:{{ $nlBtnTx }}}
.md-footer-newsletter .md-nl-fields button:hover{opacity:.88}
/* Casillas de consentimiento: centradas respecto a su texto y separadas de él (12-12-2026) */
.md-footer-newsletter .md-nl-consent{display:flex !important;align-items:center;gap:10px;text-align:left}
.md-footer-newsletter .md-nl-consent input[type=checkbox]{margin:0 !important;flex:0 0 auto;width:16px;height:16px;position:static;opacity:1}
/* Título y frase a tamaño de pie (los h3 del tema salían enormes, en dos líneas) */
.md-footer-newsletter h3{font-size:19px;line-height:1.3}
.md-footer-newsletter>p{font-size:14px;line-height:1.55}
/* En el pie por columnas la del boletín era estrecha (texto en muchas líneas): más ancha y a la derecha en escritorio */
@media (min-width:992px){footer .row>div:has(>.md-footer-newsletter),footer .row>div:has(>*>.md-footer-newsletter){flex:0 0 40%;max-width:40%;margin-left:auto}}
/* Pie «banner» (p. ej. ibestff, 13-12-2026): bloque más alargado y bajo; los tamaños grandes del tema lo hacían enorme */
@media (min-width:992px){footer.footer-banner .row>div:has(>*>.md-footer-newsletter),footer .footer-banner .row>div:has(>*>.md-footer-newsletter){flex:0 0 58%;max-width:58%}}
.footer-banner .md-footer-newsletter h3{font-size:17px !important;margin:0 0 4px !important}
.footer-banner .md-footer-newsletter>p{font-size:13px !important;margin:0 0 10px !important}
.footer-banner .md-footer-newsletter .md-nl-fields input{height:38px !important;font-size:13px !important;padding:0 10px !important}
.footer-banner .md-footer-newsletter .md-nl-fields button{height:38px !important;font-size:13px !important;padding:0 16px !important}
.footer-banner .md-footer-newsletter .md-nl-consent{font-size:11.5px !important;line-height:1.4 !important;margin-top:8px !important}
.footer-banner .md-footer-newsletter .md-nl-consent input[type=checkbox]{width:14px;height:14px}
.footer-banner .md-footer-newsletter small{font-size:11px !important;margin-top:6px !important}
</style>
<section class="md-footer-newsletter" id="footer-newsletter" aria-labelledby="footer-newsletter-title">
@php
  // Título y frase por idioma (Ajustes → Footer); vacíos = «Newsletter de <sitio>» y frase genérica
  $nlL = detectLanguage();
  $nlSiteName = (string) site_setting('site_name', '');
  $nlTitle = trim((string) site_setting('footer_newsletter_title_' . $nlL, '')) ?: ($nlSiteName !== '' ? sprintf($nlTx['title'], $nlSiteName) : 'Newsletter');
  $nlIntro = trim((string) site_setting('footer_newsletter_intro_' . $nlL, '')) ?: $nlTx['intro'];
@endphp
{{-- $nlForceColor: lo pasa el pie «minimal», cuyo color de títulos no está pensado para este bloque --}}
@php
  $__nlFc = preg_match('/^#[0-9a-fA-F]{3,6}$/', (string) ($nlForceColor ?? '')) ? $nlForceColor : '';
  $__nlH3Style = $__nlFc !== '' ? ' style="color: ' . $__nlFc . ' !important"' : '';
  $__nlPStyle = $__nlFc !== '' ? ' style="color: ' . $__nlFc . ' !important; opacity: .85"' : '';
@endphp
<h3 id="footer-newsletter-title"{!! $__nlH3Style !!}>{{ $nlTitle }}</h3>
<p{!! $__nlPStyle !!}>{{ $nlIntro }}</p>
@if($nlSuccess)<p class="md-newsletter-status" role="status">{{ $nlSuccess }}</p>@endif
@if($nlError)<p class="md-newsletter-status md-newsletter-error" role="alert">{{ $nlError }}</p>@endif
<form method="POST" action="{{ url('/newsletter/subscribe') }}">
{!! csrf_field() !!}
<input type="hidden" name="_page_url" value="{{ $_SERVER['REQUEST_URI'] ?? '/' }}">
{{-- Antispam sin captcha (hora de carga firmada + campo trampa) --}}
<input type="hidden" name="_ft" value="{{ form_time_token() }}">
{{-- Prueba de JavaScript contra el bombardeo de suscripciones: se rellena al escribir el correo o al enviar --}}
<input type="hidden" name="_jsv" value="1"><input type="hidden" name="_js" value="">
<script>(function(){var f=document.currentScript.closest('form');if(!f)return;function p(){var t=f.querySelector('input[name="_ft"]'),j=f.querySelector('input[name="_js"]');if(t&&j)j.value=t.value.split('').reverse().join('');}f.addEventListener('input',p,{once:true});f.addEventListener('submit',p);})();</script>
<div style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;" aria-hidden="true"><input type="text" name="_hp_web" value="" tabindex="-1" autocomplete="off"></div>
<input type="hidden" name="lang" value="{{ in_array(detectLanguage(), ['es','en','de','ca','fr','it','el'], true) ? detectLanguage() : 'es' }}">
<label class="md-nl-label" for="footer-newsletter-email">Email</label>
<div class="md-nl-fields"><input id="footer-newsletter-email" type="email" name="email" required maxlength="254" autocomplete="email" placeholder="{{ $nlTx['ph'] }}"><button type="submit">{{ $nlTx['btn'] }} <span aria-hidden="true">→</span></button></div>
<label class="md-nl-consent"><input type="checkbox" name="newsletter_consent" value="1" required><span>{{ sprintf($nlTx['consent'], site_setting('site_name','')) }} <a href="{{ page_url('privacy') }}">{{ $nlTx['privacy'] }}</a>.</span></label>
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
    // Nombre visible de la red (p. ej. «Muse Layer» cuando la lista la guarda NY Cultura); si no hay, el del dueño
    $nlNetName = \Screenart\Musedock\Database::connect()->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'newsletter_network_name'");
    $nlNetName->execute([$nlOwner]);
    $nlNetName = trim((string) $nlNetName->fetchColumn());
    if ($nlNet && $nlNetName !== '') { $nlNet['name'] = $nlNetName; }
  }
@endphp
@if($nlNet)
<label class="md-nl-consent"><input type="checkbox" name="newsletter_more" value="1"><span>{{ $nlTx['net'] }} <a href="{{ $nlNetUrl }}" target="_blank" rel="noopener">{{ $nlNet['name'] }}</a> {{ $nlTx['net2'] }}</span></label>
@endif
<small>{{ $nlTx['small'] }}</small>
</form>
</section>
