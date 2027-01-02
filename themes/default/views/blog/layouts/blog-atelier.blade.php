{{-- Atelier: visual editorial cover, real articles and a statement of purpose. --}}
@php
$aHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$aPosts=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$aPosts=array_map(fn($p)=>is_object($p)?$p:(object)$p,$aPosts);
// Portada: el «Principal del hero» elegido en el editor (fijo aunque se publiquen más); si no hay, el último
$aPrimary=$aHome?($heroPrimaryPost??null):null;
if($aPrimary){$aPosts=array_values(array_filter($aPosts,fn($p)=>(int)$p->id!==(int)$aPrimary->id));$aLead=$aPrimary;}
else{$aLead=$aHome?array_shift($aPosts):null;}
$aLang=detectLanguage();
$aEn=$aLang==='en';
// Textos propios de cada sitio y por idioma (ajuste «atelier_texts»: {"es":{"clave":"texto"},"ca":{…}}); sin ellos, los de siempre
$aTexts=json_decode((string)site_setting('atelier_texts',''),true);
$aT=function(string $key,string $es,string $en) use ($aTexts,$aLang,$aEn):string{
    $v=is_array($aTexts)?($aTexts[$aLang][$key]??null):null;
    return is_string($v)&&trim($v)!==''?$v:($aEn?$en:$es);
};
// Listados sin artículo principal: el titular de la sección es el H1 (en categoría o etiqueta, con su nombre)
$aTopic=(string)($category->name??$tag->name??'');
$aHeadTag=$aLead||!empty($showCategoryHeading)?'h2':'h1';
$aHeadText=$aHeadTag==='h1'&&$aTopic!==''?$aTopic:$aT('section_title','El cuaderno','The notebook');
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-atelier.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-atelier.css') }}">
<section class="atelier-magazine" aria-label="{{ $aT('aria','Revista de arte y autoría','Art and authorship magazine') }}">
@if($aLead)
<div class="atelier-running-head"><span>{{ $aT('running_left','Un espacio editorial para la creación','An editorial space for creation') }}</span><span>{{ $aT('running_right','Arte / Imagen / Proceso','Art / Image / Process') }}</span></div>
<article class="atelier-cover" data-post-id="{{ $aLead->id }}">
<div class="atelier-cover-visual">
<span class="atelier-vertical-note" aria-hidden="true">{{ $aT('vertical_note','Otra forma de mirar','A closer look') }}</span>
@if(!empty($aLead->featured_image)&&empty($aLead->hide_featured_image))
<a class="atelier-cover-picture" href="{{ ($aLead->public_url ?? blog_url($aLead->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($aLead->featured_image,'large') }}" alt="" fetchpriority="high"></a>
@else
<div class="atelier-cover-picture atelier-abstract" aria-hidden="true"><span></span></div>
@endif
<span class="atelier-image-label">{{ $aT('image_label','En el punto de mira','In the frame') }}</span>
</div>
<div class="atelier-cover-copy"><span class="atelier-kicker">{{ $aT('cover_kicker','En portada','Cover story') }} <span aria-hidden="true">↗</span></span><h1><a href="{{ ($aLead->public_url ?? blog_url($aLead->slug)) }}">{{ html_entity_decode($aLead->title,ENT_QUOTES,'UTF-8') }}</a></h1><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($aLead->excerpt?:($aLead->content??'')),ENT_QUOTES,'UTF-8'))),0,225,'…') }}</p><a class="atelier-read" href="{{ ($aLead->public_url ?? blog_url($aLead->slug)) }}">{{ $aT('cover_read','Leer el artículo','Read the story') }} <span aria-hidden="true">↗</span></a></div>
</article>
@endif
@if(count($aPosts))
<div class="atelier-section-head"><{{ $aHeadTag }}>{{ $aHeadText }}</{{ $aHeadTag }}><span>{{ $aT('section_subtitle','Leer, preguntar, descubrir.','Read, question, discover.') }}</span></div>
<div class="atelier-grid">
@foreach($aPosts as $aPost)
<article class="atelier-card" data-post-id="{{ $aPost->id }}">
@if(!empty($aPost->featured_image)&&empty($aPost->hide_featured_image))<a class="atelier-card-picture" href="{{ ($aPost->public_url ?? blog_url($aPost->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($aPost->featured_image,'medium') }}" alt="" loading="lazy"></a>@endif
<h2><a href="{{ ($aPost->public_url ?? blog_url($aPost->slug)) }}">{{ html_entity_decode($aPost->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',strip_tags($aPost->excerpt?:($aPost->content??'')))),0,160,'…') }}</p><a class="atelier-read" href="{{ ($aPost->public_url ?? blog_url($aPost->slug)) }}">{{ $aT('card_read','Seguir leyendo','Keep reading') }} <span aria-hidden="true">↗</span></a>
</article>
@endforeach
</div>
@endif
@include('blog.layouts._blog-pagination')
@if($aHome)
<section class="atelier-statement" id="mirada"><div class="atelier-statement-heading"><span class="atelier-kicker">{{ $aT('statement_kicker','Nuestra mirada','Our perspective') }}</span><h2>{{ $aT('statement_title','Detrás de cada obra hay una mirada.','Behind every work, there is a point of view.') }}</h2></div><div class="atelier-statement-copy"><p>{{ $aT('statement_text',(string)site_setting('footer_short_description_es','Nos interesa lo que se crea, cómo se crea y quién lo hace. Un espacio para pensar las imágenes, las decisiones creativas y la autoría.'),(string)site_setting('footer_short_description_en','We are interested in what is made, how it is made and who makes it. A space to think about images, creative decisions and authorship.')) }}</p><div class="atelier-pillars"><div><span>01</span><h3>{{ $aT('pillar1_title','La obra','The work') }}</h3><p>{{ $aT('pillar1_text','Mirar más allá de la primera impresión.','Looking beyond the first impression.') }}</p></div><div><span>02</span><h3>{{ $aT('pillar2_title','El proceso','The process') }}</h3><p>{{ $aT('pillar2_text','Ideas, herramientas y decisiones.','Ideas, tools and decisions.') }}</p></div><div><span>03</span><h3>{{ $aT('pillar3_title','La autoría','The author') }}</h3><p>{{ $aT('pillar3_text','Una voz detrás de cada imagen.','A voice behind each image.') }}</p></div></div></div></section>
@endif
</section>
