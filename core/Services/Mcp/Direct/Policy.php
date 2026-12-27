<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;

final class Policy
{
    public const PAGES_ARCHIVE='musedock-cms:pages:archive';
    public const COLLECTIONS_ARCHIVE='musedock-cms:collections:archive';
    public const PAGES_READ='musedock-cms:pages:read';
    public const PAGES_EDIT='musedock-cms:pages:edit';
    public const PAGES_PUBLISH='musedock-cms:pages:publish';
    public const COLLECTIONS_READ='musedock-cms:collections:read';
    public const COLLECTIONS_EDIT='musedock-cms:collections:edit';
    public const COLLECTIONS_PUBLISH='musedock-cms:collections:publish';
    public const READ = 'musedock-cms:read';
    public const CREATE = 'musedock-cms:drafts:create';
    public const UPDATE = 'musedock-cms:drafts:update';
    public const EDITOR = 'musedock-cms:posts:edit';
    public const POSTS = 'musedock-cms:posts:manage';
    public const TAXONOMY = 'musedock-cms:taxonomy:manage';
    public const COMMENTS = 'musedock-cms:comments:manage';
    public const TRANSLATIONS = 'musedock-cms:translations:manage';
    public const MEDIA = 'musedock-cms:media:manage';
    public const APPROVE = 'musedock-cms:requests:approve';
    public const COPY = 'musedock-cross-publisher:drafts:copy';
    public const IMPORT = 'musedock-news-aggregator:drafts:import';
    public const SOCIAL = 'musedock-social:posts:propose';
    public const SOCIAL_PUBLISH = 'musedock-social:posts:publish';
    /** Opcional: invitar cuentas al panel de los sitios (PanelUsers). Nunca lleva contraseñas. */
    public const USERS = 'musedock-cms:users:invite';
    /** Opcional: enlaces de vista previa de borradores (ReviewLinks), para enseñar un artículo al autor sin publicarlo. */
    public const REVIEW = 'musedock-cms:posts:review-link';
    public static function scopes(string $resource): array
    {
        $scopes = [self::PAGES_ARCHIVE,self::COLLECTIONS_ARCHIVE,self::PAGES_READ,self::PAGES_EDIT,self::PAGES_PUBLISH,self::COLLECTIONS_READ,self::COLLECTIONS_EDIT,self::COLLECTIONS_PUBLISH,self::READ, self::CREATE, self::UPDATE, self::EDITOR, self::POSTS, self::TAXONOMY, self::COMMENTS, self::TRANSLATIONS, self::MEDIA, self::APPROVE];
        if ($resource === 'plugin:cross-publisher') $scopes[] = self::COPY;
        if (self::news($resource)) $scopes[] = self::IMPORT;
        if (SocialActions::available($resource)) { $scopes[] = self::SOCIAL; $scopes[] = self::SOCIAL_PUBLISH; }
        // Al final de la lista: nunca sale marcado por defecto al crear o editar un acceso.
        if (PanelUsers::available($resource)) $scopes[] = self::USERS;
        if (ReviewLinks::available()) $scopes[] = self::REVIEW;
        return $scopes;
    }
    /** Permisos agrupados para la pantalla: cada bloque con sus permisos y sus casillas «sin pedirme aprobación». */
    public static function blocks(string $resource): array
    {
        $available=self::scopes($resource); $used=[];
        $all=[
            ['bi-file-text','Artículos','Leer, escribir y publicar en el blog.',
                [self::READ=>'Leer artículos y datos de los sitios',self::CREATE=>'Crear borradores',self::UPDATE=>'Cambiar el texto de borradores',self::EDITOR=>'Cambiar el resto del borrador (SEO, categorías, portada…)',self::POSTS=>'Publicar, programar y corregir artículos publicados',self::COPY=>'Llevar artículos a otros sitios (copias y resúmenes, en borrador)'],
                ['auto_approve_posts'=>'Hacerlo sin pedirme aprobación (también publicar, si está marcado)']],
            ['bi-tags','Categorías y etiquetas','Organizar los artículos.',
                [self::TAXONOMY=>'Crear y editar categorías y etiquetas'],['auto_approve_taxonomy'=>'Hacerlo sin pedirme aprobación']],
            ['bi-translate','Traducciones','Versiones en los otros idiomas del sitio.',
                [self::TRANSLATIONS=>'Leer y guardar traducciones'],['auto_approve_translations'=>'Hacerlo sin pedirme aprobación']],
            ['bi-image','Imágenes','Biblioteca de medios de cada sitio.',
                [self::MEDIA=>'Ver, subir y generar imágenes'],['auto_approve_uploads'=>'Subir sin pedirme aprobación','auto_approve_images'=>'Generar con IA sin pedirme aprobación (puede gastar saldo)']],
            ['bi-eye','Vista previa','Enseñar un borrador a su autor sin publicarlo.',
                [self::REVIEW=>'Crear enlaces privados de vista previa'],['auto_approve_review'=>'Hacerlo sin pedirme aprobación']],
            ['bi-newspaper','Avisos de noticias','Noticias capturadas por News Aggregator.',
                [self::IMPORT=>'Consultar y gestionar los avisos y su documentación'],['auto_approve_news_marks'=>'Marcarlos como usados o descartados sin pedirme aprobación']],
            ['bi-share','Redes sociales','Publicaciones para las cuentas conectadas.',
                [self::SOCIAL=>'Preparar publicaciones',self::SOCIAL_PUBLISH=>'Publicar en las redes'],[],
                'Preparar sigue el interruptor de «Artículos». Publicar no tiene interruptor: nunca se hace sin aprobación.'],
            ['bi-files','Páginas y colecciones','Páginas fijas del sitio y artículos agrupados por capítulos.',
                [self::PAGES_READ=>'Leer páginas',self::PAGES_EDIT=>'Crear y editar páginas',self::PAGES_PUBLISH=>'Publicar y despublicar páginas',self::PAGES_ARCHIVE=>'Archivar páginas',self::COLLECTIONS_READ=>'Leer colecciones',self::COLLECTIONS_EDIT=>'Organizar colecciones y capítulos',self::COLLECTIONS_PUBLISH=>'Publicar y despublicar colecciones',self::COLLECTIONS_ARCHIVE=>'Archivar colecciones'],
                ['auto_approve_editorial'=>'Hacerlo sin pedirme aprobación']],
            ['bi-chat-left-text','Comentarios','Comentarios de los lectores.',[self::COMMENTS=>'Leer y moderar comentarios'],[],'Cada moderación necesita aprobación.'],
            ['bi-person-plus','Cuentas del panel','Dar acceso al panel a otras personas.',[self::USERS=>'Invitar a Colaboradores, Redactores o Editores'],[],'Cada invitación necesita aprobación. Márcalo solo si de verdad lo necesitas.'],
            ['bi-check2-circle','Aprobar desde el asistente','Darle el visto bueno desde la propia aplicación, sin entrar en este panel.',[self::APPROVE=>'Aprobar las solicitudes que haya hecho este acceso'],[],'Si no lo marcas, apruebas siempre en la pestaña «Solicitudes».'],
        ];
        $editorial=[self::READ,self::CREATE,self::UPDATE,self::EDITOR,self::POSTS,self::COPY,self::TAXONOMY,self::TRANSLATIONS,self::MEDIA,self::REVIEW,self::IMPORT];
        $build=static function(array $b) use ($available,$editorial,&$used): ?array {
            $scopes=array_intersect_key($b[3],array_flip($available));
            if (!$scopes) return null;
            array_push($used,...array_keys($scopes)); $presets=[];
            foreach (array_keys($scopes) as $scope) $presets[$scope]=$scope===self::READ?'read editorial':(in_array($scope,$editorial,true)?'editorial':'');
            return ['icon'=>$b[0],'title'=>$b[1],'help'=>$b[2],'scopes'=>$scopes,'presets'=>$presets,'auto'=>$b[4],'note'=>$b[5]??'','approval'=>isset($scopes[self::APPROVE])];
        };
        $blocks=array_values(array_filter(array_map($build,$all)));
        // Un permiso nuevo que aún no tenga bloque no puede desaparecer de la pantalla: al guardar se perdería.
        $rest=array_values(array_diff($available,$used));
        if ($rest) $blocks[]=$build(['bi-three-dots','Otros','',array_combine($rest,array_map([self::class,'label'],$rest)),[]]);
        return $blocks;
    }
    public static function label(string $scope): string
    {
        return match($scope) { self::PAGES_ARCHIVE=>'Archivar páginas',self::COLLECTIONS_ARCHIVE=>'Archivar colecciones', self::PAGES_READ=>'Consultar páginas',self::PAGES_EDIT=>'Crear y editar páginas',self::PAGES_PUBLISH=>'Publicar y despublicar páginas',self::COLLECTIONS_READ=>'Consultar colecciones',self::COLLECTIONS_EDIT=>'Organizar colecciones y capítulos',self::COLLECTIONS_PUBLISH=>'Publicar y despublicar colecciones', self::READ=>'Consultar contenido autorizado', self::CREATE=>'Crear borradores', self::UPDATE=>'Editar borradores', self::EDITOR=>'Editar todas las opciones de borradores', self::POSTS=>'Publicar, programar y editar artículos publicados', self::TAXONOMY=>'Crear y editar categorías y etiquetas', self::COMMENTS=>'Consultar y moderar comentarios', self::TRANSLATIONS=>'Consultar y guardar traducciones', self::MEDIA=>'Consultar, subir y generar imágenes', self::APPROVE=>'Aprobar solicitudes propias desde MCP', self::COPY=>'Copiar artículos a otros sitios como borradores y encargar resúmenes editoriales', self::SOCIAL=>'Preparar publicaciones en redes sociales (por aprobar)', self::SOCIAL_PUBLISH=>'Publicar en redes sociales (cada una la aprueba una persona)', self::REVIEW=>'Enlaces de vista previa de borradores (enseñar un artículo al autor sin publicarlo)',self::USERS=>'Invitar cuentas al panel del sitio: Colaborador, Redactor o Editor (sin contraseñas; cada invitación la aprueba una persona)',self::IMPORT=>'Gestionar avisos y documentación de noticias', default=>$scope };
    }
    public static function news(string $resource): bool
    {
        return $resource === 'plugin:news-aggregator' || (bool) preg_match('/^tenant:[1-9][0-9]*:plugin:news-aggregator$/D', $resource);
    }
    public static function tenantNews(int $tenant): string { return 'tenant:'.$tenant.':plugin:news-aggregator'; }
    public static function plugin(string $resource): ?string
    {
        if (self::news($resource)) return 'news-aggregator';
        return $resource === 'plugin:cross-publisher' ? 'cross-publisher' : null;
    }
    public static function site(string $resource): ?int
    {
        if ($resource === 'main') return 0;
        if (preg_match('/^tenant:([1-9][0-9]*)(?::plugin:news-aggregator)?$/D', $resource, $m)) return (int)$m[1];
        if (in_array($resource, ['plugin:cross-publisher','plugin:news-aggregator'], true)) return null;
        throw new RuntimeException('Recurso MCP desconocido.');
    }
    public static function clientCallback(string $provider, string $custom = ''): string
    {
        $uri = match ($provider) {
            'chatgpt' => 'https://chatgpt.com/connector_platform_oauth_redirect',
            'claude' => 'https://claude.ai/api/mcp/auth_callback',
            'custom' => trim($custom),
            default => throw new RuntimeException('Asistente desconocido.'),
        };
        if (!self::callback($uri)) throw new RuntimeException('Indica una dirección de retorno HTTPS exacta.');
        return $uri;
    }
    public static function callback(string $uri): bool
    {
        if (strlen($uri) > 500 || preg_match('/[\\\\\s\x00-\x1f\x7f*]/', $uri)) return false;
        $p = parse_url($uri);
        return $p && ($p['scheme'] ?? '') === 'https' && !empty($p['host']) && !isset($p['fragment'])
            && !isset($p['user']) && !isset($p['pass']);
    }
    public static function challenge(string $verifier): string { return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='); }
    public static function requestedScopes(string $scope, array $allowed): array
    {
        $requested = array_values(array_unique(preg_split('/\s+/', trim($scope), -1, PREG_SPLIT_NO_EMPTY)));
        if (!$requested) $requested = [self::READ];
        if (array_diff($requested, $allowed) || !in_array(self::READ, $requested, true)) throw new RuntimeException('Ámbitos no autorizados.');
        return $requested;
    }
    /**
     * ¿El cambio de configuración de la conexión quita o endurece algo? Solo entonces se anulan las autorizaciones y
     * las solicitudes pendientes; ampliar (activar opciones, añadir sitios o excepciones) las conserva.
     */
    public static function resourceRestricted(array $old, array $new): bool
    {
        foreach (['enabled','allow_drafts','allow_publishing','allow_mcp_approval'] as $k) if (!empty($old[$k]) && empty($new[$k])) return true;
        if (!($old['require_featured_image']??true) && ($new['require_featured_image']??true)) return true;
        foreach (['owned_sites','featured_image_optional_sites'] as $k)
            if (array_diff(array_map('intval',(array)($old[$k]??[])),array_map('intval',(array)($new[$k]??[])))) return true;
        return ($old['url']??'')!==($new['url']??'');
    }
    public static function allows(array $client, array $grant, string $scope): bool
    {
        return in_array($scope, $client['scopes'], true) && in_array($scope, $grant['scopes'], true);
    }
    public static function active(array $resource, array $client, array $grant): bool
    {
        return !empty($resource['enabled']) && !empty($client['enabled']) && !empty($grant['active'])
            && $client['resource'] === $resource['id'] && $grant['resource'] === $resource['id'] && $grant['client'] === $client['id']
            && $grant['revision'] === $client['revision'] && $grant['resource_revision'] === $resource['revision']
            && !array_diff($grant['scopes'], $client['scopes']);
    }
    public static function fingerprint(array $plan): string
    {
        // Lote de avisos: el resumen por aviso es informativo (se revalida al ejecutar), no forma parte de la huella.
        if (($plan['tool'] ?? '') === 'link_news_items_to_posts') unset($plan['news_preview'], $plan['summary']);
        $sort = function (&$a) use (&$sort) { if (!is_array($a)) return; if (!array_is_list($a)) ksort($a); foreach ($a as &$v) $sort($v); };
        $sort($plan); return hash('sha256', Store::json($plan));
    }
}
