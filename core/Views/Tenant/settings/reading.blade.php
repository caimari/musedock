@extends('layouts.app')

@section('title', $title)

@section('content')
<div class="row g-4">
  <div class="col-12 col-xl-9">
<div class="card">
  <div class="card-header">
    <h3 class="card-title">Ajustes de lectura</h3>
  </div>

  <div class="card-body">
    <form method="POST" action="/{{ admin_path() }}/settings/reading">
      {!! csrf_field() !!}

      <!-- Tu página de inicio muestra -->
      <div class="card mb-4">
        <div class="card-header bg-light">
          <h5 class="mb-0">Tu página de inicio muestra</h5>
        </div>
        <div class="card-body">
          <div class="mb-3">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="show_on_front" id="show_posts" value="posts"
                @if(($settings['show_on_front'] ?? 'posts') === 'posts') checked @endif>
              <label class="form-check-label" for="show_posts">
                <strong>Tus últimas entradas</strong>
                <small class="d-block text-muted">Muestra los posts más recientes del blog en la página de inicio</small>
              </label>
            </div>
          </div>

          <div class="mb-3">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="show_on_front" id="show_page" value="page"
                @if(($settings['show_on_front'] ?? 'posts') === 'page') checked @endif>
              <label class="form-check-label" for="show_page">
                <strong>Una página estática</strong> (seleccionar abajo)
                <small class="d-block text-muted">Muestra una página específica como página de inicio</small>
              </label>
            </div>
          </div>

          @if(!empty($blog_posts))
          <div class="mb-3">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="show_on_front" id="show_post" value="post"
                @if(($settings['show_on_front'] ?? 'posts') === 'post') checked @endif>
              <label class="form-check-label" for="show_post">
                <strong>Un post estático</strong> (seleccionar abajo)
                <small class="d-block text-muted">Muestra un post específico del blog como página de inicio</small>
              </label>
            </div>
          </div>
          @endif

          <div class="row mt-4" id="static-page-selector" style="display: {{ ($settings['show_on_front'] ?? 'posts') === 'page' ? 'block' : 'none' }};">
            <div class="col-12">
              <div class="mb-3">
                <label class="form-label">Página de inicio:</label>
                <select name="page_on_front" class="form-select">
                  <option value="">— Elegir —</option>
                  @foreach($pages as $page)
                    <option value="{{ $page['id'] }}" @if(($settings['page_on_front'] ?? '') == $page['id']) selected @endif>
                      {{ !empty(trim($page['title'] ?? '')) ? $page['title'] : ($page['slug'] ?? '(Sin título)') }}
                    </option>
                  @endforeach
                </select>
                <small class="text-muted">Página que se mostrará como inicio</small>
              </div>
            </div>
          </div>

          @if(!empty($blog_posts))
          <div class="row mt-4" id="static-post-selector" style="display: {{ ($settings['show_on_front'] ?? 'posts') === 'post' ? 'block' : 'none' }};">
            <div class="col-12">
              <div class="mb-3">
                <label class="form-label">Post de inicio:</label>
                <select name="post_on_front" class="form-select">
                  <option value="">— Elegir —</option>
                  @foreach($blog_posts as $post)
                    <option value="{{ $post['id'] }}" @if(($settings['post_on_front'] ?? '') == $post['id']) selected @endif>
                      {{ $post['title'] }}
                    </option>
                  @endforeach
                </select>
                <small class="text-muted">Post del blog que se mostrará como inicio</small>
              </div>
            </div>
          </div>
          @endif
        </div>
      </div>

      <!-- Número de entradas -->
      <div class="card mb-4">
        <div class="card-header bg-light">
          <h5 class="mb-0">Número de entradas a mostrar</h5>
        </div>
        <div class="card-body">
          <div class="row">
            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Número máximo de entradas a mostrar en el sitio</label>
                <div class="input-group">
                  <input type="number" name="posts_per_page" class="form-control" value="{{ $settings['posts_per_page'] ?? '10' }}" min="1" max="100">
                  <span class="input-group-text">entradas</span>
                </div>
                <small class="text-muted">Controla cuántos posts se muestran por página en el blog</small>
              </div>
            </div>

            <div class="col-md-6">
              <div class="mb-3">
                <label class="form-label">Número máximo de entradas a mostrar en el feed</label>
                <div class="input-group">
                  <input type="number" name="posts_per_rss" class="form-control" value="{{ $settings['posts_per_rss'] ?? '10' }}" min="1" max="50">
                  <span class="input-group-text">elementos</span>
                </div>
                <small class="text-muted">
                  Controla cuántos posts recientes aparecen en el feed RSS (<code>/feed</code>), usado por lectores como Feedly o agregadores de noticias.
                  No afecta al sitemap ni a la indexación en buscadores: todas tus entradas publicadas siguen apareciendo en el <code>sitemap.xml</code>.
                </small>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Estructura de URLs del blog -->
      <div class="card mb-4">
        <div class="card-header bg-light">
          <h5 class="mb-0">Estructura de URLs del blog</h5>
        </div>
        <div class="card-body">
          @php
            $currentPrefix = $settings['blog_url_prefix'] ?? 'blog';
            $hasBlogPrefix = ($currentPrefix !== '');
          @endphp

          <div class="mb-3">
            <div class="form-check mb-2">
              <input class="form-check-input" type="radio" name="blog_url_mode" id="blog_url_with_prefix" value="prefix"
                @if($hasBlogPrefix) checked @endif>
              <label class="form-check-label" for="blog_url_with_prefix">
                <strong>Con prefijo</strong>
                <small class="d-block text-muted">Los posts se acceden con un prefijo en la URL (ej: /blog/mi-post)</small>
              </label>
            </div>

            <div id="blog-prefix-input" class="ms-4 mb-3" style="display: {{ $hasBlogPrefix ? 'block' : 'none' }};">
              <label class="form-label">Nombre del prefijo</label>
              <div class="input-group" style="max-width: 400px;">
                <span class="input-group-text">/</span>
                <input type="text" name="blog_url_prefix" id="blog_url_prefix_input" class="form-control"
                  value="{{ $currentPrefix }}" placeholder="blog"
                  pattern="[a-z0-9\-]+" title="Solo letras minúsculas, números y guiones">
                <span class="input-group-text">/mi-post</span>
              </div>
              <small class="text-muted">Solo letras minúsculas, números y guiones. Ejemplos: blog, noticias, articulos</small>
            </div>
          </div>

          <div class="mb-3">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="blog_url_mode" id="blog_url_no_prefix" value="none"
                @if(!$hasBlogPrefix) checked @endif>
              <label class="form-check-label" for="blog_url_no_prefix">
                <strong>Sin prefijo</strong>
                <small class="d-block text-muted">Los posts se acceden directamente desde la raíz (ej: /mi-post)</small>
              </label>
            </div>

            <div id="blog-list-path-input" class="ms-4 mt-3" style="display: {{ $hasBlogPrefix ? 'none' : 'block' }};">
              <label class="form-label" for="blog_list_path_input">Dirección del listado de artículos</label>
              <div class="input-group" style="max-width: 400px;">
                <span class="input-group-text">/</span>
                <input type="text" name="blog_list_path" id="blog_list_path_input" class="form-control"
                  value="{{ $settings['blog_list_path'] ?? '' }}" placeholder="blog"
                  pattern="[a-z0-9\-]*" maxlength="40" title="Solo letras minúsculas, números y guiones">
              </div>
              <small class="text-muted d-block">Vacío = <code>/blog</code>. Ejemplos: articulos, stories, ideas. <code>/blog</code> redirige siempre aquí, el sitemap se actualiza solo y, si cambias un nombre anterior, la dirección vieja redirige (301) a la nueva, también en cada idioma.</small>

              <label class="form-label mt-3" for="blog_section_title_input">Título de la sección</label>
              <input type="text" name="blog_section_title" id="blog_section_title_input" class="form-control" style="max-width: 400px;"
                value="{{ $settings['blog_section_title'] ?? '' }}" placeholder="Blog" maxlength="60">
              <small class="text-muted">Lo que se ve en el título del listado y en las migas de pan (p. ej. Artículos, Stories).</small>

              <label class="form-label mt-3" for="blog_sections_input">Categorías con dirección propia</label>
              <input type="text" name="blog_sections" id="blog_sections_input" class="form-control" style="max-width: 400px;"
                value="{{ $settings['blog_sections'] ?? '' }}" placeholder="guias, noticias" maxlength="200">
              <small class="text-muted d-block">Slugs de categorías separados por comas. Cada una tiene su listado en <code>/slug</code> (en vez de <code>/category/slug</code>) y sus artículos dejan de salir en la portada y en el listado principal. La dirección de los artículos no cambia.</small>
            </div>
          </div>

          <div class="alert alert-info mb-0 mt-3">
            <i class="bi bi-eye"></i> <strong>Vista previa:</strong>
            <span id="blog-url-preview">{{ $_SERVER['HTTP_HOST'] ?? 'dominio.com' }}/<span id="prefix-preview">{{ $hasBlogPrefix ? $currentPrefix . '/' : '' }}</span>ejemplo-de-post</span>
          </div>
        </div>
      </div>

      <!-- Estructura de URLs de Páginas -->
      <div class="card mb-4">
        <div class="card-header bg-light">
          <h5 class="mb-0">Estructura de URLs de Páginas</h5>
        </div>
        <div class="card-body">
          @php
            $currentPagePrefix = $settings['page_url_prefix'] ?? 'p';
            $hasPagePrefix = ($currentPagePrefix !== '');
          @endphp

          <div class="mb-3">
            <div class="form-check mb-2">
              <input class="form-check-input" type="radio" name="page_url_mode" id="page_url_with_prefix" value="prefix"
                @if($hasPagePrefix) checked @endif>
              <label class="form-check-label" for="page_url_with_prefix">
                <strong>Con prefijo</strong>
                <small class="d-block text-muted">Las páginas se acceden con un prefijo en la URL (ej: /p/nosotros)</small>
              </label>
            </div>

            <div id="page-prefix-input" class="ms-4 mb-3" style="display: {{ $hasPagePrefix ? 'block' : 'none' }};">
              <label class="form-label">Nombre del prefijo</label>
              <div class="input-group" style="max-width: 400px;">
                <span class="input-group-text">/</span>
                <input type="text" name="page_url_prefix" id="page_url_prefix_input" class="form-control"
                  value="{{ $currentPagePrefix }}" placeholder="p"
                  pattern="[a-z0-9\-]+" title="Solo letras minúsculas, números y guiones">
                <span class="input-group-text">/mi-pagina</span>
              </div>
              <small class="text-muted">Solo letras minúsculas, números y guiones. Ejemplos: p, paginas, pages</small>
            </div>
          </div>

          <div class="mb-3">
            <div class="form-check">
              <input class="form-check-input" type="radio" name="page_url_mode" id="page_url_no_prefix" value="none"
                @if(!$hasPagePrefix) checked @endif>
              <label class="form-check-label" for="page_url_no_prefix">
                <strong>Sin prefijo</strong>
                <small class="d-block text-muted">Las páginas se acceden directamente desde la raíz (ej: /nosotros)</small>
              </label>
            </div>
          </div>

          <div class="alert alert-info mb-0 mt-3">
            <i class="bi bi-eye"></i> <strong>Vista previa:</strong>
            <span id="page-url-preview">{{ $_SERVER['HTTP_HOST'] ?? 'dominio.com' }}/<span id="page-prefix-preview">{{ $hasPagePrefix ? $currentPagePrefix . '/' : '' }}</span>nosotros</span>
          </div>
        </div>
      </div>

      <!-- Opciones de visualización -->
      <div class="card mb-4">
        <div class="card-header bg-light">
          <h5 class="mb-0">Opciones de visualización</h5>
        </div>
        <div class="card-body">
          <div class="form-check form-switch">
            <input class="form-check-input" type="checkbox" name="blog_show_views" id="blog_show_views" value="1"
              @if(($settings['blog_show_views'] ?? '1') === '1') checked @endif>
            <label class="form-check-label" for="blog_show_views">
              <strong>Mostrar número de visitas en los posts</strong>
            </label>
          </div>
          <small class="text-muted d-block mt-2">
            <i class="bi bi-info-circle"></i> Si se desactiva, el contador de visitas no se mostrará en la página del post.
          </small>

          <hr>

          <div class="mb-3" style="max-width: 560px;">
            <label class="form-label" for="blog_comments_mode">Sistema de comentarios</label>
            @php
              $commentsMode = (string)($settings['blog_comments_mode'] ?? 'on');
            @endphp
            <select class="form-select" id="blog_comments_mode" name="blog_comments_mode">
              <option value="on" @if($commentsMode === 'on') selected @endif>Activado: las entradas nuevas admiten comentarios</option>
              <option value="off_default" @if($commentsMode === 'off_default') selected @endif>Apagado por defecto: las entradas nuevas no los traen, pero se pueden activar entrada a entrada</option>
              <option value="off" @if($commentsMode === 'off') selected @endif>Desactivado del todo: no se muestran ni se aceptan comentarios en ninguna entrada</option>
            </select>
            <small class="text-muted d-block mt-1">«Apagado por defecto» no cambia las entradas ya publicadas; solo el valor inicial de las nuevas. Con «Desactivado del todo» los comentarios ya recibidos se conservan, pero dejan de mostrarse.</small>
          </div>

          <div class="mb-3" style="max-width: 560px;">
            <label class="form-label" for="blog_comments_approval_mode">Aprobación de comentarios</label>
            @php
              $approvalMode = (string)($settings['blog_comments_approval_mode'] ?? 'trusted_authors');
            @endphp
            <select class="form-select" id="blog_comments_approval_mode" name="blog_comments_approval_mode">
              <option value="trusted_authors" @if($approvalMode === 'trusted_authors') selected @endif>Aprobar automáticamente solo autores ya aprobados (Recomendado)</option>
              <option value="manual" @if($approvalMode === 'manual') selected @endif>Siempre moderar (pendiente)</option>
              <option value="auto_approve" @if($approvalMode === 'auto_approve') selected @endif>Aprobar automáticamente todos</option>
            </select>
            <small class="text-muted d-block mt-1">Modo tipo WordPress: el recomendado reduce fricción sin perder control anti-spam.</small>
          </div>

          <div class="mb-3" style="max-width: 340px;">
            <label class="form-label" for="blog_comments_spam_links_threshold">Marcar como spam desde</label>
            <div class="input-group">
              <input
                type="number"
                min="1"
                max="20"
                step="1"
                class="form-control"
                id="blog_comments_spam_links_threshold"
                name="blog_comments_spam_links_threshold"
                value="{{ (int)($settings['blog_comments_spam_links_threshold'] ?? 3) }}"
              >
              <span class="input-group-text">enlaces</span>
            </div>
            <small class="text-muted d-block mt-1">Si un comentario tiene este número de enlaces o más, se marcará como spam.</small>
          </div>

          <div class="form-check form-switch mt-3">
            <input class="form-check-input" type="checkbox" name="blog_comments_captcha_enabled" id="blog_comments_captcha_enabled" value="1"
              @if(($settings['blog_comments_captcha_enabled'] ?? '0') === '1') checked @endif>
            <label class="form-check-label" for="blog_comments_captcha_enabled">
              <strong>Activar CAPTCHA adaptativo en comentarios</strong>
            </label>
          </div>
          <small class="text-muted d-block mt-2">
            <i class="bi bi-shield-check"></i> Solo se pedirá CAPTCHA cuando haya un pico de spam.
          </small>

          <div class="mt-3" style="max-width: 340px;">
            <label class="form-label" for="blog_comments_captcha_spam_threshold">Umbral de spam (últimas 24h)</label>
            <input
              type="number"
              min="1"
              max="200"
              step="1"
              class="form-control"
              id="blog_comments_captcha_spam_threshold"
              name="blog_comments_captcha_spam_threshold"
              value="{{ (int)($settings['blog_comments_captcha_spam_threshold'] ?? 5) }}"
            >
            <small class="text-muted d-block mt-1">Cuando se alcanzan estos comentarios marcados como spam, el formulario exigirá CAPTCHA.</small>
          </div>
        </div>
      </div>

      <!-- Visibilidad en motores de búsqueda -->
      <div class="card mb-4">
        <div class="card-header bg-light">
          <h5 class="mb-0">Visibilidad en los motores de búsqueda</h5>
        </div>
        <div class="card-body">
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="blog_public" id="blog_public" value="0"
              @if(($settings['blog_public'] ?? '1') == '0') checked @endif>
            <label class="form-check-label" for="blog_public">
              <strong>Pedir a los motores de búsqueda que no indexen este sitio</strong>
            </label>
          </div>
          <small class="text-muted d-block mt-2">
            <i class="bi bi-info-circle"></i> Depende de los motores de búsqueda atender esta petición o no.
          </small>
        </div>
      </div>

      <div class="d-flex justify-content-end">
        <button type="submit" class="btn btn-primary">
          <i class="bi bi-save"></i> Guardar cambios
        </button>
      </div>
    </form>
  </div>
</div>

<script>
// ─── Blog URL prefix ───
document.querySelectorAll('input[name="blog_url_mode"]').forEach(radio => {
  radio.addEventListener('change', function() {
    const prefixInput = document.getElementById('blog-prefix-input');
    const prefixPreview = document.getElementById('prefix-preview');
    const inputField = document.getElementById('blog_url_prefix_input');

    const listPathInput = document.getElementById('blog-list-path-input');
    if (this.value === 'prefix') {
      prefixInput.style.display = 'block';
      if (listPathInput) listPathInput.style.display = 'none';
      const val = inputField.value.trim() || 'blog';
      prefixPreview.textContent = val + '/';
    } else {
      prefixInput.style.display = 'none';
      if (listPathInput) listPathInput.style.display = 'block';
      prefixPreview.textContent = '';
    }
  });
});
const listPathField = document.getElementById('blog_list_path_input');
if (listPathField) {
  listPathField.addEventListener('input', function() {
    this.value = this.value.toLowerCase().replace(/[^a-z0-9\-]/g, '');
  });
}

// Actualizar preview al escribir
const prefixField = document.getElementById('blog_url_prefix_input');
if (prefixField) {
  prefixField.addEventListener('input', function() {
    const val = this.value.replace(/[^a-z0-9\-]/g, '').trim();
    this.value = val;
    document.getElementById('prefix-preview').textContent = val ? val + '/' : '';
  });
}

// ─── Page URL prefix ───
document.querySelectorAll('input[name="page_url_mode"]').forEach(radio => {
  radio.addEventListener('change', function() {
    const prefixInput = document.getElementById('page-prefix-input');
    const prefixPreview = document.getElementById('page-prefix-preview');
    const inputField = document.getElementById('page_url_prefix_input');

    if (this.value === 'prefix') {
      prefixInput.style.display = 'block';
      const val = inputField.value.trim() || 'p';
      prefixPreview.textContent = val + '/';
    } else {
      prefixInput.style.display = 'none';
      prefixPreview.textContent = '';
    }
  });
});

const pagePrefixField = document.getElementById('page_url_prefix_input');
if (pagePrefixField) {
  pagePrefixField.addEventListener('input', function() {
    const val = this.value.replace(/[^a-z0-9\-]/g, '').trim();
    this.value = val;
    document.getElementById('page-prefix-preview').textContent = val ? val + '/' : '';
  });
}

// Mostrar/ocultar selectores según la opción seleccionada
document.querySelectorAll('input[name="show_on_front"]').forEach(radio => {
  radio.addEventListener('change', function() {
    const pageSelector = document.getElementById('static-page-selector');
    const postSelector = document.getElementById('static-post-selector');

    // Ocultar ambos por defecto
    if (pageSelector) pageSelector.style.display = 'none';
    if (postSelector) postSelector.style.display = 'none';

    // Mostrar el selector correspondiente
    if (this.value === 'page' && pageSelector) {
      pageSelector.style.display = 'block';
    } else if (this.value === 'post' && postSelector) {
      postSelector.style.display = 'block';
    }
  });
});
</script>

  </div>
  <aside class="col-xl-3 d-none d-xl-block" aria-label="Opciones de Ajustes">
    @include('settings.partials.sidebar', ['active' => 'reading'])
  </aside>
</div>
@endsection
