{{-- Menú de la persona que ha entrado. Lo pinta el módulo que gestione las cuentas; sin sesión no sale nada. --}}
{!! function_exists('apply_filters') ? apply_filters('theme_user_menu', '', false) : '' !!}
