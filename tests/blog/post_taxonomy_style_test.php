<?php
require dirname(__DIR__).'/editorial/bootstrap.php';require APP_ROOT.'/vendor/eftec/bladeone/lib/BladeOne.php';
function themeOption($k,$d=null){return $GLOBALS['taxonomyStyle']??$d;}function blog_url($s,$type='post'){return '/'.$type.'/'.$s;}function __($s){return $s;}
$dir=sys_get_temp_dir().'/taxonomy-style-'.bin2hex(random_bytes(5));mkdir($dir,0700);
try{$blade=new Screenart\Musedock\BladeExtended(APP_ROOT.'/themes/default/views',$dir,eftec\bladeone\BladeOne::MODE_SLOW);$r=new ReflectionMethod(Screenart\Musedock\View::class,'registerDirectives');$r->setAccessible(true);$r->invoke(null,$blade);
$post=(object)['categories'=>[(object)['name'=>'New York <script>bad</script>','slug'=>'nyc','color'=>'#93432f']],'tags'=>[(object)['name'=>'Urban life','slug'=>'urban-life','color'=>null]]];
foreach(['classic','editorial','minimal','invalid'] as $style){$GLOBALS['taxonomyStyle']=$style;$html=$blade->run('blog.layouts._post-taxonomy',['post'=>$post]);$expected=$style==='invalid'?'classic':$style;if(!str_contains($html,'post-taxonomy--'.$expected)||!str_contains($html,'href="/category/nyc"')||!str_contains($html,'href="/tag/urban-life"')||str_contains($html,'<script>bad</script>'))throw new RuntimeException('Style/links/escaping failure '.$style);}
$GLOBALS['taxonomyStyle']='editorial';$html=$blade->run('blog.layouts._post-taxonomy',['post'=>(object)['categories'=>[],'tags'=>[]]]);if(str_contains($html,'class="mt-5'))throw new RuntimeException('Empty block should be hidden');
echo "PASS: classic/editorial/minimal selection, safe fallback, correct taxonomy links, escaped labels, no empty block.\n";
}finally{foreach(glob($dir.'/*') as $f)unlink($f);rmdir($dir);}
