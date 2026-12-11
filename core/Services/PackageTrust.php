<?php

namespace Screenart\Musedock\Services;

/**
 * Verificación de firmas Ed25519 de paquetes y respuestas de licencia (cadena de confianza de MuseDock).
 *
 * Cadena: raíz (clave MAESTRA, su parte pública va EN EL CÓDIGO del CMS: config/trust/roots.json)
 *         → «bundle» de confianza firmado por la raíz (qué claves de paquetes/respuestas valen, cuáles están revocadas)
 *         → manifiesto de paquete firmado por una clave de rol «package» / atestación de licencia por una «response».
 * El CMS NUNCA se fía de una clave que le dé el servidor si no viene respaldada por una raíz embebida.
 *
 * Formato de sobre: {"v":1,"type":"package|bundle|attest","kid":"<16 hex>","payload":"<base64>","sig":"<base64>"}
 * Lo firmado = "musedock-sign-v1\0" . type . "\0" . bytes_exactos_del_payload (separación de dominios; sin canonicalización).
 *
 * Política: «warn» (por defecto: firma presente e inválida → siempre rechazo; ausente → se admite con aviso) o
 * «enforce» (la fija el propio bundle firmado, campo enforce). Disponibilidad: nada de aquí apaga un módulo ya instalado.
 */
final class PackageTrust
{
    private const PREFIX = "musedock-sign-v1\0";
    private const SKEW = 300;

    /** @var array<string,string> kid => clave pública cruda (32 bytes) */
    private array $roots = [];
    private string $stateDir;
    /** @var callable */
    private $clock;

    /**
     * @param array<int,array{kid:string,pub:string}>|null $roots null = leer config/trust/roots.json
     */
    public function __construct(?array $roots = null, ?string $stateDir = null, ?callable $clock = null)
    {
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 2);
        if ($roots === null) {
            $roots = [];
            $f = $root . '/config/trust/roots.json';
            if (is_file($f)) {
                $j = json_decode((string) @file_get_contents($f), true);
                $roots = is_array($j['roots'] ?? null) ? $j['roots'] : [];
            }
        }
        foreach ($roots as $r) {
            $raw = base64_decode((string) ($r['pub'] ?? ''), true);
            if ($raw !== false && strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && self::kidOf($raw) === ($r['kid'] ?? '')) {
                $this->roots[$r['kid']] = $raw;
            }
        }
        $this->stateDir = $stateDir ?? ($root . '/storage/trust');
        $this->clock = $clock ?? static fn(): int => time();
    }

    public static function kidOf(string $pubRaw): string
    {
        return substr(hash('sha256', $pubRaw), 0, 16);
    }

    public function hasRoots(): bool
    {
        return $this->roots !== [];
    }

    private function now(): int
    {
        return (int) ($this->clock)();
    }

    /** @return array{ok:bool,code?:string,payload?:array,kid?:string} */
    private function open(string|array|null $env, string $type, string $pubRaw): array
    {
        if (is_string($env)) {
            $env = json_decode($env, true);
        }
        if (!is_array($env) || ($env['v'] ?? null) !== 1 || ($env['type'] ?? null) !== $type
            || !is_string($env['payload'] ?? null) || !is_string($env['sig'] ?? null)) {
            return ['ok' => false, 'code' => 'malformed'];
        }
        $payload = base64_decode($env['payload'], true);
        $sig = base64_decode($env['sig'], true);
        if ($payload === false || $sig === false || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return ['ok' => false, 'code' => 'malformed'];
        }
        if (!sodium_crypto_sign_verify_detached($sig, self::PREFIX . $type . "\0" . $payload, $pubRaw)) {
            return ['ok' => false, 'code' => 'bad_signature'];
        }
        $data = json_decode($payload, true);
        if (!is_array($data)) {
            return ['ok' => false, 'code' => 'malformed'];
        }
        return ['ok' => true, 'payload' => $data, 'kid' => (string) ($env['kid'] ?? '')];
    }

    // ---------------------------------------------------------------- bundle

    /**
     * Valida un bundle recibido (firmado por una raíz embebida, vigente, serie no inferior a la guardada) y, si es
     * mejor que el guardado, lo guarda. Un bundle con serie MENOR se rechaza (anti-retroceso).
     * @return array{ok:bool,code?:string,bundle?:array}
     */
    public function acceptBundle(string|array $env): array
    {
        if (!$this->roots) {
            return ['ok' => false, 'code' => 'no_roots'];
        }
        $arr = is_string($env) ? json_decode($env, true) : $env;
        $kid = is_array($arr) ? (string) ($arr['kid'] ?? '') : '';
        if (!isset($this->roots[$kid])) {
            return ['ok' => false, 'code' => 'unknown_root'];
        }
        $r = $this->open($arr, 'bundle', $this->roots[$kid]);
        if (!$r['ok']) {
            return ['ok' => false, 'code' => $r['code'] === 'bad_signature' ? 'bad_bundle_signature' : $r['code']];
        }
        $b = $r['payload'];
        if (!isset($b['serial'], $b['issued'], $b['expires']) || !is_array($b['keys'] ?? null)) {
            return ['ok' => false, 'code' => 'malformed'];
        }
        if ((int) $b['issued'] > $this->now() + self::SKEW) {
            return ['ok' => false, 'code' => 'bundle_not_yet_valid'];
        }
        if ((int) $b['expires'] < $this->now()) {
            return ['ok' => false, 'code' => 'bundle_expired'];
        }
        $cur = $this->storedBundle();
        if ($cur !== null && (int) $b['serial'] < (int) $cur['serial']) {
            return ['ok' => false, 'code' => 'bundle_rollback'];
        }
        if ($cur === null || (int) $b['serial'] > (int) $cur['serial']) {
            if (!$this->writeState('bundle.json', json_encode($arr, JSON_UNESCAPED_SLASHES))) {
                return ['ok' => false, 'code' => 'state_not_writable'];
            }
        }
        return ['ok' => true, 'bundle' => $b];
    }

    /** Bundle guardado, re-verificado en cada lectura (el fichero local no se puede manipular). Puede estar caducado. */
    public function storedBundle(): ?array
    {
        $raw = @file_get_contents($this->stateDir . '/bundle.json');
        if ($raw === false) {
            return null;
        }
        $arr = json_decode($raw, true);
        $kid = is_array($arr) ? (string) ($arr['kid'] ?? '') : '';
        if (!isset($this->roots[$kid])) {
            return null;
        }
        $r = $this->open($arr, 'bundle', $this->roots[$kid]);
        return $r['ok'] ? $r['payload'] : null;
    }

    /** 'enforce' si el bundle vigente lo exige; si no, 'warn'. Fichero storage/trust/policy con «off» desactiva (emergencia). */
    public function policy(): string
    {
        $o = trim((string) @file_get_contents($this->stateDir . '/policy'));
        $b = $this->storedBundle();
        if ($b !== null && !empty($b['enforce']) && (int) $b['expires'] >= $this->now()) {
            return 'enforce';
        }
        return $o === 'off' ? 'off' : 'warn';
    }

    /** @return array{ok:bool,code?:string,key?:array} */
    private function keyFor(string $kid, string $role): array
    {
        $b = $this->storedBundle();
        if ($b === null) {
            return ['ok' => false, 'code' => 'no_bundle'];
        }
        if ((int) $b['expires'] < $this->now()) {
            return ['ok' => false, 'code' => 'bundle_expired'];
        }
        if (in_array($kid, $b['revoked'] ?? [], true)) {
            return ['ok' => false, 'code' => 'key_revoked'];
        }
        foreach ($b['keys'] as $k) {
            if (($k['kid'] ?? null) !== $kid) {
                continue;
            }
            if (($k['role'] ?? null) !== $role) {
                return ['ok' => false, 'code' => 'wrong_role'];
            }
            $nb = $k['not_before'] ?? null;
            $na = $k['not_after'] ?? null;
            if (($nb !== null && $this->now() < (int) $nb - self::SKEW) || ($na !== null && $this->now() > (int) $na)) {
                return ['ok' => false, 'code' => 'key_out_of_window'];
            }
            $raw = base64_decode((string) ($k['pub'] ?? ''), true);
            if ($raw === false || strlen($raw) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || self::kidOf($raw) !== $kid) {
                return ['ok' => false, 'code' => 'malformed'];
            }
            return ['ok' => true, 'key' => $k + ['raw' => $raw]];
        }
        return ['ok' => false, 'code' => 'unknown_key'];
    }

    // ---------------------------------------------------------------- paquete

    /**
     * Verifica el manifiesto firmado de un paquete: firma de una clave «package» vigente y no revocada, y que dice
     * exactamente el producto/versión pedidos, con min_cms ≤ versión del CMS.
     * @return array{ok:bool,code?:string,payload?:array}
     */
    public function verifyPackage(string|array|null $env, string $product, string $version, string $cmsVersion): array
    {
        $arr = is_string($env) ? json_decode($env, true) : $env;
        if (!is_array($arr)) {
            return ['ok' => false, 'code' => 'unsigned'];
        }
        $k = $this->keyFor((string) ($arr['kid'] ?? ''), 'package');
        if (!$k['ok']) {
            return $k;
        }
        $r = $this->open($arr, 'package', $k['key']['raw']);
        if (!$r['ok']) {
            return $r;
        }
        $p = $r['payload'];
        if (($p['product'] ?? null) !== $product) {
            return ['ok' => false, 'code' => 'product_mismatch'];
        }
        if (($p['version'] ?? null) !== $version) {
            return ['ok' => false, 'code' => 'version_mismatch'];
        }
        if (!preg_match('/^[a-f0-9]{64}$/', (string) ($p['sha256'] ?? '')) || !is_int($p['size'] ?? null) || $p['size'] < 1) {
            return ['ok' => false, 'code' => 'malformed'];
        }
        if (version_compare((string) ($p['min_cms'] ?? '0'), $cmsVersion, '>')) {
            return ['ok' => false, 'code' => 'cms_too_old'];
        }
        return ['ok' => true, 'payload' => $p];
    }

    /** Comprueba el fichero descargado contra lo firmado. */
    public static function verifyFile(array $payload, string $file): array
    {
        clearstatcache(true, $file);
        if (!is_file($file)) {
            return ['ok' => false, 'code' => 'no_file'];
        }
        if (filesize($file) !== (int) $payload['size']) {
            return ['ok' => false, 'code' => 'size_mismatch'];
        }
        if (!hash_equals((string) $payload['sha256'], hash_file('sha256', $file))) {
            return ['ok' => false, 'code' => 'hash_mismatch'];
        }
        return ['ok' => true];
    }

    /**
     * Anti-retroceso: no se instala una versión menor que la instalada salvo orden explícita.
     */
    public static function allowsVersion(?string $installed, string $candidate, bool $allowDowngrade = false): bool
    {
        return $allowDowngrade || $installed === null || version_compare($candidate, $installed, '>=');
    }

    // ---------------------------------------------------------------- atestación de licencia

    /**
     * Verifica una respuesta de licencia firmada (clave «response»). Debe repetir lo que se preguntó: producto, dominio,
     * hash de la clave de licencia y nonce de ESTA petición; emitida hace poco y no anterior a la última aceptada.
     * @param array{product:string,domain:string,key_hash:string,nonce:string} $expect
     * @return array{ok:bool,code?:string,payload?:array}
     */
    public function verifyAttestation(string|array|null $env, array $expect, int $maxAge = 600): array
    {
        $arr = is_string($env) ? json_decode($env, true) : $env;
        if (!is_array($arr)) {
            return ['ok' => false, 'code' => 'unsigned'];
        }
        $k = $this->keyFor((string) ($arr['kid'] ?? ''), 'response');
        if (!$k['ok']) {
            return $k;
        }
        $r = $this->open($arr, 'attest', $k['key']['raw']);
        if (!$r['ok']) {
            return $r;
        }
        $p = $r['payload'];
        foreach (['product', 'domain', 'key_hash', 'nonce'] as $f) {
            if (!is_string($p[$f] ?? null) || !hash_equals($expect[$f], $p[$f])) {
                return ['ok' => false, 'code' => $f === 'nonce' ? 'replayed' : $f . '_mismatch'];
            }
        }
        $iat = (int) ($p['issued_at'] ?? 0);
        if ($iat > $this->now() + self::SKEW || $iat < $this->now() - $maxAge) {
            return ['ok' => false, 'code' => 'stale'];
        }
        $last = $this->lastAttested($expect['product']);
        if ($iat < $last) {
            return ['ok' => false, 'code' => 'older_than_last'];
        }
        $this->writeState('attest-' . preg_replace('/[^a-z0-9-]/', '', $expect['product']) . '.txt', (string) $iat);
        return ['ok' => true, 'payload' => $p];
    }

    private function lastAttested(string $product): int
    {
        return (int) @file_get_contents($this->stateDir . '/attest-' . preg_replace('/[^a-z0-9-]/', '', $product) . '.txt');
    }

    private function writeState(string $name, string $data): bool
    {
        if (!is_dir($this->stateDir) && !@mkdir($this->stateDir, 0750, true) && !is_dir($this->stateDir)) {
            return false;
        }
        $tmp = $this->stateDir . '/.' . $name . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $data, LOCK_EX) === false) {
            return false;
        }
        return @rename($tmp, $this->stateDir . '/' . $name);
    }
}
