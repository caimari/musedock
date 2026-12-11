<?php

namespace Modules\InstagramGallery\Services;

use PDO;

/**
 * Dibuja las imágenes de un carrusel de Instagram: JPEG vertical de 1080 × 1350.
 * Portada: foto, titular y logotipo del medio con sus colores. Resto: la foto entera, sin recortar.
 * Se guardan en public/assets/social/{mes}/ con nombre aleatorio (Meta las descarga de ahí) y se borran pasados 30 días.
 */
final class SocialCard
{
    public const W = 1080;
    public const H = 1350;
    private const MARGIN = 72;

    public function __construct(private PDO $db, private SocialComposer $composer)
    {
    }

    /**
     * @param array<int, array{url:string, alt:string}> $images ya comprobadas con SocialComposer::images()
     * @return array<int, array{path:string, alt:string}> rutas públicas /assets/social/…
     */
    public function render(array $post, array $images, string $headline, bool $cover, string $locale = '', ?array $template = null): array
    {
        if (!$images) {
            return [];
        }
        $tenant = (int) $post['tenant_id'];
        $brand = $this->brand($tenant);
        // Plantilla del medio (Diseño de láminas); sin elegir, la clásica de siempre
        $template ??= CardTemplates::forTenant($this->db, $tenant);
        $brand['template'] = $template['options'];
        $brand['locale'] = str_starts_with($locale ?: (string) ($post['base_locale'] ?? 'es'), 'en') ? 'en' : 'es';
        $brand['date'] = (string) ($post['published_at'] ?? '');
        // Persona del reportaje (lo que va antes de los dos puntos del titular): las láminas sueltas la nombran
        $brand['person'] = preg_match('/^(.{3,60}?):\s+\S/u', self::printable($headline), $pm) ? trim($pm[1]) : '';
        // Punto de encuadre de la portada del artículo («Posición de la imagen en las tarjetas»): solo si la
        // primera foto de la lámina es esa misma portada. Sin dato, el recorte sigue centrado.
        // Sin encuadre guardado: centrado en horizontal y algo alto en vertical (en retratos más altos que
        // el hueco, las caras suelen estar arriba; en fotos apaisadas el valor vertical no cuenta)
        $brand['focus'] = [50.0, 22.0];
        $pos = trim((string) ($post['featured_image_position'] ?? ''));
        if ($pos !== '' && preg_match('/^(\d{1,3}(?:\.\d+)?)%\s+(\d{1,3}(?:\.\d+)?)%$/', $pos, $fm)
            && self::sameImage((string) $images[0]['url'], (string) ($post['featured_image'] ?? ''))) {
            $brand['focus'] = [min(100.0, (float) $fm[1]), min(100.0, (float) $fm[2])];
        }
        $mat = $template['draw'] === 'mat';
        $mag = $template['draw'] === 'magazine';
        $cin = $template['draw'] === 'cinema';
        $stg = $template['draw'] === 'stage';
        $out = [];
        if ($cover) {
            $photo = $this->load($images[0]['url'], $tenant);
            $brand['credit'] = self::credit((string) ($images[0]['caption'] ?? ''), $brand['locale']);
            $out[] = ['path' => $this->save($stg ? $this->stageCover($photo, $headline, $brand) : ($cin ? $this->cinCover($photo, $headline, $brand) : ($mag ? $this->magCover($photo, $headline, $brand) : ($mat ? $this->matCover($photo, $headline, $brand) : $this->cover($photo, $headline, $brand))))), 'alt' => $headline];
        }
        // Con portada, la primera foto ya se ve en ella: solo se repite entera si es la única
        foreach (array_values($cover && count($images) > 1 ? array_slice($images, 1) : ($cover ? [] : $images)) as $image) {
            if (count($out) >= SocialComposer::SLIDES_MAX) {
                break;
            }
            $photo = $this->load($image['url'], $tenant);
            $brand['credit'] = self::credit((string) ($image['caption'] ?? ''), $brand['locale']);
            $out[] = ['path' => $this->save($stg ? $this->stagePhoto($photo, $brand) : ($cin ? $this->cinPhoto($photo, $brand) : ($mag ? $this->magPhoto($photo, $brand) : ($mat ? $this->matPhoto($photo, $brand) : $this->photo($photo, $brand))))), 'alt' => $image['alt']];
        }

        return $out;
    }

    /**
     * Crédito de la foto a partir de su pie («Photo: X», «Foto: X», «Photo courtesy of X», «Cortesía de X»…).
     * Vacío si el pie no lo dice: nunca se inventa.
     */
    public static function credit(string $caption, string $locale): string
    {
        $c = trim(preg_replace('/\s+/u', ' ', $caption));
        if ($c === '') return '';
        $who = '';
        if (preg_match('/(?:Photo(?:graph)?|Foto(?:grafía)?|Image|Imagen)\s*(?:by|de|por)?\s*:\s*([^.;]+)/iu', $c, $m)) $who = $m[1];
        elseif (preg_match('/(?:Photos?|Fotos?|Images?|Imágenes)\s+(?:courtesy\s+of|cedidas?\s+por|cortesía\s+de)\s+([^.;]+)/iu', $c, $m)) $who = $m[1];
        elseif (preg_match('/(?:Courtesy\s+of|Cortesía\s+de|Cedida\s+por|Cedidas\s+por)\s+([^.;]+)/iu', $c, $m)) $who = $m[1];
        $who = trim($who, " \t\n\r\0\x0B,");
        if ($who === '' || mb_strlen($who) > 60) return '';
        return ($locale === 'en' ? 'Photo: ' : 'Foto: ') . $who;
    }
    // ------------------------------------------------------------------ marca

    /** Colores y logotipo del medio, sacados de su tema. */
    private function brand(int $tenant): array
    {
        $q = $this->db->prepare('SELECT value FROM theme_options WHERE tenant_id = ? ORDER BY updated_at DESC LIMIT 1');
        $q->execute([$tenant]);
        $o = json_decode((string) $q->fetchColumn(), true) ?: [];
        $hex = static fn ($v, string $default): string => is_string($v) && preg_match('/^#[0-9a-f]{6}$/i', $v) ? $v : $default;
        $paper = $hex($o['header']['header_bg_color'] ?? null, '#ffffff');
        $ink = $hex($o['header']['header_logo_text_color'] ?? null, '#1c1c1a');
        if (abs(self::luma($paper) - self::luma($ink)) < 90) {
            $ink = self::luma($paper) > 128 ? '#1c1c1a' : '#f7f5ee';
        }
        $accent = $hex($o['typography']['content_link_color'] ?? null, $ink);
        if (abs(self::luma($paper) - self::luma($accent)) < 60) {
            $accent = $ink;
        }
        $k = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? '`key`' : 'key';
        $q = $this->db->prepare("SELECT {$k} AS k, value FROM tenant_settings WHERE tenant_id = ? AND {$k} IN ('site_logo', 'show_logo', 'social_card_accent')");
        $q->execute([$tenant]);
        $set = array_column($q->fetchAll(PDO::FETCH_ASSOC), 'value', 'k');
        // Color de acento propio de las tarjetas (p. ej. el amarillo de NYCultura), si el medio lo fija.
        $own = $hex($set['social_card_accent'] ?? null, '');
        if ($own !== '' && abs(self::luma($paper) - self::luma($own)) >= 60) {
            $accent = $own;
        }
        $logo = null;
        if (($set['show_logo'] ?? '1') !== '0' && !empty($set['site_logo'])) {
            $path = (string) parse_url((string) $set['site_logo'], PHP_URL_PATH);
            $root = realpath(APP_ROOT . '/public/assets');
            $file = str_starts_with($path, '/assets/') ? realpath(APP_ROOT . '/public' . rawurldecode($path)) : $this->composer->localFile($path, $tenant);
            if ($file && (!str_starts_with($path, '/assets/') || ($root && str_starts_with($file, $root . '/')))) {
                $logo = $file;
            }
        }

        return ['paper' => $paper, 'ink' => $ink, 'accent' => $accent, 'logo' => $logo, 'name' => $this->composer->siteName($tenant), 'host' => $this->composer->host($tenant)];
    }

    private static function luma(string $hex): float
    {
        [$r, $g, $b] = self::rgb($hex);

        return 0.299 * $r + 0.587 * $g + 0.114 * $b;
    }

    private static function rgb(string $hex): array
    {
        return [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];
    }

    // ------------------------------------------------------------------ láminas

    private function cover(\GdImage $photo, string $headline, array $brand): \GdImage
    {
        $im = $this->canvas($brand['paper']);
        $ink = imagecolorallocate($im, ...self::rgb($brand['ink']));
        $accent = imagecolorallocate($im, ...self::rgb($brand['accent']));
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        $width = self::W - 2 * self::MARGIN;

        $headline = self::printable($headline);
        $footer = self::H - 78;                                  // línea del nombre o el logotipo
        $aspect = imagesx($photo) / imagesy($photo);
        // Apaisada: a todo el ancho y entera. Vertical o cuadrada: entera sobre ella misma desenfocada
        $photoBottom = $aspect >= 1.2 ? (int) round(max(430, self::W / $aspect)) : 880;

        // Titular: el tamaño mayor que quepa en el hueco que deja la foto
        $room = $footer - 96 - ($photoBottom + 70);
        $lines = [];
        for ($size = 74; $size >= 26; $size -= 2) {
            $lines = $this->wrap($headline, $serif, $size, $width);
            if (count($lines) * (int) round($size * 1.55) <= $room && count($lines) <= 6) {
                break;
            }
        }
        $lineHeight = (int) round($size * 1.55);

        if ($aspect >= 1.2) {
            $this->cropTo($im, $photo, 0, 0, self::W, $photoBottom);
        } else {
            $this->fitWithBackdrop($im, $photo, 0, 0, self::W, $photoBottom);
        }
        imagefilledrectangle($im, self::MARGIN, $photoBottom + 40, self::MARGIN + 96, $photoBottom + 44, $accent);
        $y = $photoBottom + 70 + (int) round($size * 1.25) + intdiv(max(0, $room - $lineHeight * count($lines)), 4);
        foreach ($lines as $line) {
            imagettftext($im, $size, 0, self::MARGIN, $y, $ink, $serif, $line);
            $y += $lineHeight;
        }
        $this->signature($im, $brand, $footer, $ink, $accent, $sans, $serif);

        return $im;
    }

    private function photo(\GdImage $photo, array $brand): \GdImage
    {
        $im = $this->canvas($brand['paper']);
        $ink = imagecolorallocate($im, ...self::rgb($brand['ink']));
        $accent = imagecolorallocate($im, ...self::rgb($brand['accent']));
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $this->fit($im, $photo, 40, 40, self::W - 80, self::H - 200);
        $this->signature($im, $brand, self::H - 70, $ink, $accent, $sans, $serif);

        return $im;
    }

    // ------------------------------------------------------------------ plantilla «paspartú»

    /** Portada: foto con marco blanco sobre el fondo, bloque de acento desplazado, texto lateral, rótulo, fecha y titular. */
    private function matCover(\GdImage $photo, string $headline, array $brand): \GdImage
    {
        $t = $brand['template'];
        $en = $brand['locale'] === 'en';
        $im = $this->canvas($t['mat']);
        $ink = imagecolorallocate($im, ...self::rgb($t['ink']));
        $soft = imagecolorallocatealpha($im, ...[...self::rgb($t['ink']), 35]);
        $accent = imagecolorallocate($im, ...self::rgb($t['accent']));
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';

        // Marco 4:3
        $x = 140;
        $y = 110;
        $w = self::W - $x - 80;
        $h = (int) round($w * 3 / 4);
        $this->matFrame($im, $photo, $x, $y, $w, $h, $t, true, $brand['focus'] ?? [50.0, 50.0]);

        // Texto lateral, de abajo arriba
        $side = mb_strtoupper(self::printable($t[$en ? 'side_en' : 'side_es']));
        $this->tracked($im, $side, 19, $sans, 9, 78, $y + $this->trackedWidth($side, 19, $sans, 9), $soft, 90);

        // Rótulo y fecha bajo el marco
        $capY = $y + $h + 100;
        imagettftext($im, 34, 0, $x, $capY, $ink, $serif, self::printable($t[$en ? 'kicker_en' : 'kicker_es']));
        if ($t['show_date'] === '1' && ($ts = strtotime($brand['date'])) !== false) {
            $date = mb_strtoupper(self::longDate($ts, $en));
            $this->tracked($im, $date, 18, $sans, 6, $x + $w - $this->trackedWidth($date, 18, $sans, 6), $capY - 4, $soft, 0);
        }

        // Titular
        $footer = self::H - 78;
        $top = $capY + 46;
        imagefilledrectangle($im, $x, $top, $x + 90, $top + 4, $accent);
        $headline = self::printable($headline);
        $room = $footer - 100 - $top;
        $lines = [];
        for ($size = 50; $size >= 24; $size -= 2) {
            $lines = $this->wrap($headline, $serif, $size, $w);
            if (count($lines) * (int) round($size * 1.45) <= $room && count($lines) <= 4) {
                break;
            }
        }
        $ly = $top + 30 + (int) round($size * 1.2);
        foreach ($lines as $line) {
            imagettftext($im, $size, 0, $x, $ly, $ink, $serif, $line);
            $ly += (int) round($size * 1.45);
        }
        $this->signature($im, $brand, $footer, $ink, $accent, $sans, $serif, $x, 80);

        return $im;
    }

    /** Resto del carrusel: la foto entera con el mismo marco y el mismo fondo. */
    private function matPhoto(\GdImage $photo, array $brand): \GdImage
    {
        $t = $brand['template'];
        $im = $this->canvas($t['mat']);
        $ink = imagecolorallocate($im, ...self::rgb($t['ink']));
        $accent = imagecolorallocate($im, ...self::rgb($t['accent']));
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        // Hueco disponible; el marco toma la proporción de la foto para no recortarla
        $boxW = self::W - 140 - 80;
        $boxH = self::H - 110 - 230;
        $scale = min($boxW / imagesx($photo), $boxH / imagesy($photo));
        $w = (int) round(imagesx($photo) * $scale);
        $h = (int) round(imagesy($photo) * $scale);
        $this->matFrame($im, $photo, 140 + intdiv($boxW - $w, 2), 110 + intdiv($boxH - $h, 2), $w, $h, $t, false);
        $this->signature($im, $brand, self::H - 78, $ink, $accent, $sans, $serif, 140, 80);

        return $im;
    }

    /**
     * Plantilla «Portada de revista»: foto a sangre (con el encuadre del artículo), cabecera y lema arriba,
     * etiqueta de color, titular grande, fecha y dominio abajo sobre un degradado.
     */
    private function magCover(\GdImage $photo, string $headline, array $brand): \GdImage
    {
        $t = $brand['template'];
        $en = $brand['locale'] === 'en';
        $im = $this->canvas($t['shade']);
        // La cabecera va en su propia franja y la foto empieza debajo: así ninguna cara queda bajo las letras
        $band = 250;
        $this->cropTo($im, $photo, 0, $band, self::W, self::H - $band, $brand['focus'] ?? [50.0, 50.0]);
        $shade = self::rgb($t['shade']);
        $this->gradient($im, $band, $band + 130, 0, 127, $shade);  // la franja se funde con la foto
        $this->gradient($im, 700, self::H - 112, 127, 0, $shade); // abajo: para leer el titular
        // Pie (fecha y dominio) sobre fondo liso: los subtítulos o textos de la foto no se mezclan con él
        imagefilledrectangle($im, 0, self::H - 112, self::W, self::H, imagecolorallocate($im, $shade[0], $shade[1], $shade[2]));
        $white = imagecolorallocate($im, 255, 255, 255);
        $soft = imagecolorallocatealpha($im, 255, 255, 255, 30);
        $accent = imagecolorallocate($im, ...self::rgb($t['accent']));
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        $m = self::MARGIN;

        // Cabecera centrada, del mayor tamaño que quepa
        $masthead = self::printable($t['masthead'] !== '' ? $t['masthead'] : $brand['name']);
        for ($size = 92; $size > 40; $size -= 2) {
            $box = imagettfbbox($size, 0, $serif, $masthead);
            if ($box[2] - $box[0] <= self::W - 2 * $m) {
                break;
            }
        }
        $box = imagettfbbox($size, 0, $serif, $masthead);
        imagettftext($im, $size, 0, intdiv(self::W - ($box[2] - $box[0]), 2), 70 + $size, $white, $serif, $masthead);
        $tag = mb_strtoupper(self::printable($t[$en ? 'tagline_en' : 'tagline_es']));
        $this->tracked($im, $tag, 15, $sans, 7, intdiv(self::W - $this->trackedWidth($tag, 15, $sans, 7), 2), 70 + $size + 48, $soft, 0);

        // Titular de abajo arriba: pie, titular y etiqueta
        $footer = self::H - 64;
        $headline = self::printable($headline);
        $lines = [];
        for ($size = 60; $size >= 32; $size -= 2) {
            $lines = $this->wrap($headline, $serif, $size, self::W - 2 * $m);
            if (count($lines) <= 3) {
                break;
            }
        }
        $lh = (int) round($size * 1.28);
        $y = $footer - 70 - $lh * (count($lines) - 1);
        $kicker = mb_strtoupper(self::printable($t[$en ? 'kicker_en' : 'kicker_es']));
        $kw = $this->trackedWidth($kicker, 15, $sans, 5);
        $ky = $y - (int) round($size * 1.05) - 34;
        imagefilledrectangle($im, $m, $ky - 26, $m + $kw + 32, $ky + 14, $accent);
        $this->tracked($im, $kicker, 15, $sans, 5, $m + 16, $ky, $white, 0);
        foreach ($lines as $line) {
            imagettftext($im, $size, 0, $m, $y, $white, $serif, $line);
            $y += $lh;
        }
        imagefilledrectangle($im, $m, $footer - 34, self::W - $m, $footer - 33, imagecolorallocatealpha($im, 255, 255, 255, 80));
        if ($t['show_date'] === '1' && ($ts = strtotime($brand['date'])) !== false) {
            $this->tracked($im, mb_strtoupper(self::longDate($ts, $en)), 15, $sans, 5, $m, $footer, $soft, 0);
        }
        $host = self::printable($brand['host']);
        $box = imagettfbbox(17, 0, $sans, $host);
        imagettftext($im, 17, 0, self::W - $m - ($box[2] - $box[0]), $footer, $white, $sans, $host);

        return $im;
    }

    /** Resto del carrusel de «Portada de revista»: la foto entera y una franja fina con el nombre y el dominio. */
    private function magPhoto(\GdImage $photo, array $brand): \GdImage
    {
        $t = $brand['template'];
        $im = $this->canvas($t['shade']);
        $band = 92;
        $this->fitWithBackdrop($im, $photo, 0, 0, self::W, self::H - $band);
        $white = imagecolorallocate($im, 255, 255, 255);
        $accent = imagecolorallocate($im, ...self::rgb($t['accent']));
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        imagefilledrectangle($im, 0, self::H - $band, self::W, self::H - $band + 3, $accent);
        $name = self::printable($t['masthead'] !== '' ? $t['masthead'] : $brand['name']);
        imagettftext($im, 28, 0, self::MARGIN, self::H - 34, $white, $serif, $name);
        $host = self::printable($brand['host']);
        $box = imagettfbbox(17, 0, $sans, $host);
        imagettftext($im, 17, 0, self::W - self::MARGIN - ($box[2] - $box[0]), self::H - 38, $white, $sans, $host);

        return $im;
    }

    /**
     * «Escenario» (programa de mano de ballet): banda de acento vertical a la izquierda con el nombre del medio y el
     * rótulo en vertical, foto grande a sangre junto a la banda, rótulo corto con raya, titular a la izquierda en dos
     * tonos (tras los dos puntos, en el acento y con letra de revista) y pie con nombre y dominio. Solo líneas rectas.
     */
    private const STG_BAND = 116;

    private function stageCover(\GdImage $photo, string $headline, array $brand): \GdImage
    {
        $t = $brand['template'];
        $en = $brand['locale'] === 'en';
        $im = $this->canvas($t['bg']);
        $ink = imagecolorallocate($im, ...self::rgb($t['ink']));
        $acc = imagecolorallocate($im, ...self::rgb($t['accent']));
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        $this->stageBand($im, $t, $brand, $en, $sans);
        $L = self::STG_BAND; $R = self::W - 64;

        // Foto a sangre arriba, pegada a la banda
        $ph = 720;
        $this->cropTo($im, $photo, $L, 0, self::W - $L, $ph, $brand['focus'] ?? [50.0, 30.0]);

        // Crédito de la foto, en pequeño bajo ella, a la derecha
        if (!empty($brand['credit'])) {
            $cr = self::printable($brand['credit']);
            $bx = imagettfbbox(13, 0, $sans, $cr);
            imagettftext($im, 13, 0, $R - ($bx[2] - $bx[0]), $ph + 30, imagecolorallocatealpha($im, ...[...self::rgb($t['ink']), 40]), $sans, $cr);
        }
        // Rótulo corto con raya
        $x = $L + 56;
        $kicker = mb_strtoupper(self::printable($t[$en ? 'kicker_en' : 'kicker_es']));
        imagefilledrectangle($im, $x, $ph + 58, $x + 44, $ph + 61, $acc);
        $this->tracked($im, $kicker, 14, $sans, 4, $x + 60, $ph + 66, $acc, 0);
        if ($t['show_date'] === '1' && ($ts = strtotime($brand['date'])) !== false) {
            $d = mb_strtoupper(self::longDate($ts, $en));
            $this->tracked($im, $d, 13, $sans, 3, $R - $this->trackedWidth($d, 13, $sans, 3), $ph + 66, $ink, 0);
        }

        // Titular en dos tonos
        $headline = self::printable($headline);
        $head = $headline; $tail = '';
        if (preg_match('/^(.{3,80}?):\s+(.+)$/u', $headline, $hm)) { $head = $hm[1]; $tail = $hm[2]; }
        $top = $ph + 104; $footer = self::H - 60; $room = $footer - 64 - $top; $width = $R - $x;
        for ($size = 48; $size >= 24; $size -= 2) {
            $sa = (int) round($size * 0.82);
            $lhA = (int) round($sa * 1.35); $lhB = (int) round($size * 1.22);
            $a = $this->wrap($head, $sans, $sa, $width);
            $b = $tail !== '' ? $this->wrap($tail, $serif, $size, $width) : [];
            if (count($a) * $lhA + count($b) * $lhB + ($b ? 6 : 0) <= $room) break;
        }
        $yy = $top + $sa;
        foreach ($a as $l) { imagettftext($im, $sa, 0, $x, $yy, $ink, $sans, $l); $yy += $lhA; }
        if ($b) $yy += 6 + ($lhB - $lhA);
        foreach ($b as $l) { imagettftext($im, $size, 0, $x, $yy, $acc, $serif, $l); $yy += $lhB; }

        $this->stageFooter($im, $brand, $x, $R, $footer, $ink, $acc, $sans, $serif);

        return $im;
    }

    /** Resto del carrusel de «Escenario»: la misma banda, la foto entera y el mismo pie. */
    private function stagePhoto(\GdImage $photo, array $brand): \GdImage
    {
        $t = $brand['template'];
        $en = $brand['locale'] === 'en';
        $im = $this->canvas($t['bg']);
        $ink = imagecolorallocate($im, ...self::rgb($t['ink']));
        $acc = imagecolorallocate($im, ...self::rgb($t['accent']));
        $serif = dirname(__DIR__) . '/assets/fonts/PlayfairDisplay.ttf';
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        $this->stageBand($im, $t, $brand, $en, $sans, true);
        $L = self::STG_BAND; $R = self::W - 64; $x = $L + 56;
        $footer = self::H - 60;
        $y = 64; $w = $R - $x; $h = $footer - 128 - $y;
        $scale = min($w / imagesx($photo), $h / imagesy($photo));
        $dw = (int) round(imagesx($photo) * $scale); $dh = (int) round(imagesy($photo) * $scale);
        $dx = $x + intdiv($w - $dw, 2); $dy = $y + intdiv($h - $dh, 2);
        imagecopyresampled($im, $photo, $dx, $dy, 0, 0, $dw, $dh, imagesx($photo), imagesy($photo));
        if (!empty($brand['credit'])) {
            imagefilledrectangle($im, $dx, $dy + $dh + 22, $dx + 30, $dy + $dh + 24, $acc);
            imagettftext($im, 15, 0, $dx + 42, $dy + $dh + 29, $ink, $sans, self::printable($brand['credit']));
        }
        $this->stageFooter($im, $brand, $x, $R, $footer, $ink, $acc, $sans, $serif);

        return $im;
    }

    /** Banda vertical de acento con el nombre del medio y el rótulo, escritos de abajo arriba. */
    private function stageBand(\GdImage $im, array $t, array $brand, bool $en, string $sans, bool $person = false): void
    {
        $B = self::STG_BAND;
        imagefilledrectangle($im, 0, 0, $B - 1, self::H, imagecolorallocate($im, ...self::rgb($t['accent'])));
        $light = imagecolorallocate($im, ...self::rgb($t['bg']));
        $soft = imagecolorallocatealpha($im, ...[...self::rgb($t['bg']), 45]);
        $name = mb_strtoupper(self::printable($person && ($brand['person'] ?? '') !== '' ? $brand['person'] : $brand['name']));
        $tag = mb_strtoupper(self::printable($t[$en ? 'tagline_en' : 'tagline_es']));
        // Nombres largos: letra algo menor para que quepan en la banda
        $nsize = 18;
        while ($nsize > 12 && $this->trackedWidth($name, $nsize, $sans, 8) > self::H - 64 - 120 - $this->trackedWidth($tag, 12, $sans, 5)) $nsize--;
        $xName = intdiv($B, 2) + 9;
        $this->tracked($im, $name, $nsize, $sans, 8, $xName, self::H - 64, $light, 90);
        $this->tracked($im, $tag, 12, $sans, 5, $xName, 64 + $this->trackedWidth($tag, 12, $sans, 5), $soft, 90);
    }

    private function stageFooter(\GdImage $im, array $brand, int $x, int $R, int $footer, int $ink, int $acc, string $sans, string $serif): void
    {
        imageline($im, $x, $footer - 60, $R, $footer - 60, imagecolorallocatealpha($im, 28, 26, 43, 95));
        imagettftext($im, 26, 0, $x, $footer, $ink, $serif, self::printable($brand['name']));
        $host = self::printable($brand['host']);
        $bx = imagettfbbox(16, 0, $sans, $host);
        imagettftext($im, 16, 0, $R - ($bx[2] - $bx[0]), $footer - 3, $acc, $sans, $host);
    }
    /**
     * «Cine»: franja clara arriba con el logotipo en sus colores (como la cabecera de la web) y rótulo/fecha,
     * cuerpo oscuro con nota vertical y filete junto a la foto, foto con marco fino dorado, titular en dos tonos
     * (tras los dos puntos, dorado) y pie con el dominio y el lema.
     */
    private const CIN_BAND = 150;

    private function cinCover(\GdImage $photo, string $headline, array $brand): \GdImage
    {
        $t = $brand['template'];
        $en = $brand['locale'] === 'en';
        $im = $this->canvas($t['bg']);
        $gold = imagecolorallocate($im, ...self::rgb($t['gold']));
        $ink = imagecolorallocate($im, ...self::rgb($t['ink']));
        $line = imagecolorallocatealpha($im, ...[...self::rgb($t['gold']), 70]);
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        $mono = dirname(__DIR__) . '/assets/fonts/DejaVuSansMono.ttf';
        $m = self::MARGIN;
        $this->cinHeader($im, $t, $brand, $en, $sans, $mono);

        // Nota vertical y filete al lado de la foto (como el lateral de la portada de la web)
        $px = $m + 64;
        $py = self::CIN_BAND + 58;
        $pw = self::W - $m - $px;
        $ph = 560;
        $side = mb_strtoupper(self::printable($t[$en ? 'side_en' : 'side_es']));
        $this->tracked($im, $side, 13, $mono, 5, $m + 10, $py + 8 + $this->trackedWidth($side, 13, $mono, 5), $gold, 90);
        imageline($im, $m + 40, $py, $m + 40, $py + $ph, $line);
        imagerectangle($im, $px - 10, $py - 10, $px + $pw + 10, $py + $ph + 10, $line);
        $this->cropTo($im, $photo, $px, $py, $pw, $ph, $brand['focus'] ?? [50.0, 50.0]);

        // Titular: antes de los dos puntos en claro, después en dorado
        $headline = self::printable($headline);
        $head = $headline;
        $tail = '';
        if (preg_match('/^(.{3,80}?):\s+(.+)$/u', $headline, $hm)) {
            $head = $hm[1] . ':';
            $tail = $hm[2];
        }
        $footer = self::H - 66;
        $top = $py + $ph + 64;
        $room = $footer - 76 - $top;
        $width = self::W - 2 * $m;
        for ($size = 50; $size >= 26; $size -= 2) {
            $lh = (int) round($size * 1.3);
            $a = $this->wrap($head, $sans, $size, $width);
            $b = $tail !== '' ? $this->wrap($tail, $sans, $size, $width) : [];
            if ((count($a) + count($b)) * $lh <= $room) {
                break;
            }
        }
        $y = $top + $size;
        foreach ($a as $l) {
            imagettftext($im, $size, 0, $m, $y, $ink, $sans, $l);
            $y += $lh;
        }
        foreach ($b as $l) {
            imagettftext($im, $size, 0, $m, $y, $gold, $sans, $l);
            $y += $lh;
        }
        $this->cinFooter($im, $t, $brand, $en, $footer, $ink, $gold, $line, $mono);

        return $im;
    }

    /** Resto del carrusel de «Cine»: la foto entera con el marco fino, la misma cabecera y el mismo pie. */
    private function cinPhoto(\GdImage $photo, array $brand): \GdImage
    {
        $t = $brand['template'];
        $en = $brand['locale'] === 'en';
        $im = $this->canvas($t['bg']);
        $gold = imagecolorallocate($im, ...self::rgb($t['gold']));
        $ink = imagecolorallocate($im, ...self::rgb($t['ink']));
        $line = imagecolorallocatealpha($im, ...[...self::rgb($t['gold']), 70]);
        $sans = dirname(__DIR__) . '/assets/fonts/Poppins-Medium.ttf';
        $mono = dirname(__DIR__) . '/assets/fonts/DejaVuSansMono.ttf';
        $m = self::MARGIN;
        $this->cinHeader($im, $t, $brand, $en, $sans, $mono);
        $footer = self::H - 66;
        $y = self::CIN_BAND + 58;
        $w = self::W - 2 * $m;
        $h = $footer - 76 - $y - 30;
        $scale = min($w / imagesx($photo), $h / imagesy($photo));
        $dw = (int) round(imagesx($photo) * $scale);
        $dh = (int) round(imagesy($photo) * $scale);
        $dx = $m + intdiv($w - $dw, 2);
        $dy = $y + intdiv($h - $dh, 2);
        imagerectangle($im, $dx - 10, $dy - 10, $dx + $dw + 10, $dy + $dh + 10, $line);
        imagecopyresampled($im, $photo, $dx, $dy, 0, 0, $dw, $dh, imagesx($photo), imagesy($photo));
        $this->cinFooter($im, $t, $brand, $en, $footer, $ink, $gold, $line, $mono);

        return $im;
    }

    /** Franja clara con el logotipo en sus colores (o el nombre) y, a la derecha, rótulo y fecha. */
    private function cinHeader(\GdImage $im, array $t, array $brand, bool $en, string $sans, string $mono): void
    {
        $m = self::MARGIN;
        $band = self::CIN_BAND;
        $light = ($t['light_band'] ?? '1') === '1';
        if ($light) {
            imagefilledrectangle($im, 0, 0, self::W, $band, imagecolorallocate($im, ...self::rgb($t['band'])));
            imagefilledrectangle($im, 0, $band, self::W, $band + 3, imagecolorallocate($im, ...self::rgb($t['gold'])));
            $bandInk = imagecolorallocate($im, ...self::rgb($t['band_ink']));
        } else {
            imageline($im, $m, $band, self::W - $m, $band, imagecolorallocatealpha($im, ...[...self::rgb($t['gold']), 70]));
            $bandInk = imagecolorallocate($im, ...self::rgb($t['gold']));
        }
        $logo = $brand['logo'] ? $this->open($brand['logo']) : null;
        if ($logo && !$light) {
            $logo = $this->lightenDarkInk($logo, self::rgb($t['ink']));
        }
        if ($logo) {
            $h = 76;
            $w = (int) round(imagesx($logo) * $h / imagesy($logo));
            if ($w > 470) {
                $w = 470;
                $h = (int) round(imagesy($logo) * $w / imagesx($logo));
            }
            imagecopyresampled($im, $logo, $m, intdiv($band - $h, 2), 0, 0, $w, $h, imagesx($logo), imagesy($logo));
        } else {
            $name = mb_strtoupper(self::printable($t['masthead'] !== '' ? $t['masthead'] : $brand['name']));
            $this->tracked($im, $name, 30, $sans, 6, $m, intdiv($band, 2) + 15, $bandInk, 0);
        }
        $kicker = mb_strtoupper(self::printable($t[$en ? 'kicker_en' : 'kicker_es']));
        $hasDate = $t['show_date'] === '1' && ($ts = strtotime($brand['date'])) !== false;
        $ky = $hasDate ? intdiv($band, 2) - 6 : intdiv($band, 2) + 7;
        $this->tracked($im, $kicker, 15, $mono, 5, self::W - $m - $this->trackedWidth($kicker, 15, $mono, 5), $ky, $bandInk, 0);
        if ($hasDate) {
            $d = date('d.m.Y', $ts);
            $this->tracked($im, $d, 14, $mono, 4, self::W - $m - $this->trackedWidth($d, 14, $mono, 4), $ky + 34, $bandInk, 0);
        }
    }

    /** Copia del logotipo con sus partes casi negras (letras oscuras) pasadas a un color claro; el resto, igual. */
    private function lightenDarkInk(\GdImage $logo, array $rgb): \GdImage
    {
        $w = imagesx($logo);
        $h = imagesy($logo);
        $out = imagecreatetruecolor($w, $h);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $c = imagecolorsforindex($logo, imagecolorat($logo, $x, $y));
                $max = max($c['red'], $c['green'], $c['blue']);
                $min = min($c['red'], $c['green'], $c['blue']);
                // Oscuro y sin color (gris/negro): se aclara; el dorado tiene saturación y se respeta
                if ($c['alpha'] < 120 && $max < 110 && $max - $min < 40) {
                    $k = $max / 110;                                   // conserva el antialias de los bordes
                    $r = (int) round($rgb[0] * (1 - $k * 0.15));
                    $g = (int) round($rgb[1] * (1 - $k * 0.15));
                    $b = (int) round($rgb[2] * (1 - $k * 0.15));
                    imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $r, $g, $b, $c['alpha']));
                } else {
                    imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $c['red'], $c['green'], $c['blue'], $c['alpha']));
                }
            }
        }

        return $out;
    }

    /** Pie: filete, dominio en dorado a la izquierda y lema a la derecha. */
    private function cinFooter(\GdImage $im, array $t, array $brand, bool $en, int $footer, int $ink, int $gold, int $line, string $mono): void
    {
        $m = self::MARGIN;
        imageline($im, $m, $footer - 44, self::W - $m, $footer - 44, $line);
        $host = mb_strtoupper(self::printable($brand['host']));
        $this->tracked($im, $host, 15, $mono, 4, $m, $footer, $gold, 0);
        $tag = mb_strtoupper(self::printable($t[$en ? 'tagline_en' : 'tagline_es']));
        if ($tag !== '') {
            $this->tracked($im, $tag, 15, $mono, 4, self::W - $m - $this->trackedWidth($tag, 15, $mono, 4), $footer, $ink, 0);
        }
    }
    /** Degradado vertical de un color entre dos alturas (alfa de GD: 0 opaco, 127 transparente). */
    private function gradient(\GdImage $im, int $y0, int $y1, int $a0, int $a1, array $rgb): void
    {
        $n = max(1, $y1 - $y0);
        for ($y = $y0; $y < $y1; $y++) {
            $a = (int) round($a0 + ($a1 - $a0) * ($y - $y0) / $n);
            imageline($im, 0, $y, self::W, $y, imagecolorallocatealpha($im, $rgb[0], $rgb[1], $rgb[2], max(0, min(127, $a))));
        }
    }

    /** Bloque de acento desplazado, sombra suave, marco claro y la foto dentro. */
    private function matFrame(\GdImage $im, \GdImage $photo, int $x, int $y, int $w, int $h, array $t, bool $crop, array $focus = [50.0, 50.0]): void
    {
        imagefilledrectangle($im, $x + 24, $y + 24, $x + $w + 24, $y + $h + 24, imagecolorallocatealpha($im, ...[...self::rgb($t['accent']), 18]));
        for ($i = 1; $i <= 12; $i++) {
            imagerectangle($im, $x - 4 + $i, $y + 6 + $i, $x + $w + 4 + $i, $y + $h + 6 + $i, imagecolorallocatealpha($im, 0, 0, 0, 124));
        }
        imagefilledrectangle($im, $x - 4, $y - 4, $x + $w + 4, $y + $h + 4, imagecolorallocate($im, ...self::rgb($t['frame'])));
        $b = 10;
        if ($crop) {
            $this->cropTo($im, $photo, $x + $b, $y + $b, $w - 2 * $b, $h - 2 * $b, $focus);
        } else {
            $this->fit($im, $photo, $x + $b, $y + $b, $w - 2 * $b, $h - 2 * $b);
        }
    }

    private function trackedWidth(string $s, int $size, string $font, int $track): int
    {
        $w = 0;
        foreach (mb_str_split($s) as $ch) {
            $box = imagettfbbox($size, 0, $font, $ch);
            $w += ($box[2] - $box[0]) + $track;
        }

        return max(0, $w - $track);
    }

    /** Texto con espaciado entre letras; $angle 90 lo escribe de abajo arriba empezando en ($x, $y). */
    private function tracked(\GdImage $im, string $s, int $size, string $font, int $track, int $x, int $y, int $color, int $angle): void
    {
        foreach (mb_str_split($s) as $ch) {
            imagettftext($im, $size, $angle, $x, $y, $color, $font, $ch);
            $box = imagettfbbox($size, 0, $font, $ch);
            $step = ($box[2] - $box[0]) + $track;
            $angle === 90 ? $y -= $step : $x += $step;
        }
    }

    private static function longDate(int $ts, bool $en): string
    {
        if ($en) {
            return date('F j, Y', $ts);
        }
        $months = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        return date('j', $ts) . ' de ' . $months[(int) date('n', $ts) - 1] . ' de ' . date('Y', $ts);
    }

    /** Pie: logotipo (o nombre) a la izquierda y dominio a la derecha. */
    private function signature(\GdImage $im, array $brand, int $baseline, int $ink, int $accent, string $sans, string $serif, int $left = self::MARGIN, int $right = self::MARGIN): void
    {
        $host = self::printable($brand['host']);
        $box = imagettfbbox(17, 0, $sans, $host);
        $hostWidth = $box[2] - $box[0];
        imagettftext($im, 17, 0, self::W - $right - $hostWidth, $baseline, $accent, $sans, $host);

        $max = self::W - $left - $right - $hostWidth - 40;
        $logo = $brand['logo'] ? $this->open($brand['logo']) : null;
        if ($logo) {
            $h = 64;
            $w = (int) round(imagesx($logo) * $h / imagesy($logo));
            if ($w > min($max, 420)) {
                $w = min($max, 420);
                $h = (int) round(imagesy($logo) * $w / imagesx($logo));
            }
            imagecopyresampled($im, $logo, $left, $baseline - (int) round($h * 0.72), 0, 0, $w, $h, imagesx($logo), imagesy($logo));

            return;
        }
        $name = self::printable($brand['name']);
        for ($size = 30; $size > 14; $size -= 2) {
            $box = imagettfbbox($size, 0, $serif, $name);
            if ($box[2] - $box[0] <= $max) {
                break;
            }
        }
        imagettftext($im, $size, 0, $left, $baseline, $ink, $serif, $name);
    }

    // ------------------------------------------------------------------ dibujo

    private function canvas(string $paper): \GdImage
    {
        $im = imagecreatetruecolor(self::W, self::H);
        imagealphablending($im, true);
        imagefill($im, 0, 0, imagecolorallocate($im, ...self::rgb($paper)));

        return $im;
    }

    /** Foto entera dentro de un hueco, centrada. */
    private function fit(\GdImage $im, \GdImage $src, int $x, int $y, int $w, int $h): void
    {
        $scale = min($w / imagesx($src), $h / imagesy($src));
        $dw = (int) round(imagesx($src) * $scale);
        $dh = (int) round(imagesy($src) * $scale);
        imagecopyresampled($im, $src, $x + intdiv($w - $dw, 2), $y + intdiv($h - $dh, 2), 0, 0, $dw, $dh, imagesx($src), imagesy($src));
    }

    /** Foto que llena el hueco (aquí solo se usa cuando ya tiene casi su misma proporción). */
    private function cropTo(\GdImage $im, \GdImage $src, int $x, int $y, int $w, int $h, array $focus = [50.0, 50.0]): void
    {
        $scale = max($w / imagesx($src), $h / imagesy($src));
        $cw = (int) round($w / $scale);
        $ch = (int) round($h / $scale);
        // Igual que object-position: 0% = pegado a la izquierda/arriba, 100% = a la derecha/abajo
        $sx = (int) round((imagesx($src) - $cw) * $focus[0] / 100);
        $sy = (int) round((imagesy($src) - $ch) * $focus[1] / 100);
        imagecopyresampled($im, $src, $x, $y, $sx, $sy, $w, $h, $cw, $ch);
    }

    /** ¿Las dos direcciones son la misma imagen de la biblioteca? (/media/p/…, con o sin ?size=). */
    private static function sameImage(string $a, string $b): bool
    {
        $key = static fn (string $u) => preg_replace('/\?.*$/', '', (string) parse_url($u, PHP_URL_PATH));

        return $a !== '' && $b !== '' && $key($a) === $key($b);
    }

    /** Foto entera; si no llena el hueco, detrás va ella misma ampliada y desenfocada. */
    private function fitWithBackdrop(\GdImage $im, \GdImage $src, int $x, int $y, int $w, int $h): void
    {
        $ratio = ($w / imagesx($src)) / ($h / imagesy($src));
        if (max($ratio, 1 / $ratio) < 1.12) {                    // casi la misma proporción: recorte mínimo
            $this->cropTo($im, $src, $x, $y, $w, $h);

            return;
        }
        // Se reduce y se amplía por pasos, desenfocando en cada uno, para que no se vean cuadros
        $back = imagecreatetruecolor(54, (int) round(54 * $h / $w));
        $this->cropTo($back, $src, 0, 0, imagesx($back), imagesy($back));
        imagefilter($back, IMG_FILTER_BRIGHTNESS, -30);
        foreach ([108, 270, 540] as $size) {
            $bigger = imagecreatetruecolor($size, (int) round($size * $h / $w));
            imagecopyresampled($bigger, $back, 0, 0, 0, 0, imagesx($bigger), imagesy($bigger), imagesx($back), imagesy($back));
            for ($i = 0; $i < 10; $i++) {
                imagefilter($bigger, IMG_FILTER_GAUSSIAN_BLUR);
            }
            $back = $bigger;
        }
        imagecopyresampled($im, $back, $x, $y, 0, 0, $w, $h, imagesx($back), imagesy($back));
        $this->fit($im, $src, $x, $y, $w, $h);
    }

    /** @return string[] */
    private function wrap(string $text, string $font, int $size, int $width): array
    {
        $lines = [];
        $line = '';
        foreach (preg_split('/\s+/u', trim($text)) ?: [] as $word) {
            $try = $line === '' ? $word : $line . ' ' . $word;
            $box = imagettfbbox($size, 0, $font, $try);
            if ($line !== '' && $box[2] - $box[0] > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $try;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }

    /** Quita lo que las tipografías no dibujan (emojis y símbolos). */
    private static function printable(string $s): string
    {
        return trim((string) preg_replace('/[\x{2190}-\x{2BFF}\x{E000}-\x{F8FF}\x{FE00}-\x{FE0F}\x{1F000}-\x{1FFFF}]/u', '', $s));
    }

    private function load(string $url, int $tenant): \GdImage
    {
        $file = $this->composer->localFile($url, $tenant);
        $im = $file ? $this->open($file) : null;
        if (!$im) {
            throw new \RuntimeException('No se pudo leer una de las imágenes del artículo.');
        }

        return $im;
    }

    private function open(string $file): ?\GdImage
    {
        $info = @getimagesize($file);
        if (!$info || $info[0] * $info[1] > 40_000_000) {
            return null;                                         // no es una imagen, o es demasiado grande para dibujarla
        }
        $im = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file),
            IMAGETYPE_PNG => @imagecreatefrompng($file),
            IMAGETYPE_WEBP => @imagecreatefromwebp($file),
            IMAGETYPE_GIF => @imagecreatefromgif($file),
            default => false,
        };
        if (!$im) {
            return null;
        }
        if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
            $turn = [3 => 180, 6 => -90, 8 => 90][(int) ((@exif_read_data($file))['Orientation'] ?? 0)] ?? 0;
            if ($turn) {
                $im = imagerotate($im, $turn, 0);
            }
        }
        if (!imageistruecolor($im)) {
            imagepalettetotruecolor($im);
        }

        return $im;
    }

    private function save(\GdImage $im): string
    {
        $folder = '/assets/social/' . gmdate('Y-m');
        $dir = APP_ROOT . '/public' . $folder;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('No se puede escribir en la carpeta de imágenes de redes.');
        }
        $name = bin2hex(random_bytes(16)) . '.jpg';
        imageinterlace($im, false);
        if (!imagejpeg($im, "$dir/$name", 88)) {
            throw new \RuntimeException('No se pudo guardar la imagen.');
        }

        return "$folder/$name";
    }

    /** Borra imágenes generadas que ya no usa ninguna publicación viva. */
    public static function cleanup(PDO $db, int $days = 30): int
    {
        $n = 0;
        foreach (glob(APP_ROOT . '/public/assets/social/*/*.jpg') ?: [] as $file) {
            if (filemtime($file) > time() - $days * 86400 || !preg_match('#/assets/social/\d{4}-\d{2}/[a-f0-9]{32}\.jpg$#', $file)) {
                continue;
            }
            $q = $db->prepare("SELECT 1 FROM social_posts WHERE status IN ('proposed','approved','publishing','failed','uncertain') AND slides LIKE ? LIMIT 1");
            $q->execute(['%' . basename($file) . '%']);
            if (!$q->fetchColumn() && @unlink($file)) {
                $n++;
            }
        }

        return $n;
    }
}
