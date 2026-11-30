<?php

namespace Screenart\Musedock\Models;

use Screenart\Musedock\Database\QueryBuilder;
use Screenart\Musedock\Database\Model;

class Admin extends Model
{
    protected static string $table = 'admins';

    protected array $fillable = [
        'tenant_id',
        'email',
        'password',
        'name',
        'avatar',
        'author_slug',
        'bio',
        'social_twitter',
        'social_linkedin',
        'social_github',
        'social_website',
        'author_page_enabled',
        'created_at',
        'updated_at',
    ];

    public static function query(): QueryBuilder
    {
        return new QueryBuilder(static::class, (new static)->getTable());
    }

    public static function where($column, $operator = null, $value = null, $boolean = 'and'): QueryBuilder
    {
        return static::query()->where($column, $operator, $value, $boolean);
    }

    public static function findByEmail(string $email, int $tenantId): ?self
    {
        return static::where('email', $email)
                     ->where('tenant_id', $tenantId)
                     ->first();
    }

    /**
     * Get public author page URL (null if disabled)
     */
    public function getAuthorUrl(): ?string
    {
        if (!$this->author_page_enabled || empty($this->author_slug)) {
            return null;
        }
        return function_exists('blog_url') ? blog_url($this->author_slug, 'author') : null;
    }

    /**
     * Generate a unique author slug from name within the tenant
     */
    public static function slugify(string $name): string
    {
        $slug = mb_strtolower(trim($name));
        // Los acentos se convierten en su letra base (Redacción → redaccion); antes se borraba la vocal entera (redaccin).
        $slug = strtr($slug, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ä' => 'a', 'ã' => 'a', 'å' => 'a', 'ā' => 'a',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'ē' => 'e',
            'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ī' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'ö' => 'o', 'õ' => 'o', 'ø' => 'o', 'ō' => 'o',
            'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ū' => 'u',
            'ñ' => 'n', 'ç' => 'c', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe', '·' => '',
        ]);
        $slug = preg_replace('/[^a-z0-9\s-]/u', '', $slug);
        $slug = preg_replace('/[\s-]+/', '-', $slug);
        return trim($slug, '-');
    }

    public static function generateSlug(string $name, ?int $tenantId): string
    {
        $slug = self::slugify($name);

        if (empty($slug)) {
            $slug = 'author';
        }

        $pdo = \Screenart\Musedock\Database::connect();
        $baseSlug = $slug;
        $counter = 0;

        while (true) {
            $candidate = $counter === 0 ? $baseSlug : $baseSlug . '-' . $counter;
            if ($tenantId !== null) {
                $stmt = $pdo->prepare("SELECT id FROM admins WHERE author_slug = ? AND tenant_id = ?");
                $stmt->execute([$candidate, $tenantId]);
            } else {
                $stmt = $pdo->prepare("SELECT id FROM admins WHERE author_slug = ? AND tenant_id IS NULL");
                $stmt->execute([$candidate]);
            }
            if (!$stmt->fetch()) {
                return $candidate;
            }
            $counter++;
        }
    }
}
