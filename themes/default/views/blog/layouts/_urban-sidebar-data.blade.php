@php
$usDb=$usDb??\Screenart\Musedock\Database::connect();$usTenant=(int)(tenant_id()??0);$usCurrent=(int)($post->id??0);
$usScope=$usTenant>0?'tenant_id=?':'(tenant_id IS NULL OR tenant_id=0)';$usParams=$usTenant>0?[$usTenant,$usCurrent]:[$usCurrent];
$usPublic="FROM blog_posts WHERE $usScope AND id<>? AND status='published' AND deleted_at IS NULL AND (visibility='public' OR visibility IS NULL) AND published_at<=CURRENT_TIMESTAMP";
$usRelated=[];$usBriefs=[];
$usBriefsTitle=(string)(site_setting('urban_briefs_title_'.detectLanguage(),'')?:site_setting('urban_briefs_title','')?:'NYC Briefs');
try{
 $usQ=$usDb->prepare("SELECT id,title,slug,featured_image,published_at $usPublic AND COALESCE(post_type,'post')='post' AND featured_image IS NOT NULL AND TRIM(featured_image)<>'' AND COALESCE(hide_featured_image,0)=0 ORDER BY CASE WHEN EXISTS (SELECT 1 FROM blog_post_categories pc JOIN blog_post_categories current_pc ON current_pc.category_id=pc.category_id WHERE pc.post_id=blog_posts.id AND current_pc.post_id={$usCurrent}) OR EXISTS (SELECT 1 FROM blog_post_tags pt JOIN blog_post_tags current_pt ON current_pt.tag_id=pt.tag_id WHERE pt.post_id=blog_posts.id AND current_pt.post_id={$usCurrent}) THEN 0 ELSE 1 END,published_at DESC,id DESC LIMIT 4");$usQ->execute($usParams);$usRelated=$usQ->fetchAll(\PDO::FETCH_OBJ);
 require_once APP_ROOT.'/modules/blog/services/UrbanBriefSelector.php';
 $usBriefs=\Blog\Services\UrbanBriefSelector::select($usDb,$usTenant,$usCurrent);
}catch(\Throwable $e){}
@endphp
@if(!empty($usBriefs))
<section data-briefs-endpoint="{{ url('/api/blog/urban-briefs?exclude='.$usCurrent) }}" class="urban-sidebar-briefs mb-4" aria-label="{{ $usBriefsTitle }}"><div class="urban-sidebar-heading"><h2>{{ $usBriefsTitle }}</h2></div><p class="urban-sidebar-note">{{ detectLanguage()==='en'?'Dated dispatches from the news archive.':'Noticias breves del archivo, con su fecha original.' }}</p>
<div class="urban-sidebar-brief-items">
@foreach($usBriefs as $usItem)
<article class="urban-sidebar-brief"><time>{{ date('M j, Y',strtotime($usItem->published_at)) }}</time><h3><a href="{{ blog_url($usItem->slug) }}">{{ html_entity_decode($usItem->title,ENT_QUOTES,'UTF-8') }}</a></h3><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($usItem->excerpt??''),ENT_QUOTES,'UTF-8'))),0,145,'…') }}</p></article>
@endforeach
</div>
<a class="urban-briefs-all" href="{{ blog_url('brief','category') }}">{{ detectLanguage()==='en'?'Browse '.$usBriefsTitle:'Ver '.$usBriefsTitle }} →</a>
</section>
@endif
@if(!empty($usRelated))
<section class="sidebar-extras-section mb-4 urban-related"><h5 class="sidebar-extras-title">{{ detectLanguage()==='en'?'Related Posts':'Artículos relacionados' }}</h5>
@foreach($usRelated as $usItem)
<a class="urban-related-item" href="{{ blog_url($usItem->slug) }}"><span class="urban-related-picture"><img src="{{ media_thumb_url($usItem->featured_image) }}" alt="" loading="lazy"></span><span><strong>{{ html_entity_decode($usItem->title,ENT_QUOTES,'UTF-8') }}</strong><time>{{ date('M j, Y',strtotime($usItem->published_at)) }}</time></span></a>
@endforeach
</section>
@endif
<style>
.urban-sidebar-briefs{background:#f4f0e9;border:1px solid #e9e2d8;border-radius:8px;padding:22px;color:#172a3b;}
.urban-sidebar-heading{display:flex;align-items:center;gap:16px;margin-bottom:10px;}.urban-sidebar-heading:after{content:'';height:1px;background:#b96b54;flex:1;}
.urban-sidebar-heading h2{font-size:1.35rem!important;line-height:1.3!important;margin:0!important;color:#172a3b;}
.urban-sidebar-note{font-size:.74rem;line-height:1.5;color:#67727b;margin-bottom:16px;}
.urban-sidebar-brief{padding:14px 0;border-top:1px solid #dcd5ca;}
.urban-sidebar-brief time{font-size:.7rem;color:#93432f;display:block;margin-bottom:9px;}
.urban-sidebar-brief h3{font-size:.94rem!important;line-height:1.45!important;margin:0 0 8px!important;}
.urban-sidebar-brief h3 a,.urban-sidebar-brief h3 a:visited,.urban-related-item,.urban-related-item:visited{color:#172a3b!important;text-decoration:none!important;}
.urban-sidebar-brief h3 a:hover,.urban-related-item:hover strong{color:#a44830!important;}
.urban-sidebar-brief p{font-size:.79rem;line-height:1.6;color:#526170;margin:0;}
.urban-briefs-all,.urban-briefs-all:visited{font-size:.78rem;color:#93432f!important;display:inline-block;margin-top:8px;}
.urban-related-item{display:flex;align-items:center;gap:13px;margin-bottom:18px;}
.urban-related-item:last-child{margin-bottom:0;}.urban-related-picture{position:relative;display:block;width:82px;height:82px;flex-shrink:0;overflow:hidden;border-radius:6px;}
.urban-related-picture img{position:absolute;inset:0;width:100%!important;height:100%!important;object-fit:cover!important;}
.urban-related-item strong{display:block;font-size:.83rem;line-height:1.4;font-weight:600;}.urban-related-item time{display:block;font-size:.7rem;color:#697887;margin-top:6px;}
.urban-related-item:focus-visible,.urban-sidebar-briefs a:focus-visible{outline:2px solid #a44830;outline-offset:3px;}
</style>

<script>
(function(){
 const panel=document.querySelector('.urban-sidebar-briefs[data-briefs-endpoint]');if(!panel)return;
 fetch(panel.dataset.briefsEndpoint,{cache:'no-store',credentials:'same-origin',headers:{'Accept':'application/json'}})
 .then(r=>{if(!r.ok)throw new Error('Briefs unavailable');return r.json();})
 .then(data=>{
  if(!Array.isArray(data.items)||!data.items.length)return;
  const fragment=document.createDocumentFragment();
  data.items.forEach(item=>{
   const target=new URL(item.url,location.origin);if(target.origin!==location.origin)return;
   const article=document.createElement('article');article.className='urban-sidebar-brief';
   const time=document.createElement('time');time.textContent=item.date;
   const h=document.createElement('h3'),a=document.createElement('a');a.href=target.href;a.textContent=item.title;h.append(a);
   const p=document.createElement('p');p.textContent=item.excerpt;article.append(time,h,p);fragment.append(article);
  });
  if(fragment.childNodes.length)panel.querySelector('.urban-sidebar-brief-items').replaceChildren(fragment);
 }).catch(()=>{});
})();
</script>
