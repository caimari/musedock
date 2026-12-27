<?php
namespace MuseDockForms;

use PDO;
use Screenart\Musedock\Database;

require_once __DIR__.'/World.php'; // también para quien carga esta clase suelta

/** Tenant-scoped forms and submissions. No WordPress runtime dependency. */
final class Forms
{
    public static function db(): PDO { return Database::connect(); }
    public static function tenant(): int {
        $id=(int)(tenant_id()??0);
        if($id<1) throw new \RuntimeException('Tenant requerido');
        return $id;
    }
    public static function e($s): string { return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
    public static function query(string $sql,array $args=[]): \PDOStatement { $q=self::db()->prepare($sql);$q->execute($args);return $q; }
    public static function form(string $slug): ?array {
        $r=self::query('SELECT * FROM md_forms WHERE tenant_id=? AND slug=? AND active=1',[self::tenant(),$slug])->fetch(PDO::FETCH_ASSOC);return $r?:null;
    }
    public static function schema(array $fields): array {
        if(count($fields)>80)throw new \InvalidArgumentException('Máximo 80 campos');
        $seen=[];$types=['text','email','tel','url','date','number','textarea','select','checkbox','checkboxes','country','languages','step'];
        foreach($fields as $f){if(!is_array($f)||!preg_match('/^[a-zA-Z][a-zA-Z0-9_]{0,79}$/',$f['key']??'')||isset($seen[$f['key']])||!in_array($f['type']??'',$types,true)||!is_string($f['label']??null))throw new \InvalidArgumentException('Campo inválido o duplicado');$seen[$f['key']]=true;if(strlen($f['label'])>1000||count($f['options']??[])>300)throw new \InvalidArgumentException('Campo demasiado largo');if(!is_array($f['options']??[]))throw new \InvalidArgumentException('Opciones inválidas');foreach($f['options']??[] as $o)if(!is_scalar($o))throw new \InvalidArgumentException('Opción inválida');}
        return $fields;
    }
    public static function validate(array $fields,array $input): array {
        self::schema($fields);$fields=self::inputs($fields);$values=[];$errors=[];
        foreach($fields as $f){$k=$f['key'];$many=in_array($f['type'],['checkboxes','languages'],true);$v=$input[$k]??($many?[]:'');
            $known=isset(World::TYPES[$f['type']])?array_map('strval',array_keys(World::names($f['type']))):($f['options']??[]);
            if($many){
                if(!is_array($v)||count($v)>100){$errors[$k]='Selección inválida';continue;}
                $bad=false;foreach($v as $x)if(!is_string($x)||!in_array($x,$known,true))$bad=true;
                if($bad){$errors[$k]='Selección inválida';continue;}$v=array_values(array_unique($v));
            }else{
                if(!is_scalar($v)){$errors[$k]='Valor inválido';continue;}$v=trim((string)$v);
                if(strlen($v)>10000){$errors[$k]='Texto demasiado largo';continue;}
                if($v!==''&&$f['type']==='email'&&!filter_var($v,FILTER_VALIDATE_EMAIL))$errors[$k]='Email inválido';
                if($v!==''&&$f['type']==='url'&&(!filter_var($v,FILTER_VALIDATE_URL)||!in_array(strtolower(parse_url($v,PHP_URL_SCHEME)??''),['http','https'],true)))$errors[$k]='URL inválida';
                if($v!==''&&$f['type']==='number'&&!is_numeric($v))$errors[$k]='Número inválido';
                if($v!==''&&$f['type']==='date'&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)||date('Y-m-d',strtotime($v))!==$v))$errors[$k]='Fecha inválida';
                if(in_array($f['type'],['select','country'],true)&&$v!==''&&!in_array($v,$known,true))$errors[$k]='Selección inválida';
                if($f['type']==='checkbox'&&!in_array($v,['','1'],true))$errors[$k]='Selección inválida';
            }
            if(!empty($f['required'])&&($v===''||$v===[]))$errors[$k]='Campo obligatorio';
            $values[$k]=$v;
        }
        return [$values,$errors];
    }
    /**
     * Un formulario puede dividirse en pantallas: un elemento de tipo «step» abre una pantalla nueva con los campos que
     * le siguen. Con deferred=true esos campos no se piden en el alta: quedan para que la persona los complete después.
     */
    public const IDENTITY=['user_email','first_name','last_name'];
    public static function inputs(array $fields): array { return array_values(array_filter($fields,static fn($f)=>($f['type']??'')!=='step')); }
    /** @return array<int,array{label:string,deferred:bool,fields:array}> Siempre al menos una pantalla no aplazada. */
    public static function steps(array $fields): array {
        $steps=[];$current=['label'=>'','deferred'=>false,'fields'=>[]];$identity=[];
        foreach($fields as $f){
            if(($f['type']??'')==='step'){if($current['fields'])$steps[]=$current;$current=['label'=>(string)$f['label'],'deferred'=>!empty($f['deferred']),'fields'=>[]];continue;}
            // Correo y nombre crean la cuenta: nunca se pueden aplazar.
            if($current['deferred']&&in_array($f['key'],self::IDENTITY,true)){$identity[]=$f;continue;}
            $current['fields'][]=$f;
        }
        if($current['fields'])$steps[]=$current;
        $now=array_values(array_filter($steps,static fn($s)=>!$s['deferred']));$later=array_values(array_filter($steps,static fn($s)=>$s['deferred']));
        if(!$now)$now=[['label'=>'','deferred'=>false,'fields'=>[]]];
        $now[0]['fields']=array_merge($identity,$now[0]['fields']);
        return array_merge($now,$later);
    }
    /** Campos que se piden al darse de alta (sin los aplazados). */
    public static function registration(array $fields): array {
        $out=[];foreach(self::steps($fields) as $s)if(!$s['deferred'])$out=array_merge($out,$s['fields']);return $out;
    }
    /** Idioma «en/es»: los textos están escritos «English / Español» y cada visitante ve solo el suyo. */
    public static function localize(array $form): array {
        if(!preg_match('#^([a-z]{2})/([a-z]{2})$#D',(string)($form['locale']??''),$m))return $form;
        $second=(function_exists('detectLanguage')?detectLanguage():$m[1])===$m[2];
        $pick=static function($text) use($second){$p=explode(' / ',(string)$text);return count($p)===2?trim($p[$second?1:0]):(string)$text;};
        $form['title']=$pick($form['title']??'');$form['description']=$pick($form['description']??'');$form['locale']=$second?$m[2]:$m[1];
        $fields=json_decode((string)$form['fields'],true)?:[];
        foreach($fields as &$f){$f['label']=$pick($f['label']??'');if(!empty($f['options']))$f['option_labels']=array_map($pick,$f['options']);}unset($f);
        $form['fields']=json_encode($fields,JSON_UNESCAPED_UNICODE);return $form;
    }
    /** Varias pantallas en un solo formulario; sin JavaScript se ven todas seguidas. */
    public static function stepped(array $steps,array $values,string $afterFirst,string $beforeSubmit,string $submit,array $errors=[],bool $es=true): string {
        $steps=array_values($steps);$total=count($steps);$start=0;
        foreach(array_reverse($steps,true) as $i=>$s)foreach($s['fields'] as $f)if(isset($errors[$f['key']]))$start=$i;
        $css=APP_ROOT.'/public/assets/modules/musedock-forms/steps.css';
        $html='<link rel="stylesheet" href="/assets/modules/musedock-forms/steps.css?v='.(is_file($css)?filemtime($css):1).'"><div class="md-steps" data-choose="'.($es?'Elige al menos una opción.':'Choose at least one option.').'" data-mismatch="'.($es?'Las contraseñas no coinciden.':'The passwords do not match.').'" data-start="'.$start.'" data-next="'.($es?'Continuar':'Continue').'" data-back="'.($es?'Atrás':'Back').'" data-count="'.($es?'Paso {n} de {t}':'Step {n} of {t}').'">';
        foreach($steps as $i=>$s){
            $html.='<section class="md-step">'.($s['label']!==''?'<h2>'.self::e($s['label']).'</h2>':'').self::fields($s['fields'],$values,$es?'Selecciona':'Select',self::mark($es));
            if($i===0)$html.=$afterFirst;
            if($i===$total-1)$html.=$beforeSubmit.'<button>'.self::e($submit).'</button>';
            $html.='</section>';
        }
        return $html.'</div>'.self::script('steps.js');
    }
    public static function script(string $file): string {
        $path=APP_ROOT.'/public/assets/modules/musedock-forms/'.$file;
        return '<script src="/assets/modules/musedock-forms/'.$file.'?v='.(is_file($path)?filemtime($path):1).'" defer></script>';
    }
    /** Aviso visible de pregunta obligatoria. */
    public static function mark(bool $es=true): string { return ' <span class="md-req">* '.($es?'obligatorio':'required').'</span>'; }
    /** «mark» en un campo enseña el aviso de obligatorio sin impedir guardar a medias. */
    public static function fields(array $fields,array $values=[],string $placeholder='Selecciona / Select',string $mark=' *'): string {
        $fields=self::inputs($fields);
        $html='';$picker=false;foreach($fields as $f){$k=$f['key'];$type=$f['type'];$id='mdf-'.$k;$value=$values[$k]??'';$req=!empty($f['required'])?' required':'';
            $html.='<div class="md-field"><label for="'.self::e($id).'">'.self::e($f['label']).($req||!empty($f['mark'])?$mark:'').'</label>';
            $attr=' id="'.self::e($id).'" name="'.self::e($k).'"'.$req;
            if($type==='textarea')$html.='<textarea'.$attr.' maxlength="10000">'.self::e($value).'</textarea>';
            elseif($type==='select'){$html.='<select'.$attr.'><option value="">'.self::e($placeholder).'</option>';foreach($f['options']??[] as $i=>$o)$html.='<option value="'.self::e($o).'"'.($value===$o?' selected':'').'>'.self::e($f['option_labels'][$i]??$o).'</option>';$html.='</select>';}
            elseif($type==='country'){$now=is_scalar($value)?World::code('country',(string)$value):'';$html.='<select'.$attr.' autocomplete="country"><option value="">'.self::e($placeholder).'</option>';foreach(World::names('country') as $code=>$name)$html.='<option value="'.$code.'"'.($now===(string)$code?' selected':'').'>'.self::e($name).'</option>';$html.='</select>';}
            elseif($type==='languages'){$picker=true;$now=array_map(static fn($v)=>is_scalar($v)?World::code('languages',(string)$v):'',is_array($value)?$value:[$value]);
                $html.='<div class="md-picker" data-label="'.self::e($f['label']).'" data-add="'.self::tr('Añadir idioma…','Add a language…').'" data-remove="'.self::tr('Quitar','Remove').'" data-choose="'.self::tr('Elige al menos una opción.','Choose at least one option.').'"><select id="'.self::e($id).'" name="'.self::e($k).'[]" multiple size="6"'.$req.'>';
                foreach(World::names('languages') as $code=>$name)$html.='<option value="'.$code.'"'.(in_array((string)$code,$now,true)?' selected':'').'>'.self::e($name).'</option>';$html.='</select></div>';}
            elseif($type==='checkboxes'){$html.='<fieldset'.($req?' data-required':'').'><legend class="sr-only">'.self::e($f['label']).'</legend>';foreach($f['options']??[] as $i=>$o)$html.='<label><input type="checkbox" name="'.self::e($k).'[]" value="'.self::e($o).'"'.(is_array($value)&&in_array($o,$value,true)?' checked':'').'> '.self::e($f['option_labels'][$i]??$o).'</label>';$html.='</fieldset>';}
            elseif($type==='checkbox')$html.='<input type="checkbox"'.$attr.' value="1"'.($value==='1'?' checked':'').'>';
            else $html.='<input type="'.self::e($type).'"'.$attr.' value="'.self::e(is_scalar($value)?$value:'').'" maxlength="10000">';
            $html.='</div>';
        }
        if($picker){$css=APP_ROOT.'/public/assets/modules/musedock-forms/picker.css';$html.='<link rel="stylesheet" href="/assets/modules/musedock-forms/picker.css?v='.(is_file($css)?filemtime($css):1).'">'.self::script('picker.js');}
        return $html;
    }
    public static function noCache(): void { header('Cache-Control: private, no-store, max-age=0');header('X-Robots-Tag: noindex, nofollow');header('X-Content-Type-Options: nosniff');header('Referrer-Policy: strict-origin-when-cross-origin'); }
    public static function page(string $title,string $body,int $status=200): string {
        self::noCache();http_response_code($status);
        // Fuera de un iframe, las páginas de socios y organizadores se muestran con la plantilla del sitio (cabecera y pie).
        $uri=(string)parse_url($_SERVER['REQUEST_URI']??'',PHP_URL_PATH);
        if(($_SERVER['HTTP_SEC_FETCH_DEST']??'')!=='iframe'&&(str_starts_with($uri,'/members')||str_starts_with($uri,'/organizer'))&&class_exists(\Screenart\Musedock\View::class)){
            try{return \Screenart\Musedock\View::renderTheme('members/page',['title'=>$title,'__body'=>$body,'__narrow'=>in_array(rtrim($uri,'/'),['/members/login','/members/register','/members/reset','/members/reset-password'],true)]);}catch(\Throwable $e){error_log('members themed page: '.$e->getMessage());}
        }
        return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.self::e($title).'</title><link rel="stylesheet" href="/assets/modules/musedock-forms/forms.css?v='.(int)@filemtime(APP_ROOT.'/public/assets/modules/musedock-forms/forms.css').'"></head><body><main class="md-app"><h1>'.self::e($title).'</h1>'.$body.'</main>'.self::script('frame.js').'</body></html>';
    }
    /** Textos de las pantallas de gestión, en el idioma elegido en el panel. */
    public static function tr(string $es,string $en): string { return (function_exists('detectLanguage')?detectLanguage():'es')==='es'?$es:$en; }
    /** Dirección de una pantalla de gestión dentro del panel del sitio. */
    public static function adminUrl(string $path): string { return '/'.trim((string)admin_path(),'/').'/'.ltrim($path,'/'); }
    /** Pantallas de gestión: dentro del panel del sitio, como el resto de módulos. */
    public static function panel(string $title,string $body,int $status=200,string $icon='bi-ui-checks'): string {
        self::noCache();http_response_code($status);
        return \Screenart\Musedock\View::renderModule('musedock-forms','tenant/panel',['title'=>$title,'__body'=>$body,'icon'=>$icon]);
    }
    /** GET antiguos fuera del panel: llevan a la pantalla nueva conservando los parámetros. */
    public static function toPanel(string $path): string {
        $query=(string)($_SERVER['QUERY_STRING']??'');parse_str($query,$args);unset($args['route'],$args['url']);
        header('Location: '.self::adminUrl($path).($args?'?'.http_build_query($args):''),true,302);return '';
    }
    public static function csrf(): void {
        if(session_status()!==PHP_SESSION_ACTIVE)\Screenart\Musedock\Security\SessionSecurity::startSession();
        if(!validate_csrf(is_string($_POST['_csrf']??null)?$_POST['_csrf']:'')){http_response_code(419);throw new \RuntimeException('Sesión caducada. Recarga el formulario.');}
    }
    public static function throttle(string $action,int $limit=8): void {
        $ip=\Screenart\Musedock\Security\IPHelper::getRealIP();
        $key='md:'.self::tenant().':'.$action.':'.hash('sha256',$ip);
        if(!\Screenart\Musedock\Security\RateLimiter::check($key,$limit,15)){http_response_code(429);throw new \RuntimeException('Demasiados intentos. Inténtalo más tarde.');}
        \Screenart\Musedock\Security\RateLimiter::increment($key,15);
    }
    public static function admin(): void {
        // Sitio principal (sin tenant): los formularios pertenecen a cada sitio, así que se explica en vez de dar un 500.
        if((int)(tenant_id()??0)<1){
            echo self::page('MuseDock Forms','<p>Los formularios se gestionan desde cada sitio (tenant), no desde el sitio principal. Entra en el panel del sitio y abre <strong>MuseDock Forms</strong> en su menú.</p><p><a href="/" target="_top">Volver al inicio</a></p>',404);
            exit;
        }
        if(!userCan('custom_forms.manage')){http_response_code(403);throw new \RuntimeException('Sin permiso para gestionar formularios y socios');}
        $auth=\Screenart\Musedock\Security\SessionSecurity::getAuthenticatedUser();
        if(!$auth || (int)($auth['tenant_id']??0)!==self::tenant()){http_response_code(403);throw new \RuntimeException('Administrador de otro tenant');}
        self::noCache();
    }
}
