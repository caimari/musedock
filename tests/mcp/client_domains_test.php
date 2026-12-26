<?php
// Dominios de clientes: fuera de las conexiones de la red, pero con su propia conexión de tenant.
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Mcp\Direct\{Content,Policy};
$n=0; $ok=function(bool $c,string $l) use (&$n){ if(!$c) throw new RuntimeException('FAIL: '.$l); $n++; };
$db=fixture(); $content=new Content($db);
$net=['id'=>'plugin:cross-publisher','url'=>'https://cms.example/mcp/cross-publisher','owned_sites'=>[1,2]];
$client=['sites'=>[1,2],'groups'=>[10]];
$own=['id'=>'tenant:1','url'=>'https://a.example/mcp'];
$ok($content->sites($net,$client)===[1,2],'Sin marcar, los dos sitios están en la red');
$db->exec('UPDATE tenants SET is_client_domain=1 WHERE id=1');
$ok($content->sites($net,$client)===[2],'Marcado como cliente, sale de la red aunque siga autorizado y con grupo');
$ok(array_column($content->listSites($net,$client),'id')==[2],'No aparece en list_sites');
try { $content->assertSite($net,$client,1); $denied=false; } catch (RuntimeException $e) { $denied=true; }
$ok($denied,'Forzar su site_id se rechaza');
$ok($content->sites($own,[])===[1],'Su propia conexión sigue llegando a su sitio');
$ok(array_column($content->listSites($own,[]),'id')==[1],'Y lo lista');
$content->assertSite($own,[],1);
try { $content->assertSite($own,[],2); $denied=false; } catch (RuntimeException $e) { $denied=true; }
$ok($denied,'Pero no llega a ningún otro');
$db->exec('UPDATE tenants SET is_client_domain=0 WHERE id=1');
$ok($content->sites($net,$client)===[1,2],'Al desmarcarlo vuelve');
echo "PASS: $n checks (client domains)\n";
