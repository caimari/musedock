<?php

namespace Screenart\Musedock\Controllers\Api\V1;

use Screenart\Musedock\Middlewares\ApiKeyAuth;
use Screenart\Musedock\Database;
use Screenart\Musedock\Models\Page;

class PageController
{
    // =========================================================================
    // GET /api/v1/pages?tenant_id=X&page=1&per_page=20&status=published
    // =========================================================================
    public function index()
    {
        ApiKeyAuth::requirePermission('pages.read');

        $tenantId = ApiKeyAuth::resolveTenantId();
        if (!$tenantId) {
            ApiKeyAuth::respond(422, 'VALIDATION_ERROR', 'tenant_id is required.');
        }

        $page    = max(1, (int)($_GET['page'] ?? 1));
        $perPage = min(100, max(1, (int)($_GET['per_page'] ?? 20)));
        $status  = $_GET['status'] ?? null;
        $offset  = ($page - 1) * $perPage;

        $pdo = Database::connect();

        $countSql = "SELECT COUNT(*) FROM pages WHERE tenant_id = ?";
        $countParams = [$tenantId];
        if ($status && in_array($status, ['draft', 'published', 'trash'])) {
            $countSql .= " AND status = ?";
            $countParams[] = $status;
        } else {
            $countSql .= " AND status != 'trash'";
        }
        $countStmt = $pdo->prepare($countSql);
        $countStmt->execute($countParams);
        $total = (int) $countStmt->fetchColumn();

        $sql = "SELECT id, title, slug, status, visibility, is_homepage, published_at, created_at, updated_at
                FROM pages WHERE tenant_id = ?";
        $params = [$tenantId];
        if ($status && in_array($status, ['draft', 'published', 'trash'])) {
            $sql .= " AND status = ?";
            $params[] = $status;
        } else {
            $sql .= " AND status != 'trash'";
        }
        $sql .= " ORDER BY created_at DESC LIMIT ? OFFSET ?";
        $params[] = $perPage;
        $params[] = $offset;

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $pages = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        echo json_encode([
            'success'    => true,
            'tenant_id'  => $tenantId,
            'pages'      => $pages,
            'pagination' => [
                'total'     => $total,
                'page'      => $page,
                'per_page'  => $perPage,
                'last_page' => (int) ceil($total / $perPage),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    // =========================================================================
    // GET /api/v1/pages/{id}
    // =========================================================================
    public function show(int $id)
    {
        ApiKeyAuth::requirePermission('pages.read');

        $pdo = Database::connect();
        $stmt = $pdo->prepare("SELECT * FROM pages WHERE id = ? LIMIT 1");
        $stmt->execute([$id]);
        $page = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$page) {
            ApiKeyAuth::respond(404, 'NOT_FOUND', 'Page not found.');
        }
        $this->enforceTenantAccess($page);

        $page['url'] = $this->buildPageUrl($page);

        echo json_encode(['success' => true, 'page' => $page], JSON_UNESCAPED_UNICODE);
    }

    // =========================================================================
    // POST /api/v1/pages
    // =========================================================================
    public function store()
    {
        return $this->editorialMutation('create',null);
    }

    // =========================================================================
    // PUT /api/v1/pages/{id}
    // =========================================================================
    public function update(int $id)
    {
        return $this->editorialMutation('update',$id);
    }

    // =========================================================================
    // DELETE /api/v1/pages/{id}
    // =========================================================================
    public function destroy(int $id)
    {
        return $this->editorialMutation('archive',$id);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    private function editorialMutation(string $action,?int $id): void
    {
        ApiKeyAuth::requirePermission('pages.'.match($action){'create'=>'create','archive'=>'delete',default=>'update'});
        $site=ApiKeyAuth::resolveTenantId();if(!$site)ApiKeyAuth::respond(422,'VALIDATION_ERROR','tenant_id is required.');
        $input=ApiKeyAuth::getJsonInput();$service=new \Screenart\Musedock\Services\Editorial\EditorialService(Database::connect());
        try{
            if($id!==null){$current=$service->get('page',$site,$id);$input['id']=$id;$input['expected_revision']=$input['expected_revision']??$current['revision'];}
            if($action==='create'&&!isset($input['slug']))$input['slug']=$this->slugify(ContentPolicy::plain($input['title']??''));
            if(($input['status']??'')==='trash')ApiKeyAuth::requirePermission('pages.delete');
            $notice=null;
            if(isset($input['status']))[$input['status'],$notice]=ContentPolicy::resolveStatus('pages',$input['status']);
            $requestKey='page-api:'.hash('sha256',ApiKeyAuth::key()->id.':'.$action.':'.($input['idempotency_key']??bin2hex(random_bytes(16))));
            $result=$service->recover('page',$action,$site,$input,$requestKey);
            if($result){if($result['status']==='published')ApiKeyAuth::requirePermission('pages.publish');}
            else{$plan=$service->plan('page',$action,$site,$input);if($service->requiresPublish($plan))ApiKeyAuth::requirePermission('pages.publish');$result=$service->execute($plan,(int)(ApiKeyAuth::key()->user_id??0),$requestKey);}
            $page=$service->get('page',$site,$result['id']);$page['url']=$this->buildPageUrl($page);
            http_response_code($action==='create'?201:200);echo json_encode(['success'=>true,'page'=>$page,'notice'=>$notice],JSON_UNESCAPED_UNICODE);
        }catch(\Screenart\Musedock\Services\Mcp\ApiAbort $e){throw $e;}catch(\PDOException $e){ApiKeyAuth::respond(500,'EDITORIAL_STORAGE','No se pudo guardar el contenido editorial.');}catch(\RuntimeException $e){ApiKeyAuth::respond(422,'VALIDATION_ERROR',$e->getMessage());}
    }

    private function enforceTenantAccess(array $row): void
    {
        $key = ApiKeyAuth::key();
        if (!$key->isSuperadmin() && (int)($row['tenant_id'] ?? 0) !== (int)$key->tenant_id) {
            ApiKeyAuth::respond(404, 'NOT_FOUND', 'Page not found.');
        }
        if ($key->isSuperadmin() && !$key->canAccessTenant((int)($row['tenant_id'] ?? 0))) {
            ApiKeyAuth::respond(403, 'TENANT_NOT_ALLOWED', 'This key cannot access this tenant.');
        }
    }

    private function slugify(string $text): string
    {
        $slug = mb_strtolower(trim($text));
        $slug = str_replace(['á','é','í','ó','ú','ü','ñ','ç','ä','ö','ë','ï'], ['a','e','i','o','u','u','n','c','a','o','e','i'], $slug);
        $slug = preg_replace('/[^a-z0-9\s-]/', '', $slug);
        $slug = preg_replace('/[\s-]+/', '-', $slug);
        return trim($slug, '-') ?: 'page-' . time();
    }

    private function ensureUniqueSlug(string $slug, int $tenantId, \PDO $pdo): string
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pages WHERE slug = ? AND tenant_id = ? AND status != 'trash'");
        $stmt->execute([$slug, $tenantId]);
        if ((int)$stmt->fetchColumn() === 0) return $slug;

        $i = 2;
        while (true) {
            $candidate = $slug . '-' . $i;
            $stmt->execute([$candidate, $tenantId]);
            if ((int)$stmt->fetchColumn() === 0) return $candidate;
            $i++;
        }
    }

    private function getPagePrefix(int $tenantId, \PDO $pdo): ?string
    {
        try {
            $stmt = $pdo->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'page_url_prefix' LIMIT 1");
            $stmt->execute([$tenantId]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if ($row) {
                $val = $row['value'];
                return ($val === '' || $val === null) ? null : $val;
            }
        } catch (\Exception $e) {}
        return 'p';
    }

    private function buildPageUrl(array $page): string
    {
        $service=new \Screenart\Musedock\Services\Editorial\EditorialService(Database::connect());
        $site=(int)($page['tenant_id']??0);return $service->baseUrl($site).$service->path('page',$site,$page);
    }
}
