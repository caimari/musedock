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
 *  - valid:   verificada por el servidor de licencias en los últimos 2 días y sin caducar.
 *  - grace:   (a) pasada de fecha pero el servidor de licencias la sigue dando por válida (su propio periodo de
 *             gracia, grace_days por licencia: manda el servidor); o (b) el servidor no contesta desde hace más de
 *             2 días: se sigue cargando hasta EXPIRY_GRACE_DAYS tras la fecha de caducidad y, como máximo,
 *             OFFLINE_GRACE_DAYS desde la última respuesta real. Una caída del servidor no apaga webs.
 *  - expired: el servidor dice que no vale (caducada fuera de gracia, anulada, suspendida), o no hay respuesta real
 *             del servidor en más de OFFLINE_GRACE_DAYS, o caducó hace más de EXPIRY_GRACE_DAYS sin poder verificar.
 *  - missing: no hay licencia guardada para el producto.
 *
 * La gracia no se puede reiniciar: se mide desde verified_at, que SOLO cambia cuando el servidor de licencias
 * contesta de verdad (valid o invalid). Un intento fallido o un servidor caído no lo tocan.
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

        // El servidor contestó que no vale (caducada fuera de su gracia, anulada, suspendida): manda el servidor.
        if (!empty($record['expired'])) {
            return ['state' => 'expired', 'reason' => 'El servidor de licencias indica que la licencia no es válida (caducada, anulada o suspendida).'];
        }

        $fresh = $now - $verified <= 2 * $day; // el servidor ha contestado hace poco
        if ($expires !== false && $now > $expires) {
            if ($fresh) {
                return ['state' => 'grace', 'reason' => 'Licencia pasada de fecha (' . date('Y-m-d', $expires) . ') pero el servidor de licencias aún la da por válida: renuévala.'];
            }
            if ($now <= $expires + self::EXPIRY_GRACE_DAYS * $day) {
                return ['state' => 'grace', 'reason' => 'Licencia caducada y el servidor de licencias no responde: quedan ' . max(0, (int) ceil(($expires + self::EXPIRY_GRACE_DAYS * $day - $now) / $day)) . ' día(s) de margen.'];
            }
            return ['state' => 'expired', 'reason' => 'La licencia caducó el ' . date('Y-m-d', $expires) . ' y no se ha podido verificar.'];
        }
        if (!$fresh) {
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
