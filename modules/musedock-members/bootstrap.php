<?php
require_once __DIR__.'/../musedock-forms/src/Forms.php';
require_once __DIR__.'/src/Passwords.php';
require_once __DIR__.'/src/Members.php';
require_once __DIR__.'/src/Controller.php';
require_once __DIR__.'/src/UserMenu.php';
require_once __DIR__.'/../module-menu-helper.php';
register_module_admin_menu(['module_slug'=>'musedock-members','menu_slug'=>'musedock-members','title'=>'MuseDock Members','superadmin_url'=>'/musedock/modules','tenant_url'=>'{admin_path}/members','icon'=>'bi-people','icon_type'=>'bi','order'=>63,'show_in_superadmin'=>false,'permission'=>'custom_forms.manage']);
if(function_exists('add_filter')){
    // Círculo de usuario en la cabecera del sitio.
    add_filter('theme_user_menu',static fn($html='',$mobile=false)=>\MuseDockMembers\UserMenu::html((string)$html,(bool)$mobile));
    // Los formularios se gestionan como una pestaña más de Members.
    add_filter('musedock_forms_screen',static fn($body)=>\MuseDockMembers\Controller::tabs('forms').$body);
    add_filter('musedock_forms_usage',static function($use,$form){
        if($use!==null||($form['slug']??'')!==(string)site_setting('musedock_members_registration_form','international-associate'))return $use;
        return ['label'=>\MuseDockForms\Forms::tr('Alta de socios','Member sign-up'),'url'=>'/members/register','deferred'=>false,'locked'=>\MuseDockForms\Forms::IDENTITY];
    });
}
if(function_exists('add_filter'))add_filter('the_content',static function($html){
    return preg_replace_callback('/\[musedock-member\s+view=["\'](login|account|register|directory|reset)["\'](?:\s+type=["\']([a-z][a-z0-9_-]{0,63})["\'])?\]/',static function($m){
        // El marco usa el mismo idioma que la página que lo contiene.
        $lang=\Screenart\Musedock\Services\LanguageUrl::prefixLanguage()||count(\Screenart\Musedock\Services\LanguageUrl::activeLanguages())>1?'?lang='.rawurlencode(detectLanguage()):'';
        // type: qué alta mostrar cuando otro módulo ofrece varias.
        if(($m[2]??'')!=='')$lang.=($lang===''?'?':'&amp;').'profile_type='.rawurlencode($m[2]);
        return '<iframe class="md-form-frame" src="/members/'.$m[1].$lang.'" title="Área de socios" width="100%" height="1250" style="border:0;width:100%;max-width:100%" loading="lazy"></iframe><script src="/assets/modules/musedock-forms/parent.js" defer></script>';
    },$html);
},15);
