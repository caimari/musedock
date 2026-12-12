<?php
use Screenart\Musedock\Services\Mcp\Direct\Policy;
// Lo que la documentación pública afirma que hace el MCP propio de un medio (tenant:N), con y sin Cross-Publisher.
// Usa las fixtures aisladas de run.php; no toca datos reales.
$allScopes=Policy::scopes('tenant:1');
$r=$store->resource('tenant:1'); $r['allow_drafts']=true; $r['allow_publishing']=true; $r['allow_mcp_approval']=true; $store->putResource($r);
[$tenantFull]=connection($oauth,'tenant:1',$allScopes,[],[],11);
$names=array_column($tools->catalog($tenantFull),'name');
$claims=[
  'borradores'=>['create_draft','update_draft'],
  'artículos'=>['create_post','update_post','create_and_publish_article'],
  'publicar y programar'=>['publish_post','schedule_post'],
  'categorías y etiquetas'=>['list_categories','list_tags','create_category','update_category','create_tag','update_tag'],
  'medios, subida y portada'=>['list_media','upload_image','set_featured_image'],
  'traducciones'=>['list_translations','save_translation'],
  'solicitudes y aprobaciones'=>['get_request_status','list_requests','approve_request','reject_request'],
];
foreach ($claims as $claim=>$list) foreach ($list as $t) check(in_array($t,$names,true),"tenant:N sin complemento: $claim ($t)");
// Las vistas previas dependen de columnas que las fixtures sqlite no tienen: se comprueba que el catálogo las ofrece cuando están disponibles.
check(Screenart\Musedock\Services\Mcp\Direct\ReviewLinks::available()===(count(array_filter($names,fn($n)=>str_contains($n,'review_link')))>=1),'tenant:N sin complemento: vistas previas para autores cuando la función está disponible');
$upload=array_column($tools->catalog($tenantFull),null,'name')['upload_image']['inputSchema']['properties']; $upload=(array)$upload;
foreach (['url','sha256','credit_author','credit_holder','credit_license','caption','alt_text'] as $f) check(isset($upload[$f]),"upload_image de tenant:N admite $f");
// Lo que solo añade Cross-Publisher
foreach (['list_sites','copy_draft','queue_editorial_summary','create_editorial_summary','get_editorial_brief'] as $t) check(!in_array($t,$names,true),"tenant:N NO ofrece $t (solo con Cross-Publisher)");
$cpScopes=Policy::scopes('plugin:cross-publisher');
$rc=$store->resource('plugin:cross-publisher'); $rc['allow_drafts']=true; $rc['allow_publishing']=true; $store->putResource($rc);
[$cp]=connection($oauth,'plugin:cross-publisher',$cpScopes,[1,2,3],[10]);
$cpNames=array_column($tools->catalog($cp),'name');
foreach (['list_sites','copy_draft','queue_editorial_summary','create_editorial_summary','get_editorial_brief'] as $t) check(in_array($t,$cpNames,true),"Cross-Publisher ofrece $t");
check(in_array('site_id',$tools->catalog($cp)[array_search('create_draft',$cpNames,true)]['inputSchema']['required'],true),'con Cross-Publisher site_id es obligatorio (varios medios)');
$tenantDraft=array_column($tools->catalog($tenantFull),null,'name')['create_draft']['inputSchema'];
check(!in_array('site_id',$tenantDraft['required'],true),'en la conexión de un medio site_id no es obligatorio');
// Con Cross-Publisher siguen estando todas las capacidades de un medio, en cada medio autorizado
foreach (['create_draft','update_draft','create_post','update_post','publish_post','schedule_post','create_category','create_tag','list_media','upload_image','set_featured_image','save_translation','list_requests','approve_request'] as $t) check(in_array($t,$cpNames,true),"Cross-Publisher conserva $t");
