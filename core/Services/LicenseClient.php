<?php

namespace Screenart\Musedock\Services;

/**
 * HTTP client for the MuseDock License Server API.
 * Used by Plugin Store to verify licenses, browse catalog, and download products.
 */
class LicenseClient
{
    private static function getBaseUrl(): string
    {
        return rtrim(
            defined('LICENSE_SERVER_URL') ? LICENSE_SERVER_URL
            : ($_ENV['LICENSE_SERVER_URL'] ?? 'https://license.musedock.com'),
            '/'
        );
    }

    private static function getStoragePath(): string
    {
        return APP_ROOT . '/storage/premium-licenses.json';
    }

    /**
     * Get the public product catalog from the License Server.
     * @return array List of products or empty array on failure
     */
    public static function getCatalog(): array
    {
        $response = self::request('GET', '/api/v1/products/catalog');
        return $response['products'] ?? [];
    }

    /**
     * Verify a license key for a specific product and domain.
     * @return array|null Response data or null on failure
     */
    public static function verifyLicense(string $key, string $domain, string $productSlug): ?array
    {
        return self::request('POST', '/api/v1/licenses/verify', [
            'key'          => $key,
            'domain'       => $domain,
            'product_slug' => $productSlug,
        ]);
    }

    /**
     * Activate (bind) a license key to a domain.
     * @return array|null Response data or null on failure
     */
    public static function activateLicense(string $key, string $domain): ?array
    {
        return self::request('POST', '/api/v1/licenses/activate-domain', [
            'key'    => $key,
            'domain' => $domain,
        ]);
    }

    /**
     * Download a product ZIP file from the License Server.
     * @return string|null Path to the downloaded temp file or null on failure
     */
    public static function downloadProduct(string $productSlug, string $key): ?string
    {
        // La clave va en la cabecera Authorization, no en la URL: las URL quedan en los registros de acceso.
        $url = self::getBaseUrl() . '/api/v1/downloads/' . rawurlencode($productSlug);

        $ctx = stream_context_create([
            'http' => [
                'method'  => 'GET',
                'timeout' => 120,
                'ignore_errors' => true,
                'header'  => "User-Agent: MuseDock-CMS\r\nAuthorization: Bearer " . $key . "\r\n",
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ]);

        $data = @file_get_contents($url, false, $ctx);
        if ($data === false) {
            return null;
        }

        $status = 0;
        $expectedSha = null;
        foreach (($http_response_header ?? []) as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
                $status = (int) $m[1]; // el último gana (redirecciones)
            } elseif (stripos($h, 'X-Content-SHA256:') === 0) {
                $expectedSha = strtolower(trim(substr($h, strlen('X-Content-SHA256:'))));
            }
        }
        if ($status !== 200) {
            return null;
        }

        // Check if response is JSON error
        if (str_starts_with($data, '{')) {
            $json = json_decode($data, true);
            if (isset($json['error'])) {
                return null;
            }
        }

        // Integridad: si el servidor de licencias anuncia el SHA-256 del paquete, debe coincidir con lo recibido.
        // (El servidor de licencias aún no lo anuncia: pendiente de exigirlo cuando lo haga, idealmente firmado.)
        if ($expectedSha !== null && preg_match('/^[a-f0-9]{64}$/', $expectedSha) && !hash_equals($expectedSha, hash('sha256', $data))) {
            error_log("LicenseClient: el paquete de '{$productSlug}' no coincide con su SHA-256 anunciado; descartado");
            return null;
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'mdk_') . '.zip';
        file_put_contents($tmpFile, $data);
        return $tmpFile;
    }

    /**
     * Manifiesto de un producto (GET /api/v1/products/{slug}/manifest, clave en Authorization: Bearer): última versión
     * disponible y las no retiradas, con SHA-256, tamaño, versión mínima de CMS y changelog.
     * @return array{status: string, data: ?array} status: 'ok' | 'denied' (clave sin licencia activa, anulada o caducada)
     *         | 'unreachable' (sin respuesta, límite de peticiones o respuesta no válida: no se concluye nada)
     */
    public static function manifest(string $productSlug, string $key): array
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]{0,63}$/', $productSlug)) {
            return ['status' => 'unreachable', 'data' => null];
        }
        $ctx = stream_context_create([
            'http' => ['method' => 'GET', 'timeout' => 15, 'ignore_errors' => true,
                'header' => "User-Agent: MuseDock-CMS\r\nAccept: application/json\r\nAuthorization: Bearer " . $key . "\r\n"],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents(self::getBaseUrl() . '/api/v1/products/' . rawurlencode($productSlug) . '/manifest', false, $ctx);
        if ($body === false) {
            return ['status' => 'unreachable', 'data' => null];
        }
        $status = 0;
        foreach (($http_response_header ?? []) as $h) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) { $status = (int) $m[1]; }
        }
        $data = json_decode($body, true);
        if ($status === 200 && is_array($data) && ($data['success'] ?? false) === true) {
            return ['status' => 'ok', 'data' => $data];
        }
        // 401/403/410: el servidor contestó que esa clave no tiene licencia activa para el producto.
        if (in_array($status, [401, 403, 410], true)) {
            return ['status' => 'denied', 'data' => null];
        }
        return ['status' => 'unreachable', 'data' => null]; // 429, 5xx, respuesta rara
    }

    /**
     * Interpreta la respuesta de verifyLicense(): 'valid', 'invalid' (el servidor contestó y la licencia no vale)
     * o 'unreachable' (sin respuesta: red, servidor de licencias caído). Una caída del servidor NO es una licencia
     * inválida y no debe marcar nada como caducado.
     */
    public static function classifyVerification(?array $result): string
    {
        if ($result === null) {
            return 'unreachable';
        }
        if (!array_key_exists('valid', $result)) {
            return 'unreachable'; // respuesta sin forma de verificación (p. ej. error 5xx en JSON): no se concluye nada
        }
        // Límite de peticiones del servidor de licencias: responde valid:false, pero no es un veredicto sobre la licencia.
        if (empty($result['valid']) && isset($result['error']) && stripos((string) $result['error'], 'too many') !== false) {
            return 'unreachable';
        }
        return !empty($result['valid']) ? 'valid' : 'invalid';
    }

    // ---- Local license storage ----

    /**
     * Save a verified license to local storage.
     */
    public static function saveLicense(string $key, array $data): void
    {
        $licenses = self::getStoredLicenses();
        $licenses[$key] = array_merge($data, [
            'verified_at' => date('c'),
        ]);
        self::writeStoredLicenses($licenses);
    }

    /**
     * Remove a license from local storage.
     */
    public static function removeLicense(string $key): void
    {
        $licenses = self::getStoredLicenses();
        unset($licenses[$key]);
        self::writeStoredLicenses($licenses);
    }

    /**
     * Get all locally stored premium licenses.
     */
    public static function getStoredLicenses(): array
    {
        $path = self::getStoragePath();
        if (!file_exists($path)) {
            return [];
        }
        $data = json_decode(file_get_contents($path), true);
        return is_array($data) ? $data : [];
    }

    /**
     * Find stored license by product slug.
     */
    public static function findLicenseByProduct(string $productSlug): ?array
    {
        foreach (self::getStoredLicenses() as $key => $license) {
            if (($license['product_slug'] ?? '') === $productSlug) {
                return array_merge($license, ['key' => $key]);
            }
        }
        return null;
    }

    private static function writeStoredLicenses(array $licenses): void
    {
        $path = self::getStoragePath();
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($path, json_encode($licenses, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    // ---- HTTP helper ----

    private static function request(string $method, string $endpoint, ?array $body = null): ?array
    {
        $url = self::getBaseUrl() . $endpoint;

        $headers = [
            "User-Agent: MuseDock-CMS",
            "Accept: application/json",
        ];

        $options = [
            'http' => [
                'method'          => $method,
                'timeout'         => 15,
                'ignore_errors'   => true,
            ],
            'ssl' => [
                'verify_peer'      => true,
                'verify_peer_name' => true,
            ],
        ];

        if ($body !== null && $method === 'POST') {
            $jsonBody = json_encode($body);
            $headers[] = "Content-Type: application/json";
            $headers[] = "Content-Length: " . strlen($jsonBody);
            $options['http']['content'] = $jsonBody;
        }

        $options['http']['header'] = implode("\r\n", $headers);

        $ctx = stream_context_create($options);
        $response = @file_get_contents($url, false, $ctx);

        if ($response === false) {
            return null;
        }

        $decoded = json_decode($response, true);
        return is_array($decoded) ? $decoded : null;
    }
}
