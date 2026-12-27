<?php

namespace CustomForms\Models;

/**
 * SpamGuard: decide si un envío de formulario es spam sin molestar a quien escribe de verdad.
 *
 * Nada de captchas. Se combinan señales que un humano no da:
 *  - Campo trampa oculto relleno.
 *  - Envío en menos de MIN_SECONDS desde que se cargó la página (sello firmado _ft).
 *  - Nombre igual al mensaje («Test» / «Test»), enlaces o HTML en el nombre, HTML en el mensaje.
 *  - Correos de usar y tirar.
 *  - Demasiados envíos de la misma IP o del mismo correo en poco tiempo.
 *  - Mensaje mayoritariamente en cirílico (ninguna web nuestra escribe en ruso).
 * Señales débiles (sin sello de tiempo, uno o dos enlaces) solo cuentan si se juntan dos.
 *
 * El spam NO se borra: se guarda marcado (is_spam) y sin aviso por correo, y el visitante
 * ve el mismo mensaje de «recibido», para que el bot no aprenda qué falla.
 */
class SpamGuard
{
    public const MIN_SECONDS = 3;
    /** Un sello más viejo viene de una página cacheada sin JS: solo cuenta como señal débil */
    public const MAX_AGE = 21600;
    /** Mensajes más cortos no se comparan con los anteriores («Hola», «Info») */
    private const REPEAT_MIN_CHARS = 40;
    public const TOKEN_FIELD = '_ft';
    public const TRAP_FIELD = '_hp_web';

    /** Dominios de correo temporal vistos en los envíos y los más comunes */
    private const DISPOSABLE = [
        'merepost.com', 'fextemp.co', 'any.pink', 'notboxletters.com', 'mailinator.com', 'guerrillamail.com',
        'sharklasers.com', 'yopmail.com', '10minutemail.com', 'temp-mail.org', 'tempmail.com', 'trashmail.com',
        'getnada.com', 'dispostable.com', 'maildrop.cc', 'mail.tm', 'emailondeck.com', 'mohmal.com', 'tmpmail.org',
        'mailnesia.com', 'mintemail.com', 'throwawaymail.com', 'fakeinbox.com', 'spamgourmet.com',
    ];

    // ── Sello de tiempo ──────────────────────────────────────────────

    /** Sello «hora de carga» firmado, para el campo oculto _ft */
    public static function timeToken(?int $now = null, ?string $key = null): string
    {
        $t = (string) ($now ?? time());
        $key = $key ?? self::key();
        if ($key === '') {
            return '';
        }

        return $t . '.' . substr(hash_hmac('sha256', 'cf-time|' . $t, $key), 0, 24);
    }

    /**
     * Segundos desde que se cargó el formulario, o null si el sello falta o no es válido.
     */
    public static function tokenAge(?string $token, ?int $now = null, ?string $key = null): ?int
    {
        $token = trim((string) $token);
        if (!preg_match('/^(\d{9,11})\.([a-f0-9]{24})$/', $token, $m)) {
            return null;
        }
        $key = $key ?? self::key();
        if ($key === '') {
            return null;
        }
        $expected = substr(hash_hmac('sha256', 'cf-time|' . $m[1], $key), 0, 24);
        if (!hash_equals($expected, $m[2])) {
            return null;
        }

        return ($now ?? time()) - (int) $m[1];
    }

    private static function key(): string
    {
        foreach (['APP_KEY', 'APP_ENCRYPTION_KEY'] as $name) {
            $v = getenv($name);
            if (($v === false || $v === '') && class_exists(\Screenart\Musedock\Env::class)) {
                $v = \Screenart\Musedock\Env::get($name);
            }
            if (is_string($v) && $v !== '') {
                return hash('sha256', 'custom-forms-spamguard|' . $v);
            }
        }

        return '';
    }

    // ── Contenido ────────────────────────────────────────────────────

    /**
     * Revisa el contenido. Devuelve ['spam' => bool, 'reasons' => string[], 'soft' => string[]].
     *
     * @param array    $data       Campos enviados (name, email, message… y _ft/_hp_web)
     * @param int|null $tokenAge   Resultado de tokenAge()
     * @param array    $counts     ['ip_10m' => int, 'ip_24h' => int, 'email_24h' => int] envíos previos
     * @param string|null $siteHost Dominio de la web (por defecto, el de la petición)
     */
    public static function evaluate(array $data, ?int $tokenAge, array $counts = [], ?string $siteHost = null): array
    {
        $hard = [];
        $soft = [];

        if (trim((string) ($data[self::TRAP_FIELD] ?? '')) !== '') {
            $hard[] = 'campo trampa relleno';
        }

        if ($tokenAge === null) {
            $soft[] = 'sin sello de tiempo';
        } elseif ($tokenAge < self::MIN_SECONDS) {
            $hard[] = "enviado en {$tokenAge} s";
        } elseif ($tokenAge > self::MAX_AGE) {
            // Página cacheada sin el refresco por JS (los bots no ejecutan JS)
            $soft[] = 'sello de tiempo caducado';
        }

        $name = self::text($data, ['name', 'nombre', 'full_name', 'your-name']);
        $email = strtolower(self::text($data, ['email', 'correo', 'your-email']));
        $message = self::text($data, ['message', 'mensaje', 'comments', 'your-message']);

        $norm = fn(string $s) => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
        if ($name !== '' && $message !== '' && $norm($name) === $norm($message) && mb_strlen($name) <= 30) {
            $hard[] = 'nombre igual al mensaje';
        }

        if ($name !== '' && preg_match('~https?://|www\.|<a\s|\[url|\*\s\*\s\*~i', $name)) {
            $hard[] = 'enlace o adorno en el nombre';
        } elseif (preg_match('/^[A-Z][a-z]{2,}[A-Z][a-zA-Z]{2,}$|^[A-Za-z]{3,}\d{3,}$/', $name)) {
            // «RobertBloms», «Maryon5770»: nombres pegados típicos de bots
            $soft[] = 'nombre pegado';
        }

        if (preg_match('~<a\s[^>]*href|\[url[=\]]~i', $message)) {
            $hard[] = 'HTML o BBCode en el mensaje';
        }

        $links = preg_match_all('~https?://|www\.~i', $message);
        if ($links >= 3) {
            $hard[] = "{$links} enlaces en el mensaje";
        } elseif ($links > 0) {
            $soft[] = $links === 1 ? '1 enlace' : "{$links} enlaces";
        }

        if ($email !== '' && str_contains($email, '@')) {
            $domain = substr(strrchr($email, '@'), 1);
            if (in_array($domain, self::DISPOSABLE, true)) {
                $hard[] = 'correo temporal';
            }
            // Los bots se inventan nombre@<dominio de la web> (brittney@musedock.com): nadie de verdad
            // escribe al formulario de una web desde una dirección de esa misma web.
            $site = self::siteHost($siteHost);
            if ($site !== '' && $domain !== '' && ($domain === $site || str_ends_with($site, '.' . $domain) || str_ends_with($domain, '.' . $site))) {
                $hard[] = 'correo con el dominio de la propia web';
            }
        }

        $letters = preg_match_all('/\p{L}/u', $message);
        $cyr = preg_match_all('/\p{Cyrillic}/u', $message);
        if ($letters >= 20 && $cyr / $letters > 0.3) {
            $hard[] = 'mensaje en cirílico';
        }

        if (($counts['ip_10m'] ?? 0) >= 3) {
            $hard[] = 'más de 3 envíos de la misma IP en 10 min';
        } elseif (($counts['ip_24h'] ?? 0) >= 8) {
            $hard[] = 'más de 8 envíos de la misma IP en 24 h';
        }
        if (($counts['email_24h'] ?? 0) >= 3) {
            $hard[] = 'mismo correo 3 veces en 24 h';
        }
        if (($counts['same_message_30d'] ?? 0) >= 2) {
            $hard[] = 'mismo mensaje ya recibido ' . (int) $counts['same_message_30d'] . ' veces (campaña)';
        }

        $spam = !empty($hard) || count($soft) >= 2;

        return ['spam' => $spam, 'reasons' => $hard, 'soft' => $soft];
    }

    /** Envíos recientes de la misma IP y del mismo correo (todas las webs) */
    public static function recentCounts(string $ip, string $email, string $message = ''): array
    {
        $out = ['ip_10m' => 0, 'ip_24h' => 0, 'email_24h' => 0, 'same_message_30d' => 0];
        try {
            $pdo = \Screenart\Musedock\Database::connect();
            // Mismo reloj que usa el modelo al guardar created_at (date() de PHP)
            $t10m = date('Y-m-d H:i:s', time() - 600);
            $t24h = date('Y-m-d H:i:s', time() - 86400);
            if ($ip !== '') {
                $st = $pdo->prepare("SELECT
                        COUNT(*) FILTER (WHERE created_at > ?),
                        COUNT(*)
                    FROM custom_form_submissions WHERE ip_address = ? AND created_at > ?");
                $st->execute([$t10m, $ip, $t24h]);
                [$a, $b] = $st->fetch(\PDO::FETCH_NUM) ?: [0, 0];
                $out['ip_10m'] = (int) $a;
                $out['ip_24h'] = (int) $b;
            }
            $email = strtolower(trim($email));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $like = '%"' . addcslashes($email, '%_\\') . '"%';
                $st = $pdo->prepare("SELECT COUNT(*) FROM custom_form_submissions
                    WHERE created_at > ? AND lower(data) LIKE ?");
                $st->execute([$t24h, $like]);
                $out['email_24h'] = (int) $st->fetchColumn();
            }
            $prefix = self::messageFingerprint($message);
            if ($prefix !== '') {
                $st = $pdo->prepare("SELECT COUNT(*) FROM custom_form_submissions
                    WHERE created_at > ? AND lower(data) LIKE ?");
                $st->execute([date('Y-m-d H:i:s', time() - 30 * 86400), '%' . addcslashes($prefix, '%_\\') . '%']);
                $out['same_message_30d'] = (int) $st->fetchColumn();
            }
        } catch (\Throwable $e) {
            error_log('SpamGuard recentCounts: ' . $e->getMessage());
        }

        return $out;
    }

    /**
     * Principio del mensaje tal como queda guardado en la columna data (JSON sin escapar unicode,
     * en minúsculas), para buscar el mismo texto en envíos anteriores. '' si es corto.
     */
    public static function messageFingerprint(string $message): string
    {
        $message = trim($message);
        if (mb_strlen($message) < self::REPEAT_MIN_CHARS) {
            return '';
        }
        $enc = json_encode(mb_substr($message, 0, 80), JSON_UNESCAPED_UNICODE);
        if (!is_string($enc) || strlen($enc) < 3) {
            return '';
        }

        // Sin la comilla final: es el principio del texto, no el texto entero
        return mb_strtolower('"' . substr($enc, 1, -1));
    }

    // ── Web de origen ────────────────────────────────────────────────

    /** Dominio por el que llegó el envío (sin www ni puerto), o '' */
    public static function siteHost(?string $host = null): string
    {
        $host = strtolower(trim((string) ($host ?? ($_SERVER['HTTP_HOST'] ?? ''))));
        $host = preg_replace('/:\d+$/', '', $host);
        if (str_starts_with($host, 'www.')) {
            $host = substr($host, 4);
        }

        return preg_match('/^[a-z0-9.-]{1,190}$/', $host) ? $host : '';
    }

    /** Añade la web al asunto: «Nuevo contacto desde el footer · ibestff.com» */
    public static function subjectWithSite(string $subject, string $host): string
    {
        if ($host === '' || stripos($subject, $host) !== false) {
            return $subject;
        }

        return $subject . ' · ' . $host;
    }

    private static function text(array $data, array $keys): string
    {
        foreach ($keys as $k) {
            if (isset($data[$k]) && is_scalar($data[$k])) {
                return trim((string) $data[$k]);
            }
        }

        return '';
    }
}
