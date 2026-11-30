<?php
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Editorial\EditorialService;
$dir=sys_get_temp_dir().'/editorial-race-'.bin2hex(random_bytes(8));mkdir($dir,0700);
try{
    $db=editorialFixture();$db->exec("VACUUM INTO '".$dir."/fixture.sqlite'");$db=null;
    $open=function()use($dir){$p=new PDO('sqlite:'.$dir.'/fixture.sqlite');$p->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$p->exec('PRAGMA busy_timeout=5000');return new EditorialService($p);};
    $s=$open();$p=$s->execute($s->plan('collection','create',1,['title'=>'Concurrent','slug'=>'concurrent']),11,'create-race');
    $plan=$s->plan('collection','update',1,['id'=>$p['id'],'expected_revision'=>$p['revision'],'summary'=>'One winner']);unset($s);
    $start=microtime(true)+.2;$children=[];
    for($i=0;$i<2;$i++){$pid=pcntl_fork();if($pid===0){while(microtime(true)<$start)usleep(1000);try{$open()->execute($plan,11,'competing-writer-'.$i);$result='success';}catch(Throwable $e){$result='conflict';}file_put_contents($dir.'/result-'.$i,$result);exit(0);}if($pid<0)throw new RuntimeException('fork');$children[]=$pid;}
    foreach($children as $pid)pcntl_waitpid($pid,$status);$result=[file_get_contents($dir.'/result-0'),file_get_contents($dir.'/result-1')];sort($result);
    if($result!==['conflict','success'])throw new RuntimeException('Exactly one concurrent update must win.');
    echo "PASS: two independent writers; one succeeds, one conflicts.\n";
}finally{foreach(glob($dir.'/*') as $file)unlink($file);rmdir($dir);}
