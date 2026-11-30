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
  .posts-per-page-selector {
    display: flex;
    align-items: center;
    margin-bottom: 1rem;
  }
  .posts-per-page-selector label {
    margin-right: 0.5rem;
    margin-bottom: 0;
    font-size: 0.875rem;
  }
  .posts-per-page-selector select {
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
    return admin_url('blog/posts') . '?' . http_build_query($params);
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
<style>
  .bp-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px}
  .bp-head h2{margin:0}
  .bp-actions{display:flex;flex-wrap:wrap;align-items:center;gap:8px}
  .bp-actions .bp-sep{width:1px;height:26px;background:#dee2e6;margin:0 4px}
  .bp-filter{display:inline-flex;border:1px solid #dee2e6;border-radius:8px;padding:3px;background:#fff;gap:2px;margin-bottom:16px}
  .bp-filter a{display:inline-flex;align-items:center;gap:6px;padding:5px 14px;border-radius:6px;font-size:.9rem;color:#555;text-decoration:none}
  .bp-filter a:hover{background:#f3f5f7;color:#222}
  .bp-filter a.active{background:#eef3fb;color:#1f5fbf;font-weight:600}
  .bp-filter .bp-count{display:inline-block;min-width:20px;padding:0 6px;border-radius:10px;background:#e9ecef;color:#555;font-size:.75rem;line-height:18px;text-align:center}
  .bp-filter .bp-count.has{background:#ffc107;color:#3b2f00}
</style>

<div class="app-content">
  <div class="container-fluid">

    {{-- Título y Botones de Acción --}}
    <div class="bp-head">
      <h2>{{ $title }}</h2>
      <div class="bp-actions">
        @if(userCan('media.view.own'))
        <a href="{{ admin_url('media') }}" class="btn btn-outline-secondary" title="Fotografías y archivos">
          <i class="bi bi-images me-1"></i> Medios
        </a>
        @endif
        @if(userCan('image_gallery.view.own'))
        <a href="{{ admin_url('image-gallery') }}" class="btn btn-outline-secondary" title="Galerías de imágenes">
          <i class="bi bi-grid-3x3-gap me-1"></i> Galerías
        </a>
        @endif
        @if(userCan('media.view.own') || userCan('image_gallery.view.own'))<span class="bp-sep d-none d-md-inline-block"></span>@endif
        @if(userCan('blog.edit') || userCan('blog.edit.all'))
        <a href="{{ admin_url('blog/comments') }}" class="btn btn-outline-secondary" title="Moderar comentarios">
          <i class="bi bi-chat-left-text me-1"></i> Comentarios
        </a>
        @endif
        @if(userCan('blog.delete'))
        <a href="{{ admin_url('blog/posts/trash') }}" class="btn btn-outline-danger" title="{{ __('blog.post.view_trash') }}">
          <i class="bi bi-trash me-1"></i> {{ __('blog.post.trash') }}
        </a>
        @endif
        @if(userCan('blog.create'))<a class="btn btn-primary" href="{{ admin_url('blog/posts/create') }}"><i class="bi bi-plus-lg me-1"></i>{{ __('blog.post.add_post') }}</a>@endif
      </div>
    </div>

    @php $isPending = ($statusFilter ?? '') === 'pending'; $pc = (int) ($pendingCount ?? 0); @endphp
    <div class="bp-filter" role="tablist">
      <a href="{{ admin_url('blog/posts') }}" class="{{ $isPending ? '' : 'active' }}">{{ __('panel.review.all') }}</a>
      <a href="{{ admin_url('blog/posts?status=pending') }}" class="{{ $isPending ? 'active' : '' }}"><i class="bi bi-hourglass-split"></i> {{ __('panel.review.pending_list') }} <span class="bp-count {{ $pc > 0 ? 'has' : '' }}">{{ $pc }}</span></a>
    </div>
    {{-- Alertas con SweetAlert2 --}}
    @if (session('success'))
      <script>
        document.addEventListener('DOMContentLoaded', function () {
          Swal.fire({
            icon: 'success',
            title: {!! json_encode(__('common.success')) !!},
            text: {!! json_encode(session('success'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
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
            title: {!! json_encode(__('common.error')) !!},
            text: {!! json_encode(session('error'), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!},
            confirmButtonColor: '#d33'
          });
        });
      </script>
    @endif

    {{-- Formulario de Búsqueda y Selector de registros por página --}}
    <div class="d-flex justify-content-between align-items-center mb-3">
      <form method="GET" action="{{ admin_url('blog/posts') }}" class="d-flex align-items-center">
        <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="{{ __('blog.post.search_placeholder') }}" class="form-control form-control-sm me-2" style="width: 250px;" id="search-input">
        <button type="submit" class="btn btn-outline-secondary btn-sm me-2">{{ __('common.search') }}</button>
        @if (!empty($search))
          <a href="{{ admin_url('blog/posts') }}" class="btn btn-outline-danger btn-sm">{{ __('common.clear_filter') }}</a>
        @endif
      </form>

      <div class="posts-per-page-selector">
        <label for="perPage">{{ __('common.show') }}</label>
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
    <form method="POST" action="{{ admin_url('blog/posts/bulk') }}" id="bulkActionForm">
      @csrf
      <div class="card">
        <div class="card-body table-responsive p-0">
          @if (!empty($posts) && count($posts) > 0)
          <table class="table table-hover align-middle" id="postsTable">
            <thead>
              <tr>
                <th style="width: 1%;"><input type="checkbox" class="form-check-input" id="selectAll"></th>
                <th>
                  <a href="{{ $sortUrl('title') }}" class="sortable-link {{ $isActiveSort('title') }}">
                    {{ __('blog.post.title') }} {!! $sortIcon('title') !!}
                  </a>
                </th>
                <th>{{ __('blog.post.author') }}</th>
                <th>{{ __('blog.post.categories') }}</th>
                <th>
                  <a href="{{ $sortUrl('status') }}" class="sortable-link {{ $isActiveSort('status') }}">
                    {{ __('blog.post.status') }} {!! $sortIcon('status') !!}
                  </a>
                </th>
                <th>{{ __('blog.post.language') }}</th>
                <th>
                  <a href="{{ $sortUrl('view_count') }}" class="sortable-link {{ $isActiveSort('view_count') }}">
                    {{ __('blog.views') }} {!! $sortIcon('view_count') !!}
                  </a>
                  {!! \Screenart\Musedock\Helpers\VisitsHelp::button() !!}
                </th>
                <th>
                  <a href="{{ $sortUrl('published_at') }}" class="sortable-link {{ $isActiveSort('published_at') }}">
                    {{ __('blog.post.published_at') }} {!! $sortIcon('published_at') !!}
                  </a>
                </th>
              </tr>
            </thead>
            <tbody>
            {{-- Bucle para mostrar los posts --}}
            @php $bvStats = \Screenart\Musedock\Services\PageViewStats::blogPosts(is_array($posts) ? $posts : iterator_to_array($posts)); @endphp
            @foreach ($posts as $post)
              @php
                // Obtenemos datos asociados
                $author = $authors[$post->user_type . ':' . $post->user_id] ?? null;
                $baseLang = $post->base_locale ?? setting('language', 'es');
                $status = $post->status === 'pending' ? __('panel.review.pending') : ($post->status === 'published' ? __('blog.post.published') : __('blog.post.draft'));

                // Formato de fecha desde settings
                $dateFormat = setting('date_format', 'd/m/Y');
                $timeFormat = setting('time_format', 'H:i');
                $dateTimeFormat = $dateFormat . ' ' . $timeFormat;

                // Obtener categorías del post (usando PHP nativo, no Laravel Collection)
                $postCategories = $post->categories ?? [];
                // Extraer nombres de las primeras 2 categorías
                $categoryNamesArray = array_slice(array_map(function($cat) {
                    return is_object($cat) ? $cat->name : ($cat['name'] ?? '');
                }, $postCategories), 0, 2);
                $categoryNames = implode(', ', $categoryNamesArray);
                if (count($postCategories) > 2) {
                  $categoryNames .= ' +' . (count($postCategories) - 2);
                }
              @endphp
              <tr data-id="{{ $post->id }}">
                <td><input type="checkbox" name="selected[]" value="{{ $post->id }}" class="form-check-input select-item"></td>
                <td>
                  <strong>{{ e($post->title) }}</strong>
                  @if($post->featured)
                    <span class="badge rounded-pill bg-warning text-dark ms-1" style="font-size: 0.7em; vertical-align: middle;">{{ __('blog.post.featured') }}</span>
                  @endif
                  @if(!empty($post->instagram_posted_at))
                    @php $igTitle = 'Publicado en Instagram el ' . date('d/m/Y H:i', strtotime($post->instagram_posted_at)); @endphp
                    @if(!empty($post->instagram_permalink))
                      <a href="{{ $post->instagram_permalink }}" target="_blank" rel="noopener noreferrer" class="badge rounded-pill ms-1 text-decoration-none" style="background: linear-gradient(45deg, #f09433 0%, #e6683c 25%, #dc2743 50%, #cc2366 75%, #bc1888 100%); color: #fff; font-size: 0.7em; vertical-align: middle;" title="{{ $igTitle }}">
                        <i class="bi bi-instagram"></i> IG
                      </a>
                    @else
                      <span class="badge rounded-pill ms-1" style="background: linear-gradient(45deg, #f09433 0%, #dc2743 50%, #bc1888 100%); color: #fff; font-size: 0.7em; vertical-align: middle;" title="{{ $igTitle }}">
                        <i class="bi bi-instagram"></i> IG
                      </span>
                    @endif
                  @endif
                  @if(!empty($post->facebook_posted_at))
                    @php $fbTitle = 'Publicado en Facebook el ' . date('d/m/Y H:i', strtotime($post->facebook_posted_at)); @endphp
                    @if(!empty($post->facebook_permalink))
                      <a href="{{ $post->facebook_permalink }}" target="_blank" rel="noopener noreferrer" class="badge rounded-pill ms-1 text-decoration-none" style="background:#1877f2;color:#fff;font-size:0.7em;vertical-align:middle;" title="{{ $fbTitle }}">
                        <i class="bi bi-facebook"></i> FB
                      </a>
                    @else
                      <span class="badge rounded-pill ms-1" style="background:#1877f2;color:#fff;font-size:0.7em;vertical-align:middle;" title="{{ $fbTitle }}">
                        <i class="bi bi-facebook"></i> FB
                      </span>
                    @endif
                  @endif
                  <br>
                  <small>
                    <a href="{{ admin_url('blog/posts/' . $post->id . '/edit') }}">{{ $post->status === 'published' && !\Screenart\Musedock\Services\Panel\PostReview::canPublish() ? __('panel.review.view') : __('common.edit') }}</a>
                    @if ($post->status === 'published')
                       |
                      <a href="{{ blog_url($post->slug) }}" target="_blank" rel="noopener noreferrer">{{ __('blog.post.view_post') }}</a>
                      @if(function_exists('instagram_has_publishable_connection') && instagram_has_publishable_connection() && userCan('instagram.edit'))
                         |
                        <a href="{{ admin_url('social-publisher/compose') }}?post_id={{ $post->id }}" style="color:#dc2743;text-decoration:none;" title="Instagram y Facebook">
                          <i class="bi bi-megaphone"></i> Publicar en redes
                        </a>
                      @endif
                    @endif
                     |
                    @if(userCan('blog.delete'))<a href="#" class="delete-post-link" data-post-id="{{ $post->id }}" data-post-title="{{ htmlspecialchars($post->title, ENT_QUOTES, 'UTF-8') }}" style="color: #dc3545; text-decoration: none;">{{ __('common.delete') }}</a>@endif
                  </small>
                </td>
                <td>{{ $author?->name ?? '—' }}</td>
                <td><small class="text-muted">{{ $categoryNames ?: '—' }}</small></td>
                <td>
                  @if($post->status === 'pending' && \Screenart\Musedock\Services\Panel\PostReview::canPublish())
                  <div class="d-flex flex-wrap gap-1 mb-2"><button type="button" class="btn btn-sm btn-success review-post" data-post="{{ $post->id }}" data-action="publish">{{ __('panel.review.publish') }}</button><button type="button" class="btn btn-sm btn-outline-warning review-post" data-post="{{ $post->id }}" data-action="return">{{ __('panel.review.return') }}</button></div>
                  @endif
                  {{-- Estado --}}
                  <span class="badge {{ $post->status === 'published' ? 'bg-success' : 'bg-secondary' }}">
                    {{ $status }}
                  </span>

                  {{-- Badge Visibilidad --}}
                  @if($post->visibility === 'private')
                    <span class="badge bg-danger ms-1">{{ __('blog.post.private') }}</span>
                  @endif

                  @if($post->visibility === 'password')
                    <span class="badge bg-warning text-dark ms-1">{{ __('blog.post.protected') }}</span>
                  @endif
                </td>
                <td>{{ strtoupper($baseLang) }}</td>
                <td class="text-center text-nowrap">
                  <span class="badge bg-light text-dark" title="Visitantes únicos"><i class="bi bi-person"></i> {{ number_format($bvStats[(int) $post->id]['unique'] ?? 0) }}</span>
                  <span class="badge bg-light text-muted" title="Cargas de página (incluye recargas)"><i class="bi bi-arrow-repeat"></i> {{ number_format($bvStats[(int) $post->id]['loads'] ?? 0) }}</span>
                </td>
                <td data-date="{{ $post->published_at ? $post->published_at->format('Y-m-d H:i:s') : ($post->created_at ? $post->created_at->format('Y-m-d H:i:s') : '') }}">
                  {{ $post->published_at ? $post->published_at->format($dateTimeFormat) : ($post->created_at ? $post->created_at->format($dateTimeFormat) : '—') }}
                </td>
              </tr>
            @endforeach
            </tbody>
          </table>
          @else
            <div class="p-3 text-center">
              <p class="text-muted">{{ __('blog.post.no_posts_found') }}</p>
               @if(empty($search))
                 <a href="{{ admin_url('blog/posts/create') }}" class="btn btn-sm btn-primary">{{ __('blog.post.create_first_post') }}</a>
               @endif
            </div>
          @endif
        </div>
      </div>

      {{-- Acciones en lote y Paginación --}}
      <div class="d-flex justify-content-between align-items-center mt-3">
        @if (!empty($posts) && count($posts) > 0)
        <div class="d-flex">
          <select name="action" class="form-select form-select-sm me-2" id="bulkActionSelect" style="width: auto;" required>
            <option value="">{{ __('blog.bulk.actions') }}</option>
            <option value="edit">{{ __('blog.bulk.edit') }}</option>
            <option value="pending">{{ __('panel.review.submit') }}</option>
            @if(userCan('blog.delete'))<option value="delete">{{ __('blog.bulk.delete') }}</option>@endif
            @if(\Screenart\Musedock\Services\Panel\PostReview::canPublish())<option value="published">{{ __('blog.bulk.publish_selected') }}</option>@endif
            @if(userCan('blog.edit.all'))<option value="change_author">{{ __('panel.author.change') }}</option>@endif
            <option value="draft">{{ __('blog.bulk.set_as_draft') }}</option>
            <option value="public">{{ __('blog.bulk.make_public') }}</option>
            <option value="private">{{ __('blog.bulk.make_private') }}</option>

          </select>
          @if(userCan('blog.edit.all'))<select name="author_id" id="bulk-author" class="form-select form-select-sm me-2" style="max-width:220px" aria-label="{{ __('blog.post.author') }}"><option value="">{{ __('panel.author.select') }}</option>@foreach($panelAuthors as $author)<option value="{{ $author['id'] }}">{{ $author['name'] }}</option>@endforeach</select>@endif
          <button class="btn btn-secondary btn-sm" type="submit" id="applyBulkAction" disabled>{{ __('common.apply') }}</button>
        </div>
        @else
         <div></div>
        @endif
        @if (!empty($pagination) && isset($pagination['last_page']) && $pagination['last_page'] > 1)
            {{-- Paginación --}}
           {!! pagination_links($pagination, http_build_query(request()->except('page')), 'sm') !!}
        @endif
      </div>
    </form>

    {{-- Formularios de eliminación --}}
    @if (!empty($posts) && count($posts) > 0)
      @foreach ($posts as $post)
        <form method="POST" action="{{ admin_url('blog/posts/' . $post->id) }}" style="display: none;" id="delete-form-{{ $post->id }}">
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
          title: {!! json_encode(__('blog.bulk.selection_required')) !!},
          text: {!! json_encode(__('blog.bulk.select_at_least_one_post')) !!}
        });
        return false;
      }

      // Verificar que haya una acción seleccionada
      const action = actionSelect.value;
      if (!action) {
        Swal.fire({
          icon: 'warning',
          title: {!! json_encode(__('blog.bulk.action_required')) !!},
          text: {!! json_encode(__('blog.bulk.select_action')) !!}
        });
        return false;
      }

      // Para acciones que requieren confirmación
      if (action === 'delete') {
        Swal.fire({
          title: {!! json_encode(__('common.are_you_sure')) !!},
          text: {!! json_encode(__('blog.bulk.confirm_delete_posts', ['count' => '${selectedCount}'])) !!}.replace(':count', selectedCount),
          icon: 'warning',
          showCancelButton: true,
          confirmButtonColor: '#d33',
          cancelButtonColor: '#3085d6',
          confirmButtonText: {!! json_encode(__('blog.bulk.confirm_delete_yes')) !!},
          cancelButtonText: {!! json_encode(__('blog.bulk.confirm_cancel')) !!}
        }).then((result) => {
          if (result.isConfirmed) {
            bulkForm.submit();
          }
        });
      } else if (action === 'published' || action === 'draft' ||
                action === 'public' || action === 'private' ||
                action === 'featured' || action === 'unfeatured') {
        // Acciones que cambian estados
        const actionLabels = {
          'published': {!! json_encode(__('blog.bulk.confirm_action_publish', ['count' => ':count'])) !!},
          'draft': {!! json_encode(__('blog.bulk.confirm_action_draft', ['count' => ':count'])) !!},
          'public': {!! json_encode(__('blog.bulk.confirm_action_public', ['count' => ':count'])) !!},
          'private': {!! json_encode(__('blog.bulk.confirm_action_private', ['count' => ':count'])) !!},
          'featured': {!! json_encode(__('blog.bulk.confirm_action_featured', ['count' => ':count'])) !!},
          'unfeatured': {!! json_encode(__('blog.bulk.confirm_action_unfeatured', ['count' => ':count'])) !!}
        };

        Swal.fire({
          title: {!! json_encode(__('blog.bulk.confirm_change')) !!},
          text: actionLabels[action].replace(':count', selectedCount),
          icon: 'question',
          showCancelButton: true,
          confirmButtonColor: '#3085d6',
          cancelButtonColor: '#6c757d',
          confirmButtonText: {!! json_encode(__('blog.bulk.confirm_yes_continue')) !!},
          cancelButtonText: {!! json_encode(__('blog.bulk.confirm_cancel')) !!}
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

  // Event listener para eliminar posts (delegación de eventos)
  document.addEventListener('click', function(e) {
    const deleteLink = e.target.closest('.delete-post-link');
    if (!deleteLink) return;

    e.preventDefault();

    const postId = deleteLink.getAttribute('data-post-id');
    const postTitle = deleteLink.getAttribute('data-post-title');

    Swal.fire({
      title: {!! json_encode(__('common.are_you_sure')) !!},
      html: {!! json_encode(__('blog.delete.confirm_delete_post', ['title' => ':title'])) !!}.replace(':title', escapeHtml(postTitle)),
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#d33',
      cancelButtonColor: '#3085d6',
      confirmButtonText: {!! json_encode(__('blog.bulk.confirm_delete_yes')) !!},
      cancelButtonText: {!! json_encode(__('blog.bulk.confirm_cancel')) !!}
    }).then((result) => {
      if (result.isConfirmed) {
        // Buscar y enviar el formulario oculto
        const formId = `delete-form-${postId}`;
        const form = document.getElementById(formId);

        if (!form) {
          Swal.fire({
            icon: 'error',
            title: {!! json_encode(__('common.error')) !!},
            text: {!! json_encode(__('blog.delete.form_not_found')) !!}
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

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const action = document.getElementById('bulkActionSelect'), author = document.getElementById('bulk-author');
  if(action && author){const update=function(){author.hidden=action.value!=='change_author';author.required=!author.hidden;};action.addEventListener('change',update);update();}
  document.querySelectorAll('.review-post').forEach(function(button){button.addEventListener('click',async function(){
    let note='';if(button.dataset.action==='return'){const result=await Swal.fire({title:@json(__('panel.review.return')),input:'textarea',inputLabel:@json(__('panel.review.note_optional')),showCancelButton:true});if(!result.isConfirmed)return;note=result.value||'';}
    const form=document.createElement('form');form.method='post';form.action=@json(admin_url('blog/posts'))+'/'+button.dataset.post+'/review';
    const csrf=document.querySelector('#bulkActionForm input[name="_csrf"],#bulkActionForm input[name="_token"]');
    if(!csrf)return;
    for(const [name,value] of [[csrf.name,csrf.value],['review_action',button.dataset.action],['review_note',note]]){const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.appendChild(input);}document.body.appendChild(form);form.submit();
  });});
});
</script>

@endpush
