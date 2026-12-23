{{-- Revista técnica: one compact lead, two secondary stories and a responsive card grid. --}}
@php
$rtPosts=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$rtPosts=array_map(fn($p)=>is_object($p)?$p:(object)$p,$rtPosts);
$rtHero=null;$rtSecondary=[];$rtRest=$rtPosts;
if(!empty($is_home) && (int)($pagination['current_page']??1)===1 && count($rtPosts)){
    $rtHero=!empty($heroPrimaryPost)?(is_object($heroPrimaryPost)?$heroPrimaryPost:(object)$heroPrimaryPost):$rtPosts[0];
    $rtRemaining=array_values(array_filter($rtPosts,fn($p)=>(int)$p->id!==(int)$rtHero->id));
    $rtSecondary=array_slice($rtRemaining,0,2);$rtRest=array_slice($rtRemaining,2);
}
$rtCategories=[];$rtIds=array_values(array_unique(array_map(fn($p)=>(int)$p->id,array_merge($rtPosts,$rtHero?[$rtHero]:[]))));
if(count($rtIds)){
    $rtDb=$rtDb??\Screenart\Musedock\Database::connect();$rtMarks=implode(',',array_fill(0,count($rtIds),'?'));
    $rtQ=$rtDb->prepare("SELECT pc.post_id,c.name,c.slug FROM blog_post_categories pc JOIN blog_categories c ON c.id=pc.category_id JOIN blog_posts p ON p.id=pc.post_id WHERE pc.post_id IN ($rtMarks) AND COALESCE(c.tenant_id,0)=? AND COALESCE(p.tenant_id,0)=? AND c.deleted_at IS NULL ORDER BY CASE WHEN c.slug IN ('tutoriales-y-soluciones','guides') THEN 1 ELSE 0 END,c.name");
    $rtQ->execute(array_merge($rtIds,[(int)(tenant_id()??0),(int)(tenant_id()??0)]));
    foreach($rtQ->fetchAll(\PDO::FETCH_OBJ) as $rtCategory)$rtCategories[(int)$rtCategory->post_id][]=$rtCategory;
}
@endphp
<section class="rt-magazine" aria-label="{{ detectLanguage()==='en' ? 'Articles' : 'Artículos' }}">
@include('blog.layouts._blog-header-ticker', ['tickerPosition'=>'top'])
@if($rtHero)
<div class="rt-lead-grid{{ count($rtSecondary) ? '' : ' rt-lead-grid--single' }}">
@include('blog.layouts._technical-card',['rtPost'=>$rtHero,'rtVariant'=>'lead'])
@if(count($rtSecondary))<div class="rt-secondary{{ count($rtSecondary)===1 ? ' rt-secondary--single' : '' }}">@foreach($rtSecondary as $rtPost)@include('blog.layouts._technical-card',['rtPost'=>$rtPost,'rtVariant'=>'secondary'])@endforeach</div>@endif
</div>
@endif
@if(count($rtRest))
<div class="rt-section-title{{ $rtHero ? '' : ' rt-section-title--plain' }}"><h2>{{ detectLanguage()==='en' ? 'More articles' : 'Más artículos' }}</h2></div>
<div class="rt-card-grid">
@foreach($rtRest as $rtPost)
{!! render_ad_slot('in-feed', ['index'=>$loop->index]) !!}
@include('blog.layouts._technical-card',['rtPost'=>$rtPost,'rtVariant'=>'standard'])
@endforeach
</div>
@elseif(!$rtHero)
<p>{{ __('blog.no_posts') }}</p>
@endif
@include('blog.layouts._blog-pagination')
@include('blog.layouts._blog-header-ticker', ['tickerPosition'=>'bottom'])
</section>
<style>
.rt-magazine{--rt-ink:var(--content-heading-color,#202b3d);--rt-accent:var(--header-link-hover-color,#97294d);--rt-border:#e6e6e5;margin-top:24px;}
.rt-magazine .rt-lead-grid{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:24px;align-items:stretch;margin-bottom:32px;}
.rt-magazine .rt-lead-grid--single{grid-template-columns:minmax(0,1fr);}
.rt-magazine .rt-secondary{display:grid;grid-template-rows:repeat(2,minmax(0,1fr));gap:20px;min-width:0;}
.rt-magazine .rt-secondary--single{grid-template-rows:minmax(0,1fr);}
.rt-magazine .rt-card{min-width:0;display:flex;flex-direction:column;background:#fff;border:1px solid var(--rt-border);border-radius:12px;overflow:hidden;box-shadow:0 3px 14px rgba(25,36,50,.035);}
.rt-magazine .rt-card-image{display:block;position:relative;overflow:hidden;flex-shrink:0;background:#eef1f3;aspect-ratio:16/9;}
.rt-magazine .rt-card-image img{display:block;position:absolute;inset:0;width:100%!important;height:100%!important;max-width:none;object-fit:cover!important;object-position:center;}
.rt-magazine .rt-card--lead .rt-card-image{height:clamp(190px,21vw,270px);aspect-ratio:auto;}
.rt-magazine .rt-card-copy{display:flex;flex-direction:column;flex:1;min-width:0;padding:20px;}
.rt-magazine .rt-card-category,.rt-magazine .rt-card-category:visited{color:var(--rt-accent)!important;text-decoration:none;font-size:.72rem;font-weight:600;line-height:1.4;margin-bottom:9px;}
.rt-magazine .rt-card-title{font-size:1.15rem!important;line-height:1.4!important;margin:0 0 10px!important;letter-spacing:-.015em;}
.rt-magazine .rt-card-title a,.rt-magazine .rt-card-title a:visited{color:var(--rt-ink)!important;text-decoration:none!important;font-weight:650;}
.rt-magazine .rt-card-title a:hover{color:var(--rt-accent)!important;}
.rt-magazine .rt-card--lead .rt-card-title{font-size:clamp(1.3rem,2vw,1.65rem)!important;}
.rt-magazine .rt-card-excerpt{display:-webkit-box;-webkit-box-orient:vertical;-webkit-line-clamp:3;overflow:hidden;color:#5a6675;font-size:.9rem;line-height:1.65;margin:0 0 16px;}
.rt-magazine .rt-card-meta{display:flex;flex-wrap:wrap;gap:6px 14px;color:#697586;font-size:.74rem;line-height:1.5;margin-top:auto;padding-top:12px;border-top:1px solid #eef0f2;}
.rt-magazine .rt-card--secondary{display:grid;grid-template-columns:120px minmax(0,1fr);}
.rt-magazine .rt-card--secondary .rt-card-image{height:100%;min-height:150px;aspect-ratio:auto;}
.rt-magazine .rt-card--secondary .rt-card-copy{padding:16px;}
.rt-magazine .rt-card--secondary .rt-card-title{font-size:1rem!important;}
.rt-magazine .rt-card--secondary .rt-card-excerpt{-webkit-line-clamp:2;font-size:.82rem;line-height:1.5;margin-bottom:12px;}
.rt-magazine .rt-card-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:24px;}
.rt-magazine .rt-section-title{border-top:1px solid var(--rt-border);padding-top:20px;margin-bottom:18px;}
/* Sin destacados encima (categorías, etiquetas): la cabecera ya trae su línea, no se duplica */
.rt-magazine .rt-section-title--plain{border-top:0;padding-top:0;}
.rt-magazine .rt-section-title h2{font-size:1.1rem!important;line-height:1.4!important;margin:0!important;color:var(--rt-ink);}
.rt-magazine a:focus-visible{outline:2px solid var(--rt-accent);outline-offset:3px;border-radius:3px;}
@media(max-width:1199px){.rt-magazine .rt-card--secondary{grid-template-columns:96px minmax(0,1fr);}.rt-magazine .rt-card--secondary .rt-card-copy{padding:13px;}}
@media(max-width:991px){.rt-magazine .rt-lead-grid{grid-template-columns:minmax(0,1fr);}.rt-magazine .rt-secondary{grid-template-columns:repeat(2,minmax(0,1fr));grid-template-rows:auto;}.rt-magazine .rt-card--secondary{display:flex;}.rt-magazine .rt-card--secondary .rt-card-image{height:auto;aspect-ratio:16/9;min-height:0;}.rt-magazine .rt-card-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}
@media(max-width:575px){.rt-magazine .rt-secondary,.rt-magazine .rt-card-grid{grid-template-columns:minmax(0,1fr);gap:18px;}.rt-magazine .rt-card-copy{padding:17px;}.rt-magazine .rt-lead-grid{gap:18px;margin-bottom:24px;}}
</style>
