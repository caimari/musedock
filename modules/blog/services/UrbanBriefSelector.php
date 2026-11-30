<?php
namespace Blog\Services;
final class UrbanBriefSelector
{
    public static function select(\PDO $db, int $tenant, int $exclude = 0): array
    {
        $scope=$tenant>0?'tenant_id=?':'(tenant_id IS NULL OR tenant_id=0)';
        $q=$db->prepare("SELECT id,title,slug,excerpt,published_at FROM blog_posts WHERE $scope AND id<>? AND status='published' AND deleted_at IS NULL AND (visibility='public' OR visibility IS NULL) AND published_at<=CURRENT_TIMESTAMP AND post_type='brief'");
        $q->execute($tenant>0?[$tenant,$exclude]:[$exclude]);$pool=$q->fetchAll(\PDO::FETCH_OBJ);if(!$pool)return [];
        shuffle($pool);$popular=null;
        // Recent real view events, rather than lifetime totals that favour older stories.
        try{
            $q=$db->prepare("SELECT post_id,COUNT(*) AS visits FROM blog_post_views WHERE $scope AND viewed_at>=? GROUP BY post_id");
            $params=$tenant>0?[$tenant]:[];$params[]=gmdate('Y-m-d H:i:s',time()-7*86400);$q->execute($params);$counts=[];
            foreach($q->fetchAll(\PDO::FETCH_ASSOC) as $row)$counts[(int)$row['post_id']]=(int)$row['visits'];
            $sum=0;$max=0;foreach($pool as $p){$n=$counts[(int)$p->id]??0;$sum+=$n;if($n>$max){$max=$n;$popular=$p;}}
            if($max<max(20,3*$sum/count($pool)))$popular=null;
        }catch(\Throwable $e){/* View analytics unavailable: retain random archive selection. */}
        $result=[];$seen=[];
        if($popular){$result[]=$popular;$seen[mb_strtolower(trim($popular->title))]=true;}
        foreach($pool as $p){$key=mb_strtolower(trim($p->title));if(isset($seen[$key]))continue;$seen[$key]=true;$result[]=$p;if(count($result)>=3)break;}
        return $result;
    }
}
