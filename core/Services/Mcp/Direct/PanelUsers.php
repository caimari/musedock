<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;
use Screenart\Musedock\Services\Panel\PanelAccounts;

/**
 * Cuentas del panel de los sitios por MCP (permiso opcional «Invitar cuentas al panel»).
 *
 * - Nunca hay contraseñas: la cuenta nace con una aleatoria que nadie conoce y la persona elige la
 *   suya desde el enlace de un solo uso (72 h) del correo de invitación (PanelAccounts::invite, el
 *   mismo flujo que el panel del sitio y que /musedock/users/invite).
 * - Solo roles editoriales: Colaborador, Redactor y Editor. Administrador nunca por MCP.
 * - Invitar crea SIEMPRE una solicitud que aprueba una persona en «Conexiones IA» (no hay
 *   aprobación automática para esta herramienta).
 * - Conexión de un sitio: solo ese sitio, y quien conecta debe ser su admin principal o tener
 *   «users.create». Conexión de la red (plugins): solo los sitios autorizados y superadmin.
 */
final class PanelUsers
{
    public const READ = ['list_panel_roles'];
    public const WRITE = ['invite_panel_user'];
    public const MAP = ['list_panel_roles' => Policy::USERS, 'invite_panel_user' => Policy::USERS];
    /** Roles que se pueden conceder por MCP (slug del rol de sistema del sitio). */
    public const ROLES = ['colaborador', 'redactor', 'editor'];
    private const HELP = [
        'colaborador' => 'Escribe artículos y los manda a revisión; no publica.',
        'redactor' => 'Escribe y publica sus propios artículos.',
        'editor' => 'Edita, publica y borra los artículos de todos.',
    ];

    public function __construct(private Content $content) {}

    /**
     * Solo con multi-tenant activo (sin él no hay sitios con panel propio) y nunca en la conexión
     * del CMS principal (sus cuentas son superadmins). Sin multi-tenant no aparece ni la casilla
     * del permiso ni las herramientas.
     */
    public static function available(string $resource): bool
    {
        if (!function_exists('multi_tenant_enabled') || !multi_tenant_enabled()) {
            return false;
        }
        try {
            return Policy::site($resource) !== 0;
        } catch (RuntimeException $e) {
            return false;
        }
    }

    public static function schema(string $tool): array
    {
        if ($tool === 'list_panel_roles') return [];
        return [
            'name' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 120, 'description' => 'Nombre completo de la persona.'],
            'email' => ['type' => 'string', 'minLength' => 6, 'maxLength' => 254, 'description' => 'Correo al que llega la invitación. Es único en toda la plataforma: si ya tiene cuenta en otro sitio, usa otra dirección (en Gmail vale nombre+sitio@gmail.com).'],
            'role' => ['type' => 'string', 'enum' => self::ROLES, 'description' => 'colaborador (manda a revisión), redactor (publica lo suyo) o editor (publica y edita todo).'],
        ];
    }

    public static function required(string $tool): array
    {
        return $tool === 'invite_panel_user' ? ['name', 'email', 'role'] : [];
    }

    public static function description(string $tool): string
    {
        return $tool === 'list_panel_roles'
            ? 'Roles del panel del sitio que se pueden conceder por MCP (colaborador, redactor, editor) con lo que permite cada uno.'
            : 'Invita a una persona al panel del sitio con un rol editorial. NO lleva contraseña: el CMS envía un correo con un enlace de un solo uso (72 h) y la persona elige la suya; nadie la ve. apply=false prepara el plan; apply=true crea una solicitud que SIEMPRE aprueba una persona en (MCP) Conexiones IA del CMS. Nunca concede Administrador. No pidas ni escribas contraseñas en la conversación.';
    }

    public function read(string $tool, array $r, array $c, array $args): array
    {
        $site = $this->content->siteArg($r, $c, $args);
        $roles = [];
        foreach ($this->systemRoles($site) as $slug => $row) {
            $roles[] = ['role' => $slug, 'name' => $this->label($row['name']), 'permits' => self::HELP[$slug]];
        }
        return ['site_id' => $site, 'roles' => $roles,
            'note' => 'El email de una cuenta del panel es único en toda la plataforma. La invitación caduca en 72 h y se puede reenviar desde el panel del sitio o desde /musedock/users.'];
    }

    public function plan(string $tool, array $r, array $c, array $args): array
    {
        if ($tool !== 'invite_panel_user') throw new RuntimeException('Operación no autorizada.');
        $site = $this->content->siteArg($r, $c, $args);
        $name = is_string($args['name'] ?? null) ? trim(preg_replace('/\s+/u', ' ', $args['name'])) : '';
        $email = is_string($args['email'] ?? null) ? strtolower(trim($args['email'])) : '';
        $role = is_string($args['role'] ?? null) ? $args['role'] : '';
        if ($name === '' || mb_strlen($name) > 120 || preg_match('/[\x00-\x1f<>]/u', $name)) throw new RuntimeException('Nombre no válido.');
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) throw new RuntimeException('Email no válido.');
        if (!in_array($role, self::ROLES, true)) throw new RuntimeException('Rol no permitido por MCP (solo colaborador, redactor o editor).');
        $roles = $this->systemRoles($site);
        if (!isset($roles[$role])) throw new RuntimeException('Ese sitio no tiene el rol ' . $role . '.');
        if ($this->content->query('SELECT 1 AS x FROM admins WHERE LOWER(email)=?', [$email])) {
            throw new RuntimeException('Ese email ya tiene una cuenta del panel (en este u otro sitio). Usa otra dirección.');
        }
        $tenant = $this->content->query('SELECT domain,name FROM tenants WHERE id=?', [$site])[0] ?? null;
        if (!$tenant) throw new RuntimeException('Sitio no encontrado.');
        return ['tool' => $tool, 'site_id' => $site, 'site' => (string)$tenant['domain'], 'name' => $name, 'email' => $email,
            'role' => $role, 'role_id' => (int)$roles[$role]['id'], 'role_name' => $this->label($roles[$role]['name']),
            'password' => 'ninguna: la persona la elige desde el enlace del correo (72 h)', 'taxonomy' => [], 'result_status' => 'invited'];
    }

    public function execute(array $plan, int $actor, ?array $auth = null, array $args = []): array
    {
        $resource = (string)($auth['resource']['id'] ?? '');
        $site = (int)$plan['site_id'];
        $roles = $this->systemRoles($site);
        if (!in_array($plan['role'] ?? '', self::ROLES, true) || (int)($roles[$plan['role']]['id'] ?? 0) !== (int)$plan['role_id']) {
            throw new RuntimeException('El rol del plan ya no es válido para ese sitio.');
        }
        // Quien aprueba: superadmin en las conexiones de red; admin del sitio en la de un sitio.
        if (Policy::site($resource) === null) {
            $actorArr = ['type' => 'super_admin', 'id' => $actor];
        } elseif ($actor > 0) {
            $actorArr = ['type' => 'admin', 'id' => $actor];
        } else {
            throw new RuntimeException('Solo una cuenta del panel puede aprobar invitaciones.');
        }
        $result = (new PanelAccounts($this->content->db))->invite($site, [
            'name' => $plan['name'], 'email' => $plan['email'], 'role_ids' => [(int)$plan['role_id']],
        ], $actorArr);
        $tenant = $this->content->query('SELECT domain,admin_path FROM tenants WHERE id=?', [$site])[0] ?? [];
        return ['status' => 'invited', 'site_id' => $site, 'admin_id' => (int)$result['id'], 'role' => $plan['role'],
            'email_sent' => (bool)$result['sent'],
            'login_url' => 'https://' . ($tenant['domain'] ?? '') . '/' . trim((string)($tenant['admin_path'] ?? 'admin'), '/'),
            'note' => $result['sent'] ? 'Invitación enviada; caduca en 72 h.' : 'Cuenta creada pero el correo no salió: reenvía la invitación desde el panel del sitio o /musedock/users.'];
    }

    /** Roles de sistema editoriales del sitio, por slug. */
    private function systemRoles(int $site): array
    {
        $out = [];
        foreach ($this->content->query('SELECT id,slug,name FROM roles WHERE tenant_id=? AND is_system=1', [$site]) as $row) {
            if (in_array($row['slug'], self::ROLES, true) && !isset($out[$row['slug']])) $out[$row['slug']] = $row;
        }
        uksort($out, fn($a, $b) => array_search($a, self::ROLES, true) <=> array_search($b, self::ROLES, true));
        return $out;
    }

    private function label(string $name): string
    {
        return str_starts_with($name, 'panel.') && function_exists('__') ? __($name) : $name;
    }
}
