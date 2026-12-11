<?php

namespace Modules\InstagramGallery\Services;

use PDO;

/**
 * Plantillas de las láminas de Instagram (2026-12-08). Cada medio elige la suya en
 * Redes sociales → Diseño de láminas; sin elegir nada usa la «clásica» de siempre.
 *
 * Para crear una plantilla nueva: añadirla en all() con sus campos y valores por defecto,
 * y escribir en SocialCard sus dos dibujos (portada y foto) con el nombre que diga 'draw'.
 */
final class CardTemplates
{
    public const SETTING = 'social_card_template';
    public const DEFAULT = 'classic';

    /** Plantillas disponibles: nombre, descripción, dibujo y campos ajustables (tipo, valor por defecto, etiqueta). */
    public static function all(): array
    {
        return [
            'classic' => [
                'label' => ['es' => 'Clásica', 'en' => 'Classic'],
                'description' => [
                    'es' => 'Foto arriba, titular debajo y logotipo con el dominio al pie. Colores del tema del medio.',
                    'en' => 'Photo on top, headline below and logo with the domain at the foot. Colours from the site theme.',
                ],
                'draw' => 'classic',
                'fields' => [],
            ],
            'passepartout' => [
                'label' => ['es' => 'Paspartú', 'en' => 'Passe-partout'],
                'description' => [
                    'es' => 'La foto enmarcada en blanco sobre un fondo de color, con un bloque de acento desplazado detrás, texto vertical en el lateral y «Lectura destacada» con la fecha. Como el destacado de la portada de Nacional Space.',
                    'en' => 'The photo in a white frame on a coloured mat, with an offset accent block behind it, vertical side text and “Featured reading” with the date. Like the home lead of Nacional Space.',
                ],
                'draw' => 'mat',
                'fields' => [
                    'mat' => ['color', '#e5e9dc', ['es' => 'Fondo', 'en' => 'Mat']],
                    'ink' => ['color', '#193d38', ['es' => 'Texto', 'en' => 'Text']],
                    'accent' => ['color', '#ba7758', ['es' => 'Acento (bloque y raya)', 'en' => 'Accent (block and rule)']],
                    'frame' => ['color', '#fffdf9', ['es' => 'Marco de la foto', 'en' => 'Photo frame']],
                    'side_es' => ['text', 'Arte / Ideas / Ciudad', ['es' => 'Texto lateral (español)', 'en' => 'Side text (Spanish)']],
                    'side_en' => ['text', 'Art / Ideas / City', ['es' => 'Texto lateral (inglés)', 'en' => 'Side text (English)']],
                    'kicker_es' => ['text', 'Lectura destacada', ['es' => 'Rótulo (español)', 'en' => 'Label (Spanish)']],
                    'kicker_en' => ['text', 'Featured reading', ['es' => 'Rótulo (inglés)', 'en' => 'Label (English)']],
                    'show_date' => ['bool', '1', ['es' => 'Poner la fecha del artículo', 'en' => 'Show the article date']],
                ],
            ],
            'magazine' => [
                'label' => ['es' => 'Portada de revista', 'en' => 'Magazine cover'],
                'description' => [
                    'es' => 'La foto a sangre llena la lámina, con la cabecera del medio arriba y su lema; abajo, sobre un degradado, una etiqueta de color, el titular en grande, la fecha y el dominio. Como la portada de una revista de moda.',
                    'en' => 'The photo bleeds to the edges, with the masthead and tagline on top; at the bottom, over a gradient, a coloured label, the large headline, the date and the domain. Like a fashion magazine cover.',
                ],
                'draw' => 'magazine',
                'fields' => [
                    'accent' => ['color', '#c94f33', ['es' => 'Acento (etiqueta y raya)', 'en' => 'Accent (label and rule)']],
                    'shade' => ['color', '#140e0b', ['es' => 'Color del degradado', 'en' => 'Gradient colour']],
                    'masthead' => ['text', '', ['es' => 'Cabecera (vacío = nombre del medio)', 'en' => 'Masthead (empty = site name)']],
                    'tagline_es' => ['text', 'Las personas detrás del perfil', ['es' => 'Lema (español)', 'en' => 'Tagline (Spanish)']],
                    'tagline_en' => ['text', 'The people behind the feed', ['es' => 'Lema (inglés)', 'en' => 'Tagline (English)']],
                    'kicker_es' => ['text', 'Historia de portada', ['es' => 'Etiqueta (español)', 'en' => 'Label (Spanish)']],
                    'kicker_en' => ['text', 'Cover story', ['es' => 'Etiqueta (inglés)', 'en' => 'Label (English)']],
                    'show_date' => ['bool', '1', ['es' => 'Poner la fecha del artículo', 'en' => 'Show the article date']],
                ],
            ],
            'stage' => [
                'label' => ['es' => 'Escenario', 'en' => 'Stage'],
                'description' => [
                    'es' => 'Como un programa de mano de ballet: banda de color vertical con el nombre del medio, foto grande a sangre, rótulo con raya y titular en dos tonos (tras los dos puntos, en el color de acento). Pensada para danza y artes escénicas.',
                    'en' => 'Like a ballet programme: a vertical colour band with the publication name, a large full-bleed photo, a label with a rule and a two-tone headline (the part after the colon in the accent colour). Made for dance and performing arts.',
                ],
                'draw' => 'stage',
                'fields' => [
                    'bg' => ['color', '#f8f5f0', ['es' => 'Fondo', 'en' => 'Background']],
                    'ink' => ['color', '#1c1a2b', ['es' => 'Texto', 'en' => 'Text']],
                    'accent' => ['color', '#a8324a', ['es' => 'Acento (arco, rótulos, segunda parte del titular)', 'en' => 'Accent (arch, labels, second part of the headline)']],
                    'kicker_es' => ['text', 'Historia', ['es' => 'Rótulo sobre el titular (español)', 'en' => 'Label above the headline (Spanish)']],
                    'kicker_en' => ['text', 'Story', ['es' => 'Rótulo sobre el titular (inglés)', 'en' => 'Label above the headline (English)']],
                    'tagline_es' => ['text', 'La revista de la danza', ['es' => 'Texto pequeño de la banda (español)', 'en' => 'Small band text (Spanish)']],
                    'tagline_en' => ['text', 'The dance journal', ['es' => 'Texto pequeño de la banda (inglés)', 'en' => 'Small band text (English)']],
                    'show_date' => ['bool', '0', ['es' => 'Poner la fecha del artículo', 'en' => 'Show the article date']],
                ],
            ],
            'cinema' => [
                'label' => ['es' => 'Cine', 'en' => 'Cinema'],
                'description' => [
                    'es' => 'Franja clara arriba con el logotipo en sus colores, fondo oscuro, filetes y rótulos dorados, nota vertical al lado de la foto y titular en dos tonos (lo que va tras los dos puntos, en dorado). Pensada para medios de cine.',
                    'en' => 'Light top band with the logo in its own colours, dark background, gold rules and labels, a vertical note beside the photo and a two-tone headline (the part after the colon in gold). Made for film publications.',
                ],
                'draw' => 'cinema',
                'fields' => [
                    'bg' => ['color', '#141917', ['es' => 'Fondo', 'en' => 'Background']],
                    'light_band' => ['bool', '1', ['es' => 'Franja clara con el logotipo en sus colores (sin ella, el logo va sobre el fondo oscuro con sus letras negras en claro)', 'en' => 'Light band with the logo in its own colours (without it, the logo sits on the dark background with its black letters lightened)']],
                    'band' => ['color', '#f6f2e8', ['es' => 'Franja del logotipo', 'en' => 'Logo band']],
                    'band_ink' => ['color', '#8f7136', ['es' => 'Texto de la franja', 'en' => 'Logo band text']],
                    'gold' => ['color', '#cfac60', ['es' => 'Dorado (rótulos, filetes, segunda parte del titular)', 'en' => 'Gold (labels, rules, second part of the headline)']],
                    'ink' => ['color', '#f6f2e8', ['es' => 'Texto', 'en' => 'Text']],
                    'masthead' => ['text', '', ['es' => 'Nombre si no hay logotipo (vacío = nombre del medio)', 'en' => 'Name if there is no logo (empty = site name)']],
                    'tagline_es' => ['text', 'Cine sin fronteras', ['es' => 'Lema del pie (español)', 'en' => 'Footer tagline (Spanish)']],
                    'tagline_en' => ['text', 'Cinema without borders', ['es' => 'Lema del pie (inglés)', 'en' => 'Footer tagline (English)']],
                    'kicker_es' => ['text', 'Cuaderno de cine', ['es' => 'Rótulo (español)', 'en' => 'Label (Spanish)']],
                    'kicker_en' => ['text', 'Film notebook', ['es' => 'Rótulo (inglés)', 'en' => 'Label (English)']],
                    'side_es' => ['text', 'Cine / Iberoamérica', ['es' => 'Nota vertical (español)', 'en' => 'Vertical note (Spanish)']],
                    'side_en' => ['text', 'Cinema / Ibero-America', ['es' => 'Nota vertical (inglés)', 'en' => 'Vertical note (English)']],
                    'show_date' => ['bool', '1', ['es' => 'Poner la fecha del artículo', 'en' => 'Show the article date']],
                ],
            ],
        ];
    }

    /** Plantilla de un medio con sus valores ya completados. @return array{template:string, draw:string, options:array} */
    public static function forTenant(PDO $db, int $tenant): array
    {
        $k = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`key`' : 'key';
        $q = $db->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND {$k} = ? LIMIT 1");
        $q->execute([$tenant, self::SETTING]);
        $saved = json_decode((string) $q->fetchColumn(), true);

        return self::resolve(is_array($saved) ? $saved : []);
    }

    /** Completa y limpia una configuración (guardada o del formulario). */
    public static function resolve(array $in): array
    {
        $all = self::all();
        $key = is_string($in['template'] ?? null) && isset($all[$in['template']]) ? $in['template'] : self::DEFAULT;
        $options = [];
        foreach ($all[$key]['fields'] as $name => [$type, $default]) {
            $v = $in['options'][$name] ?? null;
            $options[$name] = match ($type) {
                'color' => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? strtolower($v) : $default,
                'bool' => $v === null ? $default : (in_array($v, ['1', 1, true, 'on'], true) ? '1' : '0'),
                default => is_string($v) && trim($v) !== '' ? mb_substr(trim(strip_tags($v)), 0, 40) : $default,
            };
        }

        return ['template' => $key, 'draw' => $all[$key]['draw'], 'options' => $options];
    }

    public static function save(PDO $db, int $tenant, array $in): array
    {
        $config = self::resolve($in);
        $value = json_encode(['template' => $config['template'], 'options' => $config['options']], JSON_UNESCAPED_UNICODE);
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
            $db->prepare('INSERT INTO tenant_settings (tenant_id, `key`, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)')->execute([$tenant, self::SETTING, $value]);
        } else {
            $db->prepare('INSERT INTO tenant_settings (tenant_id, key, value) VALUES (?, ?, ?) ON CONFLICT (tenant_id, key) DO UPDATE SET value = EXCLUDED.value')->execute([$tenant, self::SETTING, $value]);
        }

        return $config;
    }
}
