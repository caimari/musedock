<?php

namespace CustomForms\Controllers;

use CustomForms\Models\Form;
use CustomForms\Models\FormField;
use CustomForms\Models\FormSubmission;
use CustomForms\Models\FormSetting;
use CustomForms\Models\SpamGuard;
use CustomForms\Models\FormAttachment;
use Screenart\Musedock\Mail\Mailer;

/**
 * PublicController
 *
 * Maneja los envíos de formularios desde el frontend
 */
class PublicController
{
    /**
     * Garantiza el formulario contacto-footer en global y todos los tenants.
     * Útil para bootstrap inicial sin esperar al primer envío.
     */
    public static function ensureFooterContactFormsForAllTenants(): array
    {
        $self = new self();
        $created = 0;
        $failed = 0;
        $checked = 0;

        try {
            $global = $self->ensureFooterContactForm(null);
            $checked++;
            if ($global) {
                $created++;
            } else {
                $failed++;
            }
        } catch (\Throwable $e) {
            $failed++;
        }

        try {
            $pdo = \Screenart\Musedock\Database::connect();
            $tenants = $pdo->query("SELECT id FROM tenants ORDER BY id ASC")->fetchAll(\PDO::FETCH_COLUMN);
            foreach ($tenants as $tenantId) {
                $checked++;
                $form = $self->ensureFooterContactForm((int)$tenantId);
                if ($form) {
                    $created++;
                } else {
                    $failed++;
                }
            }
        } catch (\Throwable $e) {
            error_log('ensureFooterContactFormsForAllTenants list error: ' . $e->getMessage());
        }

        return [
            'checked' => $checked,
            'ok' => $created,
            'failed' => $failed,
        ];
    }

    /**
     * Endpoint legacy /contact -> usa el formulario dinámico de footer.
     */
    public function contact()
    {
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        $form = $this->ensureFooterContactForm($tenantId !== null ? (int)$tenantId : null);

        if (!$form) {
            $isJson = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;
            return $this->response(false, 'No se pudo inicializar el formulario de contacto.', null, $isJson);
        }

        return $this->submit((int)$form->id);
    }

    /**
     * Procesa el envío de un formulario
     */
    public function submit($formId)
    {
        // Permitir tanto JSON como form-data
        $isJson = strpos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== false;

        if ($isJson) {
            $data = json_decode(file_get_contents('php://input'), true) ?? [];
        } else {
            $data = $_POST;
        }

        $form = Form::find((int) $formId);

        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        if (!$form || !$form->is_active || ($form->tenant_id === null ? $tenantId !== null : (int)$form->tenant_id !== (int)$tenantId)) {
            return $this->response(false, __forms('form.not_found'), null, $isJson);
        }

        // Verificar honeypot (anti-spam)
        if (FormSetting::get('honeypot_enabled', $form->tenant_id, true)) {
            if (!empty($data['_hp_' . $form->id])) {
                // Es spam, pero respondemos como si fuera exitoso
                return $this->response(true, $form->success_message, $form->redirect_url, $isJson);
            }
            unset($data['_hp_' . $form->id]);
        }

        // Señales antispam (se leen antes de quitar los campos internos)
        $spamInput = [
            SpamGuard::TRAP_FIELD => (string)($data[SpamGuard::TRAP_FIELD] ?? ''),
        ];
        $tokenAge = SpamGuard::tokenAge(is_scalar($data[SpamGuard::TOKEN_FIELD] ?? null) ? (string)$data[SpamGuard::TOKEN_FIELD] : null);

        // Eliminar tokens y campos internos
        unset($data['_token'], $data['_form_id'], $data[SpamGuard::TOKEN_FIELD], $data[SpamGuard::TRAP_FIELD]);

        // Obtener campos del formulario
        $fields = $form->activeFields();
        $inputFields = array_filter($fields, fn($f) => $f->isInputField());

        // Validar datos
        $errors = $this->validateSubmission($data, $inputFields);

        if (!empty($errors)) {
            return $this->response(false, $form->error_message ?: __forms('form.validation_error'), null, $isJson, $errors);
        }

        // Only declared file fields may create attachments. Do not store uploads before antispam.
        $pendingUploads = [];
        $fileFields = array_filter($inputFields, fn($f) => $f->field_type === 'file');
        foreach ($fileFields as $field) unset($data[$field->field_name]);
        if (!empty($_FILES)) {
            $pendingUploads = array_intersect_key($_FILES, array_flip(array_map(fn($f) => $f->field_name, $fileFields)));
        }

        // Filtrar solo campos del formulario
        $filteredData = [];
        foreach ($inputFields as $field) {
            if (isset($data[$field->field_name])) {
                $filteredData[$field->field_name] = $data[$field->field_name];
            } elseif ($field->field_type === 'checkbox') {
                $filteredData[$field->field_name] = false;
            }
        }

        // Antispam: el spam se guarda marcado y sin aviso; el visitante ve lo mismo que un envío bueno
        $clientIp = $this->getClientIp();
        $submitterEmail = '';
        $longestText = '';
        foreach ($inputFields as $field) {
            $val = is_scalar($filteredData[$field->field_name] ?? null) ? trim((string)$filteredData[$field->field_name]) : '';
            if ($submitterEmail === '' && ($field->field_type ?? '') === 'email') {
                $submitterEmail = $val;
            }
            if (($field->field_type ?? '') === 'textarea' && mb_strlen($val) > mb_strlen($longestText)) {
                $longestText = $val;
            }
        }
        $verdict = SpamGuard::evaluate(
            array_merge($filteredData, $spamInput),
            $tokenAge,
            SpamGuard::recentCounts($clientIp, $submitterEmail, $longestText)
        );
        $isSpam = $verdict['spam'];
        if ($isSpam) {
            error_log('custom-forms: envío marcado como spam (form ' . $form->id . ', ' . SpamGuard::siteHost() . '): '
                . implode(', ', array_merge($verdict['reasons'], $verdict['soft'])));
            \Screenart\Musedock\Security\SecurityEventLog::log('form_abuse');
        }
        // Adjuntos (auditoría 2026-11-30): a almacenamiento privado y solo si el envío se guarda
        // (sin envío guardado no habría forma autenticada de descargarlos). Límite duro por IP/formulario.
        if (!$isSpam && $pendingUploads) {
            if (!$form->store_submissions) {
                error_log('custom-forms: adjuntos descartados (el formulario ' . $form->id . ' no guarda envíos)');
            } elseif (!FormAttachment::underIpLimit((int) $form->id, $clientIp)) {
                error_log('custom-forms: adjuntos descartados por límite de IP (form ' . $form->id . ')');
            } else {
                $filteredData = array_merge($filteredData, $this->processFiles($pendingUploads, $form));
            }
        }

        // Guardar en BD si está habilitado
        $submission = null;
        if ($form->store_submissions) {
            $submission = FormSubmission::create([
                'form_id' => $form->id,
                'data' => $filteredData,
                'ip_address' => $clientIp,
                'user_agent' => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 500),
                'referrer_url' => $_SERVER['HTTP_REFERER'] ?? null,
                'page_url' => $data['_page_url'] ?? null,
                'user_id' => function_exists('user') && user() ? user()->id : null,
                'is_spam' => $isSpam ? 1 : 0,
                'notes' => $isSpam ? 'Spam automático: ' . implode(', ', array_merge($verdict['reasons'], $verdict['soft'])) : null,
            ]);

            // Incrementar contador (solo envíos buenos)
            if (!$isSpam) {
                $form->incrementSubmissions();
            }
        }

        if ($isSpam) {
            return $this->response(
                true,
                $form->success_message ?: __forms('form.success_default'),
                $form->redirect_url,
                $isJson
            );
        }

        // Enviar email de notificación
        $emailSent = false;
        if (!empty($form->email_to)) {
            $emailSent = $this->sendNotificationEmail($form, $filteredData, $inputFields, $submission ? (int) $submission->id : null);

            if ($submission && $emailSent) {
                $submission->update([
                    'email_sent' => true,
                    'email_sent_at' => date('Y-m-d H:i:s')
                ]);
            }
        }

        // Enviar email de confirmación al usuario
        if ($form->send_confirmation_email && $submission) {
            $submitterEmail = $submission->getSubmitterEmail();
            if ($submitterEmail) {
                $this->sendConfirmationEmail($form, $submitterEmail, $filteredData);
                $submission->update(['confirmation_sent' => true]);
            }
        }

        return $this->response(
            true,
            $form->success_message ?: __forms('form.success_default'),
            $form->redirect_url,
            $isJson
        );
    }

    /**
     * Valida los datos del envío
     */
    private function validateSubmission(array $data, array $fields): array
    {
        $errors = [];

        foreach ($fields as $field) {
            $value = $data[$field->field_name] ?? null;
            $fieldErrors = $field->validate($value);

            if (!empty($fieldErrors)) {
                $errors[$field->field_name] = $fieldErrors;
            }
        }

        return $errors;
    }

    /**
     * Procesa archivos subidos
     */
    private function processFiles(array $files, Form $form): array
    {
        $data = [];
        $maxSize = min(50, max(1, (int) FormSetting::get('max_file_size_mb', $form->tenant_id, 5))) * 1024 * 1024;
        $allowedTypes = array_map(fn($type) => strtolower(trim($type)), explode(',', FormSetting::get('allowed_file_types', $form->tenant_id, 'pdf,doc,docx,jpg,jpeg,png,gif')));

        foreach ($files as $fieldName => $file) {
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
                || !is_string($file['tmp_name'] ?? null) || !is_string($file['name'] ?? null)
                || !is_uploaded_file($file['tmp_name'])) {
                continue;
            }

            // Validar tamaño
            if (filesize($file['tmp_name']) < 1 || filesize($file['tmp_name']) > $maxSize) {
                continue;
            }

            // Validar extensión
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            // Auditoría 2026-10-05: los adjuntos los sube cualquier visitante (desde 2026-11-30 van a almacenamiento privado);
            // aunque el tenant configure otra cosa, solo se aceptan tipos de esta lista fija
            $safeExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'rtf', 'txt', 'csv',
                'jpg', 'jpeg', 'png', 'gif', 'webp', 'heic', 'avif', 'mp3', 'wav', 'ogg', 'm4a', 'mp4', 'mov', 'webm', 'zip'];
            if (!in_array($ext, $allowedTypes) || !in_array($ext, $safeExtensions, true)) {
                continue;
            }

            if (!\Screenart\Musedock\Helpers\FileUploadValidator::matchesDocumentType($file['tmp_name'], $ext)) {
                continue;
            }

            // Almacenamiento privado (fuera de public/): en el envío solo queda la referencia «cf-file:…»
            $ref = FormAttachment::store($file['tmp_name'], $ext, $form);
            if ($ref !== null) {
                $data[$fieldName] = $ref;
            }
        }

        return $data;
    }

    /**
     * Envía email de notificación al administrador
     */
    private function sendNotificationEmail(Form $form, array $data, array $fields, ?int $submissionId = null): bool
    {
        $toRaw = $this->ownerRecipient($form);
        $subject = $form->email_subject ?: __forms('email.new_submission', ['form' => $form->name]);
        // Todas las webs avisan al mismo buzón: el asunto dice de cuál viene
        $siteHost = SpamGuard::siteHost();
        $subject = SpamGuard::subjectWithSite($subject, $siteHost);
        $pageUrl = is_scalar($_POST['_page_url'] ?? null) ? (string)$_POST['_page_url'] : '';
        if ($pageUrl === '' && !empty($_SERVER['HTTP_REFERER'])) {
            $pageUrl = (string)(parse_url((string)$_SERVER['HTTP_REFERER'], PHP_URL_PATH) ?? '');
        }

        $fromName = $form->email_from_name ?: FormSetting::get('default_from_name', $form->tenant_id, 'MuseDock');
        $fromEmail = $form->email_from_email ?: FormSetting::get('default_from_email', $form->tenant_id, 'noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));

        // Construir cuerpo del email
        $body = "<h2>" . __forms('email.submission_title', ['form' => $form->name]) . "</h2>";
        $body .= "<table style='width:100%; border-collapse: collapse;'>";

        foreach ($fields as $field) {
            if (!$field->isInputField()) continue;

            $value = $data[$field->field_name] ?? '-';
            if (is_array($value)) {
                $value = implode(', ', $value);
            }
            if ($field->field_type === 'checkbox') {
                $value = $value ? __forms('email.yes') : __forms('email.no');
            }

            // Adjunto: enlace al panel del sitio (pide sesión y permiso de ver envíos), nunca al fichero
            if ($field->field_type === 'file' && FormAttachment::isReference($value)) {
                if ($submissionId !== null) {
                    $url = FormAttachment::downloadUrl($submissionId, (string) $field->field_name, $form->tenant_id === null || (int) $form->tenant_id === 0);
                    $cell = "<a href='" . htmlspecialchars($url, ENT_QUOTES) . "'>" . htmlspecialchars(__forms('submission.download_file')) . "</a>"
                        . " <span style='color:#666;font-size:12px;'>(" . htmlspecialchars($url) . ")</span>";
                } else {
                    $cell = 'Adjunto recibido';
                }
            } else {
                $cell = htmlspecialchars((string) $value);
            }

            $body .= "<tr style='border-bottom: 1px solid #eee;'>";
            $body .= "<td style='padding: 10px; font-weight: bold; width: 30%;'>" . htmlspecialchars($field->field_label) . "</td>";
            $body .= "<td style='padding: 10px;'>" . $cell . "</td>";
            $body .= "</tr>";
        }

        $body .= "</table>";
        $body .= "<p style='margin-top: 20px; color: #666; font-size: 12px;'>";
        if ($siteHost !== '') {
            $origin = $siteHost . ($pageUrl !== '' && str_starts_with($pageUrl, '/') ? $pageUrl : '');
            $body .= "Web: " . htmlspecialchars($origin) . "<br>";
        }
        $body .= __forms('email.sent_at') . ": " . date('d/m/Y H:i:s') . "<br>";
        $body .= "IP: " . $this->getClientIp();
        $body .= "</p>";

        $textBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $body));
        $recipients = array_values(array_filter(array_map('trim', explode(',', $toRaw))));
        if (empty($recipients)) {
            return false;
        }

        // Email de quien rellenó el formulario (primer campo de tipo email con valor válido)
        $submitterEmail = null;
        foreach ($fields as $field) {
            if (($field->field_type ?? '') === 'email') {
                $candidate = trim((string) ($data[$field->field_name] ?? ''));
                if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_EMAIL)) {
                    $submitterEmail = $candidate;
                    break;
                }
            }
        }

        $allSent = true;
        foreach ($recipients as $recipient) {
            if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            $sent = Mailer::send(
                $recipient,
                $subject,
                $body,
                $textBody,
                $fromEmail,
                $fromName,
                $form->tenant_id !== null ? (int)$form->tenant_id : null,
                // «Responder» en el aviso contesta a quien rellenó el formulario
                $submitterEmail
            );

            if (!$sent) {
                $allSent = false;
            }
        }

        return $allSent;
    }

    /**
     * Envía email de confirmación al usuario
     */
    private function sendConfirmationEmail(Form $form, string $to, array $data): bool
    {
        $subject = $form->confirmation_email_subject ?: __forms('email.confirmation_subject');
        $body = $form->confirmation_email_message ?: __forms('email.confirmation_default');

        // Reemplazar variables en el mensaje
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = implode(', ', $value);
            }
            // Al visitante nunca se le manda la referencia interna del adjunto
            if (FormAttachment::isReference($value)) {
                $value = 'Adjunto recibido';
            }
            $body = str_replace('{{' . $key . '}}', (string) $value, $body);
        }

        $fromName = $form->email_from_name ?: FormSetting::get('default_from_name', $form->tenant_id, 'MuseDock');
        $fromEmail = $form->email_from_email ?: FormSetting::get('default_from_email', $form->tenant_id, 'noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));

        $htmlBody = nl2br($body);
        $textBody = strip_tags($body);

        return Mailer::send(
            $to,
            $subject,
            $htmlBody,
            $textBody,
            $fromEmail,
            $fromName,
            $form->tenant_id !== null ? (int)$form->tenant_id : null
        );
    }

    /**
     * Crea (si no existe) un formulario estándar de contacto para el footer.
     */
    private function ensureFooterContactForm(?int $tenantId): ?Form
    {
        $slug = 'contacto-footer';

        $form = $this->findExactFooterForm($slug, $tenantId);
        if ($form && $form->is_active) {
            return $form;
        }

        $emailTo = '';
        if ($tenantId !== null) {
            if (function_exists('tenant_setting')) {
                $emailTo = (string)(tenant_setting('contact_email', '') ?: tenant_setting('mail_from_address', ''));
            }
            if ($emailTo === '') {
                try {
                    $pdo = \Screenart\Musedock\Database::connect();
                    $stmt = $pdo->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = ? LIMIT 1");
                    $stmt->execute([$tenantId, 'contact_email']);
                    $emailTo = (string)($stmt->fetchColumn() ?: '');
                    if ($emailTo === '') {
                        $stmt->execute([$tenantId, 'mail_from_address']);
                        $emailTo = (string)($stmt->fetchColumn() ?: '');
                    }
                } catch (\Throwable $e) {
                    error_log('ensureFooterContactForm tenant email lookup error: ' . $e->getMessage());
                }
            }
        } elseif (function_exists('setting')) {
            $emailTo = (string)(setting('contact_email', '') ?: setting('site_email', ''));
        } else {
            try {
                $pdo = \Screenart\Musedock\Database::connect();
                $stmt = $pdo->prepare("SELECT value FROM settings WHERE key = ? LIMIT 1");
                $stmt->execute(['contact_email']);
                $emailTo = (string)($stmt->fetchColumn() ?: '');
                if ($emailTo === '') {
                    $stmt->execute(['site_email']);
                    $emailTo = (string)($stmt->fetchColumn() ?: '');
                }
            } catch (\Throwable $e) {
                error_log('ensureFooterContactForm global email lookup error: ' . $e->getMessage());
            }
        }
        if ($emailTo === '') {
            $emailTo = (string)(getenv('MAIL_FROM_ADDRESS') ?: '');
        }

        try {
            if (!$form) {
                $form = Form::create([
                    'tenant_id' => $tenantId,
                    'name' => 'Formulario de Contacto (Footer)',
                    'slug' => $slug,
                    'description' => 'Formulario de contacto público del footer',
                    'submit_button_text' => 'Contactar ahora',
                    'success_message' => 'Gracias, hemos recibido tu mensaje.',
                    'error_message' => 'No se pudo enviar el formulario.',
                    'redirect_url' => '',
                    'email_to' => $emailTo,
                    'email_subject' => 'Nuevo contacto desde el footer',
                    'email_from_name' => '',
                    'email_from_email' => '',
                    'email_reply_to' => '',
                    'send_confirmation_email' => 0,
                    'store_submissions' => 1,
                    'enable_recaptcha' => 0,
                    'form_class' => 'wpcf7-form',
                    'is_active' => 1,
                ]);
            } else {
                $currentEmail = trim((string)($form->email_to ?? ''));
                $envFrom = trim((string)(getenv('MAIL_FROM_ADDRESS') ?: ''));
                $resolvedEmail = $currentEmail;
                if ($currentEmail === '') {
                    $resolvedEmail = $emailTo;
                } elseif ($tenantId !== null && $emailTo !== '') {
                    // Auto-corrección: si el aviso de una web cliente va a una dirección global del CMS
                    // (remitente del .env o contacto/email del sitio principal, p. ej. hello@musedock.com)
                    // y la web ya tiene su propio contacto, el aviso pasa a su dueño.
                    $globals = array_map('strtolower', array_filter([$envFrom, ...$this->globalContactEmails()]));
                    if (in_array(strtolower($currentEmail), $globals, true) && !in_array(strtolower($emailTo), $globals, true)) {
                        $resolvedEmail = $emailTo;
                    }
                }

                $form->update([
                    'is_active' => 1,
                    'email_to' => $resolvedEmail,
                ]);
            }

            $existingFields = $form->fields();
            if (empty($existingFields)) {
                $defaults = [
                    [
                        'field_type' => 'text',
                        'field_name' => 'name',
                        'field_label' => 'Nombre',
                        'placeholder' => 'Nombre',
                        'is_required' => 1,
                        'sort_order' => 1,
                        'is_active' => 1,
                    ],
                    [
                        'field_type' => 'email',
                        'field_name' => 'email',
                        'field_label' => 'Email',
                        'placeholder' => 'Email',
                        'is_required' => 1,
                        'sort_order' => 2,
                        'is_active' => 1,
                    ],
                    [
                        'field_type' => 'textarea',
                        'field_name' => 'message',
                        'field_label' => 'Mensaje',
                        'placeholder' => 'Mensaje',
                        'is_required' => 1,
                        'sort_order' => 3,
                        'is_active' => 1,
                    ],
                    [
                        'field_type' => 'checkbox',
                        'field_name' => 'legal_consent',
                        'field_label' => 'He leído y acepto la Política de Privacidad',
                        'placeholder' => '',
                        'is_required' => 1,
                        'sort_order' => 4,
                        'is_active' => 1,
                    ],
                ];

                foreach ($defaults as $field) {
                    FormField::create(array_merge($field, [
                        'form_id' => $form->id,
                        'help_text' => null,
                        'default_value' => null,
                        'options' => null,
                        'validation_rules' => null,
                        'error_message' => null,
                        'field_class' => null,
                        'wrapper_class' => null,
                        'width' => 'full',
                        'conditional_logic' => null,
                    ]));
                }
            }

            return $form;
        } catch (\Throwable $e) {
            error_log('ensureFooterContactForm error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Destino del aviso. Si el formulario de una web cliente apunta a una dirección global del CMS
     * (p. ej. hello@musedock.com, que se le asignó al crearse cuando la web aún no tenía contacto)
     * y la web ya tiene su propio contact_email, el aviso va a su dueño y el formulario se corrige.
     */
    private function ownerRecipient(Form $form): string
    {
        $current = trim((string)($form->email_to ?? ''));
        if ($form->tenant_id === null || $current === '') {
            return $current;
        }
        try {
            $globals = array_map('strtolower', array_filter([
                trim((string)(getenv('MAIL_FROM_ADDRESS') ?: '')),
                ...$this->globalContactEmails(),
            ]));
            if (!in_array(strtolower($current), $globals, true)) {
                return $current;
            }
            $pdo = \Screenart\Musedock\Database::connect();
            $stmt = $pdo->prepare("SELECT value FROM tenant_settings WHERE tenant_id = ? AND key = 'contact_email' LIMIT 1");
            $stmt->execute([(int)$form->tenant_id]);
            $own = trim((string)($stmt->fetchColumn() ?: ''));
            if ($own === '' || !filter_var($own, FILTER_VALIDATE_EMAIL) || in_array(strtolower($own), $globals, true)) {
                return $current;
            }
            $form->update(['email_to' => $own]);
            error_log("custom-forms: aviso del formulario {$form->id} pasa de {$current} a {$own} (contacto de su web)");

            return $own;
        } catch (\Throwable $e) {
            return $current;
        }
    }

    /**
     * Correos del sitio principal (contact_email y site_email de la tabla settings global).
     * Sirven para saber si el aviso de una web cliente se quedó apuntando al CMS por defecto.
     */
    private function globalContactEmails(): array
    {
        try {
            $pdo = \Screenart\Musedock\Database::connect();
            $stmt = $pdo->query("SELECT value FROM settings WHERE key IN ('contact_email', 'site_email')");
            return array_values(array_filter(array_map('trim', $stmt->fetchAll(\PDO::FETCH_COLUMN) ?: [])));
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Busca el formulario exacto por tenant (sin fallback cruzado).
     */
    private function findExactFooterForm(string $slug, ?int $tenantId): ?Form
    {
        try {
            $pdo = \Screenart\Musedock\Database::connect();
            if ($tenantId === null) {
                $stmt = $pdo->prepare("SELECT * FROM custom_forms WHERE slug = ? AND tenant_id IS NULL LIMIT 1");
                $stmt->execute([$slug]);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM custom_forms WHERE slug = ? AND tenant_id = ? LIMIT 1");
                $stmt->execute([$slug, $tenantId]);
            }

            $row = $stmt->fetch(\PDO::FETCH_OBJ);
            return $row ? new Form($row) : null;
        } catch (\Throwable $e) {
            error_log('findExactFooterForm error: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Genera la respuesta
     */
    private function response(bool $success, string $message, ?string $redirect, bool $isJson, array $errors = [])
    {
        if ($isJson || !empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
            header('Content-Type: application/json');
            echo json_encode([
                'success' => $success,
                'message' => $message,
                'redirect' => $redirect,
                'errors' => $errors
            ]);
            exit;
        }

        // Respuesta tradicional
        if ($success) {
            if ($redirect) {
                header('Location: ' . $redirect);
            } else {
                flash('success', $message);
                header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/'));
            }
        } else {
            flash('error', $message);
            $_SESSION['_form_errors'] = $errors;
            $_SESSION['_old_input'] = $_POST;
            header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/'));
        }
        exit;
    }

    /**
     * Obtiene la IP del cliente
     */
    private function getClientIp(): string
    {
        // Auditoría 2026-10-05: IP real solo vía IPHelper (cabeceras de proxy únicamente desde Cloudflare/proxies de confianza)
        return \Screenart\Musedock\Security\IPHelper::getRealIP();
    }
}
