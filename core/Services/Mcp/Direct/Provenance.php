<?php
namespace Screenart\Musedock\Services\Mcp\Direct;

use RuntimeException;

/**
 * Origen editorial e idempotencia (parámetros OPCIONALES de create_draft, create_post y upload_image).
 *
 * - origin {system, message_id, attachment_index, sha256[, conversation_id, received_at]}: de dónde sale el
 *   artículo o la imagen (p. ej. un correo de MuseRelay). En las imágenes queda guardado en la propia imagen; en los
 *   borradores queda en el registro de la solicitud (y en su resultado), porque la tabla de artículos no tiene un
 *   campo para ello.
 * - idempotency_key: repetir la misma petición no crea otra cosa: devuelve la solicitud ya registrada. Sin clave, si
 *   hay origin.message_id se usa el origen como clave.
 * Sin estos parámetros nada cambia para los clientes actuales.
 */
final class Provenance
{
    public static function props(): array
    {
        return [
            'idempotency_key' => ['type' => 'string', 'minLength' => 8, 'maxLength' => 128,
                'description' => 'Opcional. Clave estable de esta operación: si se repite (reintento o fallo a medias), no se crea otra; devuelve la solicitud ya registrada. Para otra operación usa otra clave.'],
            'origin' => ['type' => 'object',
                'description' => 'Opcional. Origen editorial: {system:"muserelay", message_id, attachment_index, sha256}. Sirve para trazabilidad y para no duplicar; sin idempotency_key se usa como clave.',
                'properties' => [
                    'system' => ['type' => 'string', 'maxLength' => 40],
                    'message_id' => ['type' => 'string', 'maxLength' => 200],
                    'attachment_index' => ['type' => 'integer', 'minimum' => 0],
                    'sha256' => ['type' => 'string', 'maxLength' => 64],
                    'conversation_id' => ['type' => 'string', 'maxLength' => 200],
                    'received_at' => ['type' => 'string', 'maxLength' => 40],
                ]],
        ];
    }

    /** Origen validado y normalizado, o null si no se indicó. */
    public static function origin(mixed $o): ?array
    {
        if ($o === null || $o === []) return null;
        if (!is_array($o) || array_is_list($o)) throw new RuntimeException('origin debe ser un objeto {system, message_id, attachment_index, sha256}.');
        $allowed = ['system', 'message_id', 'attachment_index', 'sha256', 'conversation_id', 'received_at'];
        if (array_diff(array_keys($o), $allowed)) throw new RuntimeException('origin solo admite: ' . implode(', ', $allowed) . '.');
        $out = [];
        $system = $o['system'] ?? null;
        if (!is_string($system) || !preg_match('/^[a-z0-9][a-z0-9._-]{1,39}$/D', $system)) throw new RuntimeException('origin.system es obligatorio (minúsculas, p. ej. muserelay).');
        $out['system'] = $system;
        foreach (['message_id', 'conversation_id'] as $k) {
            if (!isset($o[$k])) continue;
            if (!is_string($o[$k]) || $o[$k] === '' || mb_strlen($o[$k]) > 200 || preg_match('/[\x00-\x1f\x7f]/u', $o[$k])) throw new RuntimeException("origin.$k no es válido.");
            $out[$k] = $o[$k];
        }
        if (isset($o['attachment_index'])) {
            if (!is_int($o['attachment_index']) || $o['attachment_index'] < 0 || $o['attachment_index'] > 100000) throw new RuntimeException('origin.attachment_index debe ser un entero positivo.');
            $out['attachment_index'] = $o['attachment_index'];
        }
        if (isset($o['sha256'])) {
            if (!is_string($o['sha256']) || !preg_match('/^[a-fA-F0-9]{64}$/D', $o['sha256'])) throw new RuntimeException('origin.sha256 debe tener 64 caracteres hexadecimales.');
            $out['sha256'] = strtolower($o['sha256']);
        }
        if (isset($o['received_at'])) {
            if (!is_string($o['received_at']) || strlen($o['received_at']) > 40 || strtotime($o['received_at']) === false) throw new RuntimeException('origin.received_at no es una fecha válida.');
            $out['received_at'] = $o['received_at'];
        }
        return $out;
    }

    /** Clave efectiva de idempotencia de una petición, o null si no hay ni clave ni origen con mensaje. */
    public static function key(string $tool, array $args): ?string
    {
        if (isset($args['idempotency_key']) && is_string($args['idempotency_key']) && strlen($args['idempotency_key']) >= 8) return 'k:' . $args['idempotency_key'];
        $o = self::origin($args['origin'] ?? null);
        if ($o && isset($o['message_id'])) return 'o:' . hash('sha256', json_encode([$tool, (int) ($args['site_id'] ?? 0), $o]));
        return null;
    }
}
