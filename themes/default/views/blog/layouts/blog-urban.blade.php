{{-- Urban magazine: complete stories, dated briefs and a daily archive selection. --}}
@php
$uHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$uList=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$uList=array_map(fn($p)=>is_object($p)?$p:(object)$p,$uList);
$uLead=null;$uFeatures=[];$uBriefs=[];$uArchive=[];
$uEn=detectLanguage()==='en';
$uBriefArchive=!empty($urbanBriefArchive);
// Nombre del bloque de breves: ajuste del sitio (urban_briefs_title_xx o urban_briefs_title)
$uBriefsTitle=(string)(site_setting('urban_briefs_title_'.detectLanguage(),'')?:site_setting('urban_briefs_title','')?:'NYC Briefs');
if($uHome){
 $uDb=$uDb??\Screenart\Musedock\Database::connect();
 $uScope=(int)(tenant_id()??0)>0?'tenant_id=?':'(tenant_id IS NULL OR tenant_id=0)';
 $uQuery=$uDb->prepare("SELECT id,tenant_id,post_type,base_locale,title,slug,excerpt,content,featured_image,hide_featured_image,published_at,created_at FROM blog_posts WHERE $uScope AND deleted_at IS NULL AND status='published' AND (visibility='public' OR visibility IS NULL) AND published_at<=CURRENT_TIMESTAMP ORDER BY published_at DESC,id DESC");
 $uQuery->execute((int)(tenant_id()??0)>0?[(int)tenant_id()]:[]);
 $uSeen=[];$uPool=[];
 while($uP=$uQuery->fetch(\PDO::FETCH_OBJ)){
  $uKey=mb_strtolower(trim(html_entity_decode($uP->title,ENT_QUOTES,'UTF-8')));
  if(isset($uSeen[$uKey]))continue;$uSeen[$uKey]=true;
  $uLength=mb_strlen(trim(strip_tags($uP->content??'')));
  if($uLength>=1500 && !empty($uP->featured_image) && count($uFeatures)<4){$uFeatures[]=$uP;continue;}
  if($uLength<1500){if(count($uBriefs)<3)$uBriefs[]=$uP;else $uPool[]=$uP;}
 }
 $uLead=array_shift($uFeatures);
 // Stable for the entire day: no random changes between reloads or pagination.
 usort($uPool,fn($a,$b)=>strcmp(hash('sha256',gmdate('Y-m-d').':'.$a->id),hash('sha256',gmdate('Y-m-d').':'.$b->id)));
 $uArchive=array_slice($uPool,0,3);
 if(!$uLead && count($uList))$uLead=$uList[0];
 // Sitios con varios idiomas: cada artículo con su traducción y su enlace en el idioma de la portada, si los tiene
 try{
  $uLang=detectLanguage();
  if(count(\Screenart\Musedock\Services\LanguageUrl::activeLanguages())>1){
   $uTr=$uDb->prepare('SELECT title,excerpt FROM blog_post_translations WHERE post_id=? AND locale=? LIMIT 1');
   foreach(array_filter(array_merge([$uLead],$uFeatures,$uBriefs,$uArchive)) as $uP){
    $uBase=(string)(($uP->base_locale??'')?:site_default_language());
    if($uBase!==$uLang){$uTr->execute([(int)$uP->id,$uLang]);if($uT=$uTr->fetch(\PDO::FETCH_OBJ)){if(!empty($uT->title))$uP->title=$uT->title;if(!empty($uT->excerpt))$uP->excerpt=$uT->excerpt;}}
    $uPaths=\Screenart\Musedock\Services\LanguageUrl::postPaths($uP);
    if(isset($uPaths[$uLang]))$uP->public_url=$uPaths[$uLang];elseif(isset($uPaths[$uBase]))$uP->public_url=$uPaths[$uBase];
   }
  }
 }catch(\Throwable $e){error_log('Urban home language: '.$e->getMessage());}
 // «Ver más»: la categoría de breves si el sitio la tiene; si no, el listado general
 $uCat=$uDb->prepare("SELECT 1 FROM blog_categories WHERE $uScope AND slug='brief' LIMIT 1");
 $uCat->execute((int)(tenant_id()??0)>0?[(int)tenant_id()]:[]);
 $uBrowse=$uCat->fetchColumn()?blog_url('brief','category'):(blog_list_path()!==''?'/'.blog_list_path():'/'.(blog_prefix()?:'blog'));
 if(str_starts_with($uBrowse,'/'.blog_list_path()) && blog_list_path()!=='' && detectLanguage()!==site_default_language() && blog_language_lists_enabled())$uBrowse='/'.detectLanguage().$uBrowse;
}
@endphp
<section class="up-magazine" aria-label="{{ $uEn?'Magazine':'Revista' }}">
@if($uHome && $uLead)
<div class="up-hero{{ $uBriefs ? '' : ' up-hero--solo' }}">
 @include('blog.layouts._urban-card',['uPost'=>$uLead,'uVariant'=>'hero'])
 @if(count($uBriefs))
 <aside class="up-briefs"><div class="up-heading"><h2>{{ $uBriefsTitle }}</h2></div><p class="up-note">{{ $uEn?'Dated dispatches from the news archive.':'Noticias breves del archivo, con su fecha original.' }}</p>
 @foreach($uBriefs as $uPost)
 <article class="up-brief"><time>{{ date('M j, Y',strtotime($uPost->published_at)) }}</time><h3><a href="{{ $uPost->public_url??blog_url($uPost->slug) }}">{{ html_entity_decode($uPost->title,ENT_QUOTES,'UTF-8') }}</a></h3><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($uPost->excerpt??''),ENT_QUOTES,'UTF-8'))),0,125,'…') }}</p></article>
 @endforeach
 </aside>
 @endif
</div>
@if(count($uFeatures))
<div class="up-heading"><h2>{{ $uEn?'Discover the city':'Descubre la ciudad' }}</h2></div>
<div class="up-grid">@foreach($uFeatures as $uPost)@include('blog.layouts._urban-card',['uPost'=>$uPost,'uVariant'=>'feature'])@endforeach</div>
@endif
@if(count($uArchive))
<section class="up-archive"><div><span class="up-eyebrow">{{ $uEn?'A daily selection':'Selección del día' }}</span><h2>{{ $uEn?'From the archive':'Del archivo' }}</h2><p>{{ $uEn?'Past stories, original dates.':'Historias anteriores, fechas originales.' }}</p></div>
@foreach($uArchive as $uPost)<article><time>{{ $uEn?'ARCHIVE':'ARCHIVO' }} · {{ date('M Y',strtotime($uPost->published_at)) }}</time><h3><a href="{{ $uPost->public_url??blog_url($uPost->slug) }}">{{ html_entity_decode($uPost->title,ENT_QUOTES,'UTF-8') }}</a></h3></article>@endforeach
</section>
@endif
<div class="up-browse"><span>{{ $uEn?'Explore more stories from the archive':'Explora más historias del archivo' }}</span><a href="{{ $uBrowse }}">{{ $uEn?'Browse all stories':'Ver más artículos' }} <span aria-hidden="true">→</span></a></div>
@else
<div class="up-heading"><h2>{{ $uBriefArchive ? $uBriefsTitle : ($uEn?'Stories & dispatches':'Artículos y noticias') }}</h2></div>
<div class="up-grid{{ $uBriefArchive ? ' up-grid--briefs' : '' }}">@foreach($uList as $uPost)@include('blog.layouts._urban-card',['uPost'=>$uPost,'uVariant'=>$uBriefArchive?'brief':'feature'])@endforeach</div>
@include('blog.layouts._blog-pagination')
@endif
</section>
<style>
.up-magazine{--up-ink:#172a3b;--up-accent:#a44830;--up-line:#e2ded8;color:var(--up-ink);margin:24px 0 12px;}
.up-magazine *{box-sizing:border-box;min-width:0;}
.up-magazine h2,.up-magazine h3{color:var(--up-ink);letter-spacing:-.025em;}
.up-magazine a,.up-magazine a:visited{color:var(--up-ink)!important;text-decoration:none!important;}
.up-magazine a:hover{color:var(--up-accent)!important;}
.up-magazine a:focus-visible{outline:2px solid var(--up-accent);outline-offset:4px;}
.up-hero{display:grid;grid-template-columns:minmax(0,2.05fr) minmax(280px,1fr);gap:24px;margin-bottom:36px;align-items:stretch;}
.up-hero--solo{grid-template-columns:1fr;}
.up-picture{display:block;position:relative;aspect-ratio:16/10;overflow:hidden;border-radius:8px;background:#e9e5df;}
.up-picture img{position:absolute;inset:0;width:100%!important;height:100%!important;object-fit:cover!important;}
.up-card h2{font-size:1.17rem!important;line-height:1.3!important;margin:10px 0!important;font-weight:650;}
.up-card p{font-size:.88rem;line-height:1.6;color:#526170;margin:0;display:-webkit-box;-webkit-line-clamp:3;-webkit-box-orient:vertical;overflow:hidden;}
.up-card--hero{position:relative;border-radius:8px;overflow:hidden;background:#172a3b;min-height:420px;}
.up-card--hero .up-picture{position:absolute;inset:0;aspect-ratio:auto;border-radius:0;}
.up-card--hero .up-picture:after{content:'';position:absolute;inset:0;background:linear-gradient(transparent 20%,rgba(9,22,32,.92));pointer-events:none;}
.up-card--hero .up-copy{position:relative;z-index:1;display:flex;flex-direction:column;justify-content:flex-end;height:100%;min-height:420px;padding:32px;pointer-events:none;}
.up-card--hero .up-copy a{pointer-events:auto;}
.up-card--hero h2{font-size:clamp(1.6rem,2.6vw,2.7rem)!important;max-width:24ch;}
.up-card--hero h2 a,.up-card--hero h2 a:visited{color:#fff!important;}
.up-card--hero p{color:#f5f3ee;max-width:62ch;font-size:.95rem;}
.up-card--hero time{color:#eee4df;}
.up-eyebrow{display:block;color:var(--up-accent);font-size:.67rem;letter-spacing:.12em;font-weight:650;text-transform:uppercase;margin-bottom:7px;}
.up-card--hero .up-eyebrow{color:#ffcfb6;}
.up-magazine time{font-size:.69rem;letter-spacing:.025em;color:#697887;display:block;margin:10px 0;}
.up-heading{display:flex;align-items:center;gap:18px;margin-bottom:18px;}
.up-heading:after{content:'';height:1px;background:#b96b54;flex:1;}
.up-heading h2{font-size:1.55rem!important;line-height:1.2!important;margin:0!important;font-weight:650;}
.up-briefs{background:#f4f0e9;border:1px solid #e9e2d8;border-radius:8px;padding:24px;}
.up-briefs .up-heading{margin-bottom:10px;}
.up-note{font-size:.75rem;line-height:1.5;color:#67727b;margin-bottom:14px;}
.up-brief{border-top:1px solid #dcd5ca;padding:8px 0;}
.up-brief h3{font-size:.94rem!important;line-height:1.4!important;margin:0 0 7px!important;}
.up-brief p{font-size:.76rem;line-height:1.5;color:#526170;margin:0;}
.up-brief time{color:#93432f;}
.up-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:28px;margin-bottom:36px;}
.up-archive{display:grid;grid-template-columns:1fr repeat(3,minmax(0,1fr));gap:24px;padding:26px;background:#f6e9e1;border:1px solid #eed7ca;border-radius:8px;margin:36px 0;}
.up-archive h2{font-size:1.45rem!important;line-height:1.2!important;margin:7px 0!important;}
.up-archive p{font-size:.75rem;line-height:1.5;margin:0;color:#526170;}
.up-archive article{border-left:1px solid #d9b8a6;padding-left:20px;}
.up-archive h3{font-size:.95rem!important;line-height:1.45!important;margin:7px 0!important;}
.up-archive time{color:#93432f;}
.up-grid--briefs{grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;}
.up-card--text{background:#f4f0e9;border:1px solid #e9e2d8;border-radius:8px;padding:24px;border-top:2px solid #b96b54;}
.up-card--text .up-copy{display:flex;flex-direction:column;height:100%;}
.up-card--text time{color:#93432f;margin-top:0;}
.up-card--text h2{margin:0 0 12px!important;font-size:1.15rem!important;}
.up-card--text p{margin-bottom:18px;}
.up-card--text .up-read-brief{font-size:.76rem;font-weight:600;color:#93432f!important;margin-top:auto;padding-top:8px;}
.up-browse{display:flex;justify-content:space-between;align-items:center;gap:20px;padding:22px 0;border-top:1px solid var(--up-line);font-size:.85rem;}
.up-browse a{font-weight:600;}
@media(max-width:991px){.up-hero{grid-template-columns:1fr;}.up-briefs{padding:22px;}.up-grid{grid-template-columns:repeat(2,minmax(0,1fr));}.up-archive{grid-template-columns:repeat(2,minmax(0,1fr));}.up-card--hero,.up-card--hero .up-copy{min-height:370px;}}
@media(max-width:575px){.up-grid,.up-archive{grid-template-columns:1fr;gap:22px;}.up-card--hero .up-copy{padding:22px;min-height:350px;}.up-card--hero{min-height:350px;}.up-archive article{border-left:0;border-top:1px solid #d9b8a6;padding:12px 0 0;}.up-browse{align-items:flex-start;flex-direction:column;}.up-magazine{margin-top:16px;}}
</style>
