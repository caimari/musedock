(function() {
function initializeCookieConsent() {

    const consentPopup = document.getElementById('cookie-consent-popup');
    const preferencesModal = document.getElementById('cookie-preferences-modal');
    const acceptAllBtnPopup = document.getElementById('cookie-accept-all');
    const rejectAllBtnPopup = document.getElementById('cookie-reject-all');
    const managePrefsBtnPopup = document.getElementById('cookie-manage-prefs');

    const closeModalBtn = document.getElementById('cookie-modal-close');
    const savePrefsBtnModal = document.getElementById('cookie-modal-save');
    const acceptAllBtnModal = document.getElementById('cookie-modal-accept-all');
    const rejectAllBtnModal = document.getElementById('cookie-modal-reject-all');

    const targetingToggle = document.getElementById('cookie-pref-targeting');
    const analyticsToggle = document.getElementById('cookie-pref-analytics');

    const COOKIE_CONSENT_KEY = 'cookie_consent_preferences';
    const CONSENT_GIVEN_KEY = 'cookie_consent_given';

    if (!consentPopup || consentPopup.dataset.consentInitialized === 'true') return;
    consentPopup.dataset.consentInitialized = 'true';
    // Keep fixed overlays outside any transformed/clipped theme containers.
    document.body.appendChild(consentPopup);
    if (preferencesModal) document.body.appendChild(preferencesModal);
    let memoryPreferences = null;
    let memoryConsent = false;
    function storageRead(key) { try { return window.localStorage.getItem(key); } catch (e) { return null; } }
    function storageWrite(key, value) { try { window.localStorage.setItem(key, value); } catch (e) {} }
    function cookieRead(name) {
        const item = document.cookie.split(';').map(v => v.trim()).find(v => v.startsWith(name + '='));
        return item ? item.slice(name.length + 1) : null;
    }
    function hasConsent() {
        return memoryConsent || storageRead(CONSENT_GIVEN_KEY) === 'true' || cookieRead('musedock_cookies_accepted') === 'true';
    }

    // --- Funciones Principales ---

    function getConsentPreferences() {
        const savedPrefs = storageRead(COOKIE_CONSENT_KEY);
        if (savedPrefs) {
            try {
                const parsed = JSON.parse(savedPrefs);
                if (typeof parsed === 'object' && parsed !== null) {
                    return {
                        necessary: true,
                        analytics: !!parsed.analytics,
                        targeting: !!parsed.targeting
                    };
                }
            } catch (e) {
                console.error("Error parsing saved cookie preferences:", e);
            }
        }
        return memoryPreferences || { necessary: true, analytics: cookieRead('musedock_cookie_analytics') === 'true', targeting: cookieRead('musedock_cookie_targeting') === 'true' };
    }

    function saveConsentPreferences(prefs) {
        const prefsToSave = {
            necessary: true,
            analytics: !!prefs.analytics,
            targeting: !!prefs.targeting
        };
        memoryPreferences = prefsToSave;
        memoryConsent = true;
        storageWrite(COOKIE_CONSENT_KEY, JSON.stringify(prefsToSave));
        storageWrite(CONSENT_GIVEN_KEY, 'true');
        // Guardar cookies para que PHP pueda leerlas
        setCookie('musedock_cookies_accepted', 'true', 365);
        setCookie('musedock_cookie_analytics', prefs.analytics ? 'true' : 'false', 365);
        setCookie('musedock_cookie_targeting', prefs.targeting ? 'true' : 'false', 365);
        applyConsentPreferences(prefsToSave);
        // Aviso a otros scripts de la página (p. ej. vídeos externos que esperan consentimiento)
        try { window.dispatchEvent(new CustomEvent('musedock:consent', { detail: prefsToSave })); } catch (e) {}
    }

    function setCookie(name, value, days) {
        const expires = new Date();
        expires.setTime(expires.getTime() + (days * 24 * 60 * 60 * 1000));
        document.cookie = name + '=' + value + ';expires=' + expires.toUTCString() + ';path=/;SameSite=Lax';
    }

    function applyConsentPreferences(prefs) {
        // Analytics cookies
        try {
        if (typeof window.MuseDockAnalytics !== 'undefined') {
            if (prefs.analytics) {
                window.MuseDockAnalytics.init();
            } else if (typeof window.MuseDockAnalytics.stop === 'function') {
                // Revocación: detener tracking y borrar cookies de analítica
                window.MuseDockAnalytics.stop();
            }
        }
        } catch (e) { console.warn('Analytics consent update failed'); }
        // Targeting cookies (marketing, redes sociales, etc.)
        if (prefs.targeting) {
            // Aqui se pueden cargar scripts de marketing si se configuran
        } else {
            // Eliminar cookies de targeting si existen
            deleteCookie('_fbp');
        }
    }

    function showConsentPopup() {
        if (consentPopup) {
            consentPopup.style.display = consentPopup.classList.contains('cookie-layout-modal') ? 'flex' : 'block';
        }
    }

    function hideConsentPopup() {
        if (consentPopup) consentPopup.style.display = 'none';
    }

    function showPreferencesModal() {
        const currentPrefs = getConsentPreferences();
        if (analyticsToggle) analyticsToggle.checked = currentPrefs.analytics;
        if (targetingToggle) targetingToggle.checked = currentPrefs.targeting;
        if (preferencesModal) preferencesModal.style.display = 'flex';
    }

    function hidePreferencesModal() {
        if (preferencesModal) preferencesModal.style.display = 'none';
    }

    // --- Logica de Inicializacion ---
    const consentGiven = hasConsent();

    // Sitios con el aviso de Google (AdSense, «Privacidad y mensajes», IAB TCF v2):
    // el aviso propio espera; si aparece el de Google, se queda oculto y toma de él la decisión
    // (medición = propósitos 1 y 8; publicidad = 1, 3 y 4). Si el de Google no aparece
    // (bloqueador, fallo de carga o visitante fuera del EEE/Reino Unido/Suiza), se muestra el propio.
    const googleCmpMode = consentPopup.dataset.googleCmp === '1';
    let googleCmpActive = false;

    function prefsFromTcf(tcData) {
        const c = (tcData && tcData.purpose && tcData.purpose.consents) || {};
        return {
            necessary: true,
            analytics: !!(c[1] && c[8]),
            targeting: !!(c[1] && c[3] && c[4])
        };
    }

    function watchGoogleCmp() {
        // Respaldo: si en 6 s no hay rastro del aviso de Google, se muestra el propio.
        // Se sigue vigilando hasta 30 s (móviles con conexión lenta): si el de Google aparece tarde,
        // el propio se retira y se toma la decisión del de Google, para no ver nunca los dos a la vez.
        const started = Date.now();
        let googleSeen = false;
        let listening = false;
        const fallbackTimer = setTimeout(function () {
            if (!googleSeen && !hasConsent()) showConsentPopup();
        }, 6000);
        function onTcf(tcData, success) {
            if (!success || !tcData) return;
            if (tcData.gdprApplies === false) {
                // Google no pide consentimiento a este visitante: decide el aviso propio
                clearTimeout(fallbackTimer);
                if (!hasConsent()) showConsentPopup();
                return;
            }
            if (tcData.eventStatus === 'cmpuishown') {
                googleSeen = googleCmpActive = true;
                clearTimeout(fallbackTimer);
                hideConsentPopup();
                hidePreferencesModal();
            } else if (tcData.eventStatus === 'useractioncomplete' || (tcData.eventStatus === 'tcloaded' && tcData.tcString)) {
                googleSeen = googleCmpActive = true;
                clearTimeout(fallbackTimer);
                hideConsentPopup();
                saveConsentPreferences(prefsFromTcf(tcData));
            }
        }
        (function waitForTcf() {
            if (!listening && typeof window.__tcfapi === 'function') {
                listening = true;
                try { window.__tcfapi('addEventListener', 2, onTcf); } catch (e) {}
                return;
            }
            if (Date.now() - started < 30000) setTimeout(waitForTcf, 300);
        })();
    }

    if (consentGiven) {
        const prefs = getConsentPreferences();
        applyConsentPreferences(prefs);
    }
    if (googleCmpMode) {
        // También con consentimiento previo: si el visitante cambia su decisión en el aviso de Google, se sincroniza
        watchGoogleCmp();
    } else if (!consentGiven) {
        showConsentPopup();
    }

    // --- Event Listeners ---

    if (acceptAllBtnPopup) {
        acceptAllBtnPopup.addEventListener('click', () => {
            const prefs = { necessary: true, analytics: true, targeting: true };
            saveConsentPreferences(prefs);
            hideConsentPopup();
        });
    }

    if (rejectAllBtnPopup) {
        rejectAllBtnPopup.addEventListener('click', () => {
            const prefs = { necessary: true, analytics: false, targeting: false };
            saveConsentPreferences(prefs);
            hideConsentPopup();
        });
    }

    if (managePrefsBtnPopup) {
        managePrefsBtnPopup.addEventListener('click', () => {
            hideConsentPopup();
            showPreferencesModal();
        });
    }

    if (closeModalBtn) {
        closeModalBtn.addEventListener('click', () => {
            hidePreferencesModal();
            if (!hasConsent()) {
                showConsentPopup();
            }
        });
    }

    if (preferencesModal) {
        preferencesModal.addEventListener('click', (event) => {
            if (event.target === preferencesModal) {
                hidePreferencesModal();
                if (!hasConsent()) {
                    showConsentPopup();
                }
            }
        });
    }

    if (savePrefsBtnModal) {
        savePrefsBtnModal.addEventListener('click', () => {
            const prefs = {
                necessary: true,
                analytics: analyticsToggle ? analyticsToggle.checked : false,
                targeting: targetingToggle ? targetingToggle.checked : false
            };
            saveConsentPreferences(prefs);
            hidePreferencesModal();
        });
    }

    if (acceptAllBtnModal) {
        acceptAllBtnModal.addEventListener('click', () => {
            const prefs = { necessary: true, analytics: true, targeting: true };
            saveConsentPreferences(prefs);
            hidePreferencesModal();
        });
    }

    if (rejectAllBtnModal) {
        rejectAllBtnModal.addEventListener('click', () => {
            const prefs = { necessary: true, analytics: false, targeting: false };
            saveConsentPreferences(prefs);
            hidePreferencesModal();
        });
    }

    // --- Enlace del footer para abrir configuracion de cookies (RGPD) ---
    const openCookieSettingsLink = document.getElementById('open-cookie-settings');

    if (openCookieSettingsLink) {
        openCookieSettingsLink.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            // Con el aviso de Google activo, «Configurar cookies» abre el suyo para cambiar la decisión
            if (googleCmpActive && window.googlefc && typeof window.googlefc.showRevocationMessage === 'function') {
                window.googlefc.showRevocationMessage();
                return;
            }
            // Mostrar el popup inicial de cookies (no el modal de preferencias)
            showConsentPopup();
        });
    }

    // --- Funciones Auxiliares ---

    function deleteCookie(name) {
        const path = '; Path=/';
        const expires = '; Expires=Thu, 01 Jan 1970 00:00:01 GMT;';
        let domain = '';
        if (window.location.hostname !== 'localhost') {
            domain = '; Domain=' + window.location.hostname.split('.').slice(-2).join('.');
        }
        document.cookie = name + '=' + path + domain + expires;
        document.cookie = name + '=' + path + '; Domain=' + window.location.hostname + expires;
        document.cookie = name + '=' + path + expires;
    }

}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeCookieConsent, {once:true});
} else {
    initializeCookieConsent();
}
})();
