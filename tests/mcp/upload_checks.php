<?php
// Continúa la batería aislada (run.php → editor_checks.php): subida de imágenes con origen, idempotencia, huella esperada,
// créditos propios, duplicados, optimización y figura HTML. El adaptador de medios es el de media_stub.php (no escribe nada).
use Screenart\Musedock\Services\Mcp\Direct\Provenance;

$GLOBALS['tenant']=['id'=>99];$_SESSION['tenant_id']=99;
$jpeg=function(int $w,int $h,int $q=90): string { $im=imagecreatetruecolor($w,$h);for($y=0;$y<$h;$y+=4)for($x=0;$x<$w;$x+=4)imagefilledrectangle($im,$x,$y,$x+3,$y+3,imagecolorallocate($im,($x*7+$y*3)%256,($x*5+$y*11)%256,mt_rand(0,255)));ob_start();imagejpeg($im,null,$q);return (string)ob_get_clean(); };
$tiny=function(int $n): string { $im=imagecreatetruecolor(4+$n,4);imagefill($im,0,0,imagecolorallocate($im,$n*20,50,90));ob_start();imagepng($im);return (string)ob_get_clean(); };
$row=fn(int $id)=>$content->db->query('SELECT caption,metadata FROM media WHERE id='.$id)->fetch(PDO::FETCH_ASSOC);

// --- Esquema: lo nuevo es opcional y un cliente no puede colar el identificador interno
$upload=array_values(array_filter($tools->catalog($full),fn($t)=>$t['name']==='upload_image'))[0];
$props=(array)$upload['inputSchema']['properties'];
foreach (['sha256','caption','credit_author','credit_holder','credit_license','use_embedded_credits','usage','idempotency_key','origin','url','base64','filename','alt_text'] as $k) check(isset($props[$k]),"upload_image acepta $k");
check(!array_diff($upload['inputSchema']['required'],['site_id']),'upload_image no exige parámetros nuevos');
check(!isset($props['staged']),'staged no está en el esquema público');
denied(fn()=>$tools->call('upload_image',$full,['site_id'=>1,'staged'=>str_repeat('a',32)]),'un cliente no puede enviar staged');
$draftTool=array_values(array_filter($tools->catalog($full),fn($t)=>$t['name']==='create_post'))[0];
$draftProps=(array)$draftTool['inputSchema']['properties'];
check(isset($draftProps['idempotency_key'],$draftProps['origin']),'create_post acepta idempotency_key y origin');

// --- Origen: validación
foreach ([['system'=>'MuseRelay'],['message_id'=>'x'],['system'=>'muserelay','sha256'=>'zz'],['system'=>'muserelay','extra'=>1],['system'=>'muserelay','attachment_index'=>-1],['system'=>'muserelay','message_id'=>"a\nb"]] as $bad) {
    denied(fn()=>Provenance::origin($bad),'origen inválido rechazado: '.json_encode($bad));
}
$o=Provenance::origin(['system'=>'muserelay','message_id'=>'<abc@mail>','attachment_index'=>0,'sha256'=>strtoupper(str_repeat('ab',32))]);
check($o['sha256']===str_repeat('ab',32),'sha256 de origen normalizado a minúsculas');

// --- Huella esperada
$png=$tiny(1); $b64=base64_encode($png); $sha=hash('sha256',$png);
denied(fn()=>$prepare('upload_image',['site_id'=>1,'base64'=>$b64,'sha256'=>str_repeat('0',64)]),'sha256 distinto: se rechaza');
denied(fn()=>$prepare('upload_image',['site_id'=>1,'base64'=>$b64,'sha256'=>'abc']),'sha256 mal formado: se rechaza');
$plan=$tools->call('upload_image',$full,['site_id'=>1,'base64'=>$b64,'sha256'=>strtoupper($sha),'filename'=>'x','apply'=>false])['plan']['fields'];
check($plan['sha256']===$sha && $plan['width']===5 && $plan['height']===4 && $plan['source']==='base64','plan con huella, dimensiones y fuente');
// URL: el plan (apply=false) no descarga nada ni repite la URL
$urlPlan=$tools->call('upload_image',$full,['site_id'=>1,'url'=>'https://upload.wikimedia.org/a.png?token=SECRETO123','apply'=>false]);
check(!str_contains(json_encode($urlPlan),'SECRETO123') && ($urlPlan['plan']['fields']['source_host']??'')==='upload.wikimedia.org','el plan por URL solo muestra el dominio');
denied(fn()=>$tools->call('upload_image',$full,['site_id'=>1,'url'=>'https://upload.wikimedia.org/a.png','base64'=>$b64,'apply'=>false]),'url y base64 a la vez: se rechaza');

// --- Idempotencia por clave
$args=['site_id'=>1,'base64'=>$b64,'filename'=>'foto','alt_text'=>'Foto de prueba','idempotency_key'=>'clave-subida-0001','caption'=>'Pie de foto','credit_author'=>'Irina Bondareva','credit_holder'=>'Irina Bondareva','credit_license'=>'Uso editorial',
    'origin'=>['system'=>'muserelay','message_id'=>'<m1@mail>','attachment_index'=>0,'sha256'=>$sha],'usage'=>'featured'];
$first=$prepare('upload_image',$args);
check(($first['status']??'')==='pending_approval' && strlen($first['request_id'])===48,'primera subida: solicitud pendiente');
$again=$prepare('upload_image',$args);
check(($again['duplicate_request']??false)===true && $again['request_id']===$first['request_id'],'repetir la misma petición devuelve la misma solicitud');
denied(fn()=>$prepare('upload_image',['site_id'=>2]+$args),'misma clave con otro sitio: se rechaza');
$done=$approve($first);
check($done['status']==='saved' && $done['duplicate']===false,'la subida se aprueba y se guarda');
$id=(int)$done['id']; $stored=$row($id); $meta=json_decode($stored['metadata'],true);
check($stored['caption']==='Pie de foto','el pie va en su campo propio (caption)');
check(($meta['rights']['author']??'')==='Irina Bondareva' && ($meta['rights']['license']??'')==='Uso editorial','autor y licencia en campos propios, aparte del alt');
check($meta['source_sha256']===$sha && ($meta['origin']['message_id']??'')==='<m1@mail>' && ($meta['origin']['attachment_index']??null)===0,'huella del original y origen guardados en la imagen');
check(($done['media']['credits']['holder']??'')==='Irina Bondareva' && ($done['media']['source']['sha256']??'')===$sha && isset($done['media']['optimization']),'la respuesta MCP expone créditos, origen y optimización');
check(str_contains($done['html'],'<figcaption>Pie de foto · Foto: Irina Bondareva</figcaption>') && str_contains($done['html'],'fetchpriority="high"') && !str_contains($done['html'],'loading="lazy"'),'figura con crédito visible y sin lazy en la principal (usage=featured)');
check(str_contains($done['html'],'alt="Foto de prueba"') && !str_contains(explode('<figcaption>',$done['html'])[0],'Irina'),'el alt describe la imagen; el crédito va en la figcaption, no en el alt');
$after=$prepare('upload_image',$args);
check(($after['duplicate_request']??false)===true && ($after['status']??'')==='completed' && (int)($after['result']['id']??0)===$id,'repetir tras completarse devuelve el resultado, no sube otra');

// --- Origen con message_id actúa como clave; otro adjunto del mismo mensaje es otra operación
$a=['site_id'=>1,'base64'=>base64_encode($tiny(2)),'filename'=>'dos','alt_text'=>'Dos','origin'=>['system'=>'muserelay','message_id'=>'<m2@mail>','attachment_index'=>0]];
$r1=$prepare('upload_image',$a); $r2=$prepare('upload_image',$a);
check(($r2['duplicate_request']??false)===true && $r1['request_id']===$r2['request_id'],'sin clave, el origen (mensaje+adjunto) evita duplicar');
$r3=$prepare('upload_image',['origin'=>['system'=>'muserelay','message_id'=>'<m2@mail>','attachment_index'=>1]]+$a);
check(empty($r3['duplicate_request']) && $r3['request_id']!==$r1['request_id'],'otro adjunto del mismo mensaje es otra solicitud');
$tools->call('reject_request',$full,['request_id'=>$r1['request_id']]); $tools->call('reject_request',$full,['request_id'=>$r3['request_id']]);

// --- Duplicados por contenido: el mismo archivo ya importado
$dupPlan=$tools->call('upload_image',$full,['site_id'=>1,'base64'=>$b64,'filename'=>'otra-vez','apply'=>false])['plan']['fields'];
check((int)($dupPlan['duplicate_of']??0)===$id,'el plan avisa de que ese archivo ya está importado');
$countBefore=(int)$content->db->query('SELECT COUNT(*) FROM media')->fetchColumn();
$dup=$approve($prepare('upload_image',['site_id'=>1,'base64'=>$b64,'filename'=>'otra-vez','alt_text'=>'Otra copia']));
check($dup['duplicate']===true && (int)$dup['id']===$id && (int)$content->db->query('SELECT COUNT(*) FROM media')->fetchColumn()===$countBefore,'subir el mismo archivo devuelve el existente y no crea otro');
check(($row($id)['caption']??'')==='Pie de foto' && $dup['media']['alt_text']==='Foto de prueba','la imagen existente no se modifica');

// --- Créditos incrustados: se proponen, y solo se aplican si se pide
$iptc=''; foreach ([['2#080','Marta Pérez'],['2#116','© Marta Pérez 2026']] as [$tag,$val]) { [$rec,$ds]=explode('#',$tag); $iptc.="\x1C".chr((int)$rec).chr((int)$ds).pack('n',strlen($val)).$val; }
$embed=function(string $jpegBytes) use($iptc): string { $t=tempnam(sys_get_temp_dir(),'ip'); file_put_contents($t,$jpegBytes); $out=iptcembed($iptc,$t); @unlink($t); return $out; };
$withIptc=$embed($jpeg(300,200));
$plan=$tools->call('upload_image',$full,['site_id'=>1,'base64'=>base64_encode($withIptc),'filename'=>'iptc','alt_text'=>'Con IPTC','apply'=>false])['plan']['fields'];
check(($plan['embedded_credits']['author']??'')==='Marta Pérez' && ($plan['embedded_credits']['holder']??'')==='© Marta Pérez 2026','el plan propone los créditos incrustados');
check(!isset($plan['credit_author']),'proponer no es aplicar');
$sinPedir=$approve($prepare('upload_image',['site_id'=>1,'base64'=>base64_encode($withIptc),'filename'=>'iptc','alt_text'=>'Con IPTC']));
check(empty(json_decode($row((int)$sinPedir['id'])['metadata'],true)['rights']),'sin use_embedded_credits no se aplican');
$conPedir=$approve($prepare('upload_image',['site_id'=>1,'base64'=>base64_encode($embed($jpeg(301,200))),'filename'=>'iptc2','alt_text'=>'Con IPTC','use_embedded_credits'=>true,'credit_holder'=>'Titular explícito']));
$rights=json_decode($row((int)$conPedir['id'])['metadata'],true)['rights']??[];
check(($rights['author']??'')==='Marta Pérez' && ($rights['holder']??'')==='Titular explícito','use_embedded_credits: lo incrustado rellena lo que falta y lo escrito a mano manda');

// --- Optimización dentro de la subida (foto grande en JPEG)
$photo=function(): string { mt_srand(7);$w=2400;$h=1200;$im=imagecreatetruecolor($w,$h);for($y=0;$y<$h;$y+=6)for($x=0;$x<$w;$x+=6){$c=fn($v)=>max(0,min(255,(int)$v));imagefilledrectangle($im,$x,$y,$x+5,$y+5,imagecolorallocate($im,$c(128+90*sin($x/180)+mt_rand(-8,8)),$c(128+90*sin($y/140+$x/400)+mt_rand(-8,8)),$c(128+80*cos(($x+$y)/220)+mt_rand(-8,8))));}ob_start();imagejpeg($im,null,88);return (string)ob_get_clean();};
$bigJpeg=$photo(); check(strlen($bigJpeg)<2000000,'la foto de prueba cabe en base64 (≈'.intdiv(strlen($bigJpeg),1024).' KB)');
$big=$approve($prepare('upload_image',['site_id'=>1,'base64'=>base64_encode($bigJpeg),'filename'=>'grande','alt_text'=>'Foto grande','usage'=>'content']));
$opt=$big['media']['optimization']??[];
check(($opt['format']??'')==='webp' && ($opt['width']??0)===1920 && ($opt['height']??0)===960 && ($opt['reduction_percent']??0)>0,'la foto grande se guarda como WebP de 1920 px y más ligera ('.($opt['reduction_percent']??'?').'%)');
check(str_contains($big['html'],'loading="lazy"') && !str_contains($big['html'],'fetchpriority') && str_contains($big['html'],'width="1920" height="960"'),'imagen de contenido: lazy, con ancho y alto');
unset($GLOBALS['tenant'],$_SESSION['tenant_id']);

// --- Origen y clave en borradores
$d=['site_id'=>1,'title'=>'Borrador con origen','content'=>'<p>Texto</p>','status'=>'draft','origin'=>['system'=>'muserelay','message_id'=>'<m9@mail>']];
$d1=$prepare('create_post',$d); $d2=$prepare('create_post',$d);
check(($d2['duplicate_request']??false)===true && $d1['request_id']===$d2['request_id'],'create_post con origen: repetir no crea otro borrador');
check(($d1['plan']['origin']['message_id']??'')==='<m9@mail>','el origen queda en el plan del borrador');
denied(fn()=>$prepare('create_post',['title'=>'Otro título']+$d),'misma clave con otro título: se rechaza');
$noKey=$prepare('create_post',['title'=>'Sin origen','content'=>'<p>x</p>','status'=>'draft','site_id'=>1]); $noKey2=$prepare('create_post',['title'=>'Sin origen','content'=>'<p>x</p>','status'=>'draft','site_id'=>1]);
check(empty($noKey['duplicate_request']) && $noKey['request_id']!==$noKey2['request_id'],'sin clave ni origen, todo funciona como antes');
check(is_dir(APP_ROOT.'/storage/mcp-staging') ? !glob(APP_ROOT.'/storage/mcp-staging/*') : true,'sin restos en la preparación de imágenes');
