<?php
namespace Screenart\Musedock\Controllers\Tenant;

use Screenart\Musedock\Models\Page;
use Screenart\Musedock\Security\Content\Access;
use Screenart\Musedock\Services\TenantManager;
use Screenart\Musedock\Services\UnsavedPreview;
use Screenart\Musedock\Traits\RequiresPermission;

/**
 * Vista previa de páginas y entradas con lo que hay en el editor, sin guardar.
 * POST  {admin}/preview-unsaved                → guarda lo enviado aparte y abre la pestaña
 * GET   {admin}/preview-unsaved/{token}        → barra Ordenador / Móvil con la página dentro
 * GET   {admin}/preview-unsaved/{token}/render → la página tal como se vería en la web
 */
class UnsavedPreviewController
{
    use RequiresPermission;

    public function store()
    {
        $tenantId = (int) (TenantManager::currentTenantId() ?? 0);
        if ($tenantId < 1) {
            return $this->fail(403, 'Acceso no autorizado.');
        }
        $actor = Access::actor($tenantId);
        Access::csrf();
        $type =($_POST['_preview_type'] ?? '') === 'page' ? 'page' : 'post';
        $rawId = (string) ($_POST['_preview_id'] ?? '');
        $id = ctype_digit($rawId) && (int) $rawId > 0 ? (int) $rawId : null;

        if ($type === 'page') {
            $this->checkPermission($id ? 'pages.edit' : 'pages.create');
            if ($id && !Page::where('id', $id)->where('tenant_id', $tenantId)->first()) {
                return $this->fail(404, 'Página no encontrada.');
            }
        } else {
            if (!class_exists(\Screenart\Musedock\Security\Content\BlogAccess::class)) {
                return $this->fail(404, 'El blog no está disponible.');
            }
            // Comprueba también que la entrada es de este sitio (y del autor si solo puede editar las suyas)
            \Screenart\Musedock\Security\Content\BlogAccess::authorize($id ? 'blog.edit' : 'blog.create', $id, false);
        }

        try {
            $token = UnsavedPreview::store($type, $tenantId, $actor, $id, $_POST);
        } catch (\Throwable $e) {
            error_log('UnsavedPreview: ' . $e->getMessage());
            return $this->fail(500, 'No se pudo preparar la vista previa. Inténtalo de nuevo.');
        }

        header('Cache-Control: private, no-store');
        header('Location: ' . admin_url('preview-unsaved/' . $token), true, 303);
        return '';
    }

    public function frame($token)
    {
        [$data] = $this->resolve((string) $token);
        if ($data === null) {
            return $this->expired();
        }
        $this->checkPermission($data['type'] === 'page' ? 'pages.view' : 'blog.view');
        $this->headers();

        return UnsavedPreview::frame(admin_url('preview-unsaved/' . $token . '/render'), (string) ($data['fields']['title'] ?? ''));
    }

    public function render($token)
    {
        [$data, $tenantId] = $this->resolve((string) $token);
        if ($data === null) {
            return $this->expired();
        }
        $fields = $data['fields'] ?? [];
        $id = isset($data['id']) ? (int) $data['id'] : 0;

        if ($data['type'] === 'page') {
            $this->checkPermission('pages.view');
            $page = $id ? Page::where('id', $id)->where('tenant_id', $tenantId)->first() : null;
            if (is_array($page) || $page instanceof \stdClass) {
                $page = new Page((array) $page);
            }
            if ($id && !$page) {
                return $this->expired();
            }
            if (!$page) {
                $page = new Page(['tenant_id' => $tenantId, 'title' => '', 'content' => '', 'status' => 'draft',
                    'base_locale' => ($fields['base_locale'] ?? '') ?: site_default_language()]);
            }
            \Screenart\Musedock\Services\BlogPreview::$rendering = true;
            try {
                $html = (string) (new \Screenart\Musedock\Controllers\Frontend\PageController())->renderUnsaved($page, $fields);
            } finally {
                \Screenart\Musedock\Services\BlogPreview::$rendering = false;
            }
            $this->headers();
            return \Screenart\Musedock\Services\BlogPreviewHtml::clean($html);
        }

        \Screenart\Musedock\Security\Content\BlogAccess::authorize($id ? 'blog.edit' : 'blog.view', $id ?: null, false);
        $post = $id ? \Blog\Models\BlogPost::where('id', $id)->where('tenant_id', $tenantId)->first() : null;
        if ($id && !$post) {
            return $this->expired();
        }
        if (!$post) {
            $post = new \Blog\Models\BlogPost(['tenant_id' => $tenantId, 'status' => 'draft', 'post_type' => 'post',
                'base_locale' => ($fields['base_locale'] ?? '') ?: site_default_language(), 'allow_comments' => 0]);
        }
        foreach (UnsavedPreview::POST_FIELDS as $key) {
            if (array_key_exists($key, $fields)) {
                $post->$key = $fields[$key] === '' && in_array($key, ['published_at', 'featured_image', 'hero_image'], true) ? null : $fields[$key];
            }
        }
        $html = (new \Blog\Controllers\Frontend\BlogController())->renderUnsaved($post, $tenantId);
        $this->headers();

        return $html;
    }

    /** @return array{0: ?array, 1: int} */
    private function resolve(string $token): array
    {
        $tenantId = (int) (TenantManager::currentTenantId() ?? 0);
        if ($tenantId < 1) {
            return [null, 0];
        }
        $actor = Access::actor($tenantId);

        return [UnsavedPreview::load($token, $tenantId, $actor), $tenantId];
    }

    private function headers(): void
    {
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex, nofollow, noarchive');
    }

    private function expired(): string
    {
        return $this->fail(404, 'Esta vista previa ya no está disponible (caduca a las 2 horas). Vuelve al editor y pulsa otra vez «Vista previa».');
    }

    private function fail(int $code, string $message): string
    {
        http_response_code($code);
        $this->headers();
        return '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="robots" content="noindex"><title>Vista previa</title></head>'
            . '<body style="font-family:system-ui,sans-serif;padding:40px;color:#374151"><p>' . htmlspecialchars($message) . '</p></body></html>';
    }
}
