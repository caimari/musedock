<?php

namespace CustomForms\Models;

/**
 * FormAttachment
 *
 * Adjuntos de los formularios públicos (auditoría 2026-11-30).
 *
 * Antes se guardaban en public/uploads/forms/{form}/{48hex}.{ext} y se descargaban sin
 * autenticación. Ahora van a almacenamiento privado (fuera de public/):
 *   - formulario de un tenant: storage/tenants/{tenant_id}/forms/{form_id}/
 *   - formulario global:       storage/app/private/forms/{form_id}/
 * y en el envío se guarda solo la referencia «cf-file:{48hex}.{ext}». Se descargan por una
 * ruta del panel que exige sesión, permiso de ver envíos y que el envío sea del sitio actual.
 *
 * Las referencias antiguas (URL …/uploads/forms/{form}/{fichero}) se siguen leyendo.
 */
class FormAttachment
{
    public const PREFIX = 'cf-file:';

    /** Máximo de envíos con adjuntos por IP y formulario en una hora */
    public const MAX_UPLOADS_PER_IP_HOUR = 5;

    private const NAME_RE = '/^[a-f0-9]{48}\.[a-z0-9]{1,5}$/D';

    /** Directorio privado de los adjuntos de un formulario */
    public static function directory(Form $form): string
    {
        $tenantId = (int) ($form->tenant_id ?? 0);
        $formId = (int) $form->id;
        if ($tenantId > 0) {
            return APP_ROOT . '/storage/tenants/' . $tenantId . '/forms/' . $formId;
        }

        return APP_ROOT . '/storage/app/private/forms/' . $formId;
    }

    /**
     * Mueve un fichero subido al almacenamiento privado del formulario.
     * Devuelve la referencia a guardar en el envío, o null si falla.
     */
    public static function store(string $tmpName, string $ext, Form $form): ?string
    {
        $ext = strtolower($ext);
        if (!preg_match('/^[a-z0-9]{1,5}$/D', $ext)) {
            return null;
        }
        $dir = self::directory($form);
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            error_log('custom-forms: no se pudo crear el directorio privado de adjuntos del formulario ' . (int) $form->id);
            return null;
        }
        $name = bin2hex(random_bytes(24)) . '.' . $ext;
        if (!move_uploaded_file($tmpName, $dir . '/' . $name)) {
            return null;
        }
        @chmod($dir . '/' . $name, 0640);

        return self::PREFIX . $name;
    }

    /** ¿El valor guardado en el envío es un adjunto (nuevo o antiguo)? */
    public static function isReference($value): bool
    {
        if (!is_string($value) || $value === '') {
            return false;
        }

        return str_starts_with($value, self::PREFIX) || str_contains($value, '/uploads/forms/');
    }

    /**
     * Ruta absoluta del adjunto en disco, comprobando que queda dentro del directorio que le toca.
     * Devuelve null si la referencia no es válida o el fichero no existe.
     */
    public static function resolvePath(Form $form, $value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        if (str_starts_with($value, self::PREFIX)) {
            $name = substr($value, strlen(self::PREFIX));
            $baseDir = self::directory($form);
        } else {
            // Compatibilidad: URL antigua …/uploads/forms/{form_id}/{fichero} en public/
            $path = (string) (parse_url($value, PHP_URL_PATH) ?? '');
            if (!preg_match('#/uploads/forms/(\d+)/([^/]+)$#D', $path, $m) || (int) $m[1] !== (int) $form->id) {
                return null;
            }
            $name = $m[2];
            $baseDir = APP_ROOT . '/public/uploads/forms/' . (int) $form->id;
        }

        if (!preg_match(self::NAME_RE, $name)) {
            return null;
        }

        $base = realpath($baseDir);
        $real = realpath($baseDir . '/' . $name);
        if ($base === false || $real === false || !is_file($real)
            || !str_starts_with($real, rtrim($base, '/') . '/')) {
            return null;
        }

        return $real;
    }

    /** Extensión del adjunto según su referencia ('' si no se sabe) */
    public static function extension($value): string
    {
        $path = is_string($value) ? (string) (parse_url($value, PHP_URL_PATH) ?? $value) : '';
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        return preg_match('/^[a-z0-9]{1,5}$/D', $ext) ? $ext : '';
    }

    /**
     * Ruta del panel para descargar el adjunto de un campo de un envío.
     * En el dominio principal, la del superadmin; en un tenant, la de su panel.
     */
    public static function downloadPath(int $submissionId, string $fieldName, ?bool $superadmin = null): string
    {
        if ($superadmin === null) {
            $superadmin = !(function_exists('tenant_id') && tenant_id() !== null);
        }
        $name = $superadmin ? 'custom-forms.submissions.file' : 'tenant.custom-forms.submissions.file';
        $path = function_exists('route') ? route($name, ['id' => $submissionId, 'field' => rawurlencode($fieldName)]) : '#';
        if ($path === '#ruta-no-encontrada' || $path === '#') {
            $path = ($superadmin ? '/musedock' : '/' . trim((string) (function_exists('admin_path') ? admin_path() : 'admin'), '/'))
                . '/custom-forms/submissions/' . $submissionId . '/file/' . rawurlencode($fieldName);
        }

        return $path;
    }

    /** URL absoluta (dominio de la petición actual) para el aviso por email o el CSV */
    public static function downloadUrl(int $submissionId, string $fieldName, ?bool $superadmin = null): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        if (!preg_match('/^[a-z0-9.-]{1,190}(:\d{1,5})?$/D', $host)) {
            return self::downloadPath($submissionId, $fieldName, $superadmin);
        }

        return 'https://' . $host . self::downloadPath($submissionId, $fieldName, $superadmin);
    }

    /**
     * ¿Se pueden guardar adjuntos de esta IP en este formulario? Límite duro sencillo:
     * MAX_UPLOADS_PER_IP_HOUR envíos con adjunto en la última hora.
     */
    public static function underIpLimit(int $formId, string $ip): bool
    {
        if ($ip === '') {
            return true;
        }
        try {
            $pdo = \Screenart\Musedock\Database::connect();
            $st = $pdo->prepare("SELECT COUNT(*) FROM custom_form_submissions
                WHERE form_id = ? AND ip_address = ? AND created_at > ?
                  AND (data LIKE ? OR data LIKE ?)");
            $st->execute([
                $formId,
                $ip,
                date('Y-m-d H:i:s', time() - 3600),
                '%' . self::PREFIX . '%',
                '%/uploads/forms/%',
            ]);

            return (int) $st->fetchColumn() < self::MAX_UPLOADS_PER_IP_HOUR;
        } catch (\Throwable $e) {
            error_log('custom-forms: límite de adjuntos por IP: ' . $e->getMessage());
            return true;
        }
    }

    /** Envía el adjunto como descarga (nunca en línea) y termina */
    public static function send(string $realPath, string $downloadName): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $downloadName = preg_replace('/[^A-Za-z0-9._-]+/', '_', $downloadName) ?: 'adjunto';
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . (string) filesize($realPath));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Pragma: no-cache');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($realPath);
        exit;
    }
}
