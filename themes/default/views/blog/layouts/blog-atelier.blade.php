{{-- Atelier: visual editorial cover, real articles and a statement of purpose. --}}
@php
$aHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$aPosts=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$aPosts=array_map(fn($p)=>is_object($p)?$p:(object)$p,$aPosts);
// Portada: el «Principal del hero» elegido en el editor (fijo aunque se publiquen más); si no hay, el último
$aPrimary=$aHome?($heroPrimaryPost??null):null;
if($aPrimary){$aPosts=array_values(array_filter($aPosts,fn($p)=>(int)$p->id!==(int)$aPrimary->id));$aLead=$aPrimary;}
else{$aLead=$aHome?array_shift($aPosts):null;}
$aEn=detectLanguage()==='en';
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-atelier.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-atelier.css') }}">
<section class="atelier-magazine" aria-label="{{ $aEn?'Art and authorship magazine':'Revista de arte y autoría' }}">
@if($aLead)
<div class="atelier-running-head"><span>{{ $aEn?'An editorial space for creation':'Un espacio editorial para la creación' }}</span><span>{{ $aEn?'Art / Image / Process':'Arte / Imagen / Proceso' }}</span></div>
<article class="atelier-cover" data-post-id="{{ $aLead->id }}">
<div class="atelier-cover-visual">
<span class="atelier-vertical-note" aria-hidden="true">{{ $aEn?'A closer look':'Otra forma de mirar' }}</span>
@if(!empty($aLead->featured_image)&&empty($aLead->hide_featured_image))
<a class="atelier-cover-picture" href="{{ ($aLead->public_url ?? blog_url($aLead->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($aLead->featured_image,'large') }}" alt="" fetchpriority="high"></a>
@else
<div class="atelier-cover-picture atelier-abstract" aria-hidden="true"><span></span></div>
@endif
<span class="atelier-image-label">{{ $aEn?'In the frame':'En el punto de mira' }}</span>
</div>
<div class="atelier-cover-copy"><span class="atelier-kicker">{{ $aEn?'Cover story':'En portada' }} <span aria-hidden="true">↗</span></span><h1><a href="{{ ($aLead->public_url ?? blog_url($aLead->slug)) }}">{{ html_entity_decode($aLead->title,ENT_QUOTES,'UTF-8') }}</a></h1><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($aLead->excerpt?:($aLead->content??'')),ENT_QUOTES,'UTF-8'))),0,225,'…') }}</p><a class="atelier-read" href="{{ ($aLead->public_url ?? blog_url($aLead->slug)) }}">{{ $aEn?'Read the story':'Leer el artículo' }} <span aria-hidden="true">↗</span></a></div>
</article>
@endif
@if(count($aPosts))
<div class="atelier-section-head"><h2>{{ $aEn?'The notebook':'El cuaderno' }}</h2><span>{{ $aEn?'Read, question, discover.':'Leer, preguntar, descubrir.' }}</span></div>
<div class="atelier-grid">
@foreach($aPosts as $aPost)
<article class="atelier-card" data-post-id="{{ $aPost->id }}">
@if(!empty($aPost->featured_image)&&empty($aPost->hide_featured_image))<a class="atelier-card-picture" href="{{ ($aPost->public_url ?? blog_url($aPost->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($aPost->featured_image,'medium') }}" alt="" loading="lazy"></a>@endif
<h2><a href="{{ ($aPost->public_url ?? blog_url($aPost->slug)) }}">{{ html_entity_decode($aPost->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',strip_tags($aPost->excerpt?:($aPost->content??'')))),0,160,'…') }}</p><a class="atelier-read" href="{{ ($aPost->public_url ?? blog_url($aPost->slug)) }}">{{ $aEn?'Keep reading':'Seguir leyendo' }} <span aria-hidden="true">↗</span></a>
</article>
@endforeach
</div>
@endif
@include('blog.layouts._blog-pagination')
@if($aHome)
<section class="atelier-statement" id="mirada"><div class="atelier-statement-heading"><span class="atelier-kicker">{{ $aEn?'Our perspective':'Nuestra mirada' }}</span><h2>{{ $aEn?'Behind every work, there is a point of view.':'Detrás de cada obra hay una mirada.' }}</h2></div><div class="atelier-statement-copy"><p>{{ site_setting($aEn?'footer_short_description_en':'footer_short_description_es', $aEn?'We are interested in what is made, how it is made and who makes it. A space to think about images, creative decisions and authorship.':'Nos interesa lo que se crea, cómo se crea y quién lo hace. Un espacio para pensar las imágenes, las decisiones creativas y la autoría.') }}</p><div class="atelier-pillars"><div><span>01</span><h3>{{ $aEn?'The work':'La obra' }}</h3><p>{{ $aEn?'Looking beyond the first impression.':'Mirar más allá de la primera impresión.' }}</p></div><div><span>02</span><h3>{{ $aEn?'The process':'El proceso' }}</h3><p>{{ $aEn?'Ideas, tools and decisions.':'Ideas, herramientas y decisiones.' }}</p></div><div><span>03</span><h3>{{ $aEn?'The author':'La autoría' }}</h3><p>{{ $aEn?'A voice behind each image.':'Una voz detrás de cada imagen.' }}</p></div></div></div></section>
@endif
</section>
