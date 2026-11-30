@php
$rtUrl=$rtPost->public_url??blog_url($rtPost->slug);
$rtImage=empty($rtPost->hide_featured_image)?($rtPost->featured_image??''):'';
if(!$rtImage)$rtImage='/assets/themes/default/img/blog-default.svg';
elseif(!str_starts_with($rtImage,'/')&&!str_starts_with($rtImage,'http'))$rtImage=asset($rtImage);
$rtImage=media_thumb_url($rtImage,'medium');
$rtDate=$rtPost->published_at??$rtPost->created_at??null;
$rtDateText=$rtDate instanceof \DateTimeInterface?$rtDate->format('d/m/Y'):($rtDate?date('d/m/Y',strtotime($rtDate)):'');
$rtText=trim(preg_replace('/\s+/u',' ',strip_tags($rtPost->excerpt?:($rtPost->content??''))));
$rtText=mb_strlen($rtText)>220?mb_substr($rtText,0,217).'…':$rtText;
$rtCategory=$rtCategories[(int)$rtPost->id][0]??null;
$rtWordCount=str_word_count(strip_tags($rtPost->content??''));$rtMinutes=max(1,(int)ceil($rtWordCount/220));
@endphp
<article class="rt-card rt-card--{{ $rtVariant }}" data-post-id="{{ $rtPost->id }}">
<a class="rt-card-image" href="{{ $rtUrl }}" aria-label="{{ $rtPost->title }}"><img src="{{ $rtImage }}" alt="" loading="{{ $rtVariant==='lead'?'eager':'lazy' }}" @if($rtVariant==='lead') fetchpriority="high" @endif></a>
<div class="rt-card-copy">
@if($rtCategory)<a class="rt-card-category" href="{{ blog_url($rtCategory->slug,'category') }}">{{ $rtCategory->name }}</a>@endif
<h2 class="rt-card-title"><a href="{{ $rtUrl }}">{{ $rtPost->title }}</a></h2>
@if($rtText)<p class="rt-card-excerpt">{{ $rtText }}</p>@endif
<div class="rt-card-meta">@if($rtDateText)<time datetime="{{ $rtDate instanceof \DateTimeInterface?$rtDate->format('Y-m-d'):($rtDate?date('Y-m-d',strtotime($rtDate)):'') }}">{{ $rtDateText }}</time>@endif<span>{{ $rtMinutes }} {{ detectLanguage()==='en'?'min read':'min de lectura' }}</span></div>
</div></article>
