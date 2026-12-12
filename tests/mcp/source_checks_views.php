<?php
putenv('MCP_TEST_PG_DSN');putenv('MCP_TEST_MYSQL_DSN');
require __DIR__.'/bootstrap.php';$db=fixture();
require APP_ROOT.'/vendor/eftec/bladeone/lib/BladeOne.php';
use Screenart\Musedock\Services\{PostSources,TranslationService};
function __($key,$replace=[]){return TranslationService::get($key,$replace);}
function csrf_token(){return 'fixture-token';}
function csrf_field(){return '<input name="_token" value="fixture-token">';}
PostSources::save(2,'Private <test> notes',11,'panel',$db,true);
$b=new eftec\bladeone\BladeOne('/tmp','/tmp/source-checks-blade');$count=0;
foreach(['superadmin','tenant'] as $context)foreach(['es','en'] as $locale){
 TranslationService::load($locale,$context);
 $html=$b->runString(file_get_contents(APP_ROOT.'/modules/blog/views/partials/_post_sources.blade.php'),['post'=>(object)['id'=>2],'sourcesAction'=>'/fixture/sources']);
 if(!str_contains($html,$locale==='es'?'Fuentes y notas':'Sources and notes')||!str_contains($html,$locale==='es'?'Guardar ficha':'Save notes')||!str_contains($html,'Private &lt;test&gt; notes'))throw new RuntimeException('Source box translation/escaping failed');
 file_put_contents('/tmp/source-checks-'.$context.'-'.$locale.'.html','<!doctype html><html lang="'.$locale.'"><meta charset="utf-8"><body>'.$html.'</body></html>');$count++;
}
foreach(['es','en'] as $locale){
 TranslationService::load($locale,'superadmin');$rows=[['post_id'=>2,'site_name'=>'Site A','title'=>'Urgent <title>','edit_url'=>'https://a.example/admin/blog/posts/2/edit','status'=>'published','updated_at'=>'2026-12-12T12:00:00Z','updated_via'=>'mcp','urgent'=>true]];
 $source=file_get_contents(APP_ROOT.'/core/Views/Superadmin/plugins/cross-publisher/pending-checks.blade.php');$source=preg_replace('/@extends\([^\n]*\)\n|@section\(\'title\'[^\n]*\)\n|@section\(\'content\'\)\n|@endsection/','',$source);
 $html=$b->runString($source,['error'=>null,'filters'=>[],'groups'=>[['id'=>10,'name'=>'Group A']],'sites'=>[['id'=>1,'group_id'=>10,'name'=>'Site A']],'result'=>['urgent_count'=>1,'total'=>1,'items'=>$rows]]);
 if(!str_contains($html,'table-warning')||!str_contains($html,$locale==='es'?'Pendiente de comprobar':'Pending fact checks'))throw new RuntimeException('Network view failed');
 file_put_contents('/tmp/source-checks-network-'.$locale.'.html','<!doctype html><html lang="'.$locale.'"><meta charset="utf-8"><body>'.$html.'</body></html>');$count++;
}
foreach(['core/Views/Superadmin/plugins/cross-publisher/guide.blade.php','core/Views/Superadmin/plugins/cross-publisher/dashboard.blade.php','core/Views/Superadmin/plugins/cross-publisher/posts/browse.blade.php'] as $i=>$view){$path='/tmp/source-checks-compiled-'.$i.'.php';file_put_contents($path,$b->compileString(file_get_contents(APP_ROOT.'/'.$view)));exec('php -l '.escapeshellarg($path).' 2>/dev/null',$out,$status);if($status)throw new RuntimeException('Compile failed');$count++;}
echo "PASS: {$count} source and network view checks; isolated data.\n";
