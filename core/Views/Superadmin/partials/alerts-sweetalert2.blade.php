@php
    // Función helper para limpiar entidades HTML de los mensajes flash
    function cleanFlashMessage($message) {
        if (!$message) return null;
        // Decodificar entidades HTML (&quot;, &#039;, etc.)
        $message = html_entity_decode($message, ENT_QUOTES, 'UTF-8');
        // Auditoría 2026-11-30: escapar para una cadena JS entre comillas simples con json_encode + banderas HEX
        // (addslashes dejaba pasar "</script>" y saltos de línea)
        $json = json_encode((string) $message, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
        return $json === false ? '' : substr($json, 1, -1);
    }

    $success = cleanFlashMessage(consume_flash('success'));
    $error = cleanFlashMessage(consume_flash('error'));
    $warning = cleanFlashMessage(consume_flash('warning'));
    $info = cleanFlashMessage(consume_flash('info'));
@endphp

@if ($success)
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                icon: 'success',
                title: '{!! $success !!}',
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

@if ($error)
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                icon: 'error',
                title: '{!! $error !!}',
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

@if ($warning)
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                icon: 'warning',
                title: '{!! $warning !!}',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 4000,
                timerProgressBar: true,
                didOpen: (toast) => {
                    toast.addEventListener('mouseenter', Swal.stopTimer);
                    toast.addEventListener('mouseleave', Swal.resumeTimer);
                }
            });
        });
    </script>
@endif

@if ($info)
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                icon: 'info',
                title: '{!! $info !!}',
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3500,
                timerProgressBar: true,
                didOpen: (toast) => {
                    toast.addEventListener('mouseenter', Swal.stopTimer);
                    toast.addEventListener('mouseleave', Swal.resumeTimer);
                }
            });
        });
    </script>
@endif
