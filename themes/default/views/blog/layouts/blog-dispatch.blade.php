@php
$dHome=!empty($is_home)&&(int)($pagination['current_page']??1)===1;
$dPosts=array_values(is_array($posts)?$posts:(method_exists($posts,'toArray')?$posts->toArray():(array)$posts));
$dPosts=array_map(fn($p)=>is_object($p)?$p:(object)$p,$dPosts);
if($dHome){
$dDb=\Screenart\Musedock\Database::connect();
$dQuery=$dDb->prepare("SELECT id,title,slug,excerpt,content,published_at,created_at FROM blog_posts WHERE tenant_id=? AND deleted_at IS NULL AND status='published' AND (visibility='public' OR visibility IS NULL) AND published_at<=CURRENT_TIMESTAMP ORDER BY published_at DESC,id DESC LIMIT 10");
$dQuery->execute([(int)tenant_id()]);$dPosts=$dQuery->fetchAll(\PDO::FETCH_OBJ);
}
$dLead=$dHome?array_shift($dPosts):null;
@endphp
<link rel="stylesheet" href="{{ asset('themes/default/css/blog-dispatch.css') }}?v={{ filemtime(APP_ROOT.'/public/assets/themes/default/css/blog-dispatch.css') }}">
<section class="dispatch-paper">
@if($dHome)<header class="dispatch-intro"><span class="dispatch-label">México / Sociedad / Cultura</span><p>Historias, voces y noticias para leer México.</p><span class="dispatch-edition">Archivo de publicaciones</span></header>@endif
@if($dLead)
<article class="dispatch-lead"><div class="dispatch-lead-copy"><span class="dispatch-label">Del archivo <span aria-hidden="true">↗</span></span><h1><a href="{{ blog_url($dLead->slug) }}">{{ html_entity_decode($dLead->title,ENT_QUOTES,'UTF-8') }}</a></h1><time datetime="{{ date('Y-m-d',strtotime($dLead->published_at??$dLead->created_at)) }}">{{ date('d / m / Y',strtotime($dLead->published_at??$dLead->created_at)) }}</time><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($dLead->excerpt?:($dLead->content??'')),ENT_QUOTES,'UTF-8'))),0,240,'…') }}</p><a class="dispatch-read" href="{{ blog_url($dLead->slug) }}">Leer publicación <span aria-hidden="true">→</span></a></div><aside class="dispatch-editorial"><span class="dispatch-label">La mirada</span><h2>Un país.<br>Muchas voces.</h2><p>Sociedad, vida cotidiana y cultura. Un archivo para explorar sus historias, con la fecha de cada publicación a la vista.</p><a href="#archivo">Explorar el archivo ↓</a></aside></article>
@endif
@if(count($dPosts))
<section class="dispatch-archive" id="archivo"><div class="dispatch-section-head"><h2>Lecturas del archivo</h2><span>Noticias y breves · Por fecha de publicación</span></div><div class="dispatch-grid">@foreach($dPosts as $dPost)<article><time datetime="{{ date('Y-m-d',strtotime($dPost->published_at??$dPost->created_at)) }}">{{ date('d / m / Y',strtotime($dPost->published_at??$dPost->created_at)) }}</time><h2><a href="{{ blog_url($dPost->slug) }}">{{ html_entity_decode($dPost->title,ENT_QUOTES,'UTF-8') }}</a></h2><p>{{ mb_strimwidth(trim(preg_replace('/\s+/u',' ',html_entity_decode(strip_tags($dPost->excerpt?:($dPost->content??'')),ENT_QUOTES,'UTF-8'))),0,155,'…') }}</p><a class="dispatch-read" href="{{ blog_url($dPost->slug) }}">Leer publicación →</a></article>@endforeach</div></section>
@endif
@if($dHome)<p class="dispatch-browse"><a href="{{ blog_url('brief','category') }}">Ver todas las publicaciones del archivo →</a></p>@else @include('blog.layouts._blog-pagination') @endif
</section>
