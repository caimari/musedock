<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use PDO;
use RuntimeException;
use Screenart\Musedock\Services\IntegrationRegistry;

/** Site-owned instructions, with optional generic extension providers. */
final class SiteInstructions
{
    public function __construct(private PDO $db) {}
    public function available(): bool
    {
        try {$this->db->query('SELECT site_id FROM mcp_site_instructions LIMIT 0');return true;}
        catch (\PDOException $e) {return false;}
    }
    public function own(int $site): array
    {
        if (!$this->available()) return ['site_id'=>$site,'enabled'=>0,'body'=>'','updated_at'=>null];
        $q=$this->db->prepare('SELECT * FROM mcp_site_instructions WHERE site_id=?');$q->execute([$site]);
        return $q->fetch(PDO::FETCH_ASSOC)?:['site_id'=>$site,'enabled'=>0,'body'=>'','updated_at'=>null];
    }
    /** The editable site comes exclusively from the authenticated panel context. */
    public function saveForPanel(int $panelSite,array $post,int $actor): void
    {
        if (isset($post['site_id']) && (string)$post['site_id']!==(string)$panelSite) throw new RuntimeException('mcp_instructions.forbidden');
        $body=$post['body']??'';
        if (!is_string($body)||mb_strlen($body)>200000) throw new RuntimeException('mcp_instructions.too_long');
        $mysql=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql';
        $sql='INSERT INTO mcp_site_instructions(site_id,enabled,body,updated_at,updated_by) VALUES(?,?,?,CURRENT_TIMESTAMP,?) ';
        $sql.=$mysql?'ON DUPLICATE KEY UPDATE enabled=VALUES(enabled),body=VALUES(body),updated_at=CURRENT_TIMESTAMP,updated_by=VALUES(updated_by)':'ON CONFLICT(site_id) DO UPDATE SET enabled=excluded.enabled,body=excluded.body,updated_at=CURRENT_TIMESTAMP,updated_by=excluded.updated_by';
        $this->db->prepare($sql)->execute([$panelSite,(int)!empty($post['enabled']),$body,$actor]);
    }
    public function layers(int $site): array
    {
        IntegrationRegistry::defineType('mcp.instructions','Instruction layers for an authorized site',['blocks']);
        $layers=[];
        foreach(IntegrationRegistry::providers('mcp.instructions') as $id=>$provider) {
            foreach(($provider['blocks'])($site) as $block) {
                if (!is_array($block)||!is_string($block['body']??null)||trim($block['body'])==='')continue;
                $layers[]=['source'=>(string)($block['source']??$id),'title'=>(string)($block['title']??$id),'body'=>$block['body'],'updated_at'=>$block['updated_at']??null];
            }
        }
        $own=$this->own($site);
        if (!empty($own['enabled']) && trim($own['body'])!=='') $layers[]=['source'=>'site','title'=>'site:'.$site,'body'=>$own['body'],'updated_at'=>$own['updated_at']];
        return $layers;
    }
    public function hasAuthorized(Content $content,array $auth): bool
    {
        $sites=array_map('intval',$content->sites($auth['resource'],$auth['client']));
        foreach($this->candidates($sites) as $site) if($this->layers($site))return true;
        return false;
    }
    /**
     * Sitios que pueden tener instrucciones, preguntando por todos a la vez. Un proveedor puede ofrecer
     * 'sites' (fn(int[] $ids): int[]) para no consultarle sitio a sitio; si no lo ofrece, se miran todos.
     */
    private function candidates(array $sites): array
    {
        if (!$sites) return [];
        IntegrationRegistry::defineType('mcp.instructions','Instruction layers for an authorized site',['blocks']);
        $found=[];
        if ($this->available()) {
            $q=$this->db->prepare("SELECT site_id FROM mcp_site_instructions WHERE enabled=1 AND body<>'' AND site_id IN (".implode(',',array_fill(0,count($sites),'?')).')');
            $q->execute($sites);$found=$q->fetchAll(PDO::FETCH_COLUMN);
        }
        foreach(IntegrationRegistry::providers('mcp.instructions') as $provider) {
            if (!is_callable($provider['sites']??null)) return $sites;
            $found=array_merge($found,($provider['sites'])($sites));
        }
        return array_values(array_intersect($sites,array_map('intval',$found)));
    }
    public function read(Content $content,array $auth,array $args): array
    {
        // Never consult providers or the site table until authorization succeeds.
        $site=$content->siteArg($auth['resource'],$auth['client'],$args);
        return ['site_id'=>$site,'layers'=>$this->layers($site),'precedence'=>'Si dos instrucciones chocan, manda la más concreta (sitio > grupo).','precedence_en'=>'If two instructions conflict, the more specific instruction takes precedence (site > group).'];
    }
}
