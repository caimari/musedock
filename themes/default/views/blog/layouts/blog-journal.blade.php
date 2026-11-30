{{-- Journal: portada de revista con historia destacada enmarcada, rejilla de tres columnas y presentación del medio. --}}
@php
$jHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$jPosts=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$jPosts=array_map(fn($p)=>is_object($p)?$p:(object)$p,$jPosts);
// Portada: el «Principal del hero» elegido en el editor; si no hay, la última historia
$jPrimary=$jHome?($heroPrimaryPost??null):null;
if($jPrimary){$jPosts=array_values(array_filter($jPosts,fn($p)=>(int)$p->id!==(int)$jPrimary->id));$jLead=$jPrimary;}
else{$jLead=$jHome?array_shift($jPosts):null;}
$jEn=detectLanguage()==='en';
$jText=fn($p,$n)=>mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($p->excerpt?:($p->content??'')),ENT_QUOTES,'UTF-8'))),0,$n,'…');
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-journal.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-journal.css') }}">
<section class="journal-magazine" aria-label="{{ $jEn?'Journal of women’s stories':'Diario de historias de mujeres' }}">
@if($jLead)
<div class="journal-running"><span>{{ $jEn?'A journal of stories and conversations':'Un diario de historias y conversaciones' }}</span><span>{{ $jEn?'Reinvention / Creativity / Life':'Reinvención / Creatividad / Vida' }}</span></div>
<article class="journal-cover" data-post-id="{{ $jLead->id }}">
@if(!empty($jLead->featured_image)&&empty($jLead->hide_featured_image))
<div class="journal-cover-visual"><span class="journal-note" aria-hidden="true">{{ $jEn?'Open notebook':'Cuaderno abierto' }}</span>
<a class="journal-cover-picture" href="{{ ($jLead->public_url ?? blog_url($jLead->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($jLead->featured_image,'large') }}" alt="" fetchpriority="high"></a></div>
@endif
<div class="journal-cover-copy"><span class="journal-kicker">{{ $jEn?'Cover story':'En portada' }} <span aria-hidden="true">✦</span></span><h1><a href="{{ ($jLead->public_url ?? blog_url($jLead->slug)) }}">{{ html_entity_decode($jLead->title,ENT_QUOTES,'UTF-8') }}</a></h1><p>{{ $jText($jLead,225) }}</p><a class="journal-read" href="{{ ($jLead->public_url ?? blog_url($jLead->slug)) }}">{{ $jEn?'Read the story':'Leer la historia' }} <span aria-hidden="true">↗</span></a></div>
</article>
@endif
@if(count($jPosts))
@if($jHome)<div class="journal-section-head"><h2>{{ $jEn?'The diary':'El diario' }}</h2><span>{{ $jEn?'Women who create, begin again and find their own way.':'Mujeres que crean, vuelven a empezar y encuentran su camino.' }}</span></div>@endif
<div class="journal-grid">
@foreach($jPosts as $jPost)
<article class="journal-card" data-post-id="{{ $jPost->id }}">
@if(!empty($jPost->featured_image)&&empty($jPost->hide_featured_image))<a class="journal-card-picture" href="{{ ($jPost->public_url ?? blog_url($jPost->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($jPost->featured_image,'medium') }}" alt="" loading="lazy"></a>@endif
<h2><a href="{{ ($jPost->public_url ?? blog_url($jPost->slug)) }}">{{ html_entity_decode($jPost->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ $jText($jPost,160) }}</p><a class="journal-read" href="{{ ($jPost->public_url ?? blog_url($jPost->slug)) }}">{{ $jEn?'Keep reading':'Seguir leyendo' }} <span aria-hidden="true">↗</span></a>
</article>
@endforeach
</div>
@elseif(!$jLead)
<p class="journal-empty">{{ $jEn?'There are no published stories in this section yet.':'Todavía no hay historias publicadas en esta sección.' }}</p>
@endif
@include('blog.layouts._blog-pagination')
@if($jHome)
<section class="journal-statement" id="mirada"><div><span class="journal-kicker">{{ $jEn?'Our perspective':'Nuestra mirada' }}</span><h2>{{ $jEn?'Every life has a voice.':'Cada vida tiene una voz.' }}</h2></div><div class="journal-statement-copy"><p>{{ site_setting($jEn?'footer_short_description_en':'footer_short_description_es','') }}</p><div class="journal-pillars"><div><span>01</span><h3>{{ $jEn?'Reinvention':'Reinvención' }}</h3><p>{{ $jEn?'The courage to begin again.':'El valor de volver a empezar.' }}</p></div><div><span>02</span><h3>{{ $jEn?'Creativity':'Creatividad' }}</h3><p>{{ $jEn?'What they make, and why.':'Lo que crean y por qué.' }}</p></div><div><span>03</span><h3>{{ $jEn?'Everyday life':'Vida cotidiana' }}</h3><p>{{ $jEn?'The extraordinary, close by.':'Lo extraordinario, de cerca.' }}</p></div></div></div></section>
@endif
</section>
