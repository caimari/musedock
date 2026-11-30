@php
$cHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$cPosts=is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts);
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-cinematheque.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-cinematheque.css') }}">
<div class="cinematheque">
@if($cHome)
<section class="cinematheque-cover"><div class="cinematheque-side"><span>CINE / IBEROAMÉRICA</span><span aria-hidden="true">24 FOTOGRAMAS.<br>INFINITAS MIRADAS.</span></div><div class="cinematheque-heading"><span class="cinematheque-kicker">IberoFilms · Cine independiente</span><h1>CINE SIN<br><em>FRONTERAS.</em></h1><div class="cinematheque-lede"><p>Películas, cineastas y miradas del espacio iberoamericano. Un lugar para descubrir obras y conversar sobre el cine que las hace posibles.</p><a href="{{ url('/films') }}">EXPLORAR PELÍCULAS <span aria-hidden="true">↗</span></a></div></div></section>
<section class="cinematheque-identity" id="mirada"><span class="cinematheque-kicker">Nuestra mirada</span><p>{{ site_setting('footer_short_description_es','') }}</p></section>
@endif
@if(count($cPosts))
<section class="cinematheque-journal"><header><h2>CUADERNO DE CINE</h2><span>Lecturas / Ideas / Conversaciones</span></header>@foreach($cPosts as $cItem)@php $cPost=is_object($cItem)?$cItem:(object)$cItem; @endphp<article><div class="cinematheque-date"><span>LECTURA</span>@php $cDate=$cPost->published_at??$cPost->created_at; $cTs=$cDate instanceof \DateTimeInterface?$cDate->getTimestamp():strtotime((string)$cDate); @endphp<time>{{ $cTs?date('d.m.Y',$cTs):'' }}</time></div><div><h3><a href="{{ blog_url($cPost->slug) }}">{{ html_entity_decode($cPost->title,ENT_QUOTES,'UTF-8') }}</a></h3><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',strip_tags($cPost->excerpt?:($cPost->content??'')))),0,210,'…') }}</p></div><a class="cinematheque-arrow" href="{{ blog_url($cPost->slug) }}" aria-label="Leer {{ $cPost->title }}">↗</a></article>@endforeach</section>
@endif
@include('blog.layouts._blog-pagination')
</div>
