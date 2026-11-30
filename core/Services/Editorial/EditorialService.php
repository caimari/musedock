<?php
namespace Screenart\Musedock\Services\Editorial;

use PDO;
use RuntimeException;
use Screenart\Musedock\SafeHtml;

/** Shared, site-explicit business layer. Authorization belongs to each authenticated adapter. */
final class EditorialService
{
    public function __construct(public PDO $db) {}
    public function rows(string $sql,array $params=[]): array
    {
        $q=$this->db->prepare($sql);foreach(array_values($params) as $i=>$v)$q->bindValue($i+1,$v,$v===null?PDO::PARAM_NULL:(is_int($v)?PDO::PARAM_INT:PDO::PARAM_STR));$q->execute();return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    private function table(string $kind): string { return match($kind){'page'=>'pages','collection'=>'editorial_collections',default=>throw new RuntimeException('Tipo editorial inválido.')}; }
    private function scope(string $kind): string { return $kind==='page'?'COALESCE(tenant_id,0)':'site_id'; }
    public function get(string $kind,int $site,int $id,bool $lock=false): array
    {
        $r=$this->rows('SELECT * FROM '.$this->table($kind).' WHERE '.$this->scope($kind).'=? AND id=?'.($lock&&$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite'?' FOR UPDATE':''),[$site,$id])[0]??null;
        if(!$r)throw new RuntimeException('Contenido no encontrado en este sitio.');
        $r['revision']=$this->revision($kind,$r);return $r;
    }
    public function revision(string $kind,array $row): string
    {
        unset($row['revision']); if($kind==='collection')return (string)$row['version'];
        unset($row['revision_count']);ksort($row);return hash('sha256',json_encode($row));
    }
    public function listing(string $kind,int $site,int $limit=20,int $offset=0,?string $status=null): array
    {
        $limit=min(100,max(1,$limit));$offset=max(0,$offset);
        $filter=in_array($status,['draft','published','trash'],true)?'status=?':"status<>'trash'";
        return $this->rows('SELECT * FROM '.$this->table($kind).' WHERE '.$this->scope($kind)."=? AND $filter ORDER BY id DESC LIMIT $limit OFFSET $offset",$filter==='status=?'?[$site,$status]:[$site]);
    }
    public function chapters(int $site,int $id,bool $public=false): array
    {
        $this->get('collection',$site,$id);
        $sql='SELECT ch.*,p.title,p.slug,p.excerpt,p.featured_image,p.post_type,p.status AS post_status,p.visibility AS post_visibility,p.published_at,p.deleted_at FROM editorial_collection_chapters ch JOIN blog_posts p ON p.id=ch.post_id AND COALESCE(p.tenant_id,0)=ch.site_id WHERE ch.site_id=? AND ch.collection_id=?';
        if($public)$sql.=" AND p.deleted_at IS NULL AND ch.status='published' AND p.status='published' AND (p.visibility='public' OR p.visibility IS NULL) AND (p.published_at IS NULL OR p.published_at<=?)";
        return $this->rows($sql.' ORDER BY ch.position,ch.post_id',$public?[$site,$id,gmdate('Y-m-d H:i:s')]:[$site,$id]);
    }
    public function isPublic(array $r): bool { return $r['status']==='published'&&$r['visibility']==='public'&&(empty($r['published_at'])||strtotime($r['published_at'])<=time()); }
    public function publicCollection(int $site,string $slug): ?array
    {
        $r=$this->rows("SELECT * FROM editorial_collections WHERE site_id=? AND slug=? AND status='published' AND visibility='public'",[$site,$slug])[0]??null;
        if(!$r)return null;$r['chapters']=$this->chapters($site,(int)$r['id'],true);return $r;
    }
    public function setting(int $site,string $key,string $fallback=''): string
    {
        $col=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?'`key`':'"key"';
        $rows=$site?$this->rows("SELECT value FROM tenant_settings WHERE tenant_id=? AND $col=?",[$site,$key]):$this->rows("SELECT value FROM settings WHERE $col=?",[$key]);return (string)($rows[0]['value']??$fallback);
    }
    public function path(string $kind,int $site,array $row): string
    {
        if($kind==='collection')return '/collections/'.rawurlencode($row['slug']);
        $prefix=trim($this->setting($site,$kind==='page'?'page_url_prefix':'blog_url_prefix',$kind==='page'?'':'blog'),'/');
        if($kind==='page'&&!empty($row['id'])){ $route=$this->rows("SELECT prefix FROM slugs WHERE module='pages' AND reference_id=? AND COALESCE(tenant_id,0)=? ORDER BY id LIMIT 1",[(int)$row['id'],$site])[0]??null;if($route)$prefix=trim($route['prefix']??'','/'); }
        if($kind==='post'&&($row['post_type']??'post')==='docs')$prefix='docs';
        if($kind==='page'&&!empty($row['is_homepage']))return '/';
        return '/'.($prefix!==''?$prefix.'/':'').rawurlencode($row['slug']);
    }
    public function baseUrl(int $site): string
    {
        $url=$this->setting($site,'site_url');if(preg_match('~^https?://[^/]+/?$~D',$url))return rtrim($url,'/');
        if($site){$domain=$this->rows('SELECT domain FROM tenants WHERE id=?',[$site])[0]['domain']??'';if($domain)return 'https://'.$domain;}
        if(!$site){$configured=(string)\Screenart\Musedock\Env::get('APP_URL','');if(preg_match('~^https?://[^/]+/?$~D',$configured))return rtrim($configured,'/');}
        throw new RuntimeException('Configura la URL del sitio.');
    }
    private function slug(string $value): string
    {
        $v=trim($value);if(!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D',$v)||strlen($v)>180)throw new RuntimeException('Slug inválido: usa letras minúsculas, números y guiones.');return $v;
    }
    public function assertSlug(string $kind,int $site,string $slug,?int $except=null,?string $explicitPrefix=null): void
    {
        $slug=$this->slug($slug);$prefix=$kind==='collection'?'collections':trim($explicitPrefix??$this->setting($site,'page_url_prefix'),'/');
        if($kind==='page'&&($prefix==='collections'||str_starts_with($prefix,'collections/')))throw new RuntimeException('Prefijo reservado para colecciones.');
        // Collections prefix cannot shadow existing page/post roots or configured namespaces.
        if($kind==='collection'){
            foreach(['page_url_prefix','blog_url_prefix','admin_path'] as $key)if(trim($this->setting($site,$key),'/')==='collections')throw new RuntimeException('El prefijo collections ya está ocupado.');
            if($this->rows("SELECT id FROM slugs WHERE COALESCE(tenant_id,0)=? AND (prefix='collections' OR (slug='collections' AND (prefix IS NULL OR prefix='')))",[$site]))throw new RuntimeException('El prefijo collections ya está ocupado.');
            if($this->rows('SELECT id FROM editorial_collections WHERE site_id=? AND slug=? AND id<>?',[$site,$slug,$except??0]))throw new RuntimeException('Slug de colección ocupado.');
        }else{
            $reserved=['api','mcp','mcp-auth','collections','media','assets','feed','search','category','tag','docs','blog','login','logout','robots','sitemap','aviso-legal','privacy','cookie-policy','terms-and-conditions'];
            $reserved[]=trim($this->setting($site,'admin_path','admin'),'/');$reserved[]=trim($this->setting($site,'blog_url_prefix','blog'),'/');$reserved[]='musedock';
            if($site){$tenant=$this->rows('SELECT * FROM tenants WHERE id=?',[$site])[0]??[];$reserved[]=trim($tenant['admin_path']??'','/');}
            $preserving=false;
            if($except){$old=$this->rows('SELECT id,slug FROM pages WHERE id=? AND COALESCE(tenant_id,0)=?',[$except,$site])[0]??null;$route=$this->rows("SELECT prefix FROM slugs WHERE module='pages' AND reference_id=? AND COALESCE(tenant_id,0)=? ORDER BY id LIMIT 1",[$except,$site])[0]??null;$oldPrefix=$route?trim($route['prefix']??'','/'):trim($this->setting($site,'page_url_prefix'),'/');$preserving=$old&&$old['slug']===$slug&&$oldPrefix===$prefix;}
            if($prefix===''&&in_array($slug,$reserved,true)&&!$preserving)throw new RuntimeException('Ruta reservada por el CMS.');
            if($this->rows('SELECT id FROM pages WHERE COALESCE(tenant_id,0)=? AND slug=? AND id<>?',[$site,$slug,$except??0]))throw new RuntimeException('Slug de página ocupado.');
            if($prefix===trim($this->setting($site,'blog_url_prefix','blog'),'/')&&$this->rows('SELECT id FROM blog_posts WHERE COALESCE(tenant_id,0)=? AND slug=?',[$site,$slug]))throw new RuntimeException('URL ocupada por un artículo.');
            foreach($this->rows('SELECT module,reference_id,prefix FROM slugs WHERE COALESCE(tenant_id,0)=? AND slug=?',[$site,$slug]) as $r){if(($r['module']==='pages'&&(int)$r['reference_id']===$except)||trim($r['prefix']??'','/')!==$prefix)continue;throw new RuntimeException('URL ocupada por otro contenido.');}
        }
    }
    private function fields(string $kind,array $args): array
    {
        $allowed=$kind==='page'?['title','slug','content','visibility','status','base_locale','slider_image','show_slider','hide_title','is_homepage','seo_title','seo_description','seo_image','seo_keywords','robots_directive','twitter_title','twitter_description','twitter_image']:['title','slug','summary','introduction','cover_image','status','visibility','seo_title','seo_description','level','duration','locale','editor_name','show_hero','show_navigation','robots'];
        $out=[];foreach($allowed as $key){if(!array_key_exists($key,$args))continue;$v=$args[$key];
            if(in_array($key,['show_hero','show_navigation','show_slider','hide_title','is_homepage'],true)){if(!in_array($v,[true,false,0,1,'0','1'],true))throw new RuntimeException('Indicador no válido: '.$key);$out[$key]=(int)(bool)$v;continue;}
            if(!is_string($v)||strlen($v)>200000)throw new RuntimeException('Campo no válido: '.$key);
            $v=in_array($key,['content','introduction'],true)?SafeHtml::clean($v):SafeHtml::plain($v);
            if($key==='introduction')$v=preg_replace('~<(\/?)(h1)(\b[^>]*)>~i','<$1h2$3>',$v);
            if($key==='title'&&(trim($v)===''||mb_strlen($v)>255))throw new RuntimeException('Título obligatorio (máximo 255).');
            if($key==='slug')$v=$this->slug($v);
            if($key==='status'&&!in_array($v,['draft','published','trash'],true))throw new RuntimeException('Estado no válido.');
            if($key==='visibility'&&!in_array($v,['public','private','members'],true))throw new RuntimeException('Visibilidad no válida.');
            if(in_array($key,['locale','base_locale'],true)&&!preg_match('/^[a-z]{2}(?:-[A-Z]{2})?$/D',$v))throw new RuntimeException('Idioma no válido.');
            if(in_array($key,['robots','robots_directive'],true)&&!in_array($v,['index,follow','noindex,follow','noindex,nofollow'],true))throw new RuntimeException('Robots no válido.');
            if(in_array($key,['cover_image','slider_image','seo_image','twitter_image'],true)&&$v!==''&&!preg_match('~^(?:/(?!/)[^\s]*|https://[^\s]+)$~D',$v))throw new RuntimeException('URL de imagen no válida.');
            if(mb_strlen($v)>(['seo_title'=>255,'summary'=>2000,'seo_description'=>2000,'level'=>80,'duration'=>80,'editor_name'=>150][$key]??200000))throw new RuntimeException('Campo demasiado largo.');
            $out[$key]=$v;
        }return $out;
    }
    /** Plan is immutable approval material, not a mutation. */
    public function plan(string $kind,string $action,int $site,array $args): array
    {
        $this->table($kind);if(!in_array($action,['create','update','publish','unpublish','archive','add_chapter','update_chapter','remove_chapter','reorder'],true))throw new RuntimeException('Acción inválida.');
        if($kind==='page'&&in_array($action,['add_chapter','update_chapter','remove_chapter','reorder'],true))throw new RuntimeException('Las páginas no contienen capítulos.');
        $source=$action==='create'?null:$this->get($kind,$site,(int)($args['id']??0));
        if($source&&(!isset($args['expected_revision'])||!hash_equals($source['revision'],(string)$args['expected_revision'])))throw new RuntimeException('Conflicto de revisión; recarga el contenido.');
        $fields=$this->fields($kind,$args);
        if($action==='create'){
            if(empty($fields['title'])||empty($fields['slug']))throw new RuntimeException('Indica título y slug.');
            $fields+=['status'=>'draft','visibility'=>'public'];
            if($kind==='collection')$fields+=['summary'=>'','introduction'=>'','locale'=>'es','show_hero'=>1,'show_navigation'=>1,'robots'=>'index,follow'];else $fields+=['content'=>'','base_locale'=>'es'];
        }
        if($action==='publish')$fields=['status'=>'published'];if($action==='unpublish')$fields=['status'=>'draft'];if($action==='archive')$fields=['status'=>'trash'];
        if($source&&isset($fields['slug'])&&$fields['slug']!==$source['slug'])throw new RuntimeException('La URL publicada es estable; crea una redirección antes de cambiar el slug.');
        if(isset($fields['slug']))$this->assertSlug($kind,$site,$fields['slug'],$source?(int)$source['id']:null);
        $chapters=$kind==='collection'&&$source?$this->chapters($site,(int)$source['id']):[];$chapter=null;
        if(in_array($action,['add_chapter','update_chapter','remove_chapter'],true)){
            if(!isset($args['post_id'])||!is_int($args['post_id'])||$args['post_id']<1)throw new RuntimeException('ID de artículo no válido.');
            if(isset($args['position'])&&(!is_int($args['position'])||$args['position']<1))throw new RuntimeException('Posición no válida.');
            foreach(['chapter_number','display_title','chapter_summary','chapter_status'] as $f)if(isset($args[$f])&&!is_string($args[$f]))throw new RuntimeException('Campo de capítulo no válido.');
            if($action==='add_chapter'&&count($chapters)>=500)throw new RuntimeException('Máximo 500 capítulos por colección.');
            $post=(int)($args['post_id']??0);$p=$this->rows('SELECT id,tenant_id,slug,status,visibility,updated_at,deleted_at FROM blog_posts WHERE id=? AND COALESCE(tenant_id,0)=?',[$post,$site])[0]??null;
            if(!$p||($action!=='remove_chapter'&&!empty($p['deleted_at'])))throw new RuntimeException('Artículo no disponible en este sitio.');
            $exists=in_array($post,array_map('intval',array_column($chapters,'post_id')),true);
            if($action==='add_chapter'&&$exists)throw new RuntimeException('El artículo ya pertenece a esta colección.');
            if(in_array($action,['remove_chapter','update_chapter'],true)&&!$exists)throw new RuntimeException('El capítulo no pertenece a la colección.');
            $existingChapter=null;foreach($chapters as $existing)if((int)$existing['post_id']===$post)$existingChapter=$existing;
            if($action==='update_chapter'&&isset($args['position'])&&(int)$args['position']!==(int)$existingChapter['position'])throw new RuntimeException('Usa la reordenación para cambiar la posición.');
            if($action==='update_chapter')$args+=['position'=>$existingChapter['position'],'chapter_number'=>$existingChapter['chapter_number'],'display_title'=>$existingChapter['display_title'],'chapter_summary'=>$existingChapter['summary'],'chapter_status'=>$existingChapter['status']];
            $chapter=['post'=>$p,'position'=>(int)($args['position']??count($chapters)+1),'chapter_number'=>SafeHtml::plain((string)($args['chapter_number']??'')),'display_title'=>SafeHtml::plain((string)($args['display_title']??'')),'summary'=>SafeHtml::plain((string)($args['chapter_summary']??'')),'status'=>$args['chapter_status']??'published'];
            if($chapter['position']<1||$chapter['position']>count($chapters)+1||!in_array($chapter['status'],['draft','published','future'],true)||mb_strlen($chapter['chapter_number'])>30||mb_strlen($chapter['display_title'])>255||mb_strlen($chapter['summary'])>2000)throw new RuntimeException('Datos de capítulo no válidos.');
        }
        if($action==='reorder'){$ids=$args['post_ids']??[];if(!is_array($ids)||!array_is_list($ids)||count($ids)>500)throw new RuntimeException('Orden de capítulos no válido.');foreach($ids as $id)if(!is_int($id)||$id<1)throw new RuntimeException('ID de capítulo no válido.');$current=array_map('intval',array_column($chapters,'post_id'));$sorted=$ids;sort($sorted);sort($current);if(count($ids)!==count(array_unique($ids))||$sorted!==$current)throw new RuntimeException('El orden debe incluir todos los capítulos exactamente una vez.');}
        return ['kind'=>$kind,'action'=>$action,'site_id'=>$site,'fields'=>$fields,'source'=>$source,'chapters'=>$chapters,'chapter'=>$chapter,'post_ids'=>$args['post_ids']??null,'intent'=>$this->intent($kind,$action,$site,$args)];
    }
    public function requiresPublish(array $plan): bool
    {
        return !empty($plan['fields']['is_homepage'])||!empty($plan['source']['is_homepage'])||in_array($plan['action'],['publish','unpublish','archive'],true)||($plan['fields']['status']??'')==='published'||($plan['source']['status']??'')==='published';
    }
    private function insert(string $table,array $values): int
    {
        $pg=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql';$q=$this->db->prepare('INSERT INTO '.$table.' ('.implode(',',array_keys($values)).') VALUES ('.implode(',',array_fill(0,count($values),'?')).')'.($pg?' RETURNING id':''));$q->execute(array_values($values));return $pg?(int)$q->fetchColumn():(int)$this->db->lastInsertId();
    }
    public function intent(string $kind,string $action,int $site,array $args): string
    {
        foreach(['expected_revision','idempotency_key','apply','confirm','_csrf','operation'] as $key)unset($args[$key]);
        ksort($args);return hash('sha256',json_encode([$kind,$action,$site,$args]));
    }
    public function recover(string $kind,string $action,int $site,array $args,string $requestKey): ?array
    {
        $receipt=$this->rows('SELECT * FROM editorial_receipts WHERE site_id=? AND request_key=?',[$site,$requestKey])[0]??null;
        if(!$receipt)return null;
        if(!hash_equals($receipt['intent_hash'],$this->intent($kind,$action,$site,$args)))throw new RuntimeException('Clave idempotente reutilizada con otros datos.');
        return json_decode($receipt['result'],true)+['recovered'=>true];
    }
    public function execute(array $plan,int $actor,string $requestKey): array
    {
        if(strlen($requestKey)<8||strlen($requestKey)>128)throw new RuntimeException('Clave idempotente obligatoria (8–128).');
        if($this->db->inTransaction())throw new RuntimeException('No se admite una transacción externa.');
        $site=$plan['site_id'];$kind=$plan['kind'];$action=$plan['action'];$fingerprint=hash('sha256',json_encode($plan));$now=gmdate('Y-m-d H:i:s');
        $this->db->beginTransaction();try{
            // Per-site writer lock also serializes slug reservation and receipt claims.
            if($this->db->getAttribute(PDO::ATTR_DRIVER_NAME)!=='sqlite'){
                if($site)$this->rows('SELECT id FROM tenants WHERE id=? FOR UPDATE',[$site]);else $this->rows('SELECT id FROM super_admins WHERE id=? FOR UPDATE',[abs($actor)]);
            }
            $receipt=$this->rows('SELECT * FROM editorial_receipts WHERE site_id=? AND request_key=?',[$site,$requestKey])[0]??null;
            if($receipt){if(!hash_equals($receipt['fingerprint'],$fingerprint))throw new RuntimeException('Clave idempotente reutilizada con otro plan.');$this->db->commit();return json_decode($receipt['result'],true)+['replayed'=>true];}
            $source=$plan['source'];if($source){$current=$this->get($kind,$site,(int)$source['id'],true);if($current['revision']!==$source['revision'])throw new RuntimeException('El contenido cambió después de la aprobación.');if($kind==='collection'&&$this->chapters($site,(int)$source['id'])!==$plan['chapters'])throw new RuntimeException('Los capítulos cambiaron después de la aprobación.');}
            $f=$plan['fields'];$table=$this->table($kind);
            if(isset($f['slug']))$this->assertSlug($kind,$site,$f['slug'],$source?(int)$source['id']:null);
            if(!$source){
                $row=$f+($kind==='collection'?['site_id'=>$site,'version'=>1]:['tenant_id'=>$site?:null,'user_id'=>abs($actor),'user_type'=>$site?($actor<0?'user':'admin'):'superadmin','is_homepage'=>0,'published_at'=>($f['status']==='published'?$now:null)]);$row+=['created_at'=>$now,'updated_at'=>$now];$id=$this->insert($table,$row);
                if($kind==='page')$this->insertSlug($site,$id,$f['slug']);
            }else{
                $id=(int)$source['id'];$f['updated_at']=$now;if($kind==='collection')$f['version']=(int)$source['version']+1;
                if($kind==='page'&&isset($f['status']))$f['published_at']=$f['status']==='published'?($source['published_at']?:$now):null;
                $q=$this->db->prepare('UPDATE '.$table.' SET '.implode(',',array_map(fn($k)=>$k.'=?',array_keys($f))).' WHERE id=? AND '.$this->scope($kind).'=?');$values=array_merge(array_values($f),[$id,$site]);foreach($values as $i=>$value)$q->bindValue($i+1,$value,$value===null?PDO::PARAM_NULL:(is_int($value)?PDO::PARAM_INT:PDO::PARAM_STR));$q->execute();
            }
            if($action==='add_chapter'){
                $ch=$plan['chapter'];if(!$this->rows('SELECT id FROM blog_posts WHERE id=? AND COALESCE(tenant_id,0)=? AND deleted_at IS NULL',[$ch['post']['id'],$site]))throw new RuntimeException('Artículo retirado.');
                $this->db->prepare('UPDATE editorial_collection_chapters SET position=position+1 WHERE collection_id=? AND site_id=? AND position>=?')->execute([$id,$site,$ch['position']]);
                $this->db->prepare('INSERT INTO editorial_collection_chapters(collection_id,site_id,post_id,position,chapter_number,display_title,summary,status,added_at) VALUES(?,?,?,?,?,?,?,?,?)')->execute([$id,$site,$ch['post']['id'],$ch['position'],$ch['chapter_number'],$ch['display_title'],$ch['summary'],$ch['status'],$now]);
            }elseif($action==='update_chapter'){
                $ch=$plan['chapter'];$this->db->prepare('UPDATE editorial_collection_chapters SET chapter_number=?,display_title=?,summary=?,status=? WHERE collection_id=? AND site_id=? AND post_id=?')->execute([$ch['chapter_number'],$ch['display_title'],$ch['summary'],$ch['status'],$id,$site,$ch['post']['id']]);
            }elseif($action==='remove_chapter'){$this->db->prepare('DELETE FROM editorial_collection_chapters WHERE collection_id=? AND site_id=? AND post_id=?')->execute([$id,$site,$plan['chapter']['post']['id']]);}
            if($kind==='collection'&&in_array($action,['reorder','remove_chapter'],true)){
                $ids=$action==='reorder'?$plan['post_ids']:array_column($this->chapters($site,$id),'post_id');foreach($ids as $n=>$pid)$this->db->prepare('UPDATE editorial_collection_chapters SET position=? WHERE collection_id=? AND site_id=? AND post_id=?')->execute([$n+1,$id,$site,$pid]);
            }
            if($kind==='page'){
                $currentPage=$this->get('page',$site,$id);
                if(!empty($currentPage['is_homepage'])&&!$this->isPublic($currentPage))throw new RuntimeException('Una portada debe estar publicada y ser pública. Desmarca la portada antes de archivarla.');
                if(!empty($f['is_homepage'])){
                    $this->rows('UPDATE pages SET is_homepage=0 WHERE '.$this->scope('page').'=? AND id<>?',[$site,$id]);
                    $this->writeSetting($site,'show_on_front','page');$this->writeSetting($site,'page_on_front',(string)$id);
                }elseif(isset($f['is_homepage'])&&(string)$this->setting($site,'page_on_front')===(string)$id){$this->writeSetting($site,'show_on_front','posts');$this->writeSetting($site,'page_on_front','');}
            }
            $resultRow=$this->get($kind,$site,$id);$result=['id'=>$id,'site_id'=>$site,'kind'=>$kind,'status'=>$resultRow['status'],'revision'=>$resultRow['revision'],'path'=>$this->path($kind,$site,$resultRow)];
            if($kind==='collection')$result['published_chapters']=count($this->chapters($site,$id,true));
            $snapshot=$resultRow;if($kind==='collection')$snapshot['chapters']=$this->chapters($site,$id);
            $this->insert('editorial_events',['site_id'=>$site,'kind'=>$kind,'object_id'=>$id,'actor'=>$actor,'action'=>$action,'snapshot'=>json_encode($snapshot),'created_at'=>$now]);
            if($kind==='page'){
                $this->insert('page_revisions',['page_id'=>$id,'tenant_id'=>$site?:null,'user_id'=>abs($actor),'user_name'=>'Editorial / MCP','user_type'=>$site?($actor<0?'user':'admin'):'superadmin','revision_type'=>$action==='create'?'initial':'manual','title'=>$resultRow['title'],'slug'=>$resultRow['slug'],'content'=>$resultRow['content'],'slider_image'=>$resultRow['slider_image']??null,'status'=>$resultRow['status'],'meta_data'=>json_encode($resultRow),'created_at'=>$now,'changes_summary'=>'Editorial: '.$action]);
                $this->db->prepare('UPDATE pages SET revision_count=COALESCE(revision_count,0)+1 WHERE id=?')->execute([$id]);
            }
            $this->db->prepare('INSERT INTO editorial_receipts(site_id,request_key,fingerprint,intent_hash,result,created_at) VALUES(?,?,?,?,?,?)')->execute([$site,$requestKey,$fingerprint,$plan['intent'],json_encode($result),$now]);
            $this->db->commit();$this->invalidate($site);return $result;
        }catch(\Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
    private function writeSetting(int $site,string $key,string $value): void
    {
        $column=$this->db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?'`key`':'"key"';
        $table=$site?'tenant_settings':'settings';$where=$site?"tenant_id=? AND $column=?":"$column=?";$params=$site?[$site,$key]:[$key];
        if($this->rows("SELECT value FROM $table WHERE $where",$params))$this->rows("UPDATE $table SET value=? WHERE $where",array_merge([$value],$params));
        else $this->rows("INSERT INTO $table (".($site?'tenant_id,':'')."$column,value) VALUES (".($site?'?,':'')."?,?)",array_merge($params,[$value]));
    }
    private function insertSlug(int $site,int $id,string $slug): void
    {
        $this->db->prepare('INSERT INTO slugs(module,reference_id,slug,tenant_id,prefix) VALUES(?,?,?,?,?)')->execute(['pages',$id,$slug,$site?:null,$this->setting($site,'page_url_prefix')?:null]);
    }
    public function revisions(string $kind,int $site,int $id): array
    {
        $this->get($kind,$site,$id);return $kind==='page'?$this->rows('SELECT * FROM page_revisions WHERE page_id=? AND COALESCE(tenant_id,0)=? ORDER BY id DESC LIMIT 100',[$id,$site]):$this->rows("SELECT * FROM editorial_events WHERE kind='collection' AND object_id=? AND site_id=? ORDER BY id DESC LIMIT 100",[$id,$site]);
    }
    public function invalidate(int $site): void
    {
        if(defined('EDITORIAL_TESTING'))return;
        \Screenart\Musedock\Cache\HtmlCache::purgeSite($site?:null);
        if(class_exists('Blog\\Controllers\\Frontend\\SitemapController'))\Blog\Controllers\Frontend\SitemapController::invalidateCache($site?:null);
        else {
            // CLI processes may not register the blog module autoloader.
            $cache=APP_ROOT.'/storage/cache/sitemaps/sitemap_'.($site?:'global').'.xml';
            if(is_file($cache))unlink($cache);
        }
    }
}
