{{--
  Posición de la imagen destacada en las tarjetas (punto focal).
  Guarda «X% Y%» en featured_image_position; vacío = automático (Services\CardAutoFocus busca
  la cara al guardar; sin caras, centrada). Las webs lo aplican en cualquier plantilla (Services\CardImagePosition).
--}}
@php
  $cardPosValue = old('featured_image_position', isset($post) ? ($post->featured_image_position ?? '') : '');
  $cardAutoValue = '';
  if (isset($post) && !empty($post->featured_image_autofocus) && $post->featured_image_autofocus !== 'none'
      && ($post->featured_image_autofocus_src ?? null) === ($post->featured_image ?? null)) {
    $cardAutoValue = (string) $post->featured_image_autofocus;
  }
@endphp
<div class="mt-3" id="card-position-box">
  <label class="form-label mb-1"><i class="bi bi-crosshair"></i> {{ __('blog.post.card_position') }}</label>
  <input type="hidden" name="featured_image_position" id="featured_image_position" value="{{ $cardPosValue }}">
  <div id="card-position-frame"
       style="position:relative;width:100%;aspect-ratio:16/10;border-radius:8px;overflow:hidden;background-color:#e9ecef;background-size:cover;background-repeat:no-repeat;background-position:50% 50%;cursor:crosshair;user-select:none;touch-action:none">
    <span id="card-position-dot" style="position:absolute;left:50%;top:50%;width:18px;height:18px;margin:-9px 0 0 -9px;border:2px solid #fff;border-radius:50%;box-shadow:0 0 0 2px rgba(0,0,0,.45);pointer-events:none"></span>
    <span id="card-position-empty" class="text-muted small" style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center">{{ __('blog.post.card_position_no_image') }}</span>
  </div>
  <div class="d-flex flex-wrap gap-1 mt-2">
    <button type="button" class="btn btn-sm btn-outline-primary" data-card-auto>{{ __('blog.post.card_position_auto') }}</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-card-pos="50 0">{{ __('blog.post.card_position_top') }}</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-card-pos="50 50">{{ __('blog.post.card_position_center') }}</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-card-pos="50 100">{{ __('blog.post.card_position_bottom') }}</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-card-pos="0 50">{{ __('blog.post.card_position_left') }}</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-card-pos="100 50">{{ __('blog.post.card_position_right') }}</button>
    <span class="small text-muted align-self-center ms-1" id="card-position-label"></span>
  </div>
  <small class="text-muted d-block mt-1">{{ __('blog.post.card_position_help') }}</small>
</div>
<script>
(function () {
  var input = document.getElementById('featured_image');
  var hidden = document.getElementById('featured_image_position');
  var frame = document.getElementById('card-position-frame');
  var dot = document.getElementById('card-position-dot');
  var empty = document.getElementById('card-position-empty');
  var label = document.getElementById('card-position-label');
  if (!input || !hidden || !frame) return;

  function clamp(v) { v = Math.round(v); return v < 0 ? 0 : (v > 100 ? 100 : v); }
  var autoPos = @json($cardAutoValue);
  var autoLabel = @json(__('blog.post.card_position_auto'));
  var autoPending = @json(__('blog.post.card_position_auto_pending'));
  // explicit = elegida a mano (se guarda); si no, vacío = encuadre automático.
  function setPos(x, y, explicit) {
    x = clamp(x); y = clamp(y);
    hidden.value = explicit ? (x + '% ' + y + '%') : '';
    frame.style.backgroundPosition = x + '% ' + y + '%';
    dot.style.left = x + '%'; dot.style.top = y + '%';
    dot.style.borderStyle = explicit ? 'solid' : 'dashed';
    label.textContent = explicit ? hidden.value : (autoPos ? autoLabel + ': ' + autoPos : autoPending);
  }
  function setAuto() {
    var a = (autoPos || '').match(/(\d+)%\s+(\d+)%/);
    setPos(a ? +a[1] : 50, a ? +a[2] : 50, false);
  }
  var m = (hidden.value || '').match(/(\d+(?:\.\d+)?)%\s+(\d+(?:\.\d+)?)%/);
  if (m) setPos(parseFloat(m[1]), parseFloat(m[2]), true); else setAuto();

  var lastUrl = null;
  function syncImage() {
    var url = (input.value || '').trim();
    if (url === lastUrl) return;
    if (lastUrl !== null) { autoPos = ''; setAuto(); } // imagen nueva: se encuadrará sola al guardar
    lastUrl = url;
    frame.style.backgroundImage = url ? 'url("' + url.replace(/"/g, '%22') + '")' : 'none';
    empty.style.display = url ? 'none' : 'flex';
    dot.style.display = url ? '' : 'none';
  }
  syncImage();
  input.addEventListener('input', syncImage);
  input.addEventListener('change', syncImage);
  setInterval(syncImage, 800); // el gestor de medios cambia el valor sin lanzar eventos

  var dragging = false;
  function fromEvent(e) {
    var r = frame.getBoundingClientRect();
    setPos((e.clientX - r.left) / r.width * 100, (e.clientY - r.top) / r.height * 100, true);
  }
  frame.addEventListener('pointerdown', function (e) { if (!input.value) return; dragging = true; frame.setPointerCapture(e.pointerId); fromEvent(e); });
  frame.addEventListener('pointermove', function (e) { if (dragging) fromEvent(e); });
  frame.addEventListener('pointerup', function () { dragging = false; });
  frame.addEventListener('pointercancel', function () { dragging = false; });
  document.querySelectorAll('[data-card-pos]').forEach(function (b) {
    b.addEventListener('click', function () { var p = b.getAttribute('data-card-pos').split(' '); setPos(+p[0], +p[1], true); });
  });
  document.querySelectorAll('[data-card-auto]').forEach(function (b) { b.addEventListener('click', setAuto); });
})();
</script>
