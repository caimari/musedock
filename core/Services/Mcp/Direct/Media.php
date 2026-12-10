<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;
use Screenart\Musedock\SafeHtml;
use Screenart\Musedock\Security\UrlGuard;
use Screenart\Musedock\Services\AI\AIImageService;

/** Uses the CMS media library and provider; never the Panel or assistant credentials. */
final class Media
{
    public function __construct(private Content $content) {}
    public function one(int $id,int $site): array
    {
        $row=$this->content->query("SELECT id,tenant_id,filename,mime_type,alt_text,caption,public_token,slug,seo_filename,metadata,created_at FROM media WHERE id=? AND COALESCE(tenant_id,0)=? AND mime_type LIKE 'image/%'",[$id,$site])[0]??null;
        if (!$row) throw new RuntimeException('Imagen no disponible en este sitio.');
        $row['url']=$this->publicUrl($row);
        $metadata=json_decode($row['metadata']??'{}',true)?:[];
        $row['generation']=$metadata['ai_generation']??null;
        $row['resolution']=$metadata['ai_generation']['actual_resolution']??($metadata['original_resolution']??null);
        // Optimización, variantes responsivas, créditos y origen (solo si la imagen los tiene).
        if (!empty($metadata['optimization'])) $row['optimization']=$metadata['optimization']+['processing'=>'done'];
        if (!empty($metadata['variants'])) $row['variants']=array_map(fn($v)=>$v+['url'=>$row['url'].'?size=w'.(int)$v['width']],$metadata['variants']);
        if (!empty($metadata['rights'])) $row['credits']=$metadata['rights'];
        if (!empty($metadata['embedded_credits'])) $row['embedded_credits']=$metadata['embedded_credits'];
        if (!empty($metadata['source'])) $row['source']=$metadata['source'];
        if (!empty($metadata['origin'])) $row['origin']=$metadata['origin'];
        unset($row['public_token'],$row['metadata']); return $row;
    }
    private function publicUrl(array $row): string
    {
        if (empty($row['public_token'])) throw new RuntimeException('Esta imagen antigua no tiene un enlace público gestionado.');
        if (!empty($row['slug']) && !empty($row['seo_filename'])) return '/media/p/'.rawurlencode($row['slug'].'-'.$row['public_token']).'/'.rawurlencode(pathinfo($row['seo_filename'],PATHINFO_EXTENSION));
        return '/media/t/'.rawurlencode($row['public_token']);
    }
    public function assertPublicationImage(int $site,?string $url): void
    {
        $path=$url ? parse_url($url,PHP_URL_PATH) : null;
        if ($path && str_starts_with($url,'/media/') && !str_starts_with($url,'//')) foreach ($this->content->query("SELECT public_token,slug,seo_filename FROM media WHERE COALESCE(tenant_id,0)=? AND mime_type LIKE 'image/%' AND public_token IS NOT NULL AND public_token<>''",[$site]) as $row) {
            if ($this->publicUrl($row)===$path) return;
        }
        throw new RuntimeException('Publicación bloqueada: primero crea o sube la imagen al gestor de medios de este sitio y asígnala con featured_image_id. Puedes guardar el artículo como borrador.');
    }
    public function listing(int $site,int $limit,int $offset): array
    {
        $rows=$this->content->query("SELECT id FROM media WHERE COALESCE(tenant_id,0)=? AND mime_type LIKE 'image/%' AND public_token IS NOT NULL AND public_token<>'' ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}",[$site]);
        return array_map(fn($r)=>$this->one((int)$r['id'],$site),$rows);
    }
    public function prompts(int $site,int $limit,int $offset): array
    {
        $driver=$this->content->db->getAttribute(\PDO::ATTR_DRIVER_NAME);
        $needle='%'.chr(34).'ai_generation'.chr(34).'%';
        $filter=match($driver) {
            'pgsql'=>"metadata::text LIKE ?",
            'mysql'=>"CAST(metadata AS CHAR) LIKE ?",
            default=>"metadata LIKE ?",
        };
        $rows=$this->content->query("SELECT id FROM media WHERE COALESCE(tenant_id,0)=? AND public_token IS NOT NULL AND public_token<>'' AND {$filter} ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}",[$site,$needle]);
        return array_map(fn($row)=>$this->one((int)$row['id'],$site),$rows);
    }
    public function options(int $site): array
    {
        $provider=AIImageService::getDefaultProvider($site?:null);
        if (!$provider) throw new RuntimeException('Configura un proveedor de imágenes en IA → AI Image para este sitio.');
        $model=$provider['model']??null;
        $sizes=match ($provider['provider_type']) {
            'minimax'=>['1280x720','1024x576','1024x1024','720x1280','1152x864','864x1152','1248x832','832x1248','1344x576','1792x1024','1024x1792','512x512'],
            'openai'=>($model==='dall-e-3'||!$model)?['1024x1024','1792x1024','1024x1792']:['1024x1024'],
            default=>['1024x1024','1792x1024','1024x1792','1536x1024','1024x1536'],
        };
        return ['default_size'=>$provider['provider_type']==='minimax'?'1280x720':'1024x1024','provider_id'=>(int)$provider['id'],'provider_name'=>$provider['name'],'provider_type'=>$provider['provider_type'],'model'=>$model,'sizes'=>$sizes,
            'qualities'=>$provider['provider_type']==='openai' && $model==='dall-e-3'?['standard','hd']:['standard'],
            'size_mode'=>'pixels',
            'custom_size_constraints'=>$provider['provider_type']==='minimax'?['minimum'=>512,'maximum'=>2048,'multiple_of'=>8]:null,
            'max_prompt_length'=>$provider['provider_type']==='minimax'?1500:4000,
            'note'=>'Opciones compatibles con el adaptador instalado del CMS. MiniMax recibe ancho y alto explícitos. El historial informa de las dimensiones reales de la imagen recibida. Generar una imagen no la asigna al post: consulta get_request_status hasta que termine y usa set_featured_image con site_id, post_id y media_id. apply=false prepara el cambio; apply=true solicita aprobación.',
            'uses_site_ai_quota'=>true];
    }
    public function plan(string $tool,int $site,array $args): array
    {
        $f=['alt_text'=>SafeHtml::plain($args['alt_text']??'')];
        if ($tool==='generate_image') {
            $provider=AIImageService::getDefaultProvider($site?:null);
            if (!$provider) throw new RuntimeException('Configura un proveedor de imágenes en IA → AI Image para este sitio.');
            $options=$this->options($site);
            $size=$args['size']??($provider['provider_type']==='minimax'?'1280x720':'1024x1024');
            $validSize=in_array($size,$options['sizes'],true);
            if ($provider['provider_type']==='minimax') {
                $validSize=(bool)preg_match('/^([0-9]{3,4})x([0-9]{3,4})$/D',$size,$dimensions);
                if ($validSize) foreach ([(int)$dimensions[1],(int)$dimensions[2]] as $n) if ($n<512 || $n>2048 || $n%8!==0) $validSize=false;
            }
            if (!$validSize || !in_array($args['quality']??'standard',$options['qualities'],true)) throw new RuntimeException('Parámetros no admitidos. '.$options['provider_name'].' admite quality='.implode('|',$options['qualities']).'. Consulta list_image_options para tamaños.');
            if (mb_strlen($args['prompt'])>$options['max_prompt_length']) throw new RuntimeException('El prompt supera el límite del proveedor: '.$options['max_prompt_length'].' caracteres.');
            return $f+['prompt'=>SafeHtml::plain($args['prompt']),'size'=>$size,'quality'=>$args['quality']??'standard','provider_id'=>(int)$provider['id'],'provider_name'=>$provider['name'],'model'=>$provider['model']??null,'uses_site_ai_quota'=>true];
        }
        // Una sola fuente: url (se descarga una vez al crear la solicitud y no se guarda), base64, o la imagen ya preparada por la solicitud.
        if ((isset($args['url'])?1:0)+(isset($args['base64'])?1:0)+(isset($args['staged'])?1:0)!==1) throw new RuntimeException('Indica una URL HTTPS o una imagen base64, solo una.');
        $f['filename']=$args['filename']??'imagen';
        $expected=null;
        if (isset($args['sha256'])) {
            if (!is_string($args['sha256']) || !preg_match('/^[a-fA-F0-9]{64}$/D',$args['sha256'])) throw new RuntimeException('El sha256 esperado debe tener 64 caracteres hexadecimales.');
            $expected=strtolower($args['sha256']);
        }
        // Créditos y derechos (campos propios, aparte del texto alternativo) y origen.
        foreach (['credit_author'=>250,'credit_holder'=>250,'credit_license'=>250,'caption'=>500] as $k=>$max) {
            if (isset($args[$k]) && trim((string)$args[$k])!=='') $f[$k]=mb_substr(SafeHtml::plain((string)$args[$k]),0,$max);
        }
        if (!empty($args['use_embedded_credits'])) $f['use_embedded_credits']=true;
        if (isset($args['usage'])) $f['usage']=in_array($args['usage'],['featured','content'],true)?$args['usage']:'content';
        if (($origin=Provenance::origin($args['origin']??null))!==null) $f['origin']=$origin;
        if (isset($args['base64'])) {
            $data=base64_decode($args['base64'],true); if ($data===false) throw new RuntimeException('Base64 no válido.');
            $mime=self::validateImage($data,2097152);
            $sha=hash('sha256',$data);
            if ($expected!==null && !hash_equals($expected,$sha)) throw new RuntimeException('La huella SHA-256 de la imagen no coincide con la esperada: no se importa.');
            $dim=@getimagesizefromstring($data);
            return $this->describe($f+['sha256'=>$sha,'mime_type'=>$mime,'bytes'=>strlen($data),'source'=>'base64','width'=>(int)$dim[0],'height'=>(int)$dim[1]],$site,$data,null);
        }
        if (isset($args['staged'])) {
            $m=is_string($args['staged'])?ImageImport::meta($args['staged']):null;
            if (!$m || (int)$m['site']!==$site) throw new RuntimeException('La imagen preparada ya no está disponible (caducó o se usó): repite la solicitud.');
            if ($expected!==null && !hash_equals($expected,$m['sha256'])) throw new RuntimeException('La huella SHA-256 de la imagen no coincide con la esperada: no se importa.');
            return $this->describe($f+['sha256'=>$m['sha256'],'mime_type'=>$m['mime'],'bytes'=>(int)$m['bytes'],'source'=>'url','source_host'=>$m['host'],'width'=>(int)$m['width'],'height'=>(int)$m['height']],$site,null,ImageImport::path($args['staged']));
        }
        // Solo vista previa del plan (apply=false): no se descarga nada y la URL no se repite en la respuesta.
        $parts=ImageImport::checkUrl((string)$args['url']);
        $f+=['source'=>'url','source_host'=>strtolower(trim($parts['host'],'[]')),'download'=>'pendiente: se descarga una sola vez al crear la solicitud (apply=true)'];
        if ($expected!==null) $f['expected_sha256']=$expected;
        return $f;
    }
    /** Propuesta de créditos incrustados (IPTC/XMP) y aviso de duplicado; ninguna de las dos cosas se aplica sola. */
    private function describe(array $plan,int $site,?string $data,?string $path): array
    {
        $tmp=null;
        if ($path===null && $data!==null) { $tmp=tempnam(sys_get_temp_dir(),'cms_mcp_meta_'); chmod($tmp,0600); file_put_contents($tmp,$data); $path=$tmp; }
        try {
            $embedded=array_filter(\Screenart\Musedock\Services\ImageMeta::embeddedCredits((string)$path),static fn($v)=>$v!==null && $v!=='');
            if ($embedded) $plan['embedded_credits']=$embedded;
        } finally { if ($tmp) @unlink($tmp); }
        $dup=$this->duplicate($site,$plan['sha256']);
        if ($dup) $plan['duplicate_of']=$dup;
        return $plan;
    }
    /** Imagen del mismo sitio importada antes con exactamente este archivo (huella del original recibido). */
    private function duplicate(int $site,string $sha): ?int
    {
        $needle='%'.chr(34).'source_sha256'.chr(34).':'.chr(34).$sha.chr(34).'%';
        $filter=match($this->content->db->getAttribute(\PDO::ATTR_DRIVER_NAME)) { 'pgsql'=>'metadata::text LIKE ?', 'mysql'=>'CAST(metadata AS CHAR) LIKE ?', default=>'metadata LIKE ?' };
        $row=$this->content->query("SELECT id FROM media WHERE COALESCE(tenant_id,0)=? AND {$filter} ORDER BY id LIMIT 1",[$site,$needle])[0]??null;
        return $row?(int)$row['id']:null;
    }
    /** Ajustes de optimización del sitio (img_opt_enabled, img_max_width, img_webp_quality, img_variant_widths). */
    private function siteImagePolicy(int $site): array
    {
        $keys=['img_opt_enabled','img_max_width','img_webp_quality','img_variant_widths'];
        $k=$this->content->db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql'?'`key`':'"key"';
        try {
            $rows=$site>0
                ? $this->content->query("SELECT {$k} AS k,value AS v FROM tenant_settings WHERE tenant_id=? AND {$k} IN (?,?,?,?)",array_merge([$site],$keys))
                : $this->content->query("SELECT {$k} AS k,value AS v FROM settings WHERE {$k} IN (?,?,?,?)",$keys);
        } catch (\Throwable $e) { $rows=[]; }
        $raw=[]; foreach ($rows as $r) $raw[$r['k']]=$r['v'];
        return \Screenart\Musedock\Services\ImageOptimizer::policy($raw);
    }
    public static function validateImage(string $data,int $limit): string
    {
        if ($data==='' || strlen($data)>$limit) throw new RuntimeException('La imagen supera el tamaño permitido.');
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($data); $dim=@getimagesizefromstring($data);
        if (!in_array($mime,['image/jpeg','image/png','image/webp','image/gif'],true) || !$dim || $dim[0]*$dim[1]>40000000) throw new RuntimeException('Imagen no válida. Usa JPEG, PNG, WebP o GIF de hasta 40 megapíxeles.');
        return $mime;
    }
    private function context(int $site,callable $fn): array
    {
        $old=$GLOBALS['tenant']??null; $oldSession=$_SESSION['tenant_id']??null;
        $oldUri=$_SERVER['REQUEST_URI']??null;
        $hasGlobal=array_key_exists('tenant',$GLOBALS); $hasSession=isset($_SESSION)&&array_key_exists('tenant_id',$_SESSION);
        try {
            if ($site) { $row=$this->content->query("SELECT * FROM tenants WHERE id=? AND status='active'",[$site])[0]??null; if (!$row) throw new RuntimeException('Sitio no disponible.'); $GLOBALS['tenant']=$row; $_SESSION['tenant_id']=$site; $_SERVER['REQUEST_URI']='/'.trim(function_exists('admin_path')?admin_path():'admin','/').'/mcp/internal'; }
            else { unset($GLOBALS['tenant'],$_SESSION['tenant_id']); $_SERVER['REQUEST_URI']='/musedock/mcp/internal'; }
            return $fn();
        } finally {
            if ($oldUri===null) unset($_SERVER['REQUEST_URI']); else $_SERVER['REQUEST_URI']=$oldUri;
            if ($hasGlobal) $GLOBALS['tenant']=$old; else unset($GLOBALS['tenant']);
            if ($hasSession) $_SESSION['tenant_id']=$oldSession; else unset($_SESSION['tenant_id']);
        }
    }
    public function execute(string $tool,int $site,int $actor,array $args): array
    {
        if (!class_exists(\MediaManager\Controllers\MediaController::class)) throw new RuntimeException('El gestor de medios no está disponible.');
        return $this->context($site,function () use($tool,$site,$actor,$args) {
            if ($tool==='generate_image') {
                $generation=$this->plan('generate_image',$site,$args);
                $result=AIImageService::generateWithDefault(SafeHtml::plain($args['prompt']),['size'=>$generation['size'],'quality'=>$generation['quality']],['tenant_id'=>$site?:null,'user_id'=>null,'user_type'=>'mcp','module'=>'mcp','action'=>'generate_image']);
                $row=$this->content->query('SELECT id,public_token,slug,seo_filename FROM media WHERE COALESCE(tenant_id,0)=? ORDER BY id DESC LIMIT 5',[$site]);
                $id=0;foreach($row as $m) if(!empty($m['public_token']) && $this->publicUrl($m)===$result['local_path']) $id=(int)$m['id'];
                if (!$id) throw new RuntimeException('No se pudo localizar la imagen generada en el sitio autorizado.');
            } else {
                $f=$this->plan('upload_image',$site,$args);
                $stagedId=isset($args['staged'])?(string)$args['staged']:null;
                $file=null; $ownTmp=false; $opt=null;
                try {
                    if ($stagedId!==null) {
                        $file=ImageImport::path($stagedId); if (!$file) throw new RuntimeException('La imagen preparada ya no está disponible: repite la solicitud.');
                        if (!hash_equals($f['sha256'],(string)hash_file('sha256',$file))) throw new RuntimeException('La imagen preparada no coincide con la solicitud aprobada.');
                        $mime=$f['mime_type'];
                    } else {
                        $data=base64_decode($args['base64'],true); if ($data===false) throw new RuntimeException('Base64 no válido.');
                        $mime=self::validateImage($data,2097152);
                        $file=tempnam(sys_get_temp_dir(),'cms_mcp_image_'); chmod($file,0600); file_put_contents($file,$data); $ownTmp=true; unset($data);
                    }
                    if (!empty($f['duplicate_of'])) {
                        $id=(int)$f['duplicate_of']; $duplicate=true; // ya estaba importada: no se sube otra copia
                    } else {
                        $size=(int)filesize($file);
                        if ($site) {
                            $t=$GLOBALS['tenant']; $quota=(int)($t['storage_quota_mb']??1024)*1048576;
                            if ((int)($t['storage_used_bytes']??0)+$size*3>$quota) throw new RuntimeException('No hay espacio suficiente para la imagen y sus miniaturas.');
                        }
                        $embedded=\Screenart\Musedock\Services\ImageMeta::embeddedCredits($file); // antes de optimizar: al recomprimir se pierden
                        $policy=$this->siteImagePolicy($site);
                        $opt=\Screenart\Musedock\Services\ImageOptimizer::optimize($file,$mime,$policy);
                        $upload=$opt?$opt['path']:$file; $upMime=$opt?'image/webp':$mime;
                        $ext=match($upMime){'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/gif'=>'gif'};
                        $result=(new \MediaManager\Controllers\MediaController())->uploadFromFile($upload,$upMime,$site?:null,['original_name'=>substr(preg_replace('/[^a-zA-Z0-9_-]+/','-',$args['filename']??'imagen'),0,80).'.'.$ext,'user_id'=>null,'disk'=>'media']);
                        $id=(int)($result['id']??0); if(!$id) throw new RuntimeException('No se pudo guardar la imagen.');
                        $this->finishUpload($id,$site,$f,$opt,$policy,$embedded,$upMime);
                    }
                } finally {
                    if ($opt) @unlink($opt['path']);
                    if ($ownTmp && $file) @unlink($file);
                    if ($stagedId!==null) ImageImport::discard($stagedId);
                }
            }
            if (empty($duplicate)) {
                $alt=mb_substr(SafeHtml::plain($args['alt_text']??($args['prompt']??'')),0,250);
                $update=$this->content->db->prepare('UPDATE media SET alt_text=? WHERE id=? AND COALESCE(tenant_id,0)=?');
                $update->bindValue(1,$alt);$update->bindValue(2,$id,\PDO::PARAM_INT);$update->bindValue(3,$site,\PDO::PARAM_INT);$update->execute();
            }
            $media=$this->one($id,$site);
            $alt=$media['alt_text']??($alt??'');
            return ['id'=>$id,'site_id'=>$site,'status'=>'saved','duplicate'=>!empty($duplicate),'media'=>$media,'html'=>$this->figure($media,$alt,($f['usage']??'content'))]
                +(!empty($duplicate)?['note'=>'Esta imagen ya estaba importada en el sitio (misma huella): se devuelve la existente y no se sube otra copia.']:[]);
        });
    }
    /** Tras subir: huella y origen del original, optimización, créditos, variantes responsivas y pie. */
    private function finishUpload(int $id,int $site,array $f,?array $opt,array $policy,array $embedded,string $storedMime): void
    {
        $row=$this->content->query('SELECT metadata,path FROM media WHERE id=? AND COALESCE(tenant_id,0)=?',[$id,$site])[0]??null;
        if (!$row) return;
        $meta=json_decode((string)($row['metadata']??''),true)?:[];
        $meta['source_sha256']=$f['sha256'];
        $meta['source']=['sha256'=>$f['sha256'],'bytes'=>(int)$f['bytes'],'mime'=>$f['mime_type'],'width'=>(int)$f['width'],'height'=>(int)$f['height'],'via'=>$f['source'],'imported_at'=>gmdate('c')]
            +(isset($f['source_host'])?['host'=>$f['source_host']]:[]);
        $meta['original_resolution']=$f['width'].'x'.$f['height'];
        $finalW=$opt?$opt['width']:(int)$f['width'];
        if ($opt) {
            $meta['optimization']=['format'=>'webp','quality'=>$policy['quality'],'max_width'=>$policy['max_width'],'width'=>$opt['width'],'height'=>$opt['height'],'bytes'=>$opt['bytes'],
                'original_bytes'=>$opt['original_bytes'],'reduction_percent'=>$opt['original_bytes']>0?(int)round(100*(1-$opt['bytes']/$opt['original_bytes'])):0,
                'orientation_fixed'=>$opt['orientation']!==1,'has_alpha'=>$opt['has_alpha']]
                +($opt['icc']==='other'?['color_profile_warning'=>'El original traía un perfil de color distinto de sRGB; no se ha convertido.']:[]);
        } else {
            $meta['optimization']=['format'=>substr($storedMime,6),'unchanged'=>true,'bytes'=>(int)$f['bytes'],'note'=>'Ya era ligera o no admite optimización (GIF, SVG o fuera del ancho máximo); se conserva tal cual.'];
        }
        // Créditos propios (aparte del alt); los incrustados solo se aplican si se pidió y no se escribió otro valor.
        $rights=[];
        foreach (['author'=>'credit_author','holder'=>'credit_holder','license'=>'credit_license'] as $k=>$arg) if (!empty($f[$arg])) $rights[$k]=$f[$arg];
        $caption=$f['caption']??null;
        if ($embedded) $meta['embedded_credits']=array_filter($embedded);
        if (!empty($f['use_embedded_credits'])) {
            foreach (['author','holder','license'] as $k) if (empty($rights[$k]) && !empty($embedded[$k])) $rights[$k]=$embedded[$k];
            if ($caption===null && !empty($embedded['caption'])) $caption=$embedded['caption'];
        }
        if ($rights) $meta['rights']=$rights;
        if (!empty($f['origin'])) $meta['origin']=$f['origin'];
        // Variantes responsivas (WebP, nunca más anchas que la imagen).
        $root=(defined('APP_ROOT')?APP_ROOT:dirname(__DIR__,5)).'/storage/app/media';
        $srcFile=$root.'/'.ltrim((string)$row['path'],'/');
        $variants=[];
        if (is_file($srcFile)) foreach ($policy['variants'] as $w) {
            if ($w>=$finalW) continue;
            $dst=$root.'/'.dirname(ltrim((string)$row['path'],'/')).'/w'.$w.'/'.pathinfo((string)$row['path'],PATHINFO_FILENAME).'_w'.$w.'.webp';
            $v=\Screenart\Musedock\Services\ImageOptimizer::variant($srcFile,$dst,$w,$policy['quality']);
            if ($v) $variants[]=['width'=>$v['width'],'height'=>$v['height'],'bytes'=>$v['bytes'],'mime'=>'image/webp'];
        }
        if ($variants) $meta['variants']=$variants;
        $update=$this->content->db->prepare('UPDATE media SET metadata=?,caption=? WHERE id=? AND COALESCE(tenant_id,0)=?');
        $update->bindValue(1,json_encode($meta,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $update->bindValue(2,$caption);$update->bindValue(3,$id,\PDO::PARAM_INT);$update->bindValue(4,$site,\PDO::PARAM_INT);$update->execute();
    }
    /** <figure> con srcset, sin lazy en la imagen principal (candidata a LCP) y crédito/pie visibles junto a la foto. */
    private function figure(array $media,string $alt,string $usage): string
    {
        $e=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES);
        $featured=$usage==='featured';
        $width=(int)($media['optimization']['width']??0);
        $srcset=[];
        foreach ($media['variants']??[] as $v) $srcset[]=$e($v['url']).' '.(int)$v['width'].'w';
        if ($srcset && $width) $srcset[]=$e($media['url']).' '.$width.'w';
        $img='<img src="'.$e($media['url']).'" alt="'.$e($alt).'"'
            .($width?' width="'.$width.'" height="'.(int)($media['optimization']['height']??0).'"':'')
            .($srcset?' srcset="'.implode(', ',$srcset).'" sizes="'.($featured?'(min-width: 1200px) 1200px, 100vw':'(min-width: 768px) 720px, 100vw').'"':'')
            .($featured?' fetchpriority="high" decoding="async"':' loading="lazy" decoding="async"').'>';
        $credit=array_filter([$media['credits']['author']??null,$media['credits']['holder']??null]);
        $line=trim(($media['caption']??'').($credit?' '.($media['caption']?'· ':'').'Foto: '.implode(' / ',array_unique($credit)):''));
        return $line!==''?'<figure>'.$img.'<figcaption>'.$e($line).'</figcaption></figure>':$img;
    }
}
