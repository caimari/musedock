<?php
namespace Screenart\Musedock\Services;

/**
 * Créditos y derechos que una fotografía trae incrustados (IPTC y XMP).
 * Se leen del archivo recibido ANTES de optimizarlo (al recomprimir se pierden) y solo sirven para PROPONER
 * al editor los campos de crédito: nunca se publican sin que alguien los acepte.
 */
final class ImageMeta
{
    /**
     * @return array{author:?string,holder:?string,license:?string,caption:?string,source:?string,credit_line:?string}
     */
    public static function embeddedCredits(string $file): array
    {
        $out = ['author' => null, 'holder' => null, 'license' => null, 'caption' => null, 'source' => null, 'credit_line' => null];
        if (!is_file($file)) return $out;

        // IPTC (JPEG)
        $info = [];
        if (@getimagesize($file, $info) && !empty($info['APP13']) && function_exists('iptcparse')) {
            $iptc = @iptcparse($info['APP13']) ?: [];
            $get = static fn (string $key): ?string => isset($iptc[$key][0]) ? self::clean((string) $iptc[$key][0], $key === '2#120' ? 500 : 250) : null;
            $out['author'] = $get('2#080');
            $out['holder'] = $get('2#116');
            $out['credit_line'] = $get('2#110');
            $out['source'] = $get('2#115');
            $out['caption'] = $get('2#120');
        }

        // XMP (JPEG, PNG, WebP): lo que falte de IPTC
        $head = @file_get_contents($file, false, null, 0, 1048576);
        if ($head !== false) {
            $from = strpos($head, '<x:xmpmeta');
            $to = $from === false ? false : strpos($head, '</x:xmpmeta>', $from);
            if ($from !== false && $to !== false) {
                $xmp = substr($head, $from, $to - $from + 12);
                $out = self::mergeXmp($out, $xmp);
            }
        }
        // Si no hay titular pero sí línea de crédito o autor, no se inventa: se deja vacío.
        return $out;
    }

    /** @param array<string,?string> $out */
    private static function mergeXmp(array $out, string $xmp): array
    {
        if (stripos($xmp, '<!DOCTYPE') !== false || stripos($xmp, '<!ENTITY') !== false) return $out;
        $doc = new \DOMDocument();
        if (!@$doc->loadXML($xmp, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) return $out;
        $xp = new \DOMXPath($doc);
        $ns = ['rdf' => 'http://www.w3.org/1999/02/22-rdf-syntax-ns#', 'dc' => 'http://purl.org/dc/elements/1.1/',
            'photoshop' => 'http://ns.adobe.com/photoshop/1.0/', 'xmpRights' => 'http://ns.adobe.com/xap/1.0/rights/'];
        foreach ($ns as $prefix => $uri) $xp->registerNamespace($prefix, $uri);
        $first = static function (string $query, int $max = 250) use ($xp): ?string {
            $nodes = @$xp->query($query);
            if (!$nodes || $nodes->length === 0) return null;
            $value = self::clean($nodes->item(0)->textContent, $max);
            return $value === '' ? null : $value;
        };
        $out['author'] ??= $first('//dc:creator//rdf:li') ?? $first('//dc:creator');
        $out['holder'] ??= $first('//dc:rights//rdf:li') ?? $first('//dc:rights');
        $out['credit_line'] ??= $first('//photoshop:Credit') ?? $first('//@photoshop:Credit');
        $out['source'] ??= $first('//photoshop:Source') ?? $first('//@photoshop:Source');
        $out['license'] ??= $first('//xmpRights:UsageTerms//rdf:li') ?? $first('//xmpRights:WebStatement');
        $out['caption'] ??= $first('//dc:description//rdf:li', 500);
        return $out;
    }

    /** Texto plano: UTF-8 válido, sin controles ni etiquetas, recortado. */
    public static function clean(string $value, int $max = 250): string
    {
        if (!mb_check_encoding($value, 'UTF-8')) $value = (string) mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
        $value = preg_replace('/[\x00-\x1f\x7f]+/u', ' ', strip_tags($value)) ?? '';
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value) ?? ''), 0, $max);
    }
}
