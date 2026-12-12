<?php

namespace Screenart\Musedock\Services;

/**
 * Registro genérico de integraciones entre extensiones (módulos y plugins).
 *
 * Una extensión ofrece algo a las demás registrando un PROVEEDOR de un TIPO; otra extensión lo usa pidiendo los
 * proveedores de ese tipo. Ninguna de las dos conoce a la otra ni sus clases: solo el contrato del tipo.
 * Si no hay proveedores de un tipo, quien lo consume simplemente no ofrece esa fuente (nunca es un error).
 *
 *   IntegrationRegistry::register('example.people', 'my-module', [
 *       'label' => 'Mi módulo',
 *       'search' => fn (string $q): array => [...],
 *   ]);
 *   foreach (IntegrationRegistry::providers('example.people') as $id => $p) { ($p['search'])('ana'); }
 *
 * Contratos: un tipo puede declararse con defineType() indicando las claves invocables obligatorias; un proveedor
 * que no las cumple se rechaza (y se anota en el registro de errores) en lugar de romper a quien lo consume.
 * Los tipos sin declarar aceptan cualquier proveedor que sea un array con 'label'.
 *
 * El núcleo no conoce productos: los tipos y los proveedores los ponen las extensiones.
 */
final class IntegrationRegistry
{
    /** @var array<string, array<string, array>> tipo => id => proveedor */
    private static array $providers = [];

    /** @var array<string, array{description: string, callables: string[]}> */
    private static array $types = [];

    /** Declara (o amplía) el contrato de un tipo. Idempotente. */
    public static function defineType(string $type, string $description = '', array $requiredCallables = []): void
    {
        self::assertName($type, 'tipo');
        $prev = self::$types[$type]['callables'] ?? [];
        self::$types[$type] = [
            'description' => $description !== '' ? $description : (self::$types[$type]['description'] ?? ''),
            'callables'   => array_values(array_unique(array_merge($prev, $requiredCallables))),
        ];
        // Los proveedores registrados antes de declarar el tipo deben cumplir también el contrato.
        foreach (self::$providers[$type] ?? [] as $id => $provider) {
            if (($why = self::violation($type, $provider)) !== null) {
                unset(self::$providers[$type][$id]);
                error_log("IntegrationRegistry: proveedor «{$id}» de «{$type}» retirado: {$why}");
            }
        }
    }

    /**
     * Registra un proveedor. Devuelve false (sin lanzar) si no cumple el contrato del tipo.
     * Registrar otra vez el mismo id lo sustituye.
     */
    public static function register(string $type, string $id, array $provider): bool
    {
        self::assertName($type, 'tipo');
        self::assertName($id, 'id');
        if (($why = self::violation($type, $provider)) !== null) {
            error_log("IntegrationRegistry: proveedor «{$id}» de «{$type}» rechazado: {$why}");
            return false;
        }
        self::$providers[$type][$id] = $provider + ['id' => $id];
        return true;
    }

    public static function unregister(string $type, string $id): void
    {
        unset(self::$providers[$type][$id]);
    }

    /** @return array<string, array> id => proveedor, en orden de registro. */
    public static function providers(string $type): array
    {
        return self::$providers[$type] ?? [];
    }

    public static function provider(string $type, string $id): ?array
    {
        return self::$providers[$type][$id] ?? null;
    }

    public static function has(string $type): bool
    {
        return !empty(self::$providers[$type]);
    }

    /** Tipos declarados o con proveedores, con su descripción y el número de proveedores (para diagnóstico). */
    public static function describe(): array
    {
        $out = [];
        foreach (array_unique(array_merge(array_keys(self::$types), array_keys(self::$providers))) as $type) {
            $out[$type] = [
                'description' => self::$types[$type]['description'] ?? '',
                'callables'   => self::$types[$type]['callables'] ?? [],
                'providers'   => array_keys(self::$providers[$type] ?? []),
            ];
        }
        ksort($out);
        return $out;
    }

    /** Solo para pruebas. */
    public static function reset(): void
    {
        self::$providers = [];
        self::$types = [];
    }

    private static function violation(string $type, array $provider): ?string
    {
        if (!isset($provider['label']) || !is_string($provider['label']) || trim($provider['label']) === '') {
            return "falta 'label'";
        }
        foreach (self::$types[$type]['callables'] ?? [] as $key) {
            if (!isset($provider[$key]) || !is_callable($provider[$key])) {
                return "falta la función '{$key}'";
            }
        }
        return null;
    }

    private static function assertName(string $name, string $what): void
    {
        if (!preg_match('/^[a-z0-9][a-z0-9._-]{0,99}$/D', $name)) {
            throw new \InvalidArgumentException("IntegrationRegistry: {$what} no válido: «{$name}»");
        }
    }
}
