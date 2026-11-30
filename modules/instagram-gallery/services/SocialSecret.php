<?php

namespace Modules\InstagramGallery\Services;

/**
 * Cifrado (AES-256-GCM) de los permisos y claves de Meta guardados en instagram_connections.
 * La clave sale de APP_ENCRYPTION_KEY (o APP_KEY) con un contexto propio, como las cuentas DNS o el SMTP.
 * Lo guardado antes en claro se sigue leyendo y se cifra la próxima vez que se guarde.
 */
final class SocialSecret
{
    private const PREFIX = 'soc1:';

    public static function encrypt(?string $plain): ?string
    {
        if ($plain === null || $plain === '' || str_starts_with($plain, self::PREFIX)) {
            return $plain;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('No se pudo cifrar el permiso de la cuenta.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    /** Si no se puede descifrar devuelve '' (la cuenta pide volver a conectarse). */
    public static function decrypt(?string $stored): ?string
    {
        if ($stored === null || !str_starts_with($stored, self::PREFIX)) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        return $plain === false ? '' : $plain;
    }

    public static function isEncrypted(?string $value): bool
    {
        return $value !== null && str_starts_with($value, self::PREFIX);
    }

    private static function key(): string
    {
        $key = self::env('APP_ENCRYPTION_KEY');
        if ($key !== '') {
            $material = str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7)) : hash('sha256', $key, true);
        } else {
            $appKey = self::env('APP_KEY');
            if ($appKey === '') {
                throw new \RuntimeException('Falta APP_ENCRYPTION_KEY o APP_KEY para cifrar las cuentas de redes.');
            }
            $material = hash('sha256', $appKey, true);
        }

        return hash('sha256', 'social-publisher-gcm|' . $material, true);
    }

    private static function env(string $name): string
    {
        $v = getenv($name);
        if (($v === false || $v === '') && class_exists(\Screenart\Musedock\Env::class)) {
            $v = \Screenart\Musedock\Env::get($name);
        }

        return (string) ($v ?: '');
    }
}
