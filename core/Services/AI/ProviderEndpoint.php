<?php
namespace Screenart\Musedock\Services\AI;

use InvalidArgumentException;
use Screenart\Musedock\Security\UrlGuard;

/** Validation shared by provider forms and the OpenAI-compatible transport. */
final class ProviderEndpoint
{
    private static function message(string $es, string $en): string
    {
        return function_exists('detectLanguage') && detectLanguage() === 'en' ? $en : $es;
    }

    public static function validate(string $endpoint, bool $allowPrivate = false): string
    {
        $endpoint = trim($endpoint);
        $parts = parse_url($endpoint);
        if (!$parts || !filter_var($endpoint, FILTER_VALIDATE_URL)
            || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || isset($parts['query']) || isset($parts['fragment']) || preg_match('/[\\\\\s\x00-\x1f\x7f]/', $endpoint)) {
            throw new InvalidArgumentException(self::message(
                'El endpoint debe ser una URL http o https válida, sin credenciales, parámetros ni fragmentos.',
                'The endpoint must be a valid http or https URL without credentials, query parameters or fragments.'
            ));
        }
        if (!$allowPrivate) self::publicIp($endpoint);
        return rtrim($endpoint, '/');
    }

    public static function publicIp(string $endpoint): string
    {
        $ip = UrlGuard::resolvePublicIp($endpoint);
        if ($ip === null) throw new InvalidArgumentException(self::message(
            'El endpoint debe resolver a direcciones IP públicas. No se permiten direcciones locales, privadas ni reservadas para un tenant.',
            'The endpoint must resolve to public IP addresses. Local, private and reserved addresses are not allowed for a tenant.'
        ));
        return $ip;
    }

    public static function chatCompletions(string $endpoint): string
    {
        if (trim($endpoint) === '') throw new InvalidArgumentException(self::message(
            'Compatible con OpenAI requiere un endpoint.', 'OpenAI-compatible providers require an endpoint.'
        ));
        $base = self::validate($endpoint, true);
        $base = preg_replace('#/chat/completions$#i', '', $base);
        $base = preg_replace('#/v1$#i', '', $base);
        return $base . '/v1/chat/completions';
    }

    public static function requireModel(string $model): string
    {
        $model = trim($model);
        if ($model === '') throw new InvalidArgumentException(self::message(
            'Compatible con OpenAI requiere el identificador del modelo.',
            'OpenAI-compatible providers require a model identifier.'
        ));
        return $model;
    }
}
