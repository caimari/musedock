@php
// Enlace en el idioma de la página si el controlador lo trae (sitios con varios idiomas)
$uHref=$uPost->public_url??blog_url($uPost->slug);
$uEn=detectLanguage()==='en';
$uImage=empty($uPost->hide_featured_image)?($uPost->featured_image??''):'';
$uTextCard=$uVariant==='brief'||($uPost->post_type??'post')==='brief'||!$uImage;
$uImage=$uImage?media_thumb_url($uImage,'medium'):'';
$uDate=$uPost->published_at??$uPost->created_at??null;
$uDateLabel=$uDate instanceof \DateTimeInterface?$uDate->format('M j, Y'):($uDate?date('M j, Y',strtotime($uDate)):'');
$uExcerpt=trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($uPost->excerpt??''),ENT_QUOTES,'UTF-8')));
@endphp
<article class="up-card up-card--{{ $uVariant }}{{ $uTextCard ? ' up-card--text' : '' }}" data-post-id="{{ $uPost->id }}">
@if(!$uTextCard)
<a class="up-picture" href="{{ $uHref }}" aria-label="{{ $uPost->title }}"><img src="{{ $uImage }}" alt="" loading="{{ $uVariant==='hero'?'eager':'lazy' }}"></a>
@endif
<div class="up-copy">
@if($uVariant==='hero')<span class="up-eyebrow">{{ $uEn?'In focus':'En portada' }}</span>@endif
@if($uDateLabel)<time>{{ $uDateLabel }}</time>@endif
<h2><a href="{{ $uHref }}">{{ html_entity_decode($uPost->title,ENT_QUOTES,'UTF-8') }}</a></h2>
@if($uExcerpt)<p>{{ mb_strimwidth($uExcerpt,0,220,'…') }}</p>@endif
@if($uTextCard)<a class="up-read-brief" href="{{ $uHref }}">{{ $uEn?'Read brief':'Leer noticia' }} <span aria-hidden="true">→</span></a>@endif
</div>
</article>
