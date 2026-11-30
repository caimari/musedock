<?php

namespace Screenart\Musedock\Security;

/**
 * UrlGuard — descargas remotas seguras frente a SSRF.
 *
 * Solo http/https, el host debe resolver a IPs públicas (nada de loopback,
 * redes privadas, link-local/metadata cloud ni rangos reservados). La conexión
 * se fija a la IP validada (CURLOPT_RESOLVE) para evitar DNS rebinding y cada
 * redirección se vuelve a validar.
 */
class UrlGuard
{
    /**
     * Comprueba que la URL es http(s) y su host resuelve solo a IPs públicas.
     * Devuelve la IP validada o null.
     */
    public static function resolvePublicIp(string $url): ?string
    {
        // PHP and libcurl must agree on the authority and path they parse.
        if (!filter_var($url, FILTER_VALIDATE_URL) || preg_match('/[\\\\\s\x00-\x1f\x7f]/', $url)) {
            return null;
        }
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = $parts['host'] ?? '';

        if (!in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = trim($host, '[]');

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $ips = [];
            foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
                if (!empty($record['ip'])) $ips[] = $record['ip'];
                if (!empty($record['ipv6'])) $ips[] = $record['ipv6'];
            }
            if (!$ips) {
                $resolved = gethostbynamel($host) ?: [];
                $ips = $resolved;
            }
        }

        if (!$ips) {
            return null;
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return null;
            }
        }

        return $ips[0];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) === false) {
            return false;
        }

        $packed = inet_pton($ip);
        $a = ord($packed[0]);
        $b = ord($packed[1]);
        if (strlen($packed) === 4) {
            $c = ord($packed[2]);
            // Shared, multicast, benchmarking and special-purpose ranges are not
            // consistently excluded by PHP's NO_PRIV_RANGE / NO_RES_RANGE flags.
            return $a !== 0 && $a < 224
                && !($a === 100 && $b >= 64 && $b <= 127)
                && !($a === 169 && $b === 254)
                && !($a === 192 && $b === 0 && ($c === 0 || $c === 2))
                && !($a === 192 && $b === 88 && $c === 99)
                && !($a === 198 && ($b === 18 || $b === 19 || ($b === 51 && $c === 100)))
                && !($a === 203 && $b === 0 && $c === 113);
        }

        // Only IPv6 global unicast. In particular, reject mapped IPv4, NAT64,
        // multicast, Teredo and 6to4 addresses which can tunnel to private IPv4.
        return ($a & 0xe0) === 0x20
            && substr($packed, 0, 2) !== "\x20\x02"
            && !(substr($packed, 0, 2) === "\x20\x01" && ord($packed[2]) < 2)
            && substr($packed, 0, 4) !== "\x20\x01\x0d\xb8"
            && !(substr($packed, 0, 2) === "\x3f\xff" && (ord($packed[2]) & 0xf0) === 0);
    }

    /**
     * Descarga una URL pública. Devuelve el cuerpo o null si no es segura,
     * falla, o supera $maxBytes.
     */
    public static function fetch(string $url, int $maxBytes = 10485760, int $timeout = 15, int $maxRedirects = 3): ?string
    {
        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $ip = self::resolvePublicIp($url);
            if ($ip === null) {
                return null;
            }

            $parts = parse_url($url);
            $host = trim($parts['host'], '[]');
            $port = $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80);

            $body = '';
            $tooBig = false;
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => false,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROXY          => '', // A proxy would resolve the host again.
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_USERAGENT      => 'MuseDock CMS',
                CURLOPT_RESOLVE        => [$host . ':' . $port . ':' . (str_contains($ip, ':') ? '[' . $ip . ']' : $ip)],
                CURLOPT_HEADER         => false,
                CURLOPT_WRITEFUNCTION  => function ($ch, $chunk) use (&$body, &$tooBig, $maxBytes) {
                    if (strlen($body) + strlen($chunk) > $maxBytes) {
                        $tooBig = true;
                        return 0; // aborta la transferencia
                    }
                    $body .= $chunk;
                    return strlen($chunk);
                },
            ]);

            $success = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $location = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);

            if ($tooBig || $success === false) {
                return null;
            }

            if ($status >= 300 && $status < 400 && $location) {
                $url = $location;
                continue; // se revalida en la siguiente vuelta
            }

            return ($status >= 200 && $status < 300 && $body !== '') ? $body : null;
        }

        return null;
    }
}
