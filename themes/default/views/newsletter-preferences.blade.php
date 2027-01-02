@extends('layouts.app')

@php
  $__l = in_array($nl_lang ?? 'es', ['es', 'en', 'de', 'ca', 'fr', 'it', 'el'], true) ? $nl_lang : 'es';
  $L = [
    'es' => ['title' => 'Tus newsletters', 'sub' => 'Elige qué medios quieres recibir en', 'sub2' => 'Puedes cambiarlo cuando quieras desde el enlace «mis medios» de cualquier correo.',
             'saved' => 'Guardado. Solo recibirás los medios que tienes marcados.', 'all' => 'Marcar todos', 'net' => ' · lo mejor de toda la red',
             'save' => 'Guardar mi elección', 'unsub' => 'Darme de baja de todo',
             'note' => 'Todos estos medios son del mismo editor: tu email se guarda una sola vez y solo se usa para enviarte lo que elijas aquí. Si lo desmarcas todo, quedarás dado de baja.'],
    'en' => ['title' => 'Your newsletters', 'sub' => 'Choose which outlets you want to receive at', 'sub2' => 'You can change it at any time from the “my outlets” link in any email.',
             'saved' => 'Saved. You will only receive the outlets you have ticked.', 'all' => 'Tick all', 'net' => ' · the best of the whole network',
             'save' => 'Save my choice', 'unsub' => 'Unsubscribe from everything',
             'note' => 'All these outlets belong to the same publisher: your email is stored once and only used to send you what you choose here. If you untick everything, you will be unsubscribed.'],
    'de' => ['title' => 'Ihre Newsletter', 'sub' => 'Wählen Sie, welche Medien Sie erhalten möchten, an', 'sub2' => 'Sie können das jederzeit über den Link „meine Medien“ in jeder E-Mail ändern.',
             'saved' => 'Gespeichert. Sie erhalten nur die markierten Medien.', 'all' => 'Alle markieren', 'net' => ' · das Beste aus dem ganzen Netzwerk',
             'save' => 'Auswahl speichern', 'unsub' => 'Von allem abmelden',
             'note' => 'Alle diese Medien gehören demselben Verlag: Ihre E-Mail wird nur einmal gespeichert und nur für das verwendet, was Sie hier wählen. Wenn Sie alles abwählen, werden Sie abgemeldet.'],
    'ca' => ['title' => 'Les teves newsletters', 'sub' => 'Tria quins mitjans vols rebre a', 'sub2' => 'Ho pots canviar quan vulguis des de l\'enllaç «els meus mitjans» de qualsevol correu.',
             'saved' => 'Desat. Només rebràs els mitjans que tens marcats.', 'all' => 'Marcar-los tots', 'net' => ' · el millor de tota la xarxa',
             'save' => 'Desar la meva tria', 'unsub' => 'Donar-me de baixa de tot',
             'note' => 'Tots aquests mitjans són del mateix editor: el teu email es guarda una sola vegada i només s\'empra per enviar-te el que triïs aquí. Si ho desmarques tot, quedaràs donat de baixa.'],
    'fr' => ['title' => 'Vos newsletters', 'sub' => 'Choisissez les médias que vous souhaitez recevoir à l’adresse', 'sub2' => 'Vous pouvez modifier ce choix à tout moment grâce au lien « mes médias » présent dans chaque e-mail.',
             'saved' => 'Enregistré. Vous ne recevrez que les médias cochés.', 'all' => 'Tout cocher', 'net' => ' · le meilleur de tout le réseau',
             'save' => 'Enregistrer mon choix', 'unsub' => 'Me désabonner de tout',
             'note' => 'Tous ces médias appartiennent au même éditeur : votre adresse e-mail n’est enregistrée qu’une seule fois et ne sert qu’à vous envoyer ce que vous choisissez ici. Si vous décochez tout, vous serez désabonné.'],
    'it' => ['title' => 'Le tue newsletter', 'sub' => 'Scegli le testate che vuoi ricevere all’indirizzo', 'sub2' => 'Puoi cambiare la scelta quando vuoi dal link «le mie testate» presente in ogni e-mail.',
             'saved' => 'Salvato. Riceverai solo le testate selezionate.', 'all' => 'Seleziona tutte', 'net' => ' · il meglio di tutta la rete',
             'save' => 'Salva la mia scelta', 'unsub' => 'Annulla tutte le iscrizioni',
             'note' => 'Tutte queste testate appartengono allo stesso editore: la tua e-mail viene salvata una sola volta e serve soltanto per inviarti ciò che scegli qui. Se deselezioni tutto, la tua iscrizione verrà annullata.'],
    'el' => ['title' => 'Τα newsletter σας', 'sub' => 'Επιλέξτε ποια μέσα θέλετε να λαμβάνετε στη διεύθυνση', 'sub2' => 'Μπορείτε να αλλάξετε την επιλογή σας όποτε θέλετε από τον σύνδεσμο «τα μέσα μου» που υπάρχει σε κάθε e-mail.',
             'saved' => 'Αποθηκεύτηκε. Θα λαμβάνετε μόνο τα μέσα που έχετε επιλέξει.', 'all' => 'Επιλογή όλων', 'net' => ' · τα καλύτερα από όλο το δίκτυο',
             'save' => 'Αποθήκευση της επιλογής μου', 'unsub' => 'Διαγραφή από όλα',
             'note' => 'Όλα αυτά τα μέσα ανήκουν στον ίδιο εκδότη: το e-mail σας αποθηκεύεται μία μόνο φορά και χρησιμοποιείται μόνο για να σας στέλνουμε ό,τι επιλέξετε εδώ. Αν καταργήσετε όλες τις επιλογές, η εγγραφή σας θα διαγραφεί.'],
  ][$__l];
@endphp

@section('title')
{{ ($nl_confirmed_t ?? $L['title']) . ' | ' . site_setting('site_name', 'Newsletter') }}
@endsection

@section('content')
{{-- Elección de medios de una lista de red (NewsletterNetwork): preferencias y paso final de la confirmación. Sirve para todos los temas (respaldo default). --}}
<style>
  .nlp-wrap{min-height:55vh;display:flex;align-items:center;justify-content:center;padding:48px 16px}
  .nlp-card{width:100%;max-width:640px;border:1px solid rgba(128,128,128,.25);border-radius:14px;padding:34px 30px}
  .nlp-card h1{font-size:1.6rem;margin:0 0 .5rem}
  .nlp-card .nlp-sub{margin:0 0 1.3rem;line-height:1.55;opacity:.85}
  .nlp-ok{background:#e9f7ef;color:#1e6b3a;border-radius:8px;padding:.7rem 1rem;margin:0 0 1.2rem;font-size:.95rem;line-height:1.5}
  .nlp-ok strong{display:block;font-size:1.05rem;margin-bottom:.2rem}
  .nlp-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.55rem 1.2rem;margin:0 0 1.4rem}
  .nlp-grid label{display:flex;gap:.55rem;align-items:flex-start;cursor:pointer;line-height:1.35}
  .nlp-grid input{margin-top:.2rem;flex:0 0 auto}
  .nlp-grid small{display:block;opacity:.65;font-size:.78rem}
  .nlp-toggle{grid-column:1/-1;font-weight:600}
  .nlp-all{grid-column:1/-1;padding-bottom:.55rem;margin-bottom:.15rem;border-bottom:1px solid rgba(128,128,128,.2)}
  .nlp-actions{display:flex;gap:.7rem;flex-wrap:wrap;align-items:center}
  .nlp-actions button{padding:.65rem 1.3rem;border:0;border-radius:8px;background:#1e8449;color:#fff;cursor:pointer;font:inherit}
  .nlp-actions a{font-size:.9rem;color:inherit;opacity:.75}
  .nlp-note{margin:1.3rem 0 0;font-size:.8rem;opacity:.65;line-height:1.5}
  @media (max-width:560px){.nlp-grid{grid-template-columns:1fr}}
</style>
<div class="nlp-wrap">
  <div class="nlp-card">
    @if(!empty($nl_confirmed_t))
      <div class="nlp-ok"><strong>{{ $nl_confirmed_t }}</strong>{{ $nl_confirmed ?? '' }}</div>
    @endif
    <h1>{{ $L['title'] }}</h1>
    <p class="nlp-sub">{{ $L['sub'] }} <strong>{{ $nl_email ?? '' }}</strong>. {{ $L['sub2'] }}</p>
    @if(!empty($nl_saved))
      <div class="nlp-ok">{{ $L['saved'] }}</div>
    @endif
    <form method="POST" action="{{ $nl_action ?? '' }}" id="nlp-form">
      {!! csrf_field() !!}
      <input type="hidden" name="lang" value="{{ $__l }}">
      <div class="nlp-grid">
        <label class="nlp-toggle"><input type="checkbox" id="nlp-all"> <span>{{ $L['all'] }}</span></label>
        @foreach(($nl_sites ?? []) as $__s)
          <label class="{{ $__s['owner'] ? 'nlp-all' : '' }}">
            <input type="checkbox" name="sites[]" value="{{ $__s['id'] }}" @checked(in_array($__s['id'], $nl_chosen ?? [], true))>
            <span>
              {{ $__s['name'] }}{{ $__s['owner'] ? $L['net'] : '' }}
              <small>{{ $__s['domain'] }}</small>
            </span>
          </label>
        @endforeach
      </div>
      <div class="nlp-actions">
        <button type="submit">{{ $L['save'] }}</button>
        <a href="{{ $nl_unsubscribe ?? '#' }}">{{ $L['unsub'] }}</a>
      </div>
    </form>
    <p class="nlp-note">{{ $L['note'] }}</p>
  </div>
</div>
<script>
(function () {
  var all = document.getElementById('nlp-all');
  var boxes = Array.prototype.slice.call(document.querySelectorAll('#nlp-form input[name="sites[]"]'));
  if (!all || !boxes.length) return;
  var sync = function () {
    var n = boxes.filter(function (b) { return b.checked; }).length;
    all.checked = n === boxes.length;
    all.indeterminate = n > 0 && n < boxes.length;
  };
  all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); sync(); });
  boxes.forEach(function (b) { b.addEventListener('change', sync); });
  sync();
})();
</script>
@endsection
