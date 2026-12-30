<?php

namespace MediaManager\Controllers;

use MediaManager\Models\Media;
use Screenart\Musedock\Logger;
use Screenart\Musedock\Services\MediaStatic;

/**
 * Controlador para servir archivos de media de forma segura
 *
 * Los archivos se almacenan fuera de /public/ en /storage/app/media/
 * y se sirven a través de este controlador con URLs permanentes.
 *
 * Ventajas:
 * - Los archivos no son accesibles directamente por URL
 * - Control total sobre quién puede acceder (aunque para contenido público se permite a todos)
 * - URLs limpias y permanentes: /media/file/{path}
 * - Headers de caché apropiados para rendimiento
 * - Protección contra path traversal
 */
class MediaServeController
{
    /** Imagen pedida por su token (para dejar su copia pública): [token, tenant, tamaño, ruta del original]. */
    private ?array $staticRequest = null;

    /** Tras servir la imagen, deja una copia pública: la próxima vez la entrega Caddy sin pasar por PHP. */
    private function publishStatic(string $file): void
    {
        if ($this->staticRequest === null) return;
        try {
            MediaStatic::publish($this->staticRequest[0], $this->staticRequest[1], $this->staticRequest[2], $file, $this->staticRequest[3]);
        } catch (\Throwable $e) {
            // Es solo una caché: nunca debe afectar a la imagen
        }
    }

    /**
     * Sirve un archivo de media por su path
     * URL: /media/file/{path} o /media/file/{path}?token={token}
     *
     * @param string $path Path relativo del archivo (ej: 2024/12/imagen.jpg)
     */
    public function serve($path = '')
    {
        // Limpiar headers de no-cache que PHP/sesión añade automáticamente
        // para que los headers de caché del media server tengan efecto
        header_remove('Pragma');
        header_remove('Expires');
        header_remove('Cache-Control');

        try {
            // Sanitizar path para prevenir path traversal
            $path = $this->sanitizePath($path);

            if (empty($path)) {
                return $this->notFound('Archivo no especificado');
            }

            // Si hay un token en la query string, validar contra gallery_images
            if (isset($_GET['token']) && !empty($_GET['token'])) {
                $token = $_GET['token'];

                // El token puede tener sufijos como -thumb o -medium
                $baseToken = $token;
                $suffix = '';
                if (strpos($token, '-thumb') !== false) {
                    $baseToken = str_replace('-thumb', '', $token);
                    $suffix = '-thumb';
                } elseif (strpos($token, '-medium') !== false) {
                    $baseToken = str_replace('-medium', '', $token);
                    $suffix = '-medium';
                }

                // Buscar la imagen en gallery_images
                $db = \Screenart\Musedock\Database::connect();
                $stmt = $db->prepare("SELECT * FROM gallery_images WHERE public_token = ?");
                $stmt->execute([$baseToken]);
                $galleryImage = $stmt->fetch(\PDO::FETCH_ASSOC);

                if (!$galleryImage) {
                    Logger::warning('MediaServe: Token de galería inválido', [
                        'token' => $baseToken,
                        'path' => $path
                    ]);
                    return $this->notFound('Token inválido');
                }

                // El path debe coincidir con alguna de las URLs de la imagen
                // Extraer el filename del path (sin el directorio gallery-X/)
                $pathParts = explode('/', $path);
                $filename = end($pathParts);

                // Verificar que el filename esté en alguna de las URLs de la imagen
                $imageUrl = $galleryImage['image_url'] ?? '';
                $thumbnailUrl = $galleryImage['thumbnail_url'] ?? '';
                $mediumUrl = $galleryImage['medium_url'] ?? '';

                $validFile = false;
                if (strpos($imageUrl, $filename) !== false && $suffix === '') {
                    $validFile = true;
                } elseif (strpos($thumbnailUrl, $filename) !== false && $suffix === '-thumb') {
                    $validFile = true;
                } elseif (strpos($mediumUrl, $filename) !== false && $suffix === '-medium') {
                    $validFile = true;
                }

                if (!$validFile) {
                    Logger::warning('MediaServe: Path no coincide con token de galería', [
                        'token' => $baseToken,
                        'path' => $path,
                        'filename' => $filename
                    ]);
                    return $this->notFound('Acceso no autorizado');
                }
            }

            // Construir ruta completa al archivo
            $mediaRoot = APP_ROOT . '/storage/app/media';
            $fullPath = $mediaRoot . '/' . $path;

            // Verificar que el archivo existe y está dentro del directorio permitido
            $realPath = realpath($fullPath);
            $realMediaRoot = realpath($mediaRoot);

            if (!$realPath || !$realMediaRoot || !\Screenart\Musedock\Helpers\PathValidator::isWithinDirectory($realPath, $realMediaRoot)) {
                Logger::warning('MediaServe: Intento de acceso a archivo fuera del directorio', [
                    'requested_path' => $path,
                    'full_path' => $fullPath,
                    'real_path' => $realPath ? $realPath : 'null',
                    'real_media_root' => $realMediaRoot ? $realMediaRoot : 'null'
                ]);
                return $this->notFound('Archivo no encontrado');
            }

            if (!file_exists($realPath) || !is_file($realPath)) {
                return $this->notFound('Archivo no encontrado');
            }

            // Obtener información del archivo
            $mimeType = $this->getMimeType($realPath);
            $fileSize = filesize($realPath);
            $lastModified = filemtime($realPath);
            $etag = md5($realPath . $lastModified);

            // Verificar caché del navegador (304 Not Modified)
            if ($this->checkBrowserCache($etag, $lastModified)) {
                http_response_code(304);
                exit;
            }

            // Headers de respuesta
            header('Content-Type: ' . $mimeType);
            header('Content-Length: ' . $fileSize);
            header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
            header('ETag: "' . $etag . '"');

            // Cache headers - archivos públicos, cachear por 1 año
            header('Cache-Control: public, max-age=31536000, immutable');
            header('Expires: ' . gmdate('D, d M Y H:i:s', time() + 31536000) . ' GMT');

            // Headers de seguridad
            header('X-Content-Type-Options: nosniff');
            // Uploads are untrusted documents even when an old file was labelled as an image.
            header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:");

            // Para imágenes, permitir inline; para otros, forzar descarga
            $isImage = strpos($mimeType, 'image/') === 0;
            $filename = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($realPath));

            if ($isImage) {
                header('Content-Disposition: inline; filename="' . $filename . '"');
            } else {
                header('Content-Disposition: attachment; filename="' . $filename . '"');
            }

            // Servir el archivo
            readfile($realPath);
            $this->publishStatic($realPath);
            exit;

        } catch (\Exception $e) {
            Logger::exception($e, 'ERROR', ['source' => 'MediaServeController']);
            return $this->notFound('Error al servir archivo');
        }
    }

    /**
     * Sirve un archivo de media por su URL SEO-friendly (MÉTODO RECOMENDADO PARA SEO)
     * URL: /media/p/{folder-slug}/{seo-filename}
     * Ejemplo: /media/p/galeria/mi-imagen-aBcD1234EfGh5678.jpg
     *
     * Este método combina:
     * - SEO: URLs descriptivas que Google puede indexar
     * - Seguridad: El token en el filename impide enumerar archivos
     * - Compatibilidad: Funciona con storage local y CDN
     *
     * @param string $path Path completo incluyendo folder y seo_filename
     */
    public function serveBySeoUrl($path = '')
    {
        try {
            // Sanitizar path
            $path = $this->sanitizePath($path);

            if (empty($path)) {
                return $this->notFound('Archivo no especificado');
            }

            // Formato esperado: {slug}-{token}/{ext} o {slug}-{token}.{ext}
            $parts = explode('/', $path);
            $media = null;
            $token = null;

            // Caso 1: Formato nuevo sin punto: slug-token/ext (ej: mi-imagen-ABC123/jpg)
            if (count($parts) >= 2) {
                $slugToken = $parts[0]; // mi-imagen-ABC123
                // Extraer token (últimos 16+ caracteres después del último guión)
                if (preg_match('/^(.+)-([a-zA-Z0-9]{16,32})$/', $slugToken, $matches)) {
                    $token = $matches[2];
                    $media = Media::findByToken($token);
                }
            }

            // Caso 2: Formato con punto: slug-token.ext (ej: mi-imagen-ABC123.jpg)
            if (!$media && count($parts) >= 1) {
                $seoFilename = end($parts);
                if (preg_match('/^(.+)-([a-zA-Z0-9]{16,32})\.(\w+)$/', $seoFilename, $matches)) {
                    $token = $matches[2];
                    $media = Media::findByToken($token);
                }
            }

            // Caso 3: Solo token sin slug (compatibilidad)
            if (!$media && count($parts) >= 1) {
                $firstPart = $parts[0];
                if (preg_match('/^[a-zA-Z0-9]{16,32}$/', $firstPart)) {
                    $media = Media::findByToken($firstPart);
                }
            }

            if (!$media) {
                Logger::warning('MediaServe: SEO path no encontrado', [
                    'path' => $path,
                    'parts' => $parts
                ]);
                return $this->notFound('Archivo no encontrado');
            }

            // Verificación opcional de carpeta (si hay más partes)
            if (count($parts) > 2) {
                // Estructura: folder/slug-token/ext
                $folderPath = implode('/', array_slice($parts, 0, -2));

                // Obtener el folder del media
                $expectedFolderSlug = '';
                if ($media->folder_id) {
                    $folder = $media->folder();
                    if ($folder && $folder->slug && $folder->slug !== 'root') {
                        $expectedFolderSlug = $folder->slug;
                    }
                }

                // Si el folder path no coincide, es un intento de acceso inválido
                // (pero permitimos acceso sin folder para compatibilidad)
                if (!empty($folderPath) && $folderPath !== $expectedFolderSlug) {
                    // Log pero permitir acceso (el token valida la autenticidad)
                    Logger::info('MediaServe: Folder path no coincide', [
                        'expected' => $expectedFolderSlug,
                        'received' => $folderPath,
                        'media_id' => $media->id
                    ]);
                }
            }

            // Soporte de variantes por query param: ?size=thumb|medium
            $size = $_GET['size'] ?? null;
            if ($media->disk === 'media' && ($size === null || is_string($size))) {
                $this->staticRequest = [(string) $media->public_token, $media->tenant_id !== null ? (int) $media->tenant_id : null, (string) $size, (string) $media->path];
            }

            // Si el archivo está en el disco 'media' (sistema seguro local)
            if ($media->disk === 'media') {
                if ($size === 'thumb') {
                    return $this->serveThumbnail($media->path);
                }
                if ($size === 'medium') {
                    return $this->serveMedium($media->path);
                }
                if ($size === 'large') {
                    return $this->serveLarge($media->path);
                }
                // Variantes responsivas por ancho (?size=w640): las genera la subida por MCP; si falta, se crea al pedirla.
                if (is_string($size) && preg_match('/^w(320|480|640|800|960|1280|1600)$/D', $size, $wm)) {
                    return $this->serveWidthVariant($media->path, (int) $wm[1]);
                }
                return $this->serve($media->path);
            }

            // Si está en CDN (r2, s3), redirigir a la URL del CDN
            if (in_array($media->disk, ['r2', 's3'])) {
                $cdnUrl = $media->getPublicUrl(false); // false = sin SEO, URL directa del CDN
                header('Location: ' . $cdnUrl, true, 301);
                header('Cache-Control: public, max-age=31536000, immutable');
                exit;
            }

            // Si está en el disco 'local' (sistema legacy en /public/)
            // Redirigir a la URL pública directa
            $publicUrl = '/assets/uploads/' . $media->path;
            header('Location: ' . $publicUrl, true, 301);
            exit;

        } catch (\Exception $e) {
            Logger::exception($e, 'ERROR', ['source' => 'MediaServeController::serveBySeoUrl']);
            return $this->notFound('Error al servir archivo');
        }
    }

    /**
     * Sirve un archivo de media por su token público (MÉTODO SEGURO RECOMENDADO)
     * URL: /media/t/{token}
     *
     * Este es el método principal y seguro para servir archivos.
     * El token es un identificador único de 16 caracteres que no puede ser enumerado.
     *
     * @param string $token Token público único del archivo
     */
    public function serveByToken($token)
    {
        try {
            // Validar formato del token (16 caracteres alfanuméricos)
            if (empty($token) || !preg_match('/^[a-zA-Z0-9]{8,32}$/', $token)) {
                return $this->notFound('Token inválido');
            }

            $media = Media::findByToken($token);

            if (!$media) {
                return $this->notFound('Archivo no encontrado');
            }

            // Soporte de variantes por query param: ?size=thumb|medium
            $size = $_GET['size'] ?? null;
            if ($media->disk === 'media' && ($size === null || is_string($size))) {
                $this->staticRequest = [(string) $media->public_token, $media->tenant_id !== null ? (int) $media->tenant_id : null, (string) $size, (string) $media->path];
            }

            // Si el archivo está en el disco 'media' (nuevo sistema seguro)
            if ($media->disk === 'media') {
                if ($size === 'thumb') {
                    return $this->serveThumbnail($media->path);
                }
                if ($size === 'medium') {
                    return $this->serveMedium($media->path);
                }
                if ($size === 'large') {
                    return $this->serveLarge($media->path);
                }
                // Variantes responsivas por ancho (?size=w640): las genera la subida por MCP; si falta, se crea al pedirla.
                if (is_string($size) && preg_match('/^w(320|480|640|800|960|1280|1600)$/D', $size, $wm)) {
                    return $this->serveWidthVariant($media->path, (int) $wm[1]);
                }
                return $this->serve($media->path);
            }

            // Si está en CDN (r2, s3), redirigir a la URL del CDN
            if (in_array($media->disk, ['r2', 's3'], true)) {
                $cdnUrl = $media->getPublicUrl(false); // false = URL directa del CDN
                header('Location: ' . $cdnUrl, true, 301);
                header('Cache-Control: public, max-age=31536000, immutable');
                exit;
            }

            // Si está en el disco 'local' (sistema legacy en /public/)
            // Redirigir a la URL pública directa
            $publicUrl = '/assets/uploads/' . $media->path;
            header('Location: ' . $publicUrl, true, 301);
            exit;

        } catch (\Exception $e) {
            Logger::exception($e, 'ERROR', ['source' => 'MediaServeController::serveByToken']);
            return $this->notFound('Error al servir archivo');
        }
    }

    /**
     * Sirve un archivo de media por su ID en la base de datos
     * URL: /media/id/{id}
     *
     * @deprecated Usar serveByToken() en su lugar. Este método expone IDs secuenciales.
     *
     * @param int $id ID del media en la base de datos
     */
    public function serveById($id)
    {
        try {
            $media = Media::find((int)$id);

            // Auditoría 2026-10-05: en un tenant solo se sirven sus medios o los globales.
            // Auditoría 2026-11-30: en el dominio principal (sin tenant) solo los globales; antes servía
            // los de cualquier tenant recorriendo el id secuencial. Nada del sitio principal enlaza a
            // /media/id/ (ni contenidos, ni ajustes, ni temas; en los logs solo hay sondeos).
            $currentTenantId = function_exists('tenant_id') ? tenant_id() : null;
            $mediaTenantId = $media ? (int) ($media->tenant_id ?? 0) : 0;
            if (!$media
                || ($currentTenantId === null && $mediaTenantId !== 0)
                || ($currentTenantId !== null && $mediaTenantId !== 0 && $mediaTenantId !== (int) $currentTenantId)) {
                return $this->notFound('Archivo no encontrado');
            }

            // Si el archivo está en el disco 'media' (nuevo sistema)
            if ($media->disk === 'media') {
                return $this->serve($media->path);
            }

            // Si está en el disco 'local' (sistema antiguo en /public/)
            // Redirigir a la URL pública directa
            $publicUrl = '/assets/uploads/' . $media->path;
            header('Location: ' . $publicUrl, true, 301);
            exit;

        } catch (\Exception $e) {
            Logger::exception($e, 'ERROR', ['source' => 'MediaServeController::serveById']);
            return $this->notFound('Error al servir archivo');
        }
    }

    /**
     * Sirve un thumbnail/miniatura del archivo
     * URL: /media/thumb/{path}
     *
     * @param string $path Path relativo del archivo
     */
    public function serveThumbnail($path = '')
    {
        return $this->serveResizedVariant($path, 'thumbnail', 'thumbs', '_thumb');
    }

    /**
     * Sirve la versión medium (800px) del archivo
     * URL: /media/medium/{path}
     *
     * @param string $path Path relativo del archivo
     */
    public function serveMedium($path = '')
    {
        return $this->serveResizedVariant($path, 'medium', 'medium', '_medium');
    }

    /**
     * Sirve la versión large (1600px, WebP) para sliders y cabeceras a todo ancho.
     * Se genera la primera vez que se pide.
     */
    public function serveLarge($path = '')
    {
        return $this->serveResizedVariant($path, 'large', 'large', '_large');
    }

    /** Lado máximo de cada variante (caja en la que encaja la imagen). */
    private const VARIANT_MAX = ['thumbs' => 420, 'medium' => 800, 'large' => 1600];

    /**
     * Genera una variante WebP que falta (imágenes importadas o subidas antes de que
     * existieran las variantes). Devuelve la ruta creada o null si no se puede.
     */
    private function generateMissingVariant(string $sourceFile, string $targetFile, int $maxSide, bool $byWidth = false): ?string
    {
        $root = APP_ROOT . '/storage/app/media';
        if (!function_exists('imagewebp') || !is_file($sourceFile)
            || !\Screenart\Musedock\Helpers\PathValidator::isWithinDirectory($sourceFile, $root)) {
            return null;
        }
        $info = @getimagesize($sourceFile);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)
            || ($info[2] === IMAGETYPE_GIF && MediaStatic::isAnimatedGif($sourceFile))) {
            return null; // GIF animados, SVG y otros: se sirven tal cual
        }
        [$w, $h] = $info;
        if ($w <= 0 || $h <= 0 || $w * $h > 40000000) {
            return null; // demasiado grande para procesar en una petición
        }

        $dir = dirname($targetFile);
        if (is_dir($dir) && !\Screenart\Musedock\Helpers\PathValidator::isWithinDirectory($dir, $root)) return null;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return null;
        }
        // Una sola generación a la vez por variante
        $lock = @fopen($targetFile . '.lock', 'x');
        if (!$lock) {
            return null;
        }
        try {
            $src = match ($info[2]) {
                IMAGETYPE_JPEG => @imagecreatefromjpeg($sourceFile),
                IMAGETYPE_PNG => @imagecreatefrompng($sourceFile),
                IMAGETYPE_WEBP => @imagecreatefromwebp($sourceFile),
                IMAGETYPE_GIF => @imagecreatefromgif($sourceFile),
            };
            if (!$src) {
                return null;
            }
            $ratio = $byWidth ? min($maxSide / $w, 1) : min($maxSide / $w, $maxSide / $h, 1);
            $nw = max(1, (int) round($w * $ratio));
            $nh = max(1, (int) round($h * $ratio));
            $dst = imagecreatetruecolor($nw, $nh);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
            imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
            $tmp = $targetFile . '.' . bin2hex(random_bytes(4)) . '.tmp';
            $ok = @imagewebp($dst, $tmp, 80) && @rename($tmp, $targetFile);
            @unlink($tmp);
            imagedestroy($src);
            imagedestroy($dst);

            return $ok ? $targetFile : null;
        } finally {
            fclose($lock);
            @unlink($targetFile . '.lock');
        }
    }

    /**
     * Sirve una variante redimensionada (thumb, medium o large).
     * Si la variante no existe, la genera en WebP; si no se puede, sirve el original.
     */
    private function serveResizedVariant(string $path, string $metaKey, string $subDir, string $suffix)
    {
        $path = $this->sanitizePath($path);
        if (empty($path)) {
            return $this->notFound();
        }

        // Intentar construir el path de la variante directamente
        $dir = dirname($path);
        $filename = pathinfo($path, PATHINFO_FILENAME);
        $storageRoot = defined('APP_ROOT') ? APP_ROOT . '/storage/app/media' : '';

        // Probar WebP primero, luego JPG
        foreach (['webp', 'jpg'] as $ext) {
            $variantPath = $dir . '/' . $subDir . '/' . $filename . $suffix . '.' . $ext;
            $fullVariantPath = $storageRoot . '/' . $variantPath;
            if ($storageRoot && file_exists($fullVariantPath)) {
                return $this->serveLocalFile($fullVariantPath);
            }
        }

        // Generarla ahora (queda guardada para las siguientes visitas)
        if ($storageRoot && isset(self::VARIANT_MAX[$subDir])) {
            $target = $storageRoot . '/' . $dir . '/' . $subDir . '/' . $filename . $suffix . '.webp';
            $generated = $this->generateMissingVariant($storageRoot . '/' . $path, $target, self::VARIANT_MAX[$subDir]);
            if ($generated !== null) {
                return $this->serveLocalFile($generated);
            }
        }

        // Fallback: servir el original
        return $this->serve($path);
    }

    /**
     * Sirve la variante responsiva de un ancho dado (WebP). Si no existe, la genera una vez; si no se puede
     * (formato no admitido o imagen no más ancha), sirve el original.
     */
    private function serveWidthVariant(string $path, int $width)
    {
        $path = $this->sanitizePath($path);
        if (empty($path)) {
            return $this->notFound();
        }
        $dir = dirname($path);
        $filename = pathinfo($path, PATHINFO_FILENAME);
        $storageRoot = defined('APP_ROOT') ? APP_ROOT . '/storage/app/media' : '';
        if ($storageRoot) {
            $target = $storageRoot . '/' . $dir . '/w' . $width . '/' . $filename . '_w' . $width . '.webp';
            if (is_file($target)) {
                return $this->serveLocalFile($target);
            }
            $generated = $this->generateMissingVariant($storageRoot . '/' . $path, $target, $width, true);
            if ($generated !== null) {
                return $this->serveLocalFile($generated);
            }
        }
        return $this->serve($path);
    }

    /**
     * Sirve un archivo local directamente con cache headers
     */
    private function serveLocalFile(string $filePath): void
    {
        if (!is_file($filePath) || !\Screenart\Musedock\Helpers\PathValidator::isWithinDirectory($filePath, APP_ROOT . '/storage/app/media')) {
            $this->notFound();
            return;
        }
        // Limpiar headers de no-cache de PHP/sesión
        header_remove('Pragma');
        header_remove('Expires');
        header_remove('Cache-Control');

        $mimeType = $this->getMimeType($filePath);
        $fileSize = filesize($filePath);
        $lastModified = filemtime($filePath);

        // Cache headers (1 año)
        header('Content-Type: ' . $mimeType);
        header('Content-Length: ' . $fileSize);
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $lastModified) . ' GMT');
        header('ETag: "' . md5($filePath . $lastModified) . '"');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src data:");

        // 304 Not Modified
        if (isset($_SERVER['HTTP_IF_MODIFIED_SINCE'])) {
            $ifModified = strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']);
            if ($ifModified >= $lastModified) {
                http_response_code(304);
                exit;
            }
        }

        readfile($filePath);
        $this->publishStatic($filePath);
        exit;
    }

    /**
     * Sanitiza el path para prevenir path traversal attacks
     */
    private function sanitizePath(string $path): string
    {
        // Decodificar URL
        $path = rawurldecode($path);
        if (preg_match('/[\x00-\x1f\x7f]/', $path) || preg_match('#(^|[/\\\\])\.\.?([/\\\\]|$)#', $path)) {
            return '';
        }

        // Normalizar separadores
        $path = str_replace('\\', '/', $path);

        // Remover slashes múltiples
        $path = preg_replace('#/+#', '/', $path);

        // Remover slash inicial
        $path = ltrim($path, '/');

        return $path;
    }

    /**
     * Obtiene el MIME type del archivo
     */
    private function getMimeType(string $path): string
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $mimeTypes = [
            // Imágenes
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'ico' => 'image/x-icon',
            'bmp' => 'image/bmp',

            // Documentos
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'ppt' => 'application/vnd.ms-powerpoint',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',

            // Video
            'mp4' => 'video/mp4',
            'webm' => 'video/webm',
            'ogg' => 'video/ogg',
            'avi' => 'video/x-msvideo',
            'mov' => 'video/quicktime',

            // Audio
            'mp3' => 'audio/mpeg',
            'wav' => 'audio/wav',
            'flac' => 'audio/flac',

            // Otros
            'zip' => 'application/zip',
            'rar' => 'application/x-rar-compressed',
            'txt' => 'text/plain',
            'css' => 'text/css',
            'js' => 'application/javascript',
            'json' => 'application/json',
            'xml' => 'application/xml',
        ];

        if (isset($mimeTypes[$extension])) {
            return $mimeTypes[$extension];
        }

        // Fallback: usar finfo si está disponible
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $path);
            finfo_close($finfo);
            return $mime ?: 'application/octet-stream';
        }

        return 'application/octet-stream';
    }

    /**
     * Verifica si el navegador tiene el archivo en caché
     */
    private function checkBrowserCache(string $etag, int $lastModified): bool
    {
        // Verificar If-None-Match (ETag)
        if (isset($_SERVER['HTTP_IF_NONE_MATCH'])) {
            $clientEtag = trim($_SERVER['HTTP_IF_NONE_MATCH'], '"');
            if ($clientEtag === $etag) {
                return true;
            }
        }

        // Verificar If-Modified-Since
        if (isset($_SERVER['HTTP_IF_MODIFIED_SINCE'])) {
            $clientTime = strtotime($_SERVER['HTTP_IF_MODIFIED_SINCE']);
            if ($clientTime >= $lastModified) {
                return true;
            }
        }

        return false;
    }

    /**
     * Responde con 404 Not Found
     */
    private function notFound(string $message = 'Not Found')
    {
        http_response_code(404);
        header('Content-Type: text/plain');
        echo $message;
        exit;
    }
}
