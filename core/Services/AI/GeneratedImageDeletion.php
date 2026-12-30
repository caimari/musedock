<?php

namespace Screenart\Musedock\Services\AI;

/** Resolves managed AI images; a request URL is never used as a filesystem path. */
final class GeneratedImageDeletion
{
    public function __construct(private \PDO $db, private string $mediaRoot) {}

    public function resolve(string $url, ?int $tenant): ?array
    {
        if (strlen($url) > 1000 || preg_match('/[\\\\\x00-\x20\x7f%]/', $url)
            || preg_match('#(^|/)\.{1,2}(/|$)#', $url)) return null;
        $field = $value = null;
        if (preg_match('~^/media/file/([^?#]+)$~D', $url, $m)) {
            $field = 'path'; $value = $m[1];
        } elseif (preg_match('#^/media/t/([A-Za-z0-9]{16,64})$#D', $url, $m)) {
            $field = 'public_token'; $value = $m[1];
        } elseif (preg_match('#^/media/p/[^/]+-([A-Za-z0-9]{16,64})(?:/[A-Za-z0-9]+|\.[A-Za-z0-9]+)$#D', $url, $m)) {
            $field = 'public_token'; $value = $m[1];
        }
        if ($field === null) return null;
        $scope = $tenant !== null ? 'tenant_id = ?' : 'tenant_id IS NULL';
        $q = $this->db->prepare("SELECT * FROM media WHERE {$field} = ? AND {$scope} AND disk = 'media' AND mime_type LIKE 'image/%' LIMIT 1");
        $q->execute($tenant !== null ? [$value, $tenant] : [$value]);
        $row = $q->fetch(\PDO::FETCH_ASSOC);
        if (!$row) return null;
        $meta = json_decode((string) ($row['metadata'] ?? '{}'), true) ?: [];
        return isset($meta['ai_generation']) || preg_match('/^ai[_-]/', basename((string) $row['path'])) ? $row : null;
    }

    /** Caller must authorize media deletion for this exact row before calling. */
    public function delete(array $row, ?int $tenant): void
    {
        if ((int) ($row['tenant_id'] ?? 0) !== (int) ($tenant ?? 0) || ($row['disk'] ?? '') !== 'media') {
            throw new \RuntimeException('Imagen no disponible en este sitio.');
        }
        $meta = json_decode((string) ($row['metadata'] ?? '{}'), true) ?: [];
        $paths = [(string) $row['path']];
        $bytes = (int) ($row['size'] ?? 0);
        foreach (['thumbnail', 'medium'] as $variant) {
            if (!empty($meta[$variant]['path'])) $paths[] = (string) $meta[$variant]['path'];
            $bytes += (int) ($meta[$variant]['size'] ?? 0);
        }
        // Validate every target before deleting any file.
        $files = array_map(fn($path) => $this->containedFile($path, $tenant), array_unique($paths));
        foreach ($files as $file) {
            if ($file !== null && !unlink($file)) throw new \RuntimeException('No se pudo eliminar la imagen.');
        }
        $q = $this->db->prepare('DELETE FROM media WHERE id = ? AND ' . ($tenant !== null ? 'tenant_id = ?' : 'tenant_id IS NULL'));
        $q->execute($tenant !== null ? [(int) $row['id'], $tenant] : [(int) $row['id']]);
        \Screenart\Musedock\Services\MediaStatic::forget(isset($row['public_token']) ? (string) $row['public_token'] : null);
        if ($tenant !== null && $q->rowCount() === 1 && $bytes > 0) {
            $this->db->prepare('UPDATE tenants SET storage_used_bytes = CASE WHEN storage_used_bytes > ? THEN storage_used_bytes - ? ELSE 0 END WHERE id = ?')
                ->execute([$bytes, $bytes, $tenant]);
        }
    }

    private function containedFile(string $path, ?int $tenant): ?string
    {
        $scope = $tenant !== null ? 'tenant_' . $tenant : 'global';
        if (!str_starts_with($path, $scope . '/') || preg_match('/[\\\\\x00-\x1f\x7f]/', $path)
            || preg_match('#(^|/)\.{1,2}(/|$)#', $path)) throw new \RuntimeException('Ruta de imagen no válida.');
        $root = realpath($this->mediaRoot);
        $scopeRoot = $root !== false ? realpath($root . '/' . $scope) : false;
        $file = $root !== false ? realpath($root . '/' . $path) : false;
        if ($scopeRoot !== false && !str_starts_with($scopeRoot, $root . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException('Ruta de imagen no válida.');
        }
        if ($file === false) return null;
        if ($scopeRoot === false || !str_starts_with($file, $scopeRoot . DIRECTORY_SEPARATOR) || !is_file($file)) {
            throw new \RuntimeException('Ruta de imagen no válida.');
        }
        return $file;
    }
}
