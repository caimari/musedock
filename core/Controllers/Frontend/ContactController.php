<?php

namespace Screenart\Musedock\Controllers\Frontend;

use Screenart\Musedock\View;

class ContactController
{
    public function index()
    {
        // Si el sitio tiene publicada su propia página «contact», se muestra esa (con su texto y su SEO):
        // la ruta fija /contact la tapaba con este formulario genérico en castellano.
        $tenantId = \Screenart\Musedock\Services\TenantManager::currentTenantId();
        try {
            $pdo = \Screenart\Musedock\Database::connect();
            $sql = "SELECT 1 FROM slugs s JOIN pages p ON p.id = s.reference_id
                    WHERE s.module = 'pages' AND s.slug = 'contact' AND (s.prefix IS NULL OR s.prefix = '')
                      AND p.status = 'published' AND " . ($tenantId !== null ? 's.tenant_id = ? AND p.tenant_id = ?' : 's.tenant_id IS NULL') . ' LIMIT 1';
            $st = $pdo->prepare($sql);
            $st->execute($tenantId !== null ? [$tenantId, $tenantId] : []);
            if ($st->fetchColumn()) {
                return \Screenart\Musedock\Services\SlugRouter::resolve(null, 'contact');
            }
        } catch (\Throwable $e) {
            error_log('ContactController: ' . $e->getMessage());
        }

        $siteName = site_setting('site_name', 'MuseDock');
        $contactEmail = site_setting('contact_email', '') ?: (string)(getenv('MAIL_FROM_ADDRESS') ?: '');
        $contactPhone = site_setting('contact_phone', '');
        $contactAddress = site_setting('contact_address', '');

        return View::renderTheme('contact', [
            'siteName' => $siteName,
            'contactEmail' => $contactEmail,
            'contactPhone' => $contactPhone,
            'contactAddress' => $contactAddress,
        ]);
    }
}
