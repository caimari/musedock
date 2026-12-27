<?php
putenv('MCP_TEST_PG_DSN');putenv('MCP_TEST_MYSQL_DSN');
require __DIR__.'/bootstrap.php';fixture();
session_save_path(sys_get_temp_dir());
require APP_ROOT.'/vendor/eftec/bladeone/lib/BladeOne.php';
use Screenart\Musedock\Services\TranslationService;
function __($key,$args=[]){return TranslationService::get($key,$args);}
function csrf_field(){return '<input type="hidden" name="_token" value="isolated-test">';}
$_SERVER['REQUEST_URI']='/musedock/settings/mcp';$_SERVER['HTTP_ACCEPT_LANGUAGE']='en-US,en;q=0.9';
TranslationService::setContext('superadmin');
if(TranslationService::getCurrentLocale()!=='es')throw new RuntimeException('Panel default must match Spanish selector');
$_SESSION['superadmin_locale']='en';if(TranslationService::getCurrentLocale()!=='en')throw new RuntimeException('Saved English preference ignored');
$b=new eftec\bladeone\BladeOne('/tmp','/tmp/mcp-instructions-blade-cache');$count=2;
foreach(['Superadmin','Tenant'] as $scope)foreach(['es','en'] as $locale){
 TranslationService::load($locale,strtolower($scope));
 $data=['back'=>'/mcp/direct','url'=>'/mcp/instructions','canEdit'=>true,'available'=>true,'error'=>null,'siteName'=>'site.example','managers'=>[],'layers'=>[],'instructions'=>['enabled'=>0,'body'=>'<private test>']];
 $html=$b->runString(str_replace("@include('partials.mcp_ai_receives', ['layers' => \$layers])",file_get_contents(APP_ROOT.'/core/Views/partials/mcp_ai_receives.blade.php'),file_get_contents(APP_ROOT.'/core/Views/partials/mcp_site_instructions.blade.php')),$data);
 $expected=$locale==='es'?'Instrucciones de site.example':'Instructions for site.example';
 if(!str_contains($html,$expected)||!str_contains($html,'&lt;private test&gt;'))throw new RuntimeException('Localized/escaped view failed');
 $html='<!doctype html><html lang="'.$locale.'"><meta charset="utf-8"><title>'.$expected.'</title><body>'.$html.'</body></html>';
 file_put_contents('/tmp/mcp-instructions-'.strtolower($scope).'-'.$locale.'.html',$html);$count++;
 $s=file_get_contents(APP_ROOT.'/core/Views/'.$scope.'/mcp/direct.blade.php');
 if(str_contains($s,'editorial_guide_id')||str_contains($s,'mcp_editorial_guides'))throw new RuntimeException('Legacy guide UI remains');$count++;
}
foreach(['es','en'] as $locale){
 TranslationService::load($locale,'superadmin');
 $source=file_get_contents(APP_ROOT.'/core/Views/Superadmin/plugins/cross-publisher/instruction-groups/edit.blade.php');
 $source=preg_replace('/^@extends[^\n]*\n|^@section[^\n]*\n|^\s*@include[^\n]*\n|^@endsection/m','',$source);
 $html=$b->runString($source,['group'=>['id'=>1,'name'=>'Group','description'=>'','body'=>'Rules','enabled'=>0],'sites'=>[]]);
 if(!str_contains($html,$locale==='es'?'Editar gu&iacute;a com&uacute;n':'Edit shared guide'))throw new RuntimeException('Instruction group translation failed');$count++;
 if(str_contains(file_get_contents(APP_ROOT.'/core/Views/Superadmin/plugins/cross-publisher/groups/edit.blade.php'),'mcp_instructions_body'))throw new RuntimeException('Publishing form still edits instructions');$count++;
}
foreach(['Superadmin/mcp/direct.blade.php','Tenant/mcp/direct.blade.php','Superadmin/mcp/instructions.blade.php','Tenant/mcp/instructions.blade.php','Superadmin/plugins/cross-publisher/groups/edit.blade.php','Superadmin/plugins/cross-publisher/groups/index.blade.php'] as $i=>$view){
 $compiled=$b->compileString(file_get_contents(APP_ROOT.'/core/Views/'.$view));$path='/tmp/mcp-instructions-compiled-'.$i.'.php';file_put_contents($path,$compiled);exec('php -l '.escapeshellarg($path).' 2>/dev/null',$out,$status);if($status)throw new RuntimeException('Compile failed: '.$view);$count++;
}
echo "PASS: {$count} view, escaping and locale checks; isolated data.\n";
