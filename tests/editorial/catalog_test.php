<?php
require __DIR__.'/bootstrap.php';
use Screenart\Musedock\Services\Editorial\ApiRegistration;
use Screenart\Musedock\Services\Mcp\McpServer;
use Screenart\Musedock\Services\Mcp\Direct\{Editorial,Tools,Policy};
$method=new ReflectionMethod(McpServer::class,'toMcpTool');$method->setAccessible(true);$server=new McpServer();$key=new \Screenart\Musedock\Models\ApiKey(['tenant_id'=>1,'permissions'=>['pages.*','collections.*']]);$property=new ReflectionProperty(McpServer::class,'key');$property->setAccessible(true);$property->setValue($server,$key);$defs=ApiRegistration::definitions();$paths=[];
foreach($defs as $name=>$def){$path=$def['method'].' '.$def['path'];if(isset($paths[$path]))throw new RuntimeException('Duplicate endpoint '.$path);$paths[$path]=$name;$tool=$method->invoke($server,$name,$def);if($tool['annotations']['readOnlyHint']!==Editorial::readOnly($name))throw new RuntimeException('Incorrect read annotation');if(!str_starts_with($name,'list_')&&isset($tool['inputSchema']['properties']['id'])&&$tool['inputSchema']['properties']['id']['type']!=='integer')throw new RuntimeException('ID schema');}
$tool=$method->invoke($server,'reorder_collection_chapters',$defs['reorder_collection_chapters']);if($tool['inputSchema']['properties']['post_ids']['items']['type']!=='integer')throw new RuntimeException('MCP chapter IDs must be integers');
if($defs['get_page_details']['path']==='/api/v1/pages/{id}')throw new RuntimeException('Existing get_page endpoint shadowed');
foreach(Editorial::MAP as $tool=>$scope){if(Tools::readOnly($tool)!==Editorial::readOnly($tool))throw new RuntimeException('Direct read-only hint '.$tool);if($scope===Policy::READ)throw new RuntimeException('New editorial access must be explicit');}
echo 'PASS: '.count($defs).' REST/API-backed MCP definitions; unique routes, integer reorder IDs, explicit scopes and accurate read-only annotations.'.PHP_EOL;
