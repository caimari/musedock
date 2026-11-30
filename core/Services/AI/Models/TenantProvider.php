<?php

namespace Screenart\Musedock\Services\AI\Models;

use Screenart\Musedock\Database;
use Screenart\Musedock\Security\SettingSecret;

class TenantProvider
{
    /**
     * Auditoría 2026-11-30: la API key del tenant se guarda cifrada (AES-256-GCM, SettingSecret).
     * La columna ai_tenant_providers.api_key es VARCHAR(255) y una clave larga cifrada no cabe
     * (p. ej. las sk-proj de OpenAI): en ese caso el cifrado va a tenant_settings (TEXT) y la columna
     * guarda solo la marca OVERFLOW_MARK. Las claves antiguas en claro se siguen leyendo tal cual.
     */
    private const SECRET_CONTEXT = 'ai-tenant-key';
    private const OVERFLOW_MARK = 'sec1:@tenant_settings';
    private const OVERFLOW_SETTING = 'ai_tenant_provider_api_key';
    private const COLUMN_MAX = 255;

    /**
     * Obtener el proveedor activo de un tenant (si tiene key propia).
     * Devuelve la api_key ya descifrada: solo para uso interno, nunca para pintarla en una vista.
     */
    public static function getForTenant(int $tenantId): ?array
    {
        $result = Database::query(
            "SELECT * FROM ai_tenant_providers WHERE tenant_id = :tid AND active = true LIMIT 1",
            ['tid' => $tenantId]
        )->fetch();

        if (!$result) {
            return null;
        }
        $result['api_key'] = self::decodeKey($tenantId, $result['api_key'] ?? null);

        return $result;
    }

    /**
     * Versión para el panel: sin la clave, con una máscara («····abcd») y si hay clave guardada.
     */
    public static function getForTenantSafe(int $tenantId): ?array
    {
        $row = self::getForTenant($tenantId);
        if (!$row) {
            return null;
        }
        $plain = (string) ($row['api_key'] ?? '');
        $hasKey = $plain !== '' && $plain !== 'none';
        unset($row['api_key']);
        $row['has_api_key'] = $hasKey;
        $row['api_key_mask'] = $hasKey ? '····' . (strlen($plain) > 8 ? substr($plain, -4) : '') : '';

        return $row;
    }

    /** Valor guardado (columna api_key) → clave en claro. Compatible con valores antiguos sin cifrar. */
    public static function decodeKey(int $tenantId, $stored): string
    {
        $stored = (string) ($stored ?? '');
        if ($stored === '') {
            return '';
        }
        if ($stored === self::OVERFLOW_MARK) {
            try {
                $q = Database::connect()->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND " . Database::qi('key') . " = ? LIMIT 1");
                $q->execute([$tenantId, self::OVERFLOW_SETTING]);
                $stored = (string) ($q->fetchColumn() ?: '');
            } catch (\Throwable $e) {
                return '';
            }
            if ($stored === '') {
                return '';
            }
        }

        return SettingSecret::decrypt($stored, self::SECRET_CONTEXT);
    }

    /** Clave en claro → valor a guardar en la columna (cifrado, o la marca si no cabe) */
    private static function encodeKey(int $tenantId, string $plain): string
    {
        if ($plain === '' || $plain === 'none') {
            self::writeOverflow($tenantId, null);
            return $plain;
        }
        $encrypted = SettingSecret::encrypt($plain, self::SECRET_CONTEXT);
        if (strlen($encrypted) <= self::COLUMN_MAX) {
            self::writeOverflow($tenantId, null);
            return $encrypted;
        }
        self::writeOverflow($tenantId, $encrypted);

        return self::OVERFLOW_MARK;
    }

    /** Guarda (o borra con null) el cifrado largo en tenant_settings */
    private static function writeOverflow(int $tenantId, ?string $encrypted): void
    {
        $pdo = Database::connect();
        $keyCol = Database::qi('key');
        if ($encrypted === null) {
            $pdo->prepare("DELETE FROM tenant_settings WHERE tenant_id = ? AND {$keyCol} = ?")
                ->execute([$tenantId, self::OVERFLOW_SETTING]);
            return;
        }
        $pdo->prepare("
            INSERT INTO tenant_settings (tenant_id, {$keyCol}, value)
            VALUES (?, ?, ?)
            ON CONFLICT (tenant_id, {$keyCol}) DO UPDATE SET value = EXCLUDED.value
        ")->execute([$tenantId, self::OVERFLOW_SETTING, $encrypted]);
    }

    /**
     * Crear o actualizar proveedor del tenant (upsert por tenant_id + provider_type).
     * $data['api_key'] llega en claro y se guarda cifrada.
     */
    public static function save(int $tenantId, array $data): int
    {
        // Un tenant solo tiene un proveedor activo — buscar por tenant_id
        $existing = Database::query(
            "SELECT id FROM ai_tenant_providers WHERE tenant_id = :tid LIMIT 1",
            ['tid' => $tenantId]
        )->fetch();

        $storedKey = self::encodeKey($tenantId, (string) ($data['api_key'] ?? ''));

        if ($existing) {
            Database::query("
                UPDATE ai_tenant_providers
                SET provider_type = :type, api_key = :api_key, model = :model, max_tokens = :max_tokens,
                    temperature = :temperature, endpoint = :endpoint, active = :active, updated_at = NOW()
                WHERE id = :id
            ", [
                'type' => $data['provider_type'] ?? 'openai',
                'api_key' => $storedKey,
                'model' => $data['model'] ?? 'gpt-4',
                'max_tokens' => (int) ($data['max_tokens'] ?? 1500),
                'temperature' => (float) ($data['temperature'] ?? 0.7),
                'endpoint' => !empty($data['endpoint']) ? $data['endpoint'] : null,
                'active' => true,
                'id' => $existing['id']
            ]);
            return (int) $existing['id'];
        }

        Database::query("
            INSERT INTO ai_tenant_providers (tenant_id, provider_type, api_key, model, max_tokens, temperature, endpoint, active, created_at, updated_at)
            VALUES (:tid, :type, :api_key, :model, :max_tokens, :temperature, :endpoint, true, NOW(), NOW())
        ", [
            'tid' => $tenantId,
            'type' => $data['provider_type'] ?? 'openai',
            'api_key' => $storedKey,
            'model' => $data['model'] ?? 'gpt-4',
            'max_tokens' => (int) ($data['max_tokens'] ?? 1500),
            'temperature' => (float) ($data['temperature'] ?? 0.7),
            'endpoint' => !empty($data['endpoint']) ? $data['endpoint'] : null,
        ]);

        return (int) Database::query("SELECT currval(pg_get_serial_sequence('ai_tenant_providers', 'id'))")->fetchColumn();
    }

    /**
     * Eliminar proveedor del tenant (vuelve a usar el del sistema)
     */
    public static function delete(int $tenantId): bool
    {
        Database::query(
            "DELETE FROM ai_tenant_providers WHERE tenant_id = :tid",
            ['tid' => $tenantId]
        );
        try {
            self::writeOverflow($tenantId, null);
        } catch (\Throwable $e) {
            // La fila del proveedor ya no existe: el cifrado huérfano no se usa
        }
        return true;
    }
}
