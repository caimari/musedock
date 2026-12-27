<?php

use Screenart\Musedock\Route;
use Screenart\Musedock\Middlewares\TenantResolver;

// Resolver el tenant
$tenantResolved = (new TenantResolver())->handle();
if (!$tenantResolved || !isset($GLOBALS['tenant']['admin_path'])) {
    return;
}

$adminPath = '/' . trim($GLOBALS['tenant']['admin_path'], '/');

// Módulos del tenant
Route::get("$adminPath/modules", 'tenant.ModulesController@index')
     ->middleware(['auth']);
Route::post("$adminPath/modules/{id}/toggle", 'tenant.ModulesController@toggle')
     ->middleware(['auth']);

// Plugins privados del tenant (aislados)
Route::get("$adminPath/plugins", 'tenant.PluginsController@index')
     ->middleware(['auth'])
     ->name('tenant.plugins.index');
Route::post("$adminPath/plugins/upload", 'tenant.PluginsController@upload')
     ->middleware(['auth'])
     ->name('tenant.plugins.upload');
Route::post("$adminPath/plugins/{slug}/toggle", 'tenant.PluginsController@toggle')
     ->middleware(['auth'])
     ->name('tenant.plugins.toggle');
Route::delete("$adminPath/plugins/{slug}/uninstall", 'tenant.PluginsController@uninstall')
     ->middleware(['auth'])
     ->name('tenant.plugins.uninstall');
Route::post("$adminPath/plugins/sync", 'tenant.PluginsController@sync')
     ->middleware(['auth'])
     ->name('tenant.plugins.sync');
Route::get("$adminPath/plugins/{slug}/download", 'tenant.PluginsController@download')
     ->middleware(['auth'])
     ->name('tenant.plugins.download');

// Plugin Store (Premium)
Route::get("$adminPath/plugin-store", 'tenant.PluginStoreController@index')
     ->middleware(['auth'])
     ->name('tenant.plugin-store');
Route::post("$adminPath/plugin-store/verify", 'tenant.PluginStoreController@verify')
     ->middleware(['auth'])
     ->name('tenant.plugin-store.verify');
Route::post("$adminPath/plugin-store/install", 'tenant.PluginStoreController@install')
     ->middleware(['auth'])
     ->name('tenant.plugin-store.install');

// Panel del tenant
Route::get($adminPath, 'tenant.AdminController@index')
     ->middleware(['auth']);
Route::get("$adminPath/dashboard", 'tenant.DashboardController@index')
     ->middleware(['auth']);
Route::get("$adminPath/changelog", 'tenant.DashboardController@changelog')
     ->middleware(['auth']);

// Login/logout/Password Reset
Route::get("$adminPath/login", 'tenant.AuthController@loginForm');
Route::post("$adminPath/login", 'tenant.AuthController@login');
Route::get("$adminPath/login/2fa", 'tenant.AuthController@twoFactorForm');
Route::post("$adminPath/login/2fa", 'tenant.AuthController@twoFactorVerify');
Route::get("$adminPath/logout", 'tenant.AuthController@logout')
     ->middleware(['auth']);
Route::get("$adminPath/password/forgot", 'tenant.AuthController@forgotPasswordForm');
Route::post("$adminPath/password/reset", 'tenant.AuthController@sendResetLink');
Route::get("$adminPath/password/reset", 'tenant.AuthController@resetPasswordFormSecure');
Route::post("$adminPath/password/reset/complete", 'tenant.AuthController@processPasswordReset');
Route::get("$adminPath/password/reset/{token}", 'tenant.AuthController@resetPasswordForm');
Route::post("$adminPath/password/reset/{token}", 'tenant.AuthController@processPasswordReset');

// One-use invitations are separate from password recovery and require CSRF on acceptance.
Route::get("$adminPath/invitation/{token}", 'tenant.PanelInvitationController@capture');
Route::get("$adminPath/invitation", 'tenant.PanelInvitationController@form');
Route::post("$adminPath/invitation", 'tenant.PanelInvitationController@accept');
Route::get("$adminPath/docs", 'tenant.DocumentationController@index')->middleware('auth');
Route::get("$adminPath/docs/{slug}", 'tenant.DocumentationController@index')->middleware('auth');

// Perfil de usuario del tenant
Route::get("$adminPath/profile", 'tenant.ProfileController@index')
     ->middleware(['auth']);
Route::post("$adminPath/profile/update-name", 'tenant.ProfileController@updateName')
     ->middleware(['auth']);
Route::post("$adminPath/profile/update-timezone", 'tenant.ProfileController@updateTimezone')
     ->middleware(['auth']);
Route::post("$adminPath/profile/update-email", 'tenant.ProfileController@updateEmail')
     ->middleware(['auth']);
Route::post("$adminPath/profile/update-password", 'tenant.ProfileController@updatePassword')
     ->middleware(['auth']);
Route::post("$adminPath/profile/upload-avatar", 'tenant.ProfileController@uploadAvatar')
     ->middleware(['auth']);
Route::post("$adminPath/profile/delete-avatar", 'tenant.ProfileController@deleteAvatar')
     ->middleware(['auth']);
Route::post("$adminPath/profile/update-author", 'tenant.ProfileController@updateAuthor')
     ->middleware(['auth']);
Route::post("$adminPath/profile/toggle-author-page", 'tenant.ProfileController@toggleAuthorPage')
     ->middleware(['auth']);
Route::post("$adminPath/profile/update-author-slug", 'tenant.ProfileController@updateAuthorSlug')
     ->middleware(['auth']);
Route::get("$adminPath/avatar/{filename}", 'tenant.ProfileController@serveAvatar')
     ->middleware(['auth']);

// Verificación en dos pasos (TOTP) de la cuenta del admin
Route::get("$adminPath/profile/2fa", 'tenant.TwoFactorController@index')
     ->middleware(['auth']);
Route::post("$adminPath/profile/2fa/enable", 'tenant.TwoFactorController@enable')
     ->middleware(['auth']);
Route::post("$adminPath/profile/2fa/disable", 'tenant.TwoFactorController@disable')
     ->middleware(['auth']);
Route::post("$adminPath/profile/2fa/recovery-codes", 'tenant.TwoFactorController@regenerateCodes')
     ->middleware(['auth']);

// Registro de usuarios - DESHABILITADO (solo admins creados por superadmin)
// Route::get("$adminPath/register", 'tenant.AuthController@registerForm');
// Route::post("$adminPath/register", 'tenant.AuthController@register');

// Temas - Sistema Multi-Tenant con Validación de Seguridad
Route::get("$adminPath/themes", 'tenant.ThemesController@index')
     ->middleware(['auth'])
     ->name('tenant.themes.index');

// Subir e instalar tema personalizado
Route::post("$adminPath/themes/upload", 'tenant.ThemesController@upload')
     ->middleware(['auth'])
     ->name('tenant.themes.upload');

// Activar tema personalizado
Route::post("$adminPath/themes/activate-custom/{slug}", 'tenant.ThemesController@activateCustom')
     ->middleware(['auth'])
     ->name('tenant.themes.activate-custom');

// Activar tema global
Route::post("$adminPath/themes/activate-global/{slug}", 'tenant.ThemesController@activateGlobal')
     ->middleware(['auth'])
     ->name('tenant.themes.activate-global');

// Desinstalar tema personalizado
Route::delete("$adminPath/themes/uninstall/{slug}", 'tenant.ThemesController@uninstall')
     ->middleware(['auth'])
     ->name('tenant.themes.uninstall');

// Revalidar tema
Route::post("$adminPath/themes/revalidate/{slug}", 'tenant.ThemesController@revalidate')
     ->middleware(['auth'])
     ->name('tenant.themes.revalidate');

// ==================== SKINS ====================
// Aplicar un skin al tema activo
Route::post("$adminPath/themes/skins/apply/{slug}", 'tenant.ThemesController@applySkin')
     ->middleware(['auth'])
     ->name('tenant.themes.skins.apply');

// Subir un skin (.skin.json)
Route::post("$adminPath/themes/skins/upload", 'tenant.ThemesController@uploadSkin')
     ->middleware(['auth'])
     ->name('tenant.themes.skins.upload');

// Eliminar un skin propio
Route::post("$adminPath/themes/skins/delete/{slug}", 'tenant.ThemesController@deleteSkin')
     ->middleware(['auth'])
     ->name('tenant.themes.skins.delete');

// ==================== PERSONALIZACIÓN DE APARIENCIA ====================
// Ver/editar opciones de apariencia del tema
Route::get("$adminPath/themes/appearance/{slug?}", 'tenant.ThemeAppearanceController@index')
     ->middleware(['auth'])
     ->name('tenant.themes.appearance');

// Guardar opciones de apariencia
Route::post("$adminPath/themes/appearance/{slug}/save", 'tenant.ThemeAppearanceController@save')
     ->middleware(['auth'])
     ->name('tenant.themes.appearance.save');

// Restaurar valores por defecto
Route::post("$adminPath/themes/appearance/{slug}/reset", 'tenant.ThemeAppearanceController@reset')
     ->middleware(['auth'])
     ->name('tenant.themes.appearance.reset');

// ==================== PRESETS ====================
// Guardar preset
Route::post("$adminPath/themes/appearance/{slug}/preset/save", 'tenant.ThemeAppearanceController@savePreset')
     ->middleware(['auth'])
     ->name('tenant.themes.preset.save');

// Cargar preset
Route::post("$adminPath/themes/appearance/{slug}/preset/load/{presetSlug}", 'tenant.ThemeAppearanceController@loadPreset')
     ->middleware(['auth'])
     ->name('tenant.themes.preset.load');

// Eliminar preset
Route::post("$adminPath/themes/appearance/{slug}/preset/delete/{presetSlug}", 'tenant.ThemeAppearanceController@deletePreset')
     ->middleware(['auth'])
     ->name('tenant.themes.preset.delete');

// Exportar configuración como JSON
Route::get("$adminPath/themes/appearance/{slug}/export", 'tenant.ThemeAppearanceController@exportPreset')
     ->middleware(['auth'])
     ->name('tenant.themes.appearance.export');

// Importar configuración desde JSON
Route::post("$adminPath/themes/appearance/{slug}/import", 'tenant.ThemeAppearanceController@importPreset')
     ->middleware(['auth'])
     ->name('tenant.themes.appearance.import');

// Exportar configuración actual como skin (descarga .skin.json)
Route::get("$adminPath/themes/appearance/{slug}/export-skin", 'tenant.ThemeAppearanceController@exportAsSkin')
     ->middleware(['auth'])
     ->name('tenant.themes.appearance.export-skin');

// Guardar configuración actual como skin en el catálogo
Route::post("$adminPath/themes/appearance/{slug}/save-skin", 'tenant.ThemeAppearanceController@saveAsSkin')
     ->middleware(['auth'])
     ->name('tenant.themes.appearance.save-skin');

// Ruta legacy (compatibilidad con código antiguo)
Route::post("$adminPath/themes/update", 'tenant.ThemeController@update')
     ->middleware(['auth'])
     ->name('tenant.themes.update.legacy');

// Widgets del tema
Route::get("$adminPath/widgets/{slug}", 'tenant.ThemeWidgetController@index')
     ->middleware(['auth'])
     ->name('tenant.widgets.index');
Route::post("$adminPath/widgets/{slug}/save", 'tenant.ThemeWidgetController@save')
     ->middleware(['auth'])
     ->name('tenant.widgets.save');

// Panel accounts. The existing web users are kept in their own tables and member areas.
Route::get("$adminPath/website-users", 'tenant.UserController@website')->middleware(['auth','permission:users.view']);
Route::get("$adminPath/users/create", 'tenant.UserController@create')->middleware(['auth','permission:users.create']);
Route::post("$adminPath/users", 'tenant.UserController@store')->middleware(['auth','permission:users.create']);
Route::get("$adminPath/users/{id}/edit", 'tenant.UserController@edit')->middleware(['auth','permission:users.edit']);
Route::get("$adminPath/users/edit/{id}", 'tenant.UserController@edit')->middleware(['auth','permission:users.edit']);
Route::post("$adminPath/users/{id}", 'tenant.UserController@update')->middleware(['auth','permission:users.edit']);
Route::post("$adminPath/users/{id}/toggle", 'tenant.UserController@toggle')->middleware(['auth','permission:users.delete']);
Route::post("$adminPath/users/{id}/resend", 'tenant.UserController@resend')->middleware(['auth','permission:users.create']);
Route::get("$adminPath/users/{id}/posts", 'tenant.UserController@posts')->middleware(['auth','permission:users.edit']);
Route::post("$adminPath/users/{id}/posts/preview", 'tenant.UserController@previewPosts')->middleware(['auth','permission:users.edit']);
Route::post("$adminPath/users/{id}/posts/assign", 'tenant.UserController@assignPosts')->middleware(['auth','permission:users.edit']);

// Rutas protegidas por permisos y roles
Route::get("$adminPath/users", 'tenant.UserController@index')
     ->middleware(['auth', 'permission:users.view']);

Route::get("$adminPath/settings", 'tenant.SettingsController@index')
     ->middleware(['auth', 'permission:settings.view']);
Route::post("$adminPath/settings", 'tenant.SettingsController@update')
     ->middleware(['auth', 'permission:settings.edit']);
Route::get("$adminPath/settings/email", 'tenant.SettingsController@email')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.settings.email');
Route::post("$adminPath/settings/email", 'tenant.SettingsController@updateEmail')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.settings.email.update');
// Auditoría 2026-11-30: borrar logo/favicon por POST (con CSRF), antes GET
Route::post("$adminPath/settings/delete-logo", 'tenant.SettingsController@deleteLogo')
     ->middleware(['auth', 'permission:settings.edit']);
Route::post("$adminPath/settings/delete-favicon", 'tenant.SettingsController@deleteFavicon')
     ->middleware(['auth', 'permission:settings.edit']);

// Settings - Reading (Ajustes de lectura)
Route::get("$adminPath/settings/reading", 'tenant.SettingsController@reading')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.settings.reading');
Route::post("$adminPath/settings/reading", 'tenant.SettingsController@updateReading')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.settings.reading.update');

// Settings - SEO (Ajustes SEO y Social)
Route::get("$adminPath/settings/seo", 'tenant.SettingsController@seo')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.settings.seo');
Route::post("$adminPath/settings/seo", 'tenant.SettingsController@updateSeo')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.settings.seo.update');

// Settings - Cookies
Route::get("$adminPath/settings/cookies", 'tenant.SettingsController@cookies')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.settings.cookies');
Route::post("$adminPath/settings/cookies", 'tenant.SettingsController@updateCookies')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.settings.cookies.update');

// Settings - Storage (solo lectura: muestra cuota y uso)
Route::get("$adminPath/settings/storage", 'tenant.SettingsController@storage')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.settings.storage');

// Settings - API Keys
Route::get("$adminPath/settings/api-keys", function () {
    (new \Screenart\Musedock\Controllers\Api\V1\ApiKeyController())->index();
})->middleware(['auth', 'permission:settings.view'])->name('tenant.settings.api-keys');
Route::post("$adminPath/settings/api-keys", function () {
    (new \Screenart\Musedock\Controllers\Api\V1\ApiKeyController())->store();
})->middleware(['auth', 'permission:settings.edit'])->name('tenant.settings.api-keys.store');
Route::post("$adminPath/settings/api-keys/{id}/toggle", function ($id) {
    (new \Screenart\Musedock\Controllers\Api\V1\ApiKeyController())->toggle((int) $id);
})->middleware(['auth', 'permission:settings.edit'])->name('tenant.settings.api-keys.toggle');
Route::post("$adminPath/settings/api-keys/{id}/delete", function ($id) {
    (new \Screenart\Musedock\Controllers\Api\V1\ApiKeyController())->destroy((int) $id);
})->middleware(['auth', 'permission:settings.edit'])->name('tenant.settings.api-keys.delete');

// (MCP) Conexiones IA: tokens por sección × nivel, activación y actividad
Route::get("$adminPath/mcp", 'tenant.McpController@index')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.mcp.index');
Route::post("$adminPath/mcp/toggle", 'tenant.McpController@toggle')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.mcp.toggle');
Route::post("$adminPath/mcp/keys", 'tenant.McpController@store')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.mcp.store');
Route::post("$adminPath/mcp/keys/{id}", 'tenant.McpController@update')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.mcp.update');
Route::post("$adminPath/mcp/keys/{id}/revoke", 'tenant.McpController@revoke')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.mcp.revoke');
Route::post("$adminPath/mcp/revoke-all", 'tenant.McpController@revokeAll')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.mcp.revoke-all');

// Settings - Security (CSP overrides por tenant)
Route::get("$adminPath/settings/security", 'tenant.SettingsController@security')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.settings.security');
Route::post("$adminPath/settings/security", 'tenant.SettingsController@updateSecurity')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.settings.security.update');

// Newsletter (suscriptores del tenant)
Route::get("$adminPath/newsletter", 'tenant.NewsletterController@index')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.newsletter.index');
// Medios de la red (lista única compartida entre sitios de la misma empresa)
Route::get("$adminPath/newsletter/network", 'tenant.NewsletterController@network')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.newsletter.network');
Route::post("$adminPath/newsletter/network", 'tenant.NewsletterController@networkUpdate')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.newsletter.network.update');
Route::get("$adminPath/newsletter/campaigns", 'tenant.NewsletterCampaignController@index')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.newsletter.campaigns.index');
Route::get("$adminPath/newsletter/campaigns/create", 'tenant.NewsletterCampaignController@create')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.newsletter.campaigns.create');
Route::post("$adminPath/newsletter/campaigns", 'tenant.NewsletterCampaignController@store')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.newsletter.campaigns.store');
Route::get("$adminPath/newsletter/campaigns/{id}/edit", 'tenant.NewsletterCampaignController@edit')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.newsletter.campaigns.edit');
Route::post("$adminPath/newsletter/campaigns/{id}/update", 'tenant.NewsletterCampaignController@update')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.newsletter.campaigns.update');
Route::post("$adminPath/newsletter/campaigns/{id}/queue", 'tenant.NewsletterCampaignController@queue')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.newsletter.campaigns.queue');

// AI Settings (Configuración de IA del Tenant)
Route::get("$adminPath/ai/settings", 'tenant.AISettingsController@settings')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.ai.settings');
Route::post("$adminPath/ai/settings", 'tenant.AISettingsController@update')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.ai.settings.update');
// Auditoría 2026-11-30: POST (con CSRF), antes GET
Route::post("$adminPath/ai/settings/delete-key", 'tenant.AISettingsController@deleteKey')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.ai.settings.delete');

// AI Automatismos - Auto-categorizar y etiquetar posts
Route::get("$adminPath/ai/auto-tagger", 'tenant.AISettingsController@autoTagger')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.ai.auto-tagger');
Route::post("$adminPath/ai/auto-tagger/run", 'tenant.AISettingsController@runAutoTagger')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.ai.auto-tagger.run');

// Languages (Idiomas del Tenant)
Route::get("$adminPath/languages", 'tenant.LanguagesController@index')
     ->middleware(['auth', 'permission:settings.view'])
     ->name('tenant.languages.index');
Route::get("$adminPath/languages/create", 'tenant.LanguagesController@create')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.languages.create');
Route::post("$adminPath/languages/store", 'tenant.LanguagesController@store')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.languages.store');
Route::get("$adminPath/languages/{id}/edit", 'tenant.LanguagesController@edit')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.languages.edit');
Route::post("$adminPath/languages/{id}/update", 'tenant.LanguagesController@update')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.languages.update');
Route::post("$adminPath/languages/{id}/delete", 'tenant.LanguagesController@delete')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.languages.delete');
Route::post("$adminPath/languages/{id}/toggle", 'tenant.LanguagesController@toggle')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.languages.toggle');
Route::post("$adminPath/languages/update-order", 'tenant.LanguagesController@updateOrder')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.languages.update-order');
Route::post("$adminPath/languages/set-default", 'tenant.LanguagesController@setDefault')
     ->middleware(['auth', 'permission:settings.edit'])
     ->name('tenant.languages.set-default');

// Roles
Route::get("$adminPath/roles/permissions", 'tenant.RoleController@permissionsPanel')
     ->middleware(['auth', 'permission:roles.assign']);
Route::post("$adminPath/roles/permissions", 'tenant.RoleController@savePermissionsPanel')
     ->middleware(['auth', 'permission:roles.assign']);
Route::get("$adminPath/roles/{id}/permissions", 'tenant.RoleController@permissions')->middleware(['auth', 'permission:roles.assign']);
Route::post("$adminPath/roles/{id}/permissions", 'tenant.RoleController@savePermissions')->middleware(['auth', 'permission:roles.assign']);

// Rutas para la gestión de roles
Route::get("$adminPath/roles", 'tenant.RoleController@index')->middleware(['auth', 'permission:roles.view']);
Route::get("$adminPath/roles/create", 'tenant.RoleController@create')->middleware(['auth', 'permission:roles.create']);
Route::post("$adminPath/roles/create", 'tenant.RoleController@store')->middleware(['auth', 'permission:roles.create']);
Route::get("$adminPath/roles/{id}/edit", 'tenant.RoleController@edit')->middleware(['auth', 'permission:roles.edit']);
Route::post("$adminPath/roles/{id}/edit", 'tenant.RoleController@update')->middleware(['auth', 'permission:roles.edit']);

// Rutas para la gestión de páginas del tenant
// Editor styles CSS (dynamic, for TinyMCE content_css)
Route::get("$adminPath/api/editor-styles.css", 'tenant.PageController@editorStylesCss')
     ->middleware(['auth'])
     ->name('tenant.editor.styles');

// Editorial collections use the existing page permissions and authenticated tenant context.
foreach ([['get','collections','index'],['get','collections/create','create'],['get','collections/search','search'],['post','collections/store','store'],['get','collections/{id}/edit','edit'],['get','collections/{id}/preview','preview'],['post','collections/{id}','save']] as [$verb,$path,$action]) {
    Route::$verb("$adminPath/$path", function ($id=null) use ($action) {
        return (new \Screenart\Musedock\Controllers\Tenant\CollectionController())->handle($action,$id===null?null:(int)$id);
    })->middleware(['auth']);
}

Route::get("$adminPath/pages/{id}/preview", function($id){
    return (new \Screenart\Musedock\Controllers\Tenant\CollectionController())->pagePreview((int)$id);
})->middleware(['auth']);

// Vista previa de lo que hay en el editor sin guardar (páginas y entradas del blog)
Route::post("$adminPath/preview-unsaved", function () {
    return (new \Screenart\Musedock\Controllers\Tenant\UnsavedPreviewController())->store();
})->middleware(['auth']);
Route::get("$adminPath/preview-unsaved/{token}", function ($token) {
    return (new \Screenart\Musedock\Controllers\Tenant\UnsavedPreviewController())->frame($token);
})->middleware(['auth']);
Route::get("$adminPath/preview-unsaved/{token}/render", function ($token) {
    return (new \Screenart\Musedock\Controllers\Tenant\UnsavedPreviewController())->render($token);
})->middleware(['auth']);

Route::get("$adminPath/pages", 'tenant.PageController@index')
     ->middleware(['auth'])
     ->name('tenant.pages.index');
Route::get("$adminPath/pages/create", 'tenant.PageController@create')
     ->middleware(['auth'])
     ->name('tenant.pages.create');
Route::post("$adminPath/pages/store", 'tenant.PageController@store')
     ->middleware(['auth'])
     ->name('tenant.pages.store');
Route::get("$adminPath/pages/{id}/edit", 'tenant.PageController@edit')
     ->middleware(['auth'])
     ->name('tenant.pages.edit');
Route::put("$adminPath/pages/{id}", 'tenant.PageController@update')
     ->middleware(['auth'])
     ->name('tenant.pages.update');
Route::delete("$adminPath/pages/{id}", 'tenant.PageController@destroy')
     ->middleware(['auth'])
     ->name('tenant.pages.delete');
Route::delete("$adminPath/pages/{id}/delete", 'tenant.PageController@destroy')
     ->middleware(['auth'])
     ->name('tenant.pages.delete.path');
Route::post("$adminPath/pages/{id}/delete", 'tenant.PageController@destroy')
     ->middleware(['auth'])
     ->name('tenant.pages.delete.post');

// Acciones en lote para páginas
Route::post("$adminPath/pages/bulk", 'tenant.PageController@bulk')
     ->middleware(['auth'])
     ->name('tenant.pages.bulk');
Route::post("$adminPath/pages/bulk-update", 'tenant.PageController@bulkUpdate')
     ->middleware(['auth'])
     ->name('tenant.pages.bulk.update');
Route::get("$adminPath/pages/bulk-edit", 'tenant.PageController@bulkEditForm')
     ->middleware(['auth'])
     ->name('tenant.pages.bulk.edit');

// ========== SISTEMA DE VERSIONES/REVISIONES - PÁGINAS ==========

// Historial de revisiones
Route::get("$adminPath/pages/{id}/revisions", 'tenant.PageController@revisions')
     ->middleware(['auth'])
     ->name('tenant.pages.revisions');

// Restaurar revisión
Route::post("$adminPath/pages/{pageId}/revisions/{revisionId}/restore", 'tenant.PageController@restoreRevision')
     ->middleware(['auth'])
     ->name('tenant.pages.revision.restore');

// Acciones masivas sobre revisiones
Route::post("$adminPath/pages/{pageId}/revisions/bulk", 'tenant.PageController@bulkRevisions')
     ->middleware(['auth'])
     ->name('tenant.pages.revisions.bulk');

// Preview de revisión
Route::get("$adminPath/pages/{pageId}/revisions/{revisionId}/preview", 'tenant.PageController@previewRevision')
     ->middleware(['auth'])
     ->name('tenant.pages.revision.preview');

// Comparar dos revisiones
Route::get("$adminPath/pages/{pageId}/revisions/{revisionId1}/compare/{revisionId2}", 'tenant.PageController@compareRevisions')
     ->middleware(['auth'])
     ->name('tenant.pages.revisions.compare');

// Papelera
Route::get("$adminPath/pages/trash", 'tenant.PageController@trash')
     ->middleware(['auth'])
     ->name('tenant.pages.trash');

// Restaurar desde papelera
Route::post("$adminPath/pages/{id}/restore", 'tenant.PageController@restoreFromTrash')
     ->middleware(['auth'])
     ->name('tenant.pages.restore');

// Eliminar permanentemente
Route::delete("$adminPath/pages/{id}/force-delete", 'tenant.PageController@forceDelete')
     ->middleware(['auth'])
     ->name('tenant.pages.force-delete');

// Autoguardado
Route::post("$adminPath/pages/{id}/autosave", 'tenant.PageController@autosave')
     ->middleware(['auth'])
     ->name('tenant.pages.autosave');

// Traducciones de páginas
Route::get("$adminPath/pages/{id}/translations/{locale}", 'tenant.PageController@editTranslation')
     ->middleware(['auth'])
     ->name('tenant.pages.translation.edit');
Route::post("$adminPath/pages/{id}/translations/{locale}", 'tenant.PageController@updateTranslation')
     ->middleware(['auth'])
     ->name('tenant.pages.translation.update');

// Rutas para la gestión de menús del tenant
Route::get("$adminPath/menus", 'tenant.MenuController@index')
     ->middleware(['auth'])
     ->name('tenant.menus.index');
Route::get("$adminPath/menus/create", 'tenant.MenuController@createForm')
     ->middleware(['auth'])
     ->name('tenant.menus.create');
Route::post("$adminPath/menus/store", 'tenant.MenuController@store')
     ->middleware(['auth'])
     ->name('tenant.menus.store');
Route::get("$adminPath/menus/{id}/edit", 'tenant.MenuController@edit')
     ->middleware(['auth'])
     ->name('tenant.menus.edit');
Route::put("$adminPath/menus/{id}", 'tenant.MenuController@update')
     ->middleware(['auth'])
     ->name('tenant.menus.update');
Route::delete("$adminPath/menus/{id}", 'tenant.MenuController@destroy')
     ->middleware(['auth'])
     ->name('tenant.menus.delete');
Route::post("$adminPath/menus/{id}/update-items", 'tenant.MenuController@updateItems')
     ->middleware(['auth'])
     ->name('tenant.menus.update-items');
Route::get("$adminPath/menus/add-pages", 'tenant.MenuController@addPages')
     ->middleware(['auth'])
     ->name('tenant.menus.add-pages');
Route::get("$adminPath/menus/add-custom", 'tenant.MenuController@addCustomLink')
     ->middleware(['auth'])
     ->name('tenant.menus.add-custom');

// Rutas para la gestión de menús del panel del tenant (tenant_menus)
Route::get("$adminPath/tenant-menus", 'tenant.TenantMenusController@index')
     ->middleware(['auth'])
     ->name('tenant-menus.index');
Route::get("$adminPath/tenant-menus/{id}/edit", 'tenant.TenantMenusController@edit')
     ->middleware(['auth'])
     ->name('tenant-menus.edit');
Route::post("$adminPath/tenant-menus/{id}/update", 'tenant.TenantMenusController@update')
     ->middleware(['auth'])
     ->name('tenant-menus.update');
Route::post("$adminPath/tenant-menus/toggle-active/{id}", 'tenant.TenantMenusController@toggleActive')
     ->middleware(['auth'])
     ->name('tenant-menus.toggle-active');

// ============================================================================
// TICKETS DE SOPORTE (Solo para multi-tenant)
// ============================================================================
// Listar tickets
Route::get("$adminPath/tickets", 'tenant.TicketsController@index')
     ->middleware(['auth'])
     ->name('tenant.tickets.index');

// Crear ticket
Route::get("$adminPath/tickets/create", 'tenant.TicketsController@create')
     ->middleware(['auth'])
     ->name('tenant.tickets.create');

Route::post("$adminPath/tickets", 'tenant.TicketsController@store')
     ->middleware(['auth'])
     ->name('tenant.tickets.store');

// Ver ticket
Route::get("$adminPath/tickets/{id}", 'tenant.TicketsController@show')
     ->middleware(['auth'])
     ->name('tenant.tickets.show');

// Responder a ticket
Route::post("$adminPath/tickets/{id}/reply", 'tenant.TicketsController@reply')
     ->middleware(['auth'])
     ->name('tenant.tickets.reply');

// Actualizar estado del ticket
Route::post("$adminPath/tickets/{id}/status", 'tenant.TicketsController@updateStatus')
     ->middleware(['auth'])
     ->name('tenant.tickets.update-status');

// Eliminar ticket
Route::delete("$adminPath/tickets/{id}", 'tenant.TicketsController@delete')
     ->middleware(['auth'])
     ->name('tenant.tickets.delete');

// ============================================================================
// NOTIFICACIONES API (Para campanilla en tiempo real)
// ============================================================================
// Obtener notificaciones no leídas
Route::get("$adminPath/api/notifications/unread", 'tenant.NotificationsController@getUnread')
     ->middleware(['auth'])
     ->name('tenant.notifications.unread');

// Obtener conteo de no leídas
Route::get("$adminPath/api/notifications/unread-count", 'tenant.NotificationsController@getUnreadCount')
     ->middleware(['auth'])
     ->name('tenant.notifications.unread-count');

// Marcar notificación como leída
Route::post("$adminPath/api/notifications/{id}/mark-read", 'tenant.NotificationsController@markAsRead')
     ->middleware(['auth'])
     ->name('tenant.notifications.mark-read');

// Marcar todas como leídas
Route::post("$adminPath/api/notifications/mark-all-read", 'tenant.NotificationsController@markAllAsRead')
     ->middleware(['auth'])
     ->name('tenant.notifications.mark-all-read');

// ============================================================================
// SLIDERS (Gestión de sliders del tenant)
// ============================================================================
Route::get("$adminPath/sliders", 'tenant.SliderController@index')
     ->middleware(['auth'])
     ->name('tenant.sliders.index');
Route::get("$adminPath/sliders/create", 'tenant.SliderController@create')
     ->middleware(['auth'])
     ->name('tenant.sliders.create');
Route::post("$adminPath/sliders", 'tenant.SliderController@store')
     ->middleware(['auth'])
     ->name('tenant.sliders.store');
Route::get("$adminPath/sliders/{id}/edit", 'tenant.SliderController@edit')
     ->middleware(['auth'])
     ->name('tenant.sliders.edit');
Route::post("$adminPath/sliders/{id}/update", 'tenant.SliderController@update')
     ->middleware(['auth'])
     ->name('tenant.sliders.update');
Route::post("$adminPath/sliders/{id}/destroy", 'tenant.SliderController@destroy')
     ->middleware(['auth'])
     ->name('tenant.sliders.destroy');

// Slides (diapositivas)
Route::get("$adminPath/sliders/{sliderId}/slides/create", 'tenant.SliderController@createSlide')
     ->middleware(['auth'])
     ->name('tenant.slides.create');
Route::post("$adminPath/sliders/{sliderId}/slides", 'tenant.SliderController@storeSlide')
     ->middleware(['auth'])
     ->name('tenant.slides.store');
Route::get("$adminPath/sliders/slides/{slideId}/edit", 'tenant.SliderController@editSlide')
     ->middleware(['auth'])
     ->name('tenant.slides.edit');
Route::post("$adminPath/sliders/slides/{slideId}/update", 'tenant.SliderController@updateSlide')
     ->middleware(['auth'])
     ->name('tenant.slides.update');
Route::post("$adminPath/sliders/slides/{slideId}/destroy", 'tenant.SliderController@destroySlide')
     ->middleware(['auth'])
     ->name('tenant.slides.destroy');
Route::post("$adminPath/sliders/{sliderId}/slides/order", 'tenant.SliderController@updateOrder')
     ->middleware(['auth'])
     ->name('tenant.slides.order');

// ============================================================================
// UTILIDADES (Limpiar flashes, etc.)
// ============================================================================
// Limpiar mensajes flash de la sesión
Route::post("$adminPath/clear-flashes", function() {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    // Verificar que hay un admin autenticado
    if (!isset($_SESSION['admin'])) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'No autorizado']);
        exit;
    }

    // Limpiar flashes
    if (function_exists('clear_all_flashes')) {
        clear_all_flashes();
    } else {
        unset($_SESSION['_flash']);
    }

    header('Content-Type: application/json');
    echo json_encode(['success' => true]);
    exit;
})->middleware(['auth'])->name('tenant.settings.clearFlashes');

// ── Ads Management ──────────────────────────────────────────────────────
Route::get("$adminPath/ads", 'tenant.AdsController@index')
     ->middleware(['auth'])->name('tenant.ads.index');
Route::get("$adminPath/ads/create", 'tenant.AdsController@create')
     ->middleware(['auth'])->name('tenant.ads.create');
Route::post("$adminPath/ads", 'tenant.AdsController@store')
     ->middleware(['auth'])->name('tenant.ads.store');
Route::get("$adminPath/ads/{id}/edit", 'tenant.AdsController@edit')
     ->middleware(['auth'])->name('tenant.ads.edit');
Route::post("$adminPath/ads/{id}", 'tenant.AdsController@update')
     ->middleware(['auth'])->name('tenant.ads.update');
Route::post("$adminPath/ads/{id}/toggle", 'tenant.AdsController@toggle')
     ->middleware(['auth'])->name('tenant.ads.toggle');
Route::post("$adminPath/ads/{id}/delete", 'tenant.AdsController@delete')
     ->middleware(['auth'])->name('tenant.ads.delete');
Route::post("$adminPath/ads/ads-txt", 'tenant.AdsController@saveAdsTxt')
     ->middleware(['auth'])->name('tenant.ads.adstxt');

Route::get("$adminPath/mcp/direct", fn() => (new \Screenart\Musedock\Services\Mcp\Direct\Admin())->handle())->middleware('auth');
Route::post("$adminPath/mcp/direct", fn() => (new \Screenart\Musedock\Services\Mcp\Direct\Admin())->handle())->middleware('auth');

Route::get("$adminPath/mcp/instructions", fn() => (new \Screenart\Musedock\Services\Mcp\Direct\SiteInstructionsAdmin())->handle())->middleware('auth');
Route::post("$adminPath/mcp/instructions", fn() => (new \Screenart\Musedock\Services\Mcp\Direct\SiteInstructionsAdmin())->handle())->middleware('auth');
