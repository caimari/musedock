@extends('layouts.app')

@section('title', $title)

@section('styles')
<style>
  /* Estilos para la tabla ordenable */
  .sortable-link {
    cursor: pointer;
    text-decoration: none;
    color: inherit;
    display: inline-flex;
    align-items: center;
    gap: 4px;
  }
  .sortable-link:hover {
    color: #0d6efd;
  }
  .sortable-link .sort-icon {
    opacity: 0.4;
  }
  .sortable-link.active .sort-icon {
    opacity: 1;
    color: #0d6efd;
  }

  /* Selector de registros por página */
  .pages-per-page-selector {
    display: flex;
    align-items: center;
    margin-bottom: 1rem;
  }
  .pages-per-page-selector label {
    margin-right: 0.5rem;
    margin-bottom: 0;
    font-size: 0.875rem;
  }
  .pages-per-page-selector select {
    width: auto;
  }
</style>
@endsection

@php
  // Función helper para generar URLs de ordenamiento
  $sortUrl = function($column) use ($orderBy, $order) {
    $params = $_GET;
    $params['orderby'] = $column;
    // Si ya estamos ordenando por esta columna, invertir el orden
    if ($orderBy === $column) {
      $params['order'] = ($order === 'ASC') ? 'DESC' : 'ASC';
    } else {
      // Por defecto ASC para título, DESC para fecha
      $params['order'] = ($column === 'published_at') ? 'DESC' : 'ASC';
    }
    // Resetear a página 1 al cambiar orden
    unset($params['page']);
    return admin_url('pages') . '?' . http_build_query($params);
  };

  // Función helper para obtener el icono de ordenamiento
  $sortIcon = function($column) use ($orderBy, $order) {
    if ($orderBy !== $column) {
      return '<i class="fas fa-sort sort-icon"></i>';
    }
    return $order === 'ASC'
      ? '<i class="fas fa-sort-up sort-icon"></i>'
      : '<i class="fas fa-sort-down sort-icon"></i>';
  };

  // Función helper para determinar si la columna está activa
  $isActiveSort = function($column) use ($orderBy) {
    return $orderBy === $column ? 'active' : '';
  };
@endphp

@section('content')
@if(!empty($homepageIssue))<div class="container-fluid pt-3"><div class="alert alert-danger mb-0" role="alert"><strong>Tu portada no se está viendo.</strong> {{ $homepageIssue }} Arréglalo editando la página (o restaurándola de la papelera) y márcala como inicio; deja vacía la fecha de publicación para publicarla ya.</div></div>@endif
@if(userCan('blog.view'))<div class="container-fluid pt-3"><a class="btn btn-sm btn-outline-secondary" href="{{ admin_url('collections') }}">Colecciones editoriales</a></div>@endif
<div class="app-content">
  <div class="container-fluid">

    {{-- Título y Botones de Acción --}}
    <div class="d-flex justify-content-between align-items-center mb-3">
      <h2>{{ $title }}</h2>
      <div class="d-flex gap-2">
        <a href="{{ admin_url('pages/trash') }}" class="btn btn-outline-danger" title="{{ __('pages.view_trash') }}">
          <i class="bi bi-trash me-1"></i> {{ __('pages.trash') }}
        </a>
        <a href="{{ admin_url('pages/create') }}" class="btn btn-primary">
          <i class="bi bi-plus-lg me-1"></i> {{ __('pages.add_page') }}
        </a>
      </div>
    </div>

    {{-- Alertas con SweetAlert2 --}}
    @if (session('success'))
      <script>
        document.addEventListener('DOMContentLoaded', function () {
          Swal.fire({
            icon: 'success',
            title: '{{ __('common.correct') }}',
            text: <?php echo json_encode(session('success'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            confirmButtonColor: '#3085d6'
          });
        });
      </script>
    @endif
    @if (session('error'))
      <script>
        document.addEventListener('DOMContentLoaded', function () {
          Swal.fire({
            icon: 'error',
            title: '{{ __('common.error') }}',
            text: <?php echo json_encode(session('error'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>,
            confirmButtonColor: '#d33'
          });
        });
      </script>
    @endif

    {{-- Formulario de Búsqueda y Selector de registros por página --}}
    <div class="d-flex justify-content-between align-items-center mb-3">
      <form method="GET" action="{{ admin_url('pages') }}" class="d-flex align-items-center">
        <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="{{ __('pages.search_placeholder') }}" class="form-control form-control-sm me-2" style="width: 250px;" id="search-input">
        <button type="submit" class="btn btn-outline-secondary btn-sm me-2">{{ __('common.search') }}</button>
        @if (!empty($search))
          <a href="{{ admin_url('pages') }}" class="btn btn-outline-danger btn-sm">{{ __('common.clear_filter') }}</a>
        @endif
      </form>

      <div class="pages-per-page-selector">
        <label for="perPage">{{ __('common.show') }}:</label>
        <select class="form-select form-select-sm" id="perPage">
          <option value="10" {{ (isset($_GET['perPage']) && $_GET['perPage'] == 10) ? 'selected' : '' }}>10</option>
          <option value="25" {{ (isset($_GET['perPage']) && $_GET['perPage'] == 25) ? 'selected' : '' }}>25</option>
          <option value="50" {{ (isset($_GET['perPage']) && $_GET['perPage'] == 50) ? 'selected' : '' }}>50</option>
          <option value="100" {{ (isset($_GET['perPage']) && $_GET['perPage'] == 100) ? 'selected' : '' }}>100</option>
          <option value="-1" {{ (isset($_GET['perPage']) && $_GET['perPage'] == -1) ? 'selected' : '' }}>{{ __('common.all') }}</option>
        </select>
      </div>
    </div>

    {{-- Formulario Acciones en Lote --}}
    <form method="POST" action="{{ admin_url('pages/bulk') }}" id="bulkActionForm">
      @csrf
      <div class="card">
        <div class="card-body table-responsive p-0">
          @if (!empty($pages) && count($pages) > 0)
          <table class="table table-hover align-middle" id="pagesTable">
            <thead>
              <tr>
                <th style="width: 1%;"><input type="checkbox" class="form-check-input" id="selectAll"></th>
                <th>
                  <a href="{{ $sortUrl('title') }}" class="sortable-link {{ $isActiveSort('title') }}">
                    {{ __('pages.title') }} {!! $sortIcon('title') !!}
                  </a>
                </th>
                <th>{{ __('pages.author') }}</th>
                <th>{{ __('pages.base_language') }}</th>
                <th>
                  <a href="{{ $sortUrl('status') }}" class="sortable-link {{ $isActiveSort('status') }}">
                    {{ __('pages.status') }} {!! $sortIcon('status') !!}
                  </a>
                </th>
                <th>{{ __('pages.template') }}</th>
                <th>
                  <a href="{{ $sortUrl('published_at') }}" class="sortable-link {{ $isActiveSort('published_at') }}">
                    {{ __('pages.publish_date') }} {!! $sortIcon('published_at') !!}
                  </a>
                </th>
                <th class="text-nowrap" title="Visitantes únicos · cargas de página (personas, sin robots)">{{ __('blog.views') }} {!! \Screenart\Musedock\Helpers\VisitsHelp::button() !!}</th>
              </tr>
            </thead>
            <tbody>
            @php
              // Visitas de cada página (analítica propia, sin robots), igual que en la lista del superadmin:
              // la URL real puede llevar o no el prefijo de páginas, y la portada es «/»
              $pvPrefix = function_exists('page_prefix') ? page_prefix() : 'p';
              $pvPaths = fn ($pg) => (isset($homepageId) && $pg->id === $homepageId) ? ['/'] : array_values(array_unique(array_filter(['/' . $pg->slug, $pvPrefix !== '' ? '/' . $pvPrefix . '/' . $pg->slug : null, '/p/' . $pg->slug])));
              $pvGroups = [];
              foreach ((is_array($pages) ? $pages : iterator_to_array($pages)) as $pg) {
                $pvGroups['p' . $pg->id] = ['tenant_id' => $pg->tenant_id ? (int) $pg->tenant_id : null, 'paths' => $pvPaths($pg)];
              }
              $pvStats = \Screenart\Musedock\Services\PageViewStats::stats($pvGroups);
            @endphp
            {{-- Bucle para mostrar las páginas --}}
            @foreach ($pages as $Page)
              @php
                // Obtenemos datos asociados
                $author = $authors[$Page->user_id] ?? null;
                $baseLang = $Page->base_locale ?? setting('language', 'es');
                $status = $Page->status === 'published' ? __('pages.published') : __('pages.draft');

                // Formato de fecha desde settings
                $dateFormat = setting('date_format', 'd/m/Y');
                $timeFormat = setting('time_format', 'H:i');
                $dateTimeFormat = $dateFormat . ' ' . $timeFormat;

                // Datos de plantilla (convertir a string para evitar error de conversión)
                $templateName = '';
                try {
                  if (isset($Page->meta) && isset($Page->meta->page_template)) {
                    $templateName = (string) $Page->meta->page_template;
                  } else {
                    $templateName = \Screenart\Musedock\Models\PageMeta::getMeta($Page->id, 'page_template', 'page.blade.php');
                    $templateName = (string) $templateName;
                  }
                } catch (\Exception $e) {
                  $templateName = 'page.blade.php';
                }

                $availableTemplates = get_page_templates();
                $templateLabel = isset($availableTemplates[$templateName]) ? (string) $availableTemplates[$templateName] : $templateName;
              @endphp
              <tr data-id="{{ $Page->id }}">
                <td><input type="checkbox" name="selected[]" value="{{ $Page->id }}" class="form-check-input select-item"></td>
                <td>
                  <strong>{{ e($Page->title) }}</strong>
                  @if(isset($homepageId) && $Page->id === $homepageId)
                    <span class="badge rounded-pill bg-primary ms-1" style="font-size: 0.7em; vertical-align: middle;">{{ __('pages.homepage_badge') }}</span>
                  @endif
                  <br>
                  <small>
                    <a href="{{ admin_url('pages/' . $Page->id . '/edit') }}">{{ __('common.edit') }}</a>
                    @if ($Page->status === 'published')
                       |
                      <a href="{{ page_url($Page->slug) }}" target="_blank" rel="noopener noreferrer">{{ __('pages.view_page') }}</a>
                    @endif
                     |
                    <a href="#" class="delete-page-link" data-page-id="{{ $Page->id }}" data-page-title="{{ htmlspecialchars($Page->title, ENT_QUOTES, 'UTF-8') }}" style="color: #dc3545; text-decoration: none;">{{ __('common.delete') }}</a>
                  </small>
                </td>
                <td>{{ $author?->name ?? '—' }}</td>
                <td>{{ strtoupper($baseLang) }}</td>
                <td>
                  {{-- Estado --}}
                  <span class="badge {{ $Page->status === 'published' ? 'bg-success' : 'bg-secondary' }}">
                    {{ $status }}
                  </span>

                  {{-- Badge Visibilidad --}}
                  @if($Page->visibility === 'private')
                    <span class="badge bg-danger ms-1">{{ __('pages.private') }}</span>
                  @endif

                  @if($Page->visibility === 'members')
                    <span class="badge bg-info ms-1">{{ __('pages.members') }}</span>
                  @endif
                </td>
                <td><small class="text-muted">{{ $templateLabel }}</small></td>
                <td data-date="{{ $Page->published_at ? $Page->published_at->format('Y-m-d H:i:s') : ($Page->created_at ? $Page->created_at->format('Y-m-d H:i:s') : '') }}">
                  {{ $Page->published_at ? $Page->published_at->format($dateTimeFormat) : ($Page->created_at ? $Page->created_at->format($dateTimeFormat) : '—') }}
                </td>
                @php $pvS = $pvStats['p' . $Page->id] ?? ['unique' => 0, 'loads' => 0]; @endphp
                <td data-views="{{ $pvS['unique'] }}" class="text-nowrap">
                  <span class="badge bg-light text-dark" title="Visitantes únicos"><i class="bi bi-person"></i> {{ number_format($pvS['unique']) }}</span>
                  <span class="badge bg-light text-muted" title="Cargas de página (incluye recargas)"><i class="bi bi-arrow-repeat"></i> {{ number_format($pvS['loads']) }}</span>
                </td>
              </tr>
            @endforeach
            </tbody>
          </table>
          @else
            <div class="p-3 text-center">
              <p class="text-muted">{{ __('pages.no_pages_found') }}</p>
               @if(empty($search))
                 <a href="{{ admin_url('pages/create') }}" class="btn btn-sm btn-primary">{{ __('pages.create_first_page') }}</a>
               @endif
            </div>
          @endif
        </div>
      </div>

      {{-- Acciones en lote y Paginación --}}
      <div class="d-flex justify-content-between align-items-center mt-3">
        @if (!empty($pages) && count($pages) > 0)
        <div class="d-flex">
          <select name="action" class="form-select form-select-sm me-2" id="bulkActionSelect" style="width: auto;" required>
            <option value="">{{ __('pages.bulk_actions') }}</option>
            <option value="edit">{{ __('common.edit') }}</option>
            <option value="delete">{{ __('common.delete') }}</option>
            <option value="published">{{ __('pages.publish_selected') }}</option>
            <option value="draft">{{ __('pages.move_to_draft') }}</option>
            <option value="public">{{ __('pages.make_public') }}</option>
            <option value="private">{{ __('pages.make_private') }}</option>
            <option value="members">{{ __('pages.members_only') }}</option>
          </select>
          <button class="btn btn-secondary btn-sm" type="submit" id="applyBulkAction" disabled>{{ __('common.apply') }}</button>
        </div>
        @else
         <div></div>
        @endif
        @if (!empty($pagination) && isset($pagination['last_page']) && $pagination['last_page'] > 1)
            {{-- Paginación (pasando query y tamaño) --}}
           {!! pagination_links($pagination, http_build_query(request()->except('page')), 'sm') !!}
        @endif
      </div>
    </form>

    {{-- Formularios de eliminación (fuera de la tabla para evitar html fixup del navegador) --}}
    @if (!empty($pages) && count($pages) > 0)
      @foreach ($pages as $Page)
        <form method="POST" action="{{ admin_url('pages/' . $Page->id . '/delete') }}" style="display: none;" id="delete-form-{{ $Page->id }}">
          {!! csrf_field() !!}
          @method('DELETE')
        </form>
      @endforeach
    @endif

  </div> {{-- fin container-fluid --}}
</div> {{-- fin app-content --}}
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function() {
  // Referencia al checkbox "seleccionar todo"
  const selectAllCheckbox = document.getElementById('selectAll');

  // Referencias a todos los checkboxes individuales
  const checkboxes = document.querySelectorAll('.select-item');

  // Evento para seleccionar/deseleccionar todos
  if (selectAllCheckbox) {
    selectAllCheckbox.addEventListener('change', function() {
      checkboxes.forEach(checkbox => {
        checkbox.checked = selectAllCheckbox.checked;
      });

      // Actualizar estado del botón
      updateButtonState();
    });
  }

  // Evento para cada checkbox individual
  checkboxes.forEach(checkbox => {
    checkbox.addEventListener('change', function() {
      // Verificar si todos están seleccionados
      const allChecked = Array.from(checkboxes).every(cb => cb.checked);
      const anyChecked = Array.from(checkboxes).some(cb => cb.checked);

      // Actualizar checkbox "seleccionar todo"
      if (selectAllCheckbox) {
        selectAllCheckbox.checked = allChecked;
        selectAllCheckbox.indeterminate = anyChecked && !allChecked;
      }

      // Actualizar estado del botón
      updateButtonState();
    });
  });

  // Referencia al formulario y botón de acción
  const bulkForm = document.getElementById('bulkActionForm');
  const actionSelect = document.getElementById('bulkActionSelect');
  const actionButton = document.getElementById('applyBulkAction');

  // Función para actualizar estado del botón
  function updateButtonState() {
    const anyChecked = Array.from(checkboxes).some(cb => cb.checked);
    if (actionButton) {
      actionButton.disabled = !anyChecked;
    }
  }

  // Inicializar estado del botón
  updateButtonState();

  // Manejar envío del formulario
  if (bulkForm) {
    bulkForm.addEventListener('submit', function(e) {
      e.preventDefault();

      // Verificar que haya elementos seleccionados
      const selectedCount = document.querySelectorAll('.select-item:checked').length;
      if (selectedCount === 0) {
        Swal.fire({
          icon: 'warning',
          title: '{{ __('pages.selection_required') }}',
          text: '{{ __('pages.select_at_least_one') }}'
        });
        return false;
      }

      // Verificar que haya una acción seleccionada
      const action = actionSelect.value;
      if (!action) {
        Swal.fire({
          icon: 'warning',
          title: '{{ __('pages.action_required') }}',
          text: '{{ __('pages.select_action') }}'
        });
        return false;
      }

      // Para acciones que requieren confirmación
      if (action === 'delete') {
        Swal.fire({
          title: '{{ __('pages.confirm_delete_title') }}',
          text: `{{ __('pages.confirm_bulk_delete_message') }} ${selectedCount} {{ __('pages.pages_count') }}`,
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#d33',
          cancelButtonColor: '#3085d6',
          confirmButtonText: '{{ __('common.yes_delete') }}',
          cancelButtonText: '{{ __('common.cancel') }}'
        }).then((result) => {
          if (result.isConfirmed) {
            bulkForm.submit();
          }
        });
      } else if (action === 'published' || action === 'draft' ||
                action === 'public' || action === 'private' || action === 'members') {
        // Acciones que cambian estados
        const actionLabels = {
          'published': {!! json_encode(__('pages.action_verb_publish')) !!},
          'draft': {!! json_encode(__('pages.action_verb_draft')) !!},
          'public': {!! json_encode(__('pages.action_verb_make_public')) !!},
          'private': {!! json_encode(__('pages.action_verb_make_private')) !!},
          'members': {!! json_encode(__('pages.action_verb_members_only')) !!}
        };

        Swal.fire({
          title: '{{ __('pages.confirm_change') }}',
          text: `{{ __('pages.confirm_change_message') }} ${actionLabels[action]} ${selectedCount} {{ __('pages.pages_count') }}`,
          icon: 'question',
          showCancelButton: true,
          confirmButtonColor: '#3085d6',
          cancelButtonColor: '#6c757d',
          confirmButtonText: '{{ __('common.yes_continue') }}',
          cancelButtonText: '{{ __('common.cancel') }}'
        }).then((result) => {
          if (result.isConfirmed) {
            bulkForm.submit();
          }
        });
      } else {
        // Otras acciones que no necesitan confirmación
        bulkForm.submit();
      }
    });
  }

  // Event listener para eliminar páginas (delegación de eventos)
  document.addEventListener('click', function(e) {
    const deleteLink = e.target.closest('.delete-page-link');
    if (!deleteLink) return;

    e.preventDefault();

    const pageId = deleteLink.getAttribute('data-page-id');
    const pageTitle = deleteLink.getAttribute('data-page-title');

    Swal.fire({
      title: '{{ __('pages.confirm_delete_title') }}',
      html: `{{ __('pages.confirm_delete_page_message') }} <strong>"${escapeHtml(pageTitle)}"</strong>`,
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#d33',
      cancelButtonColor: '#3085d6',
      confirmButtonText: '{{ __('common.yes_delete') }}',
      cancelButtonText: '{{ __('common.cancel') }}'
    }).then((result) => {
      if (result.isConfirmed) {
        // Buscar y enviar el formulario oculto
        const formId = `delete-form-${pageId}`;
        const form = document.getElementById(formId);

        if (!form) {
          Swal.fire({
            icon: 'error',
            title: '{{ __('common.error') }}',
            text: '{{ __('pages.form_not_found') }}'
          });
          return;
        }

        form.submit();
      }
    });
  });

  // Función auxiliar para escapar HTML
  function escapeHtml(text) {
    const map = {
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#039;'
    };
    return text.replace(/[&<>"']/g, m => map[m]);
  }

  // Selector de registros por página
  const perPageSelect = document.getElementById('perPage');
  if (perPageSelect) {
    perPageSelect.addEventListener('change', function() {
      const currentUrl = new URL(window.location.href);
      currentUrl.searchParams.set('perPage', this.value);
      // Resetear a página 1 al cambiar cantidad
      currentUrl.searchParams.delete('page');
      window.location.href = currentUrl.toString();
    });
  }
});
</script>
@endpush
