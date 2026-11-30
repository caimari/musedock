{{-- Score: a musical editorial layout with no simulated player or invented releases. --}}
@php
$sHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$sItems=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$sItems=array_map(fn($p)=>is_object($p)?$p:(object)$p,$sItems);
$sLead=$sHome?array_shift($sItems):null;
$sEn=detectLanguage()==='en';
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-score.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-score.css') }}">
<section class="score-magazine" aria-label="{{ $sEn?'Music magazine':'Revista musical' }}">
@if($sLead)
<div class="score-running"><span>{{ $sEn?'Music, from the inside':'La música, desde dentro' }}</span><span>{{ $sEn?'Composition · Performance · Creation':'Composición · Interpretación · Creación' }}</span></div>
<article class="score-lead" data-post-id="{{ $sLead->id }}">
<div class="score-lead-copy"><span class="score-eyebrow">{{ $sEn?'Featured reading':'Lectura destacada' }}</span><h1><a href="{{ blog_url($sLead->slug) }}">{{ html_entity_decode($sLead->title,ENT_QUOTES,'UTF-8') }}</a></h1><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($sLead->excerpt?:($sLead->content??'')),ENT_QUOTES,'UTF-8'))),0,215,'…') }}</p><a class="score-read" href="{{ blog_url($sLead->slug) }}">{{ $sEn?'Read the article':'Leer el artículo' }} <span aria-hidden="true">↗</span></a></div>
<div class="score-lead-visual"><div class="score-staff" aria-hidden="true"></div>
@if(!empty($sLead->featured_image)&&empty($sLead->hide_featured_image))<a class="score-picture" href="{{ blog_url($sLead->slug) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($sLead->featured_image,'large') }}" alt="" fetchpriority="high"></a>@else<div class="score-picture score-abstract" aria-hidden="true"><span></span></div>@endif
<span class="score-visual-caption">{{ $sEn?'Ideas, voices and creative processes.':'Ideas, voces y procesos creativos.' }}</span></div>
</article>
@endif
@if(count($sItems))
<div class="score-section-heading"><h2>{{ $sEn?'Listening notes':'Notas de lectura' }}</h2><span>{{ $sEn?'Stories behind the sound':'Historias detrás del sonido' }}</span></div>
<div class="score-grid">@foreach($sItems as $sPost)<article class="score-card" data-post-id="{{ $sPost->id }}">
@if(!empty($sPost->featured_image)&&empty($sPost->hide_featured_image))<a class="score-card-picture" href="{{ blog_url($sPost->slug) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($sPost->featured_image,'medium') }}" alt="" loading="lazy"></a>@endif
<div class="score-card-copy"><h2><a href="{{ blog_url($sPost->slug) }}">{{ html_entity_decode($sPost->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',strip_tags($sPost->excerpt?:($sPost->content??'')))),0,135,'…') }}</p><a class="score-read" href="{{ blog_url($sPost->slug) }}">{{ $sEn?'Keep reading':'Seguir leyendo' }} <span aria-hidden="true">↗</span></a></div></article>@endforeach</div>
@endif
@if($sHome)
<section class="score-project" id="proyecto"><div><span class="score-eyebrow">{{ $sEn?'Our editorial perspective':'Nuestra mirada editorial' }}</span><h2>{{ $sEn?'Behind every sound, someone creates.':'Detrás de cada sonido, alguien crea.' }}</h2></div><div><p>{{ site_setting($sEn?'footer_short_description_en':'footer_short_description_es', $sEn?'A publication about composers, performers and the people who make music.':'Un medio sobre compositores, intérpretes y quienes hacen la música.') }}</p><div class="score-focus"><span>{{ $sEn?'Compose':'Componer' }}</span><span>{{ $sEn?'Perform':'Interpretar' }}</span><span>{{ $sEn?'Listen':'Escuchar' }}</span></div></div></section>
@endif
@include('blog.layouts._blog-pagination')
</section>
