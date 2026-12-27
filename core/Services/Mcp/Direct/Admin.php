<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use Screenart\Musedock\Database;
use Screenart\Musedock\Env;
use Screenart\Musedock\View;
use Screenart\Musedock\Security\SessionSecurity;

final class Admin
{
    /** Ids que se pueden elegir en un acceso de la red: activos, en un grupo de publicación y no de clientes. */
    private static function selectableIds(string $resource): array
    {
        $ids=array_map('intval',Database::connect()->query("SELECT t.id FROM tenants t INNER JOIN domain_groups g ON g.id=t.group_id WHERE t.status='active' AND t.is_client_domain=0")->fetchAll(\PDO::FETCH_COLUMN));
        return Policy::news($resource)?array_values(array_filter($ids,fn($site)=>Endpoint::tenantPluginActive($site))):$ids;
    }
    /** Valida los sitios marcados en un acceso. Devuelve [sitios, grupos a los que pertenecen]. */
    private static function networkSites(array $ids, string $resource): array
    {
        $ids=array_values(array_unique(array_map('intval',$ids)));
        if (!$ids) throw new \RuntimeException('Selecciona al menos un sitio para este acceso.');
        if (array_diff($ids,self::selectableIds($resource))) throw new \RuntimeException('Un sitio elegido no está disponible: debe estar activo, en un grupo de publicación, y no ser de un cliente.');
        $q=Database::connect()->prepare('SELECT DISTINCT group_id FROM tenants WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).')'); $q->execute($ids);
        return [$ids,array_map('intval',$q->fetchAll(\PDO::FETCH_COLUMN))];
    }
    /** Elegir un sitio en un acceso lo autoriza también en la conexión. Solo amplía: nadie tiene que reconectar. */
    private static function authorizeSites(Store $store, array $r, array $ids): array
    {
        $current=$store->resource($r['id'])??$r;
        $current['owned_sites']=array_values(array_unique(array_merge(array_map('intval',$current['owned_sites']??[]),$ids)));
        $store->putResource($current);
        return $current;
    }
    /** JSON de solicitudes en directo. Solo cuenta las conexiones que esta persona puede administrar. */
    private function live(bool $tenant): void
    {
        header('Content-Type: application/json'); header('Cache-Control: no-store');
        $site=(int)($GLOBALS['tenant']['id']??0); $resources=[]; $ep=null;
        $on=filter_var(Env::get('MCP_CMS_DIRECT_ENABLED',false),FILTER_VALIDATE_BOOLEAN) && filter_var(Env::get('MCP_ENABLED',true),FILTER_VALIDATE_BOOLEAN);
        if ($on && (!$tenant || userCan('settings.view'))) {
            $content=new Content(Database::connect());
            foreach ($tenant?['tenant:'.$site,Policy::tenantNews($site)]:['main','plugin:cross-publisher','plugin:news-aggregator'] as $id) {
                if (Policy::plugin($id)!==null && !Endpoint::installed($id)) continue;
                $ep=new Endpoint($id,$ep?->store); $actor=$ep->actor(); // un solo almacén: una conexión por consulta
                if ($actor && $content->actorCanConnect($id,$actor)) $resources[]=$id;
            }
        }
        $lang=detectLanguage()==='en'?'en':'es';
        session_write_close();
        if (!$resources || !LiveRequests::inUse($ep->store,$resources)) { echo '{"enabled":false}'; return; }
        $known=array_filter(explode(',',(string)($_GET['known']??'')),fn($v)=>preg_match('/^[A-Za-z0-9_-]{8,128}$/D',$v));
        echo Store::json(['enabled'=>true,'text'=>$lang==='en'
            ?['one'=>'A change needs your approval','many'=>'{n} changes need your approval','review'=>'Review','done'=>'Done','failed'=>'It could not be completed','close'=>'Close']
            :['one'=>'Un cambio espera tu aprobación','many'=>'{n} cambios esperan tu aprobación','review'=>'Revisar','done'=>'Hecho','failed'=>'No se ha podido completar','close'=>'Cerrar']]
            +LiveRequests::snapshot($ep->store,Database::connect(),$resources,$known,$lang));
    }
    public function handle(): void
    {
        SessionSecurity::startSession();
        $tenant=!empty($GLOBALS['tenant']['id']);
        if (isset($_GET['live']) && ($_SERVER['REQUEST_METHOD']??'GET')==='GET') { $this->live($tenant); return; }
        $requested=(string)($_GET['resource']??$_POST['resource']??'');
        $id=$tenant?'tenant:'.(int)$GLOBALS['tenant']['id']:($requested?:'main');
        if ($tenant && ($requested==='plugin:news-aggregator' || $requested===Policy::tenantNews((int)$GLOBALS['tenant']['id']))) $id=Policy::tenantNews((int)$GLOBALS['tenant']['id']);
        elseif ($tenant && $requested!=='' && $requested!==$id) { http_response_code(404); return; }
        if (!$tenant && !in_array($id,['main','plugin:cross-publisher','plugin:news-aggregator'],true)) { http_response_code(404); return; }
        if (Policy::plugin($id)!==null && !Endpoint::installed($id)) { http_response_code(404); echo 'La conexión de este plugin no está disponible.'; return; }
        $ep=new Endpoint($id); $actor=$ep->actor(); $content=new Content(Database::connect());
        if (!$actor || !$content->actorCanConnect($id,$actor) || ($tenant && !userCan('settings.view'))) { http_response_code(403); echo 'Acceso denegado.'; return; }
        $origin=$tenant?'https://'.$GLOBALS['tenant']['domain']:rtrim((string)Env::get('APP_URL',''),'/');
        $parts=parse_url($origin);
        if (!$parts || ($parts['scheme']??'')!=='https' || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) { http_response_code(500); echo 'Configura APP_URL con el origen HTTPS canónico del CMS.'; return; }
        $origin='https://'.$parts['host'];
        $url=$origin.'/mcp'.(Policy::plugin($id)!==null?'/'.Policy::plugin($id):'');
        $r=$ep->store->resource($id)??['id'=>$id,'name'=>$id==='main'?'MuseDock — dominio principal':(Policy::news($id)?'News Aggregator'.($tenant?' — '.$GLOBALS['tenant']['name']:''):($tenant?$GLOBALS['tenant']['name']:substr($id,7))),
            'url'=>$url,'enabled'=>false,'allow_drafts'=>false,'owned_sites'=>[],'revision'=>1];
        $base=$ep->adminBase().($tenant?'/mcp/direct':'/settings/mcp');
        $back=$base.'?resource='.urlencode($id); $error=null; $ajax=($_SERVER['HTTP_X_MCP_PROGRESS']??'')==='1';
        if (($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
            try {
                if ($tenant && !userCan('settings.edit')) throw new \RuntimeException('No tienes permiso para modificar ajustes.');
                if (empty($_SESSION['_csrf_token']) || !hash_equals($_SESSION['_csrf_token'],(string)($_POST['_token']??$_POST['_csrf']??''))) throw new \RuntimeException('CSRF no válido.');
                $action=$_POST['action']??'';
                if ($action==='enable_connection') {
                    if (!filter_var(Env::get('MCP_CMS_DIRECT_ENABLED',false),FILTER_VALIDATE_BOOLEAN) || !filter_var(Env::get('MCP_ENABLED',true),FILTER_VALIDATE_BOOLEAN)) throw new \RuntimeException('El administrador principal debe habilitar primero el servicio global MCP.');
                    $ep->store->atomic(function() use ($ep,$id,$r,$url,$actor) {
                        $current=$ep->store->resource($id)??$r;
                        $current['url']=$url; $current['enabled']=true;
                        $ep->store->putResource($current);
                        $ep->store->event($id,'resource.enabled',$actor);
                    });
                    header('Content-Type: application/json');header('Cache-Control: no-store');
                    echo json_encode(['ok'=>true]);return;
                }
                if ($action==='taxonomy_policy') {
                    if (!$content->actorActive($id,$actor,Policy::TAXONOMY)) throw new \RuntimeException('No tienes permiso para configurar taxonomías.');
                    $site=(int)($_POST['policy_site']??-1);$fixed=Policy::site($id);
                    if (($fixed!==null && $site!==$fixed) || ($fixed===null && !in_array($site,$r['owned_sites']??[],true))) throw new \RuntimeException('Sitio no autorizado.');
                    $aliases=json_decode((string)($_POST['aliases']??'{}'),true);
                    if (!is_array($aliases) || count($aliases)>50) throw new \RuntimeException('Las equivalencias deben ser un objeto JSON con hasta 50 entradas.');
                    foreach ($aliases as $alias=>$target) if (!is_string($alias) || !is_string($target) || !trim($target) || mb_strlen($target)>255) throw new \RuntimeException('Equivalencia no válida.');
                    $policy=['allow_categories'=>isset($_POST['allow_categories']),'allow_tags'=>isset($_POST['allow_tags']),'max_categories'=>max(0,min(20,(int)($_POST['max_categories']??3))),'max_tags'=>max(0,min(20,(int)($_POST['max_tags']??8))),'aliases'=>$aliases];
                    foreach (['categories','tags'] as $kind) {
                        $terms=array_values(array_filter(array_map('trim',preg_split('/\R/u',(string)($_POST['allowed_'.$kind]??'')))));
                        if (count($terms)>100) throw new \RuntimeException('Demasiados términos permitidos.');
                        foreach ($terms as $term) if (mb_strlen($term)>255) throw new \RuntimeException('Término demasiado largo.');
                        $policy['allowed_'.$kind]=$terms;
                    }
                    $db=Database::connect();$mysql=$db->getAttribute(\PDO::ATTR_DRIVER_NAME)==='mysql';
                    $sql=$mysql?'INSERT INTO mcp_taxonomy_policies(site_id,data) VALUES(?,?) ON DUPLICATE KEY UPDATE data=VALUES(data)':'INSERT INTO mcp_taxonomy_policies(site_id,data) VALUES(?,?) ON CONFLICT(site_id) DO UPDATE SET data=excluded.data';
                    $db->prepare($sql)->execute([$site,Store::json($policy)]);
                    $ep->store->event($id,'taxonomy.policy.updated',$actor,['site_id'=>$site,'policy'=>$policy]);
                    flash('success','Política editorial guardada sin modificar OAuth.');header('Location: '.$back.'&taxonomy_site='.$site.'#mcp-connection');return;
                }
                if ($action==='operation_status') {
                    $row=$ep->store->one('SELECT id,status,data FROM requests WHERE id=? AND resource=?',[(string)($_POST['request']??''),$id]);
                    if (!$row) throw new \RuntimeException('Solicitud no encontrada.');
                    $job=$ep->store->one('SELECT status,error FROM approval_jobs WHERE request_id=? AND resource=?',[$row['id'],$id]);
                    $payload=$ep->store->decode($row);
                    header('Content-Type: application/json'); header('Cache-Control: no-store');
                    echo json_encode(['ok'=>true,'status'=>$job['status']??$row['status'],'error'=>$job['error']??null,'result'=>$payload['result']??null]); return;
                }
                if ($action==='deployment') {
                    if ($tenant || !\Screenart\Musedock\Helpers\PermissionHelper::isSuperAdminRoot($actor)) throw new \RuntimeException('Solo el administrador principal puede activar el servicio global.');
                    Deployment::setEnabled(isset($_POST['deployment_enabled']));
                    $ep->store->event($id,'deployment.configured',$actor,['enabled'=>isset($_POST['deployment_enabled'])]);
                    flash('success','Servicio global MCP actualizado.'); header('Location: '.$back); return;
                }
                if ($action==='configure') {
                    $before=$r; $r['managed']=$r['managed']??false;
                    $r['url']=$url; $r['enabled']=isset($_POST['enabled']); $r['allow_drafts']=isset($_POST['allow_drafts']); $r['allow_publishing']=isset($_POST['allow_publishing']); $r['require_featured_image']=isset($_POST['require_featured_image']); $r['allow_mcp_approval']=isset($_POST['allow_mcp_approval']);
                    // Los sitios se eligen en cada acceso; aquí no se tocan.
                    $fixedSite=Policy::site($id);
                    // La vista de tenant no incluye esta lista: conserva su configuración.
                    if (!$tenant) {
                        $scope=$fixedSite!==null?[$fixedSite]:$r['owned_sites'];
                        $optional=array_map('intval',(array)($_POST['featured_image_optional_sites']??[]));
                        $r['featured_image_optional_sites']=array_values(array_unique(array_intersect($optional,array_map('intval',$scope))));
                    }
                    $restricted=Policy::resourceRestricted($before,$r);
                    if ($restricted) $r['revision']++;
                    $ep->store->putResource($r);
                    if ($restricted) $ep->store->run("UPDATE requests SET status='revoked' WHERE resource=? AND status='pending'",[$id]);
                    $ep->store->event($id,'resource.configured',$actor,['reauthorization_required'=>$restricted]);
                } elseif ($action==='create_client') {
                    if (!$ep->store->resource($id)) $ep->store->putResource($r);
                    $sites=[]; $groups=[];
                    if (Policy::site($id)===null) {
                        $sites=array_values(array_unique(array_map('intval',(array)($_POST['sites']??[]))));
                        [$sites,$groups]=self::networkSites($sites,$id);
                        $r=self::authorizeSites($ep->store,$r,$sites);
                    }
                    // Acceso de máquina (client_credentials): no hay pantalla de autorización, así que sin callback propio
                    // se usa la dirección del propio servicio (nunca se redirige a ella).
                    $machine=isset($_POST['service_access']);
                    if ($machine && ($_POST['provider']??'')==='custom' && trim((string)($_POST['callback']??''))==='') $_POST['callback']=$r['url'];
                    $callback=Policy::clientCallback((string)($_POST['provider']??'custom'),(string)($_POST['callback']??''));
                    $new=$ep->oauth->createClient($id,(string)($_POST['name']??''),$callback,(array)($_POST['scopes']??[]),$sites,$groups,(string)($_POST['networks']??''));
                    $_SESSION['cms_mcp_new'][$id]=['id'=>$new['client']['id'],'secret'=>$new['secret']];
                    $ep->store->event($id,'client.created',$actor,['client'=>$new['client']['id']]);
                    $saved=$ep->store->client($new['client']['id']);
                    $saved['auto_approve_editorial']=isset($_POST['auto_approve_editorial']);
                    $saved['auto_approve_posts']=isset($_POST['auto_approve_posts']);
                    $saved['auto_approve_images']=isset($_POST['auto_approve_images']);
                    $saved['auto_approve_taxonomy']=isset($_POST['auto_approve_taxonomy']);
                    $saved['auto_approve_translations']=isset($_POST['auto_approve_translations']);
                    $saved['auto_approve_review']=isset($_POST['auto_approve_review']);
                    $saved['auto_approve_uploads']=isset($_POST['auto_approve_uploads']);
                    $saved['auto_approve_news_marks']=isset($_POST['auto_approve_news_marks']);
                    $ep->store->putClient($saved);
                    if ($machine) { $saved=$ep->oauth->setService($id,$saved['id'],true,$actor); }
                    if (!empty($saved['auto_approve_editorial']) || !empty($saved['auto_approve_posts']) || !empty($saved['auto_approve_images']) || !empty($saved['auto_approve_taxonomy']) || !empty($saved['auto_approve_translations']) || !empty($saved['auto_approve_review']) || !empty($saved['auto_approve_uploads']) || !empty($saved['auto_approve_news_marks'])) {
                        $current=$ep->store->resource($id)??$r;
                        $current['enabled']=true;
                        $current['allow_drafts']=true;
                        if(!empty($saved['auto_approve_editorial']))foreach([Policy::PAGES_PUBLISH,Policy::COLLECTIONS_PUBLISH] as $scope)if(in_array($scope,$saved['scopes'],true)&&$content->actorActive($id,$actor,$scope))$current['allow_publishing']=true;
                        if ((!empty($saved['auto_approve_posts']) || !empty($saved['auto_approve_translations'])) && in_array(Policy::POSTS,$saved['scopes'],true) && $content->actorActive($id,$actor,Policy::POSTS)) $current['allow_publishing']=true;
                        $ep->store->putResource($current);
                        $r=$current;
                        $ep->store->event($id,'resource.auto_approval.requirements.enabled',$actor,['client'=>$saved['id'],'allow_publishing'=>!empty($current['allow_publishing'])]);
                    }
                } elseif ($action==='service_access') {
                    $client=$ep->store->client((string)($_POST['client']??''));
                    if (!$client || $client['resource']!==$id) throw new \RuntimeException('Cliente no encontrado.');
                    if (!$content->actorCanConnect($id,$actor)) throw new \RuntimeException('No puedes ser titular de este acceso.');
                    $ep->oauth->setService($id,$client['id'],($_POST['service']??'')==='on',$actor);
                } elseif ($action==='rotate_secret' || $action==='finish_secret_rotation') {
                    $clientId=(string)($_POST['client']??'');
                    if ($action==='rotate_secret') {
                        $secret=$ep->oauth->rotateSecret($id,$clientId);
                        $_SESSION['cms_mcp_new'][$id]=['id'=>$clientId,'secret'=>$secret,'rotated'=>true];
                    } else $ep->oauth->finishSecretRotation($id,$clientId);
                    $ep->store->event($id,$action,$actor,['client'=>$clientId]);
                } elseif ($action==='client_permissions' || $action==='revoke_client') {
                    $client=$ep->store->client((string)($_POST['client']??''));
                    if (!$client || $client['resource']!==$id) throw new \RuntimeException('Cliente no encontrado.');
                    if ($action==='client_permissions' && isset($_POST['edit_sites']) && Policy::site($id)===null) {
                        $selected=array_values(array_unique(array_map('intval',(array)($_POST['sites']??[]))));
                        [$selected,$selectedGroups]=self::networkSites($selected,$id);
                        // Los que ahora no salen en la lista (sin grupo, inactivos…) no se han desmarcado: se conservan.
                        $hidden=array_diff(array_map('intval',$client['sites']??[]),self::selectableIds($id));
                        $r=self::authorizeSites($ep->store,$r,$selected);
                        $client['sites']=array_values(array_unique(array_merge($selected,$hidden))); $client['groups']=$selectedGroups;
                        $ep->store->putClient($client);
                    }
                    $scopes=$action==='revoke_client'?$client['scopes']:(array)($_POST['scopes']??[]);
                    $ep->oauth->reviseClient($id,$client['id'],$scopes,$action!=='revoke_client',(int)$actor);
                    if ($action==='client_permissions') {
                        $saved=$ep->store->client($client['id']);
                        $saved['auto_approve_editorial']=isset($_POST['auto_approve_editorial']);
                    $saved['auto_approve_posts']=isset($_POST['auto_approve_posts']);
                        $saved['auto_approve_images']=isset($_POST['auto_approve_images']);
                        $saved['auto_approve_taxonomy']=isset($_POST['auto_approve_taxonomy']);
                    $saved['auto_approve_translations']=isset($_POST['auto_approve_translations']);
                    $saved['auto_approve_review']=isset($_POST['auto_approve_review']);
                    $saved['auto_approve_uploads']=isset($_POST['auto_approve_uploads']);
                    $saved['auto_approve_news_marks']=isset($_POST['auto_approve_news_marks']);
                        $ep->store->putClient($saved);
                    if (!empty($saved['auto_approve_editorial']) || !empty($saved['auto_approve_posts']) || !empty($saved['auto_approve_images']) || !empty($saved['auto_approve_taxonomy']) || !empty($saved['auto_approve_translations']) || !empty($saved['auto_approve_review']) || !empty($saved['auto_approve_uploads']) || !empty($saved['auto_approve_news_marks'])) {
                        $current=$ep->store->resource($id)??$r;
                        $current['enabled']=true;
                        $current['allow_drafts']=true;
                        if(!empty($saved['auto_approve_editorial']))foreach([Policy::PAGES_PUBLISH,Policy::COLLECTIONS_PUBLISH] as $scope)if(in_array($scope,$saved['scopes'],true)&&$content->actorActive($id,$actor,$scope))$current['allow_publishing']=true;
                        if ((!empty($saved['auto_approve_posts']) || !empty($saved['auto_approve_translations'])) && in_array(Policy::POSTS,$saved['scopes'],true) && $content->actorActive($id,$actor,Policy::POSTS)) $current['allow_publishing']=true;
                        $ep->store->putResource($current);
                        $r=$current;
                        $ep->store->event($id,'resource.auto_approval.requirements.enabled',$actor,['client'=>$saved['id'],'allow_publishing'=>!empty($current['allow_publishing'])]);
                    }
                        $ep->store->event($id,'client.auto_approval.updated',$actor,['client'=>$client['id'],'editorial'=>$saved['auto_approve_editorial'],'posts'=>$saved['auto_approve_posts'],'images'=>$saved['auto_approve_images'],'taxonomy'=>$saved['auto_approve_taxonomy'],'translations'=>$saved['auto_approve_translations'],'review'=>$saved['auto_approve_review'],'uploads'=>$saved['auto_approve_uploads'],'news_marks'=>$saved['auto_approve_news_marks']]);
                    }
                    $ep->store->event($id,$action,$actor,['client'=>$client['id']]);
                } elseif ($action==='revoke_grant') {
                    $g=$ep->store->grant((string)($_POST['grant']??''));
                    if (!$g || $g['resource']!==$id) throw new \RuntimeException('Consentimiento no encontrado.');
                    $g['active']=false; $ep->store->putGrant($g); $ep->store->event($id,'grant.revoked',$actor,['client'=>$g['client']]);
                } elseif ($action==='cancel_schedule') {
                    if (!$content->actorActive($id,$actor,Policy::POSTS)) throw new \RuntimeException('No tienes permiso para cancelar publicaciones.');
                    (new Scheduler($ep->store,$content));
                    $ep->store->run("UPDATE schedules SET status='cancelled' WHERE id=? AND resource=? AND status='scheduled'",[(string)($_POST['schedule']??''),$id]);
                    $ep->store->event($id,'publication.cancelled',$actor);
                } elseif ($action==='approve' || $action==='reject') {
                    if (function_exists('set_time_limit')) set_time_limit(240);
                    $result=(new Tools($ep->store,$content))->decide($id,(string)($_POST['request']??''),$actor,$action==='approve',$action==='approve');
                    if ($ajax) { header('Content-Type: application/json'); header('Cache-Control: no-store'); echo json_encode(['ok'=>true,'result'=>$result]); return; }
                } else throw new \RuntimeException('Acción desconocida.');
                flash('success','Configuración MCP actualizada.'); header('Location: '.$back); return;
            } catch (\Throwable $e) { $error=$e instanceof \PDOException?'No se pudo completar la operación.':$e->getMessage();
                if ($ajax) { http_response_code(400); header('Content-Type: application/json'); header('Cache-Control: no-store'); echo json_encode(['ok'=>false,'error'=>$error]); return; } }
        }
        $clients=[];
        foreach ($ep->store->all('SELECT data FROM clients WHERE resource=?',[$id]) as $row) {
            $c=$ep->store->decode($row); unset($c['secret_hash'],$c['previous_secret_hash']); $clients[]=$c;
        }
        $grants=[]; foreach ($ep->store->all('SELECT data FROM grants WHERE resource=?',[$id]) as $row) $grants[]=$ep->store->decode($row);
        $requests=$ep->store->all("SELECT * FROM requests WHERE resource=? AND status='pending' AND expires>? AND NOT EXISTS (SELECT 1 FROM approval_jobs j WHERE j.request_id=requests.id) ORDER BY expires DESC",[$id,time()]);
        foreach ($requests as &$request) $request['payload']=$ep->store->decode($request); unset($request);
        $recentOperations=$ep->store->all("SELECT id,status,data FROM requests WHERE resource=? AND (status IN ('executing','failed','completed') OR EXISTS (SELECT 1 FROM approval_jobs j WHERE j.request_id=requests.id)) ORDER BY rowid DESC LIMIT 15",[$id]);
        foreach ($recentOperations as &$operation) { $payload=$ep->store->decode($operation); $operation['tool']=$payload['plan']['tool']??''; $operation['label']=LiveRequests::describe($payload['plan']??[]); $operation['error']=$payload['failure_reason']??null; $job=$ep->store->one('SELECT status,error FROM approval_jobs WHERE request_id=?',[$operation['id']]); if ($job) { $operation['status']=$job['status']; $operation['error']=$job['error']; } unset($operation['data']); } unset($operation);
        $new=$_SESSION['cms_mcp_new'][$id]??null; unset($_SESSION['cms_mcp_new'][$id]);
        $sites=[]; $groups=[];
        if (Policy::site($id)===null) {
            $sites=Database::connect()->query("SELECT t.id,t.name,t.domain,t.group_id FROM tenants t INNER JOIN domain_groups g ON g.id=t.group_id WHERE t.status='active' AND t.is_client_domain=0 ORDER BY g.name,t.name")->fetchAll(\PDO::FETCH_ASSOC);
            if (Policy::news($id)) $sites=array_values(array_filter($sites,fn($site)=>Endpoint::tenantPluginActive((int)$site['id'])));
            $groups=Database::connect()->query('SELECT id,name FROM domain_groups ORDER BY name')->fetchAll(\PDO::FETCH_ASSOC);
        }
        $fixedSite=Policy::site($id);
        $imageSites=$fixedSite!==null?[['id'=>$fixedSite,'name'=>$r['name'],'domain'=>$parts['host']]]:array_values(array_filter($sites,fn($site)=>in_array((int)$site['id'],$r['owned_sites']??[],true)));
        $taxonomySite=(int)($_GET['taxonomy_site']??($imageSites[0]['id']??0));
        $taxonomyPolicy=null;
        if (in_array($taxonomySite,array_map(fn($s)=>(int)$s['id'],$imageSites),true)) $taxonomyPolicy=(new Taxonomy($content))->policy($taxonomySite);
        $imageSite=(int)($_GET['image_site']??($imageSites[0]['id']??0));
        $imageOptions=null; $imagePrompts=[]; $imageError=null;
        if ($imageSites && in_array($imageSite,array_map(fn($site)=>(int)$site['id'],$imageSites),true)) {
            try { $media=new Media($content); $imageOptions=$media->options($imageSite); $imagePrompts=$media->listing($imageSite,20,0); }
            catch (\Throwable $e) { $imageError=$e instanceof \PDOException?'No se pudo consultar el historial de imágenes.':$e->getMessage(); }
        } else $imageError='Primero crea un acceso y elige sus sitios.';
        $imageDiagnostics=[];
        foreach (\Screenart\Musedock\Services\AI\ImageTrace::recent() as $trace) {
            if (empty($trace['request_id'])) continue;
            if (!$ep->store->one('SELECT id FROM requests WHERE id=? AND resource=?',[$trace['request_id'],$id])) continue;
            $imageDiagnostics[]=$trace;
            if (count($imageDiagnostics)>=30) break;
        }
        $resourceOptions=['main'=>'Dominio principal'];
        if ($tenant) {
            $resourceOptions=['tenant:'.(int)$GLOBALS['tenant']['id']=>detectLanguage()==='en'?'Site CMS':'CMS del sitio'];
            $newsId=Policy::tenantNews((int)$GLOBALS['tenant']['id']);
            if (Endpoint::installed($newsId)) $resourceOptions[$newsId]='News Aggregator';
        } else {
            foreach (['cross-publisher'=>'Cross Publisher','news-aggregator'=>'News Aggregator'] as $slug=>$label) if (Endpoint::installed('plugin:'.$slug)) $resourceOptions['plugin:'.$slug]=$label;
        }
        (new Scheduler($ep->store,$content));
        foreach ($ep->store->all('SELECT data FROM article_workflows WHERE resource=? ORDER BY rowid DESC LIMIT 15',[$id]) as $workflowRow) {
            $workflow=json_decode($workflowRow['data'],true);
            $recentOperations[]=['id'=>$workflow['id'],'status'=>$workflow['status'],'tool'=>(!empty($workflow['create'])?'create_and_publish_article':'publish_article_with_image').' · '.$workflow['stage'].' · post '.$workflow['post'],'error'=>$workflow['error']??null];
        }
        $data=['taxonomySite'=>$taxonomySite,'taxonomyPolicy'=>$taxonomyPolicy,'imageSites'=>$imageSites,'imageSite'=>$imageSite,'imageOptions'=>$imageOptions,'imagePrompts'=>$imagePrompts,'imageError'=>$imageError,'imageDiagnostics'=>$imageDiagnostics,'recentOperations'=>$recentOperations,'resourceOptions'=>$resourceOptions,'schedules'=>$ep->store->all("SELECT * FROM schedules WHERE resource=? AND status='scheduled' ORDER BY due",[$id]),'title'=>'(MCP) Conexiones IA','resource'=>$r,'clients'=>$clients,'usage'=>$ep->store->usage(),'grants'=>$grants,'requests'=>$requests,'newClient'=>$new,'error'=>$error,
            'base'=>$base,'back'=>$back,'tenantMode'=>$tenant,'scopes'=>Policy::scopes($id),'sites'=>$sites,'groups'=>$groups,'siteDetails'=>$sites?\Screenart\Musedock\Services\SiteDirectory::details(Database::connect()):[],
            'siteNames'=>$sites?array_column(Database::connect()->query('SELECT id,name FROM tenants')->fetchAll(\PDO::FETCH_ASSOC),'name','id'):[],
            'canManageDeployment'=>!$tenant && \Screenart\Musedock\Helpers\PermissionHelper::isSuperAdminRoot($actor),
            'deploymentEnabled'=>filter_var(Env::get('MCP_CMS_DIRECT_ENABLED',false),FILTER_VALIDATE_BOOLEAN) && filter_var(Env::get('MCP_ENABLED',true),FILTER_VALIDATE_BOOLEAN),'pluginInstalled'=>Endpoint::installed($id),
            'events'=>$ep->store->all('SELECT * FROM events WHERE resource=? ORDER BY id DESC LIMIT 30',[$id])];
        echo $tenant?View::renderTenantAdmin('mcp.direct',$data):View::renderSuperadmin('mcp.direct',$data);
    }
}
