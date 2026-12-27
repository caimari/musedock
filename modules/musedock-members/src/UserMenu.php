<?php
namespace MuseDockMembers;
use MuseDockForms\Forms;
/**
 * Menú de la persona que ha entrado, para la cabecera del sitio: círculo con su foto o inicial y desplegable.
 * El tema solo pinta apply_filters('theme_user_menu','',$mobile); si este módulo no está activo, no sale nada.
 * Otros módulos añaden sus secciones con el filtro musedock_members_user_menu: clave => [texto, enlace].
 */
final class UserMenu
{
    public static function html(string $html='',bool $mobile=false): string {
        // Los visitantes sin sesión no la abren aquí: así sus páginas siguen pudiendo salir de la caché.
        if($html!==''||empty($_COOKIE[session_name()]))return $html;
        // El portal de festivales ya tiene su propio menú en la cabecera.
        if(site_setting('festival_organizer_portal_enabled','0')==='1')return $html;
        try{return self::render($mobile);}catch(\Throwable $e){error_log('members user menu: '.$e->getMessage());return $html;}
    }
    /** Administrador de ESTE sitio con sesión en el panel. */
    public static function admin(): ?array {
        $a=\Screenart\Musedock\Security\SessionSecurity::getAuthenticatedUser();
        return ($a['type']??'')==='admin'&&(int)($a['tenant_id']??0)===Forms::tenant()?$a:null;
    }
    private static function render(bool $mobile): string {
        $m=Members::current();$admin=self::admin();if(!$m&&!$admin)return '';
        $name=trim((string)($m['display_name']??$admin['name']??$admin['email']??''))?:'?';$items=[];$avatar='';
        if($m){
            $items=['account'=>[Forms::tr('Mi cuenta','My account'),'/members/account'],'password'=>[Forms::tr('Cambiar contraseña','Change password'),'/members/reset']];
            if(function_exists('apply_filters')){$items=(array)apply_filters('musedock_members_user_menu',$items,$m);$avatar=(string)apply_filters('musedock_members_user_avatar','',$m);}
        }
        if($admin)$items['admin']=[Forms::tr('Panel de administración','Admin panel'),Forms::adminUrl('dashboard')];
        $links='';foreach($items as $item)if(is_array($item)&&isset($item[0],$item[1])&&preg_match('#^/(?!/)#',(string)$item[1]))$links.='<a href="'.Forms::e($item[1]).'">'.Forms::e($item[0]).'</a>';
        $out=Forms::tr('Cerrar sesión','Log out');
        $links.='<form method="post" action="/members/logout">'.csrf_field().'<button type="submit" class="md-user-out">'.$out.'</button></form>';
        $face='<span class="md-user-av">'.(preg_match('#^/(?!/)#',$avatar)?'<img src="'.Forms::e($avatar).'" alt="">':Forms::e(mb_strtoupper(mb_substr($name,0,1)))).'</span>';
        if($mobile)return self::css().'<div class="md-user-mobile"><p>'.$face.'<strong>'.Forms::e($name).'</strong></p>'.$links.'</div>';
        return self::css().'<details class="md-user"><summary aria-label="'.Forms::e(Forms::tr('Menú de ','Menu for ').$name).'" title="'.Forms::e($name).'">'.$face.'<svg viewBox="0 0 16 16" width="12" height="12" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m2 5 6 6 6-6"/></svg></summary><div class="md-user-menu"><p>'.Forms::e($name).'</p>'.$links.'</div></details>'
            .'<script>document.addEventListener("click",function(e){document.querySelectorAll("details.md-user[open]").forEach(function(d){if(!d.contains(e.target))d.removeAttribute("open")})});document.addEventListener("keydown",function(e){if(e.key==="Escape")document.querySelectorAll("details.md-user[open]").forEach(function(d){d.removeAttribute("open");d.firstElementChild.focus()})});</script>';
    }
    /** Solo viaja con la sesión abierta. También retira «Acceder» de los menús: ya no hace falta. */
    private static function css(): string {
        static $sent=false;if($sent)return '';$sent=true;
        return '<style>li:has(>a[href$="/members/login"]){display:none!important}.musedock-header :has(.md-user){overflow:visible!important}'
            .'.md-user{position:relative;margin-left:.75rem;font-size:15px;line-height:1.4}.md-user>summary{list-style:none;cursor:pointer;display:flex;align-items:center;gap:.4rem;color:inherit;border-radius:999px}.md-user>summary::-webkit-details-marker{display:none}'
            .'.md-user>summary svg{transition:transform .2s;color:var(--header-link-color,currentColor)}.md-user[open]>summary svg{transform:rotate(180deg)}'
            .'.md-user-av{width:38px;height:38px;flex:none;border-radius:50%;overflow:hidden;display:flex;align-items:center;justify-content:center;background:var(--md-accent,var(--header-link-hover-color,#334155));color:#fff;font-weight:700}#main-header .md-user .md-user-av,#main-header .md-user .md-user-av img,.md-user-mobile .md-user-av img{overflow:hidden!important;overflow:clip!important}.md-user-av img{display:block;width:38px!important;height:38px!important;min-width:0!important;max-width:none!important;max-height:none!important;margin:0!important;border-radius:50%!important;object-fit:cover!important;object-position:50% 25%}'
            .'.md-user-menu{position:absolute;right:0;top:calc(100% + 10px);min-width:230px;padding:8px;background:#fff;color:#1f2937;border:1px solid rgba(0,0,0,.08);border-radius:12px;box-shadow:0 14px 36px rgba(0,0,0,.18);z-index:1200;text-align:left}'
            .'.md-user-menu p{margin:0 0 6px;padding:8px 12px 10px;border-bottom:1px solid #eceef1;font-weight:700;overflow-wrap:anywhere}.md-user form,.md-user-mobile form{margin:0}'
            .'.md-user-menu a,.md-user-menu button{display:block;width:100%;margin:0;padding:10px 12px;border:0;border-radius:8px;background:none;color:#1f2937;font:inherit;text-align:left;text-decoration:none;cursor:pointer}.md-user-menu a:hover,.md-user-menu button:hover{background:#f3f4f6;color:#1f2937}.md-user-menu .md-user-out{color:#b42318;font-weight:600}'
            .'.md-user-mobile{padding:0 0 12px;margin-bottom:12px;border-bottom:1px solid rgba(0,0,0,.1)}.md-user-mobile p{display:flex;align-items:center;gap:.7rem;margin:0 0 8px}.md-user-mobile a,.md-user-mobile button{display:block;width:100%;padding:10px 0;border:0;background:none;color:inherit;font:inherit;text-align:left;text-decoration:none;cursor:pointer}.md-user-mobile .md-user-out{color:#b42318;font-weight:600}</style>';
    }
}
