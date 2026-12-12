<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;
use Screenart\Musedock\Services\PostSources;

/**
 * «Fuentes y notas» de un artículo por MCP. Leer usa el permiso de consultar contenido; guardar, el de editar
 * borradores. Guardar es una solicitud como las demás (se aprueba en el panel o sale sola si el acceso aprueba
 * artículos automáticamente). No modifica el artículo ni lo publica: la ficha es privada.
 */
final class SourceNotes
{
    public const READ = ['get_post_sources'];
    public const WRITE = ['set_post_sources'];
    public const MAP = [
        'get_post_sources' => Policy::READ,
        'set_post_sources' => Policy::UPDATE,
    ];

    public function __construct(private Content $content) {}

    public static function schema(string $tool): array
    {
        $schema = ['post_id' => ['type' => 'integer', 'minimum' => 1, 'description' => 'ID del artículo.']];
        if ($tool === 'set_post_sources') {
            $schema['notes'] = ['type' => 'string', 'maxLength' => 200000, 'description' => PostSources::label('notes_help')];
            $schema['pending_checks']=['type'=>'boolean','description'=>PostSources::label('pending_help')];
            $schema['mode'] = ['type' => 'string', 'enum' => ['replace', 'append'], 'default' => 'replace', 'description' => 'append añade al final sin perder lo que ya hay.'];
        }
        return $schema;
    }

    public static function required(string $tool): array
    {
        return ['post_id'];
    }

    public static function description(string $tool): string
    {
        return match ($tool) {
            'get_post_sources' => 'Lee la ficha PRIVADA «Fuentes y notas» de un artículo: de qué mensaje de MuseRelay sale, fuentes consultadas, citas originales y créditos. Léela antes de ampliar o corregir un artículo. No sale nunca en la web.',
            default => 'Guarda la ficha PRIVADA «Fuentes y notas» de un artículo, para que otro redactor o asistente pueda continuar el trabajo. Anota referencias (id de mensaje y conversación de MuseRelay, URL consultadas, citas originales con su traducción, créditos y permisos, cambios pedidos por el autor). No copies correos enteros, direcciones ni teléfonos. No modifica ni publica el artículo. apply=false prepara; apply=true solicita el guardado.',
        };
    }

    public function read(string $tool, array $r, array $c, array $args): array
    {
        $this->assertAvailable();
        $site = $this->content->siteArg($r, $c, $args);
        $post = $this->post($site, (int)($args['post_id'] ?? 0));
        $row = PostSources::find((int)$post['id'], $this->content->db);
        return ['site_id' => $site, 'post_id' => (int)$post['id'], 'title' => $post['title'], 'notes' => $row['notes'] ?? '',
            'updated_at' => $row ? gmdate('c', (int)$row['updated_at']) : null, 'updated_via' => $row['updated_via'] ?? null, 'pending_checks'=>$row['pending_checks']??false, 'private' => true];
    }

    public function plan(string $tool, array $r, array $c, array $args): array
    {
        if (!in_array($tool, self::WRITE, true)) throw new RuntimeException('Operación no autorizada.');
        $this->assertAvailable();
        $site = $this->content->siteArg($r, $c, $args);
        $post = $this->post($site, (int)($args['post_id'] ?? 0));
        if(!array_key_exists('notes',$args)&&!array_key_exists('pending_checks',$args))throw new RuntimeException(PostSources::label('change_required'));
        $notes = array_key_exists('notes',$args)?(string)$args['notes']:null;
        if($notes!==null && mb_strlen($notes)>max(PostSources::MAX,mb_strlen(PostSources::find((int)$post['id'],$this->content->db)['notes']??'')))throw new RuntimeException(PostSources::label('too_long'));
        $mode = ($args['mode'] ?? 'replace') === 'append' ? 'append' : 'replace';
        if ($mode === 'append' && trim($notes??'') === '') throw new RuntimeException('No hay nada que añadir.');
        return ['tool' => $tool, 'site_id' => $site, 'post_id' => (int)$post['id'], 'title' => $post['title'], 'mode' => $mode, 'notes' => $notes,
            'pending_checks'=>$args['pending_checks']??null,
            'note' => 'Ficha privada: no cambia ni publica el artículo.', 'taxonomy' => [], 'result_status' => 'post_sources_saved'];
    }

    public function execute(array $plan, int $actor, ?array $auth = null, array $args = []): array
    {
        if (!$auth) throw new RuntimeException('Consentimiento requerido.');
        if (!$this->content->actorActive($auth['resource']['id'], $actor, Policy::UPDATE)) throw new RuntimeException('Permiso revocado.');
        $post = $this->post((int)$plan['site_id'], (int)$plan['post_id']);
        $previous=PostSources::find((int)$post['id'],$this->content->db);
        $notes=$plan['notes']??($previous['notes']??'');
        if ($plan['mode'] === 'append') {
            $old = PostSources::find((int)$post['id'], $this->content->db)['notes'] ?? '';
            $notes = $old === '' ? $notes : $old . "\n\n" . $notes;
        }
        $length = PostSources::save((int)$post['id'], $notes, abs($actor) ?: null, 'mcp', $this->content->db,$plan['pending_checks']??null);
        return ['status' => 'post_sources_saved', 'site_id' => (int)$plan['site_id'], 'post_id' => (int)$post['id'], 'characters' => $length,'pending_checks'=>PostSources::find((int)$post['id'],$this->content->db)['pending_checks']??false];
    }

    private function assertAvailable(): void
    {
        if (!PostSources::available($this->content->db)) throw new RuntimeException('Fuentes y notas no está disponible en este CMS.');
    }

    /** Artículo del sitio indicado (aislamiento: nunca uno de otro sitio, aunque el id exista). */
    private function post(int $site, int $id): array
    {
        $row = $this->content->query('SELECT id,tenant_id,title,status FROM blog_posts WHERE id=? AND deleted_at IS NULL', [$id])[0] ?? null;
        if (!$row || (int)($row['tenant_id'] ?? 0) !== $site) throw new RuntimeException('Artículo no encontrado en este sitio.');
        return $row;
    }
}
