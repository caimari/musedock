<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;
use PDO;

/** Plans contain only the authorized site's evidence; writes execute after normal approval. */
final class NewsActions
{
    public const TOOLS = ['set_news_item_status', 'extract_news_context', 'research_news_item', 'fetch_news_now', 'link_news_item_to_post', 'link_news_items_to_posts'];
    /** Solo cambian el estado interno de los avisos: no publican nada y son reversibles (casilla auto_approve_news_marks). */
    public const MARKS = ['set_news_item_status', 'link_news_item_to_post', 'link_news_items_to_posts'];
    public const BATCH_MAX = 50;
    /** Las solicitudes de marcar avisos caducan a las 24 h (el resto, a los 10 minutos). */
    public const TTL = 86400;
    /** Eventos de auditoría de la operación en curso: se registran al confirmarse (nunca si se deshace). */
    private static array $events = [];
    public function __construct(private Content $content) {}

    public static function discard(): void { self::$events = []; }
    public static function flush(Store $store, string $resource, int $actor, string $client, string $request): void
    {
        $events = self::$events; self::$events = [];
        foreach ($events as [$action, $detail]) {
            try { $store->event($resource, $action, $actor, ['client' => $client, 'request' => $request] + $detail); } catch (\Throwable $e) { error_log('MCP news event: ' . get_class($e)); }
        }
    }

    /** Valida los avisos que se enlazarán a un artículo (mismo medio, sin otro artículo ya enlazado). */
    public static function planIds(Content $content, array $r, array $c, int $site, array $ids, ?int $postId): array
    {
        if (!Policy::news($r['id']) || !Endpoint::installed($r['id'])) throw new RuntimeException('News Aggregator no disponible en esta conexión: news_item_ids no se puede usar.');
        if (!in_array(Policy::IMPORT, (array) ($c['scopes'] ?? []), true)) throw new RuntimeException('Enlazar avisos requiere el permiso de noticias de esta conexión.');
        $ids = array_values(array_unique(array_map('intval', $ids))); sort($ids);
        if (!$ids || count($ids) > self::BATCH_MAX) throw new RuntimeException('news_item_ids: de 1 a ' . self::BATCH_MAX . ' avisos.');
        foreach ($ids as $id) {
            $row = $content->query('SELECT id,created_post_id FROM news_aggregator_items WHERE id=? AND tenant_id=?', [$id, $site])[0] ?? null;
            if (!$row) throw new RuntimeException("El aviso {$id} no existe en este medio.");
            if ($row['created_post_id'] && (int) $row['created_post_id'] !== (int) $postId) throw new RuntimeException("El aviso {$id} ya está enlazado a otro artículo.");
        }
        return $ids;
    }

    /** Enlaza avisos con el artículo recién guardado, DENTRO de la transacción de quien lo guarda. */
    public static function linkIds(PDO $db, ?array $auth, Content $content, int $actor, int $site, int $postId, array $ids): void
    {
        if ($auth && (!Policy::allows($auth['client'], $auth['grant'], Policy::IMPORT) || !$content->actorActive($auth['resource']['id'], $actor, Policy::IMPORT))) throw new RuntimeException('Permiso de noticias revocado.');
        foreach ($ids as $id) {
            $q = $db->prepare('SELECT status FROM news_aggregator_items WHERE id=? AND tenant_id=?'); $q->execute([$id, $site]);
            $from = $q->fetchColumn();
            if ($from === false) throw new RuntimeException("El aviso {$id} no existe en este medio.");
            $u = $db->prepare("UPDATE news_aggregator_items SET status='used', created_post_id=? WHERE id=? AND tenant_id=? AND (created_post_id IS NULL OR created_post_id=?)");
            $u->execute([$postId, $id, $site, $postId]);
            if ($u->rowCount() !== 1) throw new RuntimeException("El aviso {$id} ya está enlazado a otro artículo.");
            self::$events[] = ['news_item.linked', ['item_id' => (int) $id, 'post_id' => $postId, 'from' => $from, 'via' => 'news_item_ids']];
        }
    }

    public static function load(): void
    {
        static $registered = false;
        if ($registered) return;
        $base = rtrim((string) \Screenart\Musedock\Env::get('PRIVATE_PLUGINS_PATH', dirname(APP_ROOT) . '/private-plugins'), '/') . '/tenant-shared/news-aggregator/';
        spl_autoload_register(function ($class) use ($base) {
            foreach (['NewsAggregator\\Models\\' => 'models/', 'NewsAggregator\\Services\\' => 'services/'] as $prefix => $directory) {
                if (str_starts_with($class, $prefix)) {
                    $file = $base . $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
                    if (is_file($file)) require_once $file;
                    return;
                }
            }
        });
        $registered = true;
    }

    public static function description(string $tool): string
    {
        return match ($tool) {
            'set_news_item_status' => 'Marca el aviso rejected, used (idea usada) o pending; admite nota editorial. Para deshacer: status pending sobre un aviso used lo deja pendiente y le quita también el artículo enlazado (created_post_id). Con la casilla de marcar avisos activa en el acceso, el cambio es inmediato.',
            'extract_news_context' => 'Extrae contexto de las URLs del aviso con UrlGuard; reutiliza la caché existente.',
            'research_news_item' => 'Busca documentación con las APIs configuradas del medio; reutiliza resultados guardados. Sin generación IA.',
            'fetch_news_now' => 'Captura fuentes activas del medio, o una source_id concreta. Mínimo cinco minutos entre capturas manuales. No reescribe, aprueba ni publica.',
            'link_news_item_to_post' => 'Enlaza el aviso con un artículo propio del mismo medio y marca la idea used.',
            'link_news_items_to_posts' => 'LOTE: enlaza hasta 50 avisos con sus artículos (links: [{item_id, post_id}], varios avisos pueden apuntar al mismo post) y, opcionalmente, descarta otros (reject: [{item_id, note}]), todo en UNA sola solicitud y un solo plan que lista cada aviso con su estado actual y el nuevo. Cada aviso se valida y se aplica por separado: si uno falla (otro medio, ya enlazado a otro artículo, no existe) el resto se aplica igualmente; devuelve ok / ya_estaba / error con motivo por aviso. Repetir el mismo lote no cambia nada. Si el acceso tiene activa «Aprobar automáticamente: marcar avisos de noticias», el cambio es inmediato; si no, cuenta como una sola aprobación. Tras crear artículos a partir de avisos, enlázalos todos aquí en una sola llamada (o pásalos en news_item_ids al crear).',
        };
    }

    public function plan(string $tool, array $r, array $c, array $args): array
    {
        if (!Policy::news($r['id']) || !Endpoint::installed($r['id'])) throw new RuntimeException('News Aggregator no disponible.');
        $site = $this->content->siteArg($r, $c, $args);
        $source = null; $fields = [];
        if ($tool === 'link_news_items_to_posts') return $this->planBatch($r, $c, $site, $args);
        if ($tool === 'fetch_news_now') {
            $sql = 'SELECT id,tenant_id,enabled FROM news_aggregator_sources WHERE tenant_id=?'; $params = [$site];
            if (isset($args['source_id'])) { $sql .= ' AND id=?'; $params[] = $args['source_id']; }
            $sql .= ' ORDER BY id';
            $source = array_values(array_filter($this->content->query($sql, $params), fn($s) => !empty($s['enabled'])));
            if (!$source) throw new RuntimeException('Fuente no disponible o desactivada en este medio.');
            $fields['minimum_interval_minutes'] = 5;
        } else {
            $source = $this->content->query('SELECT id,tenant_id,status,created_post_id,editorial_note,source_context,research_context FROM news_aggregator_items WHERE id=? AND tenant_id=?', [$args['item_id'], $site])[0] ?? null;
            if (!$source) throw new RuntimeException('Aviso no disponible en este medio.');
            if ($tool === 'set_news_item_status') {
                if (!in_array($args['status'], ['rejected', 'used', 'pending'], true)) throw new RuntimeException('Estado no válido.');
                $fields = ['status' => $args['status']];
                // Deshacer: al volver a pending se suelta también el artículo enlazado.
                if ($args['status'] === 'pending') $fields['created_post_id'] = null;
                if (isset($args['note'])) $fields['editorial_note'] = \Screenart\Musedock\SafeHtml::plain($args['note']);
            } elseif ($tool === 'link_news_item_to_post') {
                $post = $this->content->post($r, $c, $args['post_id']);
                if ((int) $post['tenant_id'] !== $site) throw new RuntimeException('El artículo pertenece a otro medio.');
                if ($source['created_post_id'] && (int) $source['created_post_id'] !== (int) $post['id']) throw new RuntimeException('La idea ya tiene otro artículo.');
                $fields = ['status' => 'used', 'created_post_id' => (int) $post['id']];
            }
        }
        return ['tool' => $tool, 'site_id' => $site, 'source' => $source, 'fields' => $fields, 'taxonomy' => [], 'result_status' => 'evidence_only'];
    }

    public function execute(array $plan, int $actor, ?array $auth, array $args): array
    {
        if (!$auth || !$this->content->actorActive($auth['resource']['id'], $actor, Policy::IMPORT)) throw new RuntimeException('Permiso de noticias revocado.');
        $db = $this->content->db; $site = (int) $plan['site_id']; $tool = $plan['tool'];
        if ($tool === 'link_news_items_to_posts') return $this->executeBatch($plan, $auth, $args);
        self::load();
        $db->beginTransaction();
        try {
            $current = $this->plan($tool, $auth['resource'], $auth['client'], $args);
            if (!hash_equals(Policy::fingerprint($plan), Policy::fingerprint($current))) throw new RuntimeException('El aviso ha cambiado. Solicita un plan nuevo.');
            if ($tool === 'fetch_news_now') {
                $mysql = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
                $db->prepare($mysql ? 'INSERT IGNORE INTO news_aggregator_settings(tenant_id) VALUES(?)' : 'INSERT INTO news_aggregator_settings(tenant_id) VALUES(?) ON CONFLICT(tenant_id) DO NOTHING')->execute([$site]);
                $q = $db->prepare('UPDATE news_aggregator_settings SET last_manual_fetch_at=CURRENT_TIMESTAMP WHERE tenant_id=? AND (last_manual_fetch_at IS NULL OR last_manual_fetch_at < ' . ($mysql ? 'DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 5 MINUTE)' : "CURRENT_TIMESTAMP - INTERVAL '5 minutes'") . ')');
                $q->execute([$site]);
                if ($q->rowCount() !== 1) throw new RuntimeException('Espera cinco minutos entre capturas manuales del medio.');
                // Commit the reservation before external I/O; failed fetches also consume the interval.
                $db->commit();
                $results = [];
                foreach ($plan['source'] as $source) {
                    $q = $db->prepare('SELECT * FROM news_aggregator_sources WHERE id=? AND tenant_id=? AND enabled=' . ($mysql ? '1' : 'TRUE'));
                    $q->execute([$source['id'], $site]);
                    if (!Endpoint::tenantPluginActive($site)) throw new RuntimeException('Plugin desactivado.');
                    if ($row = $q->fetch(PDO::FETCH_OBJ)) $results[] = ['source_id' => (int) $row->id] + \NewsAggregator\Services\FetcherFactory::fetch($site, $row);
                }
                return ['site_id' => $site, 'sources' => $results, 'rewritten' => 0, 'published' => 0];
            }
            if (in_array($tool, ['set_news_item_status', 'link_news_item_to_post'], true)) {
                $fields = $plan['fields'];
                $q = $db->prepare('UPDATE news_aggregator_items SET ' . implode(',', array_map(fn($k) => $k . '=?', array_keys($fields))) . ' WHERE id=? AND tenant_id=?');
                $q->execute([...array_values($fields), $args['item_id'], $site]);
                $result = ['item_id' => $args['item_id'], 'site_id' => $site] + $fields;
                $from = $plan['source']['status'] ?? null;
                self::$events[] = $tool === 'link_news_item_to_post'
                    ? ['news_item.linked', ['item_id' => (int) $args['item_id'], 'post_id' => (int) $fields['created_post_id'], 'from' => $from]]
                    : ['news_item.status_changed', ['item_id' => (int) $args['item_id'], 'from' => $from, 'to' => $fields['status']]];
            } else {
                $service = new \NewsAggregator\Services\NewsEvidence($site);
                $result = $tool === 'extract_news_context' ? $service->extractContext($args['item_id']) : $service->research($args['item_id']);
                $result += ['item_id' => $args['item_id'], 'site_id' => $site];
            }
            $db->commit();
            return $result;
        } catch (\Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    /** Plan del lote: lista cada aviso con su estado actual y el nuevo. No lanza por un aviso concreto: lo marca como error. */
    private function planBatch(array $r, array $c, int $site, array $args): array
    {
        $links = array_values((array) ($args['links'] ?? [])); $reject = array_values((array) ($args['reject'] ?? []));
        if (!$links && !$reject) throw new RuntimeException('Indica al menos un aviso en links o reject.');
        if (count($links) > self::BATCH_MAX || count($reject) > self::BATCH_MAX) throw new RuntimeException('Máximo ' . self::BATCH_MAX . ' avisos por lista.');
        $seen = []; $preview = []; $posts = [];
        foreach ($links as $l) {
            $item = (int) $l['item_id']; $postId = (int) $l['post_id'];
            if (isset($seen[$item])) throw new RuntimeException("El aviso {$item} está repetido en el lote."); $seen[$item] = true;
            $row = $this->content->query('SELECT id,status,created_post_id FROM news_aggregator_items WHERE id=? AND tenant_id=?', [$item, $site])[0] ?? null;
            $e = ['item_id' => $item, 'action' => 'link', 'post_id' => $postId, 'current_status' => $row['status'] ?? null, 'current_post_id' => isset($row['created_post_id']) ? (int) $row['created_post_id'] : null, 'new_status' => 'used', 'result' => 'ok'];
            if (!$row) { $e['result'] = 'error'; $e['reason'] = 'El aviso no existe en este medio.'; }
            else {
                if (!array_key_exists($postId, $posts)) {
                    try { $posts[$postId] = $this->content->post($r, $c, $postId); } catch (\Throwable $ex) { $posts[$postId] = null; }
                }
                $post = $posts[$postId];
                if (!$post) { $e['result'] = 'error'; $e['reason'] = 'El artículo no está disponible para esta conexión.'; }
                elseif ((int) $post['tenant_id'] !== $site) { $e['result'] = 'error'; $e['reason'] = 'El artículo pertenece a otro medio.'; }
                elseif ($row['created_post_id'] && (int) $row['created_post_id'] !== $postId) { $e['result'] = 'error'; $e['reason'] = 'El aviso ya está enlazado a otro artículo (' . (int) $row['created_post_id'] . ').'; }
                elseif ($row['status'] === 'used' && (int) $row['created_post_id'] === $postId) $e['result'] = 'ya_estaba';
            }
            $preview[] = $e;
        }
        foreach ($reject as $x) {
            $item = (int) $x['item_id'];
            if (isset($seen[$item])) throw new RuntimeException("El aviso {$item} está repetido en el lote."); $seen[$item] = true;
            $row = $this->content->query('SELECT id,status,created_post_id FROM news_aggregator_items WHERE id=? AND tenant_id=?', [$item, $site])[0] ?? null;
            $e = ['item_id' => $item, 'action' => 'reject', 'current_status' => $row['status'] ?? null, 'current_post_id' => isset($row['created_post_id']) ? (int) $row['created_post_id'] : null, 'new_status' => 'rejected', 'result' => 'ok'];
            if (!$row) { $e['result'] = 'error'; $e['reason'] = 'El aviso no existe en este medio.'; }
            elseif ($row['created_post_id']) { $e['result'] = 'error'; $e['reason'] = 'El aviso tiene un artículo enlazado: devuélvelo a pending con set_news_item_status antes de descartarlo.'; }
            elseif ($row['status'] === 'rejected') $e['result'] = 'ya_estaba';
            $preview[] = $e;
        }
        $plan = ['tool' => 'link_news_items_to_posts', 'site_id' => $site, 'links' => array_map(fn($l) => ['item_id' => (int) $l['item_id'], 'post_id' => (int) $l['post_id']], $links),
            'reject' => array_map(fn($x) => ['item_id' => (int) $x['item_id']] + (isset($x['note']) ? ['note' => \Screenart\Musedock\SafeHtml::plain((string) $x['note'])] : []), $reject),
            'source' => null, 'fields' => [], 'taxonomy' => [], 'result_status' => 'evidence_only'];
        // El resumen por aviso es informativo y NO entra en la huella: cada aviso se vuelve a validar al ejecutar.
        $plan['news_preview'] = $preview;
        $plan['summary'] = ['total' => count($preview), 'ok' => count(array_filter($preview, fn($e) => $e['result'] === 'ok')), 'ya_estaba' => count(array_filter($preview, fn($e) => $e['result'] === 'ya_estaba')), 'error' => count(array_filter($preview, fn($e) => $e['result'] === 'error'))];
        return $plan;
    }

    /** Cada aviso en su propia transacción: un fallo no impide aplicar el resto. */
    private function executeBatch(array $plan, array $auth, array $args): array
    {
        $db = $this->content->db; $site = (int) $plan['site_id'];
        $notes = []; foreach ($plan['reject'] as $x) $notes[(int) $x['item_id']] = $x['note'] ?? null;
        $fresh = $this->planBatch($auth['resource'], $auth['client'], $site, $args);
        $results = []; $count = ['ok' => 0, 'ya_estaba' => 0, 'error' => 0];
        foreach ($fresh['news_preview'] as $e) {
            $out = ['item_id' => $e['item_id'], 'result' => $e['result']] + (isset($e['reason']) ? ['reason' => $e['reason']] : []);
            if ($e['result'] === 'ok') {
                $db->beginTransaction();
                try {
                    if ($e['action'] === 'link') {
                        $u = $db->prepare("UPDATE news_aggregator_items SET status='used', created_post_id=? WHERE id=? AND tenant_id=? AND (created_post_id IS NULL OR created_post_id=?)");
                        $u->execute([$e['post_id'], $e['item_id'], $site, $e['post_id']]);
                    } else {
                        $note = $notes[$e['item_id']] ?? null;
                        $u = $db->prepare("UPDATE news_aggregator_items SET status='rejected'" . ($note !== null ? ', editorial_note=?' : '') . ' WHERE id=? AND tenant_id=? AND created_post_id IS NULL');
                        $u->execute($note !== null ? [$note, $e['item_id'], $site] : [$e['item_id'], $site]);
                    }
                    if ($u->rowCount() !== 1) throw new RuntimeException('El aviso cambió mientras se ejecutaba el lote.');
                    $db->commit();
                    self::$events[] = $e['action'] === 'link'
                        ? ['news_item.linked', ['item_id' => $e['item_id'], 'post_id' => $e['post_id'], 'from' => $e['current_status'], 'via' => 'batch']]
                        : ['news_item.status_changed', ['item_id' => $e['item_id'], 'from' => $e['current_status'], 'to' => 'rejected', 'via' => 'batch']];
                } catch (\Throwable $ex) {
                    if ($db->inTransaction()) $db->rollBack();
                    $out = ['item_id' => $e['item_id'], 'result' => 'error', 'reason' => $ex instanceof RuntimeException ? $ex->getMessage() : 'No se pudo actualizar el aviso.'];
                }
            }
            $count[$out['result']]++; $results[] = $out;
        }
        return ['site_id' => $site, 'total' => count($results)] + $count + ['results' => $results];
    }
}
