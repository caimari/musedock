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
        $html='<nav><a href="/">Inicio</a><a href="/members/login">Acceder</a><a href="/members/account">Mi cuenta</a><a href="/members/reset">Recuperar contraseña</a></nav>';
        return function_exists('apply_filters')?(string)apply_filters('musedock_members_navigation',$html):$html;
    }
    public function login(string $error='',string $identifier='',int $status=200): string {
        $eye='<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
        $html=($error!==''?'<div class="md-error" role="alert">'.Forms::e($error).'</div>':'')
            .'<form class="md-login" method="post" action="/members/login">'.csrf_field()
            .'<label>Email o usuario<input name="identifier" value="'.Forms::e($identifier).'" required autocomplete="username" maxlength="254" autofocus></label>'
            .'<label>Contraseña<span class="md-pw"><input id="md-pass" type="password" name="password" required autocomplete="current-password" maxlength="4096"><button type="button" class="md-eye" aria-label="Mostrar u ocultar la contraseña" onclick="var i=document.getElementById(\'md-pass\');i.type=i.type===\'password\'?\'text\':\'password\';this.classList.toggle(\'on\')">'.$eye.'</button></span></label>'
            .'<div class="md-row"><label class="md-check"><input type="checkbox" name="remember" value="1"> Recordarme</label><a href="/members/reset">¿Has olvidado tu contraseña?</a></div>'
            .'<button class="md-block">Acceder</button></form>'
            .(Members::registrationEnabled()?'<p class="md-help md-center">¿Todavía no tienes cuenta? <a href="/members/register">Regístrate</a></p>':'');
        return Forms::page('Acceso',$html,$status);
    }
    /**
     * El administrador del propio sitio puede entrar por este mismo formulario: se comprueban sus credenciales
     * y se delega en el login normal del panel (límite de intentos, 2FA, «recordarme»). Termina en /organizer/festivals.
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
        $_POST['email']=$email;$_POST['password']=$password;$_SESSION['auth_return_to']='/organizer/festivals';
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
        if(!$m)return $this->login('Email o contraseña incorrectos. Si te acabas de registrar, tu cuenta puede estar pendiente de aprobación por la organización.',trim((string)($_POST['identifier']??'')),401);
        header('Location: '.(site_setting('festival_organizer_portal_enabled','0')==='1'?'/organizer/festivals':'/members/account'),true,303);return '';
    }
    public function account(): string {
        $m=Members::current();if(!$m){header('Location: /members/login',true,303);return '';}
        $p=json_decode($m['profile'],true)?:[];$p['display_name']=$m['display_name'];
        $fields=[['key'=>'display_name','type'=>'text','label'=>'Nombre mostrado','required'=>true],['key'=>'first_name','type'=>'text','label'=>'Nombre'],['key'=>'last_name','type'=>'text','label'=>'Apellidos'],['key'=>'DNI','type'=>'text','label'=>'DNI / pasaporte privado'],['key'=>'country','type'=>'text','label'=>'País'],['key'=>'Provincia','type'=>'text','label'=>'Provincia'],['key'=>'PoblacionV','type'=>'text','label'=>'Población'],['key'=>'CP_V','type'=>'text','label'=>'Código postal'],['key'=>'Telefono','type'=>'tel','label'=>'Teléfono privado'],['key'=>'Direccion','type'=>'text','label'=>'Dirección privada'],['key'=>'PaginaWeb','type'=>'url','label'=>'Web'],['key'=>'ProfesionPasionPrincipales','type'=>'text','label'=>'Actividad artística']];
        $photo=!empty($p['profile_photo'])?'<img src="/members/photo/'.(int)$m['id'].'" alt="Foto de perfil" width="120" height="120">':'';
        $body=$this->nav().$photo.'<p>Estado: '.Forms::e($m['status']).'. Tus datos de contacto e identificación son privados.</p><form method="post" action="/members/account">'.csrf_field().Forms::fields($fields,$p).'<p>La publicación en el directorio está desactivada por defecto. Si autorizas que aparezca tu perfil, solo se muestra el nombre y tipo de asociado.</p><label><input type="checkbox" name="public_profile" value="1"'.((int)$m['public_profile']?' checked':'').'> Mostrar mi nombre en el directorio público</label><button>Guardar perfil</button></form><form method="post" action="/members/logout">'.csrf_field().'<button>Cerrar sesión</button></form>';
        return Forms::page('Mi cuenta',$this->extend('account',$body,$m));
    }
    public function update(): string {
        Forms::csrf();$m=Members::current();if(!$m)return Forms::page('No autorizado','',401);
        $p=json_decode($m['profile'],true)?:[];$name=trim((string)($_POST['display_name']??''));if($name===''||strlen($name)>255)return Forms::page('Nombre inválido','',422);
        foreach(['first_name','last_name','DNI','country','Provincia','PoblacionV','CP_V','Telefono','Direccion','PaginaWeb','ProfesionPasionPrincipales'] as $k){$v=$_POST[$k]??'';if(!is_string($v)||strlen($v)>1000)return Forms::page('Dato inválido','',422);$p[$k]=$v;}
        if($p['PaginaWeb']!==''&&(!filter_var($p['PaginaWeb'],FILTER_VALIDATE_URL)||!in_array(parse_url($p['PaginaWeb'],PHP_URL_SCHEME),['http','https'],true)))return Forms::page('Web inválida','',422);
        Forms::query('UPDATE md_members SET display_name=?,profile=?,public_profile=? WHERE id=? AND tenant_id=?',[$name,json_encode($p,JSON_UNESCAPED_UNICODE),($_POST['public_profile']??'')==='1'?1:0,$m['id'],Forms::tenant()]);if(function_exists('do_action'))do_action('musedock_members_updated',(int)$m['id']);header('Location: /members/account',true,303);return '';
    }
    public function logout(): string { Forms::csrf();unset($_SESSION['md_members'][Forms::tenant()]);if(empty($_SESSION['md_members']))unset($_SESSION['persistent']);session_regenerate_id(true);header('Location: /',true,303);return ''; }
    public function register(): string {
        if(!Members::registrationEnabled())return Forms::page('Registro no disponible','',404);
        $f=$this->registrationForm();if(!$f)return Forms::page('Registration unavailable','',404);
        $es=($f['locale']??'')==='es';$t=$es?(string)$f['title']:'International associate registration';$intro=$es?(string)($f['description']??''):'Your application is subject to approval by the association.';
        return Forms::page($t,$this->extend('register',$this->nav().'<p>'.Forms::e($intro).'</p><form method="post" action="/members/register">'.csrf_field().Forms::fields(json_decode($f['fields'],true)?:[]).'<label>'.($es?'Contraseña (mínimo 12 caracteres)':'Password (minimum 12 characters)').'<input type="password" name="password" minlength="12" maxlength="4096" required autocomplete="new-password"></label><label>'.($es?'Repetir contraseña':'Repeat password').'<input type="password" name="password_confirmation" required autocomplete="new-password"></label><div class="md-trap"><input name="contact_website" tabindex="-1" autocomplete="off"></div><p><a href="/privacy" target="_top">'.($es?'Información de privacidad':'Privacy information').'</a></p><label><input type="checkbox" name="privacy_ack" value="1" required> '.($es?'He leído la información de privacidad.':'I have read the privacy information.').'</label><button>'.($es?'Enviar solicitud':'Apply for membership').'</button></form>',$f));
    }
    public function create(): string {
        if(!Members::registrationEnabled())return Forms::page('Registro no disponible','',404);
        Forms::csrf();Forms::throttle('member-register',4);$f=$this->registrationForm();if(!$f)return Forms::page('Unavailable','',404);
        if(!empty($_POST['contact_website']))return Forms::page('Application received','Thank you.');
        [$values,$errors]=Forms::validate(json_decode($f['fields'],true)?:[],$_POST);
        if(($_POST['privacy_ack']??'')!=='1')$errors['privacy']='Read the privacy information.';
        if(($_POST['password']??'')!==($_POST['password_confirmation']??''))$errors['password']='Passwords do not match.';
        if($errors)return Forms::page('Review your application','<p>'.Forms::e(implode(' · ',$errors)).'</p><a href="/members/register">Try again</a>',422);
        try{Members::register($f,$values,(string)($_POST['password']??''));}catch(\PDOException $e){if($e->getCode()!=='23505'&&$e->getCode()!=='23000')throw $e;return Forms::page('Check your application','<p>If you already have an account, use the login or password recovery page.</p>');}catch(\InvalidArgumentException $e){return Forms::page('Review your application',Forms::e($e->getMessage()),422);}
        return Forms::page('Application received',$this->extend('registered','<p>Your application is awaiting review by the association. You can log in once it is approved.</p>',$f));
    }
    public function directory(): string {
        $rows=Forms::query("SELECT display_name,member_type FROM md_members WHERE tenant_id=? AND status='approved' AND public_profile=1 ORDER BY display_name LIMIT 100",[Forms::tenant()])->fetchAll(PDO::FETCH_ASSOC);$html=$this->nav().'<ul>';foreach($rows as $m)$html.='<li>'.Forms::e($m['display_name']).' · '.Forms::e($m['member_type']).'</li>';return Forms::page('Directorio de socios',$this->extend('directory',$html.'</ul>'));
    }
    public function admin(): string {
        Forms::admin();$offset=(max(1,(int)($_GET['page']??1))-1)*50;$rows=Forms::query('SELECT id,display_name,email,member_type,status,source_id FROM md_members WHERE tenant_id=? ORDER BY id LIMIT 50 OFFSET '.$offset,[Forms::tenant()])->fetchAll(PDO::FETCH_ASSOC);
        $html='<nav><a href="/'.Forms::e(admin_path()).'/dashboard">Panel</a><a href="/md-forms/manage">Formularios y solicitudes</a></nav><div class="md-scroll"><table><thead><tr><th>Socio</th><th>Email</th><th>Tipo</th><th>Estado</th><th>Revisión</th></tr></thead><tbody>';
        foreach($rows as $r)$html.='<tr><td><a href="/members/manage/'.$r['id'].'">'.Forms::e($r['display_name']).'</a></td><td>'.Forms::e($r['email']).'</td><td>'.Forms::e($r['member_type']).'</td><td>'.Forms::e($r['status']).'</td><td><form method="post" action="/members/review/'.$r['id'].'">'.csrf_field().'<select name="status"><option value="awaiting_admin_review">Pendiente</option><option value="approved">Aprobar</option><option value="rejected">Rechazar</option></select><button>Aplicar</button></form></td></tr>';
        $page=max(1,(int)($_GET['page']??1));return Forms::page('MuseDock Members',$this->extend('manage',$html.'</tbody></table></div><p><a href="?page='.max(1,$page-1).'">Anterior</a> · <a href="?page='.($page+1).'">Siguiente</a></p>',['rows'=>$rows]));
    }
    public function detail($id): string {
        Forms::admin();$m=Forms::query('SELECT id,display_name,email,username,status,member_type,profile,source,source_id,created_at FROM md_members WHERE id=? AND tenant_id=?',[(int)$id,Forms::tenant()])->fetch(PDO::FETCH_ASSOC);if(!$m)return Forms::page('No encontrado','',404);
        $m['profile']=json_decode($m['profile'],true);return Forms::page('Ficha privada de socio',$this->extend('detail','<a href="/members/manage">Volver</a><pre>'.Forms::e(json_encode($m,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)).'</pre>',$m));
    }
    public function review($id): string {
        Forms::admin();Forms::csrf();$status=(string)($_POST['status']??'');if(!in_array($status,['approved','awaiting_admin_review','rejected'],true))return Forms::page('Estado inválido','',422);
        $db=Forms::db();$db->beginTransaction();try{$q=Forms::query('UPDATE md_members SET status=?,session_version=session_version+1 WHERE id=? AND tenant_id=?',[$status,(int)$id,Forms::tenant()]);if($q->rowCount())Forms::query('INSERT INTO md_member_audit (tenant_id,member_id,actor_id,action) VALUES (?,?,?,?)',[Forms::tenant(),(int)$id,(int)(\Screenart\Musedock\Security\SessionSecurity::getAuthenticatedUser()['id']??0),$status]);$db->commit();}catch(\Throwable $e){$db->rollBack();throw $e;}
        if(function_exists('do_action'))do_action('musedock_members_reviewed',(int)$id,$status);
        header('Location: /members/manage',true,303);return '';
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
        if($token!=='')$body.='<form method="post" action="/members/reset-password">'.csrf_field().'<input type="hidden" name="token" value="'.Forms::e($token).'"><label>Nueva contraseña<input type="password" name="password" required minlength="12" maxlength="4096" autocomplete="new-password"></label><button>Guardar contraseña</button></form>';
        else $body.='<form method="post" action="/members/reset">'.csrf_field().'<label>Email<input type="email" name="email" required maxlength="254"></label><button>Solicitar recuperación</button></form>';
        return Forms::page('Recuperar contraseña',$body);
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
