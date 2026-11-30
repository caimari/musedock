  <nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small">
      <li class="breadcrumb-item"><a href="{{ fd_path('/') }}">{{ fd_t('Inicio') }}</a></li>
      <li class="breadcrumb-item"><a href="{{ fd_path('/festivals') }}">{{ fd_t('Festivales') }}</a></li>
      <li class="breadcrumb-item active">{{ $festival->name }}</li>
    </ol>
  </nav>
