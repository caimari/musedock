<?php
/**
 * Carga de las clases del módulo fuera de la web (cron, pruebas, MCP), donde no actúa el cargador de módulos.
 * Solo registra el cargador: no conecta a nada ni define variables.
 */
spl_autoload_register(static function (string $class): void {
    $prefix = 'Modules\\InstagramGallery\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $parts = explode('\\', substr($class, strlen($prefix)));
    $parts[0] = strtolower($parts[0]);
    $file = dirname(__DIR__) . '/' . implode('/', $parts) . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});
