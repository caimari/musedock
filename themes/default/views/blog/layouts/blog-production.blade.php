@php
$pHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$pItems=is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts);
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-production.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-production.css') }}">
<div class="production-site">
@if($pHome)
<section class="production-opening"><div class="production-location"><span>Productora cinematográfica</span><span>Barcelona / Mallorca</span></div><div class="production-hero"><div><span class="production-eyebrow">Cautor Films</span><h1>Cine de autor.<br><em>Mirada propia.</em></h1><p>Historias, imágenes y encuentros alrededor del cine. Un espacio para desarrollar proyectos con identidad y acercarlos a su público.</p><a class="production-contact" href="mailto:{{ site_setting('contact_email','') }}">Hablemos de tu proyecto <span aria-hidden="true">↗</span></a></div><div class="production-mark" aria-hidden="true"><span>C</span><i></i><small>CAUTOR / FILMS</small></div></div><div class="production-bottomline"><span>Cine · Creación · Encuentros</span><a href="#productora">Conoce la productora ↓</a></div></section>
<section class="production-about" id="productora"><span class="production-eyebrow">01 / La productora</span><div><h2>Una historia empieza<br>con una forma de mirar.</h2><p>{{ site_setting('footer_short_description_es','') }}</p></div></section>
<section class="production-practice" id="actividad"><div class="production-section-heading"><span class="production-eyebrow">02 / Actividad</span><h2>Del proyecto al encuentro.</h2></div><div class="production-services"><article><span>01</span><h3>Producción cinematográfica</h3><p>Proyectos de cine con voz propia. La obra y su punto de vista en el centro.</p></article><article><span>02</span><h3>Encuentros y eventos</h3><p>Espacios para compartir películas y reunir a creadores y público.</p></article><article><span>03</span><h3>Cultura cinematográfica</h3><p>Cine de autor, conversaciones y nuevas formas de acercarse a las imágenes.</p></article></div></section>
@endif
@if(count($pItems))
<section class="production-readings" id="lecturas"><div class="production-section-heading"><span class="production-eyebrow">Cuaderno</span><h2>Alrededor del cine.</h2></div>@foreach($pItems as $pItem)@php $pPost=is_object($pItem)?$pItem:(object)$pItem; @endphp<article><h3><a href="{{ blog_url($pPost->slug) }}">{{ html_entity_decode($pPost->title,ENT_QUOTES,'UTF-8') }}</a></h3><a class="production-text-link" href="{{ blog_url($pPost->slug) }}">Leer artículo <span aria-hidden="true">↗</span></a></article>@endforeach</section>
@endif
@if($pHome)<section class="production-invitation" id="contacto"><span class="production-eyebrow">03 / Contacto</span><h2>¿Una historia por contar?</h2><a href="mailto:{{ site_setting('contact_email','') }}">{{ site_setting('contact_email','') }} <span aria-hidden="true">↗</span></a></section>@endif
@include('blog.layouts._blog-pagination')
</div>
