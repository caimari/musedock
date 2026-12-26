<?php

namespace Screenart\Musedock\Services;

/**
 * Cloudflare Turnstile para el alta de la newsletter (2026-12-23).
 *
 * Apagado mientras no exista storage/turnstile.json (no se versiona: lleva las claves secretas).
 * Formato (el plan gratuito admite hasta 10 dominios por widget, por eso hay varios):
 *
 *   {"widgets": [
 *     {"name": "Muse Layer", "site_key": "0x4AAA…", "secret_key": "0x4AAA…",
 *      "domains": ["muselayer.com", "nycultura.com", "aphroditefilmawards.com"]}
 *   ]}
 *
 * Solo se exige en los dominios listados (y sus subdominios). Si Cloudflare no responde, no se bloquea a nadie:
 * quedan las demás defensas (campo trampa, prueba de JavaScript, sello de tiempo, frenos por IP y por web).
 */
class Turnstile
{
    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
    public const RESPONSE_FIELD = 'cf-turnstile-response';

    private static ?array $config = null;

    private static function config(): array
    {
        if (self::$config !== null) {
            return self::$config;
        }
        self::$config = [];
        $file = dirname(__DIR__, 2) . '/storage/turnstile.json';
        if (is_file($file) && is_readable($file)) {
            $data = json_decode((string) file_get_contents($file), true);
            if (is_array($data['widgets'] ?? null)) {
                foreach ($data['widgets'] as $w) {
                    if (!empty($w['site_key']) && !empty($w['secret_key']) && is_array($w['domains'] ?? null)) {
                        self::$config[] = $w;
                    }
                }
            }
        }
        return self::$config;
    }

    private static function currentHost(): string
    {
        $host = strtolower((string) ($_SERVER['HTTP_HOST'] ?? ''));
        $host = preg_replace('/:\d+$/', '', $host);
        return preg_replace('/^www\./', '', $host);
    }

    /** Widget que cubre este dominio, o null. */
    public static function widgetForHost(?string $host = null): ?array
    {
        $host = $host ?? self::currentHost();
        if ($host === '') {
            return null;
        }
        foreach (self::config() as $w) {
            foreach ($w['domains'] as $d) {
                $d = preg_replace('/^www\./', '', strtolower(trim((string) $d)));
                if ($d !== '' && ($host === $d || str_ends_with($host, '.' . $d))) {
                    return $w;
                }
            }
        }
        return null;
    }

    /** Clave pública para la página, o '' si este dominio no usa Turnstile. */
    public static function siteKey(): string
    {
        $w = self::widgetForHost();
        return $w ? (string) $w['site_key'] : '';
    }

    /**
     * Comprueba la respuesta del formulario.
     * null = no aplica (dominio sin Turnstile) o Cloudflare no contestó; true = superado; false = no superado.
     */
    public static function verifyRequest(string $ip): ?bool
    {
        $w = self::widgetForHost();
        if (!$w) {
            return null;
        }
        $token = $_POST[self::RESPONSE_FIELD] ?? '';
        if (!is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }
        $ch = curl_init(self::VERIFY_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'secret' => (string) $w['secret_key'],
                'response' => $token,
                'remoteip' => $ip,
            ]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => 5,
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($body === false || $code !== 200) {
            error_log('Turnstile: sin respuesta de Cloudflare (HTTP ' . $code . '), no se bloquea el alta');
            return null;
        }
        $data = json_decode((string) $body, true);
        if (!is_array($data) || !array_key_exists('success', $data)) {
            return null;
        }
        return $data['success'] === true;
    }
}
