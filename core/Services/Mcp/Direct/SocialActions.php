<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;

/**
 * Redes sociales (Instagram y Facebook) de los medios, si el sitio tiene activo el módulo Social Publisher.
 * Proponer deja la publicación en «Por aprobar»; publicar crea SIEMPRE una solicitud que aprueba una persona.
 */
final class SocialActions
{
    public const READ = ['list_social_accounts', 'list_social_posts', 'preview_social_post'];
    public const WRITE = ['propose_social_post', 'publish_social_post', 'set_social_collaborators', 'approve_social_post'];
    public const MAP = [
        'list_social_accounts' => Policy::READ, 'list_social_posts' => Policy::READ, 'preview_social_post' => Policy::READ,
        'propose_social_post' => Policy::SOCIAL, 'publish_social_post' => Policy::SOCIAL_PUBLISH, 'set_social_collaborators' => Policy::SOCIAL,
        'approve_social_post' => Policy::SOCIAL_PUBLISH,
    ];

    public function __construct(private Content $content) {}

    /**
     * Carpeta del código de Redes sociales: el módulo instagram-gallery, público (modules/) o privado
     * (PRIVATE_MODULES_PATH), según resuelve ModulePaths. null si no está: el núcleo debe funcionar sin él y todo
     * lo que dependa de Redes sociales se oculta.
     */
    public static function codeDir(): ?string
    {
        static $dir = false;
        if ($dir !== false) return $dir;
        $path = \Screenart\Musedock\ModulePaths::path('instagram-gallery');
        return $dir = ($path !== null && is_file($path . '/services/load.php')) ? $path : null;
    }

    /** El módulo está instalado, activo y con licencia válida (si la pide). */
    public static function installed(): bool
    {
        static $on = null;
        if ($on !== null) return $on;
        $dir = self::codeDir();
        if ($dir === null || !class_exists(\Screenart\Musedock\Database::class)) return $on = false;
        // Módulo comercial sin licencia válida: no hay herramientas sociales en el MCP (como no hay rutas ni helpers).
        if (!\Screenart\Musedock\ModuleLicense::allows('instagram-gallery')) return $on = false;
        try {
            $db = \Screenart\Musedock\Database::connect();
            $on = (bool) $db->query("SELECT id FROM modules WHERE slug = 'instagram-gallery' AND active = 1")->fetchColumn();
        } catch (\Throwable $e) {
            return $on = false;
        }
        if ($on) require_once $dir . '/services/load.php';
        return $on;
    }

    /** Solo conexiones de un medio o de la red editorial (las cuentas son de los sitios). */
    public static function available(string $resource): bool
    {
        return $resource !== 'main' && !Policy::news($resource) && self::installed();
    }

    public static function schema(string $tool): array
    {
        $post = ['post_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Artículo publicado del sitio.']];
        $account = ['account_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Cuenta devuelta por list_social_accounts.']];
        $locale = ['locale' => ['type' => 'string', 'minLength' => 2, 'maxLength' => 5, 'description' => 'Idioma del artículo (por defecto, el suyo). preview_social_post da los disponibles.']];
        if ($tool === 'list_social_accounts') return [];
        if ($tool === 'approve_social_post') return [
            'social_post_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'id de la publicación «por aprobar» (o con problemas) que da list_social_posts.'],
            'publish_at' => ['type' => 'string', 'maxLength' => 40, 'description' => 'Opcional: fecha y hora ISO 8601 con zona (p. ej. 2026-12-24T18:00:00+01:00). Sin ella, sale en cuanto le toque a la cuenta.'],
        ];
        if ($tool === 'list_social_posts') return ['post_id' => ['type' => 'integer', 'minimum' => 1], 'view' => ['type' => 'string', 'enum' => ['pending', 'scheduled', 'problems', 'done', 'discarded']]];
        if ($tool === 'preview_social_post') return $post + $account + $locale;
        $collab = ['collaborators' => ['type' => 'array', 'maxItems' => 3, 'items' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
            'description' => 'Solo Instagram: hasta 3 cuentas invitadas como colaboradoras («@usuario», «usuario» o el enlace del perfil). Si aceptan, la publicación sale también en su perfil. Usa solo cuentas que dé el usuario o que estén enlazadas en el artículo.']];
        if ($tool === 'set_social_collaborators') return $post + ['account_id' => $account['account_id'] + ['description' => 'Opcional: solo la publicación de esa cuenta.']] + $locale
            + ['collaborators' => ['description' => 'Lista completa que quedará (sustituye a la anterior); [] las quita.'] + $collab['collaborators']];
        $out = $post + $account + $locale + [
            'networks' => ['type' => 'array', 'maxItems' => 2, 'items' => ['type' => 'string', 'minLength' => 8, 'maxLength' => 9], 'description' => '["instagram"], ["facebook"] o ambas.'],
            'caption_instagram' => ['type' => 'string', 'maxLength' => 2200, 'description' => 'Texto de Instagram (hasta 2.200 caracteres y 5 hashtags; los enlaces no se pueden pulsar). Si se omite, el que propone el CMS. Menciona solo cuentas que estén en los enlaces del artículo o dé el usuario.'],
            'caption_facebook' => ['type' => 'string', 'maxLength' => 5000, 'description' => 'Texto de Facebook; el enlace del artículo se añade solo. Si se omite, el que propone el CMS.'],
            'headline' => ['type' => 'string', 'maxLength' => 200, 'description' => 'Titular de la portada del carrusel (por defecto, el título).'],
            'images' => ['type' => 'array', 'maxItems' => 10, 'items' => ['type' => 'string', 'minLength' => 5, 'maxLength' => 500], 'description' => 'Imágenes del carrusel, en orden: solo las direcciones que devuelve preview_social_post. Por defecto, las 5 primeras.'],
            'cover' => ['type' => 'boolean', 'default' => true, 'description' => 'Primera lámina con titular y logotipo.'],
        ];
        $out += $collab;
        $out['scheduled_at'] = ['type' => 'string', 'maxLength' => 40, 'description' => 'Fecha y hora ISO 8601 con zona (p. ej. 2026-11-26T18:00:00+01:00). Sin ella, en cuanto le toque a la cuenta.'];
        return $out;
    }

    public static function required(string $tool): array
    {
        return match ($tool) {
            'preview_social_post' => ['post_id', 'account_id'],
            'propose_social_post', 'publish_social_post' => ['post_id', 'account_id', 'networks'],
            'set_social_collaborators' => ['post_id', 'collaborators'],
            'approve_social_post' => ['social_post_id'],
            default => [],
        };
    }

    public static function description(string $tool): string
    {
        return match ($tool) {
            'list_social_accounts' => 'Cuentas de Instagram y Facebook que puede usar un sitio y si están listas. Lista vacía = el sitio no tiene redes activas.',
            'list_social_posts' => 'Publicaciones en redes del sitio (o de un artículo): por aprobar (pending), programadas, con problemas, publicadas o descartadas. Al publicar un artículo, el CMS puede haber preparado ya una propuesta: míralo antes de crear otra.',
            'preview_social_post' => 'Prepara sin guardar nada: idiomas, enlace, textos propuestos e imágenes disponibles de un artículo para una cuenta.',
            'propose_social_post' => 'Deja una publicación en «Por aprobar» de Social Publisher. No publica nada.',
            'set_social_collaborators' => 'Pone, cambia o quita los colaboradores de Instagram (publicación «collab», hasta 3) de las publicaciones de un artículo que aún no han salido (por aprobar o programadas). No cambia su estado ni su hora. apply=false enseña a qué publicaciones afecta.',
            'approve_social_post' => 'Aprueba (y opcionalmente programa con publish_at) una publicación que ya existe en «Por aprobar» o «Con problemas» (por ejemplo, la que el CMS prepara solo al publicar un artículo), sin cambiar su texto, imágenes ni colaboradores: la publica el cron en las cuentas REALES. Úsala SOLO si el usuario lo pide. apply=false enseña exactamente qué saldría; apply=true crea la solicitud que aprueba una persona (o approve_request si la conexión lo permite). Una publicación ya aprobada o publicada no se repite. Después, list_social_posts dice si salió y collaborators_rejected si Meta quitó a algún colaborador.',
            'publish_social_post' => 'Publica (o programa) un artículo en las cuentas REALES de Instagram/Facebook del medio. Úsala SOLO si el usuario lo pide. apply=false enseña exactamente qué saldría: enséñaselo; apply=true crea la solicitud que aprueba una persona (nunca se aprueba sola). Después, list_social_posts dice si salió.',
        };
    }

    private function queue(): \Modules\InstagramGallery\Services\SocialQueue
    {
        if (!self::installed()) throw new RuntimeException('Social Publisher no está activo.');
        return \Modules\InstagramGallery\Services\SocialQueue::make($this->content->db);
    }

    private function siteActive(int $site): void
    {
        $on = $this->content->query("SELECT tm.tenant_id FROM tenant_modules tm INNER JOIN modules m ON m.id=tm.module_id WHERE tm.tenant_id=? AND m.slug='instagram-gallery' AND tm.enabled=1", [$site]);
        if (!$on) throw new RuntimeException('Este sitio no tiene activas las redes sociales.');
    }

    private function post(\Modules\InstagramGallery\Services\SocialQueue $queue, int $site, int $id): array
    {
        $post = $queue->composer()->post($id);
        if (!$post || (int) $post['tenant_id'] !== $site) throw new RuntimeException('Artículo no encontrado en este sitio.');
        return $post;
    }

    private function account(int $site, int $id): \Modules\InstagramGallery\Models\InstagramConnection
    {
        $account = \Modules\InstagramGallery\Models\InstagramConnection::find($id);
        if (!$account || !$account->usableBy($site)) throw new RuntimeException('Este sitio no puede usar esa cuenta.');
        return $account;
    }

    public function read(string $tool, array $r, array $c, array $args): array
    {
        if (!self::available($r['id'])) throw new RuntimeException('Redes sociales no disponibles en esta conexión.');
        $site = $this->content->siteArg($r, $c, $args);
        $queue = $this->queue();
        if ($tool === 'list_social_accounts') {
            try { $this->siteActive($site); } catch (RuntimeException $e) { return []; }
            $out = [];
            foreach (\Modules\InstagramGallery\Models\InstagramConnection::getByTenant($site) as $a) {
                if (str_starts_with($a->instagram_user_id, 'draft-')) continue;
                $auto = $this->content->query('SELECT auto_propose FROM social_account_sites WHERE connection_id=? AND tenant_id=?', [$a->id, $site])[0]['auto_propose'] ?? 0;
                $out[] = ['account_id' => $a->id, 'instagram' => '@' . $a->username, 'instagram_ready' => $a->instagramReady(), 'facebook_page' => $a->facebook_page_name, 'facebook_ready' => $a->facebookReady(),
                    'shared' => $a->isShared(), 'minutes_between_posts' => $a->min_gap_minutes, 'prepares_new_articles' => (bool) $auto];
            }
            return $out;
        }
        if ($tool === 'list_social_posts') {
            $rows = isset($args['post_id']) ? $queue->forPost((int) $this->post($queue, $site, $args['post_id'])['id']) : $queue->all([$site], (string) ($args['view'] ?? 'pending'), 50);
            return array_map(static fn ($s) => ['id' => (int) $s['id'], 'post_id' => (int) $s['post_id'], 'network' => $s['network'], 'account' => '@' . $s['username'], 'locale' => $s['locale'], 'status' => $s['status'],
                'caption' => $s['caption'], 'scheduled_at_utc' => $s['scheduled_at'], 'published_at_utc' => $s['published_at'], 'url' => $s['permalink'], 'error' => $s['last_error'], 'source' => $s['source'],
                'collaborators' => \Modules\InstagramGallery\Services\SocialQueue::collaboratorsOf($s), 'collaborators_rejected' => self::rejectedCollaborators($s['last_error'] ?? null)], $rows);
        }
        $this->siteActive($site);
        $post = $this->post($queue, $site, $args['post_id']);
        $account = $this->account($site, $args['account_id']);
        $links = $queue->composer()->links($post);
        $locale = isset($links[$args['locale'] ?? '']) ? $args['locale'] : (string) array_key_first($links);
        return ['post_id' => (int) $post['id'], 'locales' => array_keys($links), 'locale' => $locale, 'link' => $links[$locale], 'headline' => $queue->composer()->text($post, $locale)['title'],
            'caption_instagram' => $queue->composer()->caption($post, 'instagram', $locale, (string) $account->hashtags_preset, $account->username),
            'caption_facebook' => $queue->composer()->caption($post, 'facebook', $locale, (string) $account->hashtags_preset),
            'images' => $queue->composer()->images($post, $locale),
            'problems' => array_filter(['instagram' => $queue->problem($post, $account, 'instagram'), 'facebook' => $queue->problem($post, $account, 'facebook')]),
            'existing' => array_map(static fn ($s) => ['id' => (int) $s['id'], 'network' => $s['network'], 'locale' => $s['locale'], 'status' => $s['status']], $queue->forPost((int) $post['id']))];
    }

    /**
     * Colaboradores que Meta no aceptó y se quitaron al publicar. El publicador deja la nota
     * «Publicado sin colaboradores (@a, @b): motivo» o «Publicado sin estos colaboradores (@a): motivo».
     * @return list<array{username:string,reason:string}>
     */
    public static function rejectedCollaborators(?string $note): array
    {
        if ($note === null || !preg_match('/^Publicado sin (?:estos )?colaboradores \(@([^)]*)\):\s*(.*)$/su', $note, $m)) return [];
        $reason = trim($m[2]);
        $out = [];
        foreach (preg_split('/,\s*@?/', $m[1]) as $u) if (($u = trim($u, " @")) !== '') $out[] = ['username' => $u, 'reason' => $reason];
        return $out;
    }

    public function plan(string $tool, array $r, array $c, array $args): array
    {
        if (!self::available($r['id'])) throw new RuntimeException('Redes sociales no disponibles en esta conexión.');
        $site = $this->content->siteArg($r, $c, $args);
        $this->siteActive($site);
        $queue = $this->queue();
        $composer = $queue->composer();
        if ($tool === 'approve_social_post') return $this->planApprove($queue, $site, $args);
        $post = $this->post($queue, $site, $args['post_id']);
        if ($tool === 'set_social_collaborators') return $this->planCollaborators($queue, $site, $post, $args);
        $account = $this->account($site, $args['account_id']);
        $networks = array_values(array_unique($args['networks']));
        if (!$networks || array_diff($networks, $composer::NETWORKS)) throw new RuntimeException('networks admite instagram y facebook.');
        $links = $composer->links($post);
        if (isset($args['locale']) && !isset($links[$args['locale']])) throw new RuntimeException('El artículo no existe en ese idioma. Disponibles: ' . implode(', ', array_keys($links)) . '.');
        $locale = $args['locale'] ?? (string) array_key_first($links);
        if (isset($args['scheduled_at']) && (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})$/', $args['scheduled_at']) || strtotime($args['scheduled_at']) === false)) throw new RuntimeException('scheduled_at debe ser ISO 8601 con zona horaria.');
        $captions = [];
        foreach ($networks as $network) {
            if ($why = $queue->problem($post, $account, $network)) throw new RuntimeException(ucfirst($network) . ': ' . $why);
            $captions[$network] = trim($args['caption_' . $network] ?? '') ?: $composer->caption($post, $network, $locale, (string) $account->hashtags_preset, $account->username);
            if ($why = $composer::captionProblem($network, $captions[$network])) throw new RuntimeException(ucfirst($network) . ': ' . $why);
            foreach ($queue->forPost((int) $post['id']) as $old) {
                if ((int) $old['connection_id'] === $account->id && $old['network'] === $network && $old['locale'] === $locale && in_array($old['status'], ['published', 'publishing', 'uncertain'], true)) throw new RuntimeException(ucfirst($network) . ': este artículo ya se publicó (o está sin confirmar) en esa cuenta e idioma.');
                if ($tool === 'propose_social_post' && (int) $old['connection_id'] === $account->id && $old['network'] === $network && $old['locale'] === $locale && $old['status'] === 'approved') throw new RuntimeException(ucfirst($network) . ': ya está aprobada y programada; proponer la devolvería a pendiente.');
            }
        }
        $images = [];
        if (in_array('instagram', $networks, true)) {
            $all = array_column($composer->images($post, $locale), 'url');
            $images = $args['images'] ?? array_slice($all, 0, 5);
            if (!$images || array_diff($images, $all)) throw new RuntimeException('Instagram necesita imágenes de este artículo (las de preview_social_post).');
        }
        $collaborators = [];
        if (in_array('instagram', $networks, true) && isset($args['collaborators'])) {
            try { $collaborators = $composer::collaborators($args['collaborators'], $account->username); } catch (\InvalidArgumentException $e) { throw new RuntimeException($e->getMessage()); }
        }
        return ['tool' => $tool, 'site_id' => $site, 'taxonomy' => [], 'source' => ['post_id' => (int) $post['id'], 'title' => $post['title'], 'status' => $post['status']],
            'fields' => ['collaborators' => $collaborators, 'account_id' => $account->id, 'account' => '@' . $account->username, 'facebook_page' => in_array('facebook', $networks, true) ? $account->facebook_page_name : null, 'networks' => $networks, 'locale' => $locale, 'link' => $links[$locale],
                'captions' => $captions, 'headline' => trim($args['headline'] ?? '') ?: $composer->text($post, $locale)['title'], 'images' => array_values($images), 'cover' => $args['cover'] ?? true, 'scheduled_at' => $args['scheduled_at'] ?? null],
            'result_status' => $tool === 'publish_social_post' ? 'live_social_post' : 'social_proposal'];
    }

    /** Aprobar (y programar) una publicación ya preparada, tal cual está. */
    private function planApprove(\Modules\InstagramGallery\Services\SocialQueue $queue, int $site, array $args): array
    {
        $row = $queue->find((int) $args['social_post_id']);
        if (!$row || (int) $row['tenant_id'] !== $site) throw new RuntimeException('Publicación no encontrada en este sitio.');
        if (!in_array($row['status'], ['proposed', 'failed'], true)) throw new RuntimeException('Esa publicación no está pendiente (estado «' . $row['status'] . '»): no se aprueba otra vez.');
        $account = $this->account($site, (int) $row['connection_id']);
        $post = $this->post($queue, $site, (int) $row['post_id']);
        if ($why = $queue->problem($post, $account, $row['network'])) throw new RuntimeException(ucfirst($row['network']) . ': ' . $why);
        if ($why = $queue->composer()::captionProblem($row['network'], (string) $row['caption'])) throw new RuntimeException(ucfirst($row['network']) . ': ' . $why);
        if (isset($args['publish_at']) && (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:\d{2})$/', $args['publish_at']) || strtotime($args['publish_at']) === false)) throw new RuntimeException('publish_at debe ser ISO 8601 con zona horaria.');
        if (isset($args['publish_at']) && strtotime($args['publish_at']) > time() + 180 * 86400) throw new RuntimeException('publish_at: como mucho, dentro de 180 días.');
        $slides = json_decode((string) ($row['slides'] ?? ''), true) ?: [];
        return ['tool' => 'approve_social_post', 'site_id' => $site, 'taxonomy' => [], 'source' => ['post_id' => (int) $post['id'], 'title' => $post['title'], 'status' => $post['status']],
            'fields' => ['social_post_id' => (int) $row['id'], 'network' => $row['network'], 'account' => '@' . $account->username, 'locale' => $row['locale'], 'status_before' => $row['status'],
                'caption' => $row['caption'], 'headline' => $row['headline'], 'slides' => array_values(array_column($slides, 'path')), 'link' => $row['link'],
                'collaborators' => \Modules\InstagramGallery\Services\SocialQueue::collaboratorsOf($row), 'publish_at' => $args['publish_at'] ?? null],
            'result_status' => 'live_social_post'];
    }

    /** Publicaciones de Instagram del artículo que aún no han salido y a las que se cambian los colaboradores. */
    private function planCollaborators(\Modules\InstagramGallery\Services\SocialQueue $queue, int $site, array $post, array $args): array
    {
        $rows = [];
        $account = null;
        foreach ($queue->forPost((int) $post['id']) as $s) {
            if ($s['network'] !== 'instagram' || !in_array($s['status'], ['proposed', 'approved', 'failed'], true) || (string) $s['remote_container'] !== '') continue;
            if (isset($args['account_id']) && (int) $s['connection_id'] !== (int) $args['account_id']) continue;
            if (isset($args['locale']) && $s['locale'] !== $args['locale']) continue;
            $acc = $this->account($site, (int) $s['connection_id']);
            $account ??= $acc;
            $rows[] = ['id' => (int) $s['id'], 'account' => '@' . $s['username'], 'locale' => $s['locale'], 'status' => $s['status'], 'scheduled_at_utc' => $s['scheduled_at'],
                'before' => \Modules\InstagramGallery\Services\SocialQueue::collaboratorsOf($s)];
        }
        if (!$rows) throw new RuntimeException('Este artículo no tiene ninguna publicación de Instagram pendiente o programada. Créala con propose_social_post o publish_social_post (admiten collaborators).');
        try { $list = $queue->composer()::collaborators($args['collaborators'], $account->username); } catch (\InvalidArgumentException $e) { throw new RuntimeException($e->getMessage()); }
        return ['tool' => 'set_social_collaborators', 'site_id' => $site, 'taxonomy' => [], 'source' => ['post_id' => (int) $post['id'], 'title' => $post['title'], 'status' => $post['status']],
            'fields' => ['social_post_ids' => array_column($rows, 'id'), 'publications' => $rows, 'collaborators' => $list], 'result_status' => 'social_collaborators'];
    }

    public function execute(array $plan, int $actor, ?array $auth, array $args): array
    {
        $tool = $plan['tool'];
        if (!$auth || !$this->content->actorActive($auth['resource']['id'], $actor, self::MAP[$tool])) throw new RuntimeException('Permiso de redes sociales revocado.');
        $current = $this->plan($tool, $auth['resource'], $auth['client'], $args);
        if (!hash_equals(Policy::fingerprint($plan), Policy::fingerprint($current))) throw new RuntimeException('El contenido ha cambiado. Solicita un plan nuevo.');
        $queue = $this->queue();
        $type = Policy::site($auth['resource']['id']) === null ? 'super_admin' : ($actor > 0 ? 'admin' : 'user');
        if ($tool === 'approve_social_post') {
            $row = $queue->approve((int) $plan['fields']['social_post_id'], abs($actor), $type, $plan['fields']['publish_at']);
            return ['site_id' => $plan['site_id'], 'post_id' => (int) $plan['source']['post_id'], 'social_posts' => [['social_post_id' => (int) $row['id'], 'network' => $row['network'], 'status' => $row['status'], 'scheduled_at_utc' => $row['scheduled_at']]],
                'next' => 'Saldrá a su hora o en cuanto le toque a la cuenta. Comprueba con list_social_posts (url, error, collaborators_rejected); no repitas la orden.'];
        }
        if ($tool === 'set_social_collaborators') {
            $out = [];
            foreach ($plan['fields']['social_post_ids'] as $id) {
                $row = $queue->setCollaborators((int) $id, $plan['fields']['collaborators']);
                $out[] = ['social_post_id' => (int) $row['id'], 'status' => $row['status'], 'collaborators' => \Modules\InstagramGallery\Services\SocialQueue::collaboratorsOf($row)];
            }
            return ['site_id' => $plan['site_id'], 'post_id' => (int) $plan['source']['post_id'], 'social_posts' => $out,
                'next' => 'Los colaboradores reciben la invitación cuando salga la publicación. Conviene avisarles: Instagram no siempre se lo notifica.'];
        }
        $f = $plan['fields'];
        $post = $this->post($queue, (int) $plan['site_id'], (int) $plan['source']['post_id']);
        $account = $this->account((int) $plan['site_id'], (int) $f['account_id']);
        $type = Policy::site($auth['resource']['id']) === null ? 'super_admin' : ($actor > 0 ? 'admin' : 'user');
        $out = [];
        foreach ($f['networks'] as $network) {
            $row = $queue->propose($post, $account, $network, ['locale' => $f['locale'], 'caption' => $f['captions'][$network], 'headline' => $f['headline'], 'images' => $f['images'], 'cover' => $f['cover'], 'scheduled_at' => $f['scheduled_at']] + ($network === 'instagram' ? ['collaborators' => $f['collaborators'] ?? []] : []),
                ['id' => abs($actor), 'type' => $type, 'source' => 'mcp']);
            if ($tool === 'publish_social_post') $row = $queue->approve((int) $row['id'], abs($actor), $type, $f['scheduled_at']);
            $out[] = ['social_post_id' => (int) $row['id'], 'network' => $network, 'status' => $row['status'], 'scheduled_at_utc' => $row['scheduled_at']];
        }
        return ['site_id' => $plan['site_id'], 'post_id' => (int) $post['id'], 'social_posts' => $out, 'next' => $tool === 'publish_social_post' ? 'Saldrá a su hora o en cuanto le toque a la cuenta. Comprueba con list_social_posts; no repitas la orden.' : 'Pendiente de aprobar en Social Publisher → Publicaciones.'];
    }
}
