<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;
use Screenart\Musedock\Services\Editorial\EditorialService;

/** Direct MCP adapter: all writes remain plans executed by the existing approval queue. */
final class Editorial
{
    public const MAP=[
        'list_pages'=>Policy::PAGES_READ,'get_page_details'=>Policy::PAGES_READ,'get_page_revisions'=>Policy::PAGES_READ,
        'create_page'=>Policy::PAGES_EDIT,'update_page'=>Policy::PAGES_EDIT,'publish_page'=>Policy::PAGES_PUBLISH,'unpublish_page'=>Policy::PAGES_PUBLISH,'archive_page'=>Policy::PAGES_ARCHIVE,
        'list_collections'=>Policy::COLLECTIONS_READ,'get_collection'=>Policy::COLLECTIONS_READ,'list_collection_chapters'=>Policy::COLLECTIONS_READ,'get_collection_revisions'=>Policy::COLLECTIONS_READ,
        'create_collection'=>Policy::COLLECTIONS_EDIT,'update_collection'=>Policy::COLLECTIONS_EDIT,'publish_collection'=>Policy::COLLECTIONS_PUBLISH,'unpublish_collection'=>Policy::COLLECTIONS_PUBLISH,'archive_collection'=>Policy::COLLECTIONS_ARCHIVE,
        'add_collection_chapter'=>Policy::COLLECTIONS_EDIT,'update_collection_chapter'=>Policy::COLLECTIONS_EDIT,'remove_collection_chapter'=>Policy::COLLECTIONS_EDIT,'reorder_collection_chapters'=>Policy::COLLECTIONS_EDIT,
    ];
    public function __construct(private Content $content) {}
    public static function kind(string $tool): string { return str_contains($tool,'collection')?'collection':'page'; }
    public static function action(string $tool): string
    {
        return match(true){str_starts_with($tool,'add_')=>'add_chapter',str_starts_with($tool,'remove_')=>'remove_chapter',str_starts_with($tool,'reorder_')=>'reorder',$tool==='update_collection_chapter'=>'update_chapter',default=>explode('_',$tool)[0]};
    }
    public static function readOnly(string $tool): bool { return isset(self::MAP[$tool])&&(str_starts_with($tool,'list_')||str_starts_with($tool,'get_')); }
    public static function schema(string $tool): array
    {
        $p=['site_id'=>['type'=>'integer','minimum'=>0]];$read=self::readOnly($tool);$action=self::action($tool);$kind=self::kind($tool);
        if(!str_starts_with($tool,'list_')||$tool==='list_collection_chapters'){
            if($action!=='create')$p['id']=['type'=>'integer','minimum'=>1];
        }
        if(str_starts_with($tool,'list_')){$p['status']=['type'=>'string','enum'=>['draft','published','trash']];$p['limit']=['type'=>'integer','minimum'=>1,'maximum'=>100];$p['offset']=['type'=>'integer','minimum'=>0];}
        if(!$read){
            $p['idempotency_key']=['type'=>'string','minLength'=>8,'maxLength'=>128,'description'=>'Clave estable por operación; repetirla no crea duplicados.'];
            if($action!=='create')$p['expected_revision']=['type'=>'string','maxLength'=>64];
            if(in_array($action,['create','update'],true)){
                $fields=$kind==='page'?['title','slug','content','visibility','status','base_locale','slider_image','seo_title','seo_description','seo_image','seo_keywords','robots_directive','twitter_title','twitter_description','twitter_image']:['title','slug','summary','introduction','cover_image','visibility','status','seo_title','seo_description','level','duration','locale','editor_name','robots'];
                foreach($fields as $f)$p[$f]=['type'=>'string'];
                foreach($kind==='page'?['show_slider','hide_title']:['show_hero','show_navigation'] as $f)$p[$f]=['type'=>'boolean'];
            }
            if(in_array($action,['add_chapter','update_chapter','remove_chapter'],true))$p['post_id']=['type'=>'integer','minimum'=>1];
            if(in_array($action,['add_chapter','update_chapter'],true)){
                if($action==='add_chapter')$p['position']=['type'=>'integer','minimum'=>1];foreach(['chapter_number','display_title','chapter_summary'] as $f)$p[$f]=['type'=>'string'];$p['chapter_status']=['type'=>'string','enum'=>['draft','published','future']];
            }
            if($action==='reorder')$p['post_ids']=['type'=>'array','items'=>['type'=>'integer','minimum'=>1],'maxItems'=>500];
        }
        return $p;
    }
    public static function required(string $tool): array
    {
        $required=[];$a=self::action($tool);
        if((!str_starts_with($tool,'list_')||$tool==='list_collection_chapters')&&$a!=='create')$required[]='id';
        if(!self::readOnly($tool)){
            $required[]='idempotency_key';if($a==='create')$required=array_merge($required,['title','slug']);else $required[]='expected_revision';
            if(in_array($a,['add_chapter','update_chapter','remove_chapter'],true))$required[]='post_id';if($a==='reorder')$required[]='post_ids';
        }return $required;
    }
    public function read(string $tool,array $r,array $c,array $args): array
    {
        $site=$this->content->siteArg($r,$c,$args);$s=new EditorialService($this->content->db);$kind=self::kind($tool);$id=(int)($args['id']??0);
        if($tool==='list_collection_chapters')return ['chapters'=>$s->chapters($site,$id)];
        if(str_ends_with($tool,'revisions'))return ['revisions'=>$s->revisions($kind,$site,$id)];
        if(str_starts_with($tool,'list_'))return ['items'=>$s->listing($kind,$site,$args['limit']??20,$args['offset']??0,$args['status']??null)];
        $row=$s->get($kind,$site,$id);$result=[$kind=>$row,'public_url'=>$s->baseUrl($site).$s->path($kind,$site,$row),'public'=>$s->isPublic($row)];
        if($kind==='collection'){$result['chapters']=$s->chapters($site,$id);$result['public_chapters']=$s->chapters($site,$id,true);$result['next_position']=count($result['chapters'])+1;}
        return $result;
    }
    public function plan(string $tool,array $r,array $c,array $args): array
    {
        $site=$this->content->siteArg($r,$c,$args);$s=new EditorialService($this->content->db);
        $data=$s->plan(self::kind($tool),self::action($tool),$site,$args);
        return ['tool'=>$tool,'site_id'=>$site,'editorial'=>$data,'request_key'=>'mcp:'.hash('sha256',$r['id'].':'.$c['id'].':'.$tool.':'.$args['idempotency_key'])];
    }
    public function execute(array $plan,int $actor,?array $auth,array $args): array
    {
        if(!$auth)throw new RuntimeException('Contexto de aprobación obligatorio.');
        $tool=$plan['tool'];$this->content->assertSite($auth['resource'],$auth['client'],$plan['site_id']);
        if(!$this->content->actorActive($auth['resource']['id'],$actor,self::MAP[$tool]))throw new RuntimeException('Permiso editorial revocado.');
        $s=new EditorialService($this->content->db);
        // A committed receipt is recovered without replaying a mutation after a lost queue checkpoint.
        $receipt=$s->rows('SELECT result,fingerprint FROM editorial_receipts WHERE site_id=? AND request_key=?',[$plan['site_id'],$plan['request_key']])[0]??null;
        if($receipt){if(!hash_equals($receipt['fingerprint'],hash('sha256',json_encode($plan['editorial']))))throw new RuntimeException('Recibo de otro plan.');return json_decode($receipt['result'],true)+['recovered'=>true];}
        $fresh=$this->plan($tool,$auth['resource'],$auth['client'],$args);
        if(!hash_equals(Policy::fingerprint($plan),Policy::fingerprint($fresh)))throw new RuntimeException('El contenido cambió; solicita una nueva aprobación.');
        $result=$s->execute($plan['editorial'],$actor,$plan['request_key']);
        return $result+['public_url'=>$s->baseUrl($plan['site_id']).$result['path']];
    }
}
