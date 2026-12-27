<?php
namespace MuseDockForms;
use PDO;
final class Controller
{
    public function show($slug): string {
        $f=Forms::form((string)$slug);if(!$f)return Forms::page('Formulario no disponible','<p>No existe un formulario activo.</p>',404);
        return $this->render($f);
    }
    private function render(array $f,array $errors=[],array $values=[]): string {
        $f=Forms::localize($f);$english=($f['locale']??'es')==='en';$fields=json_decode($f['fields'],true)?:[];$steps=Forms::steps($fields);
        $error=$errors?'<p class="md-error" role="alert">'.Forms::e(implode(' · ',array_map(static fn($k,$v)=>(array_column($fields,'label','key')[$k]??'').': '.$v,array_keys($errors),$errors))).'</p>':'';
        $legal='<p>'.($english?'See how your application data is processed in our ':'Consulta el tratamiento de tus datos en nuestra ').'<a href="/privacy" target="_top">'.($english?'privacy policy':'política de privacidad').'</a>.</p><label><input type="checkbox" name="privacy_ack" value="1" required> '.($english?'I have read the privacy information.':'He leído la información de privacidad.').'</label>';
        $trap='<div class="md-trap" aria-hidden="true"><label>Website<input name="contact_website" tabindex="-1" autocomplete="off"></label></div>';$submit=$english?'Send application':'Enviar solicitud';
        $inner=count($steps)>1?Forms::stepped($steps,$values,'',$trap.$legal,$submit,$errors,!$english):Forms::fields($fields,$values).$trap.$legal.'<p><button type="submit">'.$submit.'</button></p>';
        return Forms::page($f['title'],$error.'<p>'.Forms::e($f['description']).'</p><form method="post" action="/md-forms/submit/'.rawurlencode($f['slug']).'">'.csrf_field().$inner.'</form>');
    }
    public function submit($slug): string {
        Forms::csrf();Forms::throttle('form');$f=Forms::form((string)$slug);if(!$f)return Forms::page('No disponible','',404);
        if(!empty($_POST['contact_website']))return Forms::page('Solicitud recibida','<p>Gracias.</p>');
        [$values,$errors]=Forms::validate(json_decode($f['fields'],true)?:[],$_POST);
        if(($_POST['privacy_ack']??'')!=='1')$errors['privacy_ack']='Debes leer la información de privacidad.';
        if($errors){http_response_code(422);return $this->render($f,$errors,$values);}
        $data=json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        Forms::query('INSERT INTO md_form_submissions (tenant_id,form_id,data,source,source_id,privacy_version,submitted_at) VALUES (?,?,?, ?,NULL,?,CURRENT_TIMESTAMP)',[Forms::tenant(),$f['id'],$data,'native','privacy-2026-10-31']);
        return Forms::page('Solicitud recibida / Application received','<p>Tu solicitud ha quedado registrada para revisión por la organización. / Your application has been saved for review.</p><p><a href="/" target="_top">Volver al inicio / Home</a></p>');
    }
    public function legacy($id=''): string { return Forms::toPanel('forms'.((int)$id?'/'.(int)$id:'')); }
    /** Otro módulo puede enmarcar estas pantallas entre las suyas (p. ej. como pestaña). */
    private function screen(string $title,string $body,int $status=200): string {
        return Forms::panel($title,function_exists('apply_filters')?(string)apply_filters('musedock_forms_screen',$body):$body,$status);
    }
    /** Papel del formulario según otros módulos: ['label'=>…,'url'=>…,'deferred'=>bool,'locked'=>[claves],'later_help'=>texto,
     *  'flags'=>[['id','label','keys'=>[claves marcadas],'not'=>[tipos sin ella],'needs'=>id]], 'packs'=>[['label','sections'=>[['label','fields']],'flags'=>[ids]]]] o null.
     *  Las marcas elegidas llegan en $_POST['flags'] (JSON {id:[claves]}) al guardar (acción musedock_forms_saved). */
    private function usage(array $f): ?array { return function_exists('apply_filters')?apply_filters('musedock_forms_usage',null,$f):null; }
    public function admin(): string {
        Forms::admin();$tid=Forms::tenant();$forms=Forms::query('SELECT f.*, (SELECT COUNT(*) FROM md_form_submissions s WHERE s.form_id=f.id AND s.tenant_id=f.tenant_id) AS total FROM md_forms f WHERE tenant_id=? ORDER BY id',[$tid])->fetchAll(PDO::FETCH_ASSOC);
        $body=$forms?'':'<p class="md-empty">'.Forms::tr('Todavía no hay formularios.','No forms yet.').'</p>';
        foreach($forms as $f){
            $use=$this->usage($f);$later=0;$steps=Forms::steps(json_decode($f['fields'],true)?:[]);foreach($steps as $s)if($s['deferred'])$later+=count($s['fields']);
            $now=count(Forms::registration(json_decode($f['fields'],true)?:[]));$screens=count(array_filter($steps,static fn($s)=>!$s['deferred']));
            $body.='<section class="md-card"><div class="md-card-body"><h2>'.Forms::e($f['title']).($use?' <span class="md-state md-state-approved">'.Forms::e($use['label']).'</span>':'').'</h2>'
                .'<p>'.$now.' '.Forms::tr('campos en','fields on').' '.$screens.' '.($screens===1?Forms::tr('pantalla','screen'):Forms::tr('pantallas','screens')).($later?' · '.$later.' '.Forms::tr('para después','for later'):'').' · '.(int)$f['total'].' '.Forms::tr('envíos','submissions').'</p>'
                .'<nav><a class="active" href="'.Forms::e(Forms::adminUrl('forms/'.$f['id'])).'">'.Forms::tr('Editar','Edit').'</a><a href="'.Forms::e($use['url']??'/md-forms/form/'.$f['slug']).'" target="_blank" rel="noopener">'.Forms::tr('Ver cómo queda','Preview').'</a><a href="'.Forms::e(Forms::adminUrl('forms/'.$f['id'])).'?view=submissions">'.Forms::tr('Envíos','Submissions').'</a></nav>'
                .($use?'':'<p>'.Forms::tr('Para ponerlo en una página:','To place it on a page:').' <code>[musedock-form slug="'.Forms::e($f['slug']).'"]</code></p>').'</div></section>';
        }
        return $this->screen(Forms::tr('Formularios','Forms'),$body.'<nav class="mt-3"><a href="'.Forms::e(Forms::adminUrl('forms/new')).'">+ '.Forms::tr('Crear otro formulario','Create another form').'</a></nav>');
    }
    private function editor(?array $f=null): string {
        $use=$f?$this->usage($f):null;$locale=(string)($f['locale']??'es');$locales=['es'=>'Español','en'=>'English','en/es'=>'English + Español'];if(!isset($locales[$locale]))$locales[$locale]=$locale;
        $options='';foreach($locales as $k=>$label)$options.='<option value="'.Forms::e($k).'"'.($k===$locale?' selected':'').'>'.Forms::e($label).'</option>';
        $texts=json_encode(['now'=>Forms::tr($use?'Al darse de alta':'Pantallas del formulario',$use?'When signing up':'Form screens'),'nowHelp'=>Forms::tr('Cada pantalla se muestra por separado. Con pocas preguntas en cada una, más gente termina.','Each screen is shown on its own. Fewer questions per screen means more people finish.'),
            'packs'=>Forms::tr('Preguntas preparadas','Ready-made questions'),'packsHelp'=>Forms::tr('Añade un grupo de preguntas de un oficio y luego cambia, quita o marca como obligatorias las que quieras. Las que ya tengas no se repiten.','Add a set of questions for a profession, then change, remove or require any of them. Questions you already have are not repeated.'),'packDone'=>Forms::tr('Añadidas. Revísalas y pulsa Guardar formulario.','Added. Check them and press Save form.'),'packNone'=>Forms::tr('Ya tienes todas esas preguntas.','You already have all of those questions.'),
            'later'=>Forms::tr('Después, en su ficha','Later, in their profile'),'laterHelp'=>$use['later_help']??Forms::tr('No se pregunta al darse de alta. La persona lo completa cuando quiera, desde su cuenta.','Not asked when signing up. People complete it whenever they want, from their account.'),
            'screen'=>Forms::tr('Pantalla','Screen'),'section'=>Forms::tr('Apartado','Section'),'stepTitle'=>Forms::tr('Título (lo ve la persona)','Title (visible to people)'),'addField'=>Forms::tr('Añadir pregunta','Add question'),'addScreen'=>Forms::tr('Añadir pantalla','Add screen'),'addSection'=>Forms::tr('Añadir apartado','Add section'),
            'label'=>Forms::tr('Pregunta','Question'),'type'=>Forms::tr('Tipo de respuesta','Answer type'),'required'=>Forms::tr('Obligatoria','Required'),'options'=>Forms::tr('Opciones (una por línea)','Options (one per line)'),'moveTo'=>Forms::tr('Dónde se pregunta','Where it is asked'),'up'=>Forms::tr('Subir','Up'),'down'=>Forms::tr('Bajar','Down'),'remove'=>Forms::tr('Quitar','Remove'),
            'confirm'=>Forms::tr('¿Quitar esta pregunta? Los envíos ya recibidos no se borran.','Remove this question? Submissions already received are kept.'),'newField'=>Forms::tr('Pregunta nueva','New question'),'locked'=>Forms::tr('Necesaria para crear la cuenta','Needed to create the account'),'empty'=>Forms::tr('Sin preguntas todavía.','No questions yet.'),'key'=>Forms::tr('Nombre interno','Internal name'),
            'types'=>['text'=>Forms::tr('Texto corto','Short text'),'textarea'=>Forms::tr('Texto largo','Long text'),'select'=>Forms::tr('Elegir una opción','Choose one'),'checkboxes'=>Forms::tr('Elegir varias opciones','Choose several'),'country'=>Forms::tr('País (todos los del mundo)','Country (all in the world)'),'languages'=>Forms::tr('Idiomas (todos los del mundo)','Languages (all in the world)'),'checkbox'=>Forms::tr('Casilla de sí o no','Yes/no checkbox'),'email'=>Forms::tr('Correo','Email'),'tel'=>Forms::tr('Teléfono','Phone'),'url'=>Forms::tr('Enlace web','Web link'),'date'=>Forms::tr('Fecha','Date'),'number'=>Forms::tr('Número','Number')]],JSON_UNESCAPED_UNICODE);
        $default='[{"key":"nombre","type":"text","label":"Nombre","required":true},{"key":"email","type":"email","label":"Email","required":true}]';
        return '<form class="md-builder md-stack" method="post" action="'.Forms::e(Forms::adminUrl('forms/save')).'" data-extras="'.Forms::e(json_encode(['flags'=>$use['flags']??[],'packs'=>$use['packs']??[]],JSON_UNESCAPED_UNICODE)).'" data-deferred="'.(!empty($use['deferred'])?1:0).'" data-locked="'.Forms::e(json_encode($use['locked']??[])).'" data-texts="'.Forms::e($texts).'">'.csrf_field().'<input type="hidden" name="id" value="'.(int)($f['id']??0).'"><input type="hidden" name="flags" value="">'
            .'<section class="md-card"><header><h2>'.Forms::tr('Datos del formulario','Form details').'</h2></header><div class="md-card-body"><label>'.Forms::tr('Título','Title').'<input name="title" required value="'.Forms::e($f['title']??'').'"></label><label>'.Forms::tr('Texto de introducción (opcional)','Introduction (optional)').'<textarea name="description">'.Forms::e($f['description']??'').'</textarea></label>'
            .'<label>'.Forms::tr('Idioma del formulario','Form language').'<select name="locale">'.$options.'</select></label><p class="text-muted">'.Forms::tr('Con «English + Español» escribe cada texto así: City / Ciudad. Cada persona verá solo su idioma.','With “English + Español”, write each text like this: City / Ciudad. People only see their own language.').'</p></div></section>'
            .'<div class="md-builder-ui md-stack"></div>'
            .'<details class="md-card"><summary>'.Forms::tr('Opciones avanzadas','Advanced options').'</summary><div class="md-card-body"><label>'.Forms::tr('Identificador','Identifier').'<input name="slug" required pattern="[a-z0-9-]+" value="'.Forms::e($f['slug']??'').'"></label><label>JSON<textarea name="fields" rows="16" required>'.Forms::e($f['fields']??$default).'</textarea></label></div></details><div class="md-savebar"><button>'.Forms::tr('Guardar formulario','Save form').'</button></div></form>'.Forms::script('builder.js');
    }
    public function detail($id): string {
        Forms::admin();$back='<nav><a href="'.Forms::e(Forms::adminUrl('forms')).'">← '.Forms::tr('Todos los formularios','All forms').'</a></nav>';
        if($id==='new')return $this->screen(Forms::tr('Formulario nuevo','New form'),$back.$this->editor());
        $f=Forms::query('SELECT * FROM md_forms WHERE id=? AND tenant_id=?',[(int)$id,Forms::tenant()])->fetch(PDO::FETCH_ASSOC);if(!$f)return $this->screen(Forms::tr('No encontrado','Not found'),$back,404);
        if(($_GET['view']??'')!=='submissions')return $this->screen((string)$f['title'],$back.(isset($_GET['saved'])?'<p class="md-state md-state-approved">'.Forms::tr('Formulario guardado.','Form saved.').'</p>':'').$this->editor($f));
        $page=max(1,(int)($_GET['page']??1));$offset=($page-1)*30;$labels=array_column(Forms::inputs(json_decode($f['fields'],true)?:[]),'label','key');$types=array_column(Forms::inputs(json_decode($f['fields'],true)?:[]),'type','key');
        $rows=Forms::query('SELECT * FROM md_form_submissions WHERE form_id=? AND tenant_id=? ORDER BY submitted_at DESC,id DESC LIMIT 31 OFFSET '.$offset,[$f['id'],Forms::tenant()])->fetchAll(PDO::FETCH_ASSOC);$more=count($rows)>30;$rows=array_slice($rows,0,30);
        $body=$back.($rows?'<p><a href="'.Forms::e(Forms::adminUrl('forms/export/'.$f['id'])).'">'.Forms::tr('Descargar en CSV (Excel)','Download CSV (Excel)').'</a></p>':'<p class="md-empty">'.Forms::tr('Todavía no hay envíos.','No submissions yet.').'</p>');
        foreach($rows as $s){$body.='<details><summary>#'.(int)$s['id'].' · '.Forms::e($s['submitted_at']).'</summary><table><tbody>';foreach(json_decode($s['data'],true)?:[] as $k=>$v){$v=World::text($types[$k]??'',$v);$body.='<tr><th>'.Forms::e($labels[$k]??$k).'</th><td>'.Forms::e(is_array($v)?implode(', ',array_filter($v,'is_scalar')):$v).'</td></tr>';}$body.='</tbody></table></details>';}
        $link='?view=submissions&amp;page=';if($page>1||$more)$body.='<nav class="mt-3">'.($page>1?'<a href="'.$link.($page-1).'">'.Forms::tr('Anterior','Previous').'</a>':'').($more?'<a href="'.$link.($page+1).'">'.Forms::tr('Siguiente','Next').'</a>':'').'</nav>';
        return $this->screen((string)$f['title'],$body);
    }
    public function export($id): string {
        Forms::admin();$f=Forms::query('SELECT * FROM md_forms WHERE id=? AND tenant_id=?',[(int)$id,Forms::tenant()])->fetch(PDO::FETCH_ASSOC);if(!$f)return Forms::panel('No encontrado','',404);
        $fields=Forms::inputs(json_decode($f['fields'],true)?:[]);$keys=array_column($fields,'key');$labels=array_column($fields,'label');
        header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="form-'.(int)$f['id'].'-submissions.csv"');
        $stream=fopen('php://output','wb');fwrite($stream,"\xEF\xBB\xBF");$safe=static function($v){$s=is_scalar($v)?(string)$v:json_encode($v,JSON_UNESCAPED_UNICODE);return preg_match('/^[\s]*[=+@-]/u',$s)?"'".$s:$s;};
        fputcsv($stream,array_merge(['ID','Fecha','Origen','ID origen'],$labels),',','"','');
        $q=Forms::query('SELECT * FROM md_form_submissions WHERE tenant_id=? AND form_id=? ORDER BY id',[Forms::tenant(),$f['id']]);while($s=$q->fetch(PDO::FETCH_ASSOC)){$data=json_decode($s['data'],true)?:[];$row=[$s['id'],$s['submitted_at'],$s['source'],$s['source_id']];foreach($keys as $i=>$k)$row[]=World::text($fields[$i]['type'],$data[$k]??'');fputcsv($stream,array_map($safe,$row),',','"','');}fclose($stream);return '';
    }
    public function save(): string {
        Forms::admin();Forms::csrf();$id=(int)($_POST['id']??0);$slug=(string)($_POST['slug']??'');$title=trim((string)($_POST['title']??''));
        if(!preg_match('/^[a-z0-9][a-z0-9-]{0,100}$/',$slug)||$title===''||strlen($title)>255)return Forms::panel('Datos inválidos','',422);
        try{$fields=Forms::schema(json_decode((string)($_POST['fields']??''),true,64,JSON_THROW_ON_ERROR));}catch(\Throwable $e){return Forms::panel('Campos inválidos','<p>'.Forms::e($e->getMessage()).'</p>',422);}
        $locale=(string)($_POST['locale']??'es');if(!preg_match('#^[a-z]{2}(/[a-z]{2})?$#D',$locale))$locale='es';
        $values=[$slug,$title,substr((string)($_POST['description']??''),0,5000),json_encode($fields,JSON_UNESCAPED_UNICODE),$locale];
        $db=Forms::db();$db->beginTransaction();
        try{
            if($id)Forms::query('UPDATE md_forms SET slug=?,title=?,description=?,fields=?,locale=? WHERE id=? AND tenant_id=?',array_merge($values,[$id,Forms::tenant()]));
            else{Forms::query('INSERT INTO md_forms (slug,title,description,fields,locale,tenant_id,active) VALUES (?,?,?,?,?,?,1)',array_merge($values,[Forms::tenant()]));$id=(int)Forms::query('SELECT id FROM md_forms WHERE tenant_id=? AND slug=?',[Forms::tenant(),$slug])->fetchColumn();}
            // Quien use este formulario puede actualizar lo suyo o rechazar el cambio (InvalidArgumentException).
            if(function_exists('do_action'))do_action('musedock_forms_saved',$id,$slug);
            $db->commit();
        }catch(\InvalidArgumentException $e){$db->rollBack();return $this->screen(Forms::tr('No se ha guardado','Not saved'),'<p>'.Forms::tr('Otro módulo usa este formulario y el cambio no es válido. Si es el formulario de alta necesita correo y nombre, y su identificador no puede cambiar.','Another module uses this form and the change is not valid. A sign-up form needs email and name, and its identifier cannot change.').'</p>',422);}
        catch(\PDOException $e){$db->rollBack();if(!in_array($e->getCode(),['23505','23000'],true))throw $e;return $this->screen(Forms::tr('No se ha guardado','Not saved'),'<p>'.Forms::tr('Ya existe un formulario con ese identificador.','A form with that identifier already exists.').'</p>',422);}
        header('Location: '.Forms::adminUrl('forms/'.$id).'?saved=1',true,303);return '';
    }
}
