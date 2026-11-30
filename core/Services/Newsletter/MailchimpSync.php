<?php

namespace Screenart\Musedock\Services\Newsletter;

use Screenart\Musedock\Database;
use Screenart\Musedock\Mail\SmtpSecret;

/**
 * Copia en Mailchimp las altas y bajas del boletín propio de un tenant.
 *
 * Solo actúa si el tenant tiene en tenant_settings:
 *   newsletter_mailchimp_api_key  clave de la API de Mailchimp (cifrada con SmtpSecret, AES-256-GCM)
 *   newsletter_mailchimp_list_id  ID de la audiencia (el «id=» del formulario embebido)
 * El alta llega aquí ya confirmada (doble opt-in del CMS), por eso entra en Mailchimp como «subscribed».
 * Un fallo de Mailchimp nunca corta la confirmación ni la baja: solo queda en el registro de errores.
 */
class MailchimpSync
{
    public static function subscribe(?int $tenantId, string $email, ?string $name = null): bool
    {
        $body = ['email_address' => $email, 'status_if_new' => 'subscribed', 'status' => 'subscribed'];
        if ($name !== null && trim($name) !== '') {
            $body['merge_fields'] = ['FNAME' => mb_substr(trim($name), 0, 100)];
        }

        return self::call($tenantId, $email, 'PUT', $body);
    }

    public static function unsubscribe(?int $tenantId, string $email): bool
    {
        return self::call($tenantId, $email, 'PATCH', ['status' => 'unsubscribed']);
    }

    /** Clave y audiencia del tenant, o null si no está configurado. */
    public static function config(?int $tenantId): ?array
    {
        if (!$tenantId) {
            return null;
        }
        $st = Database::connect()->prepare("SELECT key, value FROM tenant_settings WHERE tenant_id = ? AND key IN ('newsletter_mailchimp_api_key', 'newsletter_mailchimp_list_id')");
        $st->execute([$tenantId]);
        $s = $st->fetchAll(\PDO::FETCH_KEY_PAIR);
        $key = trim(SmtpSecret::decrypt((string) ($s['newsletter_mailchimp_api_key'] ?? '')));
        $list = trim((string) ($s['newsletter_mailchimp_list_id'] ?? ''));
        // La clave acaba en el centro de datos: «…-us18»
        if ($key === '' || $list === '' || !preg_match('/-([a-z]+\d+)$/', $key, $m) || !preg_match('/^[a-z0-9]+$/i', $list)) {
            return null;
        }

        return ['key' => $key, 'list' => $list, 'dc' => $m[1]];
    }

    private static function call(?int $tenantId, string $email, string $method, array $body): bool
    {
        $cfg = self::config($tenantId);
        if ($cfg === null || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        $url = 'https://' . $cfg['dc'] . '.api.mailchimp.com/3.0/lists/' . $cfg['list'] . '/members/' . md5(strtolower(trim($email)));
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_USERPWD => 'musedock:' . $cfg['key'],
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 8,
        ]);
        $res = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        // PATCH de alguien que nunca estuvo en Mailchimp: no es un error
        if ($code >= 200 && $code < 300 || ($method === 'PATCH' && $code === 404)) {
            return true;
        }
        $detail = is_string($res) ? (json_decode($res, true)['detail'] ?? substr($res, 0, 200)) : $err;
        error_log("MailchimpSync tenant {$tenantId} {$method} HTTP {$code}: {$detail}");

        return false;
    }
}
