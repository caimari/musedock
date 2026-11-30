<?php

namespace Screenart\Musedock\Helpers;

/**
 * 🔒 SECURITY: Helper para validación segura de archivos subidos
 * Previene: File upload attacks, RCE, MIME spoofing
 */
class FileUploadValidator
{
    /** Validate public form attachments by their actual content, never their supplied MIME. */
    public static function matchesDocumentType(string $path, string $extension): bool
    {
        $types = [
            'pdf'=>['application/pdf'], 'doc'=>['application/msword','application/x-ole-storage'],
            'xls'=>['application/vnd.ms-excel','application/x-ole-storage'],
            'ppt'=>['application/vnd.ms-powerpoint','application/x-ole-storage'],
            'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
            'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
            'pptx'=>['application/vnd.openxmlformats-officedocument.presentationml.presentation'],
            'odt'=>['application/vnd.oasis.opendocument.text'], 'ods'=>['application/vnd.oasis.opendocument.spreadsheet'],
            'odp'=>['application/vnd.oasis.opendocument.presentation'], 'rtf'=>['text/rtf','application/rtf'],
            'txt'=>['text/plain'], 'csv'=>['text/plain','text/csv'],
            'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'], 'png'=>['image/png'], 'gif'=>['image/gif'],
            'webp'=>['image/webp'], 'heic'=>['image/heic','image/heif'], 'avif'=>['image/avif'],
            'mp3'=>['audio/mpeg'], 'wav'=>['audio/wav','audio/x-wav'], 'ogg'=>['audio/ogg','video/ogg','application/ogg'],
            'm4a'=>['audio/mp4','video/mp4'], 'mp4'=>['video/mp4'], 'mov'=>['video/quicktime'], 'webm'=>['video/webm','audio/webm'],
            'zip'=>['application/zip','application/x-zip-compressed'],
        ];
        if (!is_file($path) || !isset($types[$extension])) return false;
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($path);
        return in_array($mime, $types[$extension], true);
    }

    /** Parse SVG as XML: character references must be checked after XML decoding. */
    public static function isSafeSvg(string $content): bool
    {
        if (strlen($content) > 2 * 1024 * 1024 || preg_match('/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet/i', $content) || !class_exists('DOMDocument')) return false;
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            if (!$dom->loadXML($content, LIBXML_NONET) || !$dom->documentElement
                || $dom->documentElement->localName !== 'svg'
                || $dom->documentElement->namespaceURI !== 'http://www.w3.org/2000/svg') return false;
            $allowed = ['svg','g','defs','symbol','title','desc','path','rect','circle','ellipse','line','polyline','polygon',
                'text','tspan','textPath','linearGradient','radialGradient','stop','clipPath','mask','pattern','marker','use',
                'filter','feGaussianBlur','feOffset','feBlend','feColorMatrix','feComposite','feFlood','feMerge','feMergeNode','feComponentTransfer','feFuncR','feFuncG','feFuncB','feFuncA'];
            foreach ($dom->getElementsByTagName('*') as $node) {
                if ($node->namespaceURI !== 'http://www.w3.org/2000/svg' || !in_array($node->localName, $allowed, true)) return false;
                foreach ($node->attributes as $attr) {
                    if (str_starts_with(strtolower($attr->localName), 'on')) return false;
                    if (strtolower($attr->localName) === 'href' && !preg_match('/^#[A-Za-z_][A-Za-z0-9_.:-]*$/D', $attr->value)) return false;
                    if (preg_match('/javascript|vbscript|expression|@import|\\\\/i', $attr->value)) return false;
                    $value = preg_replace('/url\(\s*[\x22\x27]?#[A-Za-z_][A-Za-z0-9_.:-]*[\x22\x27]?\s*\)/i', '', $attr->value);
                    if (preg_match('/url\s*\(/i', $value)) return false;
                }
            }
            foreach ((new \DOMXPath($dom))->query('//processing-instruction()') as $ignored) return false;
            return true;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }
    /**
     * Validar imagen subida
     *
     * @param array $file El archivo de $_FILES
     * @param int $maxSize Tamaño máximo en bytes (default: 10MB)
     * @return array ['valid' => bool, 'error' => string|null, 'extension' => string|null]
     */
    public static function validateImage(array $file, int $maxSize = 10485760): array
    {
        // Validar errores de upload
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['valid' => false, 'error' => 'Error al subir el archivo. Código: ' . $file['error']];
        }

        // Validar tamaño
        if ($file['size'] > $maxSize) {
            $maxMB = round($maxSize / 1024 / 1024, 1);
            return ['valid' => false, 'error' => "La imagen no puede superar {$maxMB}MB."];
        }

        // Validar extensión
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'];

        if (!in_array($extension, $allowedExtensions, true)) {
            return ['valid' => false, 'error' => 'Formato de imagen no permitido. Solo JPG, PNG, GIF, WEBP, SVG.'];
        }

        // Validar MIME type real (previene MIME spoofing)
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $allowedMimes = [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
            'image/svg+xml'
        ];

        if (!in_array($mimeType, $allowedMimes, true)) {
            return ['valid' => false, 'error' => 'Tipo de archivo no permitido.'];
        }

        // Auditoría 2026-10-05: la extensión debe corresponder al tipo real del contenido
        $mimeExtensions = [
            'image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'image/gif' => ['gif'],
            'image/webp' => ['webp'], 'image/svg+xml' => ['svg'],
        ];
        if (!in_array($extension, $mimeExtensions[$mimeType] ?? [], true)) {
            $extension = $mimeExtensions[$mimeType][0]; // se corrige en vez de rechazar (p. ej. un PNG llamado .jpg)
        }

        // Si es SVG, validación adicional (no puede contener scripts ni contenido activo)
        if ($extension === 'svg') {
            $content = file_get_contents($file['tmp_name']);
            if (!self::isSafeSvg($content)) {
                return ['valid' => false, 'error' => 'El archivo SVG contiene código no permitido.'];
            }
        } else {
            $info = @getimagesize($file['tmp_name']);
            if (!$info || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40000000) {
                return ['valid' => false, 'error' => 'La imagen no es válida o sus dimensiones son demasiado grandes.'];
            }
        }

        return ['valid' => true, 'error' => null, 'extension' => $extension];
    }

    /**
     * Validar archivo ZIP
     *
     * @param array $file El archivo de $_FILES
     * @param int $maxSize Tamaño máximo en bytes (default: 20MB)
     * @param bool $validateContent Validar contenido del ZIP (default: true)
     * @return array ['valid' => bool, 'error' => string|null]
     */
    public static function validateZip(array $file, int $maxSize = 20971520, bool $validateContent = true): array
    {
        // Validar errores de upload
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['valid' => false, 'error' => 'Error al subir el archivo. Código: ' . $file['error']];
        }

        // Validar tamaño
        if ($file['size'] > $maxSize) {
            $maxMB = round($maxSize / 1024 / 1024, 1);
            return ['valid' => false, 'error' => "El archivo no puede superar {$maxMB}MB."];
        }

        // Validar extensión
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($extension !== 'zip') {
            return ['valid' => false, 'error' => 'Solo se permiten archivos ZIP.'];
        }

        // Validar MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        $allowedMimes = ['application/zip', 'application/x-zip-compressed'];
        if (!in_array($mimeType, $allowedMimes, true)) {
            return ['valid' => false, 'error' => 'Tipo de archivo no permitido. Debe ser ZIP.'];
        }

        // 🔒 SECURITY: Validar contenido del ZIP para plugins
        if ($validateContent) {
            $contentValidation = self::validateZipContent($file['tmp_name']);
            if (!$contentValidation['valid']) {
                return $contentValidation;
            }
        }

        return ['valid' => true, 'error' => null];
    }

    /**
     * 🔒 SECURITY: Validar contenido interno de un archivo ZIP
     * Previene: Path traversal, archivos maliciosos, RCE
     *
     * @param string $zipPath Ruta al archivo ZIP
     * @return array ['valid' => bool, 'error' => string|null]
     */
    public static function validateZipContent(string $zipPath): array
    {
        $zip = new \ZipArchive();

        if ($zip->open($zipPath) !== TRUE) {
            return ['valid' => false, 'error' => 'No se pudo abrir el archivo ZIP.'];
        }

        // Extensiones permitidas dentro del ZIP (plugins PHP)
        $allowedExtensions = ['php', 'js', 'css', 'json', 'md', 'txt', 'html', 'sql', 'jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'];

        // Extensiones peligrosas que NUNCA deben estar en un ZIP
        $dangerousExtensions = ['exe', 'sh', 'bat', 'cmd', 'com', 'pif', 'scr', 'vbs', 'jar'];

        $dangerousFiles = [];
        $uncompressedBytes = 0;
        if ($zip->numFiles > 10000) {
            $zip->close();
            return ['valid' => false, 'error' => 'El ZIP contiene demasiados archivos.'];
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            $entry = $zip->statIndex($i);
            $uncompressedBytes += (int)($entry['size'] ?? 0);
            $opsys = $attributes = 0;
            $zip->getExternalAttributesIndex($i, $opsys, $attributes);
            if (!$entry || $uncompressedBytes > 256 * 1024 * 1024 || (int)$entry['size'] > 64 * 1024 * 1024
                || (($attributes >> 16) & 0170000) === 0120000) {
                $zip->close();
                return ['valid' => false, 'error' => 'El ZIP supera los límites de extracción o contiene enlaces simbólicos.'];
            }

            // 🔒 SECURITY: Detectar path traversal en nombres de archivo
            if (strpos($filename, '..') !== false || preg_match('/[\x00-\x1f\x7f]/', $filename) || str_contains($filename, '\\')) {
                $zip->close();
                return ['valid' => false, 'error' => 'El ZIP contiene rutas peligrosas (path traversal detectado).'];
            }

            // 🔒 SECURITY: Detectar rutas absolutas
            if (strpos($filename, '/') === 0 || preg_match('/^[A-Za-z]:/', $filename)) {
                $zip->close();
                return ['valid' => false, 'error' => 'El ZIP contiene rutas absolutas no permitidas.'];
            }

            // Solo validar archivos (no directorios)
            if (substr($filename, -1) === '/') {
                continue;
            }

            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            // 🔒 SECURITY: Detectar extensiones peligrosas
            if (in_array($ext, $dangerousExtensions, true)) {
                $zip->close();
                return ['valid' => false, 'error' => "El ZIP contiene archivos peligrosos (.{$ext}) que no están permitidos."];
            }

            // Advertir sobre extensiones no permitidas (pero permitir archivos sin extensión)
            if ($ext !== '' && !in_array($ext, $allowedExtensions, true)) {
                $dangerousFiles[] = $filename;
            }
        }

        $zip->close();

        if (!empty($dangerousFiles)) {
            return [
                'valid' => false,
                'error' => 'El ZIP contiene archivos con extensiones no permitidas: ' . implode(', ', array_slice($dangerousFiles, 0, 5))
            ];
        }

        return ['valid' => true, 'error' => null];
    }

    /**
     * Generar nombre de archivo seguro
     *
     * @param string $extension Extensión del archivo
     * @param string $prefix Prefijo opcional
     * @return string Nombre de archivo seguro
     */
    public static function generateSecureFilename(string $extension, string $prefix = ''): string
    {
        $randomName = bin2hex(random_bytes(16));
        return $prefix ? "{$prefix}_{$randomName}.{$extension}" : "{$randomName}.{$extension}";
    }

    /**
     * Validar archivo PDF
     *
     * @param array $file El archivo de $_FILES
     * @param int $maxSize Tamaño máximo en bytes (default: 5MB)
     * @return array ['valid' => bool, 'error' => string|null]
     */
    public static function validatePDF(array $file, int $maxSize = 5242880): array
    {
        // Validar errores de upload
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['valid' => false, 'error' => 'Error al subir el archivo. Código: ' . $file['error']];
        }

        // Validar tamaño
        if ($file['size'] > $maxSize) {
            $maxMB = round($maxSize / 1024 / 1024, 1);
            return ['valid' => false, 'error' => "El archivo no puede superar {$maxMB}MB."];
        }

        // Validar extensión
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if ($extension !== 'pdf') {
            return ['valid' => false, 'error' => 'Solo se permiten archivos PDF.'];
        }

        // Validar MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);

        if ($mimeType !== 'application/pdf') {
            return ['valid' => false, 'error' => 'Tipo de archivo no permitido. Debe ser PDF.'];
        }

        return ['valid' => true, 'error' => null];
    }
}
