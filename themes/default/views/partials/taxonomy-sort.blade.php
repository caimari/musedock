@php
// Selector de orden para los índices de etiquetas y categorías.
// Ordena en el navegador los hijos de [data-tx-sort-list] usando data-name y data-count (sin URLs nuevas).
$__txLang = detectLanguage();
$__txL = match ($__txLang) {
    'en' => ['label' => 'Sort by', 'az' => 'A–Z', 'za' => 'Z–A', 'count' => 'Most posts'],
    'ca' => ['label' => 'Ordena per', 'az' => 'A–Z', 'za' => 'Z–A', 'count' => 'Més articles'],
    default => ['label' => 'Ordenar por', 'az' => 'A–Z', 'za' => 'Z–A', 'count' => 'Más artículos'],
};
@endphp
<div class="tx-sort" role="group" aria-label="{{ $__txL['label'] }}">
    <span class="tx-sort-label">{{ $__txL['label'] }}</span>
    <button type="button" class="tx-sort-btn is-active" data-tx-sort="az" aria-pressed="true">{{ $__txL['az'] }}</button>
    <button type="button" class="tx-sort-btn" data-tx-sort="za" aria-pressed="false">{{ $__txL['za'] }}</button>
    <button type="button" class="tx-sort-btn" data-tx-sort="count" aria-pressed="false">{{ $__txL['count'] }}</button>
</div>
<style>
.tx-sort{display:flex;flex-wrap:wrap;align-items:center;justify-content:flex-end;gap:6px;margin:0 0 4px}
.tx-sort-label{font-family:'JetBrains Mono','Fira Mono','Courier New',monospace;font-size:11px;letter-spacing:.07em;text-transform:uppercase;color:#6b7280;margin-right:4px}
.tx-sort .tx-sort-btn{font-family:'JetBrains Mono','Fira Mono','Courier New',monospace;font-size:11px;font-weight:500;letter-spacing:.07em;text-transform:uppercase;line-height:1.7;border:1px solid #d1d5db;background:#fff;color:#111;border-radius:3px;padding:3px 10px;cursor:pointer;box-shadow:none}
.tx-sort .tx-sort-btn:hover{border-color:#111}
.tx-sort .tx-sort-btn.is-active{background:#111;border-color:#111;color:#fff}
@media(max-width:575px){.tx-sort{justify-content:flex-start}}
</style>
<script>
(function(){
  function init(){
    var box = document.querySelector('.tx-sort');
    var list = document.querySelector('[data-tx-sort-list]');
    if (!box || !list) return;
    var coll = new Intl.Collator(document.documentElement.lang || 'es', {sensitivity: 'base', numeric: true});
    var items = Array.prototype.slice.call(list.children);
    function apply(mode){
      items.sort(function(a, b){
        var na = a.getAttribute('data-name') || '', nb = b.getAttribute('data-name') || '';
        if (mode === 'count') {
          var d = (+b.getAttribute('data-count') || 0) - (+a.getAttribute('data-count') || 0);
          return d !== 0 ? d : coll.compare(na, nb);
        }
        return mode === 'za' ? coll.compare(nb, na) : coll.compare(na, nb);
      });
      items.forEach(function(el){ list.appendChild(el); });
      box.querySelectorAll('[data-tx-sort]').forEach(function(btn){
        var on = btn.getAttribute('data-tx-sort') === mode;
        btn.classList.toggle('is-active', on);
        btn.setAttribute('aria-pressed', on ? 'true' : 'false');
      });
    }
    box.addEventListener('click', function(e){
      var btn = e.target.closest('[data-tx-sort]');
      if (btn) { e.preventDefault(); apply(btn.getAttribute('data-tx-sort')); }
    });
    apply('az');
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
</script>
