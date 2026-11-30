<?php

namespace Screenart\Musedock\Controllers\Tenant;

use Screenart\Musedock\View;
use Screenart\Musedock\Database;
use Screenart\Musedock\Security\SessionSecurity;

class NewsletterController
{
    public function index()
    {
        SessionSecurity::startSession();

        if (!isset($_SESSION['admin']) && !isset($_SESSION['user'])) {
            http_response_code(403);
            exit('Acceso denegado');
        }

        $tenantId = tenant_id();
        if (!$tenantId) {
            http_response_code(400);
            exit('Tenant no detectado');
        }

        $status = trim((string)($_GET['status'] ?? ''));
        $q = trim((string)($_GET['q'] ?? ''));

        $pdo = Database::connect();
        $sql = "SELECT * FROM newsletter_subscribers WHERE tenant_id = ?";
        $params = [$tenantId];

        if ($status !== '') {
            $sql .= " AND status = ?";
            $params[] = $status;
        }
        if ($q !== '') {
            $sql .= " AND (email LIKE ? OR name LIKE ?)";
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }

        $sql .= " ORDER BY created_at DESC LIMIT 500";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $items = $stmt->fetchAll(\PDO::FETCH_OBJ);

        // Lista de red (NewsletterNetwork): qué medios eligió cada suscriptor
        $networkSites = [];
        $siteNames = [];
        if (\Screenart\Musedock\Services\NewsletterNetwork::isOwner((int) $tenantId)) {
            foreach (\Screenart\Musedock\Services\NewsletterNetwork::sites((int) $tenantId) as $s) {
                $siteNames[$s['id']] = $s['owner'] ? 'Toda la red' : $s['name'];
            }
            $ids = array_map(fn($i) => (int) $i->id, $items);
            if ($ids) {
                $in = implode(',', array_fill(0, count($ids), '?'));
                $st = $pdo->prepare("SELECT subscriber_id, tenant_id FROM newsletter_subscriber_sites WHERE subscriber_id IN ($in) ORDER BY id");
                $st->execute($ids);
                foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $networkSites[(int) $r['subscriber_id']][] = $siteNames[(int) $r['tenant_id']] ?? ('#' . $r['tenant_id']);
                }
            }
        }

        return View::renderTenantAdmin('newsletter/index', [
            'title' => 'Newsletter',
            'items' => $items,
            'networkSites' => $networkSites,
            'isNetwork' => !empty($siteNames),
            'status' => $status,
            'q' => $q,
        ]);
    }

    /**
     * Newsletter → Medios de la red: qué sitios comparten la lista única de este sitio, con su estado
     * (puede enviar / tiene formulario / suscriptores) y los sitios de la misma empresa que se pueden añadir.
     */
    public function network()
    {
        SessionSecurity::startSession();
        if (!isset($_SESSION['admin']) && !isset($_SESSION['user'])) {
            http_response_code(403);
            exit('Acceso denegado');
        }
        $tenantId = (int) tenant_id();
        if (!$tenantId) {
            http_response_code(400);
            exit('Tenant no detectado');
        }

        $N = \Screenart\Musedock\Services\NewsletterNetwork::class;
        $owner = $N::ownerFor($tenantId);
        $ownerName = '';
        if ($owner !== null && $owner !== $tenantId) {
            foreach ($N::sites($owner) as $s) {
                if ($s['owner']) {
                    $ownerName = $s['name'] . ' (' . $s['domain'] . ')';
                }
            }
        }

        $members = [];
        if ($owner === $tenantId) {
            $counts = $N::countsBySite($tenantId);
            foreach ($N::sites($tenantId) as $s) {
                $members[] = $s + $N::siteChecks($s['id']) + ['subscribers' => $counts[$s['id']] ?? 0];
            }
        }

        $pdo = Database::connect();
        $st = $pdo->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'legal_name'");
        $st->execute([$tenantId]);

        return View::renderTenantAdmin('newsletter/network', [
            'title' => 'Medios de la red',
            'isOwner' => $owner === $tenantId,
            'memberOf' => $ownerName,
            'members' => $members,
            'candidates' => $owner === null || $owner === $tenantId ? $N::candidates($tenantId) : [],
            'legalName' => (string) ($st->fetchColumn() ?: ''),
            'siteName' => function_exists('site_setting') ? (string) site_setting('site_name', '') : '',
        ]);
    }

    /** Añadir o quitar un sitio de la red (POST action=add|remove, site_id). Quitar no borra suscriptores. */
    public function networkUpdate()
    {
        SessionSecurity::startSession();
        if (!isset($_SESSION['admin']) && !isset($_SESSION['user'])) {
            http_response_code(403);
            exit('Acceso denegado');
        }
        $tenantId = (int) tenant_id();
        $back = '/' . admin_path() . '/newsletter/network';
        $csrf = $_POST['_csrf'] ?? ($_POST['_token'] ?? '');
        if (!$tenantId || !function_exists('validate_csrf') || !validate_csrf($csrf)) {
            flash('error', 'La página había caducado. Vuelve a intentarlo.');
            header('Location: ' . $back);
            exit;
        }

        $N = \Screenart\Musedock\Services\NewsletterNetwork::class;
        $owner = $N::ownerFor($tenantId);
        if ($owner !== null && $owner !== $tenantId) {
            flash('error', 'Este sitio forma parte de otra red: se gestiona desde el sitio principal de esa red.');
            header('Location: ' . $back);
            exit;
        }

        $siteId = (int) ($_POST['site_id'] ?? 0);
        $action = (string) ($_POST['action'] ?? '');
        $members = $N::memberIds($tenantId);
        $name = '';

        if ($action === 'add') {
            foreach ($N::candidates($tenantId) as $c) {
                if ($c['id'] === $siteId) {
                    $name = $c['name'];
                }
            }
            if ($name === '') {
                flash('error', 'Ese sitio no se puede añadir: tiene que ser de la misma empresa (mismo NIF) y no estar ya en otra red.');
            } else {
                $members[] = $siteId;
                $N::saveMembers($tenantId, $members);
                flash('success', $name . ' ya forma parte de la red. Sus altas irán a esta lista.');
            }
        } elseif ($action === 'remove' && in_array($siteId, $members, true)) {
            foreach ($N::sites($tenantId) as $s) {
                if ($s['id'] === $siteId) {
                    $name = $s['name'];
                }
            }
            $N::saveMembers($tenantId, array_values(array_diff($members, [$siteId])));
            flash('success', ($name ?: 'El sitio') . ' ha salido de la red. Nadie se ha borrado: sus suscriptores siguen en la lista con los demás medios que eligieron.');
        }

        header('Location: ' . $back);
        exit;
    }
}
