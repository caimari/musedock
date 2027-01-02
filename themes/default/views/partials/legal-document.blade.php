@php
$ldEn=detectLanguage()==='en';
// Textos del marco de las páginas legales por idioma (es, en, ca, de, fr, it; 2026-12-13). Otros idiomas → es
$ldL=strtolower(substr((string)detectLanguage(),0,2));
$ldAll=[
 'es'=>['info'=>'Información legal','docs'=>'Documentos legales','toc'=>'En esta página','aviso-legal'=>'Aviso legal','privacy'=>'Privacidad','cookie-policy'=>'Cookies','terms-and-conditions'=>'Condiciones de uso'],
 'en'=>['info'=>'Legal information','docs'=>'Legal documents','toc'=>'On this page','aviso-legal'=>'Legal notice','privacy'=>'Privacy policy','cookie-policy'=>'Cookie policy','terms-and-conditions'=>'Terms and conditions'],
 'ca'=>['info'=>'Informació legal','docs'=>'Documents legals','toc'=>'En aquesta pàgina','aviso-legal'=>'Avís legal','privacy'=>'Privadesa','cookie-policy'=>'Galetes','terms-and-conditions'=>"Condicions d'ús"],
 'de'=>['info'=>'Rechtliche Hinweise','docs'=>'Rechtliche Dokumente','toc'=>'Auf dieser Seite','aviso-legal'=>'Impressum','privacy'=>'Datenschutz','cookie-policy'=>'Cookies','terms-and-conditions'=>'Nutzungsbedingungen'],
 'fr'=>['info'=>'Informations légales','docs'=>'Documents légaux','toc'=>'Sur cette page','aviso-legal'=>'Mentions légales','privacy'=>'Confidentialité','cookie-policy'=>'Cookies','terms-and-conditions'=>"Conditions d'utilisation"],
 'it'=>['info'=>'Informazioni legali','docs'=>'Documenti legali','toc'=>'In questa pagina','aviso-legal'=>'Note legali','privacy'=>'Privacy','cookie-policy'=>'Cookie','terms-and-conditions'=>"Termini d'uso"],
 'el'=>['info'=>'Νομικές πληροφορίες','docs'=>'Νομικά έγγραφα','toc'=>'Σε αυτή τη σελίδα','aviso-legal'=>'Νομική σημείωση','privacy'=>'Απόρρητο','cookie-policy'=>'Cookies','terms-and-conditions'=>'Όροι χρήσης'],
];
$ldT=$ldAll[$ldL] ?? $ldAll['es'];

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
$ldLinks=[['aviso-legal',$ldT['aviso-legal']],['privacy',$ldT['privacy']],['cookie-policy',$ldT['cookie-policy']],['terms-and-conditions',$ldT['terms-and-conditions']]];
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/legal-document.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/legal-document.css') }}">
<div class="container md-legal-page">
<header class="md-legal-header"><span class="md-legal-eyebrow">{{ site_setting('site_name','') }} <span aria-hidden="true">/</span> {{ $ldT['info'] }}</span><h1>{{ $translation->title??$page->title??'' }}</h1>
<nav class="md-legal-documents" aria-label="{{ $ldT['docs'] }}">@foreach($ldLinks as $ldLink)<a href="{{ page_url($ldLink[0]) }}" @if($ldSlug===$ldLink[0]) aria-current="page" @endif>{{ $ldLink[1] }}</a>@endforeach</nav></header>
<div class="md-legal-layout{{ count($ldSections)<2?' md-legal-no-index':'' }}">
@if(count($ldSections)>=2)<aside class="md-legal-index"><nav aria-label="{{ $ldT['toc'] }}"><h2>{{ $ldT['toc'] }}</h2><ol>@foreach($ldSections as $ldSection)<li class="{{ $ldSection['level']===3?'md-legal-subsection':'' }}"><a href="#{{ $ldSection['id'] }}">{{ $ldSection['text'] }}</a></li>@endforeach</ol></nav></aside>@endif
<article class="md-legal-document"><div class="md-legal-body">{!! $ldHtml !!}</div></article>
</div></div>
