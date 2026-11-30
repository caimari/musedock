<?php
namespace Screenart\Musedock\Controllers\Api;

use Screenart\Musedock\Database;
use Screenart\Musedock\Services\AI\AIImageService;
use Screenart\Musedock\Services\AI\GeneratedImageDeletion;
use Screenart\Musedock\Security\Content\Access;
use Screenart\Musedock\Security\Content\MediaAccess;

class ApiAIImageController
{
    /**
     * Generate an image with AI
     */
    public function generate()
    {
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        MediaAccess::authorize('upload', $tenantId, null, true);
        $actor = Access::actor($tenantId);
        try {
            // Verify authentication
            $userType = $actor['type'];
            $userId = (int) $actor['id'];

            // Get JSON input
            $data = $GLOBALS['_JSON_INPUT'] ?? json_decode(file_get_contents('php://input'), true);

            if (!$data || empty($data['prompt'])) {
                $this->jsonResponse(['success' => false, 'message' => 'Se requiere un prompt para generar la imagen'], 400);
                return;
            }

            $tenantId = function_exists('tenant_id') ? tenant_id() : null;

            // Allow superadmin to specify tenant_id for proper scoping
            if (!$tenantId && $userType === 'super_admin' && !empty($data['tenant_id'])) {
                $tenantId = (int)$data['tenant_id'];
            }

            $options = [
                'size' => $data['size'] ?? '1024x1024',
                'quality' => $data['quality'] ?? 'standard',
                'style' => $data['style'] ?? 'natural',
                'model' => $data['model'] ?? null,
            ];

            $metadata = [
                'user_id' => $userId,
                'user_type' => $userType,
                'tenant_id' => $tenantId,
                'module' => $data['module'] ?? 'aiimage',
                'action' => 'generate_image',
                'source' => 'system_key',
            ];

            // Use specific provider or default
            if (!empty($data['provider_id'])) {
                $result = AIImageService::generate((int)$data['provider_id'], $data['prompt'], $options, $metadata);
            } else {
                $result = AIImageService::generateWithDefault($data['prompt'], $options, $metadata);
            }

            $this->jsonResponse([
                'success' => true,
                'image' => [
                    'url' => $result['url'],
                    'local_path' => $result['local_path'],
                    'model' => $result['model'],
                    'provider' => $result['provider'],
                ],
            ]);

        } catch (\Exception $e) {
            error_log('AI image generation: ' . $e->getMessage());
            $this->jsonResponse([
                'success' => false,
                'message' => 'No se pudo generar la imagen.',
            ], 500);
        }
    }

    /**
     * Get available image providers
     */
    public function providers()
    {
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        MediaAccess::authorize('upload', $tenantId);
        try {
            $tenantId = function_exists('tenant_id') ? tenant_id() : null;
            $providers = AIImageService::getProviders($tenantId);

            $this->jsonResponse([
                'success' => true,
                'providers' => $providers,
            ]);
        } catch (\Exception $e) {
            error_log('AI image providers: ' . $e->getMessage());
            $this->jsonResponse([
                'success' => false,
                'message' => 'No se pudieron cargar los proveedores.',
            ], 500);
        }
    }

    /**
     * Delete an AI-generated image
     */
    public function delete()
    {
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        Access::actor($tenantId);
        Access::csrf();
        try {
            $data = $GLOBALS['_JSON_INPUT'] ?? json_decode(file_get_contents('php://input'), true);
            $path = $data['path'] ?? null;
            if (!is_string($path)) {
                $this->jsonResponse(['success' => false, 'message' => 'Ruta no válida.'], 400);
            }
            $images = new GeneratedImageDeletion(Database::connect(), APP_ROOT . '/storage/app/media');
            $row = $images->resolve($path, $tenantId);
            if (!$row) {
                $this->jsonResponse(['success' => false, 'message' => 'Imagen no encontrada.'], 404);
            }
            MediaAccess::authorize('delete', $tenantId, (int) $row['id'], true);
            $images->delete($row, $tenantId);
            $this->jsonResponse(['success' => true]);
        } catch (\Exception $e) {
            error_log('AI image deletion: ' . $e->getMessage());
            $this->jsonResponse(['success' => false, 'message' => 'No se pudo eliminar la imagen.'], 500);
        }
    }

    private function jsonResponse(array $data, int $statusCode = 200): void
    {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
