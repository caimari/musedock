<?php

namespace Modules\InstagramGallery\Controllers\Tenant;

use Modules\InstagramGallery\Models\InstagramConnection;
use Modules\InstagramGallery\Models\InstagramPost;
use Modules\InstagramGallery\Models\InstagramSetting;
use Modules\InstagramGallery\Services\InstagramApiService;
use Screenart\Musedock\View;
use Exception;

class ConnectionController
{
    protected $pdo;
    protected $tenantId;

    /**
     * Prefijo de URL del panel ("admin" para tenants, "musedock" para
     * el superadmin del CMS principal). El Superadmin controller lo
     * sobreescribe en su constructor.
     */
    protected string $basePath;

    /**
     * URL callback legacy ("/admin/instagram/callback" o
     * "/musedock/instagram/callback") — la registrada en Meta desde
     * versiones antiguas. La mantenemos para no romper OAuth.
     */
    protected string $legacyCallbackPath;

    public function __construct()
    {
        require_once dirname(__DIR__, 2) . '/services/load.php';
        \Modules\InstagramGallery\Services\PanelScope::redirectMainDomainToSuperadmin();
        $this->pdo = \Screenart\Musedock\Database::connect();
        InstagramConnection::setPdo($this->pdo);
        InstagramPost::setPdo($this->pdo);
        InstagramSetting::setPdo($this->pdo);

        // Por defecto: tenant. El Superadmin sobreescribe esto.
        $this->basePath = function_exists('admin_path') ? admin_path() : 'admin';
        $this->tenantId = function_exists('tenant_id') ? (tenant_id() ?? 1) : 1;
        $this->legacyCallbackPath = '/' . $this->basePath . '/instagram/callback';
    }

    /**
     * Verificar si el usuario actual tiene un permiso específico
     * Si no lo tiene, redirige con mensaje de error
     */
    protected function checkPermission(string $permission): void
    {
        if (!userCan($permission)) {
            flash('error', __instagram('errors.permission_denied'));
            header('Location: /' . $this->basePath . '/dashboard');
            exit;
        }
    }

    /**
     * Devuelve true si la conexión pertenece al scope actual.
     * - Tenant: la conexión es suya (tenant_id === $this->tenantId) O global (null).
     * - Superadmin: la conexión es global (tenant_id === null) EXCLUSIVAMENTE.
     */
    /**
     * Auditoría 2026-10-05: para MODIFICAR una conexión, debe ser del propio ámbito
     * (un tenant ya no puede sobrescribir las conexiones globales compartidas).
     */
    protected function connectionOwnedForWrite(InstagramConnection $conn): bool
    {
        return $this->tenantId === null ? $conn->tenant_id === null : $conn->tenant_id === $this->tenantId;
    }

    protected function connectionBelongsToScope(InstagramConnection $conn): bool
    {
        if ($this->tenantId === null) {
            // Superadmin: sólo cuentas globales.
            return $conn->tenant_id === null;
        }
        // Tenant: cuentas propias o compartidas que tenga asignadas.
        return $conn->usableBy((int) $this->tenantId);
    }

    /**
     * Redirect de /admin/social-publisher/settings → /admin/social-publisher
     * (la página antigua desapareció al fundir todo en una sola).
     */
    public function settingsRedirect()
    {
        redirect('/' . $this->basePath . '/social-publisher');
    }

    /**
     * Redirect de rutas antiguas (prefijo /admin/instagram) al nuevo
     * prefijo /admin/social-publisher. Mantiene bookmarks viejos.
     */
    public function legacyRedirect()
    {
        redirect('/' . $this->basePath . '/social-publisher');
    }

    /**
     * Página única del módulo: lista de cuentas con sus credenciales y
     * acciones integradas. Sustituye a la antigua pantalla de Settings.
     */
    public function index()
    {
        $this->checkPermission('instagram.view');
        $connections = InstagramConnection::getByTenant($this->tenantId, true);

        return View::renderModule('instagram-gallery', 'tenant.instagram.index', [
            'connections' => $connections,
            'tenantId' => $this->tenantId,
            'basePath' => $this->basePath,
        ]);
    }

    /**
     * Guardar (crear o actualizar) credenciales de una conexión.
     * Si no existe todavía la conexión (wizard "nueva cuenta"), crea un
     * borrador pendiente de OAuth. Si ya existe, actualiza sus credenciales.
     */
    public function saveCredentials()
    {
        $this->checkPermission('instagram.edit');
        header('Content-Type: application/json; charset=utf-8');

        $connectionId = (int)($_POST['connection_id'] ?? 0);
        $appId = trim($_POST['app_id'] ?? '');
        $appSecret = trim($_POST['app_secret'] ?? '');
        $redirectUri = trim($_POST['redirect_uri'] ?? '');

        if ($redirectUri === '') {
            $redirectUri = url($this->legacyCallbackPath);
        }
        if (!preg_match('/^[0-9]{6,}$/', $appId)) {
            echo json_encode(['ok' => false, 'message' => 'El App ID debe ser numérico.']);
            return;
        }
        $conn = $connectionId > 0 ? InstagramConnection::find($connectionId) : null;
        if ($connectionId > 0 && (!$conn || !$this->connectionOwnedForWrite($conn))) {
            echo json_encode(['ok' => false, 'message' => 'Conexión no encontrada']);
            return;
        }
        // Otra cuenta del mismo ámbito con la misma app de Meta: se reutilizan sus claves sin volver a pegarlas
        $same = null;
        foreach (InstagramConnection::getByTenant($this->tenantId, false) as $other) {
            if ($other->app_id === $appId && !empty($other->app_secret) && $this->connectionOwnedForWrite($other) && (!$conn || $other->id !== $conn->id)) {
                $same = $other;
                break;
            }
        }
        // Vacío = conservar la clave guardada (nunca se envía al navegador)
        if ($appSecret === '') {
            $appSecret = $conn && $conn->app_id === $appId ? (string) $conn->app_secret : (string) ($same->app_secret ?? '');
        }
        if (strlen($appSecret) < 20) {
            echo json_encode(['ok' => false, 'message' => 'Falta la clave secreta de Instagram (o parece demasiado corta).']);
            return;
        }
        $fb = ['fb_app_id' => trim((string) ($_POST['fb_app_id'] ?? '')), 'fb_config_id' => trim((string) ($_POST['fb_config_id'] ?? '')), 'fb_app_secret' => trim((string) ($_POST['fb_app_secret'] ?? ''))];
        foreach (['fb_app_id' => 'El identificador de la app de Facebook', 'fb_config_id' => 'El identificador de configuración de Facebook'] as $field => $label) {
            if ($fb[$field] !== '' && !preg_match('/^[0-9]{6,}$/', $fb[$field])) {
                echo json_encode(['ok' => false, 'message' => $label . ' debe ser numérico.']);
                return;
            }
        }
        if ($fb['fb_app_secret'] === '' && $fb['fb_app_id'] !== '') {
            $fb['fb_app_secret'] = $conn && $conn->fb_app_id === $fb['fb_app_id'] ? (string) $conn->fb_app_secret : (string) ($same && $same->fb_app_id === $fb['fb_app_id'] ? $same->fb_app_secret : '');
        }
        // Sistema de Meta: «instagram» (apps antiguas) o «unified» (apps nuevas, con identificador de configuración)
        $loginType = ($_POST['login_type'] ?? '') === 'unified' ? 'unified' : 'instagram';
        $igConfigId = trim((string) ($_POST['ig_config_id'] ?? ''));
        if ($loginType === 'unified') {
            if (!preg_match('/^[0-9]{6,}$/', $igConfigId)) {
                echo json_encode(['ok' => false, 'message' => 'Con el inicio de sesión unificado hace falta el identificador de configuración de Instagram (numérico).']);
                return;
            }
            // Misma app para la Página: si no se indica otra, se reutilizan sus claves
            if ($fb['fb_app_id'] === '' && $fb['fb_config_id'] !== '') {
                $fb['fb_app_id'] = $appId;
                $fb['fb_app_secret'] = $appSecret;
            }
        } else {
            $igConfigId = '';
        }
        $fb = array_map(static fn ($v) => $v !== '' ? $v : null, $fb);
        $login = ['login_type' => $loginType, 'ig_config_id' => $igConfigId !== '' ? $igConfigId : null];

        if ($conn) {
            $conn->update([
                'app_id' => $appId,
                'app_secret' => $appSecret,
                'redirect_uri' => $redirectUri,
            ] + $fb + $login);
            echo json_encode(['ok' => true, 'message' => 'Credenciales guardadas.', 'connection_id' => $conn->id]);
            return;
        }

        // Crear borrador sin OAuth todavía (placeholder — se rellenará en el callback).
        $draftIgUserId = 'draft-' . bin2hex(random_bytes(6));
        $new = InstagramConnection::create([
            'tenant_id' => $this->tenantId,
            'user_id' => $_SESSION['user_id'] ?? null,
            'app_id' => $appId,
            'app_secret' => $appSecret,
            'redirect_uri' => $redirectUri,
            'instagram_user_id' => $draftIgUserId,
            'username' => 'pendiente',
            'access_token' => '',
            'token_expires_at' => date('Y-m-d H:i:s', time() + 60), // se sobrescribe en callback
            'is_active' => 0,
        ]);
        $new->update($fb + $login);
        echo json_encode([
            'ok' => true,
            'message' => 'Credenciales guardadas. Ahora pulsa «Conectar con Instagram» para autorizar.',
            'connection_id' => $new->id,
        ]);
    }

    /**
     * Redirigir a Instagram OAuth. Siempre en el contexto de una conexión
     * concreta (id en la URL), para que el callback sepa a cuál pertenece.
     */
    public function connect()
    {
        $this->checkPermission('instagram.create');

        $connectionId = isset($_GET['connection_id']) ? (int)$_GET['connection_id'] : 0;
        if ($connectionId <= 0) {
            $_SESSION['error'] = 'Falta el identificador de conexión. Guarda primero las credenciales.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        $conn = InstagramConnection::find($connectionId);
        if (!$conn || !$this->connectionOwnedForWrite($conn)) {
            $_SESSION['error'] = 'Conexión no encontrada';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }
        if (empty($conn->app_id) || empty($conn->app_secret)) {
            $_SESSION['error'] = 'Esta conexión no tiene credenciales guardadas todavía.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        $redirectUri = $conn->redirect_uri ?: url($this->legacyCallbackPath);

        $state = InstagramApiService::generateState();
        $_SESSION['instagram_oauth_state'] = $state;
        $_SESSION['instagram_oauth_tenant_id'] = $this->tenantId;
        $_SESSION['instagram_oauth_connection_id'] = $conn->id;

        if ($conn->isUnified() && empty($conn->ig_config_id)) {
            $_SESSION['error'] = 'Falta el identificador de configuración del inicio de sesión unificado. Edita las credenciales.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }
        redirect(InstagramApiService::forConnection($conn, $redirectUri)->getAuthorizationUrl($state));
    }

    /**
     * Handle OAuth callback from Instagram
     */
    public function callback()
    {
        $this->checkPermission('instagram.create');
        // Validate state
        $receivedState = $_GET['state'] ?? '';
        $expectedState = $_SESSION['instagram_oauth_state'] ?? '';

        if (!InstagramApiService::validateState($receivedState, $expectedState)) {
            // Vuelta repetida (doble clic o recarga mientras la primera aún consultaba a Meta): el código
            // ya se usó; si quedó una elección de cuenta pendiente, se lleva a ella sin dar error.
            if ($expectedState === '' && !empty($_SESSION['ig_pending']['connection_id'])) {
                redirect('/' . $this->basePath . '/social-publisher?ig_pick=' . (int) $_SESSION['ig_pending']['connection_id']);
                return;
            }
            if ($expectedState === '' && isset($_GET['code']) && !empty($_SESSION['success'])) {
                redirect('/' . $this->basePath . '/social-publisher');
                return;
            }
            $_SESSION['error'] = __instagram('connection.invalid_state');
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        $tenantId = $_SESSION['instagram_oauth_tenant_id'] ?? $this->tenantId;
        $connectionId = (int)($_SESSION['instagram_oauth_connection_id'] ?? 0);
        unset($_SESSION['instagram_oauth_state']);
        unset($_SESSION['instagram_oauth_tenant_id']);
        unset($_SESSION['instagram_oauth_connection_id']);

        if (isset($_GET['error'])) {
            $errorDescription = $_GET['error_description'] ?? $_GET['error'];
            $_SESSION['error'] = 'OAuth cancelado o rechazado: ' . $errorDescription;
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        $code = $_GET['code'] ?? '';
        if (!$code) {
            $_SESSION['error'] = 'Instagram no devolvió ningún código de autorización.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        $conn = $connectionId > 0 ? InstagramConnection::find($connectionId) : null;
        if (!$conn || !$this->connectionOwnedForWrite($conn)) {
            $_SESSION['error'] = 'No se encontró la conexión en curso. Vuelve a empezar el proceso.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }
        if (empty($conn->app_id) || empty($conn->app_secret)) {
            $_SESSION['error'] = 'La conexión no tiene credenciales guardadas.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        try {
            $redirectUri = $conn->redirect_uri ?: url($this->legacyCallbackPath);
            $api = InstagramApiService::forConnection($conn, $redirectUri)->forAccount(null);

            $tokenData = $api->getAccessToken($code);
            if ($conn->isUnified()) {
                // Inicio de sesión unificado: Meta da un permiso y la lista de cuentas que puede usar
                $accounts = $api->unifiedAccounts($tokenData['access_token']);
                if (!$accounts) {
                    throw new Exception('Meta no ha dado acceso a ninguna cuenta de Instagram. En la ventana de Meta, marca la cuenta al elegir los activos, y comprueba que la configuración incluye «Cuenta de Instagram» y el permiso instagram_content_publish.');
                }
                $same = array_values(array_filter($accounts, fn ($a) => $a['id'] === $conn->instagram_user_id));
                if (count($accounts) > 1 && !$same) {
                    $_SESSION['ig_pending'] = ['connection_id' => $conn->id, 'tenant_id' => $tenantId, 'token' => $tokenData, 'accounts' => $accounts];
                    $_SESSION['success'] = 'Meta ha autorizado varias cuentas de Instagram. Elige cuál es esta.';
                    redirect('/' . $this->basePath . '/social-publisher?ig_pick=' . $conn->id);
                    return;
                }
                $this->finishInstagramLink($conn, $tenantId, $api, $tokenData, ($same[0] ?? $accounts[0])['id']);
                // Si el permiso trae cuentas que aún no están en el panel, se dice (se conectan con «Más cuentas»)
                $free = [];
                foreach ($accounts as $a) {
                    if (!InstagramConnection::findByInstagramUserId($a['id'], $tenantId)) {
                        $free[] = '@' . $a['username'];
                    }
                }
                if ($free) {
                    $_SESSION['success'] = ($_SESSION['success'] ?? '') . ' Este permiso también autoriza ' . implode(', ', $free) . ': pulsa «Más cuentas» en esta tarjeta para conectarlas.';
                }
            } else {
                $this->finishInstagramLink($conn, $tenantId, $api, $tokenData, null);
            }
        } catch (Exception $e) {
            error_log('Instagram OAuth error: ' . $e->getMessage());
            $_SESSION['error'] = 'Error al completar OAuth: ' . $e->getMessage();
        }

        redirect('/' . $this->basePath . '/social-publisher');
    }

    /**
     * POST social-publisher/instagram/select-account — cuando el inicio de sesión unificado autoriza
     * varias cuentas, el usuario elige aquí cuál corresponde a esta conexión (AJAX).
     */
    public function instagramSelectAccount()
    {
        $this->checkPermission('instagram.create');
        header('Content-Type: application/json; charset=utf-8');

        $connectionId = (int) ($_POST['connection_id'] ?? 0);
        // Una o varias cuentas: la primera va a esta conexión y cada una de las demás a una conexión nueva
        $picked = array_values(array_unique(array_filter(array_map('strval', (array) ($_POST['account_ids'] ?? [$_POST['account_id'] ?? ''])), 'strlen')));
        $pending = $_SESSION['ig_pending'] ?? null;
        if (!$pending || (int) ($pending['connection_id'] ?? 0) !== $connectionId) {
            echo json_encode(['ok' => false, 'message' => 'La sesión ha caducado. Vuelve a conectar la cuenta.']);
            return;
        }
        $conn = InstagramConnection::find($connectionId);
        if (!$conn || !$this->connectionOwnedForWrite($conn) || !$conn->isUnified()) {
            echo json_encode(['ok' => false, 'message' => 'Conexión no válida']);
            return;
        }
        $tenantId = $pending['tenant_id'] ?? $this->tenantId;
        $names = array_column($pending['accounts'] ?? [], 'username', 'id');
        if (!$picked) {
            echo json_encode(['ok' => false, 'message' => 'Elige al menos una cuenta.']);
            return;
        }
        $done = [];
        $skipped = [];
        $cloneAll = !empty($pending['clone_all']);
        $target = $cloneAll ? null : $conn;
        foreach ($picked as $accountId) {
            if (!isset($names[$accountId])) {
                $skipped[] = $accountId . ' (no autorizada)';
                continue;
            }
            // Las ya conectadas en otra tarjeta no se tocan aquí: se pasan con «Credenciales» + «Reautorizar IG»
            $other = InstagramConnection::findByInstagramUserId($accountId, $tenantId);
            if ($other && ($cloneAll || $other->id !== $conn->id)) {
                $skipped[] = '@' . $names[$accountId] . ' (ya conectada)';
                continue;
            }
            try {
                if ($target === null) {
                    $target = $this->cloneConnection($conn);
                }
                $this->finishInstagramLink($target, $tenantId, InstagramApiService::forConnection($target), (array) $pending['token'], $accountId);
                $done[] = '@' . $target->username;
                $target = null;
            } catch (Exception $e) {
                $skipped[] = '@' . $names[$accountId] . ' (' . $e->getMessage() . ')';
            }
        }
        if ($target !== null && $target->id !== $conn->id && !$target->instagramReady()) {
            $target->delete();
        }
        if (!$done) {
            echo json_encode(['ok' => false, 'message' => 'No se ha conectado ninguna cuenta: ' . implode(', ', $skipped)]);
            return;
        }
        unset($_SESSION['ig_pending'], $_SESSION['success']);
        $msg = (count($done) > 1 ? 'Cuentas conectadas: ' : 'Cuenta conectada: ') . implode(', ', $done) . '.' . ($skipped ? ' Sin cambios: ' . implode(', ', $skipped) . '.' : '');
        $_SESSION['success'] = $msg . ($this->tenantId === null ? ' Ahora elige qué sitios usa cada una.' : '');
        echo json_encode(['ok' => true, 'message' => $msg]);
    }

    /**
     * GET social-publisher/{id}/more-accounts — inicio de sesión unificado: el permiso guardado vale para
     * todas las cuentas que Meta autorizó (todo el portfolio). Enseña el selector sin volver a Meta;
     * cada cuenta marcada va a una tarjeta nueva con la misma app.
     */
    public function moreAccounts($id)
    {
        $this->checkPermission('instagram.create');
        $conn = InstagramConnection::find((int) $id);
        if (!$conn || !$this->connectionOwnedForWrite($conn) || !$conn->isUnified() || !$conn->instagramReady()) {
            $_SESSION['error'] = 'Solo se puede desde una cuenta activa del inicio de sesión unificado.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }
        try {
            $accounts = InstagramApiService::forConnection($conn)->unifiedAccounts($conn->access_token);
        } catch (Exception $e) {
            $accounts = [];
        }
        if (!$accounts) {
            $_SESSION['error'] = 'Meta no devuelve ninguna cuenta con este permiso. Pulsa «Reautorizar IG» y marca las cuentas en la ventana de Meta.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }
        $_SESSION['ig_pending'] = ['connection_id' => $conn->id, 'tenant_id' => $this->tenantId, 'clone_all' => true,
            'token' => ['access_token' => $conn->access_token, 'expires_in' => max(60, strtotime($conn->token_expires_at) - time())], 'accounts' => $accounts];
        redirect('/' . $this->basePath . '/social-publisher?ig_pick=' . $conn->id);
    }

    /** Conexión nueva con la misma app, sistema y Facebook que $conn, pendiente de enlazar su cuenta. */
    private function cloneConnection(InstagramConnection $conn): InstagramConnection
    {
        $new = InstagramConnection::create([
            'tenant_id' => $conn->tenant_id,
            'user_id' => $_SESSION['user_id'] ?? $conn->user_id,
            'app_id' => $conn->app_id,
            'app_secret' => $conn->app_secret,
            'redirect_uri' => $conn->redirect_uri,
            'instagram_user_id' => 'draft-' . bin2hex(random_bytes(6)),
            'username' => 'pendiente',
            'access_token' => '',
            'token_expires_at' => date('Y-m-d H:i:s', time() + 60),
            'is_active' => 0,
        ]);
        $new->update([
            'login_type' => $conn->login_type, 'ig_config_id' => $conn->ig_config_id,
            'fb_app_id' => $conn->fb_app_id, 'fb_app_secret' => $conn->fb_app_secret, 'fb_config_id' => $conn->fb_config_id,
            'min_gap_minutes' => $conn->min_gap_minutes,
        ]);

        return $new;
    }

    /**
     * Guarda en la conexión la cuenta autorizada (los dos sistemas). Si la cuenta ya estaba en otra
     * conexión del mismo ámbito, se unifican: sitios, cola y Página pasan a esta.
     */
    private function finishInstagramLink(InstagramConnection $conn, $tenantId, InstagramApiService $api, array $tokenData, ?string $unifiedAccountId): void
    {
        unset($_SESSION['success']);
        if ($unifiedAccountId !== null) {
            $api->forAccount($unifiedAccountId);
        }
        $profile = $api->getUserProfile($tokenData['access_token']);
        $expiresAt = InstagramApiService::calculateExpirationDate((int) $tokenData['expires_in']);
        // user_id = cuenta profesional (la que publica); id = identificador interno de la app
        $igUserId = (string) ($profile['user_id'] ?? $profile['id']);

        // ¿El id de Instagram ya pertenece a otra conexión distinta?
        // Si sí (y no es la actual), unificamos: mantenemos la conexión
        // actual con los datos nuevos y borramos la duplicada.
        $existing = InstagramConnection::findByInstagramUserId($igUserId, $tenantId);
        if ($existing && $existing->id !== $conn->id) {
            // Los sitios asignados, la cola y la galería pasan a la conexión nueva
            $this->pdo->prepare('UPDATE social_account_sites SET connection_id = ? WHERE connection_id = ?')->execute([$conn->id, $existing->id]);
            $this->pdo->prepare('UPDATE social_posts SET connection_id = ? WHERE connection_id = ?')->execute([$conn->id, $existing->id]);
            $this->pdo->prepare('UPDATE instagram_posts SET connection_id = ? WHERE connection_id = ?')->execute([$conn->id, $existing->id]);
            if ($existing->facebookReady() && !$conn->facebookReady()) {
                $conn->update(['facebook_page_id' => $existing->facebook_page_id, 'facebook_page_name' => $existing->facebook_page_name, 'facebook_page_token' => $existing->facebook_page_token,
                    'facebook_user_token' => $existing->facebook_user_token, 'facebook_enabled' => 1]);
            }
            // Ajustes propios de la cuenta que no deben perderse al cambiar de app o de sistema
            $keep = ['min_gap_minutes' => $existing->min_gap_minutes];
            if (empty($conn->hashtags_preset) && !empty($existing->hashtags_preset)) {
                $keep['hashtags_preset'] = $existing->hashtags_preset;
            }
            $conn->update($keep);
            $existing->delete();
        }

        $conn->update([
            'instagram_user_id' => $igUserId,
            'username' => $profile['username'],
            'profile_picture' => $profile['profile_picture_url'] ?? $conn->profile_picture,
            'access_token' => $tokenData['access_token'],
            'token_expires_at' => $expiresAt,
            'is_active' => 1,
            'last_error' => null,
            'alerted_at' => null,
        ]);

        $_SESSION['success'] = 'Cuenta @' . $profile['username'] . ' autorizada correctamente.' . ($this->tenantId === null ? ' Ahora elige qué sitios la usan.' : '');
    }

    /**
     * AJAX: guarda los hashtags predefinidos de una conexión.
     * Se normalizan igual que al publicar para que el usuario vea
     * exactamente lo que acabará en el caption.
     */
    public function saveHashtags()
    {
        $this->checkPermission('instagram.edit');
        header('Content-Type: application/json; charset=utf-8');

        $connectionId = (int)($_POST['connection_id'] ?? 0);
        $raw = (string)($_POST['hashtags'] ?? '');

        $conn = InstagramConnection::find($connectionId);
        if (!$conn || !$this->connectionOwnedForWrite($conn)) {
            echo json_encode(['ok' => false, 'message' => 'Conexión no encontrada']);
            return;
        }

        // Normalizar cada token: dividir por espacios/saltos/comas, quitar #
        // iniciales duplicados, normalizar tildes/ñ/mayúsculas, dejar sólo
        // los válidos y dedupe. Guardamos sin '#' (lo añadimos al publicar).
        $normalized = [];
        $seen = [];
        foreach (preg_split('/[\s,]+/u', $raw) ?: [] as $tok) {
            $tok = ltrim($tok, '#');
            if ($tok === '') continue;
            $h = $this->normalizeHashtag($tok);
            if ($h === '' || isset($seen[$h])) continue;
            $seen[$h] = true;
            $normalized[] = $h;
            if (count($normalized) >= 30) break;
        }
        $stored = implode(' ', $normalized);

        $conn->update(['hashtags_preset' => $stored !== '' ? $stored : null]);

        echo json_encode([
            'ok' => true,
            'hashtags' => $normalized,
            'display' => $stored !== '' ? ('#' . implode(' #', $normalized)) : '',
            'count' => count($normalized),
            'message' => 'Hashtags guardados (' . count($normalized) . ').',
        ]);
    }

    /**
     * Normaliza un hashtag: minúsculas, sin tildes/ñ/espacios, solo
     * letras/números/guión_bajo, descarta los que empiezan por número.
     */
    private function normalizeHashtag(string $name): string
    {
        $s = trim($name);
        if ($s === '') return '';
        if (function_exists('transliterator_transliterate')) {
            $t = transliterator_transliterate('Any-Latin; Latin-ASCII; Lower()', $s);
            if ($t !== false) $s = $t;
        } else {
            $s = mb_strtolower($s, 'UTF-8');
            $s = strtr($s, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ñ'=>'n','ü'=>'u']);
        }
        $s = preg_replace('/[^a-z0-9_]+/u', '', $s) ?? '';
        if ($s === '' || preg_match('/^[0-9]/', $s)) return '';
        return $s;
    }

    /**
     * AJAX: valida contra Instagram que el App ID y el Redirect URI son
     * aceptados. El App Secret no se puede validar standalone (sólo al
     * completar OAuth real), así que lo avisamos.
     */
    public function testCredentials()
    {
        $this->checkPermission('instagram.edit');
        header('Content-Type: application/json; charset=utf-8');

        $appId = trim($_POST['app_id'] ?? '');
        $appSecret = trim($_POST['app_secret'] ?? '');
        $redirectUri = trim($_POST['redirect_uri'] ?? '');
        $connectionId = (int)($_POST['connection_id'] ?? 0);

        // Si algún campo viene vacío y hay connection_id, rellenar desde BD.
        if ($connectionId > 0 && ($appId === '' || $appSecret === '' || $redirectUri === '')) {
            $c = InstagramConnection::find($connectionId);
            if ($c && $this->connectionOwnedForWrite($c)) {
                $appId = $appId !== '' ? $appId : ($c->app_id ?? '');
                $appSecret = $appSecret !== '' ? $appSecret : ($c->app_secret ?? '');
                $redirectUri = $redirectUri !== '' ? $redirectUri : ($c->redirect_uri ?? '');
            }
        }
        if ($redirectUri === '') {
            $redirectUri = url($this->legacyCallbackPath);
        }

        if ($appId === '' || $appSecret === '') {
            echo json_encode(['ok' => false, 'message' => 'Faltan App ID o App Secret']);
            return;
        }
        if (!preg_match('/^[0-9]{6,}$/', $appId)) {
            echo json_encode(['ok' => false, 'message' => 'El App ID debe ser numérico']);
            return;
        }

        if (($_POST['login_type'] ?? '') === 'unified') {
            // Inicio de sesión unificado: el permiso de la app (id|clave) comprueba identificador y clave a la vez
            if (!preg_match('/^[0-9]{6,}$/', trim((string) ($_POST['ig_config_id'] ?? '')))) {
                echo json_encode(['ok' => false, 'message' => 'Falta el identificador de configuración (numérico) del inicio de sesión unificado.']);
                return;
            }
            $ch = curl_init('https://graph.facebook.com/' . $appId . '?' . http_build_query(['fields' => 'id,name', 'access_token' => $appId . '|' . $appSecret]));
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_USERAGENT => 'MuseDock-IG-Test/1.0']);
            $body = json_decode((string) curl_exec($ch), true);
            $err = curl_error($ch);
            curl_close($ch);
            if ($err) {
                echo json_encode(['ok' => false, 'message' => 'Error de red: ' . $err]);
            } elseif (!empty($body['id']) && (string) $body['id'] === $appId) {
                echo json_encode(['ok' => true, 'message' => 'Identificador y clave de la app «' . ($body['name'] ?? $appId) . '» correctos. Comprueba que la URL de retorno está registrada en «API setup with Unified login».']);
            } else {
                echo json_encode(['ok' => false, 'message' => 'Meta no acepta el identificador o la clave de la app (Configuración → Información básica). ' . ($body['error']['message'] ?? '')]);
            }
            return;
        }

        $url = 'https://www.instagram.com/oauth/authorize?' . http_build_query([
            'client_id' => $appId,
            'redirect_uri' => $redirectUri,
            'scope' => 'instagram_business_basic,instagram_business_content_publish',
            'response_type' => 'code',
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'Mozilla/5.0 MuseDock-IG-Test/1.0',
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $redirectUrl = curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($curlErr) {
            echo json_encode(['ok' => false, 'message' => 'Error de red: ' . $curlErr]);
            return;
        }
        $combined = ($redirectUrl ?: '') . ' ' . (string) $response;

        $patterns = [
            '/Invalid platform app/i' => 'Instagram rechaza el App ID. Comprueba que es el «Identificador de la aplicación de Instagram» (Paso 2) y no el App ID general.',
            '/redirect_uri.+(invalid|not.+valid|does.+not.+match|mismatch)/i' => 'Instagram dice que el Redirect URI no coincide con el registrado en Meta. Pega la URL exacta que aparece en este panel en «Valid OAuth Redirect URIs» de Meta.',
            '/Invalid redirect_uri/i' => 'Instagram rechaza el Redirect URI. Comprueba que lo pegaste literal en Meta → "Configura el inicio de sesión como negocio de Instagram" → "Valid OAuth Redirect URIs".',
        ];
        foreach ($patterns as $regex => $msg) {
            if (preg_match($regex, $combined)) {
                echo json_encode(['ok' => false, 'message' => $msg]);
                return;
            }
        }

        $looksOk = (
            $httpCode === 200
            || ($httpCode >= 300 && $httpCode < 400 && stripos((string)$redirectUrl, 'instagram.com') !== false)
        );
        if ($looksOk) {
            echo json_encode([
                'ok' => true,
                'message' => 'App ID válido y Redirect URI aceptado por Instagram. El App Secret se verificará al guardar y completar el OAuth.',
            ]);
            return;
        }
        echo json_encode([
            'ok' => false,
            'message' => 'Respuesta inesperada de Instagram (HTTP ' . $httpCode . ').',
        ]);
    }

    /**
     * Sync posts from Instagram
     */
    public function sync($id)
    {
        $this->checkPermission('instagram.edit');
        header('Content-Type: application/json');

        try {
            $connection = InstagramConnection::find((int) $id);

            if (!$connection) {
                echo json_encode([
                    'success' => false,
                    'message' => __instagram('connection.not_found')
                ]);
                return;
            }

            if (!$this->connectionBelongsToScope($connection)) {
                echo json_encode([
                    'success' => false,
                    'message' => __instagram('errors.permission_denied')
                ]);
                return;
            }

            // Sync posts
            $result = sync_instagram_posts($connection->id);

            echo json_encode([
                'success' => true,
                'message' => __instagram('connection.sync_success', ['count' => $result['synced_count']]),
                'synced_count' => $result['synced_count'],
                'errors' => $result['errors']
            ]);

        } catch (Exception $e) {
            error_log('Instagram sync error: ' . $e->getMessage());
            echo json_encode([
                'success' => false,
                'message' => __instagram('connection.sync_error', ['error' => $e->getMessage()])
            ]);
        }
    }

    /**
     * Disconnect Instagram account
     */
    public function disconnect($id)
    {
        $this->checkPermission('instagram.delete');
        try {
            $connection = InstagramConnection::find((int) $id);

            if (!$connection) {
                $_SESSION['error'] = __instagram('connection.not_found');
                redirect('/' . $this->basePath . '/social-publisher');
                return;
            }

            // Check if tenant owns this connection
            if ($connection->tenant_id !== $this->tenantId) {
                $_SESSION['error'] = __instagram('errors.permission_denied');
                redirect('/' . $this->basePath . '/social-publisher');
                return;
            }

            // Delete connection and all posts; lo que estuviera en cola se descarta
            $this->pdo->prepare("UPDATE social_posts SET status = 'cancelled', dedupe_key = NULL, last_error = 'La cuenta se desconectó.' WHERE connection_id = ? AND status IN ('proposed','approved','failed')")->execute([$connection->id]);
            $this->pdo->prepare('DELETE FROM social_account_sites WHERE connection_id = ?')->execute([$connection->id]);
            $connection->delete();

            $_SESSION['success'] = __instagram('connection.disconnected_success');

        } catch (Exception $e) {
            error_log('Instagram disconnect error: ' . $e->getMessage());
            $_SESSION['error'] = __instagram('errors.unknown_error') . ': ' . $e->getMessage();
        }

        redirect('/' . $this->basePath . '/social-publisher');
    }

    /**
     * View posts for a connection
     */
    public function posts($id)
    {
        $this->checkPermission('instagram.view');
        $connection = InstagramConnection::find((int) $id);

        if (!$connection) {
            $_SESSION['error'] = __instagram('connection.not_found');
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        if (!$this->connectionBelongsToScope($connection)) {
            $_SESSION['error'] = __instagram('errors.permission_denied');
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        // Get posts
        $posts = $connection->posts();

        return View::renderModule('instagram-gallery', 'tenant.instagram.posts', [
            'connection' => $connection,
            'posts' => $posts,
            'basePath' => $this->basePath,
        ]);
    }

    /**
     * AJAX selector for editor
     */
    public function selector()
    {
        header('Content-Type: application/json');

        $connections = InstagramConnection::getActiveByTenant($this->tenantId);

        $data = [];
        foreach ($connections as $connection) {
            $data[] = [
                'id' => $connection->id,
                'username' => $connection->username,
                'profile_picture' => $connection->profile_picture,
                'shortcode' => '[instagram connection=' . $connection->id . ']',
                'is_global' => $connection->tenant_id === null
            ];
        }

        echo json_encode($data);
    }

    // ========================================================================
    // FACEBOOK PAGE LINKING
    // ========================================================================

    /**
     * GET /admin/social-publisher/facebook/connect?connection_id=N
     * Inicia OAuth de Facebook para vincular una Página a la conexión IG N.
     */
    public function facebookConnect()
    {
        $this->checkPermission('instagram.create');

        $connectionId = (int)($_GET['connection_id'] ?? 0);
        $conn = $connectionId > 0 ? InstagramConnection::find($connectionId) : null;
        if (!$conn || !$this->connectionOwnedForWrite($conn)) {
            $_SESSION['error'] = 'Conexión no válida';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }
        if (empty($conn->fb_app_id) || empty($conn->fb_app_secret)) {
            $_SESSION['error'] = 'Para vincular la Página, pega antes en «Credenciales» el identificador y la clave de la app de Facebook (no son los de Instagram).';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        $redirectUri = url('/' . $this->basePath . '/social-publisher/facebook/callback');
        $state = InstagramApiService::generateState();
        $_SESSION['fb_oauth_state'] = $state;
        $_SESSION['fb_oauth_connection_id'] = $conn->id;
        $_SESSION['fb_oauth_redirect_uri'] = $redirectUri;

        $api = new InstagramApiService($conn->fb_app_id, $conn->fb_app_secret, $redirectUri);
        redirect($api->getFacebookAuthorizationUrl($redirectUri, $state, $conn->fb_config_id));
    }

    /**
     * GET /admin/social-publisher/facebook/callback
     * Meta redirige aquí tras la autorización. Guardamos el user_token
     * long-lived y mostramos la lista de páginas para que el usuario elija.
     */
    public function facebookCallback()
    {
        $this->checkPermission('instagram.create');

        $state = $_GET['state'] ?? '';
        $expected = $_SESSION['fb_oauth_state'] ?? '';
        $connectionId = (int)($_SESSION['fb_oauth_connection_id'] ?? 0);
        $redirectUri = (string)($_SESSION['fb_oauth_redirect_uri'] ?? url('/' . $this->basePath . '/social-publisher/facebook/callback'));

        unset($_SESSION['fb_oauth_state'], $_SESSION['fb_oauth_connection_id'], $_SESSION['fb_oauth_redirect_uri']);

        if (!InstagramApiService::validateState($state, $expected)) {
            $_SESSION['error'] = 'State OAuth inválido. Vuelve a intentarlo.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }
        if (isset($_GET['error'])) {
            $_SESSION['error'] = 'Facebook rechazó la autorización: ' . ($_GET['error_description'] ?? $_GET['error']);
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        $code = $_GET['code'] ?? '';
        $conn = $connectionId > 0 ? InstagramConnection::find($connectionId) : null;
        if (!$code || !$conn) {
            $_SESSION['error'] = 'No se pudo completar el OAuth de Facebook.';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }

        try {
            if (!$this->connectionOwnedForWrite($conn)) {
                throw new Exception('Conexión no válida.');
            }
            $api = new InstagramApiService((string) $conn->fb_app_id, (string) $conn->fb_app_secret, $redirectUri);
            $short = $api->exchangeFacebookCode($code, $redirectUri);
            $long = $api->getFacebookLongLivedUserToken($short['access_token']);
            $userToken = $long['access_token'];
            $pages = $api->listFacebookPages($userToken);

            if (empty($pages)) {
                $_SESSION['error'] = 'Tu cuenta de Facebook no administra ninguna Página. Tienes que ser admin de al menos una Página vinculada a Instagram Business.';
                redirect('/' . $this->basePath . '/social-publisher');
                return;
            }

            // Guardamos el user_token y las páginas candidatas en sesión,
            // y redirigimos a una pantalla (o modal) de selección.
            $_SESSION['fb_pending'] = [
                'connection_id' => $conn->id,
                'user_token' => $userToken,
                'pages' => array_map(fn($p) => [
                    'id' => $p['id'],
                    'name' => $p['name'],
                    'access_token' => $p['access_token'],
                    'category' => $p['category'] ?? null,
                ], $pages),
            ];

            // Si sólo hay una, la vinculamos directamente.
            if (count($pages) === 1) {
                $this->linkFacebookPage($conn, $pages[0], $userToken);
                $_SESSION['success'] = 'Página «' . $pages[0]['name'] . '» vinculada correctamente.';
                unset($_SESSION['fb_pending']);
            } else {
                $_SESSION['fb_pick_page_connection_id'] = $conn->id;
                $_SESSION['success'] = 'Selecciona qué Página de Facebook quieres vincular a @' . $conn->username . '.';
            }
            redirect('/' . $this->basePath . '/social-publisher?fb_pick=' . $conn->id);
        } catch (\Exception $e) {
            error_log('Facebook OAuth error: ' . $e->getMessage());
            $_SESSION['error'] = 'Error Facebook OAuth: ' . $e->getMessage();
            redirect('/' . $this->basePath . '/social-publisher');
        }
    }

    /**
     * POST /admin/social-publisher/facebook/select-page
     * Cuando el usuario tiene varias páginas, elige una aquí (AJAX).
     */
    public function facebookSelectPage()
    {
        $this->checkPermission('instagram.edit');
        header('Content-Type: application/json; charset=utf-8');

        $connectionId = (int)($_POST['connection_id'] ?? 0);
        $pageId = trim((string)($_POST['page_id'] ?? ''));

        $pending = $_SESSION['fb_pending'] ?? null;
        if (!$pending || (int)($pending['connection_id'] ?? 0) !== $connectionId) {
            echo json_encode(['ok' => false, 'message' => 'Sesión expirada, vuelve a conectar Facebook.']);
            return;
        }

        $conn = InstagramConnection::find($connectionId);
        if (!$conn || !$this->connectionOwnedForWrite($conn)) {
            echo json_encode(['ok' => false, 'message' => 'Conexión no válida']);
            return;
        }

        $picked = null;
        foreach ($pending['pages'] as $p) {
            if ((string)$p['id'] === $pageId) { $picked = $p; break; }
        }
        if (!$picked) {
            echo json_encode(['ok' => false, 'message' => 'Página no encontrada en la lista autorizada.']);
            return;
        }

        $this->linkFacebookPage($conn, $picked, (string)($pending['user_token'] ?? ''));
        unset($_SESSION['fb_pending'], $_SESSION['fb_pick_page_connection_id']);

        echo json_encode(['ok' => true, 'message' => 'Página «' . $picked['name'] . '» vinculada.']);
    }

    /**
     * POST /admin/social-publisher/{id}/facebook/disconnect
     */
    public function facebookDisconnect($id)
    {
        $this->checkPermission('instagram.delete');
        $conn = InstagramConnection::find((int)$id);
        if (!$conn || !$this->connectionOwnedForWrite($conn)) {
            $_SESSION['error'] = 'Conexión no válida';
            redirect('/' . $this->basePath . '/social-publisher');
            return;
        }
        $conn->update([
            'facebook_page_id' => null,
            'facebook_page_name' => null,
            'facebook_page_token' => null,
            'facebook_user_token' => null,
            'facebook_enabled' => 0,
        ]);
        $_SESSION['success'] = 'Página de Facebook desvinculada de @' . $conn->username . '.';
        redirect('/' . $this->basePath . '/social-publisher');
    }

    /**
     * Helper interno: guarda la página elegida en la conexión IG.
     */
    private function linkFacebookPage(InstagramConnection $conn, array $page, string $userToken): void
    {
        $conn->update([
            'facebook_page_id' => $page['id'],
            'facebook_page_name' => $page['name'] ?? null,
            'facebook_page_token' => $page['access_token'] ?? null,
            'facebook_user_token' => $userToken,
            'facebook_enabled' => 1,
        ]);
    }
}
