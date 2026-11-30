<?php

namespace Screenart\Musedock\Middlewares;

use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Security\PermissionManager;

class RoleMiddleware
{
    private string $role;

    public function __construct(string $role)
    {
        $this->role = $role;
    }

    public function handle()
    {
        SessionSecurity::startSession();

        $actor = SessionSecurity::getAuthenticatedUser();
        if (($actor['type'] ?? '') === 'super_admin'
            && \Screenart\Musedock\Helpers\PermissionHelper::isSuperAdminRoot((int)$actor['id'])) {
            return true;
        }
        $userId = $actor['id'] ?? null;
        $tenantId = $actor['tenant_id'] ?? null;
        $userType = $actor['type'] ?? 'admin';

        if (!$userId) {
            flash('error', 'Sesión no válida.');
            // Redirigir a login dinámico según contexto (tenant o superadmin)
            // Usar $GLOBALS['tenant'] en lugar de $tenantId (sesión) para determinar el contexto
            $musedockBase = '/' . trim((string) \Screenart\Musedock\Env::get('ADMIN_PATH_MUSEDOCK', 'musedock'), '/');
            $loginUrl = isset($GLOBALS['tenant']) ? admin_url('login') : "{$musedockBase}/login";
            header("Location: {$loginUrl}");
            exit;
        }

        if (!PermissionManager::userHasRole($userId, $this->role, $tenantId, $userType)) {
            flash('error', 'No tienes el rol necesario para acceder a esta sección.');
            // Redirigir a dashboard dinámico según contexto (tenant o superadmin)
            // Usar $GLOBALS['tenant'] en lugar de $tenantId (sesión) para determinar el contexto
            $musedockBase = '/' . trim((string) \Screenart\Musedock\Env::get('ADMIN_PATH_MUSEDOCK', 'musedock'), '/');
            $dashboardUrl = isset($GLOBALS['tenant']) ? admin_url('dashboard') : "{$musedockBase}/dashboard";
            header("Location: {$dashboardUrl}");
            exit;
        }

        return true;
    }
}
