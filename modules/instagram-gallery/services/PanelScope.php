<?php

namespace Modules\InstagramGallery\Services;

/**
 * En el dominio principal (sin medio) la sección de redes vive en el superadmin.
 * Si alguien abre /admin/social-publisher… allí, lo llevamos a /musedock/social-publisher…
 * Solo GET, solo sin medio y nunca en las vueltas de Meta (callback), que deben llegar tal cual.
 */
final class PanelScope
{
    public static function redirectMainDomainToSuperadmin(): void
    {
        if (PHP_SAPI === 'cli' || ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            return;
        }
        if (function_exists('tenant_id') && tenant_id() !== null) {
            return;
        }
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        // Solo pantallas que existen igual en /musedock (el selector del editor y las vueltas de Meta, no)
        if (!preg_match('#^/admin(/social-publisher(?:/(?:queue|compose|guide|connect|facebook/connect|\d+/posts|\d+/gallery|settings))?)/?$#', $path, $m)) {
            return;
        }
        if (str_ends_with($m[1], '/settings')) {
            $m[1] = '/social-publisher';
        }
        $query = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
        header('Location: /musedock' . $m[1] . ($query !== '' ? '?' . $query : ''), true, 302);
        exit;
    }
}
