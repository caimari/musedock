{{-- Cabecera y pestañas comunes de Cross-Publisher (pieza del núcleo partials.plugin-header). --}}
@include('partials.plugin-header', ['nav' => \CrossPublisherAdmin\Services\AdminNav::build($cpActive ?? 'dashboard', $cpPage ?? null)])
