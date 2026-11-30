<?php

namespace CustomForms\Controllers\Tenant;

use Screenart\Musedock\View;
use Screenart\Musedock\Security\SessionSecurity;
use Screenart\Musedock\Services\TenantManager;
use Screenart\Musedock\Traits\RequiresPermission;
use CustomForms\Models\Form;
use CustomForms\Models\FormSubmission;
use CustomForms\Models\FormSetting;
use CustomForms\Models\FormAttachment;

/**
 * SubmissionController - Tenant
 *
 * Gestión de envíos de formularios del tenant
 */
class SubmissionController
{
    use RequiresPermission;

    /**
     * Lista general de submissions
     */
    public function index()
    {
        SessionSecurity::startSession();
        $this->checkPermission('custom_forms.submissions.view');
        $tenantId = TenantManager::currentTenantId();

        if ($tenantId === null) {
            flash('error', __forms('form.tenant_required'));
            header('Location: /' . admin_path() . '/dashboard');
            exit;
        }

        $forms = Form::getByTenant($tenantId, false);

        // No hay vista general de envíos: con un solo formulario se va directo a sus envíos,
        // con varios a la lista de formularios (cada uno tiene su bandeja de entrada)
        if (count($forms) === 1) {
            $only = reset($forms);
            header('Location: ' . route('tenant.custom-forms.submissions', ['formId' => is_object($only) ? $only->id : $only['id']]));
            exit;
        }
        header('Location: ' . route('tenant.custom-forms.index'));
        exit;
    }

    /**
     * Lista submissions de un formulario específico (alias for list)
     */
    public function list($formId)
    {
        SessionSecurity::startSession();
        $this->checkPermission('custom_forms.submissions.view');

        return $this->listByForm($formId);
    }

    /**
     * Lista submissions de un formulario específico
     */
    public function listByForm($formId)
    {
        SessionSecurity::startSession();
        $this->checkPermission('custom_forms.submissions.view');
        $tenantId = TenantManager::currentTenantId();

        if ($tenantId === null) {
            flash('error', __forms('form.tenant_required'));
            header('Location: /' . admin_path() . '/dashboard');
            exit;
        }

        $form = Form::find((int) $formId);

        if (!$form || $form->tenant_id !== $tenantId) {
            flash('error', __forms('form.not_found'));
            header('Location: ' . route('tenant.custom-forms.submissions.index'));
            exit;
        }

        $page = (int) ($_GET['page'] ?? 1);
        $perPage = (int) (FormSetting::get('submissions_per_page', $tenantId, 25));

        $filters = [
            'is_read' => isset($_GET['unread']) ? false : null,
            'is_starred' => isset($_GET['starred']) ? true : null,
            'is_spam' => isset($_GET['spam']) ? true : false,
            'search' => $_GET['search'] ?? null,
        ];

        $pagination = FormSubmission::paginate($form->id, $perPage, $page, $filters);
        $counts = FormSubmission::countByStatus($form->id);

        return View::renderModule('custom-forms', 'tenant/submissions/list', [
            'title' => __forms('submission.submissions_for', ['form' => $form->name]),
            'form' => $form,
            'submissions' => $pagination['items'],
            'pagination' => $pagination,
            'counts' => $counts,
            'filters' => $filters
        ]);
    }

    /**
     * Ver una submission individual
     */
    public function view($submissionId)
    {
        SessionSecurity::startSession();
        $this->checkPermission('custom_forms.submissions.view');
        $tenantId = TenantManager::currentTenantId();

        if ($tenantId === null) {
            flash('error', __forms('form.tenant_required'));
            header('Location: /' . admin_path() . '/dashboard');
            exit;
        }

        $submission = FormSubmission::find((int) $submissionId);

        if (!$submission) {
            flash('error', __forms('submission.not_found'));
            header('Location: ' . route('tenant.custom-forms.submissions.index'));
            exit;
        }

        $form = $submission->form();

        if (!$form || $form->tenant_id !== $tenantId) {
            flash('error', __forms('submission.not_found'));
            header('Location: ' . route('tenant.custom-forms.submissions.index'));
            exit;
        }

        if (!$submission->is_read) {
            $submission->markAsRead();
        }

        return View::renderModule('custom-forms', 'tenant/submissions/view', [
            'title' => __forms('submission.view'),
            'form' => $form,
            'submission' => $submission,
            // La vista recorre los campos del formulario (antes no se pasaban: la ficha salía vacía)
            'fields' => $form->fields()
        ]);
    }

    /**
     * API: Marcar como leído/no leído
     */
    public function toggleRead($submissionId)
    {
        SessionSecurity::startSession();
        $this->checkPermission('custom_forms.submissions.view');
        $tenantId = TenantManager::currentTenantId();

        header('Content-Type: application/json');

        $submission = FormSubmission::find((int) $submissionId);

        if (!$submission || !$this->canAccess($submission, $tenantId)) {
            echo json_encode(['success' => false, 'error' => __forms('submission.not_found')]);
            exit;
        }

        $submission->is_read ? $submission->markAsUnread() : $submission->markAsRead();

        echo json_encode(['success' => true, 'is_read' => $submission->is_read]);
        exit;
    }

    /**
     * API: Alternar destacado
     */
    public function toggleStar($submissionId)
    {
        SessionSecurity::startSession();
        $this->checkPermission('custom_forms.submissions.view');
        $tenantId = TenantManager::currentTenantId();

        header('Content-Type: application/json');

        $submission = FormSubmission::find((int) $submissionId);

        if (!$submission || !$this->canAccess($submission, $tenantId)) {
            echo json_encode(['success' => false, 'error' => __forms('submission.not_found')]);
            exit;
        }

        $submission->toggleStar();

        echo json_encode(['success' => true, 'is_starred' => $submission->is_starred]);
        exit;
    }

    /**
     * Elimina una submission
     */
    public function destroy($submissionId)
    {
        SessionSecurity::startSession();
        $this->checkPermission('custom_forms.submissions.delete');
        $tenantId = TenantManager::currentTenantId();

        $submission = FormSubmission::find((int) $submissionId);

        if (!$submission || !$this->canAccess($submission, $tenantId)) {
            if ($this->isAjax()) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => __forms('submission.not_found')]);
                exit;
            }
            flash('error', __forms('submission.not_found'));
            header('Location: ' . route('tenant.custom-forms.submissions.index'));
            exit;
        }

        $formId = $submission->form_id;
        $submission->delete();

        if ($this->isAjax()) {
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
            exit;
        }

        flash('success', __forms('submission.deleted'));
        header('Location: ' . route('tenant.custom-forms.submissions.list', ['form_id' => $formId]));
        exit;
    }

    /**
     * Exporta submissions a CSV
     */
    public function export($formId)
    {
        SessionSecurity::startSession();
        $this->checkPermission('custom_forms.submissions.export');
        $tenantId = TenantManager::currentTenantId();

        $form = Form::find((int) $formId);

        if (!$form || $form->tenant_id !== $tenantId) {
            flash('error', __forms('form.not_found'));
            header('Location: ' . route('tenant.custom-forms.submissions.index'));
            exit;
        }

        $submissions = FormSubmission::getByForm($form->id, ['is_spam' => false]);

        if (empty($submissions)) {
            flash('error', __forms('submission.no_submissions'));
            header('Location: ' . route('tenant.custom-forms.submissions.list', ['form_id' => $formId]));
            exit;
        }

        $fields = $form->inputFields();
        $headers = ['ID', 'Fecha', 'IP'];

        foreach ($fields as $field) {
            $headers[] = $field->field_label;
        }

        $filename = 'submissions-' . $form->slug . '-' . date('Y-m-d') . '.csv';

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');

        $output = fopen('php://output', 'w');
        fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, $headers);

        foreach ($submissions as $submission) {
            $row = [$submission->id, $submission->created_at, $submission->ip_address];
            $data = $submission->data ?? [];

            foreach ($fields as $field) {
                $value = $data[$field->field_name] ?? '';
                if (is_array($value)) {
                    $value = implode(', ', $value);
                }
                if ($field->field_type === 'file' && FormAttachment::isReference($value)) {
                    $value = FormAttachment::downloadUrl((int) $submission->id, (string) $field->field_name, false);
                }
                $row[] = $value;
            }

            fputcsv($output, $row);
        }

        fclose($output);
        exit;
    }

    /**
     * Descarga el adjunto de un campo de un envío (auditoría 2026-11-30).
     * Exige sesión (área del panel), permiso de ver envíos y que el envío sea de un formulario
     * de este sitio. El fichero se resuelve desde el propio envío, nunca desde la URL.
     */
    public function file($submissionId, $fieldName)
    {
        SessionSecurity::startSession();
        $this->checkPermission('custom_forms.submissions.view');
        $tenantId = TenantManager::currentTenantId();

        $submission = FormSubmission::find((int) $submissionId);
        $form = $submission ? $submission->form() : null;

        if ($tenantId === null || !$submission || !$form || $form->tenant_id === null
            || (int) $form->tenant_id !== (int) $tenantId) {
            http_response_code(404);
            echo 'No encontrado';
            exit;
        }

        $this->sendAttachment($submission, $form, (string) $fieldName);
    }

    /** Busca el adjunto del campo en el envío y lo manda como descarga (404 si no hay) */
    private function sendAttachment(FormSubmission $submission, Form $form, string $fieldName): void
    {
        $fieldName = rawurldecode($fieldName);
        $isFileField = false;
        foreach ($form->fields() as $field) {
            if ((string) $field->field_name === $fieldName && $field->field_type === 'file') {
                $isFileField = true;
                break;
            }
        }
        $value = ($submission->data ?? [])[$fieldName] ?? null;
        $path = $isFileField ? FormAttachment::resolvePath($form, $value) : null;

        if ($path === null) {
            http_response_code(404);
            echo 'No encontrado';
            exit;
        }

        $ext = FormAttachment::extension($value);
        FormAttachment::send($path, 'envio-' . (int) $submission->id . '-' . $fieldName . ($ext !== '' ? '.' . $ext : ''));
    }

    /**
     * Verifica si puede acceder a la submission
     */
    private function canAccess(FormSubmission $submission, ?int $tenantId): bool
    {
        if ($tenantId === null) {
            return false;
        }

        $form = $submission->form();
        return $form && $form->tenant_id === $tenantId;
    }

    /**
     * Verifica si es AJAX
     */
    private function isAjax(): bool
    {
        return !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }
}
