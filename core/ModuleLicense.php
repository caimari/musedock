<?php

namespace Screenart\Musedock;

use Screenart\Musedock\Services\LicenseClient;

/**
 * Licencia de un módulo comercial (privado). Decide si el módulo puede CARGARSE; nunca borra ni toca nada.
 *
 * Un módulo pide licencia en su module.json:
 *   "license": { "required": true, "product": "slug-del-producto-en-el-servidor-de-licencias" }
 * Sin ese bloque (todos los módulos públicos actuales) allows() es siempre true y no se lee ningún fichero.
 *
 * Estados (evaluate): valid · grace · expired · missing. Cargan valid y grace.
 *  - valid:   verificada por el servidor de licencias y sin caducar.
 *  - grace:   caducó hace pocos días (EXPIRY_GRACE_DAYS: tiempo para renovar) o el servidor de licencias no
 *             contesta desde hace poco (OFFLINE_GRACE_DAYS: una caída del servidor de licencias no apaga webs).
 *  - expired: caducada fuera de la gracia, anulada por el servidor, o sin ninguna verificación en mucho tiempo.
 *  - missing: no hay licencia guardada para el producto.
 *
 * Un módulo sin licencia válida queda DORMIDO: no se cargan sus rutas, helpers ni bootstrap (ni sus herramientas
 * MCP). Sus tablas, ajustes, cuentas conectadas y datos no se tocan, y al renovar la licencia vuelve solo.
 * La comprobación solo lee el fichero local de licencias; la red la usa únicamente el cron de verificación.
 */
final class ModuleLicense
{
    public const EXPIRY_GRACE_DAYS = 7;
    public const OFFLINE_GRACE_DAYS = 30;

    /** @var array<string, array{state: string, reason: string}> */
    private static array $cache = [];

    /** Requisito de licencia del módulo (de su module.json), o null si no pide licencia. @return array{product: string}|null */
    public static function requirement(string $slug): ?array
    {
        $dir = ModulePaths::path($slug);
        if ($dir === null || !is_file($dir . '/module.json')) {
            return null;
        }
        $meta = json_decode((string) file_get_contents($dir . '/module.json'), true);
        $lic = is_array($meta) ? ($meta['license'] ?? null) : null;
        if (!is_array($lic) || empty($lic['required'])) {
            return null;
        }
        $product = trim((string) ($lic['product'] ?? $slug));
        return ['product' => $product !== '' ? $product : $slug];
    }

    /**
     * Función pura: estado de un registro de licencia guardado. $now = marca de tiempo actual.
     * @param array<string, mixed>|null $record
     * @return array{state: string, reason: string}
     */
    public static function evaluate(?array $record, int $now): array
    {
        if ($record === null || $record === []) {
            return ['state' => 'missing', 'reason' => 'No hay licencia guardada para este producto.'];
        }
        $day = 86400;
        $verified = isset($record['verified_at']) ? strtotime((string) $record['verified_at']) : false;
        $expires = isset($record['expires']) && $record['expires'] !== '' && $record['expires'] !== null ? strtotime((string) $record['expires']) : false;

        // Sin ninguna respuesta del servidor de licencias en mucho tiempo: no se puede seguir fiando del registro.
        if ($verified === false || $now - $verified > self::OFFLINE_GRACE_DAYS * $day) {
            return ['state' => 'expired', 'reason' => 'La licencia no se ha podido verificar en más de ' . self::OFFLINE_GRACE_DAYS . ' días.'];
        }

        $invalid = !empty($record['expired']);
        if ($expires !== false && $now > $expires) {
            if ($now <= $expires + self::EXPIRY_GRACE_DAYS * $day) {
                return ['state' => 'grace', 'reason' => 'Licencia caducada: quedan ' . max(0, (int) ceil(($expires + self::EXPIRY_GRACE_DAYS * $day - $now) / $day)) . ' día(s) de gracia para renovarla.'];
            }
            return ['state' => 'expired', 'reason' => 'La licencia caducó el ' . date('Y-m-d', $expires) . '.'];
        }
        if ($invalid) {
            return ['state' => 'expired', 'reason' => 'El servidor de licencias indica que la licencia no es válida.'];
        }
        // El servidor no contesta desde hace unos días (verified_at antiguo pero dentro de la gracia).
        if ($now - $verified > 2 * $day) {
            return ['state' => 'grace', 'reason' => 'Licencia válida; el servidor de licencias no responde desde hace ' . (int) floor(($now - $verified) / $day) . ' día(s).'];
        }
        return ['state' => 'valid', 'reason' => 'Licencia verificada.'];
    }

    /** Estado actual del módulo ('valid' si no pide licencia). @return array{state: string, reason: string} */
    public static function state(string $slug): array
    {
        if (isset(self::$cache[$slug])) {
            return self::$cache[$slug];
        }
        $req = self::requirement($slug);
        if ($req === null) {
            return self::$cache[$slug] = ['state' => 'valid', 'reason' => 'El módulo no requiere licencia.'];
        }
        $record = null;
        try {
            $record = LicenseClient::findLicenseByProduct($req['product']);
        } catch (\Throwable $e) {
            $record = null;
        }
        return self::$cache[$slug] = self::evaluate($record, time());
    }

    /** ¿Puede cargarse el módulo? */
    public static function allows(string $slug): bool
    {
        return in_array(self::state($slug)['state'], ['valid', 'grace'], true);
    }

    public static function reset(): void
    {
        self::$cache = [];
    }
}
