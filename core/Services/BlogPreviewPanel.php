<?php

namespace Screenart\Musedock\Services;

/** Tarjeta «Enlace de vista previa» del editor (la misma en el panel del tenant y del superadmin). */
final class BlogPreviewPanel
{
    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Interior de la tarjeta según el estado guardado del artículo. */
    public static function inner(array $post): string
    {
        $reason = BlogPreview::unavailableReason();
        if ($reason !== null) {
            return '<p class="text-muted small mb-0">' . self::e(__('blog.preview_unavailable_' . $reason)) . '</p>';
        }
        $row = BlogPreview::find((int) $post['id']);
        $active = BlogPreview::isActive($row);
        $html = '<p class="text-muted small">' . self::e(__('blog.preview_help')) . '</p>';

        if ($active) {
            $base = 'https://' . BlogPreview::host($post['tenant_id'] === null ? null : (int) $post['tenant_id']);
            $token = BlogPreview::token($row);
            foreach (BlogPreview::locales($post) as $i => $locale) {
                $url = $base . BlogPreview::path($token, $i === 0 ? null : $locale);
                $id = 'preview-url-' . $locale;
                $html .= '<label class="form-label small mb-1" for="' . self::e($id) . '">' . self::e(__('blog.preview_link_label')) . ' (' . self::e(strtoupper($locale)) . ')</label>'
                    . '<div class="input-group input-group-sm mb-2"><input type="text" class="form-control" id="' . self::e($id) . '" value="' . self::e($url) . '" readonly autocomplete="off" data-preview-url>'
                    . '<button type="button" class="btn btn-outline-primary" data-preview-copy="' . self::e($id) . '">' . self::e(__('blog.preview_copy')) . '</button></div>';
            }
            $seen = !empty($row['last_seen_at'])
                ? __('blog.preview_last_seen', ['date' => date('d/m/Y H:i', strtotime((string) $row['last_seen_at'])), 'count' => (int) $row['views']])
                : __('blog.preview_never_seen');
            $html .= '<p class="small mb-1">' . self::e(__('blog.preview_expires', ['date' => date('d/m/Y H:i', BlogPreview::validUntil($row))])) . '</p>'
                . '<p class="small text-muted">' . self::e($seen) . '</p>';
        } elseif ($row !== null && empty($row['revoked_at'])) {
            $html .= '<p class="small text-muted">' . self::e(__('blog.preview_expired')) . '</p>';
        }

        $html .= '<label class="form-label small mb-1" for="preview-days">' . self::e(__('blog.preview_days_label')) . '</label>'
            . '<select class="form-select form-select-sm mb-2" id="preview-days" data-preview-days>';
        foreach (BlogPreview::DAYS as $days) {
            $html .= '<option value="' . $days . '"' . ($days === BlogPreview::DEFAULT_DAYS ? ' selected' : '') . '>' . self::e(__('blog.preview_days', ['days' => $days])) . '</option>';
        }
        $html .= '</select><div class="d-grid gap-2">';
        if ($active) {
            $html .= '<button type="button" class="btn btn-sm btn-outline-secondary" data-preview-action="renew" data-confirm="' . self::e(__('blog.preview_renew_confirm')) . '">' . self::e(__('blog.preview_renew')) . '</button>'
                . '<button type="button" class="btn btn-sm btn-outline-danger" data-preview-action="revoke" data-confirm="' . self::e(__('blog.preview_revoke_confirm')) . '">' . self::e(__('blog.preview_revoke')) . '</button>';
        } else {
            $html .= '<button type="button" class="btn btn-sm btn-primary" data-preview-action="create">' . self::e(__('blog.preview_create')) . '</button>';
        }

        return $html . '</div>';
    }

    /**
     * Ejecuta crear/renovar/desactivar sobre un artículo ya autorizado y responde JSON.
     * @param array $post fila de blog_posts (id, tenant_id, base_locale, status, deleted_at)
     */
    public static function handle(array $post, ?int $actorId, string $actorType): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        $action = $_POST['preview_action'] ?? '';
        try {
            if (!in_array($action, ['create', 'renew', 'revoke'], true)) {
                throw new \InvalidArgumentException('Invalid action');
            }
            $days = null;
            if ($action === 'revoke') {
                BlogPreview::revoke((int) $post['id']);
            } else {
                $days = (int) ($_POST['days'] ?? BlogPreview::DEFAULT_DAYS);
                BlogPreview::issue((int) $post['id'], $days, $actorId, $actorType);
            }
            // Sin token: solo qué se hizo y sobre qué artículo
            AuditLogger::log('blog_post.preview_' . ['create' => 'created', 'renew' => 'renewed', 'revoke' => 'revoked'][$action], 'blog_post', (int) $post['id'], array_filter(['tenant_id' => $post['tenant_id'], 'days' => $days], static fn ($v) => $v !== null));
            echo json_encode(['success' => true, 'html' => self::inner($post), 'message' => __('blog.preview_done_' . $action)], JSON_UNESCAPED_UNICODE);
        } catch (\InvalidArgumentException $e) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => __('blog.preview_error')], JSON_UNESCAPED_UNICODE);
        } catch (\Throwable $e) {
            error_log('BlogPreviewPanel: ' . get_class($e));
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => __('blog.preview_error')], JSON_UNESCAPED_UNICODE);
        }
    }
}
