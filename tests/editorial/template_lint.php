<?php
require __DIR__.'/bootstrap.php';require $argv[1]??APP_ROOT.'/vendor/eftec/bladeone/lib/BladeOne.php';
$dir=sys_get_temp_dir().'/editorial-template-lint-'.bin2hex(random_bytes(8));mkdir($dir,0700);
$files=['themes/default/views/layouts/app.blade.php','themes/default/views/page.blade.php','themes/default/views/blog/single.blade.php','core/Views/Tenant/pages/edit.blade.php','core/Views/Tenant/pages/index.blade.php','core/Views/Tenant/mcp/direct.blade.php','core/Views/Superadmin/mcp/direct.blade.php'];
foreach([APP_ROOT.'/core/Views/Tenant/collections/*.blade.php',APP_ROOT.'/themes/default/views/collections/*.blade.php'] as $pattern)foreach(glob($pattern) as $f)$files[]=substr($f,strlen(APP_ROOT)+1);
try{$blade=new \Screenart\Musedock\BladeExtended(APP_ROOT.'/themes/default/views',$dir,eftec\bladeone\BladeOne::MODE_SLOW);$r=new ReflectionMethod(\Screenart\Musedock\View::class,'registerDirectives');$r->setAccessible(true);$r->invoke(null,$blade);
 foreach($files as $i=>$file){$source=$blade->compileString(file_get_contents(APP_ROOT.'/'.$file));$compiled=$dir.'/compiled-'.$i.'.php';file_put_contents($compiled,$source);exec('php -l '.escapeshellarg($compiled).' 2>&1',$output,$code);if($code)throw new RuntimeException($file.': '.implode("\n",$output));}
 echo 'PASS: '.count($files).' full real Blade templates compiled and PHP linted.'.PHP_EOL;
}finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
