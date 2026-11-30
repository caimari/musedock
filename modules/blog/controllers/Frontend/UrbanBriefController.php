<?php
namespace Blog\Controllers\Frontend;
final class UrbanBriefController
{
    public function index(): void
    {
        header('Content-Type: application/json; charset=utf-8');header('Cache-Control: private, no-store, max-age=0');
        if(themeOption('blog.blog_layout','grid')!=='urban'){http_response_code(404);echo '{}';return;}
        require_once dirname(__DIR__,2).'/services/UrbanBriefSelector.php';
        $rows=\Blog\Services\UrbanBriefSelector::select(\Screenart\Musedock\Database::connect(),(int)(tenant_id()??0),max(0,(int)($_GET['exclude']??0)));
        $items=[];foreach($rows as $p){$text=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($p->excerpt??''),ENT_QUOTES,'UTF-8')));$items[]=['title'=>html_entity_decode($p->title,ENT_QUOTES,'UTF-8'),'url'=>blog_url($p->slug),'date'=>date('M j, Y',strtotime($p->published_at)),'excerpt'=>mb_strimwidth($text,0,145,'…')];}
        echo json_encode(['items'=>$items],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
