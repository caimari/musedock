<?php
namespace MuseDockMembers;
use MuseDockForms\Forms;
use PDO;
final class Controller
{
    /** Optional extensions; the unfiltered base output and identity flow are unchanged. */
    private function extend(string $view,string $html,array $context=[]): string {
        return function_exists('apply_filters')?(string)apply_filters('musedock_members_view_'.$view,$html,$context):$html;
    }
    private function registrationForm(): ?array {
        $form=Forms::form((string)site_setting('musedock_members_registration_form','international-associate'));
        return function_exists('apply_filters')?apply_filters('musedock_members_registration_form',$form):$form;
    }
    private function nav(): string {
        if(!Members::current())return ''; // sin sesión: formularios limpios, sin menú de pastillas
        $html='<nav><a href="/" target="_top">'.Forms::tr('Inicio','Home').'</a><a href="/members/account">'.Forms::tr('Mi cuenta','My account').'</a><a href="/members/reset">'.Forms::tr('Cambiar contraseña','Change password').'</a></nav>';
        return function_exists('apply_filters')?(string)apply_filters('musedock_members_navigation',$html):$html;
    }
    public function login(string $error='',string $identifier='',int $status=200): string {
        $eye='<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
        $html=($error!==''?'<div class="md-error" role="alert">'.Forms::e($error).'</div>':'')
            .'<form class="md-login" method="post" action="/members/login">'.csrf_field()
            .'<label>'.Forms::tr('Email o usuario','Email or username').'<input name="identifier" value="'.Forms::e($identifier).'" required autocomplete="username" maxlength="254" autofocus></label>'
            .'<label>'.Forms::tr('Contraseña','Password').'<span class="md-pw"><input id="md-pass" type="password" name="password" required autocomplete="current-password" maxlength="4096"><button type="button" class="md-eye" aria-label="'.Forms::tr('Mostrar u ocultar la contraseña','Show or hide the password').'" onclick="var i=document.getElementById(\'md-pass\');i.type=i.type===\'password\'?\'text\':\'password\';this.classList.toggle(\'on\')">'.$eye.'</button></span></label>'
            .'<div class="md-row"><label class="md-check"><input type="checkbox" name="remember" value="1"> '.Forms::tr('Recordarme','Remember me').'</label><a href="/members/reset">'.Forms::tr('¿Has olvidado tu contraseña?','Forgot your password?').'</a></div>'
            .'<button class="md-block">'.Forms::tr('Acceder','Log in').'</button></form>'
            .(Members::registrationEnabled()?'<p class="md-help md-center">'.Forms::tr('¿Todavía no tienes cuenta?','No account yet?').' <a href="/members/register">'.Forms::tr('Regístrate','Sign up').'</a></p>':'');
        return Forms::page(Forms::tr('Acceso','Log in'),$html,$status);
    }
    /**
     * El administrador del propio sitio puede entrar por este mismo formulario: se comprueban sus credenciales
     * y se delega en el login normal del panel (límite de intentos, 2FA, «recordarme»). Termina en la portada, o en /organizer/festivals si el sitio tiene ese portal.
     */
    private function adminLogin(string $email,string $password): void {
        if($email===''||!filter_var($email,FILTER_VALIDATE_EMAIL))return;
        // Auditoría 2026-11-30: mismo bloqueo doble (cuenta|tenant|IP y global por cuenta) que el
        // login del panel (Tenant\AuthController), comprobado ANTES de probar la contraseña; así
        // este formulario no sirve para saltarse el límite de intentos de los administradores.
        $key=strtolower($email);
        $identifier=$key.'|'.tenant_id().'|'.\Screenart\Musedock\Security\IPHelper::getRealIP();
        $limit=\Screenart\Musedock\Security\RateLimiter::checkDual($identifier,$key);
        if(empty($limit['allowed']))return;
        $a=Forms::query('SELECT password FROM admins WHERE email=? AND tenant_id=? LIMIT 1',[$email,Forms::tenant()])->fetch(PDO::FETCH_ASSOC);
        if(!$a)return;
        if(!password_verify($password,(string)$a['password'])){\Screenart\Musedock\Security\RateLimiter::incrementDual($identifier,$key);return;}
        $_POST['email']=$email;$_POST['password']=$password;
        // Entra desde la web y se queda en la web; al panel va desde el menú de su círculo.
        $_SESSION['auth_return_to']=site_setting('festival_organizer_portal_enabled','0')==='1'?'/organizer/festivals':'/';
        (new \Screenart\Musedock\Controllers\Tenant\AuthController())->login();exit;
    }
    public function authenticate(): string {
        Forms::csrf();Forms::throttle('member-login',6);
        // Auditoría 2026-11-30: además del límite por IP, límite por cuenta (10 fallos / 15 min
        // desde cualquier IP) contra el reparto del ataque entre muchas direcciones.
        $id=trim(is_string($_POST['identifier']??null)?$_POST['identifier']:'');
        $accountKey='md:'.Forms::tenant().':member-account:'.hash('sha256',strtolower($id));
        if($id!==''&&!\Screenart\Musedock\Security\RateLimiter::check($accountKey,10,15))return $this->login('Demasiados intentos para esta cuenta. Inténtalo dentro de 15 minutos o recupera la contraseña.',$id,429);
        $m=Members::login($id,is_string($_POST['password']??null)?$_POST['password']:'',($_POST['remember']??'')==='1');
        if(!$m)$this->adminLogin($id,is_string($_POST['password']??null)?$_POST['password']:'');
        if(!$m&&$id!=='')\Screenart\Musedock\Security\RateLimiter::increment($accountKey,15);
        if($m)\Screenart\Musedock\Security\RateLimiter::clear($accountKey);
        if(!$m)return $this->login(Forms::tr('Email o contraseña incorrectos. Si te acabas de registrar, tu cuenta puede estar pendiente de aprobación por la organización.','Wrong email or password. If you have just signed up, your account may be awaiting approval.'),trim((string)($_POST['identifier']??'')),401);
        header('Location: '.(site_setting('festival_organizer_portal_enabled','0')==='1'?'/organizer/festivals':'/members/account'),true,303);return '';
    }
    /** Datos básicos editables. Una extensión puede reducirlos si ya los pide en su propia ficha. */
    private static function accountFields(): array {
        $fields=[['key'=>'first_name','type'=>'text','label'=>'Nombre'],['key'=>'last_name','type'=>'text','label'=>'Apellidos'],['key'=>'DNI','type'=>'text','label'=>'DNI / pasaporte privado'],['key'=>'country','type'=>'text','label'=>'País'],['key'=>'Provincia','type'=>'text','label'=>'Provincia'],['key'=>'PoblacionV','type'=>'text','label'=>'Población'],['key'=>'CP_V','type'=>'text','label'=>'Código postal'],['key'=>'Telefono','type'=>'tel','label'=>'Teléfono privado'],['key'=>'Direccion','type'=>'text','label'=>'Dirección privada'],['key'=>'PaginaWeb','type'=>'url','label'=>'Web'],['key'=>'ProfesionPasionPrincipales','type'=>'text','label'=>'Actividad artística']];
        return function_exists('apply_filters')?apply_filters('musedock_members_account_fields',$fields):$fields;
    }
    /** El directorio básico sobra cuando una extensión publica sus propias fichas. */
    private static function basicDirectory(): bool { return !function_exists('apply_filters')||(bool)apply_filters('musedock_members_basic_directory',true); }
    public function account(): string {
        $m=Members::current();if(!$m){header('Location: /members/login',true,303);return '';}
        $p=json_decode($m['profile'],true)?:[];$p['display_name']=$m['display_name'];
        $fields=array_merge([['key'=>'display_name','type'=>'text','label'=>Forms::tr('Nombre mostrado','Display name'),'required'=>true]],self::accountFields());
        $photo=!empty($p['profile_photo'])?'<img src="/members/photo/'.(int)$m['id'].'" alt="Foto de perfil" width="120" height="120">':'';
        $body=$photo.'<p>'.Forms::e($m['email']).'. '.Forms::tr('Tus datos de contacto e identificación son privados.','Your contact and identification details are private.').'</p><form method="post" action="/members/account">'.csrf_field().Forms::fields($fields,$p)
            .(self::basicDirectory()?'<p>La publicación en el directorio está desactivada por defecto. Si autorizas que aparezca tu perfil, solo se muestra el nombre y tipo de asociado.</p><label><input type="checkbox" name="public_profile" value="1"'.((int)$m['public_profile']?' checked':'').'> Mostrar mi nombre en el directorio público</label>':'').'<button>'.Forms::tr('Guardar','Save').'</button></form>';
        return Forms::page(Forms::tr('Mi cuenta','My account'),$this->nav().$this->extend('account',$body,$m).'<form method="post" action="/members/logout">'.csrf_field().'<button class="md-quiet">'.Forms::tr('Cerrar sesión','Log out').'</button></form>');
    }
    public function update(): string {
        Forms::csrf();$m=Members::current();if(!$m)return Forms::page('No autorizado','',401);
        $p=json_decode($m['profile'],true)?:[];$name=trim((string)($_POST['display_name']??''));if($name===''||strlen($name)>255)return Forms::page('Nombre inválido','',422);
        foreach(array_column(self::accountFields(),'key') as $k){$v=$_POST[$k]??'';if(!is_string($v)||strlen($v)>1000)return Forms::page('Dato inválido','',422);$p[$k]=$v;}
        if(($p['PaginaWeb']??'')!==''&&(!filter_var($p['PaginaWeb'],FILTER_VALIDATE_URL)||!in_array(parse_url($p['PaginaWeb'],PHP_URL_SCHEME),['http','https'],true)))return Forms::page('Web inválida','',422);
        $public=self::basicDirectory()?(($_POST['public_profile']??'')==='1'?1:0):(int)$m['public_profile'];
        Forms::query('UPDATE md_members SET display_name=?,profile=?,public_profile=? WHERE id=? AND tenant_id=?',[$name,json_encode($p,JSON_UNESCAPED_UNICODE),$public,$m['id'],Forms::tenant()]);if(function_exists('do_action'))do_action('musedock_members_updated',(int)$m['id']);header('Location: /members/account',true,303);return '';
    }
    /** Salir desde la web, socio o administrador: siempre se vuelve al acceso de la web. */
    public function logout(): string {
        Forms::csrf();unset($_SESSION['md_members'][Forms::tenant()]);if(empty($_SESSION['md_members']))unset($_SESSION['persistent']);
        if(UserMenu::admin())(new \Screenart\Musedock\Controllers\Tenant\AuthController())->logout('/members/login'); // termina la petición
        session_regenerate_id(true);header('Location: /members/login',true,303);return '';
    }
    /** El formulario se repinta con lo ya escrito si algo falla (nunca la contraseña). */
    public function register(array $values=[],array $errors=[],int $status=200): string {
        if(!Members::registrationEnabled())return Forms::page('Registro no disponible','',404);
        $f=$this->registrationForm();if(!$f)return Forms::page('Registration unavailable','',404);
        $f=Forms::localize($f);$es=($f['locale']??'')==='es';$association=$f['slug']==='international-associate';
        $title=$association?'International associate registration':(string)$f['title'];$intro=$association?'Your application is subject to approval by the association.':(string)($f['description']??'');
        $steps=array_values(array_filter(Forms::steps(json_decode($f['fields'],true)?:[]),static fn($s)=>!$s['deferred']));
        $password='<label>'.($es?'Contraseña (mínimo 12 caracteres)':'Password (minimum 12 characters)').Forms::mark($es).'<input type="password" name="password" minlength="12" maxlength="4096" required autocomplete="new-password"></label><label>'.($es?'Repetir contraseña':'Repeat password').Forms::mark($es).'<input type="password" name="password_confirmation" required autocomplete="new-password"></label>';
        $legal='<div class="md-trap"><input name="contact_website" tabindex="-1" autocomplete="off"></div><p><a href="/privacy" target="_top">'.($es?'Información de privacidad':'Privacy information').'</a></p><label><input type="checkbox" name="privacy_ack" value="1" required> '.($es?'He leído la información de privacidad.':'I have read the privacy information.').'</label>';
        $submit=$es?'Enviar solicitud':'Apply for membership';if(count($steps)>1)$submit=$es?'Crear mi cuenta':'Create my account';
        $labels=array_column(Forms::inputs(json_decode($f['fields'],true)?:[]),'label','key');$list=[];foreach($errors as $k=>$v)$list[]=(isset($labels[$k])?$labels[$k].': ':'').$v;
        $inner=count($steps)>1?Forms::stepped($steps,$values,$password,$legal,$submit,$errors,$es):Forms::fields($steps[0]['fields'],$values,$es?'Selecciona':'Select',Forms::mark($es)).$password.$legal.'<button>'.$submit.'</button>';
        $html=$this->nav().($list?'<div class="md-error" role="alert">'.Forms::e(implode(' · ',$list)).'</div>':'').($intro!==''?'<p>'.Forms::e($intro).'</p>':'').'<form method="post" action="/members/register">'.csrf_field().$inner.'</form>';
        return Forms::page($title,$this->extend('register',$html,$f),$status);
    }
    public function create(): string {
        if(!Members::registrationEnabled())return Forms::page('Registro no disponible','',404);
        Forms::csrf();Forms::throttle('member-register',8);$f=$this->registrationForm();if(!$f)return Forms::page('Unavailable','',404);
        $es=(Forms::localize($f)['locale']??'')==='es';
        if(!empty($_POST['contact_website']))return Forms::page('Application received','Thank you.');
        $fields=Forms::registration(json_decode($f['fields'],true)?:[]);
        [$values,$errors]=Forms::validate($fields,$_POST);$password=is_string($_POST['password']??null)?$_POST['password']:'';
        if(!$es)foreach($errors as $k=>$v)$errors[$k]=$v==='Campo obligatorio'?'required':'check this answer';
        if(($_POST['privacy_ack']??'')!=='1')$errors['privacy']=$es?'Lee la información de privacidad.':'Read the privacy information.';
        if(strlen($password)<12||strlen($password)>4096)$errors['password']=$es?'La contraseña necesita 12 caracteres o más.':'The password needs 12 characters or more.';
        elseif($password!==($_POST['password_confirmation']??''))$errors['password']=$es?'Las contraseñas no coinciden.':'The passwords do not match.';
        if($errors)return $this->register($values,$errors,422);
        try{Members::register($f,$values,$password);}
        catch(\PDOException $e){if($e->getCode()!=='23505'&&$e->getCode()!=='23000')throw $e;return Forms::page($es?'Revisa tu solicitud':'Check your application','<p>'.($es?'Si ya tienes cuenta, entra o recupera la contraseña.':'If you already have an account, use the login or password recovery page.').'</p><p><a href="/members/login" target="_top">'.($es?'Acceder':'Log in').'</a> · <a href="/members/reset" target="_top">'.($es?'Recuperar contraseña':'Recover password').'</a></p>');}
        catch(\InvalidArgumentException $e){return $this->register($values,['form'=>$e->getMessage()],422);}
        // Solo entra si su alta no necesita aprobación; Members::login exige una cuenta aprobada.
        $in=Members::login((string)($values['user_email']??''),$password);
        $title=$in?($es?'Cuenta creada':'Account created'):($es?'Solicitud recibida':'Application received');
        return Forms::page($title,$this->extend('registered','<p>'.($es?'Tu solicitud está pendiente de aprobación. Podrás entrar cuando se apruebe.':'Your application is awaiting review by the association. You can log in once it is approved.').'</p>',$f));
    }
    public function directory(): string {
        $rows=Forms::query("SELECT display_name,member_type FROM md_members WHERE tenant_id=? AND status='approved' AND public_profile=1 ORDER BY display_name LIMIT 100",[Forms::tenant()])->fetchAll(PDO::FETCH_ASSOC);$html=$this->nav().'<ul>';foreach($rows as $m)$html.='<li>'.Forms::e($m['display_name']).' · '.Forms::e($m['member_type']).'</li>';return Forms::page('Directorio de socios',$this->extend('directory',$html.'</ul>'));
    }
    public function legacy($id=''): string { return Forms::toPanel('members'.((int)$id?'/'.(int)$id:'')); }
    /** Pestañas de gestión; las extensiones añaden las suyas. */
    public static function tabs(string $current): string {
        $tabs=['members'=>[Forms::tr('Socios','Members'),Forms::adminUrl('members')],'forms'=>[Forms::tr('Formularios','Forms'),Forms::adminUrl('forms')]];
        if(function_exists('apply_filters'))$tabs=apply_filters('musedock_members_panel_tabs',$tabs);
        $html='<nav class="md-tabs">';foreach($tabs as $k=>[$label,$url])$html.='<a'.($k===$current?' class="active" aria-current="page"':'').' href="'.Forms::e($url).'">'.Forms::e($label).'</a>';return $html.'</nav>';
    }
    private static function states(): array { return ['awaiting_admin_review'=>Forms::tr('Pendiente','Pending'),'approved'=>Forms::tr('Aprobado','Approved'),'rejected'=>Forms::tr('Rechazado','Rejected')]; }
    private static function reviewForm(int $id,string $current): string {
        $html='<form method="post" action="/members/review/'.$id.'">'.csrf_field().'<select name="status" aria-label="'.Forms::tr('Estado','Status').'">';
        foreach(self::states() as $k=>$label)$html.='<option value="'.$k.'"'.($k===$current?' selected':'').'>'.$label.'</option>';
        return $html.'</select><button>'.Forms::tr('Aplicar','Apply').'</button></form>';
    }
    public function admin(): string {
        Forms::admin();$page=max(1,(int)($_GET['page']??1));$rows=Forms::query('SELECT id,display_name,email,member_type,status,source_id FROM md_members WHERE tenant_id=? ORDER BY id LIMIT 51 OFFSET '.(($page-1)*50),[Forms::tenant()])->fetchAll(PDO::FETCH_ASSOC);
        $more=count($rows)>50;$rows=array_slice($rows,0,50);$states=self::states();
        if(!$rows)$html='<p class="md-empty">'.Forms::tr('Todavía no hay socios. Aparecerán aquí cuando alguien se registre.','No members yet. They will appear here when someone registers.').'</p>';
        else{
            $html='<div class="md-scroll"><table><thead><tr><th>'.Forms::tr('Socio','Member').'</th><th>Email</th><th>'.Forms::tr('Tipo','Type').'</th><th>'.Forms::tr('Estado','Status').'</th><th>'.Forms::tr('Revisión','Review').'</th></tr></thead><tbody>';
            foreach($rows as $r)$html.='<tr><td><a href="'.Forms::e(Forms::adminUrl('members/'.$r['id'])).'">'.Forms::e($r['display_name']).'</a></td><td>'.Forms::e($r['email']).'</td><td>'.Forms::e($r['member_type']).'</td><td><span class="md-state md-state-'.Forms::e($r['status']).'">'.Forms::e($states[$r['status']]??$r['status']).'</span></td><td>'.self::reviewForm((int)$r['id'],(string)$r['status']).'</td></tr>';
            $html.='</tbody></table></div>';
        }
        if($page>1||$more)$html.='<nav class="mt-3">'.($page>1?'<a href="?page='.($page-1).'">'.Forms::tr('Anterior','Previous').'</a>':'').($more?'<a href="?page='.($page+1).'">'.Forms::tr('Siguiente','Next').'</a>':'').'</nav>';
        return Forms::panel('MuseDock Members',self::tabs(is_string($_GET['tab']??null)&&$_GET['tab']!==''?$_GET['tab']:'members').$this->extend('manage',$html,['rows'=>$rows]),200,'bi-people');
    }
    public function detail($id): string {
        Forms::admin();$m=Forms::query('SELECT id,display_name,email,username,status,member_type,profile,source,source_id,created_at FROM md_members WHERE id=? AND tenant_id=?',[(int)$id,Forms::tenant()])->fetch(PDO::FETCH_ASSOC);if(!$m)return Forms::panel(Forms::tr('No encontrado','Not found'),'<p class="md-empty">'.Forms::tr('Este socio no existe.','This member does not exist.').'</p>',404,'bi-people');
        $m['profile']=json_decode($m['profile'],true);
        return Forms::panel(Forms::tr('Ficha privada: ','Private record: ').$m['display_name'],self::tabs('members').$this->extend('detail','<nav><a href="'.Forms::e(Forms::adminUrl('members')).'">← '.Forms::tr('Volver a la lista','Back to the list').'</a></nav>'.self::record($m),$m),200,'bi-people');
    }
    /** Datos privados del socio en una tarjeta legible; los campos vacíos no salen. */
    private static function record(array $m): string {
        $labels=['id'=>'ID','display_name'=>Forms::tr('Nombre','Name'),'email'=>'Email','username'=>Forms::tr('Usuario','Username'),'status'=>Forms::tr('Estado','Status'),'member_type'=>Forms::tr('Tipo','Type'),'source'=>Forms::tr('Origen','Source'),'source_id'=>Forms::tr('ID de origen','Source ID'),'created_at'=>Forms::tr('Alta','Joined')];
        $m['status']=self::states()[$m['status']]??$m['status'];$profile=is_array($m['profile']??null)?$m['profile']:[];unset($m['profile']);$html='';
        foreach([$m,$profile] as $group)foreach($group as $k=>$v){
            if($v===null||$v===''||$v===[])continue;
            $text=is_array($v)?(array_is_list($v)&&!array_filter($v,'is_array')?implode(', ',$v):json_encode($v,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)):(is_bool($v)?Forms::tr($v?'Sí':'No',$v?'Yes':'No'):(string)$v);
            $html.='<dt>'.Forms::e($group===$m?($labels[$k]??$k):$k).'</dt><dd>'.Forms::e($text).'</dd>';
        }
        return '<section class="md-card"><header><h2>'.Forms::tr('Datos de la cuenta','Account details').'</h2></header><div class="md-card-body"><dl class="md-data">'.$html.'</dl></div></section>';
    }
    public function review($id): string {
        Forms::admin();Forms::csrf();$status=(string)($_POST['status']??'');if(!in_array($status,['approved','awaiting_admin_review','rejected'],true))return Forms::panel(Forms::tr('Estado inválido','Invalid status'),'',422,'bi-people');
        $previous=(string)Forms::query('SELECT status FROM md_members WHERE id=? AND tenant_id=?',[(int)$id,Forms::tenant()])->fetchColumn();
        $db=Forms::db();$db->beginTransaction();try{$q=Forms::query('UPDATE md_members SET status=?,session_version=session_version+1 WHERE id=? AND tenant_id=?',[$status,(int)$id,Forms::tenant()]);if($q->rowCount())Forms::query('INSERT INTO md_member_audit (tenant_id,member_id,actor_id,action) VALUES (?,?,?,?)',[Forms::tenant(),(int)$id,(int)(\Screenart\Musedock\Security\SessionSecurity::getAuthenticatedUser()['id']??0),$status]);$db->commit();}catch(\Throwable $e){$db->rollBack();throw $e;}
        if(function_exists('do_action'))do_action('musedock_members_reviewed',(int)$id,$status,$previous);
        header('Location: '.Forms::adminUrl('members'),true,303);return '';
    }
    public function photo($id): string {
        Forms::noCache();$m=Members::current();if(!$m||(int)$m['id']!==(int)$id){http_response_code(403);return '';}
        $p=json_decode($m['profile'],true)?:[];$name=$p['profile_photo']??'';
        if(!is_string($name)||basename($name)!==$name||!preg_match('/^[a-z0-9_.-]+\.(?:jpe?g|png|gif|webp)$/i',$name)||!ctype_digit((string)$m['source_id'])){http_response_code(404);return '';}
        $dir=APP_ROOT.'/storage/tenants/'.Forms::tenant().'/private/musedock-members/legacy-media/'.$m['source_id'];$path=$dir.'/'.$name;
        if(!is_file($path)||is_link($path)){http_response_code(404);return '';}
        $mime=(new \finfo(FILEINFO_MIME_TYPE))->file($path);if(!in_array($mime,['image/jpeg','image/png','image/webp','image/gif'],true)){http_response_code(404);return '';}
        header('Content-Type: '.$mime);header('Content-Length: '.filesize($path));readfile($path);return '';
    }
    public function reset(): string {
        $token=(string)($_GET['token']??'');$body=$this->nav();
        if($token!=='')$body.='<form method="post" action="/members/reset-password">'.csrf_field().'<input type="hidden" name="token" value="'.Forms::e($token).'"><label>'.Forms::tr('Nueva contraseña','New password').'<input type="password" name="password" required minlength="12" maxlength="4096" autocomplete="new-password"></label><button>'.Forms::tr('Guardar contraseña','Save password').'</button></form>';
        else $body.='<form method="post" action="/members/reset">'.csrf_field().'<label>Email<input type="email" name="email" required maxlength="254"></label><button>'.Forms::tr('Enviarme el enlace','Send me the link').'</button></form>';
        return Forms::page(Forms::tr('Recuperar contraseña','Reset password'),$body);
    }
    public function requestReset(): string {
        Forms::csrf();Forms::throttle('member-reset',4);$email=strtolower(trim((string)($_POST['email']??'')));$m=Forms::query('SELECT id,email FROM md_members WHERE tenant_id=? AND email=?',[Forms::tenant(),$email])->fetch(PDO::FETCH_ASSOC);
        if($m){$raw=bin2hex(random_bytes(32));Forms::query('INSERT INTO md_member_tokens (tenant_id,member_id,token_hash,expires_at) VALUES (?,?,?,?)',[Forms::tenant(),$m['id'],hash('sha256',$raw),date('Y-m-d H:i:s',time()+3600)]);
            $q=Forms::query('SELECT domain FROM tenants WHERE id=?',[Forms::tenant()]);$domain=$q->fetchColumn();$url='https://'.$domain.'/members/reset?token='.rawurlencode($raw);
            $ok=\Screenart\Musedock\Mail\Mailer::send($m['email'],'Recuperación de acceso','<p>Has solicitado recuperar tu acceso. El enlace caduca en una hora. Si no has sido tú, ignora este mensaje.</p><p><a href="'.Forms::e($url).'">Cambiar contraseña</a></p>','Recuperación de acceso: '.$url,null,null,Forms::tenant());
            if(!$ok)Forms::query('DELETE FROM md_member_tokens WHERE tenant_id=? AND token_hash=?',[Forms::tenant(),hash('sha256',$raw)]);
        }
        return Forms::page('Revisa tu correo','<p>Si la dirección corresponde a una cuenta y el correo está operativo, recibirás instrucciones. Si no llegan, contacta con la asociación.</p>');
    }
    public function resetPassword(): string {
        Forms::csrf();Forms::throttle('member-reset-apply',6);$password=(string)($_POST['password']??'');$raw=(string)($_POST['token']??'');if(strlen($password)<12||strlen($password)>4096||!preg_match('/^[a-f0-9]{64}$/',$raw))return Forms::page('Datos inválidos','',422);
        $db=Forms::db();$db->beginTransaction();try{$t=Forms::query('SELECT * FROM md_member_tokens WHERE tenant_id=? AND token_hash=? AND used_at IS NULL AND expires_at>CURRENT_TIMESTAMP FOR UPDATE',[Forms::tenant(),hash('sha256',$raw)])->fetch(PDO::FETCH_ASSOC);if(!$t){$db->rollBack();return Forms::page('Enlace caducado o utilizado','',422);}
            Forms::query('UPDATE md_members SET password_hash=?,session_version=session_version+1 WHERE id=? AND tenant_id=?',[password_hash($password,PASSWORD_DEFAULT),$t['member_id'],Forms::tenant()]);Forms::query('UPDATE md_member_tokens SET used_at=CURRENT_TIMESTAMP WHERE member_id=? AND tenant_id=? AND used_at IS NULL',[$t['member_id'],Forms::tenant()]);$db->commit();}catch(\Throwable $e){$db->rollBack();throw $e;}
        return Forms::page('Contraseña actualizada',$this->nav().'<p>Ya puedes acceder si tu cuenta está aprobada.</p>');
    }
}
