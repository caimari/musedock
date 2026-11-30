<?php

namespace Screenart\Musedock\Services\AI;

use Screenart\Musedock\Database;
use Screenart\Musedock\Services\AI\Models\Usage;

/**
 * AI Image Generation Service
 * Supports: OpenAI (DALL-E), MiniMax, Picalias, FAL
 */
class AIImageService
{
    /**
     * Generate an image with a specific provider
     *
     * @param int $providerId Provider ID from ai_image_providers table
     * @param string $prompt Text prompt for image generation
     * @param array $options ['size' => '1024x1024', 'style' => 'natural', 'quality' => 'standard', 'n' => 1]
     * @param array $metadata ['user_id', 'user_type', 'tenant_id', 'module', 'action']
     * @return array ['url' => string, 'local_path' => string, 'model' => string, 'provider' => string]
     */
    public static function generate(int $providerId, string $prompt, array $options = [], array $metadata = []): array
    {
        $tenantId = !empty($metadata['tenant_id']) ? (int) $metadata['tenant_id'] : null;
        // Get provider config
        $provider = self::getProvider($providerId);
        if (!$provider || !self::providerAvailableTo($provider, $tenantId)) {
            throw new \Exception("Proveedor de imagen no encontrado (ID: {$providerId})");
        }
        if (!$provider['active']) {
            throw new \Exception("El proveedor de imagen '{$provider['name']}' no está activo");
        }

        // Check tenant limits
        if ($tenantId) {
            $quota = Usage::hasTenantExceededDailyLimit($tenantId);
            if ($quota['exceeded']) {
                throw new \Exception("Se ha alcanzado el límite diario de uso de IA para este sitio");
            }
        }

        // Resolve API key (tenant key takes priority)
        $apiKey = self::resolveApiKey($provider, $tenantId);
        if (empty($apiKey)) {
            throw new \Exception("No hay API key configurada para el proveedor '{$provider['name']}'");
        }

        ImageTrace::$context=['request_id'=>$GLOBALS['mcp_request_id']??null,'tenant_id'=>$tenantId,'provider_id'=>$providerId,'provider_type'=>$provider['provider_type'],'model'=>$provider['model']??null];
        $started=microtime(true);
        ImageTrace::record('provider_request_started');
        try {
        // Generate based on provider type
        $result = match ($provider['provider_type']) {
            'openai'   => self::generateOpenAI($apiKey, $prompt, $provider, $options),
            'minimax'  => self::generateMiniMax($apiKey, $prompt, $provider, $options),
            'picalias' => self::generatePicalias($apiKey, $prompt, $provider, $options),
            'fal'      => self::generateFAL($apiKey, $prompt, $provider, $options),
            default    => throw new \Exception("Tipo de proveedor de imagen no soportado: {$provider['provider_type']}")
        };

        ImageTrace::record('provider_response_received');
        // Download and save image locally
        $metadata['ai_generation']=['prompt'=>$prompt,'provider_id'=>$providerId,'provider_type'=>$provider['provider_type'],'provider_name'=>$provider['name'],'model'=>$result['model'],
            'requested_size'=>$options['size']??'1024x1024','quality'=>$options['quality']??'standard','created_at'=>gmdate('c'),'prompt_optimizer'=>$provider['provider_type']==='minimax',
            'request_id'=>$GLOBALS['mcp_request_id']??null];
        $localPath = self::downloadAndSave($result['url'], $tenantId, $metadata);
        ImageTrace::record('image_saved',['duration_ms'=>(int)((microtime(true)-$started)*1000)]);
        } catch (\Throwable $e) {
            ImageTrace::record('generation_failed',['duration_ms'=>(int)((microtime(true)-$started)*1000),'error_type'=>get_class($e)]);
            throw $e;
        } finally { ImageTrace::$context=[]; }

        // Log usage
        try {
            $usage = new Usage();
            $usage->log([
                'provider_id' => $providerId,
                'prompt' => $prompt,
                'provider_type' => $provider['provider_type'],
                'model' => $result['model'],
                'prompt_tokens' => mb_strlen($prompt),
                'completion_tokens' => 0,
                'total_tokens' => 1, // 1 image = 1 "token" for quota purposes
                'user_id' => $metadata['user_id'] ?? null,
                'user_type' => $metadata['user_type'] ?? null,
                'tenant_id' => $tenantId,
                'module' => $metadata['module'] ?? 'aiimage',
                'action' => $metadata['action'] ?? 'generate_image',
                'source' => $metadata['source'] ?? 'system_key',
            ]);
        } catch (\Exception $e) {
            error_log("[AIImage] Error logging usage: " . $e->getMessage());
        }

        return [
            'url' => $result['url'],
            'local_path' => $localPath,
            'model' => $result['model'],
            'provider' => $provider['name'],
            'provider_type' => $provider['provider_type'],
        ];
    }

    /**
     * Generate with the default image provider
     */
    public static function generateWithDefault(string $prompt, array $options = [], array $metadata = []): array
    {
        $provider = self::getDefaultProvider($metadata['tenant_id'] ?? null);
        if (!$provider) {
            throw new \Exception("No hay proveedor de imagen por defecto configurado");
        }
        return self::generate((int)$provider['id'], $prompt, $options, $metadata);
    }

    /**
     * OpenAI DALL-E generation
     */
    private static function generateOpenAI(string $apiKey, string $prompt, array $provider, array $options): array
    {
        $model = $options['model'] ?? $provider['model'] ?? 'dall-e-3';
        $size = $options['size'] ?? '1024x1024';
        $quality = $options['quality'] ?? 'standard';
        $style = $options['style'] ?? 'natural';

        $payload = [
            'model' => $model,
            'prompt' => $prompt,
            'n' => 1,
            'size' => $size,
            'response_format' => 'url',
        ];

        // DALL-E 3 supports quality and style
        if ($model === 'dall-e-3') {
            $payload['quality'] = $quality;
            $payload['style'] = $style;
        }

        $endpoint = $provider['endpoint'] ?? 'https://api.openai.com/v1/images/generations';

        $response = self::httpPost($endpoint, $payload, [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ]);

        if (!isset($response['data'][0]['url'])) {
            throw new \Exception("OpenAI no devolvió una imagen: " . json_encode($response));
        }

        return [
            'url' => $response['data'][0]['url'],
            'model' => $model,
        ];
    }

    /**
     * MiniMax image generation
     * API: https://api.minimax.io/v1/image_generation
     * Model: image-01
     * Aspect ratios: 1:1, 16:9, 4:3, 3:2, 2:3, 3:4, 9:16, 21:9
     * Cost: ~$0.01 per generation
     */
    private static function miniMaxPayload(string $prompt,array $provider,array $options): array
    {
        $model = $options['model'] ?? $provider['model'] ?? 'image-01';
        $size = $options['size'] ?? '1024x1024';

        if (!preg_match('/^([0-9]{3,4})x([0-9]{3,4})$/D',$size,$dimensions) || (int)$dimensions[1]<512 || (int)$dimensions[1]>2048 || (int)$dimensions[2]<512 || (int)$dimensions[2]>2048 || (int)$dimensions[1]%8 || (int)$dimensions[2]%8) throw new \InvalidArgumentException('MiniMax requiere dimensiones entre 512 y 2048, múltiplos de 8.');
        if (($options['quality']??'standard')!=='standard') throw new \InvalidArgumentException('El adaptador MiniMax admite quality=standard.');
        if (mb_strlen($prompt)>1500) throw new \InvalidArgumentException('MiniMax admite prompts de hasta 1500 caracteres.');

        return [
            'model' => $model,
            'prompt' => $prompt,
            'width' => (int)explode('x',$size)[0],
            'height' => (int)explode('x',$size)[1],
            'response_format' => 'url',
            'n' => 1,
            'prompt_optimizer' => true,
        ];

    }
    private static function generateMiniMax(string $apiKey, string $prompt, array $provider, array $options): array
    {
        $payload=self::miniMaxPayload($prompt,$provider,$options);
        $model=$payload['model'];
        $endpoint=$provider['endpoint']??'https://api.minimax.io/v1/image_generation';

        $response = self::httpPost($endpoint, $payload, [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ]);

        ImageTrace::record('provider_api_status',['provider_status'=>(int)($response['base_resp']['status_code']??0)]);
        // Check for API errors
        if (isset($response['base_resp']['status_code']) && $response['base_resp']['status_code'] !== 0) {
            throw new \Exception("MiniMax error: " . ($response['base_resp']['status_msg'] ?? 'Error desconocido'));
        }

        $url = $response['data']['image_urls'][0] ?? null;
        if (!$url) {
            throw new \Exception("MiniMax no devolvio una imagen: " . json_encode($response));
        }

        return [
            'url' => $url,
            'model' => $model,
        ];
    }

    /**
     * Picalias image generation (custom provider - placeholder for API instructions)
     */
    private static function generatePicalias(string $apiKey, string $prompt, array $provider, array $options): array
    {
        $model = $options['model'] ?? $provider['model'] ?? 'default';
        $size = $options['size'] ?? '1024x1024';

        $endpoint = $provider['endpoint'] ?? 'https://api.picalias.com/v1/generate';

        $payload = [
            'model' => $model,
            'prompt' => $prompt,
            'size' => $size,
        ];

        $response = self::httpPost($endpoint, $payload, [
            'Authorization: Bearer ' . $apiKey,
            'Content-Type: application/json',
        ]);

        // Picalias response - adjust when API docs are provided
        $url = $response['data']['url'] ?? $response['url'] ?? $response['image_url'] ?? null;
        if (!$url) {
            throw new \Exception("Picalias no devolvió una imagen: " . json_encode($response));
        }

        return [
            'url' => $url,
            'model' => $model,
        ];
    }

    /**
     * FAL.ai image generation
     */
    private static function generateFAL(string $apiKey, string $prompt, array $provider, array $options): array
    {
        $model = $options['model'] ?? $provider['model'] ?? 'fal-ai/flux/schnell';
        $size = $options['size'] ?? '1024x1024';

        // Parse size to width/height
        $parts = explode('x', $size);
        $width = (int)($parts[0] ?? 1024);
        $height = (int)($parts[1] ?? 1024);

        $endpoint = $provider['endpoint'] ?? "https://fal.run/{$model}";

        $payload = [
            'prompt' => $prompt,
            'image_size' => [
                'width' => $width,
                'height' => $height,
            ],
            'num_images' => 1,
        ];

        $response = self::httpPost($endpoint, $payload, [
            'Authorization: Key ' . $apiKey,
            'Content-Type: application/json',
        ]);

        $url = $response['images'][0]['url'] ?? $response['data'][0]['url'] ?? null;
        if (!$url) {
            throw new \Exception("FAL no devolvió una imagen: " . json_encode($response));
        }

        return [
            'url' => $url,
            'model' => $model,
        ];
    }

    /**
     * Download image from URL and save via the Media Manager system.
     * This ensures: proper thumbnails (420px + 800px), storage quota tracking,
     * Flysystem compatibility (R2/S3-ready), and visibility in the File Manager.
     */
    private static function downloadAndSave(string $url, ?int $tenantId, array $metadata): string
    {
        $imageData = \Screenart\Musedock\Security\UrlGuard::fetch($url, 10485760, 60);
        if ($imageData === null) throw new \Exception('No se pudo descargar una imagen pública válida');
        \Screenart\Musedock\Services\Mcp\Direct\Media::validateImage($imageData,10485760);

        // Detect MIME type from content
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->buffer($imageData);
        $ext = match ($mime) {
            'image/png' => 'png',
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };

        // Save to a temp file so we can use the Media Manager's thumbnail system
        $tmpFile = tempnam(sys_get_temp_dir(), 'ai_img_');
        $tmpFileExt = $tmpFile . '.' . $ext;
        @unlink($tmpFile);
        file_put_contents($tmpFileExt, $imageData);

        try {
            // Use the Media Manager's upload infrastructure
            $mediaController = new \MediaManager\Controllers\MediaController();
            $result = $mediaController->uploadFromFile($tmpFileExt, $mime, $tenantId, [
                'original_name' => 'ai-generated-' . date('Ymd-His') . '.' . $ext,
                'user_id' => $metadata['user_id'] ?? null,
                'folder_id' => null,
                'disk' => 'media',
            ]);
        } finally {
            @unlink($tmpFileExt);
        }

        if (!$result || !isset($result['url'])) {
            throw new \Exception("Error al registrar la imagen IA en el Media Manager");
        }

        if (empty($result['id'])) throw new \RuntimeException('La imagen guardada no devolvió su ID de medios.');
        self::saveGenerationMetadata((int)$result['id'],$tenantId,$imageData,$metadata);
        return $result['url'];
    }

    private static function saveGenerationMetadata(int $mediaId,?int $tenantId,string $imageData,array $metadata): void
    {
        $db=Database::connect();
        $s=$db->prepare('SELECT metadata FROM media WHERE id=? AND COALESCE(tenant_id,0)=?');
        $s->bindValue(1,$mediaId,\PDO::PARAM_INT);
        $s->bindValue(2,$tenantId??0,\PDO::PARAM_INT);
        $s->execute();
        $existing=$s->fetchColumn();
        if ($existing===false) throw new \RuntimeException('La imagen no pertenece al sitio de generación.');
        $saved=json_decode($existing?:'{}',true)?:[];
        $dimensions=getimagesizefromstring($imageData);
        $saved['original_resolution']=['width'=>$dimensions[0],'height'=>$dimensions[1]];
        if (isset($metadata['ai_generation'])) {
            $generation=$metadata['ai_generation'];
            if (!filter_var(Usage::getSetting('ai_log_all_prompts',true,$tenantId),FILTER_VALIDATE_BOOLEAN)) { $generation['prompt']=mb_substr($generation['prompt'],0,100); $generation['prompt_truncated']=true; }
            $generation['actual_resolution']=$saved['original_resolution'];
            $saved['ai_generation']=$generation;
        }
        $s=$db->prepare('UPDATE media SET metadata=? WHERE id=? AND COALESCE(tenant_id,0)=?');
        $s->bindValue(1,json_encode($saved,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $s->bindValue(2,$mediaId,\PDO::PARAM_INT);
        $s->bindValue(3,$tenantId??0,\PDO::PARAM_INT);
        $s->execute();
    }

    /**
     * Get provider by ID
     */
    public static function getProvider(int $id): ?array
    {
        try {
            $pdo = Database::connect();
            $stmt = $pdo->prepare("SELECT * FROM ai_image_providers WHERE id = ?");
            $stmt->execute([$id]);
            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            return $result ?: null;
        } catch (\Exception $e) {
            return null;
        }
    }

    private static function providerAvailableTo(array $provider, ?int $tenantId): bool
    {
        $owner = !empty($provider['tenant_id']) ? (int) $provider['tenant_id'] : null;
        // Only a global provider may be shared. A tenant cannot mark its own
        // endpoint system-wide and receive another tenant's credentials.
        if ($owner !== null) return $tenantId !== null && $owner === $tenantId;
        return $tenantId === null || !empty($provider['system_wide']);
    }

    /**
     * Get default image provider
     */
    public static function getDefaultProvider(?int $tenantId = null): ?array
    {
        try {
            $pdo = Database::connect();

            // First check for tenant-specific default
            if ($tenantId) {
                $stmt = $pdo->prepare("SELECT * FROM ai_image_providers WHERE active = 1 AND (tenant_id = ? OR (tenant_id IS NULL AND system_wide = 1)) ORDER BY tenant_id DESC, id ASC LIMIT 1");
                $stmt->execute([$tenantId]);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM ai_image_providers WHERE active = 1 AND tenant_id IS NULL ORDER BY id ASC LIMIT 1");
                $stmt->execute();
            }

            $result = $stmt->fetch(\PDO::FETCH_ASSOC);
            return $result ?: null;
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Get all active providers for a context
     */
    public static function getProviders(?int $tenantId = null): array
    {
        try {
            $pdo = Database::connect();

            if ($tenantId) {
                $stmt = $pdo->prepare("SELECT id, name, provider_type, model, active FROM ai_image_providers WHERE active = 1 AND (tenant_id = ? OR (tenant_id IS NULL AND system_wide = 1)) ORDER BY name ASC");
                $stmt->execute([$tenantId]);
            } else {
                $stmt = $pdo->prepare("SELECT id, name, provider_type, model, active FROM ai_image_providers WHERE active = 1 AND tenant_id IS NULL ORDER BY name ASC");
                $stmt->execute();
            }

            return $stmt->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Resolve API key (tenant-specific key takes priority)
     */
    private static function resolveApiKey(array $provider, ?int $tenantId): ?string
    {
        if (!self::providerAvailableTo($provider, $tenantId)) {
            throw new \RuntimeException('Proveedor de imagen no disponible para este sitio.');
        }
        // Check for tenant-specific key first
        if ($tenantId) {
            try {
                $pdo = Database::connect();
                $stmt = $pdo->prepare("SELECT api_key FROM ai_tenant_providers WHERE tenant_id = ? AND provider_type = ? AND active = true LIMIT 1");
                $stmt->execute([$tenantId, $provider['provider_type']]);
                $row = $stmt->fetch(\PDO::FETCH_ASSOC);
                if ($row && !empty($row['api_key'])) {
                    // Auditoría 2026-11-30: la clave se guarda cifrada (las antiguas en claro se leen igual)
                    $plain = \Screenart\Musedock\Services\AI\Models\TenantProvider::decodeKey((int) $tenantId, $row['api_key']);
                    if ($plain !== '') {
                        return $plain;
                    }
                }
            } catch (\Exception $e) {
                // Fall through to system key
            }
        }

        return $provider['api_key'] ?? null;
    }

    /**
     * HTTP POST helper
     */
    private static function httpPost(string $url, array $data, array $headers = []): array
    {
        $parts = parse_url($url);
        $ip = \Screenart\Musedock\Security\UrlGuard::resolvePublicIp($url);
        if ($ip === null || strtolower($parts['scheme'] ?? '') !== 'https') {
            throw new \InvalidArgumentException('El proveedor de imagen requiere una URL HTTPS con dirección IP pública.');
        }
        $host = trim($parts['host'], '[]');
        $port = $parts['port'] ?? 443;
        $networkStarted=microtime(true);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_RESOLVE => [$host . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($data),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 120,
            CURLOPT_CONNECTTIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        ImageTrace::record('provider_http_response',['duration_ms'=>(int)((microtime(true)-$networkStarted)*1000),'http_status'=>(int)$httpCode,'curl_errno'=>curl_errno($ch)]);
        curl_close($ch);

        if ($error) {
            throw new \Exception("Error de conexión con el proveedor de imagen: {$error}");
        }

        $decoded = json_decode($response, true);
        if ($decoded === null) {
            throw new \Exception("Respuesta inválida del proveedor de imagen (HTTP {$httpCode})");
        }

        if ($httpCode < 200 || $httpCode >= 300) {
            $errorMsg = $decoded['error']['message'] ?? $decoded['message'] ?? $decoded['error'] ?? 'Error desconocido';
            throw new \Exception("Error del proveedor de imagen (HTTP {$httpCode}): {$errorMsg}");
        }

        return $decoded;
    }
}
