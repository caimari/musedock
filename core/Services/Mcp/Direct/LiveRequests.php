<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

/** Solicitudes MCP en directo para el panel: campana, avisos, número de la pestaña y estado de la cola. */
final class LiveRequests
{
    private const LABELS=[
        'create_draft'=>['Crear borrador','Create draft'],'create_post'=>['Crear artículo','Create article'],'create_and_publish_article'=>['Crear y publicar artículo','Create and publish article'],
        'update_draft'=>['Cambiar borrador','Edit draft'],'update_post'=>['Cambiar artículo','Edit article'],'publish_post'=>['Publicar artículo','Publish article'],'schedule_post'=>['Programar artículo','Schedule article'],
        'publish_article_with_image'=>['Publicar artículo con portada','Publish article with cover'],'set_featured_image'=>['Poner portada','Set cover image'],'set_featured_story'=>['Destacar artículo','Feature article'],
        'set_post_sources'=>['Guardar fuentes y notas','Save sources and notes'],'save_translation'=>['Guardar traducción','Save translation'],
        'copy_draft'=>['Copiar a otro sitio','Copy to another site'],'queue_editorial_summary'=>['Encargar resumen editorial','Request editorial summary'],'create_editorial_summary'=>['Crear resumen editorial','Create editorial summary'],
        'upload_image'=>['Subir imagen','Upload image'],'generate_image'=>['Generar imagen con IA','Generate AI image'],
        'create_category'=>['Crear categoría','Create category'],'update_category'=>['Cambiar categoría','Edit category'],'create_tag'=>['Crear etiqueta','Create tag'],'update_tag'=>['Cambiar etiqueta','Edit tag'],
        'create_review_link'=>['Crear enlace de vista previa','Create preview link'],'revoke_review_link'=>['Anular enlace de vista previa','Revoke preview link'],
        'moderate_comment'=>['Moderar comentario','Moderate comment'],'invite_panel_user'=>['Invitar a una cuenta al panel','Invite a panel user'],
        'propose_social_post'=>['Preparar publicación en redes','Prepare social post'],'publish_social_post'=>['Publicar en redes','Publish to social media'],'approve_social_post'=>['Aprobar publicación en redes','Approve social post'],'set_social_collaborators'=>['Cambiar colaboradores en redes','Change social collaborators'],
        'create_page'=>['Crear página','Create page'],'update_page'=>['Cambiar página','Edit page'],'publish_page'=>['Publicar página','Publish page'],'unpublish_page'=>['Despublicar página','Unpublish page'],'archive_page'=>['Archivar página','Archive page'],
        'create_collection'=>['Crear colección','Create collection'],'update_collection'=>['Cambiar colección','Edit collection'],'publish_collection'=>['Publicar colección','Publish collection'],'unpublish_collection'=>['Despublicar colección','Unpublish collection'],'archive_collection'=>['Archivar colección','Archive collection'],
        'add_collection_chapter'=>['Añadir capítulo','Add chapter'],'update_collection_chapter'=>['Cambiar capítulo','Edit chapter'],'remove_collection_chapter'=>['Quitar capítulo','Remove chapter'],'reorder_collection_chapters'=>['Ordenar capítulos','Reorder chapters'],
        'set_news_item_status'=>['Marcar aviso de noticia','Mark news item'],'link_news_item_to_post'=>['Enlazar aviso con artículo','Link news item to article'],'link_news_items_to_posts'=>['Enlazar avisos con artículos','Link news items to articles'],
        'extract_news_context'=>['Extraer texto de una noticia','Extract news text'],'research_news_item'=>['Documentar una noticia','Research news item'],'fetch_news_now'=>['Buscar noticias ahora','Fetch news now'],
    ];

    /** «Crear borrador: «Título»» a partir del plan guardado en la solicitud. */
    public static function describe(array $plan, string $lang='es'): string
    {
        $tool=(string)($plan['tool']??'');
        $label=self::LABELS[$tool][$lang==='en'?1:0]??ucfirst(str_replace('_',' ',$tool));
        $source=is_array($plan['source']??null)?$plan['source']:[]; $fields=is_array($plan['fields']??null)?$plan['fields']:[];
        $post=is_array($source['post']??null)?$source['post']:[];
        foreach ([$fields['title']??null,$plan['title']??null,$source['title']??null,$post['title']??null,$fields['name']??null,$source['name']??null,$fields['filename']??null] as $title) {
            if (is_string($title) && trim($title)!=='') return $label.': «'.mb_strimwidth(trim($title),0,110,'…').'»';
        }
        return $label;
    }

    /**
     * Pendientes y cola reciente de las conexiones indicadas. Las que el navegador ya conoce ($known) van sin
     * descripción: una solicitud con una imagen dentro pesa varios MB y no debe leerse en cada consulta.
     */
    public static function snapshot(Store $store, \PDO $db, array $resources, array $known=[], string $lang='es'): array
    {
        if (!$resources) return ['pending'=>[],'jobs'=>[]];
        $in=implode(',',array_fill(0,count($resources),'?'));
        $pending=$store->all("SELECT id,resource,client,expires FROM requests WHERE resource IN ({$in}) AND status='pending' AND expires>? AND NOT EXISTS (SELECT 1 FROM approval_jobs j WHERE j.request_id=requests.id) ORDER BY expires DESC",[...$resources,time()]);
        $sites=$db->prepare('SELECT name FROM tenants WHERE id=?'); $clients=[]; $items=[];
        foreach ($pending as $row) {
            $item=['id'=>$row['id'],'resource'=>$row['resource'],'seconds'=>max(0,(int)$row['expires']-time())];
            if (!in_array($row['id'],$known,true)) {
                $data=$store->decode($store->one('SELECT data FROM requests WHERE id=?',[$row['id']]));
                $sites->execute([(int)($data['plan']['site_id']??0)]);
                $clients[$row['client']]??=(string)($store->client($row['client'])['name']??'');
                $item+=['title'=>self::describe($data['plan']??[],$lang),'site'=>(string)($sites->fetchColumn()?:''),'client'=>$clients[$row['client']]];
            }
            $items[]=$item;
        }
        $jobs=$store->all("SELECT request_id AS id,resource,status,error FROM approval_jobs WHERE resource IN ({$in}) AND created>? ORDER BY created DESC LIMIT 40",[...$resources,time()-1800]);
        return ['pending'=>$items,'jobs'=>$jobs];
    }

    /** ¿Hay algún acceso activo? Si no lo hay, el navegador deja de preguntar. */
    public static function inUse(Store $store, array $resources): bool
    {
        if (!$resources) return false;
        foreach ($store->all('SELECT data FROM clients WHERE resource IN ('.implode(',',array_fill(0,count($resources),'?')).')',$resources) as $row) if (!empty($store->decode($row)['enabled'])) return true;
        return false;
    }
}
