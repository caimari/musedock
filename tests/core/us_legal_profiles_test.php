<?php
/** Isolated legal-profile checks: in-memory ad fixtures, no production database/network/cache. */
namespace Screenart\Musedock {
    final class Database
    {
        public static \PDO $fixture;
        public static function connect(): \PDO { return self::$fixture; }
    }
}

namespace {
    function tenant_id() { return null; }
    function site_setting($key, $default = null) { return $GLOBALS['legal_fixture'][$key] ?? $default; }

    require dirname(__DIR__, 2) . '/core/Services/SharedUsLegalPagesService.php';
    require dirname(__DIR__, 2) . '/core/Services/DefaultLegalPagesService.php';

    use Screenart\Musedock\Database;
    use Screenart\Musedock\Services\DefaultLegalPagesService as Pages;
    use Screenart\Musedock\Services\SharedUsLegalPagesService as Profiles;

    Database::$fixture = new \PDO('sqlite::memory:');
    Database::$fixture->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
    Database::$fixture->exec('CREATE TABLE ad_units (tenant_id INTEGER, is_active INTEGER)');
    $base = [
        'site_name' => 'Fixture Site', 'legal_name' => 'Fixture Company LLC',
        'legal_email' => 'legal@example.test', 'legal_entity_type' => 'empresa',
        'legal_jurisdiction' => 'US', 'legal_us_state' => 'New Mexico',
        'legal_nif' => 'TEST-INTERNAL-TAX-ID', 'legal_registry_data' => 'TEST-INTERNAL-REGISTRY',
        'site_has_economic_activity' => '1', 'contact_address' => '',
    ];
    $checks = 0;
    $ok = static function (bool $pass, string $label) use (&$checks): void {
        if (!$pass) { throw new \RuntimeException($label); }
        $checks++;
    };

    foreach (['es', 'en'] as $locale) {
        foreach (['ES', 'US', 'EU', 'OTHER'] as $jurisdiction) {
            $GLOBALS['legal_fixture'] = $base + [];
            $GLOBALS['legal_fixture']['legal_jurisdiction'] = $jurisdiction;
            foreach (Pages::LEGAL_SLUGS as $slug) {
                $legacy = Pages::getDefaultPage($slug, $locale);
                $GLOBALS['legal_fixture']['legal_content_profile'] = 'unknown';
                $ok(Pages::getDefaultPage($slug, $locale) === $legacy, 'Unknown profile cannot change existing notices');
                if ($jurisdiction !== 'US') {
                    $GLOBALS['legal_fixture']['legal_content_profile'] = 'corporate';
                    $ok(Pages::getDefaultPage($slug, $locale) === $legacy, 'US profiles cannot change other jurisdictions');
                }
                unset($GLOBALS['legal_fixture']['legal_content_profile']);
            }
        }

        foreach (Profiles::PROFILES as $profile) {
            foreach ([false, true] as $enabled) {
                foreach (['', '123 Example Street, Example City'] as $address) {
                    $GLOBALS['legal_fixture'] = array_merge($base, [
                        'legal_content_profile' => $profile, 'legal_address' => $address,
                        'legal_targets_eu' => $enabled ? '1' : '0',
                        'site_has_user_registration' => $enabled ? '1' : '0',
                        'site_has_paid_services' => $enabled ? '1' : '0',
                        'site_uses_analytics_cookies' => $enabled ? '1' : '0',
                    ]);
                    Database::$fixture->exec('DELETE FROM ad_units');
                    if ($enabled) { Database::$fixture->exec('INSERT INTO ad_units VALUES (NULL, 1)'); }

                    foreach (Pages::LEGAL_SLUGS as $slug) {
                        $page = Pages::getDefaultPage($slug, $locale);
                        $html = $page['content'];
                        $ok(str_contains($html, 'Fixture Company LLC') && str_contains($html, 'legal@example.test'), 'Every notice identifies its real operator and contact');
                        $ok(!str_contains($html, 'TEST-INTERNAL-') && !preg_match('/\b(?:EIN|NIF|CIF)\b/', $html), 'Internal fiscal and registry identifiers never become public');
                        $ok(!preg_match('/LSSI|34\/2002|LOPD|Palma de Mallorca/', $html), 'US notice cannot inherit Spanish legal identity or venue');
                        $ok(!str_contains($html, '{{') && !str_contains($html, 'LLC ()'), 'All fields are filled and optional address has no empty punctuation');
                        if ($address === '') {
                            $ok(!preg_match('/<strong>(?:Address|Dirección):<\/strong>\s*(?:\.|<\/li>)/u', $html), 'Missing address is omitted instead of invented');
                        } else {
                            $ok(str_contains($html, $address) === in_array($slug, ['privacy', 'aviso-legal', 'terms-and-conditions'], true), 'Confirmed address appears in the relevant notices');
                        }
                        if ($slug === 'privacy') {
                            $ok(str_contains($html, '<!-- eu-start -->') === $enabled, 'Applicable EU rights block follows the existing rights setting');
                            $ok(str_contains($html, '<!-- registration-start -->') === $enabled, 'Account data only declared for enabled accounts');
                            $ok(str_contains($html, '<!-- paid-services-start -->') === $enabled, 'Transaction data only declared for enabled payments');
                            $ok(str_contains($html, '<!-- advertising-privacy-start -->') === $enabled, 'Advertising disclosure follows actual active ads');
                        }
                        if ($slug === 'cookie-policy') {
                            $ok(str_contains($html, '<code>musedock_visitor</code>') === $enabled, 'First-party analytics disclosure follows analytics configuration');
                            $ok(str_contains($html, '<!-- no-analytics-notice-start -->') !== $enabled, 'No false simultaneous analytics/no-analytics notices');
                            $ok(str_contains($html, '<!-- advertising-cookies-start -->') === $enabled, 'Advertising cookies follow actual active ads');
                        }
                    }
                }
            }
        }
    }
    $ok(Pages::getDefaultPage('not-a-legal-page', 'en') === null, 'Unknown URLs still return no default document');
    echo "OK: {$checks} isolated legal-profile checks; no production writes or network.\n";
}
