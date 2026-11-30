<?php
namespace Screenart\Musedock\Middlewares;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Security\PermissionManager;

class PermissionMiddleware
{
    private string $permission;
    
    public function __construct(string $permission)
    {
        $this->permission = $permission;
    }
    
    public function handle()
    {
        // Iniciar sesión (esto ya actualiza la actividad automáticamente)
        SessionSecurity::startSession();
        
        $actor = SessionSecurity::getAuthenticatedUser();
        $userId = $actor['id'] ?? null;
        $tenantId = $actor['tenant_id'] ?? null;
        $userType = $actor['type'] ?? null;

        // Verificar que tenemos una sesión válida
        if (!$userId || !$userType) {
            flash('error', 'Sesión no válida.');
            // Redirigir a login dinámico según contexto (tenant o superadmin)
            // Usar $GLOBALS['tenant'] en lugar de $tenantId (sesión) para determinar el contexto
            $musedockBase = '/' . trim((string) \Screenart\Musedock\Env::get('ADMIN_PATH_MUSEDOCK', 'musedock'), '/');
            $loginUrl = isset($GLOBALS['tenant']) ? admin_url('login') : "{$musedockBase}/login";
            header("Location: {$loginUrl}");
            exit;
        }

        // Validación del permiso dinámico con tipo
        if (!PermissionManager::userHasPermissionWithType($userId, $userType, $this->permission, $tenantId)) {
            \Screenart\Musedock\Security\Content\Access::deny();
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
