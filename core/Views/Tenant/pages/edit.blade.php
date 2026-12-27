@extends('layouts.app')

@section('title', $title)

@section('content')
<div class="app-content">
  <div class="container-fluid">
    <!-- Navegación y botón añadir página -->
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div class="breadcrumb">
        <a href="{{ route('tenant.pages.index') }}">{{ __('pages.pages') }}</a> <span class="mx-2">/</span> <span>{{ e($Page->title ?? __('pages.editing')) }}</span>
      </div>
      <div class="d-flex gap-2">
        {!! \Screenart\Musedock\Services\UnsavedPreview::button('page', $Page->id, 'pageForm', 'btn btn-sm btn-outline-primary') !!}
        <a href="{{ admin_url('pages') }}/{{ $Page->id }}/revisions" class="btn btn-sm btn-outline-secondary" title="{{ __('pages.view_revisions') }}">
          <i class="bi bi-clock-history me-1"></i> {{ __('pages.revisions') }} @if(isset($Page->revision_count) && $Page->revision_count > 0)({{ $Page->revision_count }})@endif
        </a>
        <a href="{{ admin_url('pages') }}/trash" class="btn btn-sm btn-outline-danger" title="{{ __('pages.view_trash') }}">
          <i class="bi bi-trash me-1"></i> {{ __('pages.trash') }}
        </a>
        <a href="{{ route('tenant.pages.create') }}" class="btn btn-sm btn-primary"><i class="fas fa-plus me-1"></i> {{ __('pages.add_page') }}</a>
      </div>
    </div>

    {{-- Script para SweetAlert2 Toast (MANTENER ESTO) --}}
    {{-- 🔒 SECURITY: JSON encoding con flags de escape para prevenir XSS --}}
    @php
      $flashSuccess = consume_flash('success');
      $flashError = consume_flash('error');
    @endphp
    @if ($flashSuccess)
      <script>
        document.addEventListener('DOMContentLoaded', function () {
          Swal.fire({
            icon: 'success',
            title: <?php echo json_encode($flashSuccess, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3000,
            timerProgressBar: true,
            didOpen: (toast) => {
              toast.addEventListener('mouseenter', Swal.stopTimer);
              toast.addEventListener('mouseleave', Swal.resumeTimer);
            }
          });
        });
      </script>
    @endif
    @if ($flashError)
      <script>
        document.addEventListener('DOMContentLoaded', function () {
          Swal.fire({
            icon: 'error',
            title: <?php echo json_encode($flashError, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 5000,
            timerProgressBar: true,
            didOpen: (toast) => {
              toast.addEventListener('mouseenter', Swal.stopTimer);
              toast.addEventListener('mouseleave', Swal.resumeTimer);
            }
          });
        });
      </script>
    @endif
    {{-- Fin Scripts SweetAlert2 Toast --}}

    <form method="POST" action="{{ route('tenant.pages.update', ['id' => $Page->id]) }}" id="pageForm" enctype="multipart/form-data">
      @method('PUT') {!! csrf_field() !!}
      <input type="hidden" name="_editorial_revision" value="{{ (new \Screenart\Musedock\Services\Editorial\EditorialService(\Screenart\Musedock\Database::connect()))->get('page',(int)tenant_id(),(int)$Page->id)['revision'] }}">
      <div class="row">
        {{-- Columna izquierda (Principal) --}}
        <div class="col-md-9">
          {{-- Card Contenido Principal --}}
          <div class="card mb-4"> 
            <div class="card-body"> {{-- Título, Slug, Editor TinyMCE ... --}}
              {{-- Título --}} 
              <div class="mb-3">
                <input type="text" class="form-control form-control-lg" name="title" id="title-input" value="{{ old('title', $Page->title) }}" placeholder="{{ __('pages.enter_title') }}" required>
              </div>
              {{-- Slug --}}
              <div class="mb-3">
                <label class="form-label mb-1">{{ __('pages.slug') }}</label> 
                <div class="input-group"> 
                  <input type="text" class="form-control" name="slug" id="slug-input" value="{{ old('slug', $Page->slug) }}" required readonly> 
                  <button type="button" class="btn btn-outline-secondary" id="toggle-slug-edit" title="{{ __('pages.edit_slug') }}">
                    <i class="bi bi-lock"></i>
                  </button> 
                </div> 
                <small class="text-muted mt-1 d-inline-block"> 
                  URL: <a href="{{ $Page->getPublicUrl() }}" target="_blank">{{ $Page->getPublicUrl() }}</a> 
                </small> 
                <span id="slug-check-result" class="ms-3 fw-bold"></span> 
              </div>
              {{-- Editor TinyMCE --}}
              <div class="mb-3" id="editor-wrapper">
                {{-- Skeleton Loader - se muestra mientras TinyMCE carga --}}
                <div id="tinymce-skeleton" class="tinymce-skeleton">
                  <div class="tinymce-skeleton-toolbar">
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-separator"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-separator"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-separator"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-btn"></div>
                    <div class="tinymce-skeleton-btn"></div>
                  </div>
                  <div class="tinymce-skeleton-content">
                    <div class="tinymce-skeleton-line"></div>
                    <div class="tinymce-skeleton-line"></div>
                    <div class="tinymce-skeleton-line"></div>
                    <div class="tinymce-skeleton-line"></div>
                    <div class="tinymce-skeleton-line"></div>
                    <div class="tinymce-skeleton-line"></div>
                  </div>
                </div>
                <textarea id="content-editor" name="content" style="display:none !important;">{{ old('content', $Page->content) }}</textarea>
              </div>
            </div> 
          </div>

          {{-- Card Traducciones --}}
          <div class="card mt-4">
            <div class="card-header d-flex justify-content-between align-items-center">
              <strong>{{ __('pages.translations') }}</strong>
              <span class="badge bg-secondary">{{ __('pages.base_language') }}: <span id="base-locale-name">{{ getAvailableLocales()[$Page->base_locale] ?? e($Page->base_locale) }}</span></span>
            </div> 
            <div class="card-body"> 
              <div class="d-flex flex-wrap gap-2" id="translations-container"> 
                @foreach ($locales as $code => $name) 
                  @if($code !== ($Page->base_locale ?? config('app.locale', 'es'))) 
                    <a href="{{ route('tenant.pages.translation.edit', ['id' => $Page->id, 'locale' => $code]) }}" class="btn btn-sm translation-btn {{ isset($translatedLocales[$code]) ? 'btn-outline-success' : 'btn-outline-secondary' }}" data-locale="{{ $code }}"> 
                      {{ $name }} 
                      @if (isset($translatedLocales[$code])) 
                        <i class="ms-1 fas fa-check-circle text-success"></i> 
                      @endif 
                    </a> 
                  @endif 
                @endforeach 
              </div> 
            </div> 
          </div>

          {{-- Card SEO --}}
          @include('partials._seo_fields', ['Page' => $Page])

        </div> {{-- Fin .col-md-9 --}}

        {{-- Sidebar derecha --}}
        <div class="col-md-3">
          {{-- Card Publicar --}}
          <div class="card mb-4">
            <div class="card-header"><strong>{{ __('pages.publish') }}</strong></div>
            <div class="card-body">
              {{-- Estado --}}
              <div class="mb-3">
                <label class="form-label">{{ __('pages.status') }}</label>
                <select class="form-select" name="status" id="status-select">
                  <option value="draft" @selected(old('status', $Page->status) === 'draft')>{{ __('pages.draft') }}</option>
                  <option value="published" @selected(old('status', $Page->status) === 'published')>{{ __('pages.published') }}</option>
                </select>
              </div>

              {{-- Visibilidad --}}
              <div class="mb-3">
                <label class="form-label">{{ __('pages.visibility') }}</label>
                <select class="form-select" name="visibility" id="visibility-select">
                  <option value="public" @selected(old('visibility', $Page->visibility ?? 'public') === 'public')>{{ __('pages.visibility_public') }}</option>
                  <option value="private" @selected(old('visibility', $Page->visibility ?? 'public') === 'private')>{{ __('pages.visibility_private') }}</option>
                  <option value="members" @selected(old('visibility', $Page->visibility ?? 'public') === 'members')>{{ __('pages.visibility_members') }}</option>
                </select>
                <small class="text-muted">{{ __('pages.visibility_help') }}</small>
              </div>

              {{-- Fecha Pub --}}
              <div class="mb-3">
                <label class="form-label">{{ __('pages.publish_date') }}</label>
                <input type="datetime-local" class="form-control" name="published_at" id="published_at"
                       value="{{ old('published_at', $Page->published_at ? ($Page->published_at instanceof \DateTimeInterface ? $Page->published_at->format('Y-m-d\TH:i') : '') : '') }}">
                <small class="text-muted">{{ __('pages.publish_immediately_help') }}</small>
                <small class="text-muted d-block">Hora del sitio (UTC): ahora son las {{ gmdate('H:i') }}.</small>
                <div class="alert alert-warning py-1 px-2 mt-2 mb-0 d-none" id="published_at_future_warn" style="font-size:.85rem">Esta fecha es futura (hora UTC): la página no se verá hasta entonces. Déjala vacía para publicar ahora.</div>
                <script>(function(){var el=document.getElementById('published_at'),w=document.getElementById('published_at_future_warn');if(!el||!w)return;var srv={{ time() }}*1000,t0=Date.now();function chk(){if(!el.value){w.classList.add('d-none');return;}var m=el.value.match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);if(!m)return;var d=Date.UTC(+m[1],m[2]-1,+m[3],+m[4],+m[5]);w.classList.toggle('d-none',d<=srv+(Date.now()-t0));}el.addEventListener('input',chk);el.addEventListener('change',chk);chk();})();</script>
              </div>

              {{-- Idioma Base --}}
              <div class="mb-3">
                <label class="form-label">{{ __('pages.base_language') }}</label>
                <select class="form-select" name="base_locale" id="base-locale-select">
                  @php $currentLocale = old('base_locale', $Page->base_locale ?? tenant_setting('default_lang', 'es')); @endphp
                  @foreach (getAvailableLocales() as $code => $label)
                    <option value="{{ $code }}" @selected($currentLocale === $code)>{{ $label }}</option>
                  @endforeach
                </select>
              </div>

              <div class="d-grid mb-2">
                {!! \Screenart\Musedock\Services\UnsavedPreview::button('page', $Page->id, 'pageForm', 'btn btn-outline-primary') !!}
              </div>
              <div class="d-grid">
                <button type="submit" class="btn btn-primary" id="page-submit-btn">
                  <span class="btn-text">{{ isset($Page) && $Page->id ? __('common.update') : __('pages.publish') }}</span>
                  <span class="btn-spinner d-none">
                    <span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>
                    {{ __('common.saving') ?? 'Guardando...' }}
                  </span>
                </button>
              </div>
            </div>
          </div>

          {{-- === CHECKBOX PÁGINA DE INICIO (Verificar esta línea) === --}}
          <hr>
          <div class="form-check form-switch mb-3">
            <input class="form-check-input" type="checkbox" value="1" id="is_homepage_checkbox" name="is_homepage" role="switch"
                   {{-- Asegúrate que $Page->is_homepage sea BOOLEAN(true) para que @checked funcione --}}
                   @checked(old('is_homepage', $Page->is_homepage ?? false))
                   @disabled($Page->status !== 'published')>
            <label class="form-check-label" for="is_homepage_checkbox">
              {{ __('pages.set_as_homepage') }}
            </label>
             @if($Page->status !== 'published')
               <small class="d-block text-muted mt-1">{{ __('pages.only_published_pages') }}</small>
             @endif
          </div>
          {{-- ======================================================= --}}

          <input type="hidden" name="prefix" value="{{ $Page->getPrefix() ?? 'p' }}">
          
   

          {{-- === NUEVO: INCLUIR CARD DE OPCIONES DE CABECERA === --}}
          @include('partials._header_options', ['Page' => $Page])
          {{-- ======================================================= --}}

          {{-- Card Info Fechas --}}
          <div class="card mb-4">
            <div class="card-body p-2">
              {{-- === USAR LAS VARIABLES FORMATEADAS DESDE EL CONTROLADOR === --}}
              <small class="text-muted d-block mb-1">
                <strong>{{ __('pages.created') }}:</strong>
                {{-- Estas variables las prepara el controlador edit() --}}
                {{ $Page->created_at_formatted ?? __('common.unknown') }}
              </small>
              <small class="text-muted d-block">
                <strong>{{ __('pages.last_updated') }}:</strong>
                {{ $Page->updated_at_formatted ?? __('common.unknown') }}
              </small>
              {{-- ==================================================== --}}
            </div>
          </div> {{-- Fin Card Info Fechas --}}
			
          {{-- === Selección de plantilla === --}}
          <div class="card mb-4">
            <div class="card-header"><strong>{{ __('pages.page_template') }}</strong></div>
            <div class="card-body">
              <div class="mb-3">
                <label for="page_template_select" class="form-label">{{ __('pages.template') }}</label>
                @php $__isSidebarStruct = function_exists('is_sidebar_structure') && is_sidebar_structure(); @endphp
                <select class="form-select" id="page_template_select" name="page_template" {{ $__isSidebarStruct ? 'disabled' : '' }}>
                  @foreach ($availableTemplates as $filename => $displayName)
                    <option value="{{ $filename }}" @if(old('page_template', $currentPageTemplate) === $filename) selected @endif>
                      {{ $displayName }}
                    </option>
                  @endforeach
                </select>
                @if($__isSidebarStruct)
                <input type="hidden" name="page_template" value="page.blade.php">
                <div class="alert alert-info py-1 px-2 mt-2 mb-0" style="font-size:0.75rem;">
                    <i class="bi bi-layout-sidebar me-1"></i> {!! __('pages.sidebar_structure_template_notice') !!}
                </div>
                @else
                <small class="text-muted">{{ __('pages.template_help_edit') }}</small>
                @endif
              </div>
            </div>
          </div>
          {{-- === FIN Selección de plantilla === --}}

          {{-- Card Eliminar --}}
          <div class="card mb-4"> 
            <div class="card-body text-center">
              <a href="javascript:void(0);" onclick="confirmDelete({{ $Page->id }})" class="btn btn-sm btn-outline-danger">
                <i class="fas fa-trash me-1"></i> {{ __('pages.delete_page') }}
              </a>
            </div> 
          </div>

        </div> {{-- Fin .col-md-3 --}}
      </div> {{-- Fin .row --}}
    </form>


    {{-- Script JS traducciones --}}
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        // --- Elementos del DOM ---
        const baseLocaleSelect = document.getElementById('base-locale-select');
        const baseLocaleNameSpan = document.getElementById('base-locale-name'); // El <span> dentro del badge
        const translationsContainer = document.getElementById('translations-container');
        const pageId = "{{ $Page->id }}"; // ID de la página actual
        const isHomepageCheckbox = document.getElementById('is_homepage_checkbox');
        const isCurrentlyHomepage = {{ $Page->is_homepage ? 'true' : 'false' }};

        // --- Datos desde PHP ---
        // 🔒 SECURITY: JSON encoding con flags de escape para prevenir XSS
        const allLocales = <?php echo json_encode(getAvailableLocales() ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        const translatedLocales = <?php echo json_encode($translatedLocales ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;

        // --- Función para actualizar la UI ---
        function updateTranslationsOptions(newBaseLocale) {
          // Salir si falta algún elemento esencial
          if (!baseLocaleNameSpan || !translationsContainer || !allLocales) {
              console.error("Error: Elementos necesarios para actualizar traducciones no encontrados.");
              return;
          }

          // 1. Actualizar el nombre del idioma base en el badge
          baseLocaleNameSpan.textContent = allLocales[newBaseLocale] || newBaseLocale.toUpperCase();

          // 2. Limpiar los botones de traducción actuales
          translationsContainer.innerHTML = '';

          // 3. Regenerar los botones para los idiomas que NO son el nuevo base
          Object.keys(allLocales).forEach(code => {
            if (code !== newBaseLocale) {
              const name = allLocales[code]; // Nombre del idioma
              const isTranslated = translatedLocales.hasOwnProperty(code) && translatedLocales[code]; // Verifica si existe traducción

              const btn = document.createElement('a');

              // Construir la URL dinámicamente usando la función route() de JS si la tienes, o manualmente
              // Nota: route('pages.translation.edit', ...) se ejecuta en PHP, no aquí. Necesitamos la URL base.
              // Asumiremos una estructura de URL fija o necesitaremos pasar la URL base desde PHP.
              const translationUrl = `{{ admin_url('pages') }}/${pageId}/translations/${code}`; // AJUSTA ESTA URL si es diferente

              btn.href = translationUrl;
              btn.className = `btn btn-sm translation-btn ${isTranslated ? 'btn-outline-success' : 'btn-outline-secondary'}`;
              btn.dataset.locale = code;
              btn.textContent = name; // Establecer el nombre del idioma

              if (isTranslated) {
                // Añadir el icono de check si ya está traducido
                const icon = document.createElement('i');
                icon.className = 'ms-1 fas fa-check-circle text-success';
                btn.appendChild(icon); // Añadir el icono después del texto
              }

              translationsContainer.appendChild(btn); // Añadir el botón al contenedor
            }
          });
        }

        // --- Añadir el Event Listener ---
        if (baseLocaleSelect) {
            // console.log("Añadiendo listener a baseLocaleSelect"); // Debug
            baseLocaleSelect.addEventListener('change', function(event) {
                // console.log("Idioma base cambiado a:", event.target.value); // Debug
                updateTranslationsOptions(event.target.value); // Llama a la función con el nuevo código de idioma
            });
        } else {
            console.error("Error: Select #base-locale-select no encontrado.");
        }

        // --- (Opcional) Llamada inicial por si los datos PHP no coinciden al cargar ---
        // Si sospechas que el estado inicial podría estar mal, puedes descomentar esto:
        // if (baseLocaleSelect) {
        //     updateTranslationsOptions(baseLocaleSelect.value);
        // }

        // --- Debug: Verificar datos iniciales ---
        // console.log("Página ID:", pageId);
        // console.log("Todos los locales:", allLocales);
        // console.log("Locales traducidos:", translatedLocales);

        // === MODAL DE CONFIRMACIÓN PARA PÁGINA DE INICIO ===
        if (isHomepageCheckbox) {
          // Guardar el estado original para detectar cambios
          let initialHomepageState = isCurrentlyHomepage;

          isHomepageCheckbox.addEventListener('change', function(e) {
            const isNowChecked = this.checked;
            const isChangingState = initialHomepageState !== isNowChecked;

            if (!isChangingState) {
              // Si no hay cambio real, permitir sin confirmar
              return;
            }

            e.preventDefault();

            if (isNowChecked && !isCurrentlyHomepage) {
              // Intentando marcar como página de inicio (pero no lo es actualmente)
              Swal.fire({
                title: '{{ __('pages.set_homepage_title') }}',
                html: '{{ __('pages.set_homepage_message') }}',
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '{{ __('common.yes_set') }}',
                cancelButtonText: '{{ __('common.cancel') }}'
              }).then((result) => {
                if (result.isConfirmed) {
                  isHomepageCheckbox.checked = true;
                  initialHomepageState = true;
                } else {
                  isHomepageCheckbox.checked = false;
                }
              });
            } else if (!isNowChecked && isCurrentlyHomepage) {
              // Intentando desmarcar como página de inicio
              Swal.fire({
                title: '{{ __('pages.unset_homepage_title') }}',
                html: '{{ __('pages.unset_homepage_message') }}',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: '{{ __('common.yes_unset') }}',
                cancelButtonText: '{{ __('common.cancel') }}'
              }).then((result) => {
                if (result.isConfirmed) {
                  isHomepageCheckbox.checked = false;
                  initialHomepageState = false;
                } else {
                  isHomepageCheckbox.checked = true;
                }
              });
            }
          });
        }
        // ===================================================

        // === SPINNER EN BOTÓN GUARDAR ===
        const pageForm = document.getElementById('pageForm');
        const submitBtn = document.getElementById('page-submit-btn');

        if (pageForm && submitBtn) {
          pageForm.addEventListener('submit', function(e) {
            // Mostrar spinner y deshabilitar botón
            const btnText = submitBtn.querySelector('.btn-text');
            const btnSpinner = submitBtn.querySelector('.btn-spinner');

            if (btnText && btnSpinner) {
              btnText.classList.add('d-none');
              btnSpinner.classList.remove('d-none');
            }

            submitBtn.disabled = true;
          });
        } else {
          console.error('No se encontró pageForm o submitBtn');
        }
        // ================================

      }); // Fin DOMContentLoaded
    </script>

  </div> {{-- Fin .container-fluid --}}
</div> {{-- Fin .app-content --}}

{{-- Scripts Apilados --}}
@push('scripts')
  @include('partials._page_scripts', ['isEdit' => true])
@endpush

{{-- TinyMCE --}}
@include('partials._tinymce')

@if(function_exists('aiimage_is_active') && aiimage_is_active())
<script src="/assets/modules/aiimage/js/ai-image-generator.js"></script>
@endif

@endsection
