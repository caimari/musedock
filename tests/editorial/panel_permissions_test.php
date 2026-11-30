<?php
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Controllers\Tenant\CollectionController;
use Screenart\Musedock\Services\Editorial\EditorialService;
function userCan($permission){return in_array($permission,$GLOBALS['permissions']??[],true);}
function validate_csrf($token){return $token==='fixture-token';}
$GLOBALS['tenant']=['id'=>1];$_SESSION['tenant_id']=1;
$db=editorialFixture();$controller=new CollectionController();$count=0;
$check=function($v,$label)use(&$count){if(!$v)throw new RuntimeException($label);$count++;};
$GLOBALS['permissions']=[];$controller->handle('store');$check(http_response_code()===403,'unauthorized panel write');
$GLOBALS['permissions']=['pages.create'];$controller->handle('store');$check(http_response_code()===403,'collection requires blog access');
$GLOBALS['permissions']=['pages.create','pages.view','blog.view'];$_POST=['_csrf'=>'wrong'];$controller->handle('store');$check(http_response_code()===403,'CSRF enforced');
$GLOBALS['permissions']=['pages.view'];$s=new EditorialService($db);$p=$s->execute($s->plan('page','create',3,['title'=>'Other site page','slug'=>'other-site-page']),11,'other-site-page');
$controller->pagePreview($p['id']);$check(http_response_code()===404,'page preview cannot access other tenant');
$GLOBALS['permissions']=['pages.view','blog.view'];$_GET=['q'=>''];ob_start();$controller->handle('search');$rows=json_decode(ob_get_clean(),true);$check(count($rows)===2,'search returns only two own articles');foreach($rows as $row)$check(in_array($row['id'],[2,4],true),'search ID scope');
$check($db->query('SELECT count(*) FROM editorial_collections')->fetchColumn()==0,'denied requests create no collections');
echo "PASS: $count panel permission, CSRF, cross-site preview and article search checks.\n";
