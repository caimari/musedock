<?php

namespace Screenart\Musedock\Services;

use PDO;
use Screenart\Musedock\Database;

/**
 * «Fuentes y notas» de un artículo: referencias privadas (mensaje de MuseRelay, enlaces consultados, citas originales,
 * créditos). Vive en blog_post_sources, aparte del artículo, para que NUNCA pueda salir en la web, el RSS o el sitemap.
 * Se conserva mientras exista el artículo; solo se limpian sola las de borradores abandonados (90 días sin tocar).
 */
final class PostSources
{
    public const MAX = 20000;
    public const ABANDONED_DAYS = 90;

    public static function label(string $key,array $replace=[]): string
    {
        return function_exists('__')?__('post_sources.'.$key,$replace):'post_sources.'.$key;
    }

    public static function available(?PDO $db = null): bool
    {
        try {
            ($db ?? Database::connect())->query('SELECT 1 FROM blog_post_sources LIMIT 0');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function find(int $postId, ?PDO $db = null): ?array
    {
        $q = ($db ?? Database::connect())->prepare('SELECT notes, pending_checks, updated_at, updated_by, updated_via FROM blog_post_sources WHERE post_id = ?');
        $q->execute([$postId]);
        $row=$q->fetch(PDO::FETCH_ASSOC)?:null;
        if($row)$row['pending_checks']=in_array($row['pending_checks'],[true,1,'1','t','true'],true);
        return $row;
    }

    /** Omitted pendingChecks preserves the current flag. Empty notes can still carry pending checks. */
    public static function save(int $postId, string $notes, ?int $by, string $via = 'panel', ?PDO $db = null, ?bool $pendingChecks = null, bool $copyProvenance = false): int
    {
        $db=$db??Database::connect();
        $notes=trim(str_replace(["\r\n","\r","\0"],["\n","\n",''],$notes));
        $old=self::find($postId,$db);
        $limit=max(self::MAX,mb_strlen($old['notes']??''));
        if(!$copyProvenance&&mb_strlen($notes)>$limit)throw new \InvalidArgumentException('post_sources.too_long');
        $pending=$pendingChecks??($old['pending_checks']??false);
        if($notes===''&&!$pending){
            $db->prepare('DELETE FROM blog_post_sources WHERE post_id=?'.($pendingChecks===null?' AND pending_checks=FALSE':''))->execute([$postId]);return 0;
        }
        $mysql=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
        $sql='INSERT INTO blog_post_sources(notes,updated_at,updated_by,updated_via,post_id,pending_checks) VALUES(?,?,?,?,?,?) ';
        $sql.=$mysql?'ON DUPLICATE KEY UPDATE notes=VALUES(notes),updated_at=VALUES(updated_at),updated_by=VALUES(updated_by),updated_via=VALUES(updated_via)':'ON CONFLICT(post_id) DO UPDATE SET notes=excluded.notes,updated_at=excluded.updated_at,updated_by=excluded.updated_by,updated_via=excluded.updated_via';
        if($pendingChecks!==null)$sql.=$mysql?',pending_checks=VALUES(pending_checks)':',pending_checks=excluded.pending_checks';
        $q=$db->prepare($sql);
        foreach([$notes,time(),$by,$via,$postId] as $i=>$value)$q->bindValue($i+1,$value,$value===null?PDO::PARAM_NULL:(is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR));
        $q->bindValue(6,$pending,PDO::PARAM_BOOL);$q->execute();return mb_strlen($notes);
    }

    /** Public extension service. The caller must authorize reading the source and writing the destination. */
    public static function copy(int $sourceId,int $sourceSite,int $targetId,int $targetSite,?int $actor,string $via='panel',?PDO $db=null): bool
    {
        $db=$db??Database::connect();if(!self::available($db))return false;
        $q=$db->prepare('SELECT id FROM blog_posts WHERE id=? AND COALESCE(tenant_id,0)=? AND deleted_at IS NULL');
        foreach([[$sourceId,$sourceSite],[$targetId,$targetSite]] as $pair){$q->bindValue(1,$pair[0],PDO::PARAM_INT);$q->bindValue(2,$pair[1],PDO::PARAM_INT);$q->execute();if(!$q->fetchColumn())throw new \RuntimeException('post_sources.forbidden');}
        $source=self::find($sourceId,$db);if(!$source)return false;
        $q=$db->prepare('SELECT name FROM tenants WHERE id=?');$q->execute([$sourceSite]);$name=$q->fetchColumn()?:('site:'.$sourceSite);
        $line=function_exists('__')?__('post_sources.copied',['id'=>$sourceId,'site'=>$name,'date'=>gmdate('Y-m-d H:i:s').' UTC']):'Copiada del artículo '.$sourceId.' de '.$name.' el '.gmdate('Y-m-d H:i:s').' UTC';
        // Never truncate private source notes to fit the provenance line.
        $notes=$line."\n\n".$source['notes'];
        self::save($targetId,$notes,$actor,$via,$db,$source['pending_checks'],true);return true;
    }

    /**
     * Limpieza diaria: fichas de artículos que ya no existen y de borradores abandonados (ni el borrador ni la ficha se
     * han tocado en ABANDONED_DAYS días). El artículo nunca se toca.
     * @return array{orphans:int,abandoned:int}
     */
    public static function cleanup(bool $dryRun = false, ?PDO $db = null, ?int $now = null): array
    {
        $db = $db ?? Database::connect();
        $limit = ($now ?? time()) - self::ABANDONED_DAYS * 86400;
        $where = [
            'orphans' => ['NOT EXISTS (SELECT 1 FROM blog_posts p WHERE p.id = blog_post_sources.post_id)', []],
            'abandoned' => ["updated_at < ? AND EXISTS (SELECT 1 FROM blog_posts p WHERE p.id = blog_post_sources.post_id AND p.status = 'draft' AND p.updated_at < ?)", [$limit, date('Y-m-d H:i:s', $limit)]],
        ];
        $out = [];
        foreach ($where as $name => [$sql, $args]) {
            $q = $db->prepare(($dryRun ? 'SELECT COUNT(*) FROM' : 'DELETE FROM') . ' blog_post_sources WHERE ' . $sql);
            $q->execute($args);
            $out[$name] = $dryRun ? (int) $q->fetchColumn() : $q->rowCount();
        }
        return $out;
    }

    /** Guardado desde la tarjeta del editor (JSON). El llamante ya comprobó permisos y que el artículo es del sitio. */
    public static function handle(int $postId, int $actorId): never
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !self::available()) {
                throw new \RuntimeException('post_sources.unavailable');
            }
            $pending=array_key_exists('pending_checks',$_POST)?filter_var($_POST['pending_checks'],FILTER_VALIDATE_BOOLEAN):null;
            $n = self::save($postId, (string) ($_POST['notes'] ?? ''), abs($actorId) ?: null,'panel',null,$pending);
            echo json_encode(['success' => true, 'message' => __(self::find($postId)!==null ? 'post_sources.saved' : 'post_sources.empty')]);
        } catch (\Throwable $e) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => __($e instanceof \InvalidArgumentException ? $e->getMessage() : 'post_sources.error')]);
        }
        exit;
    }
}
