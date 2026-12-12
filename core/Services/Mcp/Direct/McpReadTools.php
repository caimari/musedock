<?php
namespace Screenart\Musedock\Services\Mcp\Direct;
use Screenart\Musedock\Services\IntegrationRegistry;

/** Optional read-only tools provided by active extensions, subject to normal MCP permissions. */
final class McpReadTools
{
    public static function definitions(array $auth): array
    {
        IntegrationRegistry::defineType('mcp.read_tools','Optional read-only MCP tools',['tools']);
        $out=[];
        foreach(IntegrationRegistry::providers('mcp.read_tools') as $provider)foreach(($provider['tools'])($auth) as $name=>$def){
            if(!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$name)||!is_callable($def['read']??null)||!is_string($def['scope']??null))continue;
            $out[$name]=$def;
        }
        return $out;
    }
}
