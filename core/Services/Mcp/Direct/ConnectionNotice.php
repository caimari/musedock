<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

/**
 * Aviso a quien autorizó una conexión MCP cuando esta deja de funcionar (así una tarea programada no falla en silencio).
 *
 * Motivos: refresco reutilizado pasado el margen de gracia (se revoca la familia), cambio de contraseña o de correo de la
 * cuenta que la autorizó, y permiso retirado a esa cuenta.
 *
 * died() solo apunta el hecho (evento connection.died + un aviso pendiente) y NUNCA lanza ni envía correo: se llama desde
 * peticiones y transacciones. flush() lo envía por correo, desde el cron de aprobaciones, como mucho una vez cada 24 h por
 * conexión. El correo no lleva ningún secreto.
 */
final class ConnectionNotice
{
    public const REFRESH_REUSED = 'refresh_reused';
    public const ACCOUNT_CHANGED = 'account_changed';
    public const PERMISSION_REMOVED = 'permission_removed';
    private const ORDER = [self::REFRESH_REUSED, self::ACCOUNT_CHANGED, self::PERMISSION_REMOVED];
    private const THROTTLE = 86400;
    /** Solo para pruebas: sustituyen el envío real y la búsqueda del destinatario. */
    public static $sender = null;
    public static $recipient = null;

    public static function died(Store $store, array $grant, string $reason): void
    {
        try {
            $id = (string) ($grant['id'] ?? '');
            if ($id === '' || !in_array($reason, self::ORDER, true)) return;
            $now = time();
            $sent = $store->one('SELECT started FROM limits WHERE id=?', ['notice-sent:' . $id]);
            if ($sent && (int) $sent['started'] > $now - self::THROTTLE) return;
            if ($store->one('SELECT 1 AS x FROM limits WHERE id=?', ['notice-pending:' . $id])) return;
            $store->run('INSERT INTO limits(id,started,count) VALUES(?,?,?)', ['notice-pending:' . $id, $now, array_search($reason, self::ORDER, true) + 1]);
            $store->event((string) ($grant['resource'] ?? ''), 'connection.died', (int) ($grant['actor'] ?? 0), ['client' => (string) ($grant['client'] ?? ''), 'grant' => $id, 'reason' => $reason]);
        } catch (\Throwable $e) {
            error_log('MCP connection notice: ' . get_class($e));
        }
    }

    /** Envía los avisos pendientes. Devuelve cuántos correos salieron. */
    public static function flush(Store $store, ?int $now = null): int
    {
        $now ??= time();
        $sent = 0;
        foreach ($store->all("SELECT id,count FROM limits WHERE id LIKE 'notice-pending:%'") as $row) {
            $grantId = substr($row['id'], strlen('notice-pending:'));
            $store->run('DELETE FROM limits WHERE id=?', [$row['id']]); // se procesa una sola vez; el resultado queda en un evento
            $grant = $store->grant($grantId);
            if (!$grant) continue;
            $reason = self::ORDER[((int) $row['count']) - 1] ?? self::ACCOUNT_CHANGED;
            $detail = ['client' => (string) ($grant['client'] ?? ''), 'grant' => $grantId, 'reason' => $reason];
            $to = self::recipientFor($grant);
            if ($to === null) {
                $store->event((string) $grant['resource'], 'connection.notice_failed', (int) $grant['actor'], $detail + ['why' => 'sin destinatario']);
                continue;
            }
            [$subject, $html, $text] = self::message((string) ($store->client((string) $grant['client'])['name'] ?? ''), (string) $grant['resource'], $reason);
            $ok = self::send($to, $subject, $html, $text, $grant);
            $store->event((string) $grant['resource'], $ok ? 'connection.notice_sent' : 'connection.notice_failed', (int) $grant['actor'], $detail);
            if ($ok) {
                $store->run('INSERT INTO limits(id,started,count) VALUES(?,?,1) ON CONFLICT(id) DO UPDATE SET started=excluded.started,count=limits.count+1', ['notice-sent:' . $grantId, $now]);
                $sent++;
            }
        }
        return $sent;
    }

    /** @return array{0:string,1:string,2:string} asunto, HTML y texto */
    public static function message(string $client, string $resource, string $reason): array
    {
        $en = function_exists('detectLanguage') && @detectLanguage() === 'en';
        $why = $en ? [
            self::REFRESH_REUSED => 'the same renewal token was used twice after the grace period; for safety the whole connection is revoked',
            self::ACCOUNT_CHANGED => 'the password or email of the account that authorised it changed (connections are disabled for safety)',
            self::PERMISSION_REMOVED => 'the account that authorised it no longer has permission to connect',
        ][$reason] : [
            self::REFRESH_REUSED => 'se usó dos veces el mismo token de renovación pasado el margen de gracia; por seguridad se revoca la conexión entera',
            self::ACCOUNT_CHANGED => 'cambió la contraseña o el correo de la cuenta que la autorizó (las conexiones se desactivan por seguridad)',
            self::PERMISSION_REMOVED => 'la cuenta que la autorizó ya no tiene permiso para conectar',
        ][$reason];
        $name = $client !== '' ? $client : ($en ? 'MCP connection' : 'Conexión MCP');
        if ($en) {
            $subject = 'An MCP connection of your CMS stopped working';
            $text = "The connection «{$name}» ({$resource}) can no longer access the CMS. Reason: {$why}.\n\nWhat to do: open Settings → MCP, check the connection and connect it again from the application (ChatGPT, Claude…). Until then, scheduled tasks that use it will fail.\n\nThis email contains no secrets.";
        } else {
            $subject = 'Una conexión MCP de tu CMS ha dejado de funcionar';
            $text = "La conexión «{$name}» ({$resource}) ya no puede acceder al CMS. Motivo: {$why}.\n\nQué hacer: entra en Ajustes → MCP, comprueba la conexión y vuelve a conectarla desde la aplicación (ChatGPT, Claude…). Hasta entonces, las tareas programadas que la usen fallarán.\n\nEste correo no contiene ningún secreto.";
        }
        $html = '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
        return [$subject, $html, $text];
    }

    private static function recipientFor(array $grant): ?string
    {
        try {
            if (self::$recipient) return (self::$recipient)($grant);
            $actor = (int) ($grant['actor'] ?? 0);
            $site = Policy::site((string) ($grant['resource'] ?? ''));
            [$table, $id] = ($site === null || $site === 0) ? ['super_admins', $actor] : ($actor > 0 ? ['admins', $actor] : ['users', -$actor]);
            $q = \Screenart\Musedock\Database::connect()->prepare("SELECT email FROM {$table} WHERE id = ?");
            $q->execute([$id]);
            $email = (string) $q->fetchColumn();
            return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    private static function send(string $to, string $subject, string $html, string $text, array $grant): bool
    {
        if (self::$sender) return (bool) (self::$sender)($to, $subject, $html, $text);
        ob_start();
        try {
            $site = Policy::site((string) ($grant['resource'] ?? ''));
            return \Screenart\Musedock\Mail\Mailer::send($to, $subject, $html, $text, null, null, $site > 0 ? $site : null);
        } catch (\Throwable $e) {
            error_log('MCP connection notice mail: ' . get_class($e));
            return false;
        } finally {
            ob_end_clean();
        }
    }
}
