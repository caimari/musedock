<?php
namespace Screenart\Musedock\Services;

/**
 * Vista previa de lo que hay en el editor SIN guardar (páginas y entradas del blog).
 *
 * Lo enviado se deja aparte un rato (no toca la página, ni crea revisiones, ni limpia caché) y solo
 * lo puede ver quien lo pidió, en su sitio. Se abre en otra pestaña con una barra Ordenador / Móvil.
 */
final class UnsavedPreview
{
    private const TTL = 7200;

    /** Campos del formulario que cambian lo que se ve; el resto (SEO, estado, fechas...) no se usa. */
    public const PAGE_FIELDS = ['title', 'content', 'base_locale', 'page_template', 'show_slider', 'hide_title', 'slider_title', 'slider_content', 'slider_image'];
    public const POST_FIELDS = ['title', 'content', 'base_locale', 'excerpt', 'featured_image', 'hide_featured_image', 'post_type', 'template',
        'show_hero', 'hide_title', 'hero_title', 'hero_subtitle', 'hero_content', 'hero_image', 'hero_height', 'hero_overlay', 'hero_text_color', 'published_at'];
    /** Casillas: si no llegan es que están desmarcadas. */
    public const CHECKBOXES = ['show_slider', 'hide_title', 'hide_featured_image', 'show_hero'];

    private static function dir(): string
    {
        return dirname(__DIR__, 2) . '/storage/cache/unsaved-preview';
    }

    public static function store(string $type, int $tenantId, array $actor, ?int $id, array $post): string
    {
        $allowed = $type === 'page' ? self::PAGE_FIELDS : self::POST_FIELDS;
        $fields = [];
        foreach ($allowed as $key) {
            if (in_array($key, self::CHECKBOXES, true)) {
                $fields[$key] = (isset($post[$key]) && is_scalar($post[$key]) && (string) $post[$key] !== '' && (string) $post[$key] !== '0') ? 1 : 0;
            } elseif (isset($post[$key]) && is_scalar($post[$key])) {
                $fields[$key] = (string) $post[$key];
            }
        }

        $dir = self::dir();
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new \RuntimeException('unsaved-preview: no se pudo crear la carpeta');
        }
        foreach (glob($dir . '/*.json') ?: [] as $old) {
            if ((int) @filemtime($old) < time() - self::TTL) {
                @unlink($old);
            }
        }

        $token = bin2hex(random_bytes(16));
        $data = [
            'type' => $type,
            'tenant' => $tenantId,
            'actor' => ($actor['type'] ?? '') . ':' . (int) ($actor['id'] ?? 0),
            'id' => $id,
            'fields' => $fields,
        ];
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        if ($json === false || file_put_contents($dir . '/' . $token . '.json', $json, LOCK_EX) === false) {
            throw new \RuntimeException('unsaved-preview: no se pudo guardar');
        }
        @chmod($dir . '/' . $token . '.json', 0660);

        return $token;
    }

    /** Solo la devuelve a quien la pidió, en el mismo sitio y dentro del plazo. */
    public static function load(string $token, int $tenantId, array $actor): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return null;
        }
        $file = self::dir() . '/' . $token . '.json';
        if (!is_file($file) || (int) filemtime($file) < time() - self::TTL) {
            return null;
        }
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data) || (int) ($data['tenant'] ?? 0) !== $tenantId
            || !hash_equals((string) ($data['actor'] ?? ''), ($actor['type'] ?? '') . ':' . (int) ($actor['id'] ?? 0))) {
            return null;
        }

        return $data;
    }

    /**
     * Botón «Vista previa» para el editor. Copia el formulario tal como está (con lo que hay en TinyMCE)
     * a un formulario aparte que se abre en otra pestaña: el formulario de verdad no se toca ni se envía.
     */
    public static function button(string $type, $id, string $formId, string $class = 'btn btn-sm btn-outline-primary'): string
    {
        $url = htmlspecialchars(admin_url('preview-unsaved'), ENT_QUOTES);
        $type = $type === 'page' ? 'page' : 'post';
        $id = ($id !== null && ctype_digit((string) $id)) ? (string) (int) $id : '';
        $btn = 'unsaved-preview-' . bin2hex(random_bytes(4));
        $formIdJs = json_encode($formId);

        return <<<HTML
<button type="button" class="{$class}" id="{$btn}" title="Ver cómo queda en la web lo que hay ahora en el editor, sin guardar">
  <i class="bi bi-eye me-1"></i> Vista previa
</button>
<script>
(function () {
  var btn = document.getElementById('{$btn}');
  if (!btn) return;
  btn.addEventListener('click', function (e) {
    e.preventDefault();
    var src = document.getElementById({$formIdJs});
    if (!src) { alert('No se encuentra el formulario del editor.'); return; }
    try { if (window.tinymce) { window.tinymce.triggerSave(); } } catch (err) {}
    var f = document.createElement('form');
    f.method = 'post';
    f.action = '{$url}';
    f.target = '_blank';
    f.style.display = 'none';
    var add = function (k, v) { var i = document.createElement('input'); i.type = 'hidden'; i.name = k; i.value = v; f.appendChild(i); };
    new FormData(src).forEach(function (v, k) { if (typeof v === 'string' && k !== '_method') add(k, v); });
    add('_preview_type', '{$type}');
    add('_preview_id', '{$id}');
    document.body.appendChild(f);
    f.submit();
    setTimeout(function () { f.remove(); }, 1000);
  });
})();
</script>
HTML;
    }

    /** Pestaña de la vista previa: barra arriba y la página dentro, a ancho de ordenador o de móvil. */
    public static function frame(string $renderUrl, string $title): string
    {
        $src = htmlspecialchars($renderUrl, ENT_QUOTES);
        $t = htmlspecialchars($title !== '' ? $title : 'Sin título', ENT_QUOTES);

        return <<<HTML
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow">
<title>Vista previa · {$t}</title>
<style>
  html,body{margin:0;height:100%;background:#e9ecef;font-family:system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}
  .bar{position:fixed;top:0;left:0;right:0;height:52px;display:flex;align-items:center;gap:12px;padding:0 16px;background:#1f2937;color:#fff;z-index:2;box-sizing:border-box}
  .bar .tag{background:#f59e0b;color:#1f2937;font-weight:700;font-size:12px;padding:4px 10px;border-radius:999px;white-space:nowrap}
  .bar .name{font-size:14px;opacity:.85;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;min-width:0}
  .modes{display:flex;border:1px solid #4b5563;border-radius:8px;overflow:hidden}
  .modes button{background:transparent;color:#e5e7eb;border:0;padding:7px 14px;font-size:13px;cursor:pointer}
  .modes button+button{border-left:1px solid #4b5563}
  .modes button.on{background:#fff;color:#111827;font-weight:600}
  .close{background:transparent;color:#e5e7eb;border:1px solid #4b5563;border-radius:8px;padding:7px 12px;font-size:13px;cursor:pointer}
  .stage{position:absolute;top:52px;left:0;right:0;bottom:0;display:flex;justify-content:center;overflow:auto}
  iframe{border:0;background:#fff;width:100%;height:100%;display:block}
  body.mobile .stage{padding:20px 0}
  body.mobile iframe{width:390px;height:min(844px,calc(100vh - 112px));flex:none;border-radius:24px;box-shadow:0 10px 40px rgba(0,0,0,.25);border:10px solid #111827}
  @media (max-width:640px){.bar .name{display:none}.modes{display:none}}
</style>
</head>
<body>
<div class="bar">
  <span class="tag">VISTA PREVIA · SIN GUARDAR</span>
  <span class="name">{$t}</span>
  <div class="modes">
    <button type="button" data-mode="desktop" class="on">Ordenador</button>
    <button type="button" data-mode="mobile">Móvil</button>
  </div>
  <button type="button" class="close" onclick="window.close()" title="Cierra esta pestaña y sigue en el editor">Cerrar</button>
</div>
<div class="stage"><iframe src="{$src}" title="Vista previa"></iframe></div>
<script>
(function () {
  var set = function (mode) {
    document.body.classList.toggle('mobile', mode === 'mobile');
    document.querySelectorAll('.modes button').forEach(function (b) { b.classList.toggle('on', b.getAttribute('data-mode') === mode); });
    try { localStorage.setItem('musedock_preview_mode', mode); } catch (e) {}
  };
  document.querySelectorAll('.modes button').forEach(function (b) { b.addEventListener('click', function () { set(b.getAttribute('data-mode')); }); });
  var saved = null; try { saved = localStorage.getItem('musedock_preview_mode'); } catch (e) {}
  if (saved === 'mobile') set('mobile');
})();
</script>
</body>
</html>
HTML;
    }
}
