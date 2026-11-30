<?php
namespace Screenart\Musedock\Services\Editorial;
use PDO;
final class DeploymentCheck
{
    /** Read-only inventory: conflicts must be resolved before exposing the new namespace. */
    public static function conflicts(PDO $db): array
    {
        $s=new EditorialService($db);$key=$db->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql'?'`key`':'"key"';$conflicts=[];
        foreach($s->rows("SELECT tenant_id,module,reference_id,slug,prefix FROM slugs WHERE prefix='collections' OR (slug='collections' AND (prefix IS NULL OR prefix=''))") as $row)$conflicts[]=['type'=>'slug','site_id'=>(int)($row['tenant_id']??0),'detail'=>$row];
        foreach($s->rows("SELECT tenant_id,$key AS setting,value FROM tenant_settings WHERE $key IN ('page_url_prefix','blog_url_prefix','admin_path') AND value='collections'") as $row)$conflicts[]=['type'=>'setting','site_id'=>(int)$row['tenant_id'],'detail'=>$row];
        foreach($s->rows("SELECT $key AS setting,value FROM settings WHERE $key IN ('page_url_prefix','blog_url_prefix','admin_path') AND value='collections'") as $row)$conflicts[]=['type'=>'setting','site_id'=>0,'detail'=>$row];
        foreach($s->rows('SELECT * FROM tenants') as $row)if(trim($row['admin_path']??'','/')==='collections')$conflicts[]=['type'=>'admin_path','site_id'=>(int)$row['id']];
        return $conflicts;
    }
}
