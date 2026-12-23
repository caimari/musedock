<?php

namespace Screenart\Musedock\Services;

use Screenart\Musedock\Database;

/**
 * Lista única de newsletter para una red de sitios del mismo responsable del tratamiento.
 *
 * El sitio dueño (p. ej. Screen Editorial) lista en su ajuste `newsletter_network_sites` los ids de
 * los sitios que escriben en su lista (sus medios). Quien se apunta en cualquiera de ellos queda
 * guardado UNA vez con el tenant del dueño, y `newsletter_subscriber_sites` guarda qué medios ha
 * elegido, con su fecha (consentimiento por medio). Nunca se apunta a nadie a un medio que no eligió.
 *
 * El propio dueño es una opción más («lo mejor de toda la red»): las campañas «a todos» del dueño
 * solo van a quien la eligió; las de un medio, a quien eligió ese medio.
 */
class NewsletterNetwork
{
    public const SETTING = 'newsletter_network_sites';

    /** «17, 19,21» → [17, 19, 21] (enteros positivos, sin repetir, en orden). Pura. */
    public static function parseIds(?string $raw): array
    {
        $ids = [];
        foreach (preg_split('/[\s,;]+/', (string) $raw) ?: [] as $p) {
            if (ctype_digit($p) && (int) $p > 0 && !in_array((int) $p, $ids, true)) {
                $ids[] = (int) $p;
            }
        }
        return $ids;
    }

    /** Sitio dueño de la lista en la que escribe $tenantId (él mismo si es el dueño), o null. */
    public static function ownerFor(?int $tenantId): ?int
    {
        if (!$tenantId) {
            return null;
        }
        try {
            $pdo = Database::connect();
            $st = $pdo->prepare('SELECT tenant_id, value FROM tenant_settings WHERE key = ?');
            $st->execute([self::SETTING]);
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $owner = (int) $row['tenant_id'];
                $members = self::parseIds($row['value']);
                if ($members && ($owner === $tenantId || in_array($tenantId, $members, true))) {
                    return $owner;
                }
            }
        } catch (\Throwable $e) {
            error_log('NewsletterNetwork::ownerFor: ' . $e->getMessage());
        }
        return null;
    }

    /** ¿Es $tenantId el dueño de una red? */
    public static function isOwner(?int $tenantId): bool
    {
        return $tenantId !== null && self::ownerFor($tenantId) === $tenantId;
    }

    /**
     * Opciones de la red de $ownerId, en orden: primero el dueño («toda la red») y luego sus medios.
     * Cada una: ['id' => int, 'name' => string, 'domain' => string, 'owner' => bool].
     */
    public static function sites(int $ownerId): array
    {
        try {
            $pdo = Database::connect();
            $st = $pdo->prepare('SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = ?');
            $st->execute([$ownerId, self::SETTING]);
            $ids = array_values(array_diff(self::parseIds((string) $st->fetchColumn()), [$ownerId]));
            $all = array_merge([$ownerId], $ids);
            $in = implode(',', array_fill(0, count($all), '?'));
            $st = $pdo->prepare("SELECT t.id, t.domain, COALESCE(NULLIF(s.value, ''), t.name) AS name
                FROM tenants t LEFT JOIN tenant_settings s ON s.tenant_id = t.id AND s.key = 'site_name'
                WHERE t.id IN ($in)");
            $st->execute($all);
            $byId = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $byId[(int) $r['id']] = $r;
            }
            $out = [];
            foreach ($all as $id) {
                if (isset($byId[$id])) {
                    $out[] = ['id' => $id, 'name' => (string) $byId[$id]['name'], 'domain' => self::publicDomain($id, (string) $byId[$id]['domain']), 'owner' => $id === $ownerId];
                }
            }
            return $out;
        } catch (\Throwable $e) {
            error_log('NewsletterNetwork::sites: ' . $e->getMessage());
            return [];
        }
    }

    /** Medios elegidos por un suscriptor (ids). */
    public static function siteIdsOf(int $subscriberId): array
    {
        try {
            $st = Database::connect()->prepare('SELECT tenant_id FROM newsletter_subscriber_sites WHERE subscriber_id = ? ORDER BY id');
            $st->execute([$subscriberId]);
            return array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Añade un medio a un suscriptor (si ya lo tenía no hace nada). */
    public static function addSite(int $subscriberId, int $tenantId, ?string $sourceUrl = null): void
    {
        try {
            $pdo = Database::connect();
            $st = $pdo->prepare('SELECT 1 FROM newsletter_subscriber_sites WHERE subscriber_id = ? AND tenant_id = ?');
            $st->execute([$subscriberId, $tenantId]);
            if (!$st->fetchColumn()) {
                $pdo->prepare('INSERT INTO newsletter_subscriber_sites (subscriber_id, tenant_id, source_url) VALUES (?, ?, ?)')
                    ->execute([$subscriberId, $tenantId, $sourceUrl !== null ? mb_substr($sourceUrl, 0, 500) : null]);
            }
        } catch (\Throwable $e) {
            error_log('NewsletterNetwork::addSite: ' . $e->getMessage());
        }
    }

    /**
     * Deja exactamente los medios elegidos (solo los de la red de $ownerId). Devuelve los que quedan.
     */
    public static function setSites(int $subscriberId, int $ownerId, array $chosen, ?string $sourceUrl = null): array
    {
        $allowed = array_column(self::sites($ownerId), 'id');
        $chosen = array_values(array_intersect($allowed, array_map('intval', $chosen)));
        $pdo = Database::connect();
        $pdo->beginTransaction();
        try {
            if ($chosen) {
                $in = implode(',', array_fill(0, count($chosen), '?'));
                $pdo->prepare("DELETE FROM newsletter_subscriber_sites WHERE subscriber_id = ? AND tenant_id NOT IN ($in)")
                    ->execute(array_merge([$subscriberId], $chosen));
            } else {
                $pdo->prepare('DELETE FROM newsletter_subscriber_sites WHERE subscriber_id = ?')->execute([$subscriberId]);
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        foreach ($chosen as $id) {
            self::addSite($subscriberId, $id, $sourceUrl);
        }
        return $chosen;
    }

    /**
     * Condición SQL de destinatarios para una campaña de un sitio dueño de red (sobre newsletter_subscribers):
     * «site:N» → quien eligió el medio N; cualquier otro público → quien eligió «toda la red» (el dueño).
     * Para un sitio sin red devuelve ''. $params recibe el id a enlazar.
     */
    public static function audienceSql(int $ownerId, string $audience, array &$params, string $alias = ''): string
    {
        // Siempre cualificado: dentro de la subconsulta, «id» a secas sería el de newsletter_subscriber_sites
        $col = ($alias !== '' ? $alias : 'newsletter_subscribers') . '.id';
        $site = str_starts_with($audience, 'site:') ? (int) substr($audience, 5) : $ownerId;
        $params[] = $site;
        return " AND EXISTS (SELECT 1 FROM newsletter_subscriber_sites ns WHERE ns.subscriber_id = {$col} AND ns.tenant_id = ?)";
    }

    /** Públicos de campaña para el panel de un dueño de red: ['site:N' => 'Nombre', …], el dueño como «toda la red». */
    public static function audiences(int $ownerId): array
    {
        $out = [];
        foreach (self::sites($ownerId) as $s) {
            $out['site:' . $s['id']] = $s['owner'] ? $s['name'] . ' · toda la red' : $s['name'];
        }
        return $out;
    }

    /** Recuento de suscriptores activos por medio en la red de $ownerId: [tenant_id => n]. */
    public static function countsBySite(int $ownerId): array
    {
        try {
            $st = Database::connect()->prepare("SELECT ns.tenant_id, COUNT(*) FROM newsletter_subscriber_sites ns
                JOIN newsletter_subscribers s ON s.id = ns.subscriber_id
                WHERE s.tenant_id = ? AND s.status = 'active' GROUP BY ns.tenant_id");
            $st->execute([$ownerId]);
            return array_map('intval', $st->fetchAll(\PDO::FETCH_KEY_PAIR));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Ids de los sitios miembros de la red de $ownerId (sin el dueño), en orden. */
    public static function memberIds(int $ownerId): array
    {
        try {
            $st = Database::connect()->prepare('SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = ?');
            $st->execute([$ownerId, self::SETTING]);
            return array_values(array_diff(self::parseIds((string) $st->fetchColumn()), [$ownerId]));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Guarda los miembros de la red de $ownerId (solo el ajuste del dueño; no toca suscriptores). */
    public static function saveMembers(int $ownerId, array $ids): void
    {
        $ids = array_values(array_diff(self::parseIds(implode(',', array_map('intval', $ids))), [$ownerId]));
        $pdo = Database::connect();
        $value = implode(',', $ids);
        $st = $pdo->prepare('UPDATE tenant_settings SET value = ? WHERE tenant_id = ? AND key = ?');
        $st->execute([$value, $ownerId, self::SETTING]);
        if ($st->rowCount() === 0) {
            $pdo->prepare('INSERT INTO tenant_settings (tenant_id, key, value) VALUES (?, ?, ?)')->execute([$ownerId, self::SETTING, $value]);
        }
    }

    /**
     * Sitios que se pueden añadir a la red de $ownerId: los del MISMO responsable del tratamiento (mismo NIF en
     * sus datos legales) que aún no están en esta ni en otra red. Así el panel de un cliente nunca ve sitios ajenos
     * y la lista única solo junta sitios de la misma empresa (requisito del RGPD).
     * Cada uno: ['id', 'name', 'domain'].
     */
    public static function candidates(int $ownerId): array
    {
        try {
            $pdo = Database::connect();
            $st = $pdo->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'legal_nif'");
            $st->execute([$ownerId]);
            $nif = self::normalizeNif((string) $st->fetchColumn());
            if ($nif === '') {
                return [];
            }
            $taken = [$ownerId];
            foreach ($pdo->query("SELECT tenant_id, value FROM tenant_settings WHERE key = '" . self::SETTING . "'")->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $taken[] = (int) $r['tenant_id'];
                $taken = array_merge($taken, self::parseIds($r['value']));
            }
            $st = $pdo->query("SELECT t.id, t.domain, COALESCE(NULLIF(n.value, ''), t.name) AS name, l.value AS nif
                FROM tenants t
                JOIN tenant_settings l ON l.tenant_id = t.id AND l.key = 'legal_nif'
                LEFT JOIN tenant_settings n ON n.tenant_id = t.id AND n.key = 'site_name'
                ORDER BY 3");
            $out = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                if (self::normalizeNif((string) $r['nif']) === $nif && !in_array((int) $r['id'], $taken, true)) {
                    $out[] = ['id' => (int) $r['id'], 'name' => (string) $r['name'], 'domain' => self::publicDomain((int) $r['id'], (string) $r['domain'])];
                }
            }
            return $out;
        } catch (\Throwable $e) {
            error_log('NewsletterNetwork::candidates: ' . $e->getMessage());
            return [];
        }
    }

    /** ¿Puede $tenantId enviar correo? (SMTP general autorizado o SMTP propio relleno). */
    public static function canSend(int $tenantId): bool
    {
        try {
            $st = Database::connect()->prepare("SELECT key, value FROM tenant_settings WHERE tenant_id = ? AND key IN ('smtp_use_global', 'smtp_host', 'smtp_username')");
            $st->execute([$tenantId]);
            $s = $st->fetchAll(\PDO::FETCH_KEY_PAIR);
            $global = ($s['smtp_use_global'] ?? '0') === '1' && class_exists(\Screenart\Musedock\Mail\TenantSmtpPolicy::class)
                && \Screenart\Musedock\Mail\TenantSmtpPolicy::allowsGlobal($tenantId);
            return $global || (trim((string) ($s['smtp_host'] ?? '')) !== '' && trim((string) ($s['smtp_username'] ?? '')) !== '');
        } catch (\Throwable $e) {
            error_log('NewsletterNetwork::canSend: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Quién envía el correo de confirmación de un alta hecha en $tenantId (2026-12-16): el dueño de la lista, con su
     * correo, su nombre y su dominio, aunque la persona se apunte en otro medio de la red. Null = lo envía el propio
     * sitio como siempre (sin red, es el dueño, o el dueño no tiene correo o dominio).
     * @return array{id:int, name:string, domain:string}|null
     */
    public static function confirmationSender(?int $tenantId): ?array
    {
        $owner = self::ownerFor($tenantId);
        if ($owner === null || $owner === $tenantId || !self::canSend($owner)) {
            return null;
        }
        foreach (self::sites($owner) as $site) {
            if ($site['owner'] && $site['domain'] !== '') {
                return ['id' => $owner, 'name' => $site['name'], 'domain' => $site['domain']];
            }
        }
        return null;
    }

    /**
     * Comprobaciones de un sitio de la red para el panel:
     * ['can_send' => bool (puede enviar los correos de confirmación), 'has_form' => bool (tiene dónde apuntarse)].
     */
    public static function siteChecks(int $tenantId): array
    {
        $out = ['can_send' => false, 'has_form' => false];
        try {
            $pdo = Database::connect();
            $out['can_send'] = self::canSend($tenantId) || self::confirmationSender($tenantId) !== null;

            $st = $pdo->prepare("SELECT key, value FROM tenant_settings WHERE tenant_id = ? AND key = 'footer_newsletter_enabled'");
            $st->execute([$tenantId]);
            $s = $st->fetchAll(\PDO::FETCH_KEY_PAIR);
            $form = ($s['footer_newsletter_enabled'] ?? '0') === '1';
            if (!$form) {
                $st = $pdo->prepare("SELECT 1 FROM pages WHERE tenant_id = ? AND status = 'published' AND content ~ '\\[newsletter( |\\])' LIMIT 1");
                $st->execute([$tenantId]);
                $form = (bool) $st->fetchColumn();
            }
            if (!$form) {
                $st = $pdo->prepare("SELECT 1 FROM widget_instances WHERE tenant_id = ? AND config LIKE '%/newsletter/subscribe%' LIMIT 1");
                $st->execute([$tenantId]);
                $form = (bool) $st->fetchColumn();
            }
            $out['has_form'] = $form;
        } catch (\Throwable $e) {
            error_log('NewsletterNetwork::siteChecks: ' . $e->getMessage());
        }
        return $out;
    }

    /** «B-57.029.415» → «B57029415». Pura. */
    public static function normalizeNif(string $nif): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $nif));
    }

    /** Dominio público de un sitio (el alias principal si el de la ficha es un subdominio interno). */
    private static function publicDomain(int $tenantId, string $domain): string
    {
        try {
            $st = Database::connect()->prepare("SELECT domain FROM domain_aliases WHERE tenant_id = ? AND domain NOT LIKE 'www.%' ORDER BY id LIMIT 1");
            $st->execute([$tenantId]);
            $alias = (string) ($st->fetchColumn() ?: '');
            if ($alias !== '' && str_ends_with($domain, '.musedock.com')) {
                return $alias;
            }
        } catch (\Throwable $e) {
        }
        return $domain;
    }
}
