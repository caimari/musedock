{{-- Editorial forum: a text-led lead, genuine archive cards and a compact editorial statement. --}}
@php
$fHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$fItems=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$fItems=array_map(fn($p)=>is_object($p)?$p:(object)$p,$fItems);
$fLead=$fHome?array_shift($fItems):null;
$fEn=detectLanguage()==='en';
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-forum.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-forum.css') }}">
<section class="forum-magazine" aria-label="{{ $fEn?'Editorial magazine':'Revista editorial' }}">
@if($fLead)
<div class="forum-intro"><span>{{ (int)tenant_id() === 39 ? site_setting($fEn?'blog_editorial_tagline_en':'blog_editorial_tagline_es','') : ($fEn?'An independent perspective':'Una mirada independiente') }}</span><span>{{ $fEn?'Culture · society · public space':'Cultura · sociedad · espacio público' }}</span></div>
<article class="forum-lead" data-post-id="{{ $fLead->id }}">
<div class="forum-lead-copy"><span class="forum-eyebrow">{{ $fEn?'In focus':'En primer plano' }}</span>
<h1><a href="{{ ($fLead->public_url ?? blog_url($fLead->slug)) }}">{{ html_entity_decode($fLead->title,ENT_QUOTES,'UTF-8') }}</a></h1>
<p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($fLead->excerpt?:($fLead->content??'')),ENT_QUOTES,'UTF-8'))),0,215,'…') }}</p>
<a class="forum-read" href="{{ ($fLead->public_url ?? blog_url($fLead->slug)) }}">{{ $fEn?((int)tenant_id() === 39?'Read the article':'Read the guide'):'Leer el artículo' }} <span aria-hidden="true">↗</span></a>
</div>
@if(!empty($fLead->featured_image)&&empty($fLead->hide_featured_image))
@php
$fTs=!empty($fLead->published_at)?strtotime((string)$fLead->published_at):false;
$fMes=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$fDate=$fTs?($fEn?date('F j, Y',$fTs):date('j',$fTs).' de '.$fMes[(int)date('n',$fTs)-1].' de '.date('Y',$fTs)):'';
@endphp
<a class="forum-lead-art forum-lead-mat" href="{{ ($fLead->public_url ?? blog_url($fLead->slug)) }}" tabindex="-1" aria-hidden="true"><span class="forum-mat-side">{{ $fEn?'Art / Ideas / City':'Arte / Ideas / Ciudad' }}</span><span class="forum-mat-frame"><img src="{{ media_thumb_url($fLead->featured_image,'large') }}" alt=""></span><span class="forum-mat-caption"><em>{{ $fEn?'Featured reading':'Lectura destacada' }}</em>@if($fDate)<span>{{ $fDate }}</span>@endif</span></a>
@else
<div class="forum-lead-art forum-artwork" aria-hidden="true"><span class="forum-art-orbit"></span><span class="forum-art-block"></span><span class="forum-art-disc"></span><span class="forum-art-caption">{{ $fEn?'ART / IDEAS / CITY':'ARTE / IDEAS / CIUDAD' }}</span></div>
@endif
</article>
@endif
@if(count($fItems))
<div class="forum-section-heading"><h2>{{ $fEn?'Reading room':'Cuaderno de lecturas' }}</h2><span>{{ $fEn?'Ideas with context':'Ideas con contexto' }}</span></div>
<div class="forum-grid">
@foreach($fItems as $fPost)
<article class="forum-card" data-post-id="{{ $fPost->id }}">
@if(!empty($fPost->featured_image)&&empty($fPost->hide_featured_image))<a class="forum-card-image" href="{{ ($fPost->public_url ?? blog_url($fPost->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($fPost->featured_image,'medium') }}" alt="" loading="lazy"></a>@endif
<h2><a href="{{ ($fPost->public_url ?? blog_url($fPost->slug)) }}">{{ html_entity_decode($fPost->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',strip_tags($fPost->excerpt?:($fPost->content??'')))),0,155,'…') }}</p><a class="forum-read" href="{{ ($fPost->public_url ?? blog_url($fPost->slug)) }}">{{ $fEn?'Read article':'Seguir leyendo' }} <span aria-hidden="true">↗</span></a>
</article>
@endforeach
</div>
@endif
@if($fHome)
<section class="forum-perspective" id="enfoque"><div><span class="forum-eyebrow">{{ $fEn?'Our perspective':'Nuestro enfoque' }}</span><h2>{{ $fEn?'A space for thinking together.':'Un espacio para pensar en común.' }}</h2></div><div><p>{{ site_setting($fEn?'footer_short_description_en':'footer_short_description_es', $fEn?'Culture belongs in the public conversation. We look at creation, the places we inhabit and the ideas that connect them.':'La cultura forma parte de la conversación pública. Nos interesan la creación, los lugares que habitamos y las ideas que los conectan.') }}</p><div class="forum-topics"><span>{{ $fEn?'Culture & creation':'Cultura y creación' }}</span><span>{{ $fEn?'Society & debate':'Sociedad y debate' }}</span><span>{{ $fEn?'Cities & everyday life':'Ciudad y vida cotidiana' }}</span></div></div></section>
@endif
@include('blog.layouts._blog-pagination')
</section>
