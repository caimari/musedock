<?php
namespace Screenart\Musedock\Services;

use PDO;

/** Public facts about each site for the panel's site pickers: main domain alias and published languages. */
final class SiteDirectory
{
    /**
     * @return array<int,array{alias:string,langs:string}> langs: main language first, e.g. «ES + CA»;
     *         a site with a forced language only publishes that one.
     */
    public static function details(PDO $db): array
    {
        $key = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`key`' : '"key"';
        $aliases = $settings = $active = $out = [];
        foreach ($db->query("SELECT tenant_id, domain FROM domain_aliases WHERE status = 'active' AND COALESCE(is_subdomain, 0) = 0 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $aliases[(int) $r['tenant_id']] ??= (string) $r['domain'];
        }
        foreach ($db->query("SELECT tenant_id, {$key} AS name, value FROM tenant_settings WHERE {$key} IN ('default_lang', 'force_lang')")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $settings[(int) $r['tenant_id']][$r['name']] = strtolower(trim((string) $r['value']));
        }
        foreach ($db->query('SELECT tenant_id, code FROM languages WHERE tenant_id IS NOT NULL AND active = 1 ORDER BY order_position, code')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $active[(int) $r['tenant_id']][] = strtolower(trim((string) $r['code']));
        }
        foreach ($db->query('SELECT id FROM tenants')->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $id = (int) $id;
            $forced = $settings[$id]['force_lang'] ?? '';
            $main = ($settings[$id]['default_lang'] ?? '') ?: 'es';
            $langs = preg_match('/^[a-z]{2}$/', $forced) ? [$forced] : array_unique(array_merge([$main], $active[$id] ?? []));
            $out[$id] = ['alias' => $aliases[$id] ?? '', 'langs' => strtoupper(implode(' + ', array_filter($langs)))];
        }
        return $out;
    }
}
