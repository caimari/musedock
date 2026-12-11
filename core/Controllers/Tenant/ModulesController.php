<?php

namespace Screenart\Musedock\Controllers\Tenant;

use Screenart\Musedock\View;
use Screenart\Musedock\Database;
use Screenart\Musedock\Traits\RequiresPermission;
use Screenart\Musedock\Security\SessionSecurity;

class ModulesController
{
    use RequiresPermission;

	public function index()
	{
        SessionSecurity::startSession();
        $this->checkPermission('modules.manage');

		$tenantId = tenant_id();

		// Solo mostrar módulos que estén activos en el dominio principal
		// Los tenants pueden activar/desactivar estos módulos de forma independiente
		$pdo = Database::connect();
		$stmt = $pdo->prepare("
			SELECT m.*,
				   tm.enabled AS tenant_enabled
			FROM modules m
			LEFT JOIN tenant_modules tm ON tm.module_id = m.id AND tm.tenant_id = ?
			WHERE m.active = 1
			ORDER BY m.name ASC
		");
		$stmt->execute([$tenantId]);
		$modules = $stmt->fetchAll(\PDO::FETCH_ASSOC);

		// Sincronizar versiones desde module.json (fuente de verdad)
		// Módulos públicos y privados (ModulePaths)
		foreach ($modules as &$module) {
			$__dir = \Screenart\Musedock\ModulePaths::path((string) $module['slug']);
			$jsonFile = ($__dir ?? (APP_ROOT . '/modules/' . $module['slug'])) . '/module.json';
			if (file_exists($jsonFile)) {
				$meta = json_decode(file_get_contents($jsonFile), true);
				if ($meta && isset($meta['version'])) {
					// Actualizar en memoria para la vista
					$module['version'] = $meta['version'];
					// Actualizar en BD si es diferente
					if ($module['version'] !== ($meta['version'] ?? '')) {
						$pdo->prepare("UPDATE modules SET version = ? WHERE id = ?")
							->execute([$meta['version'], $module['id']]);
					}
				}
			}
		}
		unset($module);

		return View::renderTenantAdmin('modules.index', [
			'title' => __('modules_title'),
			'modules' => $modules
		]);
	}


public function toggle($moduleId)
{
        SessionSecurity::startSession();
        $this->checkPermission('modules.manage');

    // 🔒 SECURITY: Verificar método POST
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        flash('error', 'Método no permitido');
        header('Location: ' . admin_url('/modules'));
        exit;
    }

    // 🔒 SECURITY: Verificar CSRF token
    if (!isset($_POST['_csrf']) || !verify_csrf_token($_POST['_csrf'])) {
        http_response_code(403);
        flash('error', 'Token CSRF inválido');
        header('Location: ' . admin_url('/modules'));
        exit;
    }

    // 🔒 SECURITY: Verificar contraseña del administrador
    $password = $_POST['password'] ?? '';
    if (empty($password)) {
        flash('error', 'Debes confirmar con tu contraseña.');
        header('Location: ' . admin_url('/modules'));
        exit;
    }

    // Verificar que hay sesión de admin activa
    $admin = $_SESSION['admin'] ?? null;
    if (!$admin || empty($admin['id'])) {
        flash('error', 'Sesión no válida.');
        header('Location: ' . admin_url('/modules'));
        exit;
    }

    $userId = $admin['id'];
    $pdo = Database::connect();

    // Los administradores de tenant están en la tabla 'admins', no 'users'
    $stmt = $pdo->prepare("SELECT password FROM admins WHERE id = ?");
    $stmt->execute([$userId]);
    $adminUser = $stmt->fetch(\PDO::FETCH_ASSOC);

    if (!$adminUser || !password_verify($password, $adminUser['password'])) {
        flash('error', 'Contraseña incorrecta.');
        header('Location: ' . admin_url('/modules'));
        exit;
    }

    $tenantId = tenant_id();

    // Verificar que el módulo esté activo en el dominio principal
    $pdo = Database::connect();
    $stmt = $pdo->prepare("SELECT active FROM modules WHERE id = ?");
    $stmt->execute([$moduleId]);
    $module = $stmt->fetch(\PDO::FETCH_ASSOC);

    if (!$module || !$module['active']) {
        flash('error', __('module_not_available'));
        header('Location: ' . admin_url('/modules'));
        exit;
    }

    // Consultar si ya existe
    $entry = Database::table('tenant_modules')
        ->where('tenant_id', $tenantId)
        ->where('module_id', $moduleId)
        ->first();

    if ($entry) {
        // Toggle enabled - Verifica si $entry es un objeto o un array
        $isEnabled = is_array($entry) ? $entry['enabled'] : $entry->enabled;

        // Convertir a entero explícitamente para PostgreSQL (SMALLINT)
        $newEnabledValue = $isEnabled ? 0 : 1;

        Database::table('tenant_modules')
            ->where('tenant_id', $tenantId)
            ->where('module_id', $moduleId)
            ->update(['enabled' => $newEnabledValue]);
    } else {
        Database::table('tenant_modules')->insert([
            'tenant_id' => $tenantId,
            'module_id' => $moduleId,
            'enabled' => 1
        ]);
    }

    flash('success', __('modules_updated'));
    header('Location: ' . admin_url('/modules'));
    exit;
}
}