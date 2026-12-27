<?php
require __DIR__.'/bootstrap.php';
$bladeFile=$argv[1]??APP_ROOT.'/vendor/eftec/bladeone/lib/BladeOne.php';
if (!is_file($bladeFile)) throw new RuntimeException('Instala BladeOne o indica su fichero de biblioteca como argumento.');
require $bladeFile;
function csrf_field(){return '<input type="hidden" name="_csrf" value="test-csrf">';}
function __($key){return $key;}
function detectLanguage(){return 'es';}
function admin_path(){return 'admin';}
function route($name){
    if ($name==='settings') return '/musedock/settings';
    if ($name==='tenant-defaults.index') return '/musedock/settings/tenant-defaults';
    if (str_starts_with($name,'settings.')) return '/musedock/settings/'.substr($name,9);
    throw new RuntimeException('Unexpected route '.$name);
}
$directory=sys_get_temp_dir().'/cms-mcp-views-'.bin2hex(random_bytes(8)); mkdir($directory,0700);
try {
    foreach (['Superadmin','Tenant'] as $mode) {
        $blade=new eftec\bladeone\BladeOne(APP_ROOT.'/core/Views/'.$mode,$directory,eftec\bladeone\BladeOne::MODE_SLOW);
        $source=file_get_contents(APP_ROOT.'/core/Views/'.$mode.'/mcp/direct.blade.php');
        $source=str_replace("@extends('layouts.app')",'', $source);
        $source=str_replace(["@section('title', $".'title)',"@section('content')","@endsection","@push('scripts')","@endpush"],'',$source);
        $data=['resourceOptions'=>['main'=>'Dominio principal','plugin:cross-publisher'=>'Cross Publisher'],'schedules'=>[],'title'=>'MCP','resource'=>['id'=>'plugin:cross-publisher','name'=>'Plugin','url'=>'https://cms.example/mcp/cross-publisher','enabled'=>false,'allow_drafts'=>false,'owned_sites'=>[1],'revision'=>1],
            'tenantMode'=>$mode==='Tenant','base'=>'/musedock/settings/mcp','back'=>'/musedock/settings/mcp?resource=plugin%3Across-publisher','deploymentEnabled'=>false,'pluginInstalled'=>true,'error'=>null,
            'newClient'=>['id'=>'test-client','secret'=>'<secret&test>'],'scopes'=>['musedock-cms:read','musedock-cms:drafts:create'],
            'sites'=>[['id'=>1,'name'=>'Site','domain'=>'a.example','group_id'=>10]],'groups'=>[['id'=>10,'name'=>'Grupo']],'siteDetails'=>[1=>['alias'=>'alias.example','langs'=>'ES + CA']],'siteNames'=>[1=>'Site'],
            'clients'=>[['id'=>'test-client','name'=>'<script>evil</script>','callback'=>'https://client.example/callback','enabled'=>true,'scopes'=>['musedock-cms:read']]],
            'grants'=>[['id'=>'g','client'=>'test-client','active'=>true,'resource_revision'=>1]],
            'requests'=>[['id'=>'req','expires'=>time()+600,'payload'=>['plan'=>['content'=>'<script>evil</script>']]]],
            'events'=>[['created'=>time(),'action'=>'request.created','detail'=>'{}']]];
        $data['imageOptions']=['provider_name'=>'MiniMax','model'=>'image-01','qualities'=>['standard'],'sizes'=>['1792x1024'],'custom_size_constraints'=>['minimum'=>512,'maximum'=>2048,'multiple_of'=>8]];
        $data['imagePrompts']=[['filename'=>'test.png','url'=>'/media/p/test/png','generation'=>['prompt'=>'<script>evil</script>','provider_name'=>'MiniMax','model'=>'image-01','requested_size'=>'1792x1024'],'resolution'=>['width'=>1792,'height'=>1024]]];
        $data['clients'][]=['id'=>'revoked-client','name'=>'Acceso anterior','callback'=>'https://client.example/old','enabled'=>false,'scopes'=>['musedock-cms:read']];
        $html=$blade->runString($source,$data);
        if (!str_contains($html,'Accesos (1)') || !str_contains($html,'Historial de accesos revocados (1)') || substr_count($html,'name="client" value="revoked-client"')!==0 || str_contains($html,'Festivales')) throw new RuntimeException('Incorrect active count, editable revoked access or personalized example.');
        if (!str_contains($html,'data-mcp-tab="access"') || !str_contains($html,'id="mcp-create-access"') || !str_contains($html,'list_image_prompts')) throw new RuntimeException('Falta la navegación de accesos o el historial de imágenes.');
        if (!str_contains($html,'Opciones de Ajustes')) throw new RuntimeException('Falta navegación de ajustes.');
        if (!str_contains($html,'name="_csrf"') || str_contains($html,'<script>evil</script>') || !str_contains($html,'&lt;script&gt;evil&lt;/script&gt;') || !str_contains($html,'type="password"')) throw new RuntimeException('Fallo de render o escape de la vista '.$mode);
        // Cada permiso sale una vez al crear y otra al editar, y solo «leer» viene marcado al crear.
        $policy=\Screenart\Musedock\Services\Mcp\Direct\Policy::class;
        foreach ($policy::scopes('plugin:cross-publisher') as $scope) if (substr_count($html,'name="scopes[]" value="'.$scope.'"')!==2) throw new RuntimeException('Permiso sin casilla: '.$scope);
        if (preg_match_all('~name="scopes\[\]" value="([^"]+)"[^>]*checked~',$html,$marked)!==2 || array_unique($marked[1])!==[$policy::READ]) throw new RuntimeException('Un acceso nuevo debe empezar solo con lectura.');
        if ($mode==='Superadmin') {
            if (str_contains($html,'Paso 1') || str_contains($html,'owned_sites[]') || str_contains($html,'groups[]')) throw new RuntimeException('Los sitios se deben elegir solo en cada acceso.');
            // Nuevo acceso + editor del acceso existente, con alias e idioma.
            if (substr_count($html,'name="sites[]" value="1"')!==2 || substr_count($html,'alias.example · ES + CA')!==2) throw new RuntimeException('Falta el selector de sitios al crear o editar.');
        }
        $data['sites']=[];
        $html=$blade->runString($source,$data);
        if (!str_contains($html,'Accesos (1)') || !str_contains($html,'Historial de accesos revocados (1)') || substr_count($html,'name="client" value="revoked-client"')!==0 || str_contains($html,'Festivales')) throw new RuntimeException('Incorrect active count, editable revoked access or personalized example.');
        if (!str_contains($html,'Todavía no hay sitios disponibles') || str_contains($html,'name="sites[]"')) throw new RuntimeException('No se explica la falta de sitios guardados.');
        $data['resource']['id']='main'; $data['sites']=[]; $data['groups']=[];
        $html=$blade->runString($source,$data);
        if (!str_contains($html,'Accesos (1)') || !str_contains($html,'Historial de accesos revocados (1)') || substr_count($html,'name="client" value="revoked-client"')!==0 || str_contains($html,'Festivales')) throw new RuntimeException('Incorrect active count, editable revoked access or personalized example.');
        if (str_contains($html,'Paso 1') || str_contains($html,'Sitios de este acceso')) throw new RuntimeException('El dominio principal muestra selección de otros sitios.');
    }
    echo "PASS: 2 Blade views rendered, CSRF fields, HTML escaping and hidden secrets.\n";
} finally {
    foreach (glob($directory.'/*') as $file) if (is_file($file)) unlink($file);
    rmdir($directory);
}
