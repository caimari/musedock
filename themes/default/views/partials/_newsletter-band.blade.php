{{-- Bloque de newsletter común a todos los medios: mismo diseño neutro en todos, sin heredar colores ni tipografía del sitio.
     Ajuste `newsletter_band`: sitios donde sale, separados por comas → top (bajo la cabecera, solo portada),
     article (al final de cada artículo) y footer (encima del pie, en todas las páginas). Vacío = no sale.
     Vista previa sin activar nada: añadir ?nlband=top|article|footer a cualquier dirección. --}}
@php
  $__nbOn = array_filter(array_map('trim', explode(',', (string) site_setting('newsletter_band', ''))));
  $__nbPrev = is_string($_GET['nlband'] ?? null) ? $_GET['nlband'] : '';
  $__nbShow = in_array($nbPlace, $__nbOn, true) || $__nbPrev === $nbPlace;
@endphp
@if($__nbShow)
@php
  $__nbL = detectLanguage();
  $__nbL = in_array($__nbL, ['es', 'en', 'de', 'ca', 'fr', 'it', 'el'], true) ? $__nbL : 'es';
  $__nbSite = (string) site_setting('site_name', '');
  $__nbTx = [
    'es' => ['Ayúdanos a crecer: apúntate a la newsletter', 'Es gratis, y cada lector cuenta para un medio independiente como %s. Te das de baja cuando quieras.'],
    'en' => ['Help us grow: join the newsletter', 'It’s free, and every reader counts for an independent outlet like %s. Unsubscribe whenever you want.'],
    'de' => ['Hilf uns zu wachsen: Abonniere den Newsletter', 'Er ist kostenlos, und für ein unabhängiges Medium wie %s zählt jede Leserin und jeder Leser. Abmeldung jederzeit möglich.'],
    'ca' => ['Ajuda’ns a créixer: apunta’t a la newsletter', 'És gratis, i cada lector compta per a un mitjà independent com %s. Et pots donar de baixa quan vulguis.'],
    'fr' => ['Aidez-nous à grandir : abonnez-vous à la newsletter', 'C’est gratuit, et chaque lecteur compte pour un média indépendant comme %s. Désabonnez-vous quand vous voulez.'],
    'it' => ['Aiutaci a crescere: iscriviti alla newsletter', 'È gratis e ogni lettore conta per una testata indipendente come %s. Puoi annullare l’iscrizione quando vuoi.'],
    'el' => ['Βοηθήστε μας να μεγαλώσουμε: εγγραφείτε στο newsletter', 'Είναι δωρεάν, και κάθε αναγνώστης μετράει για ένα ανεξάρτητο μέσο όπως το %s. Μπορείτε να διαγραφείτε όποτε θέλετε.'],
  ][$__nbL];
  // Al final de cada artículo, una invitación propia (pedido del usuario 20-12-2026)
  if ($nbPlace === 'article') {
      $__nbTx = [
        'es' => ['¿Nos ayudas a llegar a más gente?', 'Si te ha gustado esta historia, apúntate a la newsletter de %s: es gratis, te llegan las nuevas entrevistas y reportajes, y te das de baja cuando quieras.'],
        'en' => ['Will you help us reach more people?', 'If you enjoyed this story, join the %s newsletter: it’s free, you’ll get our new interviews and features, and you can unsubscribe at any time.'],
        'de' => ['Hilfst du uns, mehr Menschen zu erreichen?', 'Wenn dir diese Geschichte gefallen hat, abonniere den Newsletter von %s: kostenlos, mit unseren neuen Interviews und Reportagen, jederzeit kündbar.'],
        'ca' => ['Ens ajudes a arribar a més gent?', 'Si t’ha agradat aquesta història, apunta’t a la newsletter de %s: és gratis, et duu ses noves entrevistes i reportatges, i et pots donar de baixa quan vulguis.'],
        'fr' => ['Nous aidez-vous à toucher plus de lecteurs ?', 'Si cet article vous a plu, abonnez-vous à la newsletter de %s : c’est gratuit, vous recevrez nos nouveaux entretiens et reportages, et vous pourrez vous désabonner à tout moment.'],
        'it' => ['Ci aiuti a raggiungere più persone?', 'Se questa storia ti è piaciuta, iscriviti alla newsletter di %s: è gratis, riceverai le nostre nuove interviste e i nostri reportage, e potrai annullare l’iscrizione in qualsiasi momento.'],
        'el' => ['Θα μας βοηθήσετε να φτάσουμε σε περισσότερους ανθρώπους;', 'Αν σας άρεσε αυτή η ιστορία, εγγραφείτε στο newsletter του %s: είναι δωρεάν, θα λαμβάνετε τις νέες μας συνεντεύξεις και τα ρεπορτάζ μας, και μπορείτε να διαγραφείτε οποιαδήποτε στιγμή.'],
      ][$__nbL];
      $__nbTitle = $__nbTx[0];
      $__nbIntro = sprintf($__nbTx[1], $__nbSite);
  } else {
      $__nbTitle = trim((string) site_setting('footer_newsletter_title_' . $__nbL, '')) ?: $__nbTx[0];
      $__nbIntro = trim((string) site_setting('footer_newsletter_intro_' . $__nbL, '')) ?: sprintf($__nbTx[1], $__nbSite);
  }
@endphp
<style>
.mdnlb,.mdnlb *{box-sizing:border-box !important;font-family:system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif !important;letter-spacing:normal !important;text-transform:none !important;text-shadow:none !important;float:none !important}
.mdnlb{display:block !important;clear:both;width:100%;margin:0 !important;padding:36px 20px !important;background:#f4f4f2 !important;border-top:1px solid #dededa !important;border-bottom:1px solid #dededa !important;color:#1c1c1c !important;text-align:left !important}
/* Con la franja de Instagram debajo comparten fondo: sin línea entre los dos */
.mdnlb--footer:has(~ .ig-strip){border-bottom:0 !important;padding-bottom:24px !important}
.mdnlb--article{margin:36px 0 !important;padding:26px 24px !important;border:1px solid #dededa !important;border-radius:8px !important}
.mdnlb .mdnlb-in{display:grid !important;grid-template-columns:minmax(0,1fr) minmax(0,1.25fr);gap:20px 48px;align-items:center;max-width:1060px;margin:0 auto !important;padding:0 !important}
.mdnlb--article .mdnlb-in{grid-template-columns:minmax(0,1fr);gap:14px}
.mdnlb .mdnlb-t{display:block;margin:0 0 6px !important;padding:0 !important;border:0 !important;font-size:22px !important;line-height:1.25 !important;font-weight:700 !important;font-style:normal !important;color:#1c1c1c !important}
.mdnlb .mdnlb-p{margin:0 !important;font-size:15px !important;line-height:1.5 !important;color:#4a4a4a !important}
.mdnlb form{margin:0 !important;padding:0 !important;width:100%}
.mdnlb .mdnlb-row{display:flex !important;gap:8px;margin:0 !important}
.mdnlb .mdnlb-row input{flex:1 1 auto;width:auto !important;min-width:0;height:46px !important;margin:0 !important;padding:0 14px !important;border:1px solid #9a9a95 !important;border-radius:6px !important;background:#fff !important;color:#1c1c1c !important;font-size:16px !important;box-shadow:none !important}
.mdnlb .mdnlb-row button{flex:0 0 auto;width:auto !important;height:46px !important;margin:0 !important;padding:0 20px !important;border:0 !important;border-radius:6px !important;background:#1c1c1c !important;color:#fff !important;font-size:15px !important;font-weight:600 !important;line-height:1 !important;cursor:pointer;box-shadow:none !important}
.mdnlb .mdnlb-row button:hover{background:#3d3d3d !important}
.mdnlb .mdnlb-row input:focus-visible,.mdnlb .mdnlb-row button:focus-visible{outline:2px solid #1c62b9 !important;outline-offset:2px}
.mdnlb .mdnlb-consent{margin:10px 0 0 !important;padding:0 !important;font-size:12.5px !important;line-height:1.45 !important;font-weight:400 !important;color:#4a4a4a !important;cursor:pointer}
.mdnlb .mdnlb-consent span{font-size:12.5px !important;line-height:1.45 !important;color:#4a4a4a !important}
.mdnlb .mdnlb-consent a{color:#1c1c1c !important;text-decoration:underline !important;font-size:inherit !important}
.mdnlb .mdnlb-consent input[type=checkbox]{width:16px !important;height:16px !important;position:static !important;opacity:1 !important;appearance:auto !important;-webkit-appearance:auto !important}
.mdnlb .md-nl-msg{margin:14px 0 0 !important;padding:12px 14px !important;border:1px solid #cfcfca !important;border-radius:6px !important;background:#fff !important;font-size:14px !important;line-height:1.5 !important;font-weight:500 !important}
.mdnlb .md-nl-msg:empty{display:none !important}
/* Si la página ya trae su propio formulario de newsletter (p. ej. contacto), el de encima del pie no se repite */
main:has(form[action$="/newsletter/subscribe"]) ~ .mdnlb--footer{display:none !important}
/* En las páginas de artículo ya está la invitación al final del texto: no se repite encima del pie */
body:has(.mdnlb--article) .mdnlb--footer{display:none !important}
@media (max-width:767px){.mdnlb{padding:28px 18px !important}.mdnlb .mdnlb-in{grid-template-columns:minmax(0,1fr)}}
@media (max-width:420px){.mdnlb .mdnlb-row{flex-direction:column}.mdnlb .mdnlb-row input,.mdnlb .mdnlb-row button{width:100% !important;flex:0 0 46px}}
</style>
<section class="mdnlb mdnlb--{{ $nbPlace }}" aria-label="{{ $__nbTitle }}">
  <div class="mdnlb-in">
    <div><div class="mdnlb-t" role="heading" aria-level="2">{{ $__nbTitle }}</div><p class="mdnlb-p">{{ $__nbIntro }}</p></div>
    {!! render_newsletter_box(['prefix' => 'mdnlb', 'lang' => $__nbL]) !!}
  </div>
</section>
@endif
