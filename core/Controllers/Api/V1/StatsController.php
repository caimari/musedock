<?php

namespace Screenart\Musedock\Controllers\Api\V1;

use Screenart\Musedock\Database;
use Screenart\Musedock\Middlewares\ApiKeyAuth;

/** API usage reports must obey the same tenant restrictions as content. */
final class StatsController
{
    public function index(): void
    {
        $key = ApiKeyAuth::key();
        if (!$key || !$key->isSuperadmin()) {
            ApiKeyAuth::respond(403, 'FORBIDDEN', 'Only superadmin keys can access stats.');
        }
        ApiKeyAuth::requirePermission('tenants.read');
        $tenantId = ApiKeyAuth::resolveTenantId();
        $allowed = $key->getAllowedTenantIds();
        $days = min(90, max(1, (int) ($_GET['days'] ?? 30)));
        $where = 'atl.created_at > ?';
        $params = [date('Y-m-d H:i:s', time() - $days * 86400)];
        if ($tenantId !== null) {
            $where .= ' AND atl.tenant_id = ?';
            $params[] = $tenantId;
        }
        if ($allowed !== null) {
            if (!$allowed) {
                $where .= ' AND 1 = 0';
            } else {
                $where .= ' AND atl.tenant_id IN (' . implode(',', array_fill(0, count($allowed), '?')) . ')';
                $params = array_merge($params, $allowed);
            }
        }

        try {
            $pdo = Database::connect();
            $queries = [
                'total_calls' => "SELECT COUNT(*) FROM api_tool_logs atl WHERE {$where}",
                'by_tool' => "SELECT atl.tool_name, COUNT(*) as calls,
                    SUM(CASE WHEN atl.success = 1 THEN 1 ELSE 0 END) as success_count,
                    ROUND(AVG(atl.duration_ms)) as avg_ms
                    FROM api_tool_logs atl WHERE {$where} GROUP BY atl.tool_name ORDER BY calls DESC",
                'by_tenant' => "SELECT atl.tenant_id, t.name as tenant_name, t.domain, COUNT(*) as calls
                    FROM api_tool_logs atl LEFT JOIN tenants t ON t.id = atl.tenant_id
                    WHERE {$where} GROUP BY atl.tenant_id, t.name, t.domain ORDER BY calls DESC",
                'by_key' => "SELECT atl.api_key_id, ak.name as key_name, COUNT(*) as calls
                    FROM api_tool_logs atl LEFT JOIN api_keys ak ON ak.id = atl.api_key_id
                    WHERE {$where} GROUP BY atl.api_key_id, ak.name ORDER BY calls DESC",
                'daily' => "SELECT DATE(atl.created_at) as day, COUNT(*) as calls
                    FROM api_tool_logs atl WHERE {$where} GROUP BY DATE(atl.created_at) ORDER BY day",
            ];
            $result = ['success' => true, 'period' => "{$days} days"];
            foreach ($queries as $name => $sql) {
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $result[$name] = $name === 'total_calls' ? (int) $stmt->fetchColumn() : $stmt->fetchAll(\PDO::FETCH_ASSOC);
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($result, JSON_UNESCAPED_UNICODE);
        } catch (\PDOException $e) {
            error_log('API stats: ' . $e->getMessage());
            ApiKeyAuth::respond(500, 'STATS_ERROR', 'Unable to load API statistics.');
        }
    }
}
