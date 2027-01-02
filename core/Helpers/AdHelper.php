<?php
namespace Screenart\Musedock\Helpers;

use Screenart\Musedock\Database;
use PDO;

class AdHelper
{
    private static array $cache = [];

    /**
     * Get the active ad for a given slot and tenant.
     * Returns null if no active ad exists.
     *
     * Un anuncio con only_category_ids solo vale para artículos de esas categorías: hace falta $postId
     * y, si no coincide, se prueba con el siguiente por prioridad.
     */
    public static function getActiveAd(string $slotSlug, ?int $tenantId = null, ?int $postId = null): ?object
    {
        $cacheKey = $slotSlug . ':' . ($tenantId ?? 'global') . ':' . ($postId ?? '');
        if (isset(self::$cache[$cacheKey])) {
            return self::$cache[$cacheKey];
        }

        try {
            $pdo = Database::connect();

            if ($tenantId) {
                $stmt = $pdo->prepare("
                    SELECT * FROM ad_units
                    WHERE slot_slug = ? AND tenant_id = ? AND is_active = true
                    AND (starts_at IS NULL OR starts_at <= NOW())
                    AND (ends_at IS NULL OR ends_at >= NOW())
                    ORDER BY priority DESC
                ");
                $stmt->execute([$slotSlug, $tenantId]);
            } else {
                $stmt = $pdo->prepare("
                    SELECT * FROM ad_units
                    WHERE slot_slug = ? AND tenant_id IS NULL AND is_active = true
                    AND (starts_at IS NULL OR starts_at <= NOW())
                    AND (ends_at IS NULL OR ends_at >= NOW())
                    ORDER BY priority DESC
                ");
                $stmt->execute([$slotSlug]);
            }

            $ad = null;
            foreach ($stmt->fetchAll(PDO::FETCH_OBJ) as $candidate) {
                if (self::matchesCategories($pdo, (string) ($candidate->only_category_ids ?? ''), $postId)) {
                    $ad = $candidate;
                    break;
                }
            }
            self::$cache[$cacheKey] = $ad;
            return self::$cache[$cacheKey];
        } catch (\Exception $e) {
            return null;
        }
    }

    /** ¿Puede salir en este artículo? Lista de categorías vacía = en todos. */
    private static function matchesCategories(PDO $pdo, string $ids, ?int $postId): bool
    {
        $ids = array_values(array_filter(array_map('intval', explode(',', $ids))));
        if (!$ids) return true;
        if (!$postId) return false;
        $q = $pdo->prepare('SELECT 1 FROM blog_post_categories WHERE post_id = ? AND category_id IN (' . implode(',', $ids) . ') LIMIT 1');
        $q->execute([$postId]);

        return (bool) $q->fetchColumn();
    }

    /**
     * Render an ad slot. Returns empty string if no ad exists (nothing in DOM).
     */
    public static function renderSlot(string $slotSlug, array $options = []): string
    {
        if (\Screenart\Musedock\Services\BlogPreview::$rendering) return '';
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        $ad = self::getActiveAd($slotSlug, $tenantId);

        if (!$ad) return '';

        // For in-feed: only render at specific intervals
        if ($slotSlug === 'in-feed' && isset($options['index'])) {
            $every = $ad->repeat_every ?: 4;
            if (($options['index'] + 1) % $every !== 0) return '';
        }

        $html = self::buildAdHtml($ad, $slotSlug);

        // Increment impressions asynchronously (fire-and-forget)
        self::trackImpression($ad->id);

        return $html;
    }

    /**
     * Build the HTML for an ad unit.
     */
    private static function buildAdHtml(object $ad, string $slotSlug): string
    {
        $wrapperClass = 'musedock-ad musedock-ad--' . htmlspecialchars($slotSlug);

        if ($ad->ad_type === 'html' && $ad->html_content) {
            return '<div class="' . $wrapperClass . '">' . $ad->html_content . '</div>';
        }

        if ($ad->ad_type === 'image' && $ad->image_url) {
            $img = '<img src="' . htmlspecialchars($ad->image_url) . '" alt="' . htmlspecialchars($ad->alt_text ?? '') . '" loading="lazy" style="max-width:100%;height:auto;">';

            if ($ad->link_url) {
                $target = htmlspecialchars($ad->link_target ?: '_blank');
                $img = '<a href="' . htmlspecialchars($ad->link_url) . '" target="' . $target . '" rel="noopener sponsored" data-ad-id="' . $ad->id . '">' . $img . '</a>';
            }

            return '<div class="' . $wrapperClass . '">' . $img . '</div>';
        }

        return '';
    }

    /**
     * Inject in-article ad into HTML content: después del párrafo N, justo antes del siguiente apartado (h2),
     * para no cortar una explicación; si ya no hay más apartados, tras el propio párrafo.
     */
    public static function injectInArticle(string $htmlContent, ?int $tenantId = null, ?int $postId = null): string
    {
        if (\Screenart\Musedock\Services\BlogPreview::$rendering) return $htmlContent;
        $ad = self::getActiveAd('in-article', $tenantId, $postId);
        if (!$ad) return $htmlContent;

        $afterParagraph = (int) $ad->repeat_every ?: 3;
        $adHtml = self::buildAdHtml($ad, 'in-article');
        if (!$adHtml) return $htmlContent;

        if (preg_match_all('/<\/p>/i', $htmlContent, $m, PREG_OFFSET_CAPTURE) < $afterParagraph) return $htmlContent;
        $pos = $m[0][$afterParagraph - 1][1] + 4;
        if (preg_match('/<h2\b/i', $htmlContent, $h, PREG_OFFSET_CAPTURE, $pos)) {
            $from = $pos;
            $pos = $h[0][1];
            // Cabecera de apartado con número («01 Título» dentro de un div o section): el anuncio va antes de toda la cabecera
            if (preg_match('/<(?:div|section)\b[^>]*>\s*(?:<span\b[^>]*>[^<]*<\/span>\s*)+$/i', substr($htmlContent, $from, $pos - $from), $w, PREG_OFFSET_CAPTURE)) {
                $pos = $from + $w[0][1];
            }
        }
        self::trackImpression((int) $ad->id);

        return substr($htmlContent, 0, $pos) . $adHtml . substr($htmlContent, $pos);
    }

    /**
     * Track ad impression (increment counter).
     */
    private static function trackImpression(int $adId): void
    {
        try {
            $pdo = Database::connect();
            $pdo->prepare("UPDATE ad_units SET impressions = impressions + 1 WHERE id = ?")->execute([$adId]);
        } catch (\Exception $e) {
            // Silent fail — don't break the page for a counter
        }
    }

    /**
     * Track ad click (called via AJAX endpoint).
     */
    public static function trackClick(int $adId): void
    {
        try {
            $pdo = Database::connect();
            $pdo->prepare("UPDATE ad_units SET clicks = clicks + 1 WHERE id = ?")->execute([$adId]);
        } catch (\Exception $e) {}
    }

    /**
     * Get all available slots with their descriptions.
     */
    public static function getSlots(): array
    {
        try {
            $pdo = Database::connect();
            return $pdo->query("SELECT * FROM ad_slots ORDER BY id")->fetchAll(PDO::FETCH_OBJ);
        } catch (\Exception $e) {
            return [];
        }
    }
}
