<?php
namespace Screenart\Musedock\Services\Panel;

use PDO;
use Screenart\Musedock\Database;

/** Global definitions; tenant access lives in roles and assignments, never catalog copies. */
final class PermissionCatalog
{
    private const CENTRAL = ['tenants.manage','advanced.cron','logs.view','security-dashboard','security-manage-trusted-ips'];
    private const CATEGORIES = ['Blog'=>'blog','Páginas'=>'pages','Medios'=>'media','Apariencia'=>'appearance','Formularios'=>'forms','Galerías'=>'galleries','SEO'=>'seo','IA'=>'ai','Usuarios'=>'users','Ajustes'=>'settings','Seguridad'=>'security','Soporte'=>'support','Sistema'=>'system','Estadísticas'=>'analytics','Instagram'=>'instagram'];

    public static function administrator(int $id,int $tenant): bool
    {
        $q=Database::connect()->prepare("SELECT 1 FROM admins a WHERE a.id=? AND a.tenant_id=? AND (a.is_root_admin=1 OR EXISTS(SELECT 1 FROM user_roles ur JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=a.id AND (ur.user_type='admin' OR ur.user_type IS NULL) AND (ur.tenant_id=a.tenant_id OR ur.tenant_id IS NULL) AND (r.tenant_id=a.tenant_id OR r.tenant_id IS NULL) AND r.slug='admin'))");
        $q->execute([$id,$tenant]);return (bool)$q->fetchColumn();
    }

    /** Summaries follow actual role grants, including customized editorial roles. */
    public static function summary(array $role,array $slugs): string
    {
        if(($role['slug']??'')==='admin')return __('roles_ui.full_access');
        if(!$slugs)return __('roles_ui.summary.none');
        $has=fn($s)=>in_array($s,$slugs,true);$parts=[];
        $all=$has('blog.edit')||$has('blog.edit.all');$publish=$has('blog.publish')||$has('blog.edit');
        if($has('blog.create'))$parts[]=__('roles_ui.summary.'.($all?($publish?'team_publish':'team_review'):($publish?'own_publish':'own_review')));
        elseif($has('blog.view'))$parts[]=__('roles_ui.summary.read_articles');
        if($has('media.upload')||$has('media.manage'))$parts[]=__('roles_ui.summary.'.($has('media.manage')?'media_all':'media_own'));
        $other=[];foreach($slugs as$slug)if(!str_starts_with($slug,'blog.')&&!str_starts_with($slug,'media.')&&self::scope($slug)==='tenant')$other[]=self::categoryLabel(self::category($slug));
        if($other)$parts[]=__('roles_ui.summary.other',['areas'=>implode(', ',array_unique($other))]);
        return $parts?implode(' ',$parts):__('roles_ui.summary.custom');
    }

    public static function scope(string $slug): string
    {
        return in_array($slug,self::CENTRAL,true)||preg_match('/^(tenants|superadmin|system)\./',$slug) ? 'superadmin' : 'tenant';
    }
    public static function category(string $slug): string
    {
        return match(true) {
            str_starts_with($slug,'blog.')=>'Blog', str_starts_with($slug,'pages.')=>'Páginas',
            str_starts_with($slug,'media.')=>'Medios', str_starts_with($slug,'appearance.')||str_starts_with($slug,'elements.')||str_starts_with($slug,'react_sliders.')=>'Apariencia',
            str_starts_with($slug,'custom_forms.')=>'Formularios', str_starts_with($slug,'image_gallery.')=>'Galerías',
            str_starts_with($slug,'search_console.')||str_starts_with($slug,'seo.')=>'SEO',
            str_starts_with($slug,'mcp.')||str_starts_with($slug,'ai.')||$slug==='advanced.ai'=>'IA',
            str_starts_with($slug,'users.')||str_starts_with($slug,'roles.')=>'Usuarios',
            str_starts_with($slug,'settings.')||str_starts_with($slug,'languages.')=>'Ajustes',
            str_starts_with($slug,'security')=>'Seguridad',str_starts_with($slug,'tickets.')=>'Soporte',
            str_starts_with($slug,'analytics')=>'Estadísticas',str_starts_with($slug,'instagram.')=>'Instagram',default=>'Sistema',
        };
    }
    public static function categoryLabel(string $category): string
    {
        return __('roles_ui.categories.'.(self::CATEGORIES[$category]??'system'));
    }
    public static function label(array $permission): string
    {
        $key='roles_ui.permission_names.'.str_replace(['.','-'],['_','_dash_'],$permission['slug']);$text=__($key);
        return $text!==$key ? $text : (str_starts_with($permission['name'],'panel.') ? __($permission['name']) : $permission['name']);
    }
    public static function tenantRows(PDO $db,int $tenant): array
    {
        // DISTINCT also keeps rolling deployment compatible until the consolidation is committed.
        $q=$db->prepare("SELECT DISTINCT ON (slug) * FROM permissions WHERE (tenant_id IS NULL OR tenant_id=?) AND COALESCE(scope,'tenant')='tenant' ORDER BY slug,CASE WHEN tenant_id IS NULL THEN 0 ELSE 1 END,id");$q->execute([$tenant]);
        $rows=array_values(array_filter($q->fetchAll(PDO::FETCH_ASSOC),fn($p)=>self::scope($p['slug'])==='tenant'));
        foreach($rows as &$row){$row['category']=$row['category']?:self::category($row['slug']);$row['label']=self::label($row);}unset($row);
        usort($rows,fn($a,$b)=>strcmp(self::categoryLabel($a['category']),self::categoryLabel($b['category']))?:strcmp($a['label'],$b['label']));
        return $rows;
    }
    public static function ensure(PDO $db,string $slug,?string $name=null,?string $description=null): int
    {
        if(!preg_match('/^[a-z0-9][a-z0-9_.-]*$/D',$slug))throw new \InvalidArgumentException('Invalid permission slug');
        $q=$db->prepare('SELECT id FROM permissions WHERE slug=? AND tenant_id IS NULL ORDER BY id LIMIT 1');$q->execute([$slug]);if($id=$q->fetchColumn())return(int)$id;
        // All callers use the global catalog, including tenant creation and scanner sync.
        $q=$db->prepare('INSERT INTO permissions(slug,name,description,category,tenant_id,scope,created_at,updated_at) VALUES(?,?,?,?,NULL,?,CURRENT_TIMESTAMP,CURRENT_TIMESTAMP) ON CONFLICT DO NOTHING RETURNING id');
        $q->execute([$slug,$name?:ucwords(str_replace(['.','_','-'],' ',$slug)),$description,self::category($slug),self::scope($slug)]);
        if($id=$q->fetchColumn())return(int)$id;
        $q=$db->prepare('SELECT id FROM permissions WHERE slug=? AND tenant_id IS NULL');$q->execute([$slug]);return(int)$q->fetchColumn();
    }
}
