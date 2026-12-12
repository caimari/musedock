<?php

namespace Screenart\Musedock\Services;

use Screenart\Musedock\Security\SessionSecurity;

/**
 * Servicio de Traducción Multi-idioma
 * Soporta traducciones para paneles Superadmin y Tenant
 */
class TranslationService
{
    private static $translations = [];
    private static $currentLocale = null;
    private static $fallbackLocale = 'es';
    private static $context = 'superadmin'; // superadmin | tenant

    /**
     * Cargar traducciones del idioma especificado
     */
    /** Auditoría 2026-11-30: formato de código de idioma admitido al construir rutas de fichero (evita "../x") */
    public static function isValidLocaleCode($locale): bool
    {
        return is_string($locale) && (bool) preg_match('/^[a-z]{2}(?:[-_][A-Za-z]{2})?$/D', $locale);
    }

    public static function load(string $locale, string $context = 'superadmin'): void
    {
        // Auditoría 2026-11-30: locale y contexto acaban en lang/{ctx}/{locale}.json; sin validar, ".." leía otros .json
        if (!self::isValidLocaleCode($locale)) {
            $locale = self::$fallbackLocale;
        }
        if (!in_array($context, ['superadmin', 'tenant'], true)) {
            $context = 'tenant';
        }
        self::$currentLocale = $locale;
        self::$context = $context;
        self::$translations[$context] = self::$translations[$context] ?? [];

        $translationFile = __DIR__ . "/../../lang/{$context}/{$locale}.json";

        if (file_exists($translationFile)) {
            $content = file_get_contents($translationFile);
            $translations = json_decode($content, true) ?? [];

            // Aplicar overrides desde BD (global + tenant actual)
            $overrides = self::loadOverrides($locale, $context);
            foreach ($overrides as $overrideKey => $overrideValue) {
                self::setTranslationValue($translations, $overrideKey, $overrideValue);
            }

            self::$translations[$context][$locale] = $translations;
            if (filter_var(\Screenart\Musedock\Env::get('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN)) { error_log("TranslationService: Loaded {$locale} for {$context} - " . count($translations) . " keys"); } // Auditoría 2026-10-05: solo en depuración
        } else {
            self::$translations[$context][$locale] = [];

            // Solo loguear si parece un locale válido (2 caracteres)
            if (strlen($locale) === 2) {
                error_log("TranslationService: File not found: {$translationFile}");
            }
            // Fallback al español
            $fallbackFile = __DIR__ . "/../../lang/{$context}/" . self::$fallbackLocale . ".json";
            if (file_exists($fallbackFile) && !isset(self::$translations[$context][self::$fallbackLocale])) {
                $content = file_get_contents($fallbackFile);
                $fallbackTranslations = json_decode($content, true) ?? [];

                $fallbackOverrides = self::loadOverrides(self::$fallbackLocale, $context);
                foreach ($fallbackOverrides as $overrideKey => $overrideValue) {
                    self::setTranslationValue($fallbackTranslations, $overrideKey, $overrideValue);
                }

                self::$translations[$context][self::$fallbackLocale] = $fallbackTranslations;
                if (filter_var(\Screenart\Musedock\Env::get('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN)) { error_log("TranslationService: Loaded fallback {$context}/" . self::$fallbackLocale); } // Auditoría 2026-10-05: solo en depuración
            }
        }
    }

    /**
     * Obtener traducción por clave
     */
    public static function get(string $key, array $replace = [], ?string $locale = null): string
    {
        // Si no se especifica locale, obtener el actual (respeta force_lang)
        if ($locale === null) {
            $locale = self::$currentLocale ?? self::getCurrentLocale();
        }
        $context = self::$context;

        // Si no está cargado, cargar
        if (!isset(self::$translations[$context][$locale])) {
            self::load($locale, $context);
        }

        // Buscar en el idioma actual
        $translation = self::findTranslation($key, $locale, $context);

        // Si no existe, buscar la etiqueta en otro idioma que sí la tenga (por defecto el español)
        if ($translation === null) {
            $translation = self::fallbackTranslation($key, $locale, $context);
        }

        // Si aún no existe, retornar la clave
        if ($translation === null) {
            return $key;
        }

        // Reemplazar placeholders
        foreach ($replace as $search => $value) {
            $translation = str_replace(":{$search}", $value, $translation);
        }

        return $translation;
    }

    /**
     * Texto de una etiqueta que falta en el idioma actual: lo toma del idioma de respaldo (español) y, si
     * tampoco está, de cualquier otro idioma del mismo contexto que sí la tenga.
     *
     * Carga esos idiomas SIN cambiar el idioma actual de la página: load() lo fija, y antes una sola etiqueta
     * sin traducir dejaba el resto de la página en el idioma de respaldo.
     */
    private static function fallbackTranslation(string $key, string $locale, string $context): ?string
    {
        $currentLocale = self::$currentLocale;
        $currentContext = self::$context;
        try {
            $order = [self::$fallbackLocale];
            foreach (glob(__DIR__ . "/../../lang/{$context}/*.json") ?: [] as $file) {
                $code = basename($file, '.json');
                if (!in_array($code, $order, true)) {
                    $order[] = $code;
                }
            }
            foreach ($order as $code) {
                if ($code === $locale) {
                    continue;
                }
                if (!isset(self::$translations[$context][$code])) {
                    self::load($code, $context);
                }
                $translation = self::findTranslation($key, $code, $context);
                if ($translation !== null) {
                    return $translation;
                }
            }

            return null;
        } finally {
            self::$currentLocale = $currentLocale;
            self::$context = $currentContext;
        }
    }

    /**
     * Buscar traducción en el array cargado (soporta dot notation)
     */
    private static function findTranslation(string $key, string $locale, string $context): ?string
    {
        $keys = explode('.', $key);
        $value = self::$translations[$context][$locale] ?? [];

        foreach ($keys as $k) {
            if (!isset($value[$k])) {
                return null;
            }
            $value = $value[$k];
        }

        return is_string($value) ? $value : null;
    }

    /**
     * Cargar overrides de traducciones desde base de datos.
     * Orden de prioridad:
     * 1) Global (tenant_id = 0)
     * 2) Tenant actual (tenant_id = X), si existe
     */
    private static function loadOverrides(string $locale, string $context): array
    {
        try {
            $pdo = \Screenart\Musedock\Database::connect();

            $tenantId = 0;
            if (function_exists('tenant_id')) {
                $currentTenantId = tenant_id();
                if (is_numeric($currentTenantId) && (int) $currentTenantId > 0) {
                    $tenantId = (int) $currentTenantId;
                }
            }

            if ($tenantId > 0) {
                $stmt = $pdo->prepare("
                    SELECT translation_key, translation_value
                    FROM translation_overrides
                    WHERE context = :context
                      AND locale = :locale
                      AND tenant_id IN (0, :tenant_id)
                    ORDER BY tenant_id ASC, id ASC
                ");
                $stmt->execute([
                    'context' => $context,
                    'locale' => $locale,
                    'tenant_id' => $tenantId,
                ]);
            } else {
                $stmt = $pdo->prepare("
                    SELECT translation_key, translation_value
                    FROM translation_overrides
                    WHERE context = :context
                      AND locale = :locale
                      AND tenant_id = 0
                    ORDER BY id ASC
                ");
                $stmt->execute([
                    'context' => $context,
                    'locale' => $locale,
                ]);
            }

            $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            if (empty($rows)) {
                return [];
            }

            $overrides = [];
            foreach ($rows as $row) {
                $key = trim((string) ($row['translation_key'] ?? ''));
                if ($key === '') {
                    continue;
                }
                $overrides[$key] = (string) ($row['translation_value'] ?? '');
            }

            return $overrides;
        } catch (\Throwable $e) {
            // Si la tabla no existe aún o hay error de BD, continuar con JSON base.
            return [];
        }
    }

    /**
     * Establece el valor de una clave de traducción usando notación punto.
     * Ejemplo: "dashboard.title" => ['dashboard' => ['title' => '...']]
     */
    private static function setTranslationValue(array &$translations, string $key, string $value): void
    {
        $segments = explode('.', $key);
        $cursor = &$translations;
        $lastIndex = count($segments) - 1;

        foreach ($segments as $index => $segment) {
            $segment = trim($segment);
            if ($segment === '') {
                return;
            }

            if ($index === $lastIndex) {
                $cursor[$segment] = $value;
                return;
            }

            if (!isset($cursor[$segment]) || !is_array($cursor[$segment])) {
                $cursor[$segment] = [];
            }

            $cursor = &$cursor[$segment];
        }
    }

    /**
     * Obtener idioma actual desde configuración, sesión o navegador
     * NOTA: El panel superadmin NO se ve afectado por force_lang
     */
    public static function getCurrentLocale(): string
    {
        SessionSecurity::startSession();

        // Idioma fijado por la URL (/en/...): manda sobre sesión y cookies en el frontend
        if (!empty($GLOBALS['__request_lang']) && strpos($_SERVER['REQUEST_URI'] ?? '', '/musedock') !== 0) {
            return self::$currentLocale = (string) $GLOBALS['__request_lang'];
        }

        // Si estamos en contexto superadmin, usar superadmin_locale (ignora force_lang)
        $isSuperadmin = self::$context === 'superadmin' ||
                        strpos($_SERVER['REQUEST_URI'] ?? '', '/musedock') === 0;

        if ($isSuperadmin) {
            // Prioridad para superadmin: superadmin_locale > locale > lang > cookie
            if (self::isValidLocaleCode($_SESSION['superadmin_locale'] ?? null)) {
                self::$currentLocale = $_SESSION['superadmin_locale'];
                return self::$currentLocale;
            }
            if (self::isValidLocaleCode($_SESSION['locale'] ?? null)) {
                self::$currentLocale = $_SESSION['locale'];
                return self::$currentLocale;
            }
            if (self::isValidLocaleCode($_SESSION['lang'] ?? null)) {
                self::$currentLocale = $_SESSION['lang'];
                return self::$currentLocale;
            }
            if (self::isValidLocaleCode($_COOKIE['superadmin_locale'] ?? null)) {
                self::$currentLocale = $_COOKIE['superadmin_locale'];
                return self::$currentLocale;
            }
            // Match the panel language selector: absent a saved preference, use Spanish.
            // Frontend force_lang and browser language must not select the admin language.
            return self::$currentLocale = self::$fallbackLocale;
        }

        // Para frontend: usar detectLanguage() que maneja force_lang
        if (function_exists('detectLanguage')) {
            self::$currentLocale = detectLanguage();
            return self::$currentLocale;
        }

        // Fallback manual para frontend
        // 1. Verificar force_lang en settings (solo para frontend)
        $forceLang = function_exists('site_setting') ? site_setting('force_lang') : null;
        if (!empty($forceLang)) {
            self::$currentLocale = $forceLang;
            return self::$currentLocale;
        }

        // 2. Verificar sesión
        if (self::isValidLocaleCode($_SESSION['locale'] ?? null)) {
            self::$currentLocale = $_SESSION['locale'];
            return self::$currentLocale;
        }
        if (self::isValidLocaleCode($_SESSION['lang'] ?? null)) {
            self::$currentLocale = $_SESSION['lang'];
            return self::$currentLocale;
        }

        // 3. Verificar cookie
        if (self::isValidLocaleCode($_COOKIE['locale'] ?? null)) {
            self::$currentLocale = $_COOKIE['locale'];
            $_SESSION['locale'] = self::$currentLocale;
            return self::$currentLocale;
        }

        // 4. Detectar desde navegador
        $browserLang = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
        if (strpos($browserLang, 'en') !== false) {
            self::$currentLocale = 'en';
        } else {
            self::$currentLocale = self::$fallbackLocale;
        }

        return self::$currentLocale;
    }

    /**
     * Establecer idioma actual (guardar en sesión y cookie)
     */
    public static function setLocale(string $locale): void
    {
        // Obtener idiomas válidos
        $validLocales = ['es', 'en'];
        try {
            $pdo = \Screenart\Musedock\Database::connect();
            $tenantId = tenant_id();
            if ($tenantId) {
                // Tenant: obtener idiomas del tenant
                $stmt = $pdo->prepare("SELECT code FROM languages WHERE tenant_id = ? AND active = 1");
                $stmt->execute([$tenantId]);
            } else {
                // Global/Superadmin: obtener idiomas globales
                $stmt = $pdo->prepare("SELECT code FROM languages WHERE tenant_id IS NULL AND active = 1");
                $stmt->execute();
            }
            $dbLocales = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            if (!empty($dbLocales)) {
                $validLocales = $dbLocales;
            }
        } catch (\Exception $e) {}

        if (!in_array($locale, $validLocales)) {
            $locale = self::$fallbackLocale;
        }

        self::$currentLocale = $locale;

        // Guardar en sesión
        SessionSecurity::startSession();
        $_SESSION['locale'] = $locale;
        $_SESSION['lang'] = $locale; // Compatibilidad con detectLanguage()

        // Si estamos en superadmin, guardar también en superadmin_locale
        $isSuperadmin = self::$context === 'superadmin' ||
                        strpos($_SERVER['REQUEST_URI'] ?? '', '/musedock') === 0;
        if ($isSuperadmin) {
            $_SESSION['superadmin_locale'] = $locale;
        }

        // Guardar en cookie (30 días)
        if (!headers_sent()) {
            setcookie('locale', $locale, time() + (30 * 24 * 60 * 60), '/', '', false, true);
        }
    }

    /**
     * Establecer contexto (superadmin o tenant)
     */
    public static function setContext(string $context): void
    {
        self::$context = $context;
    }

    /**
     * Obtener todos los idiomas disponibles
     */
    public static function getAvailableLocales(): array
    {
        return [
            'es' => 'Español',
            'en' => 'English'
        ];
    }

    /**
     * Traducción con pluralización
     */
    public static function choice(string $key, int $count, array $replace = [], ?string $locale = null): string
    {
        $translation = self::get($key, $replace, $locale);

        // Formato simple: "item|items"
        if (strpos($translation, '|') !== false) {
            $parts = explode('|', $translation);
            return $count === 1 ? $parts[0] : ($parts[1] ?? $parts[0]);
        }

        return $translation;
    }
}
