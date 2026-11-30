<?php

namespace Modules\InstagramGallery\Controllers\Tenant;

use Modules\InstagramGallery\Models\InstagramConnection;
use Modules\InstagramGallery\Models\InstagramPost;
use Modules\InstagramGallery\Models\InstagramSetting;
use Screenart\Musedock\View;

class GalleryController
{
    private $pdo;
    private $tenantId;
    private string $basePath;

    public function __construct()
    {
        require_once dirname(__DIR__, 2) . '/services/load.php';
        \Modules\InstagramGallery\Services\PanelScope::redirectMainDomainToSuperadmin();
        $this->pdo = \Screenart\Musedock\Database::connect();
        InstagramConnection::setPdo($this->pdo);
        InstagramPost::setPdo($this->pdo);
        InstagramSetting::setPdo($this->pdo);

        // Get tenant ID
        $this->tenantId = function_exists('tenant_id') ? (tenant_id() ?? 1) : 1;
        // La misma ruta sirve al superadmin (/musedock/...) y al medio (/admin/...)
        $path = (string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $this->basePath = str_starts_with($path, '/musedock/') ? 'musedock' : (function_exists('admin_path') ? admin_path() : 'admin');
    }

    /**
     * Show gallery preview with shortcode
     */
    public function show($id)
    {
        $connection = InstagramConnection::find((int) $id);

        if (!$connection) {
            $_SESSION['error'] = __instagram('connection.not_found');
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        // Check if tenant can access this connection (own or global)
        if ($connection->tenant_id !== null && $connection->tenant_id !== $this->tenantId) {
            $_SESSION['error'] = __instagram('errors.permission_denied');
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        // Get posts for preview
        $posts = $connection->activePosts(12);

        // Get available layouts
        $layouts = InstagramSetting::getAvailableLayouts();

        // Get default settings
        $defaultLayout = InstagramSetting::get('default_layout', $this->tenantId, 'grid');
        $defaultColumns = InstagramSetting::get('default_columns', $this->tenantId, 3);
        $defaultGap = InstagramSetting::get('default_gap', $this->tenantId, 10);

        return View::renderModule('instagram-gallery', 'tenant.instagram.gallery', [
            'connection' => $connection,
            'posts' => $posts,
            'layouts' => $layouts,
            'defaultLayout' => $defaultLayout,
            'defaultColumns' => $defaultColumns,
            'defaultGap' => $defaultGap,
            'basePath' => $this->basePath,
        ]);
    }
}
