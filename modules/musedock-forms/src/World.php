<?php
namespace MuseDockForms;
/**
 * Todos los países e idiomas del mundo, sin depender de los idiomas del sitio. Se guarda el código (ES, ca) y cada
 * persona ve el nombre en su idioma. data/world.json: ISO 3166 / ISO 639 con nombres en es, en, fr, de, it, pt y ca.
 */
final class World
{
    /** Tipos de pregunta con lista propia. */
    public const TYPES=['country'=>'countries','languages'=>'languages'];
    private static ?array $data=null;
    public static function locale(): string { $l=function_exists('detectLanguage')?detectLanguage():'es';return is_string($l)?$l:'es'; }
    /** @return array<string,string> código => nombre, por orden alfabético. Idiomas sin nombres propios: inglés. */
    public static function names(string $type,?string $locale=null): array {
        self::$data??=json_decode((string)file_get_contents(dirname(__DIR__).'/data/world.json'),true)?:[];
        $lists=self::$data[self::TYPES[$type]??'']??[];return $lists[$locale??self::locale()]??$lists['en']??[];
    }
    /** Código a partir del código o del nombre en cualquiera de los idiomas («España», «spain», «es» → ES). Vacío si no existe. */
    public static function code(string $type,string $text): string {
        $text=trim($text);if($text==='')return '';
        foreach(array_keys(self::names($type,'en')) as $code)if(strcasecmp((string)$code,$text)===0)return (string)$code;
        $plain=static fn(string $s)=>function_exists('transliterator_transliterate')?(string)transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()',$s):mb_strtolower($s);
        $wanted=$plain($text);
        foreach(self::$data[self::TYPES[$type]??'']??[] as $names)foreach($names as $code=>$name)if($plain($name)===$wanted)return (string)$code;
        return '';
    }
    /** Respuesta lista para leer. Lo que no sea de estos tipos, o un valor antiguo sin código, sale tal cual. */
    public static function text(string $type,$value,?string $locale=null) {
        if(!isset(self::TYPES[$type]))return $value;
        $names=self::names($type,$locale);
        return is_array($value)?array_map(static fn($v)=>is_scalar($v)?($names[$v]??(string)$v):'',$value):(is_scalar($value)?($names[$value]??(string)$value):'');
    }
}
