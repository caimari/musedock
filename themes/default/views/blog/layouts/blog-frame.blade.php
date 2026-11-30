{{-- Frame: documentary editorial, using only published content. --}}
@php
$fHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$fPosts=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$fPosts=array_map(fn($p)=>is_object($p)?$p:(object)$p,$fPosts);
$fLead=$fHome?array_shift($fPosts):null;
$fEn=detectLanguage()==='en';
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-frame.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-frame.css') }}">
<section class="frame-journal">
@if($fHome)
<header class="frame-intro"><span class="frame-label"><i aria-hidden="true"></i> {{ $fEn?'Documentary / Non-fiction / Authorship':'Documental / No ficción / Autoría' }}</span><h1>{{ $fEn?'Reality has more than one frame.':'La realidad tiene más de un encuadre.' }}</h1><p>{{ $fEn?'Films, people and creative decisions. Looking at the world through documentary cinema.':'Películas, personas y decisiones creativas. Mirar el mundo desde el cine documental.' }}</p></header>
@endif
@if($fLead)
<article class="frame-feature" data-post-id="{{ $fLead->id }}"><div class="frame-screen">
@if(!empty($fLead->featured_image)&&empty($fLead->hide_featured_image))<a href="{{ blog_url($fLead->slug) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($fLead->featured_image,'large') }}" alt="" fetchpriority="high"></a>@endif
<div class="frame-screen-caption"><span>{{ $fEn?'Reading room':'Sala de lectura' }}</span><span aria-hidden="true">01 / {{ str_pad((string)(count($fPosts)+1),2,'0',STR_PAD_LEFT) }}</span></div></div><div class="frame-feature-copy"><span class="frame-label">{{ $fEn?'In focus':'En foco' }}</span><h2><a href="{{ blog_url($fLead->slug) }}">{{ html_entity_decode($fLead->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($fLead->excerpt?:($fLead->content??'')),ENT_QUOTES,'UTF-8'))),0,240,'…') }}</p><a class="frame-read" href="{{ blog_url($fLead->slug) }}">{{ $fEn?'Read the article':'Leer el artículo' }} <span aria-hidden="true">↗</span></a></div></article>
@endif
@if(count($fPosts))
<div class="frame-grid">@foreach($fPosts as $fPost)<article>@if(!empty($fPost->featured_image)&&empty($fPost->hide_featured_image))<a class="frame-card-image" href="{{ blog_url($fPost->slug) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($fPost->featured_image,'medium') }}" alt="" loading="lazy"></a>@endif<h2><a href="{{ blog_url($fPost->slug) }}">{{ html_entity_decode($fPost->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',strip_tags($fPost->excerpt?:($fPost->content??'')))),0,160,'…') }}</p><a class="frame-read" href="{{ blog_url($fPost->slug) }}">{{ $fEn?'Keep reading':'Seguir leyendo' }} ↗</a></article>@endforeach</div>
@endif
@if($fHome)
<section class="frame-manifesto" id="mirada"><div><span class="frame-label">{{ $fEn?'Our perspective':'Nuestra mirada' }}</span><h2>{{ $fEn?'Observe. Listen. Tell.':'Observar. Escuchar. Contar.' }}</h2><p>{{ site_setting($fEn?'footer_short_description_en':'footer_short_description_es','') }}</p></div><div class="frame-notes"><div><span>01</span><h3>{{ $fEn?'The films':'Las películas' }}</h3><p>{{ $fEn?'Stories, forms and points of view.':'Historias, formas y puntos de vista.' }}</p></div><div><span>02</span><h3>{{ $fEn?'The voices':'Las voces' }}</h3><p>{{ $fEn?'The people behind and in front of the camera.':'Quienes están detrás y delante de la cámara.' }}</p></div><div><span>03</span><h3>{{ $fEn?'The craft':'El oficio' }}</h3><p>{{ $fEn?'Research, filming, editing and the ethics of representation.':'Investigación, rodaje, montaje y ética de la representación.' }}</p></div></div></section>
@endif
@include('blog.layouts._blog-pagination')
</section>
