<?php

namespace Screenart\Musedock\Security;

/**
 * Cifrado de secretos guardados en ajustes o tablas (claves de Stripe, claves de IA del tenant…).
 * Mismo esquema que Mail\SmtpSecret (AES-256-GCM, clave derivada de APP_ENCRYPTION_KEY o APP_KEY),
 * pero con un contexto por uso para que una clave cifrada no valga en otro sitio.
 *
 * Formato guardado: «sec1:» + base64(iv[12] + tag[16] + cifrado).
 * Lo guardado antes en claro se sigue leyendo tal cual y se cifra la próxima vez que se guarde.
 * (Auditoría 2026-11-30.)
 */
final class SettingSecret
{
    private const PREFIX = 'sec1:';

    public static function isEncrypted(?string $value): bool
    {
        return is_string($value) && str_starts_with($value, self::PREFIX);
    }

    public static function encrypt(string $plain, string $context): string
    {
        if ($plain === '' || self::isEncrypted($plain)) {
            return $plain;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', self::key($context), OPENSSL_RAW_DATA, $iv, $tag);
        if ($cipher === false) {
            throw new \RuntimeException('No se pudo cifrar el secreto.');
        }

        return self::PREFIX . base64_encode($iv . $tag . $cipher);
    }

    /** Devuelve el secreto en claro. Un valor guardado sin cifrar se devuelve tal cual; si no se puede descifrar, ''. */
    public static function decrypt(?string $stored, string $context): string
    {
        $stored = (string) $stored;
        if (!self::isEncrypted($stored)) {
            return $stored;
        }
        $raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }
        try {
            $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key($context), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        } catch (\Throwable $e) {
            return '';
        }

        return $plain === false ? '' : $plain;
    }

    /** Máscara para mostrar en el panel sin revelar el secreto: «····abcd» (o '' si no hay) */
    public static function mask(?string $stored, string $context): string
    {
        $plain = self::decrypt($stored, $context);
        if ($plain === '') {
            return '';
        }

        return '····' . (strlen($plain) > 8 ? substr($plain, -4) : '');
    }

    private static function key(string $context): string
    {
        $key = self::env('APP_ENCRYPTION_KEY');
        if ($key !== '') {
            $material = str_starts_with($key, 'base64:') ? (string) base64_decode(substr($key, 7)) : hash('sha256', $key, true);
        } else {
            $appKey = self::env('APP_KEY');
            if ($appKey === '') {
                throw new \RuntimeException('Falta APP_ENCRYPTION_KEY o APP_KEY para cifrar secretos.');
            }
            $material = hash('sha256', $appKey, true);
        }

        return hash('sha256', 'setting-secret-gcm|' . $context . '|' . $material, true);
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
