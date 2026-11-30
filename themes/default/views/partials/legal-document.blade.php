@php
$ldEn=detectLanguage()==='en';
$ldSections=[];$ldNumber=0;
$ldHtml=preg_replace_callback('/<h([23])\b([^>]*)>(.*?)<\/h\1>/si',function($m)use(&$ldSections,&$ldNumber){
    $ldNumber++;$attrs=$m[2];
    if(preg_match('/\bid\s*=\s*["\']([^"\']+)["\']/i',$attrs,$idMatch))$id=$idMatch[1];
    else{$id='legal-section-'.$ldNumber;$attrs.=' id="'.$id.'"';}
    $text=trim(html_entity_decode(strip_tags($m[3]),ENT_QUOTES,'UTF-8'));
    if($text!=='')$ldSections[]=['id'=>$id,'text'=>$text,'level'=>(int)$m[1]];
    return '<h'.$m[1].$attrs.'>'.$m[3].'</h'.$m[1].'>';
},$processedContent??$translation->content??'');
$ldSlug=\Screenart\Musedock\Services\DefaultLegalPagesService::resolveSlug($page->slug??$translation->slug??'');
$ldLinks=[['aviso-legal',$ldEn?'Legal notice':'Aviso legal'],['privacy',$ldEn?'Privacy policy':'Privacidad'],['cookie-policy',$ldEn?'Cookie policy':'Cookies'],['terms-and-conditions',$ldEn?'Terms and conditions':'Condiciones de uso']];
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/legal-document.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/legal-document.css') }}">
<div class="container md-legal-page">
<header class="md-legal-header"><span class="md-legal-eyebrow">{{ site_setting('site_name','') }} <span aria-hidden="true">/</span> {{ $ldEn?'Legal information':'Información legal' }}</span><h1>{{ $translation->title??$page->title??'' }}</h1>
<nav class="md-legal-documents" aria-label="{{ $ldEn?'Legal documents':'Documentos legales' }}">@foreach($ldLinks as $ldLink)<a href="{{ page_url($ldLink[0]) }}" @if($ldSlug===$ldLink[0]) aria-current="page" @endif>{{ $ldLink[1] }}</a>@endforeach</nav></header>
<div class="md-legal-layout{{ count($ldSections)<2?' md-legal-no-index':'' }}">
@if(count($ldSections)>=2)<aside class="md-legal-index"><nav aria-label="{{ $ldEn?'On this page':'En esta página' }}"><h2>{{ $ldEn?'On this page':'En esta página' }}</h2><ol>@foreach($ldSections as $ldSection)<li class="{{ $ldSection['level']===3?'md-legal-subsection':'' }}"><a href="#{{ $ldSection['id'] }}">{{ $ldSection['text'] }}</a></li>@endforeach</ol></nav></aside>@endif
<article class="md-legal-document"><div class="md-legal-body">{!! $ldHtml !!}</div></article>
</div></div>
