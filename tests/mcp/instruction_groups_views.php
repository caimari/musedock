<?php
putenv('MCP_TEST_PG_DSN');putenv('MCP_TEST_MYSQL_DSN');require __DIR__.'/bootstrap.php';fixture();
require APP_ROOT.'/vendor/eftec/bladeone/lib/BladeOne.php';use Screenart\Musedock\Services\TranslationService;
function __($key,$args=[]){return TranslationService::get($key,$args);}function csrf_field(){return '<input name="_token" value="fixture-token">';}function csrf_token(){return 'fixture-token';}
$b=new eftec\bladeone\BladeOne('/tmp','/tmp/instruction-group-view-cache');$count=0;
$sites=[['id'=>1,'name'=>'Culture Site','domain'=>'a.example','publishing_group_id'=>10,'publishing_group_name'=>'Publishing A','instruction_group_id'=>1,'instruction_group_name'=>'Culture'],['id'=>2,'name'=>'Technology Site','domain'=>'b.example','publishing_group_id'=>10,'publishing_group_name'=>'Publishing A','instruction_group_id'=>2,'instruction_group_name'=>'Technology'],['id'=>3,'name'=>'Unassigned Site','domain'=>'c.example','publishing_group_id'=>10,'publishing_group_name'=>'Publishing A','instruction_group_id'=>null,'instruction_group_name'=>null]];
$group=['id'=>1,'name'=>'Culture <test>','description'=>'Description','body'=>"# Private rules\n<unsafe>",'enabled'=>0,'member_count'=>1];
$render=function(string $file,array $data)use($b){$s=file_get_contents(APP_ROOT.'/core/Views/Superadmin/plugins/cross-publisher/'.$file);$s=preg_replace('/^@extends\([^\n]*\)\s*|^@section\(\'title\'[^\n]*\)\s*|^@section\(\'content\'\)\s*|^@endsection\s*|^[ \t]*@include\([^\n]*\)[ \t]*$/m','',$s);return str_replace(['&aacute;','&iacute;','&uacute;','&oacute;'],['á','í','ú','ó'],$b->runString($s,$data));};
foreach(['es','en'] as $locale){
 TranslationService::load($locale,'superadmin');
 $edit=$render('instruction-groups/edit.blade.php',['group'=>$group,'sites'=>$sites]);
 if(!str_contains($edit,'Culture &lt;test&gt;')||!str_contains($edit,$locale==='es'?'Editar guía común':'Edit shared guide'))throw new RuntimeException('Edit view language/escaping failed');
 file_put_contents('/tmp/instruction-groups-edit-'.$locale.'.html','<!doctype html><meta charset="utf-8"><html lang="'.$locale.'"><body>'.$edit.'</body></html>');$count++;
 $rows=array_map(fn($x)=>$x+['guide'=>$x['instruction_group_id']?'off':'none','own'=>'off','receives'=>'none'],$sites);
 $index=$render('instruction-groups/index.blade.php',['groups'=>[$group],'sites'=>$rows,'siteDetails'=>[],'drafts'=>[['id'=>1,'name'=>'English draft','locale'=>'en','body'=>'Draft <text>']]]);
 if(!str_contains($index,$locale==='es'?'Crear una guía a partir de este borrador':'Create a guide from this draft'))throw new RuntimeException('Draft action missing');
 file_put_contents('/tmp/instruction-groups-index-'.$locale.'.html','<!doctype html><meta charset="utf-8"><html lang="'.$locale.'"><body>'.$index.'</body></html>');$count++;
 $one=$render('instruction-groups/site.blade.php',['site'=>$rows[0],'groups'=>[$group],'guide'=>$group,'own'=>['enabled'=>0,'body'=>'Own <b>'],'layers'=>[]]);
 if(!str_contains($one,'Own &lt;b&gt;')||!preg_match('/value="1" selected/',$one)||!str_contains($one,$locale==='es'?'Esta guía está apagada':'This guide is off'))throw new RuntimeException('Site view failed');$count++;
 $new=$render('instruction-groups/edit.blade.php',['group'=>['id'=>0,'name'=>'','description'=>'','body'=>'','enabled'=>0],'sites'=>$sites]);
 if(preg_match('/name="sites\[\]"[^>]*\schecked/',$new))throw new RuntimeException('New group must not assign sites');$count++;
 foreach(['index','create','edit'] as $type){
  $publishing=$render('groups/'.$type.'.blade.php',['groups'=>[(object)['id'=>10,'name'=>'Publishing A','description'=>'Description','default_language'=>'es','member_count'=>2,'auto_sync_enabled'=>0]],'group'=>(object)['id'=>10,'name'=>'Publishing A','description'=>'Description','default_language'=>'es','auto_sync_enabled'=>0],'members'=>[(object)['id'=>1]],'availableTenants'=>[(object)['id'=>1,'name'=>'Culture Site','domain'=>'a.example']]]);
  file_put_contents('/tmp/instruction-groups-publishing-'.$type.'-'.$locale.'.html','<!doctype html><meta charset="utf-8"><body>'.$publishing.'</body>');
  if(str_contains($publishing,'mcp_instructions_body'))throw new RuntimeException('Legacy publishing instructions form remains');
  if(!preg_match($locale==='es'?'/grupos? de publicación/iu':'/publishing groups?/i',html_entity_decode($publishing)))throw new RuntimeException('Publishing relabel missing: '.$type.' '.$locale);$count++;
 }
}
foreach(['instruction-groups/index','instruction-groups/edit','instruction-groups/site','groups/index','groups/create','groups/edit','dashboard','guide','posts/browse','pending-checks'] as $i=>$view){$file='/tmp/instruction-groups-compiled-'.$i.'.php';file_put_contents($file,$b->compileString(file_get_contents(APP_ROOT.'/core/Views/Superadmin/plugins/cross-publisher/'.$view.'.blade.php')));exec('php -l '.escapeshellarg($file).' 2>/dev/null',$out,$status);if($status)throw new RuntimeException('Compiled PHP invalid: '.$view);$count++;}
echo "PASS: {$count} instruction-group view checks; isolated data.\n";
