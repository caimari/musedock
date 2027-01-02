{{-- Editorial forum: a text-led lead, genuine archive cards and a compact editorial statement. --}}
@php
$fHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$fItems=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$fItems=array_map(fn($p)=>is_object($p)?$p:(object)$p,$fItems);
$fLead=$fHome?array_shift($fItems):null;
$fEn=detectLanguage()==='en';
$fL=strtolower(substr((string)detectLanguage(),0,2));
// Textos propios de la portada en francés, alemán e italiano; el resto de idiomas sigue con inglés o español
$fTr=[
 'fr'=>['mag'=>'Magazine éditorial','angle'=>'Un regard indépendant','topics'=>'Culture · société · espace public','focus'=>'À la une','lead'=>"Lire l’article",'side'=>'Art / Idées / Ville','featured'=>'À lire','room'=>'Salle de lecture','ideas'=>'Des idées en contexte','read'=>"Lire l’article",'persp'=>'Notre regard','think'=>'Un espace pour penser ensemble.','about'=>'La culture a sa place dans le débat public. Nous nous intéressons à la création, aux lieux que nous habitons et aux idées qui les relient.','t1'=>'Culture et création','t2'=>'Société et débat','t3'=>'Ville et vie quotidienne'],
 'it'=>['mag'=>'Rivista editoriale','angle'=>'Uno sguardo indipendente','topics'=>'Cultura · società · spazio pubblico','focus'=>'In primo piano','lead'=>"Leggi l’articolo",'side'=>'Arte / Idee / Città','featured'=>'Da leggere','room'=>'Sala di lettura','ideas'=>'Idee nel loro contesto','read'=>"Leggi l’articolo",'persp'=>'Il nostro sguardo','think'=>'Uno spazio per pensare insieme.','about'=>'La cultura fa parte del dibattito pubblico. Ci interessano la creazione, i luoghi che abitiamo e le idee che li uniscono.','t1'=>'Cultura e creazione','t2'=>'Società e dibattito','t3'=>'Città e vita quotidiana'],
 'de'=>['mag'=>'Redaktionelles Magazin','angle'=>'Ein unabhängiger Blick','topics'=>'Kultur · Gesellschaft · öffentlicher Raum','focus'=>'Im Fokus','lead'=>'Artikel lesen','side'=>'Kunst / Ideen / Stadt','featured'=>'Leseempfehlung','room'=>'Lesesaal','ideas'=>'Ideen im Zusammenhang','read'=>'Artikel lesen','persp'=>'Unser Blick','think'=>'Ein Raum zum gemeinsamen Nachdenken.','about'=>'Kultur gehört in die öffentliche Debatte. Uns interessieren das kreative Schaffen, die Orte, an denen wir leben, und die Ideen, die sie verbinden.','t1'=>'Kultur und Kreativität','t2'=>'Gesellschaft und Debatte','t3'=>'Stadt und Alltag'],
 'el'=>['mag'=>'Πολιτιστικό περιοδικό','angle'=>'Μια ανεξάρτητη ματιά','topics'=>'Πολιτισμός · κοινωνία · δημόσιος χώρος','focus'=>'Στο προσκήνιο','lead'=>'Διαβάστε το άρθρο','side'=>'Τέχνη / Ιδέες / Πόλη','featured'=>'Προτεινόμενη ανάγνωση','room'=>'Αναγνωστήριο','ideas'=>'Ιδέες στο πλαίσιό τους','read'=>'Διαβάστε το άρθρο','persp'=>'Η ματιά μας','think'=>'Ένας χώρος για να σκεφτόμαστε μαζί.','about'=>'Ο πολιτισμός έχει θέση στον δημόσιο διάλογο. Μας ενδιαφέρουν η δημιουργία, οι τόποι όπου ζούμε και οι ιδέες που τους συνδέουν.','t1'=>'Πολιτισμός και δημιουργία','t2'=>'Κοινωνία και διάλογος','t3'=>'Πόλη και καθημερινότητα'],
][$fL]??null;
$fX=fn(string $k,string $base)=>$fTr[$k]??$base;
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-forum.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-forum.css') }}">
<section class="forum-magazine" aria-label="{{ $fX('mag',$fEn?'Editorial magazine':'Revista editorial') }}">
@if($fLead)
<div class="forum-intro"><span>{{ (int)tenant_id() === 39 ? (site_setting('blog_editorial_tagline_'.$fL,'')?:site_setting($fEn||$fTr?'blog_editorial_tagline_en':'blog_editorial_tagline_es','')) : $fX('angle',$fEn?'An independent perspective':'Una mirada independiente') }}</span><span>{{ $fX('topics',$fEn?'Culture · society · public space':'Cultura · sociedad · espacio público') }}</span></div>
<article class="forum-lead" data-post-id="{{ $fLead->id }}">
<div class="forum-lead-copy"><span class="forum-eyebrow">{{ $fX('focus',$fEn?'In focus':'En primer plano') }}</span>
<h1><a href="{{ ($fLead->public_url ?? blog_url($fLead->slug)) }}">{{ html_entity_decode($fLead->title,ENT_QUOTES,'UTF-8') }}</a></h1>
<p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($fLead->excerpt?:($fLead->content??'')),ENT_QUOTES,'UTF-8'))),0,215,'…') }}</p>
<a class="forum-read" href="{{ ($fLead->public_url ?? blog_url($fLead->slug)) }}">{{ $fX('lead',$fEn?((int)tenant_id() === 39?'Read the article':'Read the guide'):'Leer el artículo') }} <span aria-hidden="true">↗</span></a>
</div>
@if(!empty($fLead->featured_image)&&empty($fLead->hide_featured_image))
@php
$fTs=!empty($fLead->published_at)?strtotime((string)$fLead->published_at):false;
$fMes=['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$fDate=$fTs?($fEn?date('F j, Y',$fTs):date('j',$fTs).' de '.$fMes[(int)date('n',$fTs)-1].' de '.date('Y',$fTs)):'';
if($fTs&&$fL==='fr'){$fD=(int)date('j',$fTs);$fDate=($fD===1?'1er':$fD).' '.['janvier','février','mars','avril','mai','juin','juillet','août','septembre','octobre','novembre','décembre'][(int)date('n',$fTs)-1].' '.date('Y',$fTs);}
elseif($fTs&&$fL==='it'){$fD=(int)date('j',$fTs);$fDate=($fD===1?'1º':$fD).' '.['gennaio','febbraio','marzo','aprile','maggio','giugno','luglio','agosto','settembre','ottobre','novembre','dicembre'][(int)date('n',$fTs)-1].' '.date('Y',$fTs);}
elseif($fTs&&$fL==='el'){$fDate=date('j',$fTs).' '.['Ιανουαρίου','Φεβρουαρίου','Μαρτίου','Απριλίου','Μαΐου','Ιουνίου','Ιουλίου','Αυγούστου','Σεπτεμβρίου','Οκτωβρίου','Νοεμβρίου','Δεκεμβρίου'][(int)date('n',$fTs)-1].' '.date('Y',$fTs);}
elseif($fTs&&$fL==='de'){$fDate=date('j',$fTs).'. '.['Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'][(int)date('n',$fTs)-1].' '.date('Y',$fTs);}
@endphp
<a class="forum-lead-art forum-lead-mat" href="{{ ($fLead->public_url ?? blog_url($fLead->slug)) }}" tabindex="-1" aria-hidden="true"><span class="forum-mat-side">{{ $fX('side',$fEn?'Art / Ideas / City':'Arte / Ideas / Ciudad') }}</span><span class="forum-mat-frame"><img src="{{ media_thumb_url($fLead->featured_image,'large') }}" alt=""></span><span class="forum-mat-caption"><em>{{ $fX('featured',$fEn?'Featured reading':'Lectura destacada') }}</em>@if($fDate)<span>{{ $fDate }}</span>@endif</span></a>
@else
<div class="forum-lead-art forum-artwork" aria-hidden="true"><span class="forum-art-orbit"></span><span class="forum-art-block"></span><span class="forum-art-disc"></span><span class="forum-art-caption">{{ strtr(mb_strtoupper($fX('side',$fEn?'Art / Ideas / City':'Arte / Ideas / Ciudad'),'UTF-8'),['Ά'=>'Α','Έ'=>'Ε','Ή'=>'Η','Ί'=>'Ι','Ό'=>'Ο','Ύ'=>'Υ','Ώ'=>'Ω']) }}</span></div>
@endif
</article>
@endif
@if(count($fItems))
<div class="forum-section-heading"><h2>{{ $fX('room',$fEn?'Reading room':'Cuaderno de lecturas') }}</h2><span>{{ $fX('ideas',$fEn?'Ideas with context':'Ideas con contexto') }}</span></div>
<div class="forum-grid">
@foreach($fItems as $fPost)
<article class="forum-card" data-post-id="{{ $fPost->id }}">
@if(!empty($fPost->featured_image)&&empty($fPost->hide_featured_image))<a class="forum-card-image" href="{{ ($fPost->public_url ?? blog_url($fPost->slug)) }}" tabindex="-1" aria-hidden="true"><img src="{{ media_thumb_url($fPost->featured_image,'medium') }}" alt="" loading="lazy"></a>@endif
<h2><a href="{{ ($fPost->public_url ?? blog_url($fPost->slug)) }}">{{ html_entity_decode($fPost->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',strip_tags($fPost->excerpt?:($fPost->content??'')))),0,155,'…') }}</p><a class="forum-read" href="{{ ($fPost->public_url ?? blog_url($fPost->slug)) }}">{{ $fX('read',$fEn?'Read article':'Seguir leyendo') }} <span aria-hidden="true">↗</span></a>
</article>
@endforeach
</div>
@endif
@include('blog.layouts._blog-pagination')
@if($fHome)
<section class="forum-perspective" id="enfoque"><div><span class="forum-eyebrow">{{ $fX('persp',$fEn?'Our perspective':'Nuestro enfoque') }}</span><h2>{{ $fX('think',$fEn?'A space for thinking together.':'Un espacio para pensar en común.') }}</h2></div><div><p>{{ site_setting($fTr?'footer_short_description_'.$fL:($fEn?'footer_short_description_en':'footer_short_description_es'), $fTr['about']??($fEn?'Culture belongs in the public conversation. We look at creation, the places we inhabit and the ideas that connect them.':'La cultura forma parte de la conversación pública. Nos interesan la creación, los lugares que habitamos y las ideas que los conectan.')) }}</p><div class="forum-topics"><span>{{ $fX('t1',$fEn?'Culture & creation':'Cultura y creación') }}</span><span>{{ $fX('t2',$fEn?'Society & debate':'Sociedad y debate') }}</span><span>{{ $fX('t3',$fEn?'Cities & everyday life':'Ciudad y vida cotidiana') }}</span></div></div></section>
@endif
</section>
