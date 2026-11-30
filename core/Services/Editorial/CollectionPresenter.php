<?php
namespace Screenart\Musedock\Services\Editorial;

final class CollectionPresenter
{
    public function __construct(private EditorialService $service) {}
    public function data(int $site,array $collection,array $chapters,bool $preview=false): array
    {
        $base=$this->service->baseUrl($site);$canonical=$base.$this->service->path('collection',$site,$collection);
        foreach($chapters as &$ch){$ch['path']=$this->service->path('post',$site,$ch);$ch['url']=$base.$ch['path'];}unset($ch);
        $image=$collection['cover_image']??'';if($image!==''&&str_starts_with($image,'/'))$image=$base.$image;
        $items=[];foreach($chapters as $i=>$ch)$items[]=['@type'=>'ListItem','position'=>$i+1,'name'=>$ch['display_title']?:$ch['title'],'url'=>$ch['url']];
        $graph=[['@type'=>'CollectionPage','@id'=>$canonical,'url'=>$canonical,'name'=>$collection['seo_title']?:$collection['title'],'description'=>$collection['seo_description']?:$collection['summary'],'inLanguage'=>$collection['locale'],'mainEntity'=>['@id'=>$canonical.'#chapters'],'breadcrumb'=>['@id'=>$canonical.'#breadcrumbs']],['@type'=>'ItemList','@id'=>$canonical.'#chapters','numberOfItems'=>count($chapters),'itemListOrder'=>'https://schema.org/ItemListOrderAscending','itemListElement'=>$items],['@type'=>'BreadcrumbList','@id'=>$canonical.'#breadcrumbs','itemListElement'=>[['@type'=>'ListItem','position'=>1,'name'=>'Inicio','item'=>$base.'/'],['@type'=>'ListItem','position'=>2,'name'=>$collection['title'],'item'=>$canonical]]]];
        if($image)$graph[0]['image']=$image;
        return ['collection'=>$collection,'chapters'=>$chapters,'canonical'=>$canonical,'socialImage'=>$image,'preview'=>$preview,'robots'=>$preview||!$this->service->isPublic($collection)?'noindex,nofollow':$collection['robots'],'jsonLd'=>json_encode(['@context'=>'https://schema.org','@graph'=>$graph],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP)];
    }
    public function navigation(int $site,int $postId): array
    {
        $collections=$this->service->rows("SELECT c.* FROM editorial_collections c JOIN editorial_collection_chapters ch ON ch.collection_id=c.id AND ch.site_id=c.site_id WHERE ch.post_id=? AND c.site_id=? AND c.status='published' AND c.visibility='public' AND c.show_navigation=1 AND ch.status='published' ORDER BY c.id",[$postId,$site]);$out=[];
        foreach($collections as $c){$chapters=$this->service->chapters($site,(int)$c['id'],true);$ids=array_map('intval',array_column($chapters,'post_id'));$i=array_search($postId,$ids,true);if($i===false)continue;
            foreach($chapters as &$ch)$ch['path']=$this->service->path('post',$site,$ch);unset($ch);
            $out[]=['title'=>$c['title'],'path'=>$this->service->path('collection',$site,$c),'chapter'=>$chapters[$i],'previous'=>$chapters[$i-1]??null,'next'=>$chapters[$i+1]??null];
        }return $out;
    }
    public function sitemap(int $site,string $base): array
    {
        $rows=$this->service->rows("SELECT * FROM editorial_collections WHERE site_id=? AND status='published' AND visibility='public' AND robots='index,follow' ORDER BY id",[$site]);
        return array_map(fn($r)=>['loc'=>rtrim($base,'/').$this->service->path('collection',$site,$r),'lastmod'=>gmdate('c',strtotime($r['updated_at'])),'changefreq'=>'weekly','priority'=>'0.7'],$rows);
    }
}
