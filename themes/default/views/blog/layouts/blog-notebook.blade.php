{{-- Notebook: a personal editorial journal, including an honest launch state. --}}
@php
$nHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$nItems=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$nItems=array_map(fn($p)=>is_object($p)?$p:(object)$p,$nItems);
$nLead=$nHome&&count($nItems)?array_shift($nItems):null;
$nEn=detectLanguage()==='en';
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-notebook.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-notebook.css') }}">
<section class="notebook-magazine" aria-label="{{ $nEn?'Editorial journal':'Diario editorial' }}">
@if($nHome)
<div class="notebook-running"><span>{{ $nEn?'A journal of stories and conversations':'Un diario de historias y conversaciones' }}</span><span aria-hidden="true">✦</span></div>
@if(!$nLead)
<section class="notebook-opening"><div class="notebook-opening-copy"><span class="notebook-kicker">{{ $nEn?'Welcome to':'Bienvenida a' }} {{ site_setting('site_name','') }}</span><h1>{{ $nEn?'Real lives.':'Vidas reales.' }}<em>{{ $nEn?'Their own perspective.':'Miradas propias.' }}</em></h1><p>{{ $nEn?'Women who create, reinvent themselves and find their own way. Not for being in the spotlight, but for what they do and how they live it.':'Mujeres que crean, se reinventan y encuentran su camino. No por estar bajo los focos, sino por lo que hacen y cómo lo viven.' }}</p><a class="notebook-link" href="#mirada">{{ $nEn?'Discover our perspective':'Conoce nuestra mirada' }} <span aria-hidden="true">↓</span></a></div><aside class="notebook-margin"><span class="notebook-quote" aria-hidden="true">“</span><p>{{ $nEn?'Not every extraordinary story makes the headlines.':'No todas las historias extraordinarias llegan a los titulares.' }}</p><div class="notebook-threads"><span>{{ $nEn?'Reinvention':'Reinvención' }}</span><span>{{ $nEn?'Creativity':'Creatividad' }}</span><span>{{ $nEn?'Everyday life':'Vida cotidiana' }}</span></div></aside></section>
<section class="notebook-launch"><div><span class="notebook-kicker">{{ $nEn?'The journal':'El diario' }}</span><h2>{{ $nEn?'The first pages are still to come.':'Las primeras páginas están por llegar.' }}</h2></div><p>{{ $nEn?'We are preparing our first stories. Would you like to suggest a conversation or share a personal journey?':'Estamos preparando las primeras historias. ¿Quieres proponer una conversación o compartir una trayectoria?' }} <a href="mailto:{{ site_setting('contact_email','') }}">{{ $nEn?'Write to the editorial team':'Escribe a la redacción' }} <span aria-hidden="true">↗</span></a></p></section>
@else
<article class="notebook-feature" data-post-id="{{ $nLead->id }}"><span class="notebook-kicker">{{ $nEn?'Open notebook':'Cuaderno abierto' }}</span><h1><a href="{{ ($nLead->public_url ?? blog_url($nLead->slug)) }}">{{ html_entity_decode($nLead->title,ENT_QUOTES,'UTF-8') }}</a></h1>
@if(!empty($nLead->featured_image)&&empty($nLead->hide_featured_image))<a class="notebook-image" href="{{ ($nLead->public_url ?? blog_url($nLead->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($nLead->featured_image,'large') }}" alt="" fetchpriority="high"></a>@endif
<p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',strip_tags($nLead->excerpt?:($nLead->content??'')))),0,250,'…') }}</p><a class="notebook-link" href="{{ ($nLead->public_url ?? blog_url($nLead->slug)) }}">{{ $nEn?'Read the story':'Leer la historia' }} <span aria-hidden="true">↗</span></a></article>
@endif
@endif
@if(count($nItems))
<div class="notebook-stories">@foreach($nItems as $nPost)<article data-post-id="{{ $nPost->id }}">
@if(!empty($nPost->featured_image)&&empty($nPost->hide_featured_image))<a class="notebook-card-image" href="{{ ($nPost->public_url ?? blog_url($nPost->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($nPost->featured_image,'medium') }}" alt="" loading="lazy"></a>@endif
<div><h2><a href="{{ ($nPost->public_url ?? blog_url($nPost->slug)) }}">{{ html_entity_decode($nPost->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',strip_tags($nPost->excerpt?:($nPost->content??'')))),0,160,'…') }}</p><a class="notebook-link" href="{{ ($nPost->public_url ?? blog_url($nPost->slug)) }}">{{ $nEn?'Keep reading':'Seguir leyendo' }} <span aria-hidden="true">↗</span></a></div></article>@endforeach</div>
@elseif(!$nHome)
<p class="notebook-empty">{{ $nEn?'There are no published stories in this section yet.':'Todavía no hay historias publicadas en esta sección.' }}</p>
@endif
@if($nHome)
<section class="notebook-about" id="mirada"><span class="notebook-kicker">{{ $nEn?'Our perspective':'Nuestra mirada' }}</span><div><h2>{{ $nEn?'Every life has a voice.':'Cada vida tiene una voz.' }}</h2><p>{{ site_setting($nEn?'footer_short_description_en':'footer_short_description_es','') }}</p></div></section>
@endif
@include('blog.layouts._blog-pagination')
</section>
