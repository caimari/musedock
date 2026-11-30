<?php
namespace Screenart\Musedock\Middlewares;

use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Database;

class AuthMiddleware {
    public function handle()
    {
        SessionSecurity::startSession();
        $adminPath = '/' . admin_path();

        try {
            $actor = SessionSecurity::getAuthenticatedUser();
            if (!$actor && isset($_COOKIE['remember_token']) && SessionSecurity::checkRemembered()) {
                $actor = SessionSecurity::getAuthenticatedUser();
            }
        } catch (\Throwable $e) {
            // A failed identity check must never fall through to a weaker existence check.
            error_log('AuthMiddleware identity check failed: ' . get_class($e));
            \Screenart\Musedock\Security\Content\Access::deny(503);
        }

        if (($actor['type'] ?? '') === 'super_admin' && ($actor['role'] ?? '') === 'superadmin') {
            return true;
        }

        if (($actor['type'] ?? '') === 'admin'
            && (int)($actor['tenant_id'] ?? 0) === (int)($GLOBALS['tenant']['id'] ?? 0)) {
            \Screenart\Musedock\Security\PanelAccess::enforce();
            return true;
        }

        // Frontend members and administrators of a different site are not panel identities.
        unset($_SESSION['admin'], $_SESSION['user']);
        SessionSecurity::clearAuthenticationCache();
        header("Location: {$adminPath}/login");
        exit;
    }

    /**
     * Limpia los registros de actividad inactivos
     * 
     * @param int $hoursInactive Horas de inactividad para considerar una sesión expirada
     * @return array Resultado de la limpieza
     */
    public static function cleanInactiveUsers($hoursInactive = 24)
    {
        try {
            $db = Database::connect();
            $results = [
                'admin_activities' => 0,
                'user_activities' => 0,
                'super_admin_activities' => 0
            ];
            
            // Limpiar actividad de admins
            $stmt = $db->prepare("
                DELETE FROM admin_activity 
                WHERE last_active < DATE_SUB(NOW(), INTERVAL :hours HOUR)
            ");
            $stmt->execute(['hours' => $hoursInactive]);
            $results['admin_activities'] = $stmt->rowCount();
            
            // Limpiar actividad de usuarios
            $stmt = $db->prepare("
                DELETE FROM user_activity 
                WHERE last_active < DATE_SUB(NOW(), INTERVAL :hours HOUR)
            ");
            $stmt->execute(['hours' => $hoursInactive]);
            $results['user_activities'] = $stmt->rowCount();
            
            // Limpiar actividad de superadmins
            $stmt = $db->prepare("
                DELETE FROM super_admin_activity 
                WHERE last_active < DATE_SUB(NOW(), INTERVAL :hours HOUR)
            ");
            $stmt->execute(['hours' => $hoursInactive]);
            $results['super_admin_activities'] = $stmt->rowCount();
            
            $totalCount = $results['admin_activities'] + $results['user_activities'] + $results['super_admin_activities'];
            if ($totalCount > 0) {
                error_log("Limpieza: Se eliminaron {$totalCount} registros de actividad inactivos");
            }
            
            return $results;
        } catch (\Exception $e) {
            error_log("Error al limpiar usuarios inactivos: " . get_class($e));
            return false;
        }
    }
    
    /**
     * Obtiene los usuarios activos actualmente en el sistema
     * 
     * @param int $minutes Minutos para considerar un usuario activo
     * @return array Lista de usuarios activos
     */
    public static function getActiveUsers($minutes = 15) 
    {
        try {
            $db = Database::connect();
            $result = [];
            
            // Obtener superadmins activos
            $stmt = $db->prepare("
                SELECT 
                    sa.id as user_id, 
                    'super_admin' as user_type, 
                    a.last_active, 
                    a.ip, 
                    a.user_agent,
                    sa.name,
                    sa.email
                FROM 
                    super_admin_activity a
                JOIN 
                    super_admins sa ON a.super_admin_id = sa.id
                WHERE 
                    a.last_active > DATE_SUB(NOW(), INTERVAL :minutes MINUTE)
            ");
            $stmt->execute(['minutes' => $minutes]);
            $result = array_merge($result, $stmt->fetchAll(\PDO::FETCH_ASSOC));
            
            // Obtener admins activos
            $stmt = $db->prepare("
                SELECT 
                    a.admin_id as user_id, 
                    'admin' as user_type, 
                    a.last_active, 
                    a.ip, 
                    a.user_agent,
                    adm.name,
                    adm.email
                FROM 
                    admin_activity a
                JOIN 
                    admins adm ON a.admin_id = adm.id
                WHERE 
                    a.last_active > DATE_SUB(NOW(), INTERVAL :minutes MINUTE)
            ");
            $stmt->execute(['minutes' => $minutes]);
            $result = array_merge($result, $stmt->fetchAll(\PDO::FETCH_ASSOC));
            
            // Obtener usuarios activos
            $stmt = $db->prepare("
                SELECT 
                    a.user_id, 
                    'user' as user_type, 
                    a.last_active, 
                    a.ip, 
                    a.user_agent,
                    u.name,
                    u.email
                FROM 
                    user_activity a
                JOIN 
                    users u ON a.user_id = u.id
                WHERE 
                    a.last_active > DATE_SUB(NOW(), INTERVAL :minutes MINUTE)
            ");
            $stmt->execute(['minutes' => $minutes]);
            $result = array_merge($result, $stmt->fetchAll(\PDO::FETCH_ASSOC));
            
            // Ordenar por última actividad
            usort($result, function($a, $b) {
                return strtotime($b['last_active']) - strtotime($a['last_active']);
            });
            
            return $result;
        } catch (\Exception $e) {
            error_log("Error al obtener usuarios activos: " . get_class($e));
            return [];
        }
    }
}