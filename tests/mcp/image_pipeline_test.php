<?php
// Optimización de fotos (ImageOptimizer) y créditos incrustados (ImageMeta). Prueba pura: solo GD y ficheros temporales.
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\ImageMeta;
use Screenart\Musedock\Services\ImageOptimizer;

$n=0;
function ok(bool $c,string $label): void { global $n; if (!$c) throw new RuntimeException('FAIL: '.$label); $n++; }
$tmp=sys_get_temp_dir().'/md_img_test_'.bin2hex(random_bytes(4)); mkdir($tmp,0700);
register_shutdown_function(function() use($tmp){ foreach (glob($tmp.'/*')?:[] as $f) @unlink($f); @rmdir($tmp); });
$policy=ImageOptimizer::DEFAULTS;

/** Foto sintética con ruido (que no se comprima a nada) y un cuadrado rojo en la esquina superior izquierda. */
function photo(int $w,int $h,string $file,string $type='jpeg'): void {
    $im=imagecreatetruecolor($w,$h);
    for ($y=0;$y<$h;$y+=4) for ($x=0;$x<$w;$x+=4) imagefilledrectangle($im,$x,$y,$x+3,$y+3,imagecolorallocate($im,($x*7+$y*3)%256,($x*5+$y*11)%256,mt_rand(0,255)));
    imagefilledrectangle($im,0,0,min(60,intdiv($w,5)),min(60,intdiv($h,5)),imagecolorallocate($im,255,0,0));
    match($type){'jpeg'=>imagejpeg($im,$file,92),'png'=>imagepng($im,$file,1),'gif'=>imagegif($im,$file)}; imagedestroy($im);
}
/** Inserta un APP1 EXIF con la orientación indicada justo tras el SOI. */
function withOrientation(string $jpeg,int $o): string {
    $tiff="II\x2A\x00\x08\x00\x00\x00"."\x01\x00"."\x12\x01\x03\x00\x01\x00\x00\x00".pack('v',$o)."\x00\x00"."\x00\x00\x00\x00";
    $app1="Exif\x00\x00".$tiff;
    return "\xFF\xD8\xFF\xE1".pack('n',strlen($app1)+2).$app1.substr($jpeg,2);
}
function pixelIsRed($im,int $x,int $y): bool { $c=imagecolorat($im,$x,$y); return (($c>>16)&255)>200 && (($c>>8)&255)<80 && ($c&255)<80; }

// 1) Foto grande: reduce a 1920, WebP, mucho más ligera, sin deformar.
photo(4000,3000,"$tmp/big.jpg");
$r=ImageOptimizer::optimize("$tmp/big.jpg",'image/jpeg',$policy);
ok($r!==null && $r['width']===1920 && $r['height']===1440,'4000x3000 → 1920x1440 (proporción conservada)');
ok($r['mime']==='image/webp' && getimagesize($r['path'])[2]===IMAGETYPE_WEBP,'la salida es WebP real');
ok($r['bytes']<$r['original_bytes'],'pesa menos que el original');
ok($r['original_width']===4000 && $r['orientation']===1,'informa del original');
@unlink($r['path']);

// 2) Nunca se amplía una foto pequeña.
photo(800,600,"$tmp/small.jpg");
$s=ImageOptimizer::optimize("$tmp/small.jpg",'image/jpeg',$policy);
ok($s===null || $s['width']<=800,'una foto de 800 px nunca se amplía');
if ($s) @unlink($s['path']);
$policyBig=ImageOptimizer::policy(['img_max_width'=>'4096']);
$t=ImageOptimizer::optimize("$tmp/big.jpg",'image/jpeg',$policyBig);
ok($t!==null && $t['width']===4000,'ancho máximo 4096: la de 4000 px conserva su ancho');
@unlink($t['path']);

// 3) Orientación EXIF.
photo(400,200,"$tmp/flat.jpg");
$raw=file_get_contents("$tmp/flat.jpg");
foreach ([6=>[200,400,'tr'],8=>[200,400,'bl'],3=>[400,200,'br']] as $o=>[$ew,$eh,$corner]) {
    file_put_contents("$tmp/o$o.jpg",withOrientation($raw,$o));
    ok(ImageOptimizer::orientation("$tmp/o$o.jpg")===$o,"EXIF orientación $o leída");
    $res=ImageOptimizer::optimize("$tmp/o$o.jpg",'image/jpeg',$policy);
    ok($res!==null && $res['width']===$ew && $res['height']===$eh,"orientación $o: dimensiones {$ew}x{$eh}");
    $im=imagecreatefromwebp($res['path']);
    [$px,$py]=match($corner){'tr'=>[$ew-10,10],'bl'=>[10,$eh-10],'br'=>[$ew-10,$eh-10]};
    ok(pixelIsRed($im,$px,$py),"orientación $o: el marcador queda en la esquina correcta ($corner)");
    imagedestroy($im); @unlink($res['path']);
}

// 4) Transparencia conservada.
$im=imagecreatetruecolor(300,300); imagealphablending($im,false); imagesavealpha($im,true);
imagefill($im,0,0,imagecolorallocatealpha($im,0,0,0,127)); imagefilledellipse($im,150,150,200,200,imagecolorallocatealpha($im,200,30,30,0));
for ($i=0;$i<3000;$i++) imagesetpixel($im,mt_rand(0,299),mt_rand(0,299),imagecolorallocatealpha($im,mt_rand(0,255),mt_rand(0,255),mt_rand(0,255),mt_rand(0,100)));
imagepng($im,"$tmp/alpha.png",0); imagedestroy($im);
$a=ImageOptimizer::optimize("$tmp/alpha.png",'image/png',$policy);
ok($a!==null && $a['has_alpha']===true,'PNG con transparencia: se detecta');
$w=imagecreatefromwebp($a['path']); ok(((imagecolorat($w,2,2)>>24)&0x7F)>100,'la esquina sigue siendo transparente en el WebP'); imagedestroy($w); @unlink($a['path']);

// 5) Lo que no se toca.
photo(500,500,"$tmp/anim.gif",'gif');
ok(ImageOptimizer::optimize("$tmp/anim.gif",'image/gif',$policy)===null,'GIF no se toca');
ok(ImageOptimizer::optimize("$tmp/big.jpg",'image/svg+xml',$policy)===null,'SVG no se toca');
ok(ImageOptimizer::optimize("$tmp/big.jpg",'image/jpeg',['enabled'=>false]+$policy)===null,'optimización desactivada por sitio');

// 6) Política por sitio.
$p=ImageOptimizer::policy(['img_max_width'=>'1600','img_webp_quality'=>'85','img_variant_widths'=>'640, 320 999 960','img_opt_enabled'=>'1']);
ok($p['max_width']===1600 && $p['quality']===85 && $p['variants']===[320,640,960] && $p['enabled']===true,'política: valores válidos, anchos ordenados y filtrados');
$d=ImageOptimizer::policy(['img_max_width'=>'abc','img_webp_quality'=>'5','img_opt_enabled'=>'off']);
ok($d['max_width']===1920 && $d['quality']===60 && $d['enabled']===false,'política: valores raros caen al valor por defecto o al límite');
ok(ImageOptimizer::policy([])===ImageOptimizer::DEFAULTS,'sin ajustes: valores por defecto');

// 7) Créditos incrustados: IPTC.
$iptc='';
foreach ([['2#080','Irina Bondareva'],['2#116','© Irina Bondareva'],['2#115','Archivo del artista'],['2#120','Retrato en blanco y negro']] as [$tag,$val]) {
    [$rec,$ds]=explode('#',$tag); $iptc.="\x1C".chr((int)$rec).chr((int)$ds).pack('n',strlen($val)).$val;
}
file_put_contents("$tmp/iptc.jpg",iptcembed($iptc,"$tmp/flat.jpg"));
$c=ImageMeta::embeddedCredits("$tmp/iptc.jpg");
ok($c['author']==='Irina Bondareva' && $c['holder']==='© Irina Bondareva' && $c['source']==='Archivo del artista' && $c['caption']==='Retrato en blanco y negro','IPTC: autor, titular, fuente y pie');
// XMP
$xmp='<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:photoshop="http://ns.adobe.com/photoshop/1.0/" xmlns:xmpRights="http://ns.adobe.com/xap/1.0/rights/"><rdf:Description photoshop:Credit="Agencia X"><dc:creator><rdf:Seq><rdf:li>Marta Pérez</rdf:li></rdf:Seq></dc:creator><dc:rights><rdf:Alt><rdf:li xml:lang="x-default">© Marta Pérez 2026</rdf:li></rdf:Alt></dc:rights><xmpRights:UsageTerms><rdf:Alt><rdf:li xml:lang="x-default">Solo uso editorial</rdf:li></rdf:Alt></xmpRights:UsageTerms></rdf:Description></rdf:RDF></x:xmpmeta>';
$seg="http://ns.adobe.com/xap/1.0/\x00".$xmp;
file_put_contents("$tmp/xmp.jpg","\xFF\xD8\xFF\xE1".pack('n',strlen($seg)+2).$seg.substr($raw,2));
$x=ImageMeta::embeddedCredits("$tmp/xmp.jpg");
ok($x['author']==='Marta Pérez' && $x['holder']==='© Marta Pérez 2026' && $x['license']==='Solo uso editorial' && $x['credit_line']==='Agencia X','XMP: autor, titular, licencia y línea de crédito');
// XMP hostil y sin metadatos.
$evil='<x:xmpmeta xmlns:x="adobe:ns:meta/"><!DOCTYPE a [<!ENTITY b "bomba">]><a/></x:xmpmeta>';
$seg2="http://ns.adobe.com/xap/1.0/\x00".$evil;
file_put_contents("$tmp/evil.jpg","\xFF\xD8\xFF\xE1".pack('n',strlen($seg2)+2).$seg2.substr($raw,2));
ok(ImageMeta::embeddedCredits("$tmp/evil.jpg")['author']===null,'XMP con DOCTYPE/ENTITY se ignora');
ok(ImageMeta::embeddedCredits("$tmp/flat.jpg")['author']===null,'sin metadatos: nada que proponer');
ok(ImageMeta::clean("<b>Hola</b>\x00\x07 mundo")==='Hola mundo','clean: sin etiquetas ni controles');
echo "PASS: $n comprobaciones de optimización de fotos y créditos incrustados.\n";
