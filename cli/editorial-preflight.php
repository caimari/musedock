#!/usr/bin/env php
<?php
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
define('APP_ROOT',dirname(__DIR__));define('CLI_MODE',true);require APP_ROOT.'/core/bootstrap.php';
$conflicts=\Screenart\Musedock\Services\Editorial\DeploymentCheck::conflicts(\Screenart\Musedock\Database::connect());
echo json_encode(['read_only'=>true,'namespace'=>'/collections/{slug}','conflicts'=>$conflicts],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;exit($conflicts?1:0);
