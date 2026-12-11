<?php

namespace Screenart\Musedock;

/**
 * Resolución central de las carpetas de módulos: públicos (modules/, dentro del CMS) y privados
 * (PRIVATE_MODULES_PATH, repositorio aparte para módulos comerciales).
 *
 * Reglas (deterministas, sin sustituciones silenciosas):
 *  - Orden: primero los públicos, después los privados; dentro de cada raíz, orden alfabético (el de glob).
 *  - Un slug que existe en las dos raíces se carga UNA sola vez: gana el público. El privado repetido se
 *    ignora y queda anotado (Logger + error_log) y disponible en duplicates(). Nunca se cargan los dos
 *    (doble carga = clases declaradas dos veces).
 *  - Una carpeta privada solo cuenta si tiene module.json y su nombre no empieza por «.» ni «_»
 *    (así una carpeta de preparación como _staging nunca se toma por un módulo).
 *  - Sin PRIVATE_MODULES_PATH (o sin carpeta) el resultado es exactamente el de siempre: solo modules/.
 *
 * Todos los componentes que necesiten «dónde está el módulo X» deben preguntar aquí, no escribir modules/X.
 */
final class ModulePaths
{
    /** @var array<string, array{path: string, origin: string}>|null */
    private static ?array $all = null;
    /** @var array<string, array{used: string, ignored: string[]}> */
    private static array $duplicates = [];

    public static function publicRoot(): string
    {
        return APP_ROOT . '/modules';
    }

    /** Carpeta de módulos privados configurada y existente, o null. */
    public static function privateRoot(): ?string
    {
        $configured = defined('PRIVATE_MODULES_PATH') ? PRIVATE_MODULES_PATH : ($_ENV['PRIVATE_MODULES_PATH'] ?? null);
        if (!is_string($configured) || trim($configured) === '') {
            return null;
        }
        $real = realpath(rtrim($configured, '/'));
        if ($real === false || !is_dir($real)) {
            return null;
        }
        $public = realpath(self::publicRoot());
        return ($public !== false && $real === $public) ? null : $real;
    }

    /** Raíces en orden de prioridad. @return array<int, array{dir: string, origin: string}> */
    public static function roots(): array
    {
        $roots = [['dir' => self::publicRoot(), 'origin' => 'public']];
        $private = self::privateRoot();
        if ($private !== null) {
            $roots[] = ['dir' => $private, 'origin' => 'private'];
        }
        return $roots;
    }

    /** Todos los módulos, uno por slug (carpeta). @return array<string, array{path: string, origin: string}> */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        $all = [];
        self::$duplicates = [];
        foreach (self::roots() as $root) {
            if (!is_dir($root['dir'])) {
                continue;
            }
            foreach (glob($root['dir'] . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
                $slug = basename($dir);
                if ($root['origin'] === 'private' && ($slug[0] === '_' || $slug[0] === '.' || !is_file($dir . '/module.json'))) {
                    continue;
                }
                if (isset($all[$slug])) {
                    self::$duplicates[$slug]['used'] = $all[$slug]['path'];
                    self::$duplicates[$slug]['ignored'][] = $dir;
                    continue;
                }
                $all[$slug] = ['path' => $dir, 'origin' => $root['origin']];
            }
        }
        foreach (self::$duplicates as $slug => $d) {
            $msg = "ModulePaths: el módulo «{$slug}» existe en más de una carpeta; se usa {$d['used']} y se ignora " . implode(', ', $d['ignored']);
            error_log($msg);
            try {
                Logger::warning($msg);
            } catch (\Throwable $e) {
            }
        }
        return self::$all = $all;
    }

    /** Carpeta del módulo, o null si no existe. El slug se valida (nada de rutas). */
    public static function path(string $slug): ?string
    {
        if ($slug === '' || !preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/D', $slug) || str_contains($slug, '..')) {
            return null;
        }
        return self::all()[$slug]['path'] ?? null;
    }

    /** 'public', 'private' o null. */
    public static function origin(string $slug): ?string
    {
        return self::path($slug) === null ? null : (self::all()[$slug]['origin'] ?? null);
    }

    public static function isPrivate(string $slug): bool
    {
        return self::origin($slug) === 'private';
    }

    /** Slugs presentes en más de una raíz: ['usado' => ruta, 'ignored' => [rutas]]. */
    public static function duplicates(): array
    {
        self::all();
        return self::$duplicates;
    }

    /** Para pruebas y tras instalar/borrar un módulo. */
    public static function reset(): void
    {
        self::$all = null;
        self::$duplicates = [];
    }
}
