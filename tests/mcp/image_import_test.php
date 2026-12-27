<?php
// Importación de imágenes por URL (ImageImport) + optimización de una foto real de ≈9 MB.
// Necesita salida a internet (Wikimedia Commons y Unsplash); si no hay red, sale con SKIP. Usa storage/mcp-staging y lo deja vacío.
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\ImageOptimizer;
use Screenart\Musedock\Services\Mcp\Direct\ImageImport;

// Ajustes del CMS simulados (ImageImport los lee con setting()).
$GLOBALS['__mb']='40'; $GLOBALS['__mp']='40';
function setting($key,$default=null){ return match($key){'mcp_image_max_mb'=>$GLOBALS['__mb'],'mcp_image_max_megapixels'=>$GLOBALS['__mp'],default=>$default}; }

$n=0;
function ok(bool $c,string $label): void { global $n; if (!$c) throw new RuntimeException('FAIL: '.$label); $n++; }
function fails(callable $fn,string $must=''): string { try { $fn(); } catch (RuntimeException $e) { if ($must!=='' && stripos($e->getMessage(),$must)===false) throw new RuntimeException('FAIL: mensaje inesperado: '.$e->getMessage()); return $e->getMessage(); } throw new RuntimeException('FAIL: debía rechazarse'); }
$dir=APP_ROOT.'/storage/mcp-staging';
$left=fn()=>glob($dir.'/*')?:[];

$small='https://upload.wikimedia.org/wikipedia/commons/4/47/PNG_transparency_demonstration_1.png';
// Foto real de ≈9 MB y 24 megapíxeles; la URL lleva parámetros (como una URL temporal firmada).
$big='https://images.unsplash.com/photo-1506744038136-46273834b3fb?w=6000&q=100&fm=jpg';
if (@file_get_contents($small,false,stream_context_create(['http'=>['method'=>'HEAD','timeout'=>8]]))===false && !@gethostbyname('upload.wikimedia.org')) { echo "SKIP: sin salida a internet.\n"; exit(0); }

// 1) Forma de la URL
foreach (['http://upload.wikimedia.org/a.jpg','https://user:pw@upload.wikimedia.org/a.jpg','https://127.0.0.1/a.jpg','https://10.1.2.3/a.jpg','https://[::1]/a.jpg','ftp://x.org/a.jpg','https://x.org/a b.jpg'] as $bad) {
    $m=fails(fn()=>ImageImport::checkUrl($bad));
    ok(!str_contains($m,$bad),'checkUrl rechaza «'.$bad.'» sin repetirla');
}
// 2) SSRF: host privado, y el secreto de la URL no aparece en el error
$m=fails(fn()=>ImageImport::stage('https://127.0.0.1/foto.jpg?token=SECRETO123',1,null));
ok(!str_contains($m,'SECRETO123') && !str_contains($m,'127.0.0.1'),'el error no repite la URL secreta');
ok($left()===[],'sin restos en la preparación tras un rechazo');
// 3) Descarga correcta
$meta=ImageImport::stage($small,7,null);
ok($meta['mime']==='image/png' && $meta['bytes']===224566 && $meta['site']===7 && $meta['host']==='upload.wikimedia.org','PNG de 224 KB descargado y reconocido por su contenido');
$path=ImageImport::path($meta['id']);
ok($path!==null && hash_file('sha256',$path)===$meta['sha256'],'la huella coincide con el archivo');
ok((fileperms($path)&0777)===0600,'el fichero preparado es privado (0600)');
ok(!str_contains((string)file_get_contents($dir.'/'.$meta['id'].'.json'),'wikimedia.org/wikipedia'),'la ficha no guarda la URL');
$sha=$meta['sha256'];
$prev=ImageImport::preview($meta['id'],$sha);
ok($prev!==null && str_starts_with($prev,'data:image/'),'miniatura de la copia preparada');
ok(ImageImport::preview($meta['id'],str_repeat('0',64))===null,'sin miniatura si la huella no coincide');
ImageImport::discard($meta['id']);
ok($left()===[] && ImageImport::meta($meta['id'])===null,'discard borra todo');
// 4) SHA-256 esperado
fails(fn()=>ImageImport::stage($small,7,str_repeat('a',64)),'SHA-256');
ok($left()===[],'huella distinta: se rechaza y no queda nada');
$meta=ImageImport::stage($small,7,strtoupper($sha)); ImageImport::discard($meta['id']);
ok(true,'huella correcta (en mayúsculas): se acepta');
fails(fn()=>ImageImport::stage($small,7,'xyz'),'64');
// 5) Redirección a otro dominio
fails(fn()=>ImageImport::stage('https://commons.wikimedia.org/wiki/Special:FilePath/PNG_transparency_demonstration_1.png',7,null),'otro dominio');
ok($left()===[],'redirección a otro dominio: rechazada sin restos');
// 6) Errores HTTP sin repetir la URL
$m=fails(fn()=>ImageImport::stage('https://upload.wikimedia.org/wikipedia/commons/0/00/NoExiste_'.bin2hex(random_bytes(4)).'.jpg?token=SECRETO123',7,null),'HTTP');
ok(!str_contains($m,'SECRETO123'),'error HTTP sin la URL');
// 7) Tope de tamaño configurable
$GLOBALS['__mb']='5';
ok(ImageImport::maxBytes()===5*1048576,'tope configurado a 5 MB');
fails(fn()=>ImageImport::stage($big,7,null),'tamaño permitido');
ok($left()===[],'foto de ≈9 MB con tope de 5 MB: cortada y sin restos');
$GLOBALS['__mb']='40';
// 7b) Tope de resolución configurable: esta foto real tiene 24 megapíxeles
$GLOBALS['__mp']='4';
fails(fn()=>ImageImport::stage($big,7,null),'resolución');
ok($left()===[],'foto de 24 megapíxeles con el tope en 4: rechazada y sin restos');
$GLOBALS['__mp']='40';
// 8) Foto real de ≈9 MB: se importa y se optimiza
$t=microtime(true);
$meta=ImageImport::stage($big,7,null);
$dl=round(microtime(true)-$t,1);
ok($meta['bytes']>7000000 && $meta['bytes']<12000000 && $meta['mime']==='image/jpeg' && $meta['width']===6000,'foto de ≈9 MB descargada (URL con parámetros) con el tope de 40 MB');
$file=ImageImport::path($meta['id']);
$t=microtime(true);
$opt=ImageOptimizer::optimize($file,$meta['mime'],ImageOptimizer::DEFAULTS);
$secs=round(microtime(true)-$t,1);
ok($opt!==null && $opt['width']===1920 && $opt['mime']==='image/webp','optimizada a WebP de 1920 px');
$kb=intdiv($opt['bytes'],1024); $pct=(int)round(100*(1-$opt['bytes']/$opt['original_bytes']));
ok($pct>80,'ahorra más del 80% del peso');
$variants=[];
foreach (ImageOptimizer::DEFAULTS['variants'] as $w) { $v=ImageOptimizer::variant($opt['path'],$dir.'/v'.$w.'.webp',$w,82); ok($v!==null && $v['width']===$w,"variante $w px"); $variants[]="{$w}px=".intdiv($v['bytes'],1024).' KB'; @unlink($dir.'/v'.$w.'.webp'); }
ok(ImageOptimizer::variant($opt['path'],$dir.'/x.webp',5000,82)===null,'no genera una variante más ancha que la imagen');
printf("  foto real: %dx%d, %.1f MB → %dx%d WebP %d KB (-%d%%); descarga %ss, optimización %ss, memoria pico %.0f MB; variantes: %s\n",
    $opt['original_width'],$opt['original_height'],$opt['original_bytes']/1048576,$opt['width'],$opt['height'],$kb,$pct,$dl,$secs,memory_get_peak_usage(true)/1048576,implode(', ',$variants));
@unlink($opt['path']); ImageImport::discard($meta['id']);
// 9) Limpieza por antigüedad
$old=$dir.'/'.str_repeat('b',32).'.bin'; file_put_contents($old,'x'); touch($old,time()-86400);
ImageImport::purge(); $kept=is_file($old);
touch($old,time()-27*3600); ImageImport::purge(); $gone=!is_file($old); @unlink($old);
ok($kept,'una imagen que espera aprobación se conserva las 24 horas');
ok($gone && $left()===[],'purge borra lo que ya no puede aprobarse');
echo "PASS: $n comprobaciones de importación por URL y optimización de una foto real.\n";
