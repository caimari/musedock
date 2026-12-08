<?php

namespace Modules\InstagramGallery\Controllers\Superadmin;

use Modules\InstagramGallery\Models\InstagramConnection;
use Screenart\Musedock\View;

/** Cola y compositor para el superadmin: todos los sitios, y qué sitios usan cada cuenta compartida. */
class SocialPostController extends \Modules\InstagramGallery\Controllers\Tenant\SocialPostController
{
    public function __construct()
    {
        parent::__construct();
        $this->basePath = 'musedock';
        $this->tenants = null;
    }

    // La comprobación de permisos tiene que leerse en cada acción (EnforcePermissionMiddleware)
    public function index()
    {
        $this->checkPermission('instagram.view');

        return parent::index();
    }

    public function compose()
    {
        $this->checkPermission('instagram.view');

        return parent::compose();
    }

    public function preview()
    {
        $this->checkPermission('instagram.edit');

        return parent::preview();
    }

    public function save()
    {
        $this->checkPermission('instagram.edit');

        return parent::save();
    }

    public function approve($id)
    {
        $this->checkPermission('instagram.edit');

        return parent::approve($id);
    }

    public function cancel($id)
    {
        $this->checkPermission('instagram.edit');

        return parent::cancel($id);
    }

    public function now($id)
    {
        $this->checkPermission('instagram.edit');

        return parent::now($id);
    }

    public function status($id)
    {
        $this->checkPermission('instagram.view');

        return parent::status($id);
    }

    public function resolve($id)
    {
        $this->checkPermission('instagram.edit');

        return parent::resolve($id);
    }

    public function collaborators($id)
    {
        $this->checkPermission('instagram.edit');

        return parent::collaborators($id);
    }

    public function guide()
    {
        $this->checkPermission('instagram.view');

        return parent::guide();
    }

    protected function render(string $view, array $data)
    {
        return View::renderModule('instagram-gallery', 'superadmin.instagram.' . $view, $data + ['basePath' => $this->basePath, 'isSuper' => true]);
    }

    /** Sitios que pueden usar una cuenta compartida. */
    public function sites($id)
    {
        $this->checkPermission('instagram.edit');
        $account = InstagramConnection::find((int) $id);
        if (!$account || !$account->isShared()) {
            flash('error', 'Cuenta no encontrada.');
            header('Location: /musedock/social-publisher');
            exit;
        }
        $q = $this->pdo->prepare('SELECT tenant_id, auto_propose, locale, networks FROM social_account_sites WHERE connection_id = ?');
        $q->execute([$account->id]);
        $assigned = array_column($q->fetchAll(\PDO::FETCH_ASSOC), null, 'tenant_id');
        $k = $this->pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`key`' : 'key';
        $sites = $this->pdo->query("SELECT t.id, t.name, t.domain,
                (SELECT value FROM tenant_settings s WHERE s.tenant_id = t.id AND s.{$k} = 'site_name' LIMIT 1) AS site_name,
                (SELECT value FROM tenant_settings s WHERE s.tenant_id = t.id AND s.{$k} = 'social_instagram' LIMIT 1) AS ig,
                (SELECT COUNT(*) FROM tenant_modules tm INNER JOIN modules m ON m.id = tm.module_id WHERE tm.tenant_id = t.id AND m.slug = 'instagram-gallery' AND tm.enabled IN ('1')) AS module_on,
                (SELECT string_agg(l.code, ',' ORDER BY l.order_position) FROM languages l WHERE l.tenant_id = t.id AND l.active = 1) AS langs
            FROM tenants t WHERE t.status = 'active' ORDER BY COALESCE(NULLIF(t.name, ''), t.domain)")->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($sites as &$s) {
            // Sugerencia: el propio sitio enlaza esta cuenta en sus redes
            $s['suggested'] = (bool) preg_match('#instagram\.com/' . preg_quote($account->username, '#') . '/?$#i', (string) $s['ig']);
            $s['assigned'] = $assigned[$s['id']] ?? null;
        }
        unset($s);
        usort($sites, static fn ($a, $b) => [$b['assigned'] !== null, $b['suggested']] <=> [$a['assigned'] !== null, $a['suggested']]);

        return $this->render('sites', ['account' => $account, 'sites' => $sites, 'isNew' => !$assigned]);
    }

    public function saveSites($id)
    {
        $this->checkPermission('instagram.edit');
        $account = InstagramConnection::find((int) $id);
        if (!$account || !$account->isShared()) {
            flash('error', 'Cuenta no encontrada.');
            header('Location: /musedock/social-publisher');
            exit;
        }
        $wanted = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['sites'] ?? [])))));
        $auto = array_map('intval', (array) ($_POST['auto'] ?? []));
        $locales = (array) ($_POST['locale'] ?? []);
        $nets = (array) ($_POST['networks'] ?? []);
        $valid = array_map('intval', $this->pdo->query("SELECT id FROM tenants WHERE status = 'active'")->fetchAll(\PDO::FETCH_COLUMN));
        $wanted = array_values(array_intersect($wanted, $valid));
        $now = gmdate('Y-m-d H:i:s');
        $this->pdo->beginTransaction();
        try {
            $q = $this->pdo->prepare('SELECT tenant_id, auto_propose, auto_since FROM social_account_sites WHERE connection_id = ?');
            $q->execute([$account->id]);
            $old = array_column($q->fetchAll(\PDO::FETCH_ASSOC), null, 'tenant_id');
            $this->pdo->prepare('DELETE FROM social_account_sites WHERE connection_id = ?')->execute([$account->id]);
            $i = $this->pdo->prepare('INSERT INTO social_account_sites (connection_id, tenant_id, auto_propose, locale, auto_since, networks) VALUES (?, ?, ?, ?, ?, ?)');
            foreach ($wanted as $tenant) {
                $on = in_array($tenant, $auto, true);
                $locale = (string) ($locales[$tenant] ?? '');
                // Al activarlo cuenta desde ahora: no propone artículos antiguos
                $since = $on && !empty($old[$tenant]['auto_propose']) ? $old[$tenant]['auto_since'] : $now;
                $net = (string) ($nets[$tenant] ?? '');
                $i->execute([$account->id, $tenant, $on ? 1 : 0, preg_match('/^[a-z]{2}$/', $locale) ? $locale : null, $since, in_array($net, ['instagram', 'facebook'], true) ? $net : null]);
            }
            $account->update(['min_gap_minutes' => min(1440, max(0, (int) ($_POST['min_gap_minutes'] ?? 90)))]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            error_log('Social sites: ' . $e->getMessage());
            flash('error', 'No se pudo guardar.');
            header('Location: /musedock/social-publisher/' . $account->id . '/sites');
            exit;
        }
        \Screenart\Musedock\Services\AuditLogger::log('social_account.sites', 'instagram_connection', $account->id, ['sites' => $wanted]);
        $_SESSION['success'] = 'Guardado: ' . count($wanted) . ' sitios usan @' . $account->username . '.';
        header('Location: /musedock/social-publisher');
        exit;
    }
}
