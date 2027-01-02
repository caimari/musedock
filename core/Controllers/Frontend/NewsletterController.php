<?php

namespace Screenart\Musedock\Controllers\Frontend;

use Screenart\Musedock\Database;
use Screenart\Musedock\Mail\Mailer;
use Screenart\Musedock\Services\NewsletterCampaignService;
use Screenart\Musedock\View;

class NewsletterController
{
    public function subscribe()
    {
        // Auditoría 2026-11-30: cast seguro (un array en el campo daba TypeError/500)
        $csrfToken = self::str($_POST['_csrf'] ?? ($_POST['_token'] ?? ''));
        if (!function_exists('validate_csrf') || !validate_csrf($csrfToken)) {
            $this->finish('error', $this->nlText('err_csrf'));
        }

        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        $email = trim(self::str($_POST['email'] ?? ''));
        $name = trim(self::str($_POST['name'] ?? ''));
        $consent = isset($_POST['newsletter_consent']) ? 1 : 0;
        $ip = $this->clientIp();

        // Antispam básico: limitar intentos por IP en ventana corta
        if ($this->tooManyAttemptsByIp($ip, 15, 10)) {
            \Screenart\Musedock\Security\SecurityEventLog::log('form_abuse');
            $this->finish('error', $this->nlText('err_rate'));
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->finish('error', $this->nlText('err_email'));
        }

        if ($consent !== 1) {
            $this->finish('error', $this->nlText('err_consent'));
        }

        // Antispam sin captcha (mismas señales que el formulario de contacto). Un bot que apunta correos
        // ajenos hace que enviemos confirmaciones a desconocidos y daña la reputación de envío: si parece
        // bot no se guarda ni se envía nada, y se responde lo mismo que a una persona.
        // El mensaje dice quién firma el correo: en una red lo envía el dueño de la lista, no el medio del formulario
        $siteName = function_exists('site_setting') ? site_setting('site_name', 'MuseDock') : 'MuseDock';
        $listSender = \Screenart\Musedock\Services\NewsletterNetwork::confirmationSender($tenantId !== null ? (int) $tenantId : null);
        $senderName = $listSender !== null ? (string) $listSender['name'] : (string) $siteName;
        $okMessage = $this->nlText('sub_ok', $senderName);
        if ($why = $this->looksLikeBot($email, $name, $ip)) {
            error_log('newsletter: alta descartada (' . ($tenantId ?? 'principal') . '): ' . implode(', ', $why));
            \Screenart\Musedock\Security\SecurityEventLog::log('form_abuse');
            $this->finish('success', $okMessage);
        }

        $confirmToken = bin2hex(random_bytes(24));
        $unsubscribeToken = bin2hex(random_bytes(24));
        $ua = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500);
        $sourceUrl = self::str($_POST['_page_url'] ?? ($_SERVER['HTTP_REFERER'] ?? '/'));

        // Red de medios (lista única): si este sitio escribe en la lista de otro (p. ej. Screen AI →
        // Screen Editorial), el suscriptor se guarda UNA vez con el tenant del dueño y se apunta el
        // medio en el que se dio de alta. «Quiero conocer los otros medios» solo deja una marca para
        // ofrecerle elegir después: nunca se le apunta a otros medios sin que los elija.
        $listTenantId = \Screenart\Musedock\Services\NewsletterNetwork::ownerFor($tenantId !== null ? (int) $tenantId : null);
        $isNetwork = $listTenantId !== null;
        if (!$isNetwork) {
            $listTenantId = $tenantId;
        }
        $wantsMore = $isNetwork && !empty($_POST['newsletter_more']) ? 1 : 0;

        // Bombardeo de suscripciones (2026-12-12: 64 altas de bufetes de EE. UU. desde IPs distintas, ninguna
        // confirmada). 1) Los pendientes de más de 7 días se borran: nunca confirmaron. 2) El freno de 5 altas sin
        // confirmar en 24 h por web va más abajo, justo antes de guardar.
        $whereList = $listTenantId === null ? 'tenant_id IS NULL' : 'tenant_id = ?';
        $argsList = $listTenantId === null ? [] : [(int) $listTenantId];
        try {
            $pdoNl = Database::connect();
            $pdoNl->prepare("DELETE FROM newsletter_subscribers WHERE {$whereList} AND status = 'pending' AND confirmed_at IS NULL AND updated_at < NOW() - INTERVAL '7 days'")
                ->execute($argsList);
        } catch (\Throwable $e) {
            error_log('newsletter limpieza de pendientes: ' . $e->getMessage());
        }
        // Texto que se guarda como prueba del consentimiento: el mismo que ve la persona en el formulario y en su
        // idioma (newsletter_consent_parts, v4 desde 2026-12-13: noticias, convocatorias, ofertas e invitaciones
        // de festivales, eventos, plataformas y servicios colaboradores). Antes: v3-red (red) y v1 (sitio suelto), siempre en castellano.
        $consentText = newsletter_consent_text($this->nlLang(), (string) $siteName, $wantsMore === 1);
        $consentVersion = $isNetwork ? 'v6-red' : 'v6';
        $addThisSite = function (int $subscriberId) use ($isNetwork, $tenantId, $sourceUrl): void {
            if ($isNetwork) {
                \Screenart\Musedock\Services\NewsletterNetwork::addSite($subscriberId, (int) $tenantId, $sourceUrl);
            }
        };

        $pdo = Database::connect();
        $driver = $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql') {
            $stmt = $pdo->prepare("SELECT id, status, updated_at FROM newsletter_subscribers WHERE tenant_id " . ($listTenantId === null ? "IS NULL" : "=") . ($listTenantId === null ? "" : " ?") . " AND email = ? LIMIT 1");
            $params = [];
            if ($listTenantId !== null) $params[] = $listTenantId;
            $params[] = $email;
            $stmt->execute($params);
            $existing = $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
        } else {
            $stmt = $pdo->prepare("SELECT id, status, updated_at FROM newsletter_subscribers WHERE " . ($listTenantId === null ? "tenant_id IS NULL" : "tenant_id = ?") . " AND email = ? LIMIT 1");
            $params = [];
            if ($listTenantId !== null) $params[] = $listTenantId;
            $params[] = $email;
            $stmt->execute($params);
            $existing = $stmt->fetch(\PDO::FETCH_ASSOC) ?: null;
        }

        if ($existing && ($existing['status'] ?? '') === 'active') {
            if ($isNetwork && !in_array((int) $tenantId, \Screenart\Musedock\Services\NewsletterNetwork::siteIdsOf((int) $existing['id']), true)) {
                // Ya confirmado en la red: añadir este medio basta (su correo ya está verificado)
                $addThisSite((int) $existing['id']);
                $this->finish('success', $this->nlText('sub_added', $siteName));
            }
            $this->finish('success', $this->nlText('sub_already'));
        }

        // Mismo correo pendiente reenviado en menos de 24 h: no se manda otra confirmación (evita bombardear
        // a alguien con altas repetidas). El enlace del primer correo sigue valiendo.
        if ($existing && ($existing['status'] ?? '') === 'pending' && !empty($existing['updated_at'])
            && strtotime((string) $existing['updated_at']) > time() - 86400) {
            $addThisSite((int) $existing['id']);
            $this->finish('success', $this->nlText('sub_pending', $senderName));
        }

        // Freno: 5 altas sin confirmar en 24 h en ESTA web (2026-12-16: antes contaba toda la lista, y en una red de
        // 16 medios 5 personas en webs distintas cerraban el paso a las demás). Va después de los casos que no envían
        // correo (ya suscrito, ya pendiente). Al pasarse no se guarda ni se envía nada; respuesta igual que a una persona.
        try {
            if ($isNetwork) {
                $st = $pdo->prepare("SELECT COUNT(DISTINCT n.id) FROM newsletter_subscribers n
                    JOIN newsletter_subscriber_sites s ON s.subscriber_id = n.id
                    WHERE n.tenant_id = ? AND s.tenant_id = ? AND n.status = 'pending' AND n.confirmed_at IS NULL AND n.updated_at > ?");
                $st->execute([(int) $listTenantId, (int) $tenantId, date('Y-m-d H:i:s', time() - 86400)]);
            } else {
                $st = $pdo->prepare("SELECT COUNT(*) FROM newsletter_subscribers WHERE {$whereList} AND status = 'pending' AND confirmed_at IS NULL AND updated_at > ?");
                $st->execute(array_merge($argsList, [date('Y-m-d H:i:s', time() - 86400)]));
            }
            $siteBrake = (int) $st->fetchColumn() >= 5;
        } catch (\Throwable $e) {
            $siteBrake = false;
            error_log('newsletter freno por web: ' . $e->getMessage());
        }
        if ($siteBrake) {
            error_log('newsletter: alta descartada (' . ($tenantId ?? 'principal') . '): freno de la web, 5 altas sin confirmar en 24 h');
            $this->finish('success', $okMessage);
        }

        if ($existing) {
            $stmt = $pdo->prepare("UPDATE newsletter_subscribers SET
                name = ?, status = 'pending', confirm_token = ?, unsubscribe_token = ?,
                consent_text = ?, consent_version = ?, consent_at = NOW(), consent_ip = ?, consent_user_agent = ?, source_url = ?,
                confirmed_at = NULL, unsubscribed_at = NULL, updated_at = NOW()
                WHERE id = ?");
            $stmt->execute([$name ?: null, $confirmToken, $unsubscribeToken, $consentText, $consentVersion, $ip, $ua, $sourceUrl, (int)$existing['id']]);
            $subscriberId = (int) $existing['id'];
        } else {
            $stmt = $pdo->prepare("INSERT INTO newsletter_subscribers
                (tenant_id, email, name, status, confirm_token, unsubscribe_token, consent_text, consent_version, consent_at, consent_ip, consent_user_agent, source_url, created_at, updated_at)
                VALUES (?, ?, ?, 'pending', ?, ?, ?, ?, NOW(), ?, ?, ?, NOW(), NOW())");
            $stmt->execute([$listTenantId, $email, $name ?: null, $confirmToken, $unsubscribeToken, $consentText, $consentVersion, $ip, $ua, $sourceUrl]);
            $idStmt = $pdo->prepare('SELECT id FROM newsletter_subscribers WHERE confirm_token = ? LIMIT 1');
            $idStmt->execute([$confirmToken]);
            $subscriberId = (int) $idStmt->fetchColumn();
        }

        if ($isNetwork && $subscriberId > 0) {
            $addThisSite($subscriberId);
            if ($wantsMore) {
                try {
                    $pdo->prepare('UPDATE newsletter_subscribers SET wants_more = 1 WHERE id = ?')->execute([$subscriberId]);
                } catch (\Throwable $e) {
                    error_log('newsletter wants_more: ' . $e->getMessage());
                }
            }
        }

        // En una red de medios confirma el dueño de la lista: su remitente y su dominio, aunque el alta sea en otro medio
        $listUrl = fn (string $path): string => $listSender !== null ? 'https://' . $listSender['domain'] . $path : $this->absoluteUrl($path);
        $listName = $listSender !== null ? $listSender['name'] . ' · ' . $siteName : (string) $siteName;
        $confirmUrl = $listUrl('/newsletter/confirm/' . urlencode($confirmToken));
        $unsubscribeUrl = $listUrl('/newsletter/unsubscribe/' . urlencode($unsubscribeToken));

        // Lista de espera del alta (/register): el correo habla del aviso de apertura, no de la newsletter
        $isWaitlist = \Screenart\Musedock\Services\NewsletterCampaignService::isWaitlist($sourceUrl);
        $confirmUrl .= (strpos($confirmUrl, '?') === false ? '?' : '&') . 'lang=' . $this->nlLang();
        $hello = "<p>" . $this->nlText('mail_hello') . ($name ? ' ' . htmlspecialchars($name) : '') . ",</p>";
        $button = fn (string $label) => "<p><a href='" . htmlspecialchars($confirmUrl) . "' style='display:inline-block;background:#0d6efd;color:#fff;padding:10px 16px;border-radius:6px;text-decoration:none;'>" . $label . "</a></p>";
        // Correo de confirmación: solo el enlace para confirmar; la baja va en los envíos de la newsletter
        $optOut = "<p>" . $this->nlText('mail_optout') . "</p>";

        if ($isWaitlist) {
            $subject = 'Confirma tu email y te avisamos cuando abra ' . $siteName;
            $html = "<h2>Confirma tu email</h2>" . $hello
                  . "<p>Te has apuntado a la lista de espera de <strong>" . htmlspecialchars($siteName) . "</strong>. Confirma tu email y te avisaremos en cuanto abra el alta de nuevos sitios.</p>"
                  . $button('Confirmar mi email')
                  . "<p>Solo te escribiremos para avisarte de la apertura. " . "</p>" . $optOut;
            $text = "Confirma tu email y te avisaremos cuando abra el alta: " . $confirmUrl . "\n"
                  . "Baja directa: " . $unsubscribeUrl;
        } else {
            $subject = $this->nlText('mail_subject');
            $html = "<h2>" . $this->nlText('mail_subject') . "</h2>" . $hello
                  . "<p>" . $this->nlText('mail_body', htmlspecialchars($listName)) . "</p>"
                  . $button($this->nlText('mail_btn')) . $optOut;
            $text = $this->nlText('mail_text') . $confirmUrl . "\n" . $this->nlText('mail_text_optout');
        }

        $this->notifyMaster('alta', $email, $tenantId !== null ? (int) $tenantId : null, $listTenantId !== null ? (int) $listTenantId : null, $ip, $sourceUrl);
        $ownTenant = $tenantId !== null ? (int) $tenantId : null;
        $sent = Mailer::send($email, $subject, $html, $text, null, null, $listSender !== null ? $listSender['id'] : $ownTenant);
        if (!$sent && $listSender !== null) {
            // El correo del dueño ha fallado: que el alta no se pierda, lo intenta el propio medio
            $sent = Mailer::send($email, $subject, $html, $text, null, null, $ownTenant);
        }

        if ($sent) {
            $this->finish('success', $isWaitlist ? 'Revisa tu email y confírmalo: te avisaremos en cuanto abra el alta.' : $okMessage);
        }
        // No salió ningún correo: se quita la espera de 24 h para que el siguiente intento vuelva a enviarlo
        try {
            $pdo->prepare('UPDATE newsletter_subscribers SET updated_at = ? WHERE id = ?')->execute([date('Y-m-d H:i:s', time() - 2 * 86400), $subscriberId]);
        } catch (\Throwable $e) {
            error_log('newsletter reintento: ' . $e->getMessage());
        }
        $this->finish('error', $this->nlText('err_send'));
    }

    /**
     * Respuesta del alta: JSON si el formulario se envió por fetch (Accept: application/json o X-Requested-With),
     * si no, aviso flash y vuelta a la página. Los formularios de widgets y páginas en caché HTML no pueden
     * pintar el flash, por eso se envían por fetch y muestran el mensaje en el sitio.
     */
    private function finish(string $type, string $message): never
    {
        $wantsJson = str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
            || strtolower((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
        if ($wantsJson) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(['ok' => $type === 'success', 'message' => $message], JSON_UNESCAPED_UNICODE);
            exit;
        }
        flash($type, $message);
        header('Location: ' . ($_SERVER['HTTP_REFERER'] ?? '/'));
        exit;
    }

    /** Idiomas de los mensajes, el correo y las páginas de la newsletter. */
    private const NL_LANGS = ['es', 'en', 'de', 'ca', 'fr', 'it', 'el'];

    /**
     * Idioma de la newsletter: el de la página del formulario (campo «lang»), el ?lang= del enlace del correo,
     * si no el del navegador y, por defecto, español.
     */
    private function nlLang(): string
    {
        $l = strtolower(self::str($_GET['lang'] ?? $_POST['lang'] ?? ''));
        if (in_array($l, self::NL_LANGS, true)) {
            return $l;
        }
        // Idioma del sitio (algunos dominios quitan el ?lang= con un 301; p. ej. KulturPress solo en alemán)
        if (function_exists('detectLanguage')) {
            $site = strtolower(substr((string) detectLanguage(), 0, 2));
            if (in_array($site, self::NL_LANGS, true)) {
                return $site;
            }
        }
        foreach (explode(',', (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) as $part) {
            $c = strtolower(substr(trim(explode(';', $part)[0]), 0, 2));
            if (in_array($c, self::NL_LANGS, true)) {
                return $c;
            }
        }

        return 'es';
    }

    /** Texto de las páginas de estado en el idioma de la persona. */
    private function nlText(string $key, string $masked = ''): string
    {
        static $T = [
            'es' => [
                'bad_confirm_t' => 'Enlace no válido',
                'bad_confirm' => 'Este enlace de confirmación no es válido o ya ha caducado. Si quieres suscribirte, vuelve a introducir tu email desde la página de inicio.',
                'wl_already_t' => '¡Ya estabas en la lista!', 'wl_done_t' => '¡Estás en la lista de espera!',
                'wl_done' => 'Gracias por confirmar tu email. Te avisaremos en cuanto abra el alta de nuevos sitios. Puedes darte de baja cuando quieras desde el enlace del correo.',
                'ok_already_t' => '¡Ya estabas suscrito!', 'ok_done_t' => '¡Suscripción confirmada!',
                'ok_already' => 'Tu email ya estaba confirmado. Seguirás recibiendo nuestras novedades.',
                'ok_done' => 'Gracias por confirmar. A partir de ahora recibirás nuestras novedades por email. Puedes darte de baja cuando quieras desde cualquier correo.',
                'prefs_cta' => 'Elegir más medios de la red',
                'prefs_cta_more' => 'Elegir los medios que quiero recibir',
                'prefs_more_hint' => 'Nos dijiste que querías conocer los otros medios de la red: elige cuáles quieres recibir.',
                'prefs_bad' => 'Este enlace de preferencias no es válido o la suscripción no está activa.',
                'confirm_ask_t' => 'Confirma tu email',
                'confirm_ask' => 'Pulsa el botón para confirmar %s. Si no lo pediste tú, cierra esta página y no se hará nada.',
                'bad_unsub_t' => 'Enlace no válido',
                'bad_unsub' => 'Este enlace de baja no es válido o ya ha caducado. Si sigues recibiendo correos, contáctanos y lo resolvemos.',
                'ask_wl_t' => '¿Salir de la lista de espera?', 'ask_t' => '¿Darte de baja de la newsletter?',
                'ask_wl' => 'Si confirmas, %s saldrá de la lista de espera y no te avisaremos cuando abra el alta.',
                'ask' => 'Si confirmas, %s dejará de recibir nuestros correos.',
                'un_already_t' => 'Ya estabas dado de baja', 'un_done_t' => 'Te has dado de baja',
                'un_already' => 'Este email ya no estaba suscrito. No recibirás más correos de nuestra newsletter.',
                'un_wl' => 'Has salido de la lista de espera. No te escribiremos cuando abra el alta.',
                'un_done' => 'Hemos procesado tu baja. No volverás a recibir correos de nuestra newsletter. Sentimos verte marchar.',
                'sub_ok' => '¡Ya casi está! Te hemos enviado un email de «%s» para confirmar tu suscripción: ábrelo y pulsa el botón. Si no te llega en unos minutos, revisa la carpeta de spam, la de promociones u otras bandejas.',
                'sub_pending' => 'Este email ya está apuntado, pero falta confirmarlo. Ya te enviamos el enlace: busca el correo de «%s», también en spam y en promociones, y pulsa el botón. Si no aparece, pasadas 24 horas podrás pedir otro aquí mismo.',
                'sub_added' => 'Listo: %s se ha añadido a tus newsletters.',
                'sub_already' => 'Este email ya está suscrito y confirmado.',
                'err_csrf' => 'La página ha caducado. Recárgala e inténtalo de nuevo.',
                'err_email' => 'Escribe un email válido.',
                'err_consent' => 'Marca la casilla para confirmar que quieres recibir la newsletter.',
                'err_rate' => 'Demasiados intentos desde tu conexión. Espera unos minutos e inténtalo de nuevo.',
                'err_send' => 'No hemos podido enviarte el email de confirmación. Inténtalo de nuevo más tarde.',
                'mail_subject' => 'Confirma tu suscripción', 'mail_hello' => 'Hola',
                'mail_body' => 'Para completar tu alta en la newsletter de <strong>%s</strong>, confirma tu email:',
                'mail_btn' => 'Confirmar suscripción',
                'mail_optout' => 'Si no fuiste tú, ignora este correo y no se te suscribirá.',
                'mail_text' => 'Confirma tu suscripción: ', 'mail_text_optout' => 'Si no fuiste tú, ignora este correo.',
                'pick_intro' => 'Ya estás dentro. Ahora elige qué medios quieres recibir: hemos dejado marcado %s, donde te apuntaste.',
            ],
            'en' => [
                'bad_confirm_t' => 'Invalid link',
                'bad_confirm' => 'This confirmation link is not valid or has expired. If you want to subscribe, enter your email again from the home page.',
                'wl_already_t' => 'You were already on the list!', 'wl_done_t' => 'You are on the waiting list!',
                'wl_done' => 'Thanks for confirming your email. We will let you know as soon as sign-ups open. You can unsubscribe at any time from the link in the email.',
                'ok_already_t' => 'You were already subscribed!', 'ok_done_t' => 'Subscription confirmed!',
                'ok_already' => 'Your email was already confirmed. You will keep receiving our news.',
                'ok_done' => 'Thanks for confirming. From now on you will receive our news by email. You can unsubscribe at any time from any email.',
                'prefs_cta' => 'Choose more outlets from the network',
                'prefs_cta_more' => 'Choose the outlets I want to receive',
                'prefs_more_hint' => 'You told us you wanted to discover the other outlets in the network: choose which ones you want.',
                'prefs_bad' => 'This preferences link is not valid or the subscription is not active.',
                'confirm_ask_t' => 'Confirm your email',
                'confirm_ask' => 'Press the button to confirm %s. If you did not request it, just close this page and nothing will happen.',
                'bad_unsub_t' => 'Invalid link',
                'bad_unsub' => 'This unsubscribe link is not valid or has expired. If you keep receiving emails, contact us and we will sort it out.',
                'ask_wl_t' => 'Leave the waiting list?', 'ask_t' => 'Unsubscribe from the newsletter?',
                'ask_wl' => 'If you confirm, %s will leave the waiting list and we will not notify you when sign-ups open.',
                'ask' => 'If you confirm, %s will stop receiving our emails.',
                'un_already_t' => 'You were already unsubscribed', 'un_done_t' => 'You have unsubscribed',
                'un_already' => 'This email was not subscribed. You will not receive any more emails from our newsletter.',
                'un_wl' => 'You have left the waiting list. We will not write to you when sign-ups open.',
                'un_done' => 'Your unsubscription has been processed. You will not receive any more emails from our newsletter. We are sorry to see you go.',
                'sub_ok' => 'Almost done! We have sent you an email from “%s” to confirm your subscription: open it and press the button. If it does not arrive within a few minutes, check your spam, promotions or other folders.',
                'sub_pending' => 'This email is already signed up but not confirmed yet. We have already sent you the link: look for the email from “%s”, also in spam and promotions, and press the button. If you cannot find it, you can request another one here after 24 hours.',
                'sub_added' => 'Done: %s has been added to your newsletters.',
                'sub_already' => 'This email is already subscribed and confirmed.',
                'err_csrf' => 'The page has expired. Reload it and try again.',
                'err_email' => 'Please enter a valid email.',
                'err_consent' => 'Tick the box to confirm you want to receive the newsletter.',
                'err_rate' => 'Too many attempts from your connection. Wait a few minutes and try again.',
                'err_send' => 'We could not send you the confirmation email. Please try again later.',
                'mail_subject' => 'Confirm your subscription', 'mail_hello' => 'Hello',
                'mail_body' => 'To complete your sign-up to the <strong>%s</strong> newsletter, please confirm your email:',
                'mail_btn' => 'Confirm subscription',
                'mail_optout' => 'If it was not you, just ignore this email and you will not be subscribed.',
                'mail_text' => 'Confirm your subscription: ', 'mail_text_optout' => 'If it was not you, ignore this email.',
                'pick_intro' => 'You are in. Now choose which outlets you want to receive: we have ticked %s, where you signed up.',
            ],
            'de' => [
                'bad_confirm_t' => 'Ungültiger Link',
                'bad_confirm' => 'Dieser Bestätigungslink ist ungültig oder abgelaufen. Wenn Sie sich anmelden möchten, geben Sie Ihre E-Mail auf der Startseite erneut ein.',
                'ok_already_t' => 'Sie waren bereits angemeldet!', 'ok_done_t' => 'Anmeldung bestätigt!',
                'ok_already' => 'Ihre E-Mail war bereits bestätigt. Sie erhalten weiterhin unsere Neuigkeiten.',
                'ok_done' => 'Danke für Ihre Bestätigung. Ab jetzt erhalten Sie unsere Neuigkeiten per E-Mail. Abmeldung jederzeit über jede E-Mail möglich.',
                'prefs_cta' => 'Weitere Medien des Netzwerks wählen',
                'prefs_cta_more' => 'Medien auswählen, die ich erhalten möchte',
                'prefs_more_hint' => 'Sie möchten die anderen Medien des Netzwerks kennenlernen: Wählen Sie aus, welche Sie erhalten möchten.',
                'prefs_bad' => 'Dieser Link zu den Einstellungen ist ungültig oder das Abonnement ist nicht aktiv.',
                'confirm_ask_t' => 'Bestätigen Sie Ihre E-Mail',
                'confirm_ask' => 'Drücken Sie die Schaltfläche, um %s zu bestätigen. Wenn Sie das nicht angefordert haben, schließen Sie einfach diese Seite.',
                'bad_unsub_t' => 'Ungültiger Link',
                'bad_unsub' => 'Dieser Abmeldelink ist ungültig oder abgelaufen. Wenn Sie weiterhin E-Mails erhalten, schreiben Sie uns.',
                'ask_t' => 'Vom Newsletter abmelden?',
                'ask' => 'Wenn Sie bestätigen, erhält %s keine E-Mails mehr von uns.',
                'un_already_t' => 'Sie waren bereits abgemeldet', 'un_done_t' => 'Sie haben sich abgemeldet',
                'un_already' => 'Diese E-Mail war nicht angemeldet. Sie erhalten keine weiteren E-Mails von unserem Newsletter.',
                'un_done' => 'Ihre Abmeldung wurde bearbeitet. Sie erhalten keine E-Mails mehr von unserem Newsletter. Schade, dass Sie gehen.',
                'sub_ok' => 'Fast geschafft! Wir haben Ihnen eine E-Mail von „%s“ zur Bestätigung geschickt: Öffnen Sie sie und drücken Sie die Schaltfläche. Wenn sie in ein paar Minuten nicht ankommt, sehen Sie im Spam-, Werbung- oder einem anderen Ordner nach.',
                'sub_pending' => 'Diese E-Mail ist bereits eingetragen, aber noch nicht bestätigt. Den Link haben wir Ihnen schon geschickt: Suchen Sie die E-Mail von „%s“, auch im Spam- und Werbeordner, und drücken Sie die Schaltfläche. Wenn Sie sie nicht finden, können Sie nach 24 Stunden hier eine neue anfordern.',
                'sub_added' => 'Erledigt: %s wurde zu Ihren Newslettern hinzugefügt.',
                'sub_already' => 'Diese E-Mail ist bereits angemeldet und bestätigt.',
                'err_csrf' => 'Die Seite ist abgelaufen. Laden Sie sie neu und versuchen Sie es noch einmal.',
                'err_email' => 'Bitte geben Sie eine gültige E-Mail ein.',
                'err_consent' => 'Setzen Sie das Häkchen, um zu bestätigen, dass Sie den Newsletter erhalten möchten.',
                'err_rate' => 'Zu viele Versuche von Ihrer Verbindung. Warten Sie ein paar Minuten.',
                'err_send' => 'Wir konnten Ihnen die Bestätigungs-E-Mail nicht senden. Bitte versuchen Sie es später noch einmal.',
                'mail_subject' => 'Bestätigen Sie Ihr Abonnement', 'mail_hello' => 'Hallo',
                'mail_body' => 'Um Ihre Anmeldung zum Newsletter von <strong>%s</strong> abzuschließen, bestätigen Sie bitte Ihre E-Mail:',
                'mail_btn' => 'Abonnement bestätigen',
                'mail_optout' => 'Wenn Sie das nicht waren, ignorieren Sie diese E-Mail einfach; Sie werden nicht angemeldet.',
                'mail_text' => 'Bestätigen Sie Ihr Abonnement: ', 'mail_text_optout' => 'Wenn Sie das nicht waren, ignorieren Sie diese E-Mail.',
                'pick_intro' => 'Sie sind dabei. Wählen Sie jetzt, welche Medien Sie erhalten möchten: %s, wo Sie sich angemeldet haben, ist bereits markiert.',
            ],
            'ca' => [
                'bad_confirm_t' => 'Enllaç no vàlid',
                'bad_confirm' => 'Aquest enllaç de confirmació no és vàlid o ha caducat. Si et vols subscriure, torna a escriure el teu email des de la pàgina d\'inici.',
                'ok_already_t' => 'Ja hi estaves subscrit!', 'ok_done_t' => 'Subscripció confirmada!',
                'ok_already' => 'El teu email ja estava confirmat. Continuaràs rebent les nostres novetats.',
                'ok_done' => 'Gràcies per confirmar. A partir d\'ara rebràs les nostres novetats per email. Te pots donar de baixa quan vulguis des de qualsevol correu.',
                'prefs_cta' => 'Triar més mitjans de la xarxa',
                'prefs_cta_more' => 'Triar els mitjans que vull rebre',
                'prefs_more_hint' => 'Ens vares dir que volies conèixer els altres mitjans de la xarxa: tria quins vols rebre.',
                'prefs_bad' => 'Aquest enllaç de preferències no és vàlid o la subscripció no està activa.',
                'confirm_ask_t' => 'Confirma el teu email',
                'confirm_ask' => 'Pitja el botó per confirmar %s. Si no ho has demanat tu, tanca aquesta pàgina i no es farà res.',
                'bad_unsub_t' => 'Enllaç no vàlid',
                'bad_unsub' => 'Aquest enllaç de baixa no és vàlid o ha caducat. Si continues rebent correus, escriu-nos i ho resoldrem.',
                'ask_t' => 'Et vols donar de baixa de la newsletter?',
                'ask' => 'Si confirmes, %s deixarà de rebre els nostres correus.',
                'un_already_t' => 'Ja estaves donat de baixa', 'un_done_t' => 'T\'has donat de baixa',
                'un_already' => 'Aquest email ja no estava subscrit. No rebràs més correus de la nostra newsletter.',
                'un_done' => 'Hem processat la teva baixa. No tornaràs a rebre correus de la nostra newsletter. Sentim que te\'n vagis.',
                'sub_ok' => 'Ja gairebé està! T\'hem enviat un email de «%s» per confirmar la subscripció: obre\'l i pitja el botó. Si no t\'arriba en uns minuts, mira la carpeta de correu brossa (spam), la de promocions o altres safates.',
                'sub_pending' => 'Aquest email ja està apuntat, però falta confirmar-lo. Ja t\'hem enviat l\'enllaç: cerca el correu de «%s», també a la carpeta de spam i a promocions, i pitja el botó. Si no el trobes, passades 24 hores en podràs demanar un altre aquí mateix.',
                'sub_added' => 'Fet: %s s\'ha afegit a les teves newsletters.',
                'sub_already' => 'Aquest email ja està subscrit i confirmat.',
                'err_csrf' => 'La pàgina ha caducat. Torna-la a carregar i prova-ho de nou.',
                'err_email' => 'Escriu un email vàlid.',
                'err_consent' => 'Marca la casella per confirmar que vols rebre la newsletter.',
                'err_rate' => 'Massa intents des de la teva connexió. Espera uns minuts i torna-ho a provar.',
                'err_send' => 'No t\'hem pogut enviar l\'email de confirmació. Torna-ho a provar més tard.',
                'mail_subject' => 'Confirma la teva subscripció', 'mail_hello' => 'Hola',
                'mail_body' => 'Per completar l\'alta a la newsletter de <strong>%s</strong>, confirma el teu email:',
                'mail_btn' => 'Confirmar subscripció',
                'mail_optout' => 'Si no has estat tu, no facis cas d\'aquest correu i no se\'t subscriurà.',
                'mail_text' => 'Confirma la teva subscripció: ', 'mail_text_optout' => 'Si no has estat tu, no facis cas d\'aquest correu.',
                'pick_intro' => 'Ja hi ets. Ara tria quins mitjans vols rebre: hem deixat marcat %s, on t\'has apuntat.',
            ],
            'fr' => [
                'bad_confirm_t' => 'Lien non valide',
                'bad_confirm' => 'Ce lien de confirmation n’est pas valide ou a expiré. Si vous souhaitez vous abonner, saisissez à nouveau votre e-mail depuis la page d’accueil.',
                'wl_already_t' => 'Vous étiez déjà sur la liste !',
                'wl_done_t' => 'Vous êtes sur la liste d’attente !',
                'wl_done' => 'Merci d’avoir confirmé votre e-mail. Nous vous préviendrons dès l’ouverture des inscriptions. Vous pouvez vous désinscrire à tout moment grâce au lien présent dans l’e-mail.',
                'ok_already_t' => 'Vous étiez déjà abonné !',
                'ok_done_t' => 'Abonnement confirmé !',
                'ok_already' => 'Votre e-mail était déjà confirmé. Vous continuerez à recevoir nos nouveautés.',
                'ok_done' => 'Merci d’avoir confirmé. Vous recevrez désormais nos nouveautés par e-mail. Vous pouvez vous désabonner à tout moment depuis n’importe quel e-mail.',
                'prefs_cta' => 'Choisir d’autres médias du réseau',
                'prefs_cta_more' => 'Choisir les médias que je souhaite recevoir',
                'prefs_more_hint' => 'Vous nous avez dit vouloir découvrir les autres médias du réseau : choisissez ceux que vous souhaitez recevoir.',
                'prefs_bad' => 'Ce lien de préférences n’est pas valide ou l’abonnement n’est pas actif.',
                'confirm_ask_t' => 'Confirmez votre e-mail',
                'confirm_ask' => 'Appuyez sur le bouton pour confirmer %s. Si vous n’êtes pas à l’origine de cette demande, fermez cette page et rien ne se passera.',
                'bad_unsub_t' => 'Lien non valide',
                'bad_unsub' => 'Ce lien de désabonnement n’est pas valide ou a expiré. Si vous continuez à recevoir des e-mails, écrivez-nous et nous réglerons cela.',
                'ask_wl_t' => 'Quitter la liste d’attente ?',
                'ask_t' => 'Vous désabonner de la newsletter ?',
                'ask_wl' => 'Si vous confirmez, %s quittera la liste d’attente et nous ne vous préviendrons pas de l’ouverture des inscriptions.',
                'ask' => 'Si vous confirmez, %s ne recevra plus nos e-mails.',
                'un_already_t' => 'Vous étiez déjà désabonné',
                'un_done_t' => 'Vous êtes désabonné',
                'un_already' => 'Cet e-mail n’était plus abonné. Vous ne recevrez plus d’e-mails de notre newsletter.',
                'un_wl' => 'Vous avez quitté la liste d’attente. Nous ne vous écrirons pas à l’ouverture des inscriptions.',
                'un_done' => 'Votre désabonnement est enregistré. Vous ne recevrez plus d’e-mails de notre newsletter. Nous regrettons de vous voir partir.',
                'sub_ok' => 'C’est presque fait ! Nous vous avons envoyé un e-mail de « %s » pour confirmer votre abonnement : ouvrez-le et appuyez sur le bouton. S’il n’arrive pas d’ici quelques minutes, vérifiez vos courriers indésirables, l’onglet Promotions ou vos autres dossiers.',
                'sub_pending' => 'Cet e-mail est déjà inscrit, mais il reste à le confirmer. Nous vous avons déjà envoyé le lien : cherchez l’e-mail de « %s », y compris dans les courriers indésirables et l’onglet Promotions, puis appuyez sur le bouton. Si vous ne le trouvez pas, vous pourrez en demander un autre ici au bout de 24 heures.',
                'sub_added' => 'C’est fait : %s a été ajouté à vos newsletters.',
                'sub_already' => 'Cet e-mail est déjà abonné et confirmé.',
                'err_csrf' => 'La page a expiré. Rechargez-la et réessayez.',
                'err_email' => 'Saisissez une adresse e-mail valide.',
                'err_consent' => 'Cochez la case pour confirmer que vous souhaitez recevoir la newsletter.',
                'err_rate' => 'Trop de tentatives depuis votre connexion. Patientez quelques minutes et réessayez.',
                'err_send' => 'Nous n’avons pas pu vous envoyer l’e-mail de confirmation. Réessayez plus tard.',
                'mail_subject' => 'Confirmez votre abonnement',
                'mail_hello' => 'Bonjour',
                'mail_body' => 'Pour finaliser votre abonnement à la newsletter de <strong>%s</strong>, confirmez votre e-mail :',
                'mail_btn' => 'Confirmer l’abonnement',
                'mail_optout' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail et vous ne serez pas abonné.',
                'mail_text' => 'Confirmez votre abonnement : ',
                'mail_text_optout' => 'Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail.',
                'pick_intro' => 'Vous êtes abonné. Choisissez maintenant les médias que vous souhaitez recevoir : nous avons laissé coché %s, où vous vous êtes inscrit.',
            ],
            'it' => [
                'bad_confirm_t' => 'Link non valido',
                'bad_confirm' => 'Questo link di conferma non è valido o è scaduto. Se vuoi iscriverti, inserisci di nuovo la tua e-mail dalla home.',
                'wl_already_t' => 'Eri già in lista!',
                'wl_done_t' => 'Sei in lista d’attesa!',
                'wl_done' => 'Grazie per aver confermato la tua e-mail. Ti avviseremo appena apriranno le iscrizioni. Puoi uscire dalla lista in qualsiasi momento dal link presente nell’e-mail.',
                'ok_already_t' => 'Eri già iscritto!',
                'ok_done_t' => 'Iscrizione confermata!',
                'ok_already' => 'La tua e-mail era già confermata. Continuerai a ricevere le nostre novità.',
                'ok_done' => 'Grazie per la conferma. Da ora riceverai le nostre novità via e-mail. Puoi annullare l’iscrizione in qualsiasi momento da qualunque e-mail.',
                'prefs_cta' => 'Scegli altre testate della rete',
                'prefs_cta_more' => 'Scegli le testate che voglio ricevere',
                'prefs_more_hint' => 'Ci hai detto di voler scoprire le altre testate della rete: scegli quelle che vuoi ricevere.',
                'prefs_bad' => 'Questo link delle preferenze non è valido o l’iscrizione non è attiva.',
                'confirm_ask_t' => 'Conferma la tua e-mail',
                'confirm_ask' => 'Premi il pulsante per confermare %s. Se non hai fatto tu questa richiesta, chiudi la pagina e non succederà nulla.',
                'bad_unsub_t' => 'Link non valido',
                'bad_unsub' => 'Questo link per annullare l’iscrizione non è valido o è scaduto. Se continui a ricevere e-mail, scrivici e risolveremo.',
                'ask_wl_t' => 'Vuoi uscire dalla lista d’attesa?',
                'ask_t' => 'Vuoi annullare l’iscrizione alla newsletter?',
                'ask_wl' => 'Se confermi, %s uscirà dalla lista d’attesa e non ti avviseremo quando apriranno le iscrizioni.',
                'ask' => 'Se confermi, %s non riceverà più le nostre e-mail.',
                'un_already_t' => 'L’iscrizione era già annullata',
                'un_done_t' => 'Iscrizione annullata',
                'un_already' => 'Questa e-mail non era più iscritta. Non riceverai altre e-mail della nostra newsletter.',
                'un_wl' => 'Sei uscito dalla lista d’attesa. Non ti scriveremo quando apriranno le iscrizioni.',
                'un_done' => 'Abbiamo annullato la tua iscrizione. Non riceverai altre e-mail della nostra newsletter. Ci dispiace vederti andare via.',
                'sub_ok' => 'Ci siamo quasi! Ti abbiamo inviato un’e-mail da «%s» per confermare l’iscrizione: aprila e premi il pulsante. Se non arriva entro qualche minuto, controlla la posta indesiderata, la scheda Promozioni o le altre cartelle.',
                'sub_pending' => 'Questa e-mail è già registrata, ma manca la conferma. Ti abbiamo già inviato il link: cerca l’e-mail di «%s», anche nella posta indesiderata e nella scheda Promozioni, e premi il pulsante. Se non la trovi, potrai chiederne un’altra qui dopo 24 ore.',
                'sub_added' => 'Fatto: abbiamo aggiunto %s alle tue newsletter.',
                'sub_already' => 'Questa e-mail è già iscritta e confermata.',
                'err_csrf' => 'La pagina è scaduta. Ricaricala e riprova.',
                'err_email' => 'Inserisci un indirizzo e-mail valido.',
                'err_consent' => 'Seleziona la casella per confermare che vuoi ricevere la newsletter.',
                'err_rate' => 'Troppi tentativi dalla tua connessione. Attendi qualche minuto e riprova.',
                'err_send' => 'Non siamo riusciti a inviarti l’e-mail di conferma. Riprova più tardi.',
                'mail_subject' => 'Conferma la tua iscrizione',
                'mail_hello' => 'Ciao',
                'mail_body' => 'Per completare l’iscrizione alla newsletter di <strong>%s</strong>, conferma la tua e-mail:',
                'mail_btn' => 'Conferma l’iscrizione',
                'mail_optout' => 'Se non hai fatto tu questa richiesta, ignora questa e-mail e non verrai iscritto.',
                'mail_text' => 'Conferma la tua iscrizione: ',
                'mail_text_optout' => 'Se non hai fatto tu questa richiesta, ignora questa e-mail.',
                'pick_intro' => 'Ora sei iscritto. Scegli le testate che vuoi ricevere: abbiamo lasciato selezionata %s, dove ti sei iscritto.',
            ],
            'el' => [
                'bad_confirm_t' => 'Μη έγκυρος σύνδεσμος',
                'bad_confirm' => 'Αυτός ο σύνδεσμος επιβεβαίωσης δεν είναι έγκυρος ή έχει λήξει. Αν θέλετε να εγγραφείτε, καταχωρίστε ξανά το e-mail σας από την αρχική σελίδα.',
                'wl_already_t' => 'Ήσασταν ήδη στη λίστα!',
                'wl_done_t' => 'Είστε στη λίστα αναμονής!',
                'wl_done' => 'Ευχαριστούμε που επιβεβαιώσατε το e-mail σας. Θα σας ειδοποιήσουμε μόλις ανοίξουν οι εγγραφές. Μπορείτε να αποχωρήσετε από τη λίστα οποιαδήποτε στιγμή από τον σύνδεσμο που υπάρχει στο e-mail.',
                'ok_already_t' => 'Ήσασταν ήδη εγγεγραμμένοι!',
                'ok_done_t' => 'Η εγγραφή επιβεβαιώθηκε!',
                'ok_already' => 'Το e-mail σας ήταν ήδη επιβεβαιωμένο. Θα συνεχίσετε να λαμβάνετε τα νέα μας.',
                'ok_done' => 'Ευχαριστούμε για την επιβεβαίωση. Από τώρα θα λαμβάνετε τα νέα μας με e-mail. Μπορείτε να διαγραφείτε οποιαδήποτε στιγμή από οποιοδήποτε e-mail.',
                'prefs_cta' => 'Επιλέξτε κι άλλα μέσα του δικτύου',
                'prefs_cta_more' => 'Επιλέξτε τα μέσα που θέλετε να λαμβάνετε',
                'prefs_more_hint' => 'Μας είπατε ότι θέλετε να γνωρίσετε τα άλλα μέσα του δικτύου: επιλέξτε όσα θέλετε να λαμβάνετε.',
                'prefs_bad' => 'Αυτός ο σύνδεσμος προτιμήσεων δεν είναι έγκυρος ή η εγγραφή δεν είναι ενεργή.',
                'confirm_ask_t' => 'Επιβεβαιώστε το e-mail σας',
                'confirm_ask' => 'Πατήστε το κουμπί για να επιβεβαιώσετε το %s. Αν δεν κάνατε εσείς αυτό το αίτημα, κλείστε τη σελίδα και δεν θα συμβεί τίποτα.',
                'bad_unsub_t' => 'Μη έγκυρος σύνδεσμος',
                'bad_unsub' => 'Αυτός ο σύνδεσμος διαγραφής δεν είναι έγκυρος ή έχει λήξει. Αν συνεχίζετε να λαμβάνετε e-mail, γράψτε μας και θα το διορθώσουμε.',
                'ask_wl_t' => 'Θέλετε να αποχωρήσετε από τη λίστα αναμονής;',
                'ask_t' => 'Θέλετε να διαγραφείτε από το newsletter;',
                'ask_wl' => 'Αν επιβεβαιώσετε, το %s θα αφαιρεθεί από τη λίστα αναμονής και δεν θα σας ειδοποιήσουμε όταν ανοίξουν οι εγγραφές.',
                'ask' => 'Αν επιβεβαιώσετε, το %s δεν θα λαμβάνει πλέον τα e-mail μας.',
                'un_already_t' => 'Είχατε ήδη διαγραφεί',
                'un_done_t' => 'Η διαγραφή ολοκληρώθηκε',
                'un_already' => 'Αυτό το e-mail δεν ήταν πλέον εγγεγραμμένο. Δεν θα λαμβάνετε άλλα e-mail από το newsletter μας.',
                'un_wl' => 'Αποχωρήσατε από τη λίστα αναμονής. Δεν θα σας γράψουμε όταν ανοίξουν οι εγγραφές.',
                'un_done' => 'Η διαγραφή σας καταχωρίστηκε. Δεν θα λαμβάνετε άλλα e-mail από το newsletter μας. Λυπούμαστε που φεύγετε.',
                'sub_ok' => 'Σχεδόν τελειώσαμε! Σας στείλαμε ένα e-mail από «%s» για να επιβεβαιώσετε την εγγραφή σας: ανοίξτε το και πατήστε το κουμπί. Αν δεν φτάσει σε λίγα λεπτά, ελέγξτε τα ανεπιθύμητα, την καρτέλα Προωθήσεις ή τους άλλους φακέλους σας.',
                'sub_pending' => 'Αυτό το e-mail είναι ήδη καταχωρισμένο, αλλά δεν έχει επιβεβαιωθεί ακόμη. Σας έχουμε ήδη στείλει τον σύνδεσμο: αναζητήστε το e-mail από «%s», και στα ανεπιθύμητα και στην καρτέλα Προωθήσεις, και πατήστε το κουμπί. Αν δεν το βρίσκετε, μπορείτε να ζητήσετε νέο εδώ μετά από 24 ώρες.',
                'sub_added' => 'Έγινε: προσθέσαμε το %s στα newsletter σας.',
                'sub_already' => 'Αυτό το e-mail είναι ήδη εγγεγραμμένο και επιβεβαιωμένο.',
                'err_csrf' => 'Η σελίδα έληξε. Ανανεώστε τη και δοκιμάστε ξανά.',
                'err_email' => 'Πληκτρολογήστε μια έγκυρη διεύθυνση e-mail.',
                'err_consent' => 'Επιλέξτε το πλαίσιο για να επιβεβαιώσετε ότι θέλετε να λαμβάνετε το newsletter.',
                'err_rate' => 'Πάρα πολλές προσπάθειες από τη σύνδεσή σας. Περιμένετε λίγα λεπτά και δοκιμάστε ξανά.',
                'err_send' => 'Δεν καταφέραμε να σας στείλουμε το e-mail επιβεβαίωσης. Δοκιμάστε ξανά αργότερα.',
                'mail_subject' => 'Επιβεβαιώστε την εγγραφή σας',
                'mail_hello' => 'Γεια σας',
                'mail_body' => 'Για να ολοκληρώσετε την εγγραφή σας στο newsletter του <strong>%s</strong>, επιβεβαιώστε το e-mail σας:',
                'mail_btn' => 'Επιβεβαίωση εγγραφής',
                'mail_optout' => 'Αν δεν κάνατε εσείς αυτό το αίτημα, αγνοήστε αυτό το e-mail και δεν θα εγγραφείτε.',
                'mail_text' => 'Επιβεβαιώστε την εγγραφή σας: ',
                'mail_text_optout' => 'Αν δεν κάνατε εσείς αυτό το αίτημα, αγνοήστε αυτό το e-mail.',
                'pick_intro' => 'Είστε πλέον εγγεγραμμένοι. Επιλέξτε τώρα τα μέσα που θέλετε να λαμβάνετε: αφήσαμε επιλεγμένο το %s, όπου κάνατε την εγγραφή σας.',
            ],
        ];

        return sprintf($T[$this->nlLang()][$key] ?? $T['es'][$key] ?? $key, $masked);
    }

    public function confirm(string $token)
    {
        $pdo = Database::connect();
        $stmt = $pdo->prepare("SELECT * FROM newsletter_subscribers WHERE confirm_token = ? LIMIT 1");
        $stmt->execute([$token]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$row) {
            echo $this->renderStatus(
                'error',
                $this->nlText('bad_confirm_t'),
                $this->nlText('bad_confirm'),
                true
            );
            exit;
        }

        $already = ($row['status'] ?? '') === 'active';

        // Abrir el enlace solo pregunta; el alta se confirma al pulsar el botón (POST). Los antivirus del
        // correo de muchas empresas abren los enlaces solos a los pocos segundos y confirmaban altas que
        // un bot había hecho con correos ajenos (2026-11: 50 «activos» confirmados en 3-48 s).
        if (!$already && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            [$user, $domain] = array_pad(explode('@', (string) $row['email'], 2), 2, '');
            $masked = mb_substr($user, 0, 2) . str_repeat('•', max(1, mb_strlen($user) - 2)) . '@' . $domain;
            echo View::renderTheme('newsletter-status', [
                'nl_state' => 'confirm_subscribe',
                'nl_title' => $this->nlText('confirm_ask_t'),
                'nl_message' => $this->nlText('confirm_ask', $masked),
                'nl_showResubscribe' => false,
                'nl_lang' => $this->nlLang(),
                'nl_action' => $this->absoluteUrl('/newsletter/confirm/' . urlencode($token)),
            ]);
            exit;
        }

        if (!$already) {
            $up = $pdo->prepare("UPDATE newsletter_subscribers SET status = 'active', confirmed_at = NOW(), updated_at = NOW() WHERE id = ?");
            $up->execute([(int)$row['id']]);
            $this->notifyMaster('confirmada', (string) $row['email'], function_exists('tenant_id') && tenant_id() !== null ? (int) tenant_id() : null,
                !empty($row['tenant_id']) ? (int) $row['tenant_id'] : null, (string) ($row['consent_ip'] ?? ''), (string) ($row['source_url'] ?? ''));

            // Copia en Mailchimp si el tenant lo tiene configurado (no corta la confirmación si falla)
            if (!empty($row['tenant_id'])) {
                \Screenart\Musedock\Services\Newsletter\MailchimpSync::subscribe((int) $row['tenant_id'], (string) $row['email'], $row['name'] ?? null);
            }

            // Lista de espera del alta (sitio principal): aviso al administrador por Ajustes → Avisos
            if (empty($row['tenant_id']) && \Screenart\Musedock\Services\NewsletterCampaignService::isWaitlist($row['source_url'] ?? null)) {
                try {
                    $who = htmlspecialchars(trim(($row['name'] ? $row['name'] . ' ' : '') . '<' . $row['email'] . '>'), ENT_QUOTES, 'UTF-8');
                    $total = (int) $pdo->query("SELECT COUNT(*) FROM newsletter_subscribers WHERE tenant_id IS NULL AND status = 'active' AND source_url LIKE '%" . \Screenart\Musedock\Services\NewsletterCampaignService::WAITLIST_MARK . "%'")->fetchColumn();
                    $list = $this->absoluteUrl('/musedock/newsletter?source=waitlist');
                    \Screenart\Musedock\Services\Notifications\NotificationCenter::send('signup_waitlist', [
                        'es' => ['subject' => 'Lista de espera: nueva persona apuntada (' . $total . ')',
                            'html' => "<p><strong>{$who}</strong> se ha apuntado a la lista de espera del alta de sitios y ha confirmado su email.</p><p>En la lista hay ya <strong>{$total}</strong> personas confirmadas.</p><p><a href=\"{$list}\">Ver la lista de espera</a> · Cuando abras el alta, crea una campaña con destinatarios «Solo la lista de espera».</p>"],
                        'en' => ['subject' => 'Waiting list: new sign-up (' . $total . ')',
                            'html' => "<p><strong>{$who}</strong> joined the site sign-up waiting list and confirmed their email.</p><p>There are now <strong>{$total}</strong> confirmed people on the list.</p><p><a href=\"{$list}\">View the waiting list</a> · When you open sign-ups, create a campaign with recipients “Only the waiting list”.</p>"],
                    ]);
                } catch (\Throwable $e) {
                    error_log('Aviso de lista de espera: ' . $e->getMessage());
                }
            }
        }

        if (\Screenart\Musedock\Services\NewsletterCampaignService::isWaitlist($row['source_url'] ?? null)) {
            echo $this->renderStatus(
                'confirmed',
                $this->nlText($already ? 'wl_already_t' : 'wl_done_t'),
                $this->nlText('wl_done'),
                false
            );
            exit;
        }

        // Red de medios: al confirmar se eligen los medios en la misma página (sin otro clic), con el medio
        // donde se apuntó ya marcado. Guardar lleva al formulario de preferencias de siempre.
        if (!empty($row['tenant_id']) && \Screenart\Musedock\Services\NewsletterNetwork::isOwner((int) $row['tenant_id'])
            && !empty($row['unsubscribe_token'])) {
            $N = \Screenart\Musedock\Services\NewsletterNetwork::class;
            $sites = $N::sites((int) $row['tenant_id']);
            $chosen = $N::siteIdsOf((int) $row['id']);
            $names = [];
            foreach ($sites as $s) {
                if (in_array($s['id'], $chosen, true)) {
                    $names[] = $s['name'];
                }
            }
            echo $this->renderPreferences($row, (string) $row['unsubscribe_token'], false, [
                'nl_confirmed_t' => $this->nlText($already ? 'ok_already_t' : 'ok_done_t'),
                'nl_confirmed' => $names ? $this->nlText('pick_intro', implode(', ', $names)) : $this->nlText('prefs_more_hint'),
            ]);
            exit;
        }

        echo $this->renderStatus(
            'confirmed',
            $this->nlText($already ? 'ok_already_t' : 'ok_done_t'),
            $this->nlText($already ? 'ok_already' : 'ok_done'),
            false
        );
        exit;
    }

    /**
     * Preferencias de una lista de red: qué medios recibe. Enlace secreto = token de baja (va en cada correo).
     * GET muestra las casillas; POST (con CSRF) guarda. Desmarcarlo todo = baja de toda la red.
     */
    public function preferences(string $token)
    {
        $pdo = Database::connect();
        $st = $pdo->prepare("SELECT * FROM newsletter_subscribers WHERE unsubscribe_token = ? LIMIT 1");
        $st->execute([$token]);
        $row = $st->fetch(\PDO::FETCH_ASSOC);
        $ownerId = $row && !empty($row['tenant_id']) ? (int) $row['tenant_id'] : 0;

        if (!$row || ($row['status'] ?? '') !== 'active' || !$ownerId
            || !\Screenart\Musedock\Services\NewsletterNetwork::isOwner($ownerId)) {
            echo $this->renderStatus('error', $this->nlText('bad_unsub_t'), $this->nlText('prefs_bad'), false);
            exit;
        }

        $N = \Screenart\Musedock\Services\NewsletterNetwork::class;
        $saved = false;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
            $csrf = self::str($_POST['_csrf'] ?? ($_POST['_token'] ?? ''));
            if (!function_exists('validate_csrf') || !validate_csrf($csrf)) {
                echo $this->renderStatus('error', $this->nlText('bad_unsub_t'), $this->nlText('err_csrf'), false);
                exit;
            }
            $chosen = array_map('intval', (array) ($_POST['sites'] ?? []));
            $left = $N::setSites((int) $row['id'], $ownerId, $chosen, '/newsletter/preferences');
            if (!$left) {
                // Sin ningún medio = baja de toda la red (misma baja que el enlace de los correos)
                $pdo->prepare("UPDATE newsletter_subscribers SET status = 'unsubscribed', unsubscribed_at = NOW(), updated_at = NOW() WHERE id = ?")
                    ->execute([(int) $row['id']]);
                echo $this->renderStatus('unsubscribed', $this->nlText('un_done_t'), $this->nlText('un_done'), true);
                exit;
            }
            $pdo->prepare('UPDATE newsletter_subscribers SET wants_more = 0, updated_at = NOW() WHERE id = ?')->execute([(int) $row['id']]);
            $saved = true;
        }

        echo $this->renderPreferences($row, $token, $saved);
        exit;
    }

    /** Página de elección de medios de una lista de red (preferencias y paso final de la confirmación). */
    private function renderPreferences(array $row, string $token, bool $saved, array $extra = []): string
    {
        $N = \Screenart\Musedock\Services\NewsletterNetwork::class;
        [$user, $domain] = array_pad(explode('@', (string) $row['email'], 2), 2, '');
        return View::renderTheme('newsletter-preferences', array_merge([
            'nl_lang' => $this->nlLang(),
            'nl_email' => mb_substr($user, 0, 2) . str_repeat('•', max(1, mb_strlen($user) - 2)) . '@' . $domain,
            'nl_sites' => $N::sites((int) $row['tenant_id']),
            'nl_chosen' => $N::siteIdsOf((int) $row['id']),
            'nl_saved' => $saved,
            'nl_action' => $this->absoluteUrl('/newsletter/preferences/' . urlencode($token)),
            'nl_unsubscribe' => $this->absoluteUrl('/newsletter/unsubscribe/' . urlencode($token)) . '?lang=' . $this->nlLang(),
        ], $extra));
    }

    public function unsubscribe(string $token)
    {
        $pdo = Database::connect();
        $stmt = $pdo->prepare("SELECT id, status, email, source_url, tenant_id FROM newsletter_subscribers WHERE unsubscribe_token = ? LIMIT 1");
        $stmt->execute([$token]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);

        if (!$row) {
            echo $this->renderStatus(
                'error',
                $this->nlText('bad_unsub_t'),
                $this->nlText('bad_unsub'),
                false
            );
            exit;
        }

        $already = ($row['status'] ?? '') === 'unsubscribed';
        $isWaitlist = \Screenart\Musedock\Services\NewsletterCampaignService::isWaitlist($row['source_url'] ?? null);

        // Abrir el enlace solo pregunta: la baja se hace al pulsar el botón (POST). Así un clic sin querer
        // o el antivirus del correo, que abre los enlaces solo, no dan de baja a nadie.
        if (!$already && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            [$user, $domain] = array_pad(explode('@', (string) $row['email'], 2), 2, '');
            $masked = mb_substr($user, 0, 2) . str_repeat('•', max(1, mb_strlen($user) - 2)) . '@' . $domain;
            echo View::renderTheme('newsletter-status', [
                'nl_state' => 'confirm_unsubscribe',
                'nl_title' => $this->nlText($isWaitlist ? 'ask_wl_t' : 'ask_t'),
                'nl_message' => $this->nlText($isWaitlist ? 'ask_wl' : 'ask', $masked),
                'nl_showResubscribe' => false,
                'nl_lang' => $this->nlLang(),
                'nl_action' => $this->absoluteUrl('/newsletter/unsubscribe/' . urlencode($token)),
            ]);
            exit;
        }

        if (!$already) {
            $up = $pdo->prepare("UPDATE newsletter_subscribers SET status = 'unsubscribed', unsubscribed_at = NOW(), updated_at = NOW() WHERE id = ?");
            $up->execute([(int)$row['id']]);
            if (!empty($row['tenant_id'])) {
                \Screenart\Musedock\Services\Newsletter\MailchimpSync::unsubscribe((int) $row['tenant_id'], (string) $row['email']);
            }
        }

        echo $this->renderStatus(
            'unsubscribed',
            $this->nlText($already ? 'un_already_t' : 'un_done_t'),
            $already
                ? $this->nlText('un_already')
                : ($isWaitlist ? $this->nlText('un_wl') : $this->nlText('un_done')),
            true
        );
        exit;
    }

    /**
     * Renderiza la página de estado del newsletter (confirmación / baja / error).
     */
    private function renderStatus(string $state, string $title, string $message, bool $showResubscribe, array $extra = []): string
    {
        return View::renderTheme('newsletter-status', array_merge([
            'nl_state' => $state,
            'nl_title' => $title,
            'nl_message' => $message,
            'nl_showResubscribe' => $showResubscribe,
            'nl_lang' => $this->nlLang(),
        ], $extra));
    }

    public function trackOpen(string $token)
    {
        if ($token !== '') {
            NewsletterCampaignService::markOpenByToken($token);
        }

        // Pixel GIF transparente 1x1
        $gif = base64_decode('R0lGODlhAQABAPAAAAAAAAAAACH5BAEAAAAALAAAAAABAAEAAAICRAEAOw==');
        header('Content-Type: image/gif');
        header('Content-Length: ' . strlen($gif));
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        echo $gif;
        exit;
    }

    public function trackClick(string $token)
    {
        if ($token !== '') {
            NewsletterCampaignService::markClickByToken($token);
        }

        // Auditoría 2026-11-30: antes redirigía a cualquier http(s) aunque el token no existiera (open redirect).
        // Ahora: firma HMAC válida de (token, url) → destino; sin firma (correos antiguos) → solo si la url está en
        // el HTML de la campaña de ese token o su host es el propio sitio; en otro caso, a la portada.
        $url = is_string($_GET['url'] ?? null) ? trim($_GET['url']) : '';
        $sig = is_string($_GET['sig'] ?? null) ? trim($_GET['sig']) : '';
        $target = '/';
        if ($url !== '' && filter_var($url, FILTER_VALIDATE_URL) && preg_match('#^https?://#i', $url)
            && !preg_match('/[\x00-\x1f\x7f]/', $url)) {
            if ($sig !== '' && NewsletterCampaignService::isValidClickSignature($token, $url, $sig)) {
                $target = $url;
            } elseif ($this->isOwnHost((string)parse_url($url, PHP_URL_HOST))
                || NewsletterCampaignService::urlBelongsToTrackedCampaign($token, $url)) {
                $target = $url;
            }
        }

        header('Location: ' . $target, true, 302);
        exit;
    }

    /** Valor de entrada como cadena: arrays u objetos (p. ej. ?lang[]=x) se tratan como cadena vacía */
    private static function str($v): string
    {
        return is_scalar($v) ? (string)$v : '';
    }

    /** true si el host es el del sitio actual, el dominio del tenant o el de APP_URL (con o sin www.) */
    private function isOwnHost(string $host): bool
    {
        $norm = static function ($h): string {
            $h = strtolower(trim((string)$h));
            $h = preg_replace('/:\d+$/', '', $h);
            return (string)preg_replace('/^www\./', '', $h);
        };
        $host = $norm($host);
        if ($host === '') {
            return false;
        }
        $own = [
            $norm($_SERVER['HTTP_HOST'] ?? ''),
            $norm(parse_url((string)(getenv('APP_URL') ?: ''), PHP_URL_HOST) ?: ''),
        ];
        $tenant = function_exists('tenant') ? tenant() : null;
        if (is_array($tenant) && !empty($tenant['domain'])) {
            $own[] = $norm($tenant['domain']);
        }
        return in_array($host, array_filter($own), true);
    }

    private function absoluteUrl(string $path): string
    {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = $_SERVER['HTTP_HOST'] ?? parse_url((string)(getenv('APP_URL') ?: ''), PHP_URL_HOST) ?: 'localhost';
        return $scheme . '://' . $host . $path;
    }

    private function clientIp(): string
    {
        // Auditoría 2026-10-05: IP real solo vía IPHelper (cabeceras de proxy únicamente desde Cloudflare/proxies de confianza)
        return \Screenart\Musedock\Security\IPHelper::getRealIP();
    }

    /**
     * Señales de bot en un alta (lista de motivos; vacía = parece persona). Sin captcha:
     *  - campo trampa _hp_web relleno; hora de carga _ft firmada que falta, es falsa o tiene < 3 s
     *    (los tres formularios de alta la llevan y /csrf-token la renueva en páginas cacheadas);
     *  - enlace, HTML o «* * *» en el nombre; correo temporal;
     *  - la misma IP con 3 altas en una hora o 5 en un día.
     */
    private function looksLikeBot(string $email, string $name, string $ip): array
    {
        $why = [];
        if (!class_exists(\CustomForms\Models\SpamGuard::class)) {
            $file = dirname(__DIR__, 3) . '/modules/custom-forms/models/SpamGuard.php';
            if (!is_file($file)) {
                return $why;
            }
            require_once $file;
        }
        $G = \CustomForms\Models\SpamGuard::class;

        if (trim((string) ($_POST[$G::TRAP_FIELD] ?? '')) !== '') {
            $why[] = 'campo trampa relleno';
        }
        // Navegador mal formado (2026-12-21: 29 altas falsas en 3 días, casi todas por Tor, con el User-Agent
        // entre comillas). Ningún navegador real lo envía vacío ni empezando por comillas.
        $agent = trim(self::str($_SERVER['HTTP_USER_AGENT'] ?? ''));
        if ($agent === '' || $agent[0] === '"' || $agent[0] === "'") {
            $why[] = 'navegador mal formado';
        }
        // Prueba de JavaScript, obligatoria en todas las altas (2026-12-12): los layouts default y musedock añaden a
        // cualquier formulario de newsletter _js = sello de tiempo al revés al escribir o enviar; un bot que
        // reenvía el HTML no la trae. Sin JavaScript no hay alta (se responde igual que a una persona).
        $ft = is_scalar($_POST[$G::TOKEN_FIELD] ?? null) ? (string) $_POST[$G::TOKEN_FIELD] : '';
        $js = is_scalar($_POST['_js'] ?? null) ? (string) $_POST['_js'] : '';
        if ($ft === '' || !hash_equals(strrev($ft), $js)) {
            $why[] = 'sin prueba de JavaScript';
        }
        // Cloudflare Turnstile (2026-12-23), solo en los dominios de storage/turnstile.json: frena los navegadores
        // automáticos que sí ejecutan JavaScript (bombardeo de altas con correos ajenos, calentadores de buzones).
        if ($why === [] && \Screenart\Musedock\Services\Turnstile::verifyRequest($ip) === false) {
            $why[] = 'Turnstile no superado';
        }
        $age = $G::tokenAge(is_scalar($_POST[$G::TOKEN_FIELD] ?? null) ? (string) $_POST[$G::TOKEN_FIELD] : null);
        if ($age === null) {
            $why[] = 'sin sello de tiempo';
        } elseif ($age < $G::MIN_SECONDS) {
            $why[] = "enviado en {$age} s";
        }

        // Reutiliza las reglas de contenido del formulario de contacto (nombre, correo temporal)
        $v = $G::evaluate(['name' => $name, 'email' => $email, 'message' => ''], 60);
        foreach ($v['reasons'] as $r) {
            $why[] = $r;
        }

        try {
            $pdo = Database::connect();
            $st = $pdo->prepare("SELECT
                    COUNT(*) FILTER (WHERE GREATEST(created_at, updated_at) > NOW() - INTERVAL '1 hour'),
                    COUNT(*)
                FROM newsletter_subscribers WHERE consent_ip = ? AND GREATEST(created_at, updated_at) > NOW() - INTERVAL '24 hours'");
            $st->execute([$ip]);
            [$h1, $d1] = $st->fetch(\PDO::FETCH_NUM) ?: [0, 0];
            if ((int) $h1 >= 3) {
                $why[] = '3 altas de la misma IP en 1 h';
            } elseif ((int) $d1 >= 5) {
                $why[] = '5 altas de la misma IP en 24 h';
            }
        } catch (\Throwable $e) {
            // sin base de datos no se bloquea por IP
        }

        // Misma IP con un mensaje de contacto marcado como spam en la última hora: los bots que cargan la
        // página y esperan (pasan el sello de tiempo) rellenan contacto y newsletter seguidos (2026-11-29).
        try {
            $st = Database::connect()->prepare("SELECT COUNT(*) FROM custom_form_submissions WHERE ip_address = ? AND is_spam = 1 AND created_at > ?");
            $st->execute([$ip, date('Y-m-d H:i:s', time() - 3600)]);
            if ((int) $st->fetchColumn() > 0) {
                $why[] = 'la misma IP acaba de enviar spam por el formulario de contacto';
            }
        } catch (\Throwable $e) {
            // sin la tabla de formularios no se aplica
        }

        return $why;
    }

    /**
     * Limita intentos por IP para reducir abuso/bots.
     */
    /**
     * Aviso interno de cada alta y cada confirmación a master@musedock.com (petición del usuario 2026-12-12:
     * vigilar el spam). Ajuste global `newsletter_notify_email` para cambiar el destino (vacío = sin aviso).
     * Nunca corta el alta si falla.
     */
    private function notifyMaster(string $event, string $email, ?int $siteTenantId, ?int $listTenantId, string $ip, string $sourceUrl): void
    {
        try {
            $to = function_exists('setting') ? (string) setting('newsletter_notify_email', 'master@musedock.com') : 'master@musedock.com';
            if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
                return;
            }
            $pdo = Database::connect();
            $name = static function (?int $id) use ($pdo): string {
                if ($id === null) { return 'musedock.com (principal)'; }
                $st = $pdo->prepare('SELECT domain FROM tenants WHERE id = ?');
                $st->execute([$id]);
                return (string) ($st->fetchColumn() ?: ('tenant ' . $id)) . " (t{$id})";
            };
            $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
            $site = $siteTenantId !== null ? $name($siteTenantId) : ($host !== '' ? $host : $name(null));
            $list = $name($listTenantId);
            $e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
            $title = $event === 'confirmada' ? 'Newsletter: alta CONFIRMADA' : 'Newsletter: nueva alta (pendiente de confirmar)';
            $subject = $title . ' · ' . $site;
            $rows = ['Correo' => $email, 'Medio' => $site, 'Lista' => $list, 'IP' => $ip, 'Página' => $sourceUrl, 'Fecha' => date('Y-m-d H:i:s') . ' UTC'];
            $html = '<h3 style="margin:0 0 10px">' . $e($title) . '</h3><table cellpadding="4" style="border-collapse:collapse;font-size:14px">';
            $text = $title . "\n";
            foreach ($rows as $k => $v) {
                $html .= '<tr><td style="color:#666">' . $e($k) . '</td><td><strong>' . $e($v) . '</strong></td></tr>';
                $text .= $k . ': ' . $v . "\n";
            }
            $html .= '</table>' . ($event === 'alta' ? '<p style="color:#666;font-size:12px">Si no confirma en 7 días se borra sola. Si ves muchas seguidas de desconocidos, es spam.</p>' : '');
            Mailer::send($to, $subject, $html, $text, null, null, null);
        } catch (\Throwable $ex) {
            error_log('newsletter aviso interno: ' . $ex->getMessage());
        }
    }

    private function tooManyAttemptsByIp(string $ip, int $minutes, int $maxAttempts): bool
    {
        try {
            $pdo = Database::connect();
            $driver = (string)$pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
            if ($driver === 'mysql') {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM newsletter_subscribers WHERE consent_ip = ? AND created_at >= DATE_SUB(NOW(), INTERVAL {$minutes} MINUTE)");
            } else {
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM newsletter_subscribers WHERE consent_ip = ? AND created_at >= (NOW() - INTERVAL '{$minutes} minutes')");
            }
            $stmt->execute([$ip]);
            return ((int)$stmt->fetchColumn()) >= $maxAttempts;
        } catch (\Throwable $e) {
            // Si hay error, no bloquear todo el flujo.
            return false;
        }
    }
}
