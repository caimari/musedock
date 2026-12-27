<?php
require_once __DIR__.'/src/Forms.php';
require_once __DIR__.'/src/Controller.php';
if(function_exists('add_filter'))add_filter('the_content',static function($html){
    return preg_replace_callback('/\[musedock-form\s+slug=["\']([a-z0-9-]+)["\']\]/',static function($m){
        $form=\MuseDockForms\Forms::form($m[1]);if(!$form)return '<p>Formulario no disponible.</p>';
        return '<iframe class="md-form-frame" src="/md-forms/form/'.rawurlencode($m[1]).'" title="'.\MuseDockForms\Forms::e($form['title']).'" width="100%" height="1250" style="border:0;width:100%;max-width:100%" loading="lazy"></iframe><script src="/assets/modules/musedock-forms/parent.js" defer></script>';
    },$html);
},15);
require_once __DIR__.'/../module-menu-helper.php';
// Con Members activo en el sitio, los formularios son una pestaña suya; sin él, tienen su propia entrada en el menú.
(static function (): void {
    $tenant=(int)(function_exists('tenant_id')?(tenant_id()??0):0);$inMembers=false;
    if($tenant>0)try{$inMembers=(bool)\MuseDockForms\Forms::query("SELECT 1 FROM tenant_modules tm JOIN modules m ON m.id=tm.module_id WHERE m.slug='musedock-members' AND m.active=1 AND tm.enabled=1 AND tm.tenant_id=?",[$tenant])->fetchColumn();}catch(\Throwable $e){$inMembers=false;}
    register_module_admin_menu(['module_slug'=>'musedock-forms','menu_slug'=>'musedock-forms','title'=>'MuseDock Forms','superadmin_url'=>'/musedock/modules','tenant_url'=>'{admin_path}/forms','icon'=>'bi-ui-checks','icon_type'=>'bi','order'=>62,'show_in_superadmin'=>false,'show_in_tenant'=>!$inMembers,'permission'=>'custom_forms.manage']);
})();
