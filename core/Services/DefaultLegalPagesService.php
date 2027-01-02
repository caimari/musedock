<?php

namespace Screenart\Musedock\Services;

/**
 * Service to provide default legal pages content when user hasn't created custom ones.
 * Supports: cookie-policy, terms-and-conditions, privacy
 * Languages: es, en
 */
class DefaultLegalPagesService
{
    /**
     * Supported legal page slugs
     */
    public const LEGAL_SLUGS = [
        'cookie-policy',
        'terms-and-conditions',
        'privacy',
        'aviso-legal',
    ];

    /**
     * Mapeo de variantes de slug a su slug canónico.
     * Permite que URLs como /politica-de-cookies muestren la página legal por defecto.
     */
    private const SLUG_ALIASES = [
        // Cookies
        'cookies'              => 'cookie-policy',
        'politica-de-cookies'  => 'cookie-policy',
        'politica-cookies'     => 'cookie-policy',
        // Privacy
        'privacidad'                => 'privacy',
        'politica-de-privacidad'    => 'privacy',
        'politica-privacidad'       => 'privacy',
        // Terms
        'terminos-y-condiciones'         => 'terms-and-conditions',
        'terminos-y-condiciones-de-uso'  => 'terms-and-conditions',
        'terminos'                       => 'terms-and-conditions',
        'terms'                          => 'terms-and-conditions',
        'condiciones-de-uso'             => 'terms-and-conditions',
        // Legal
        'legal'       => 'aviso-legal',
        'aviso_legal' => 'aviso-legal',
    ];

    /**
     * Check if a slug is a legal page slug (including aliases)
     */
    public static function isLegalPageSlug(string $slug): bool
    {
        return in_array($slug, self::LEGAL_SLUGS, true) || isset(self::SLUG_ALIASES[$slug]);
    }

    /**
     * Resolve a slug alias to its canonical slug
     */
    public static function resolveSlug(string $slug): string
    {
        return self::SLUG_ALIASES[$slug] ?? $slug;
    }

    /**
     * Get default legal page content
     *
     * @param string $slug The page slug (cookie-policy, terms-and-conditions, privacy)
     * @param string $locale The language code (es, en)
     * @return array|null Array with 'title' and 'content', or null if not found
     */
    public static function getDefaultPage(string $slug, string $locale = 'es'): ?array
    {
        // Resolver alias (ej: 'politica-de-cookies' → 'cookie-policy')
        $slug = self::resolveSlug($slug);

        $siteName = site_setting('site_name', 'Nuestro Sitio');
        $lastUpdated = date('d/m/Y');

        // Legal data (fallback to contact data if legal-specific fields are empty)
        $legalName = site_setting('legal_name', '') ?: $siteName;
        $legalEmail = site_setting('legal_email', '') ?: site_setting('contact_email', 'info@example.com');
        $legalAddress = site_setting('legal_address', '') ?: site_setting('contact_address', '');
        $legalNif = site_setting('legal_nif', '');
        $legalRegistryData = site_setting('legal_registry_data', '');
        $entityType = site_setting('legal_entity_type', 'personal');
        $jurisdiction = site_setting('legal_jurisdiction', 'ES');
        $hasEconomicActivity = site_setting('site_has_economic_activity', '0') === '1';
        $targetsEU = site_setting('legal_targets_eu', '0') === '1';

        // Supervisory authority (with smart defaults)
        $supervisoryAuthority = site_setting('legal_supervisory_authority', '');
        if (empty($supervisoryAuthority)) {
            $defaultAuthorities = [
                'ES' => 'Agencia Española de Protección de Datos (AEPD) — www.aepd.es',
                'BR' => 'Autoridade Nacional de Proteção de Dados (ANPD) — www.gov.br/anpd',
                'MX' => 'Instituto Nacional de Transparencia (INAI) — www.inai.org.mx',
                'AR' => 'Agencia de Acceso a la Información Pública (AAIP) — www.argentina.gob.ar/aaip',
            ];
            $supervisoryAuthority = $defaultAuthorities[$jurisdiction] ?? '';
        }

        // Determine if GDPR applies (EU/EEE jurisdiction or targets EU users)
        $isEU = in_array($jurisdiction, ['ES', 'EU']);
        $gdprApplies = $isEU || $targetsEU;
        // LGPD (Brazil) has similar data protection requirements
        $lgpdApplies = ($jurisdiction === 'BR');
        // Feature toggles
        $usesAnalyticsCookies = site_setting('site_uses_analytics_cookies', '0') === '1';
        $hasUserRegistration = site_setting('site_has_user_registration', '0') === '1';
        $hasPaidServices = site_setting('site_has_paid_services', '0') === '1';

        // Detect active ads (auto-detect from ad_units table)
        $hasActiveAds = false;
        try {
            $__pdo = \Screenart\Musedock\Database::connect();
            $__tenantId = function_exists('tenant_id') ? tenant_id() : null;
            if ($__tenantId) {
                $__stmt = $__pdo->prepare("SELECT COUNT(*) FROM ad_units WHERE tenant_id = ? AND is_active = true");
                $__stmt->execute([$__tenantId]);
            } else {
                $__stmt = $__pdo->prepare("SELECT COUNT(*) FROM ad_units WHERE tenant_id IS NULL AND is_active = true");
                $__stmt->execute();
            }
            $hasActiveAds = (int)$__stmt->fetchColumn() > 0;
        } catch (\Exception $e) {}
        // Etiquetas de anuncios propias (p. ej. Google Ads para medir campañas): el sitio activa la casilla
        // «Publicidad» del aviso de cookies y la política tiene que explicarlo igual que con anuncios en la web.
        if (!$hasActiveAds && function_exists('site_setting') && site_setting('cookies_targeting_enabled', '0') == '1') {
            $hasActiveAds = true;
        }

        $pages = self::getPageTemplates($locale);

        // Sociedad de EE. UU. (p. ej. una LLC): aviso legal, privacidad y términos propios, sin normativa española.
        // La política de cookies sigue siendo la general.
        $usState = trim((string) site_setting('legal_us_state', ''));
        if ($jurisdiction === 'US') {
            $pages = array_merge($pages, self::getUsTemplates($locale));
            // Explicit opt-in: existing customer notices are unchanged unless a profile is selected.
            $pages = array_merge($pages, SharedUsLegalPagesService::getTemplates(
                $locale,
                (string) site_setting('legal_content_profile', '')
            ));
        }

        if (!isset($pages[$slug])) {
            return null;
        }

        $page = $pages[$slug];

        // Replace placeholders with actual values
        $replacements = [
            '{{site_name}}' => $siteName,
            '{{legal_name}}' => $legalName,
            '{{contact_email}}' => $legalEmail,
            '{{legal_email}}' => $legalEmail,
            '{{contact_address}}' => $legalAddress,
            '{{legal_address}}' => $legalAddress,
            '{{legal_address_parenthetical}}' => empty($legalAddress) ? '' : ' (' . $legalAddress . ')',
            '{{legal_nif}}' => $legalNif,
            '{{legal_registry_data}}' => $legalRegistryData,
            '{{supervisory_authority}}' => $supervisoryAuthority,
            '{{last_updated}}' => $lastUpdated,
            '{{current_year}}' => date('Y'),
            '{{us_state}}' => $locale === 'es' ? self::usStateEs($usState ?: 'New Mexico') : ($usState ?: 'New Mexico'),
        ];

        if ($jurisdiction === 'US' && !$gdprApplies) {
            $page['content'] = preg_replace('/<!-- eu-start -->.*?<!-- eu-end -->/s', '', $page['content']);
        }

        $page['title'] = str_replace(array_keys($replacements), array_values($replacements), $page['title']);
        $page['content'] = str_replace(array_keys($replacements), array_values($replacements), $page['content']);

        // Segundo correo de contacto, opcional (ajuste legal_email_secondary): solo en la ficha del titular del aviso legal
        $legalEmail2 = trim((string) site_setting('legal_email_secondary', ''));
        if ($slug === 'aviso-legal' && $legalEmail2 !== $legalEmail && filter_var($legalEmail2, FILTER_VALIDATE_EMAIL)) {
            $mainLink = '<a href="mailto:' . $legalEmail . '">' . $legalEmail . '</a></li>';
            $pos = strpos($page['content'], $mainLink);
            if ($pos !== false) {
                $safe2 = htmlspecialchars($legalEmail2, ENT_QUOTES, 'UTF-8');
                $page['content'] = substr_replace($page['content'], substr($mainLink, 0, -5) . ' · <a href="mailto:' . $safe2 . '">' . $safe2 . '</a></li>', $pos, strlen($mainLink));
            }
        }

        // Remove address block if no address
        if (empty($legalAddress)) {
            $page['content'] = preg_replace('/<li><strong>[^<]*direcci[^<]*<\/strong>\s*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li><strong>[^<]*domicilio[^<]*<\/strong>\s*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li><strong>Address[^<]*<\/strong>\s*<\/li>\s*/ui', '', $page['content']);
            // Plantillas en catalán, alemán, francés e italiano (Domicili, Anschrift, Adresse, Indirizzo)
            $page['content'] = preg_replace('/<li><strong>\s*(?:Domicili|Anschrift|Adresse|Indirizzo)[^<]*<\/strong>\s*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/\s*<strong>(?:Domicili|Anschrift|Adresse|Indirizzo)\s*:?<\/strong>:?\s*\.\s*/ui', ' ', $page['content']);
            // Mención en línea («<strong>Address:</strong> .»), p. ej. el resumen del responsable en privacidad
            $page['content'] = preg_replace('/\s*<strong>(?:Address|Direcci[oó]n|Domicilio):?<\/strong>:?\s*\.\s*/ui', ' ', $page['content']);
        }

        // Remove NIF/EIN block if empty or personal type
        if (empty($legalNif) || $entityType === 'personal') {
            $page['content'] = preg_replace('/<li><strong>[^<]*NIF[^<]*<\/strong>[^<]*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li><strong>[^<]*CIF[^<]*<\/strong>[^<]*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li><strong>[^<]*EIN[^<]*<\/strong>[^<]*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li><strong>[^<]*Tax ID[^<]*<\/strong>[^<]*<\/li>\s*/ui', '', $page['content']);
        }

        // Remove registry data block if not empresa type or empty
        if (empty($legalRegistryData) || $entityType !== 'empresa') {
            $page['content'] = preg_replace('/<li><strong>[^<]*registr[^<]*<\/strong>[^<]*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li><strong>[^<]*inscrit[^<]*<\/strong>[^<]*<\/li>\s*/ui', '', $page['content']);
            // Alemán e italiano («Eingetragen in», «Iscritta al»)
            $page['content'] = preg_replace('/<li><strong>[^<]*(?:Eingetragen|Iscritt)[^<]*<\/strong>[^<]*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li><strong>[^<]*State of[^<]*<\/strong>[^<]*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li><strong>[^<]*Filing[^<]*<\/strong>[^<]*<\/li>\s*/ui', '', $page['content']);
        }

        // Remove LSSI-specific content if not Spanish jurisdiction or personal without activity
        if ($jurisdiction !== 'ES' || ($entityType === 'personal' && !$hasEconomicActivity)) {
            $page['content'] = preg_replace('/<p[^>]*>[^<]*LSSI[^<]*<\/p>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<p[^>]*>[^<]*Ley 34\/2002[^<]*<\/p>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<p[^>]*>[^<]*LSSI-CE[^<]*<\/p>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<p[^>]*>[^<]*servicios de la sociedad[^<]*<\/p>\s*/ui', '', $page['content']);
        }

        // Remove supervisory authority reference if empty (no applicable authority)
        if (empty($supervisoryAuthority)) {
            $page['content'] = preg_replace('/<li>[^<]*supervisory_authority[^<]*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li>[^<]*autoridad de control[^<]*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li>[^<]*AEPD[^<]*<\/li>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<li>[^<]*Agencia Española de Protección[^<]*<\/li>\s*/ui', '', $page['content']);
        }

        // Remove RGPD-specific content if neither GDPR nor LGPD applies
        if (!$gdprApplies && !$lgpdApplies) {
            $page['content'] = preg_replace('/<p[^>]*>[^<]*RGPD[^<]*<\/p>\s*/ui', '', $page['content']);
            $page['content'] = preg_replace('/<p[^>]*>[^<]*Reglamento General de Protección[^<]*<\/p>\s*/ui', '', $page['content']);
        }

        // Remove LOPD-GDD references if not Spanish jurisdiction
        if ($jurisdiction !== 'ES') {
            $page['content'] = preg_replace('/<p[^>]*>[^<]*LOPD[^<]*<\/p>\s*/ui', '', $page['content']);
        }

        // Cookie policy: toggle analytics section based on setting
        if (!$usesAnalyticsCookies) {
            // Remove the analytics cookies section, keep the conditional future notice
            $page['content'] = preg_replace('/<!-- analytics-cookies-start -->.*?<!-- analytics-cookies-end -->/s', '', $page['content']);
        } else {
            // Remove the "no analytics" conditional notice
            $page['content'] = preg_replace('/<!-- no-analytics-notice-start -->.*?<!-- no-analytics-notice-end -->/s', '', $page['content']);
        }

        // Remove LSSI cookie references if not Spanish jurisdiction
        if ($jurisdiction !== 'ES') {
            $page['content'] = preg_replace('/art\.\s*22\.2\s*LSSI-CE/ui', 'la normativa aplicable', $page['content']);
        }

        // Advertising: conditional sections (auto-detected from ad_units)
        if (!$hasActiveAds) {
            $page['content'] = preg_replace('/<!-- advertising-cookies-start -->.*?<!-- advertising-cookies-end -->/s', '', $page['content']);
            $page['content'] = preg_replace('/<!-- advertising-privacy-start -->.*?<!-- advertising-privacy-end -->/s', '', $page['content']);
        }

        // Terms & Conditions: conditional sections
        if (!$hasUserRegistration) {
            $page['content'] = preg_replace('/<!-- registration-start -->.*?<!-- registration-end -->/s', '', $page['content']);
        }
        if (!$hasPaidServices) {
            $page['content'] = preg_replace('/<!-- paid-services-start -->.*?<!-- paid-services-end -->/s', '', $page['content']);
        }

        // Cláusula de traspaso de actividad (empresa entera o un solo sitio/medio/festival)
        if (($slug === 'privacy' || $slug === 'terms-and-conditions') && !str_contains($page['content'], 'legal-business-transfer')) {
            $bt = self::businessTransferSection($locale, $slug === 'privacy' ? 'privacy' : 'terms');
            $c = $page['content'];
            $pos = false;
            if ($slug === 'privacy') {
                // Al final del apartado de destinatarios («con quién compartimos»), en cualquier idioma
                if (preg_match('/<h2[^>]*>[^<]*(?:destinat|compart|share|recipient|empfänger|weitergabe)[^<]*<\/h2>/iu', $c, $m, PREG_OFFSET_CAPTURE)) {
                    $next = strpos($c, '<h2', $m[0][1] + strlen($m[0][0]));
                    $pos = $next !== false ? $next : false;
                }
            }
            if ($pos === false) {
                $pos = strrpos($c, '<h2');
            }
            $page['content'] = $pos !== false ? substr_replace($c, $bt, $pos, 0) : $c . $bt;
        }

        // Sitio de una red de newsletter (lista única): explicarlo al final de «finalidades» (antes del punto 4)
        if ($slug === 'privacy') {
            $nl = self::newsletterNetworkSection($locale);
            // La política dice lo mismo que la casilla (helpers.php newsletter_consent_parts): contenido propio del sitio
            // (newsletter_consent_topics_{idioma}) o el común más los otros productos del titular
            $lg = strtolower(substr($locale, 0, 2));
            $common = [
                'es' => 'noticias, convocatorias, ofertas e invitaciones de festivales, eventos, plataformas y servicios colaboradores',
                'en' => 'news, calls for entries, offers and invitations from partner festivals, events, platforms and services',
                'de' => 'Neuigkeiten, Ausschreibungen, Angebote und Einladungen von Partnerfestivals, -veranstaltungen, -plattformen und -diensten',
                'ca' => 'notícies, convocatòries, ofertes i invitacions de festivals, esdeveniments, plataformes i serveis col·laboradors',
                'fr' => 'actualités, appels à candidatures, offres et invitations de festivals, d’événements, de plateformes et de services partenaires',
                'it' => 'notizie, bandi, offerte e inviti di festival, eventi, piattaforme e servizi partner',
                'el' => 'ειδήσεις, προκηρύξεις, προσφορές και προσκλήσεις από συνεργαζόμενα φεστιβάλ, εκδηλώσεις, πλατφόρμες και υπηρεσίες',
            ][$lg] ?? '';
            if ($common !== '' && function_exists('newsletter_consent_own_topics')) {
                $own = htmlspecialchars(newsletter_consent_own_topics($lg), ENT_QUOTES, 'UTF-8');
                $owner = htmlspecialchars(newsletter_consent_owner_topics($lg), ENT_QUOTES, 'UTF-8');
                $others = ['es' => '. Si eliges otros sitios de la red, también sus ', 'en' => '. If you choose other sites of the network, also their '][$lg] ?? '; ';
                $variants = array_unique([$common, str_replace('’', "'", $common)]);
                $page['content'] = str_replace($variants, $own !== '' ? $own : $common . $owner, $page['content']);
                $nl = str_replace($common, $own !== '' ? $own . $others . $common : $common . $owner, $nl);
            }
            if ($nl !== '') {
                $pos = strpos($page['content'], '<h2>4.');
                $page['content'] = $pos !== false ? substr_replace($page['content'], $nl, $pos, 0) : $page['content'] . $nl;
            }
        }

        // Sitio que escribe a artistas o profesionales a partir de datos públicos (casilla en Datos legales)
        if ($slug === 'privacy' && site_setting('site_contacts_public_profiles', '0') === '1') {
            $pc = self::publicContactSection($locale);
            $pos = strpos($page['content'], '<h2>4.');
            $page['content'] = $pos !== false ? substr_replace($page['content'], $pc, $pos, 0) : $page['content'] . $pc;
        }

        return $page;
    }

    /**
     * Primer contacto con artistas y profesionales a partir de datos que ellos publican (art. 14 RGPD). La inserta
     * getDefaultPage() si el sitio tiene activada la casilla «site_contacts_public_profiles».
     */
    public static function publicContactSection(string $locale = 'es'): string
    {
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $site = $e(site_setting('site_name', ''));
        $mail = $e(site_setting('legal_email', '') ?: site_setting('contact_email', ''));
        $m = $mail !== '' ? '<a href="mailto:' . $mail . '">' . $mail . '</a>' : '';
        $T = [
            'es' => ['Si te hemos escrito para proponerte una entrevista', "En {$site} buscamos artistas y profesionales para entrevistarlos. A veces les escribimos por primera vez usando datos que ellos mismos han hecho públicos.", [
                ['Datos y origen', 'nombre, actividad, perfil público y contacto profesional, tomados de tu web, de tus perfiles públicos en redes sociales o de otra página pública. En el correo te decimos de dónde salió tu dirección.'],
                ['Para qué', 'proponerte una entrevista gratuita y, si aceptas, prepararla. No te apuntamos a la newsletter ni te enviamos publicidad por haberte escrito, y no vendemos tus datos.'],
                ['Base legal', 'nuestro interés legítimo en contactar con personas relevantes para nuestros contenidos (art. 6.1.f RGPD).'],
                ['Conservación', 'si no contestas, no insistimos y borramos tu ficha de contacto como máximo 60 días después del mensaje. El mensaje enviado puede quedar en nuestro buzón, y guardamos una huella no legible de tu usuario y tu correo para no volver a escribirte.'],
                ['Tus derechos', 'puedes oponerte, pedir una copia o pedir que borremos tus datos respondiendo al mensaje' . ($m ? " o escribiendo a {$m}" : '') . '.']]],
            'en' => ['If we wrote to you to suggest an interview', "At {$site} we look for artists and professionals to interview. Sometimes we contact them for the first time using details they have made public themselves.", [
                ['Data and source', 'name, activity, public profile and professional contact details, taken from your website, your public social media profiles or another public page. In the email we tell you where we found your address.'],
                ['Purpose', 'to suggest a free interview and, if you accept, to prepare it. We do not add you to the newsletter or send you advertising because we wrote to you, and we do not sell your data.'],
                ['Legal basis', 'our legitimate interest in contacting people who are relevant to our content (art. 6.1.f GDPR).'],
                ['Retention', 'if you do not reply, we do not insist and we delete your contact record no later than 60 days after the message. The message itself may remain in our mailbox, and we keep an unreadable fingerprint of your username and email so that we do not write to you again.'],
                ['Your rights', 'you can object, ask for a copy or ask us to delete your data by replying to the message' . ($m ? " or writing to {$m}" : '') . '.']]],
            'ca' => ['Si t\'hem escrit per proposar-te una entrevista', "A {$site} cercam artistes i professionals per entrevistar-los. De vegades els escrivim per primera vegada amb dades que ells mateixos han fet públiques.", [
                ['Dades i origen', 'nom, activitat, perfil públic i contacte professional, extrets de la teva web, dels teus perfils públics a les xarxes socials o d\'una altra pàgina pública. Al correu et deim d\'on ha sortit la teva adreça.'],
                ['Per a què', 'proposar-te una entrevista gratuïta i, si acceptes, preparar-la. No t\'apuntam a la newsletter ni t\'enviam publicitat pel fet d\'haver-te escrit, i no venem les teves dades.'],
                ['Base legal', 'el nostre interès legítim a contactar amb persones rellevants per als nostres continguts (art. 6.1.f RGPD).'],
                ['Conservació', 'si no contestes, no insistim i esborram la teva fitxa de contacte com a màxim 60 dies després del missatge. El missatge enviat pot quedar a la nostra bústia, i guardam una empremta no llegible del teu usuari i del teu correu per no tornar-te a escriure.'],
                ['Els teus drets', 'pots oposar-t\'hi, demanar-ne una còpia o demanar que esborrem les teves dades responent al missatge' . ($m ? " o escrivint a {$m}" : '') . '.']]],
            'de' => ['Wenn wir dir wegen eines Interviews geschrieben haben', "Bei {$site} suchen wir Künstlerinnen, Künstler und Fachleute für Interviews. Manchmal nehmen wir zum ersten Mal Kontakt mit ihnen auf und verwenden dafür Daten, die sie selbst veröffentlicht haben.", [
                ['Daten und Herkunft', 'Name, Tätigkeit, öffentliches Profil und berufliche Kontaktdaten von deiner Website, deinen öffentlichen Profilen in sozialen Netzwerken oder einer anderen öffentlichen Seite. In der E-Mail sagen wir dir, woher wir deine Adresse haben.'],
                ['Zweck', 'dir ein kostenloses Interview vorzuschlagen und es vorzubereiten, wenn du zusagst. Wir melden dich deshalb nicht zum Newsletter an, senden dir keine Werbung und verkaufen deine Daten nicht.'],
                ['Rechtsgrundlage', 'unser berechtigtes Interesse, Menschen zu kontaktieren, die für unsere Inhalte relevant sind (Art. 6 Abs. 1 lit. f DSGVO).'],
                ['Speicherdauer', 'wenn du nicht antwortest, fragen wir nicht nach und löschen deinen Kontakteintrag spätestens 60 Tage nach der Nachricht. Die Nachricht selbst kann in unserem Postfach verbleiben, und wir speichern einen nicht lesbaren Fingerabdruck deines Benutzernamens und deiner E-Mail-Adresse, um dir nicht erneut zu schreiben.'],
                ['Deine Rechte', 'du kannst widersprechen, eine Kopie oder die Löschung deiner Daten verlangen, indem du auf die Nachricht antwortest' . ($m ? " oder an {$m} schreibst" : '') . '.']]],
            'fr' => ['Si nous vous avons écrit pour vous proposer un entretien', "Chez {$site}, nous recherchons des artistes et des professionnels à interviewer. Nous les contactons parfois pour la première fois à partir de données qu’ils ont eux-mêmes rendues publiques.", [
                ['Données et origine', 'nom, activité, profil public et coordonnées professionnelles, issus de votre site web, de vos profils publics sur les réseaux sociaux ou d’une autre page publique. Dans l’e-mail, nous vous indiquons où nous avons trouvé votre adresse.'],
                ['Finalité', 'vous proposer un entretien gratuit et, si vous acceptez, le préparer. Nous ne vous inscrivons pas à la newsletter, ne vous envoyons pas de publicité de ce fait et ne vendons pas vos données.'],
                ['Base légale', 'notre intérêt légitime à contacter des personnes pertinentes pour nos contenus (art. 6.1.f RGPD).'],
                ['Conservation', 'sans réponse de votre part, nous n’insistons pas et supprimons votre fiche de contact au plus tard 60 jours après le message. Le message envoyé peut rester dans notre messagerie, et nous conservons une empreinte illisible de votre nom d’utilisateur et de votre e-mail afin de ne plus vous écrire.'],
                ['Vos droits', 'vous pouvez vous opposer, demander une copie ou la suppression de vos données en répondant au message' . ($m ? " ou en écrivant à {$m}" : '') . '.']]],
            'it' => ['Se ti abbiamo scritto per proporti un’intervista', "{$site} cerca artisti e professionisti da intervistare. A volte li contattiamo per la prima volta usando dati che loro stessi hanno reso pubblici.", [
                ['Dati e origine', 'nome, attività, profilo pubblico e contatto professionale, presi dal tuo sito, dai tuoi profili pubblici sui social o da un’altra pagina pubblica. Nell’email ti diciamo dove abbiamo trovato il tuo indirizzo.'],
                ['Finalità', 'proporti un’intervista gratuita e, se accetti, prepararla. Non ti iscriviamo alla newsletter né ti inviamo pubblicità per averti scritto, e non vendiamo i tuoi dati.'],
                ['Base giuridica', 'il nostro interesse legittimo a contattare persone rilevanti per i nostri contenuti (art. 6.1.f GDPR).'],
                ['Conservazione', 'se non rispondi, non insistiamo e cancelliamo la tua scheda di contatto entro 60 giorni dal messaggio. Il messaggio inviato può restare nella nostra casella, e conserviamo un’impronta non leggibile del tuo nome utente e della tua email per non scriverti di nuovo.'],
                ['I tuoi diritti', 'puoi opporti, chiedere una copia o la cancellazione dei tuoi dati rispondendo al messaggio' . ($m ? " o scrivendo a {$m}" : '') . '.']]],
            'el' => ['Αν σας γράψαμε για να σας προτείνουμε μια συνέντευξη', "Στο {$site} αναζητούμε καλλιτέχνες και επαγγελματίες για συνεντεύξεις. Μερικές φορές επικοινωνούμε μαζί τους για πρώτη φορά χρησιμοποιώντας στοιχεία που οι ίδιοι έχουν δημοσιοποιήσει.", [
                ['Δεδομένα και προέλευση', 'όνομα, δραστηριότητα, δημόσιο προφίλ και επαγγελματικά στοιχεία επικοινωνίας, από τον ιστότοπό σας, τα δημόσια προφίλ σας στα μέσα κοινωνικής δικτύωσης ή άλλη δημόσια σελίδα. Στο e-mail σας λέμε πού βρήκαμε τη διεύθυνσή σας.'],
                ['Σκοπός', 'να σας προτείνουμε μια δωρεάν συνέντευξη και, αν δεχτείτε, να την προετοιμάσουμε. Δεν σας εγγράφουμε στο newsletter ούτε σας στέλνουμε διαφημίσεις επειδή σας γράψαμε, και δεν πουλάμε τα δεδομένα σας.'],
                ['Νομική βάση', 'το έννομο συμφέρον μας να επικοινωνούμε με πρόσωπα που σχετίζονται με το περιεχόμενό μας (άρθρο 6 παρ. 1 στοιχ. στ ΓΚΠΔ).'],
                ['Διατήρηση', 'αν δεν απαντήσετε, δεν επιμένουμε και διαγράφουμε την καρτέλα επαφής σας το αργότερο 60 ημέρες μετά το μήνυμα. Το μήνυμα που στάλθηκε μπορεί να παραμείνει στο γραμματοκιβώτιό μας, και κρατάμε ένα μη αναγνώσιμο αποτύπωμα του ονόματος χρήστη και του e-mail σας ώστε να μην σας ξαναγράψουμε.'],
                ['Τα δικαιώματά σας', 'μπορείτε να αντιταχθείτε, να ζητήσετε αντίγραφο ή να ζητήσετε τη διαγραφή των δεδομένων σας απαντώντας στο μήνυμα' . ($m ? " ή γράφοντας στο {$m}" : '') . '.']]],
        ];
        [$title, $lead, $items] = $T[strtolower(substr($locale, 0, 2))] ?? $T['en'];
        $li = '';
        foreach ($items as [$k, $v]) {
            $li .= "<li><strong>{$k}:</strong> {$v}</li>\n";
        }
        return "<h3>{$title}</h3>\n<p>{$lead}</p>\n<ul>\n{$li}</ul>\n\n";
    }

    /**
     * Cláusula de traspaso de actividad (2026-12-13, pedida por el usuario): cubre tanto el traspaso de la empresa
     * entera como el de un solo sitio, medio, festival o dominio. $kind: 'privacy' (los datos pasan al nuevo titular
     * para los mismos fines, con aviso y opción de baja/borrado) o 'terms' (cesión de los términos). La inserta
     * getDefaultPage() y el shortcode [business-transfer lang="xx" kind="privacy|terms"] en políticas propias.
     */
    public static function businessTransferSection(string $locale = 'es', string $kind = 'privacy'): string
    {
        $site = htmlspecialchars((string) (function_exists('site_setting') ? site_setting('site_name', '') : ''), ENT_QUOTES, 'UTF-8');
        $l = strtolower(substr($locale, 0, 2));
        $P = [
            'es' => ['Traspaso de actividad.', "Si {$site} —o el medio, festival, evento o web concreto que has utilizado— pasa a otra organización, ya sea por la venta, fusión o reorganización de la empresa titular o por separado (por ejemplo, si solo cambia de manos esta web, este medio o este festival), los datos personales relacionados con él pasarán al nuevo titular, que seguirá usándolos para los mismos fines descritos en esta política. Te avisaremos cuando ocurra y podrás darte de baja o pedir que borremos tus datos."],
            'en' => ['Business transfers.', "If {$site} — or the specific outlet, festival, event or website you used — is transferred to another organization, whether through the sale, merger or reorganization of the company that runs it or on its own (for example, if only this website, outlet or festival changes hands), the personal data related to it will pass to the new owner, who will continue to use them for the same purposes described in this policy. We will let you know when it happens, and you will be able to unsubscribe or ask us to delete your data."],
            'ca' => ['Traspàs d\'activitat.', "Si {$site} —o el mitjà, festival, esdeveniment o web concret que has utilitzat— passa a una altra organització, sigui per la venda, fusió o reorganització de l'empresa titular o per separat (per exemple, si només canvia de mans aquesta web, aquest mitjà o aquest festival), les dades personals relacionades amb ell passaran al nou titular, que les continuarà emprant per a les mateixes finalitats descrites en aquesta política. T'avisarem quan passi i et podràs donar de baixa o demanar que esborrem les teves dades."],
            'de' => ['Übertragung der Tätigkeit.', "Wenn {$site} – oder das konkrete Medium, Festival, Event oder die Website, die du genutzt hast – auf eine andere Organisation übergeht, sei es durch Verkauf, Fusion oder Umstrukturierung des betreibenden Unternehmens oder einzeln (zum Beispiel, wenn nur diese Website, dieses Medium oder dieses Festival den Besitzer wechselt), gehen die damit verbundenen personenbezogenen Daten auf den neuen Inhaber über, der sie weiterhin für dieselben in dieser Erklärung beschriebenen Zwecke verwendet. Wir informieren dich, wenn es so weit ist, und du kannst dich abmelden oder die Löschung deiner Daten verlangen."],
            'fr' => ['Transfert d’activité.', "Si {$site} — ou le média, le festival, l’événement ou le site web précis que vous avez utilisé — est transféré à une autre organisation, que ce soit à la suite de la vente, de la fusion ou de la réorganisation de la société qui l’exploite ou séparément (par exemple, si seul ce site, ce média ou ce festival change de mains), les données personnelles qui s’y rapportent seront transmises au nouveau titulaire, qui continuera à les utiliser pour les mêmes finalités que celles décrites dans la présente politique. Nous vous en informerons le moment venu et vous pourrez vous désabonner ou demander la suppression de vos données."],
            'it' => ['Trasferimento dell’attività.', "Se {$site} — o il media, il festival, l’evento o il sito specifico che hai utilizzato — passa a un’altra organizzazione, per vendita, fusione o riorganizzazione della società titolare oppure separatamente (ad esempio, se cambia proprietario solo questo sito, questo media o questo festival), i dati personali collegati passeranno al nuovo titolare, che continuerà a usarli per le stesse finalità descritte in questa informativa. Ti avviseremo quando accadrà e potrai cancellare l’iscrizione o chiedere la cancellazione dei tuoi dati."],
            'el' => ['Μεταβίβαση της δραστηριότητας.', "Αν το {$site} —ή το συγκεκριμένο μέσο, φεστιβάλ, εκδήλωση ή ιστότοπος που χρησιμοποιήσατε— περάσει σε άλλον οργανισμό, είτε μέσω πώλησης, συγχώνευσης ή αναδιοργάνωσης της εταιρείας που το διαχειρίζεται είτε αυτοτελώς (για παράδειγμα, αν αλλάξει χέρια μόνο αυτός ο ιστότοπος, αυτό το μέσο ή αυτό το φεστιβάλ), τα σχετικά προσωπικά δεδομένα θα περάσουν στον νέο κάτοχο, ο οποίος θα συνεχίσει να τα χρησιμοποιεί για τους ίδιους σκοπούς που περιγράφονται στην παρούσα πολιτική. Θα σας ενημερώσουμε όταν συμβεί και θα μπορείτε να διαγραφείτε ή να ζητήσετε τη διαγραφή των δεδομένων σας."],
        ];
        $T = [
            'es' => ['Cesión.', "Podemos ceder estos términos, y los derechos y obligaciones que se derivan de ellos, a la organización que se haga cargo de {$site} o de la actividad a la que pertenece, en todo o en parte (también si solo se traspasa esta web, este medio o este festival). Te avisaremos cuando ocurra."],
            'en' => ['Assignment.', "We may assign these terms, and the rights and obligations arising from them, to any organization that takes over {$site} or the activity it belongs to, in whole or in part (including if only this website, outlet or festival is transferred). We will let you know when it happens."],
            'ca' => ['Cessió.', "Podem cedir aquests termes, i els drets i les obligacions que se'n deriven, a l'organització que es faci càrrec de {$site} o de l'activitat a què pertany, totalment o parcialment (també si només es traspassa aquesta web, aquest mitjà o aquest festival). T'avisarem quan passi."],
            'de' => ['Übertragung.', "Wir können diese Bedingungen sowie die daraus folgenden Rechte und Pflichten ganz oder teilweise auf jede Organisation übertragen, die {$site} oder die zugehörige Tätigkeit übernimmt (auch wenn nur diese Website, dieses Medium oder dieses Festival übertragen wird). Wir informieren dich, wenn es so weit ist."],
            'fr' => ['Cession.', "Nous pouvons céder les présentes conditions, ainsi que les droits et obligations qui en découlent, à toute organisation qui reprend {$site} ou l’activité à laquelle il appartient, en tout ou en partie (y compris si seul ce site, ce média ou ce festival est transféré). Nous vous en informerons le moment venu."],
            'it' => ['Cessione.', "Possiamo cedere questi termini, e i diritti e gli obblighi che ne derivano, all’organizzazione che subentra in {$site} o nell’attività a cui appartiene, in tutto o in parte (anche se viene trasferito solo questo sito, questo media o questo festival). Ti avviseremo quando accadrà."],
            'el' => ['Εκχώρηση.', "Μπορούμε να εκχωρήσουμε τους παρόντες όρους, καθώς και τα δικαιώματα και τις υποχρεώσεις που απορρέουν από αυτούς, σε οποιονδήποτε οργανισμό αναλάβει το {$site} ή τη δραστηριότητα στην οποία ανήκει, εν όλω ή εν μέρει (και στην περίπτωση που μεταβιβάζεται μόνο αυτός ο ιστότοπος, αυτό το μέσο ή αυτό το φεστιβάλ). Θα σας ενημερώσουμε όταν συμβεί."],
        ];
        $set = $kind === 'terms' ? $T : $P;
        [$lead, $text] = $set[$l] ?? $set['en'];

        return '<p class="legal-business-transfer"><strong>' . $lead . '</strong> ' . $text . '</p>' . "\n";
    }

    /**
     * Apartado de privacidad de la newsletter compartida (NewsletterNetwork) para el sitio actual, o '' si
     * no pertenece a ninguna red. También lo usa el shortcode [newsletter-privacy] en políticas propias.
     */
    public static function newsletterNetworkSection(string $locale = 'es'): string
    {
        $tenantId = function_exists('tenant_id') ? tenant_id() : null;
        $owner = $tenantId ? \Screenart\Musedock\Services\NewsletterNetwork::ownerFor((int) $tenantId) : null;
        if ($owner === null) {
            return '';
        }
        $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $sites = \Screenart\Musedock\Services\NewsletterNetwork::sites($owner);
        $network = '';
        $list = [];
        foreach ($sites as $s) {
            if ($s['owner']) {
                $network = $s['name'];
            }
            $list[] = $e($s['name']) . ' (' . $e($s['domain']) . ')';
        }
        $site = $e(site_setting('site_name', ''));
        $legal = $e(site_setting('legal_name', '') ?: site_setting('site_name', ''));
        $mail = $e(site_setting('legal_email', '') ?: site_setting('contact_email', ''));
        $network = $e($network);
        $list = implode(', ', $list);
        $mailLink = '<a href="mailto:' . $mail . '">' . $mail . '</a>';

        if (str_starts_with($locale, 'en')) {
            return <<<HTML
<h3>{$network} newsletter</h3>
<p>{$site} shares its newsletter with the sites of {$network} (all run by {$legal}). It is a single list: if you subscribe, your email is stored once and you only receive the outlets you choose. You can change them at any time from the “my outlets” link in every email. We never add you to an outlet you have not chosen.</p>
<ul>
<li><strong>Content:</strong> news, calls for entries, offers and invitations from partner festivals, events, platforms and services. Partner invitations are always sent by us: we never share your email with partners.</li>
<li><strong>Data:</strong> your email, the outlets you choose and, as proof of your consent, the date, page, IP address and browser from which you subscribed and confirmed.</li>
<li><strong>Legal basis:</strong> your consent (art. 6.1.a GDPR), confirmed by email (double opt-in).</li>
<li><strong>Retention:</strong> until you unsubscribe. Afterwards we only keep the record of your consent and unsubscription for as long as it may be needed to prove it.</li>
<li><strong>Sending:</strong> through an email delivery provider acting as data processor, with servers in the European Union.</li>
<li><strong>Unsubscribe:</strong> with the link at the end of every email, or by writing to {$mailLink}.</li>
<li><strong>Sites sharing the list:</strong> {$list}.</li>
</ul>

HTML;
        }
        $lang2 = strtolower(substr($locale, 0, 2));
        if ($lang2 === 'ca') {
            return <<<HTML
<h3>Newsletter de {$network}</h3>
<p>{$site} comparteix la seva newsletter amb els llocs de {$network} (tots de {$legal}). És una llista única: si et subscrius, el teu email es guarda una sola vegada i només reps els mitjans que tries. Els pots canviar quan vulguis des de l'enllaç «els meus mitjans» de cada correu. Mai no t'apuntam a un mitjà que no hagis triat.</p>
<ul>
<li><strong>Contingut:</strong> notícies, convocatòries, ofertes i invitacions de festivals, esdeveniments, plataformes i serveis col·laboradors. Les invitacions de col·laboradors les enviam sempre nosaltres: mai no cedim el teu email als col·laboradors.</li>
<li><strong>Dades:</strong> el teu email, els mitjans que tries i, com a prova del teu consentiment, la data, la pàgina, l'adreça IP i el navegador des dels quals et vas subscriure i ho vas confirmar.</li>
<li><strong>Base legal:</strong> el teu consentiment (art. 6.1.a RGPD), confirmat per correu (doble opt-in).</li>
<li><strong>Conservació:</strong> fins que et donis de baixa. Després només guardam la constància del teu consentiment i de la baixa mentre pugui ser necessari acreditar-los.</li>
<li><strong>Enviament:</strong> mitjançant un proveïdor d'enviament de correu que actua com a encarregat del tractament, amb servidors a la Unió Europea.</li>
<li><strong>Baixa:</strong> amb l'enllaç que hi ha al final de cada correu o escrivint a {$mailLink}.</li>
<li><strong>Llocs que comparteixen la llista:</strong> {$list}.</li>
</ul>

HTML;
        }
        if ($lang2 === 'de') {
            return <<<HTML
<h3>Newsletter von {$network}</h3>
<p>{$site} teilt seinen Newsletter mit den Websites von {$network} (alle betrieben von {$legal}). Es ist eine einzige Liste: Wenn du dich anmeldest, wird deine E-Mail-Adresse nur einmal gespeichert und du erhältst nur die Medien, die du auswählst. Du kannst sie jederzeit über den Link „meine Medien“ in jeder E-Mail ändern. Wir melden dich nie für ein Medium an, das du nicht ausgewählt hast.</p>
<ul>
<li><strong>Inhalt:</strong> Neuigkeiten, Ausschreibungen, Angebote und Einladungen von Partnerfestivals, -veranstaltungen, -plattformen und -diensten. Einladungen von Partnern versenden immer wir selbst: Wir geben deine E-Mail-Adresse niemals an Partner weiter.</li>
<li><strong>Daten:</strong> deine E-Mail-Adresse, die von dir gewählten Medien und, als Nachweis deiner Einwilligung, Datum, Seite, IP-Adresse und Browser, mit denen du dich angemeldet und die Anmeldung bestätigt hast.</li>
<li><strong>Rechtsgrundlage:</strong> deine Einwilligung (Art. 6 Abs. 1 lit. a DSGVO), per E-Mail bestätigt (Double-Opt-in).</li>
<li><strong>Speicherdauer:</strong> bis zu deiner Abmeldung. Danach bewahren wir nur den Nachweis deiner Einwilligung und Abmeldung auf, solange er erforderlich sein kann.</li>
<li><strong>Versand:</strong> über einen E-Mail-Dienstleister, der als Auftragsverarbeiter tätig ist, mit Servern in der Europäischen Union.</li>
<li><strong>Abmeldung:</strong> über den Link am Ende jeder E-Mail oder per E-Mail an {$mailLink}.</li>
<li><strong>Websites, die die Liste teilen:</strong> {$list}.</li>
</ul>

HTML;
        }
        if ($lang2 === 'fr') {
            return <<<HTML
<h3>Newsletter de {$network}</h3>
<p>{$site} partage sa newsletter avec les sites de {$network} (tous gérés par {$legal}). Il s’agit d’une liste unique : si vous vous abonnez, votre adresse e-mail n’est enregistrée qu’une seule fois et vous ne recevez que les médias que vous choisissez. Vous pouvez les modifier à tout moment grâce au lien « mes médias » présent dans chaque e-mail. Nous ne vous inscrivons jamais à un média que vous n’avez pas choisi.</p>
<ul>
<li><strong>Contenu :</strong> actualités, appels à candidatures, offres et invitations de festivals, d’événements, de plateformes et de services partenaires. Les invitations des partenaires sont toujours envoyées par nous : nous ne communiquons jamais votre adresse e-mail aux partenaires.</li>
<li><strong>Données :</strong> votre adresse e-mail, les médias que vous choisissez et, comme preuve de votre consentement, la date, la page, l’adresse IP et le navigateur depuis lesquels vous vous êtes abonné et avez confirmé.</li>
<li><strong>Base légale :</strong> votre consentement (art. 6.1.a RGPD), confirmé par e-mail (double opt-in).</li>
<li><strong>Conservation :</strong> jusqu’à votre désinscription. Ensuite, nous ne conservons la preuve de votre consentement et de votre désinscription que le temps nécessaire pour pouvoir les justifier.</li>
<li><strong>Envoi :</strong> par l’intermédiaire d’un prestataire d’envoi d’e-mails agissant en tant que sous-traitant, avec des serveurs dans l’Union européenne.</li>
<li><strong>Désinscription :</strong> grâce au lien figurant à la fin de chaque e-mail ou en écrivant à {$mailLink}.</li>
<li><strong>Sites qui partagent la liste :</strong> {$list}.</li>
</ul>

HTML;
        }
        if ($lang2 === 'it') {
            return <<<HTML
<h3>Newsletter di {$network}</h3>
<p>{$site} condivide la sua newsletter con i siti di {$network} (tutti gestiti da {$legal}). È un’unica lista: se ti iscrivi, la tua email viene salvata una sola volta e ricevi solo i media che scegli. Puoi cambiarli quando vuoi dal link «i miei media» presente in ogni email. Non ti iscriviamo mai a un media che non hai scelto.</p>
<ul>
<li><strong>Contenuti:</strong> notizie, bandi, offerte e inviti di festival, eventi, piattaforme e servizi partner. Gli inviti dei partner li inviamo sempre noi: non cediamo mai la tua email ai partner.</li>
<li><strong>Dati:</strong> la tua email, i media che scegli e, come prova del tuo consenso, la data, la pagina, l’indirizzo IP e il browser da cui ti sei iscritto e hai confermato.</li>
<li><strong>Base giuridica:</strong> il tuo consenso (art. 6.1.a GDPR), confermato via email (doppio opt-in).</li>
<li><strong>Conservazione:</strong> fino alla cancellazione dell’iscrizione. Dopo conserviamo solo la prova del tuo consenso e della cancellazione per il tempo necessario a dimostrarli.</li>
<li><strong>Invio:</strong> tramite un fornitore di servizi di invio email che agisce come responsabile del trattamento, con server nell’Unione europea.</li>
<li><strong>Cancellazione:</strong> con il link alla fine di ogni email o scrivendo a {$mailLink}.</li>
<li><strong>Siti che condividono la lista:</strong> {$list}.</li>
</ul>

HTML;
        }
        if ($lang2 === 'el') {
            return <<<HTML
<h3>Newsletter του {$network}</h3>
<p>Το {$site} μοιράζεται το newsletter του με τους ιστοτόπους του {$network} (όλους υπό τη διαχείριση της {$legal}). Πρόκειται για μία ενιαία λίστα: αν εγγραφείτε, το e-mail σας αποθηκεύεται μία μόνο φορά και λαμβάνετε μόνο τα μέσα που επιλέγετε. Μπορείτε να τα αλλάξετε όποτε θέλετε από τον σύνδεσμο «τα μέσα μου» που υπάρχει σε κάθε e-mail. Ποτέ δεν σας εγγράφουμε σε μέσο που δεν έχετε επιλέξει.</p>
<ul>
<li><strong>Περιεχόμενο:</strong> ειδήσεις, προκηρύξεις, προσφορές και προσκλήσεις από συνεργαζόμενα φεστιβάλ, εκδηλώσεις, πλατφόρμες και υπηρεσίες. Τις προσκλήσεις των συνεργατών τις στέλνουμε πάντα εμείς: ποτέ δεν παραχωρούμε το e-mail σας στους συνεργάτες.</li>
<li><strong>Δεδομένα:</strong> το e-mail σας, τα μέσα που επιλέγετε και, ως απόδειξη της συγκατάθεσής σας, η ημερομηνία, η σελίδα, η διεύθυνση IP και το πρόγραμμα περιήγησης από τα οποία εγγραφήκατε και επιβεβαιώσατε.</li>
<li><strong>Νομική βάση:</strong> η συγκατάθεσή σας (άρθρο 6 παρ. 1 στοιχ. α ΓΚΠΔ), επιβεβαιωμένη μέσω e-mail (διπλή επιβεβαίωση, double opt-in).</li>
<li><strong>Διατήρηση:</strong> μέχρι να διαγραφείτε. Στη συνέχεια διατηρούμε μόνο την απόδειξη της συγκατάθεσής σας και της διαγραφής για όσο χρόνο μπορεί να χρειαστεί να τις αποδείξουμε.</li>
<li><strong>Αποστολή:</strong> μέσω παρόχου υπηρεσιών αποστολής e-mail που ενεργεί ως εκτελών την επεξεργασία, με διακομιστές στην Ευρωπαϊκή Ένωση.</li>
<li><strong>Διαγραφή:</strong> με τον σύνδεσμο στο τέλος κάθε e-mail ή γράφοντας στο {$mailLink}.</li>
<li><strong>Ιστότοποι που μοιράζονται τη λίστα:</strong> {$list}.</li>
</ul>

HTML;
        }
        return <<<HTML
<h3>Newsletter de {$network}</h3>
<p>{$site} comparte su newsletter con los sitios de {$network} (todos de {$legal}). Es una lista única: si te suscribes, tu email se guarda una sola vez y solo recibes los medios que tú eliges. Puedes cambiarlos cuando quieras desde el enlace «mis medios» de cada correo. Nunca te apuntamos a un medio que no hayas elegido.</p>
<ul>
<li><strong>Contenido:</strong> noticias, convocatorias, ofertas e invitaciones de festivales, eventos, plataformas y servicios colaboradores. Las invitaciones de colaboradores las enviamos siempre nosotros: nunca cedemos tu email a los colaboradores.</li>
<li><strong>Datos:</strong> tu email, los medios que eliges y, como prueba de tu consentimiento, la fecha, la página, la dirección IP y el navegador desde los que te suscribiste y confirmaste.</li>
<li><strong>Base legal:</strong> tu consentimiento (art. 6.1.a RGPD), confirmado por correo (doble opt-in).</li>
<li><strong>Conservación:</strong> hasta que te des de baja. Después solo guardamos la constancia de tu consentimiento y de la baja mientras pueda ser necesario acreditarlos.</li>
<li><strong>Envío:</strong> mediante un proveedor de envío de correo que actúa como encargado del tratamiento, con servidores en la Unión Europea.</li>
<li><strong>Baja:</strong> con el enlace que hay al final de cada correo o escribiendo a {$mailLink}.</li>
<li><strong>Sitios que comparten la lista:</strong> {$list}.</li>
</ul>

HTML;
    }

    /**
     * Get all page templates for a given locale
     */
    private static function getPageTemplates(string $locale): array
    {
        if ($locale === 'en') {
            return self::getEnglishTemplates();
        }

        // Otros idiomas (catalán, alemán, francés, italiano; 2026-12-13): traducciones de la plantilla española en
        // core/Services/LegalTemplates/<idioma>.php, con la misma estructura, marcas y {{placeholders}}.
        $lang2 = strtolower(substr($locale, 0, 2));
        if (in_array($lang2, ['ca', 'de', 'fr', 'it'], true)) {
            $file = __DIR__ . '/LegalTemplates/' . $lang2 . '.php';
            if (is_file($file)) {
                $t = require $file;
                if (is_array($t) && isset($t['privacy'], $t['cookie-policy'])) {
                    return $t;
                }
            }
        }

        // Default to Spanish
        return self::getSpanishTemplates();
    }

    /**
     * Spanish legal page templates
     */
    private static function getSpanishTemplates(): array
    {
        return [
            'cookie-policy' => [
                'title' => 'Política de Cookies',
                'content' => <<<HTML
<h2>1. Responsable del uso de cookies</h2>
<p>El responsable del uso de cookies en este sitio web es <strong>{{legal_name}}</strong>, titular de <strong>{{site_name}}</strong>. Para más información, consulta nuestro <a href="/aviso-legal">Aviso Legal</a> y nuestra <a href="/privacy">Política de Privacidad</a>.</p>

<h2>2. ¿Qué son las cookies?</h2>
<p>Las cookies son pequeños archivos de texto que los sitios web almacenan en tu dispositivo (ordenador, tablet o móvil) cuando los visitas. Permiten que el sitio web recuerde tus acciones y preferencias durante un período de tiempo.</p>

<h2>3. Base legal para el uso de cookies</h2>
<p>Las cookies técnicamente necesarias se instalan en base al interés legítimo del responsable o la necesidad de prestar el servicio solicitado por el usuario (art. 6.1.f RGPD). No requieren consentimiento previo.</p>
<!-- analytics-cookies-start -->
<p>Las cookies de análisis y de terceros requieren el consentimiento previo e informado del usuario (art. 6.1.a RGPD, art. 22.2 LSSI-CE). Este consentimiento se recaba a través del banner de cookies que se muestra en la primera visita al sitio web.</p>
<!-- analytics-cookies-end -->

<h2>4. Cookies que utilizamos</h2>

<h3>Cookies técnicas (estrictamente necesarias)</h3>
<p>Estas cookies son esenciales para el funcionamiento del sitio web. No requieren consentimiento y no pueden desactivarse.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Titular</th><th>Finalidad</th><th>Duración</th></tr>
</thead>
<tbody>
<tr><td><code>PHPSESSID</code></td><td>Propia</td><td>Identificador de sesión del servidor. Necesaria para mantener la sesión del usuario.</td><td>Sesión</td></tr>
<tr><td><code>musedock_lang</code></td><td>Propia</td><td>Almacena la preferencia de idioma seleccionada por el usuario.</td><td>1 año</td></tr>
<tr><td><code>musedock_cookies_accepted</code></td><td>Propia</td><td>Registra si el usuario ha interactuado con el aviso de cookies.</td><td>1 año</td></tr>
<tr><td><code>musedock_cookie_analytics</code></td><td>Propia</td><td>Almacena la preferencia del usuario sobre cookies de analítica.</td><td>1 año</td></tr>
</tbody>
</table>

<!-- analytics-cookies-start -->
<h3>Cookies de análisis (requieren consentimiento)</h3>
<p>Estas cookies permiten reconocer y contar el número de visitantes y analizar cómo navegan por el sitio web. Solo se instalan si el usuario las acepta expresamente a través del banner de consentimiento.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Titular</th><th>Finalidad</th><th>Duración</th></tr>
</thead>
<tbody>
<tr><td><code>_ga</code></td><td>Google (tercero)</td><td>Distingue usuarios únicos mediante un identificador aleatorio.</td><td>2 años</td></tr>
<tr><td><code>_ga_*</code></td><td>Google (tercero)</td><td>Almacena el estado de la sesión en Google Analytics.</td><td>2 años</td></tr>
<tr><td><code>_gid</code></td><td>Google (tercero)</td><td>Distingue usuarios y limita el porcentaje de solicitudes.</td><td>24 horas</td></tr>
</tbody>
</table>
<p>Las cookies de Google Analytics pueden implicar transferencias internacionales de datos a servidores de Google LLC (EE.UU.), amparadas en las cláusulas contractuales tipo de la Comisión Europea. Para más información: <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Política de Privacidad de Google</a>.</p>
<!-- analytics-cookies-end -->

<!-- no-analytics-notice-start -->
<h3>Cookies de análisis</h3>
<p>Actualmente este sitio web <strong>no utiliza cookies de análisis ni de terceros</strong>. Las estadísticas de uso se obtienen mediante análisis de los registros del servidor, sin instalar cookies adicionales en el navegador del usuario.</p>
<p>En caso de que se activen cookies de análisis o rendimiento en el futuro, se informará al usuario y se solicitará su consentimiento previo antes de su instalación. La presente política será actualizada en consecuencia.</p>
<!-- no-analytics-notice-end -->

<!-- advertising-cookies-start -->
<h3>Cookies publicitarias (requieren consentimiento)</h3>
<p>Este sitio web utiliza servicios publicitarios de terceros que pueden instalar cookies en tu dispositivo para mostrar anuncios relevantes basados en tus intereses y visitas anteriores a este y otros sitios web. Solo se instalan si aceptas las cookies no esenciales a través del banner de consentimiento.</p>
<p>Si no las aceptas, no se instala ni se lee ninguna cookie publicitaria. Aun así, la etiqueta de Google puede enviar avisos anónimos, sin cookies ni identificadores personales, para medir de forma agregada si los anuncios funcionan (modo de consentimiento de Google). Si aceptas la casilla «Publicidad», la medición se hace con cookies; puedes retirar el permiso cuando quieras desde la configuración de cookies.</p>
<table>
<thead>
<tr><th>Cookie</th><th>Titular</th><th>Finalidad</th><th>Duración</th></tr>
</thead>
<tbody>
<tr><td><code>__gads</code></td><td>Google (tercero)</td><td>Mide las interacciones con los anuncios del sitio web y evita que se muestren los mismos anuncios repetidamente.</td><td>13 meses</td></tr>
<tr><td><code>__gpi</code></td><td>Google (tercero)</td><td>Almacena información para mostrar anuncios personalizados.</td><td>13 meses</td></tr>
<tr><td><code>IDE</code></td><td>Google DoubleClick (tercero)</td><td>Utilizada para mostrar anuncios personalizados y medir la eficacia de las campañas publicitarias.</td><td>13 meses</td></tr>
<tr><td><code>test_cookie</code></td><td>Google DoubleClick (tercero)</td><td>Verifica si el navegador del usuario soporta cookies.</td><td>15 minutos</td></tr>
</tbody>
</table>
<p>Las cookies publicitarias de Google pueden implicar transferencias internacionales de datos a servidores de Google LLC (EE.UU.), amparadas en las cláusulas contractuales tipo de la Comisión Europea. Para más información: <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener">Cómo usa Google las cookies en publicidad</a>.</p>
<p>Puedes optar por no recibir publicidad personalizada visitando la <a href="https://adssettings.google.com/" target="_blank" rel="noopener">Configuración de anuncios de Google</a> o el sitio <a href="https://optout.aboutads.info/" target="_blank" rel="noopener">Your Online Choices</a>.</p>
<!-- advertising-cookies-end -->

<h2>5. ¿Cómo gestionar las cookies?</h2>
<p>Puedes gestionar tus preferencias de cookies en cualquier momento:</p>
<ul>
<li><strong>Desde este sitio web:</strong> haz clic en "Configuración de Cookies" en el pie de página para revisar y modificar tus preferencias.</li>
<li><strong>Desde tu navegador:</strong> puedes configurarlo para rechazar cookies, eliminar las existentes o recibir un aviso antes de que se instalen.</li>
</ul>
<!-- analytics-cookies-start -->
<p>Puedes revocar tu consentimiento sobre cookies no esenciales en cualquier momento con el mismo nivel de facilidad con que lo otorgaste. La retirada del consentimiento no afecta a la licitud del tratamiento previo a dicha retirada.</p>
<!-- analytics-cookies-end -->
<p>Ten en cuenta que la eliminación de cookies técnicas puede afectar al correcto funcionamiento del sitio web.</p>

<h2>6. Contacto</h2>
<p>Para cualquier consulta sobre esta política de cookies:</p>
<ul>
<li>Email: <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<p><em>Última actualización: {{last_updated}}</em></p>
HTML
            ],

            'terms-and-conditions' => [
                'title' => 'Términos y Condiciones de Uso',
                'content' => <<<HTML
<style>.legal-autonumber{counter-reset:legal-section}.legal-autonumber>h2::before{counter-increment:legal-section;content:counter(legal-section) ". "}</style>
<div class="legal-autonumber">
<p>Los presentes Términos y Condiciones regulan el acceso y uso del sitio web <strong>{{site_name}}</strong>, titularidad de <strong>{{legal_name}}</strong>. Al acceder y utilizar este sitio web, el usuario acepta quedar vinculado por estos términos. Si no estás de acuerdo, te rogamos que no utilices el sitio.</p>
<p>Para información sobre el tratamiento de datos personales, consulta nuestra <a href="/privacy">Política de Privacidad</a>. Para datos identificativos del titular, consulta el <a href="/aviso-legal">Aviso Legal</a>.</p>

<h2>Uso del sitio web</h2>
<p>El usuario se compromete a utilizar el sitio web de conformidad con la ley, estos Términos y Condiciones, y las buenas prácticas generalmente aceptadas en Internet. Queda prohibido:</p>
<ul>
<li>Utilizar el sitio web con fines ilícitos o contrarios al orden público.</li>
<li>Intentar acceder a áreas restringidas del sitio web sin autorización.</li>
<li>Introducir virus, malware o cualquier código malicioso.</li>
<li>Realizar actividades que puedan dañar, sobrecargar o impedir el funcionamiento normal del sitio web.</li>
<li>Publicar comentarios con contenido ilícito, difamatorio, ofensivo, spam o que vulnere derechos de terceros.</li>
</ul>

<h2>Propiedad intelectual e industrial</h2>
<p>Los derechos de propiedad intelectual e industrial sobre los contenidos de este sitio web corresponden a <strong>{{legal_name}}</strong> o a sus legítimos titulares, conforme a lo detallado en el <a href="/aviso-legal">Aviso Legal</a>. Queda prohibida su reproducción, distribución o transformación sin autorización expresa.</p>

<!-- registration-start -->
<h2>Registro de usuarios y cuentas</h2>

<h3>Creación de cuenta</h3>
<p>Para acceder a determinadas funcionalidades del sitio web, puede ser necesario crear una cuenta de usuario. El usuario se compromete a:</p>
<ul>
<li>Proporcionar información veraz, actualizada y completa durante el registro.</li>
<li>Mantener la confidencialidad de sus credenciales de acceso.</li>
<li>Notificar de inmediato cualquier uso no autorizado de su cuenta.</li>
</ul>

<h3>Uso aceptable</h3>
<p>El usuario es responsable de toda la actividad realizada desde su cuenta. Queda prohibido:</p>
<ul>
<li>Crear cuentas con datos falsos o suplantando la identidad de terceros.</li>
<li>Compartir credenciales de acceso con terceros.</li>
<li>Utilizar la cuenta para enviar contenido ilegal, ofensivo o que vulnere derechos de terceros.</li>
</ul>

<h3>Suspensión y cancelación</h3>
<p><strong>{{legal_name}}</strong> se reserva el derecho de suspender o cancelar cuentas de usuario que incumplan estos términos, previa notificación salvo en casos de urgencia o incumplimiento grave. El usuario puede solicitar la cancelación de su cuenta en cualquier momento contactando con nosotros.</p>
<!-- registration-end -->

<!-- paid-services-start -->
<h2>Condiciones de contratación</h2>

<h3>Precios y facturación</h3>
<p>Los precios de los servicios o productos ofrecidos se indican en el sitio web e incluyen los impuestos aplicables, salvo que se indique lo contrario. <strong>{{legal_name}}</strong> se reserva el derecho de modificar los precios en cualquier momento, sin que ello afecte a los pedidos ya confirmados.</p>

<h3>Proceso de compra</h3>
<p>La contratación de servicios se formaliza mediante la aceptación del pedido por parte del usuario y la confirmación de pago. Se enviará un justificante de compra al correo electrónico proporcionado.</p>

<h3>Política de reembolso</h3>
<p>Los reembolsos se gestionarán conforme a la normativa aplicable. En caso de servicios digitales, el usuario acepta que, una vez iniciada la prestación del servicio con su consentimiento expreso, puede perder el derecho de desistimiento.</p>

<h3>Derecho de desistimiento</h3>
<p>De conformidad con la normativa europea de protección de consumidores, el usuario que tenga la condición de consumidor dispone de un plazo de 14 días naturales desde la contratación para ejercer su derecho de desistimiento, sin necesidad de justificación. En particular, conforme al artículo 103.m) del Real Decreto Legislativo 1/2007, el derecho de desistimiento no será aplicable al suministro de contenido digital que no se preste en un soporte material cuando la ejecución haya comenzado con el consentimiento previo y expreso del consumidor, con el conocimiento de que al hacerlo pierde su derecho de desistimiento. Para ejercer este derecho en los casos en que proceda, contacta con nosotros en <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<!-- paid-services-end -->

<h2>Enlaces a terceros</h2>
<p>Este sitio web puede contener enlaces a sitios de terceros. <strong>{{legal_name}}</strong> no controla dichos sitios ni se hace responsable de sus contenidos o políticas de privacidad. Para más detalle, consulta el <a href="/aviso-legal">Aviso Legal</a>.</p>

<h2>Limitación de responsabilidad</h2>
<p><strong>{{legal_name}}</strong> no garantiza la disponibilidad ininterrumpida del sitio web ni la ausencia de errores en sus contenidos. El uso de la información y materiales publicados es responsabilidad exclusiva del usuario. En ningún caso <strong>{{legal_name}}</strong> será responsable de daños indirectos, incidentales o consecuentes derivados del uso del sitio web.</p>

<h2>Modificaciones</h2>
<p>Nos reservamos el derecho a modificar estos Términos y Condiciones en cualquier momento. Las modificaciones entrarán en vigor desde su publicación en el sitio web. El uso continuado del sitio tras la publicación de cambios implica la aceptación de los nuevos términos.</p>

<h2>Legislación aplicable y jurisdicción</h2>
<p>Los presentes Términos y Condiciones se rigen por la legislación española. Para la resolución de cualquier controversia, las partes se someten a los Juzgados y Tribunales competentes conforme a derecho, sin perjuicio de lo dispuesto en la normativa aplicable en materia de consumidores y usuarios.</p>

<h2>Contacto</h2>
<p>Para cualquier consulta relacionada con estos términos:</p>
<ul>
<li>Email: <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>
</div>

<p><em>Última actualización: {{last_updated}}</em></p>
HTML
            ],

            'aviso-legal' => [
                'title' => 'Aviso Legal',
                'content' => <<<HTML
<h2>1. Datos identificativos</h2>
<p>En cumplimiento del artículo 10 de la Ley 34/2002, de 11 de julio, de Servicios de la Sociedad de la Información y de Comercio Electrónico (LSSI-CE), se informa a los usuarios de los datos del titular de este sitio web:</p>
<ul>
<li><strong>Denominación:</strong> {{legal_name}}</li>
<li><strong>NIF/CIF:</strong> {{legal_nif}}</li>
<li><strong>Domicilio:</strong> {{legal_address}}</li>
<li><strong>Correo electrónico:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
<li><strong>Inscrita en:</strong> {{legal_registry_data}}</li>
</ul>

<h2>2. Objeto y ámbito de aplicación</h2>
<p>El presente Aviso Legal regula el acceso y uso del sitio web <strong>{{site_name}}</strong>. El acceso al sitio web implica la aceptación plena y sin reservas de las presentes condiciones.</p>

<h2>3. Propiedad intelectual e industrial</h2>
<p>Todos los contenidos del sitio web (textos, imágenes, diseño, código fuente, logotipos, marcas, etc.) son propiedad de <strong>{{legal_name}}</strong> o de sus legítimos titulares, y están protegidos por la legislación vigente en materia de propiedad intelectual e industrial.</p>
<p>Queda prohibida la reproducción, distribución, comunicación pública o transformación de dichos contenidos sin la autorización expresa del titular.</p>

<h2>4. Responsabilidad</h2>
<p><strong>{{legal_name}}</strong>, titular de <strong>{{site_name}}</strong>, no se hace responsable de los daños y perjuicios que pudieran derivarse del uso de los contenidos del sitio web, ni de la falta de disponibilidad o continuidad del servicio. El usuario es el único responsable del uso que haga del sitio web.</p>

<h2>5. Política de enlaces</h2>
<p>El sitio web puede contener enlaces a sitios web de terceros. <strong>{{legal_name}}</strong> no controla dichos sitios y no se hace responsable de sus contenidos. La inclusión de un enlace no implica aprobación ni recomendación del sitio enlazado.</p>

<h2>6. Legislación aplicable y jurisdicción</h2>
<p>Las presentes condiciones se rigen por la legislación española vigente. Para la resolución de cualquier controversia derivada del acceso o uso de este sitio web, las partes se someten a los Juzgados y Tribunales competentes conforme a derecho, sin perjuicio de lo dispuesto en la normativa aplicable en materia de consumidores y usuarios.</p>

<h2>7. Contacto</h2>
<p>Para cualquier consulta relacionada con este Aviso Legal, puede contactar con nosotros en:</p>
<ul>
<li>Email: <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<p><em>Última actualización: {{last_updated}}</em></p>
HTML
            ],

            'privacy' => [
                'title' => 'Política de Privacidad',
                'content' => <<<HTML
<p>La presente Política de Privacidad tiene por objeto informar al usuario sobre el tratamiento de sus datos personales realizado a través del sitio web <strong>{{site_name}}</strong>.</p>

<h2>1. Responsable del tratamiento</h2>
<ul>
<li><strong>Responsable:</strong> {{legal_name}}</li>
<li><strong>NIF/CIF:</strong> {{legal_nif}}</li>
<li><strong>Domicilio:</strong> {{legal_address}}</li>
<li><strong>Correo electrónico:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
<li><strong>Inscrita en:</strong> {{legal_registry_data}}</li>
</ul>
<p>Para más información sobre el titular, consulta nuestro <a href="/aviso-legal">Aviso Legal</a>.</p>

<h2>2. Datos que recopilamos</h2>

<h3>Datos facilitados por el usuario</h3>
<p>Podemos recopilar los datos personales que nos proporcionas directamente a través de formularios de contacto, suscripciones o registros:</p>
<ul>
<li>Nombre y apellidos</li>
<li>Dirección de correo electrónico</li>
<li>Número de teléfono (si se facilita)</li>
<li>Datos de comentarios en el blog (nombre, email, web opcional, contenido del comentario y, de forma automática, la dirección IP y el navegador desde los que se envía)</li>
<li>Cualquier otra información que decidas proporcionarnos voluntariamente</li>
</ul>
<p>El email de un comentario se usa únicamente para moderarlo y prevenir el spam (por ejemplo, para reconocer a quien ya tiene comentarios aprobados). No se muestra públicamente ni se utiliza para enviarte comunicaciones, salvo que te suscribas aparte mediante su propio formulario y consentimiento.</p>

<h3>Datos recopilados automáticamente</h3>
<p>Al navegar por este sitio web, podemos recopilar automáticamente cierta información técnica:</p>
<ul>
<li>Dirección IP (anonimizada cuando sea posible)</li>
<li>Tipo de navegador y sistema operativo</li>
<li>Páginas visitadas, tiempo de permanencia y patrones de navegación</li>
<li>Datos de cookies (consulta nuestra <a href="/cookie-policy">Política de Cookies</a>)</li>
</ul>
<p>Nuestro servidor registra datos de acceso (dirección IP, fecha/hora, páginas solicitadas, agente de usuario) con fines de seguridad y análisis estadístico interno, sin instalar cookies adicionales en el navegador del usuario.</p>

<h2>3. Finalidades y bases legales del tratamiento</h2>
<p>Tratamos tus datos personales para las siguientes finalidades, amparándonos en las bases legales indicadas conforme al artículo 6 del RGPD:</p>
<table>
<thead>
<tr><th>Finalidad</th><th>Base legal</th></tr>
</thead>
<tbody>
<tr><td>Responder a consultas y solicitudes de contacto</td><td>Consentimiento del interesado (art. 6.1.a)</td></tr>
<tr><td>Gestión de la newsletter, si te suscribes: noticias, convocatorias, ofertas e invitaciones de festivales, eventos, plataformas y servicios colaboradores (las enviamos nosotros; nunca cedemos tu email a los colaboradores)</td><td>Consentimiento del interesado (art. 6.1.a)</td></tr>
<tr><td>Gestión y moderación de comentarios en el blog</td><td>Consentimiento del interesado (art. 6.1.a) e interés legítimo para prevenir spam y abuso (art. 6.1.f)</td></tr>
<tr><td>Análisis de uso del sitio web y mejora del servicio</td><td>Interés legítimo del responsable (art. 6.1.f)</td></tr>
<tr><td>Cumplimiento de obligaciones fiscales y legales</td><td>Obligación legal (art. 6.1.c)</td></tr>
<tr><td>Prevención del fraude y seguridad del sitio web</td><td>Interés legítimo del responsable (art. 6.1.f)</td></tr>
</tbody>
</table>

<h2>4. Plazo de conservación de los datos</h2>
<p>Los datos personales se conservarán durante el tiempo necesario para cumplir con la finalidad para la que fueron recabados y, posteriormente, durante los plazos de prescripción legal aplicables:</p>
<ul>
<li><strong>Datos de contacto:</strong> mientras se mantenga la relación con el usuario o hasta que solicite su supresión.</li>
<li><strong>Datos de comentarios:</strong> mientras el comentario permanezca publicado o hasta solicitud de supresión, salvo obligación legal de conservación. Los comentarios, tanto publicados como pendientes, y los datos asociados (email, dirección IP y navegador) no se eliminan salvo que la persona que los escribió lo solicite expresamente (puedes pedirlo en cualquier momento escribiendo al contacto indicado en esta política). Nos reservamos el derecho de retirar comentarios que incumplan las normas del sitio, como el spam o los contenidos ilícitos u ofensivos.</li>
<li><strong>Datos de navegación:</strong> según la duración de las cookies utilizadas (consulta la Política de Cookies).</li>
<li><strong>Datos fiscales:</strong> durante los plazos exigidos por la normativa tributaria aplicable.</li>
</ul>

<h2>5. Destinatarios y categorías de encargados del tratamiento</h2>
<p>No vendemos ni alquilamos tus datos personales. Podemos compartir tus datos con las siguientes categorías de destinatarios, en la medida necesaria para las finalidades indicadas:</p>
<ul>
<li><strong>Proveedores de alojamiento web:</strong> para el almacenamiento y servicio del sitio web.</li>
<li><strong>Proveedores de servicios de correo electrónico:</strong> para el envío de comunicaciones.</li>
<li><strong>Herramientas de analítica web:</strong> para el análisis estadístico del uso del sitio (datos anonimizados cuando sea posible).</li>
<!-- advertising-privacy-start -->
<li><strong>Redes publicitarias (Google AdSense/DoubleClick):</strong> para la gestión y personalización de anuncios mostrados en el sitio web. Google puede recopilar datos de navegación mediante cookies para ofrecer publicidad basada en intereses. Consulta la <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Política de Privacidad de Google</a>.</li>
<!-- advertising-privacy-end -->
<li><strong>Autoridades públicas:</strong> cuando exista una obligación legal.</li>
</ul>

<h2>6. Transferencias internacionales de datos</h2>
<p>Algunos de los proveedores mencionados pueden estar ubicados fuera del Espacio Económico Europeo (EEE). En estos casos, nos aseguramos de que dichas transferencias se realicen con las garantías adecuadas, tales como cláusulas contractuales tipo aprobadas por la Comisión Europea o decisiones de adecuación.</p>

<h2>7. Seguridad de los datos</h2>
<p>Implementamos medidas de seguridad técnicas y organizativas apropiadas para proteger tus datos personales contra acceso no autorizado, alteración, divulgación o destrucción accidental o ilícita. No obstante, ningún sistema es completamente seguro y no podemos garantizar la seguridad absoluta de los datos.</p>

<h2>8. Tus derechos</h2>
<p>De acuerdo con el RGPD y la normativa aplicable, tienes derecho a:</p>
<ul>
<li><strong>Acceso:</strong> obtener confirmación de si se tratan tus datos y acceder a ellos.</li>
<li><strong>Rectificación:</strong> solicitar la corrección de datos inexactos o incompletos.</li>
<li><strong>Supresión:</strong> solicitar la eliminación de tus datos (derecho al olvido) cuando ya no sean necesarios.</li>
<li><strong>Limitación:</strong> solicitar la limitación del tratamiento en determinadas circunstancias.</li>
<li><strong>Oposición:</strong> oponerte al tratamiento basado en interés legítimo.</li>
<li><strong>Portabilidad:</strong> recibir tus datos en un formato estructurado y de uso común.</li>
<li><strong>Retirar el consentimiento:</strong> cuando el tratamiento se base en tu consentimiento, puedes retirarlo en cualquier momento sin que ello afecte a la licitud del tratamiento previo.</li>
<li><strong>Reclamación:</strong> presentar una reclamación ante la autoridad de control competente: {{supervisory_authority}}.</li>
</ul>
<p>Para ejercer cualquiera de estos derechos, contacta con nosotros en <a href="mailto:{{legal_email}}">{{legal_email}}</a>, indicando el derecho que deseas ejercer. Solo si tenemos dudas razonables sobre tu identidad te pediremos algún dato adicional para confirmarla.</p>

<h2>9. Modificaciones de esta política</h2>
<p>Nos reservamos el derecho a modificar esta Política de Privacidad en cualquier momento. Las modificaciones entrarán en vigor desde su publicación en este sitio web. Te recomendamos revisar esta página periódicamente.</p>

<p><em>Última actualización: {{last_updated}}</em></p>
HTML
            ],
        ];
    }

    /**
     * English legal page templates
     */
    private static function getEnglishTemplates(): array
    {
        return [
            'cookie-policy' => [
                'title' => 'Cookie Policy',
                'content' => <<<HTML
<h2>What are cookies?</h2>
<p>Cookies are small text files that websites store on your device (computer, tablet, or mobile) when you visit them. These cookies allow the website to remember your actions and preferences over a period of time, so you don't have to re-enter them every time you return to the site or navigate from one page to another.</p>

<h2>What types of cookies do we use?</h2>

<h3>Strictly necessary cookies</h3>
<p>These cookies are essential for you to browse the website and use its features. Without these cookies, the services you have requested cannot be provided. They include, for example, cookies that allow you to log into secure areas of our website.</p>

<h3>Analytics/performance cookies</h3>
<p>They allow us to recognize and count the number of visitors and see how visitors move around our website when using it. This helps us improve the way our website works, for example, by ensuring that users easily find what they are looking for.</p>

<!-- advertising-cookies-start -->
<h3>Advertising cookies</h3>
<p>This website uses third-party advertising services that may place cookies on your device to serve relevant ads based on your interests and previous visits to this and other websites. These cookies are only installed if you accept non-essential cookies through the consent banner.</p>
<p>If you do not accept them, no advertising cookies are set or read. Even so, the Google tag may send anonymous pings, without cookies or personal identifiers, to measure in aggregate whether the ads work (Google Consent Mode). If you accept the “Advertising” option, measurement uses cookies; you can withdraw your permission at any time from the cookie settings.</p>
<p>Advertising cookies may involve international data transfers to Google LLC (USA) servers, covered by the European Commission's standard contractual clauses. For more information: <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener">How Google uses cookies in advertising</a>.</p>
<p>You can opt out of personalized advertising by visiting <a href="https://adssettings.google.com/" target="_blank" rel="noopener">Google Ads Settings</a> or <a href="https://optout.aboutads.info/" target="_blank" rel="noopener">Your Online Choices</a>.</p>
<!-- advertising-cookies-end -->

<h2>How to manage cookies?</h2>
<p>You can manage your cookie preferences at any time by clicking the "Cookie Settings" link in the footer of our website. You can also set your browser to reject all cookies or to notify you when a cookie is sent.</p>

<h2>More information</h2>
<p>If you have any questions about our cookie policy, you can contact us at:</p>
<ul>
<li>Email: <a href="mailto:{{contact_email}}">{{contact_email}}</a></li>
</ul>

<p><em>Last updated: {{last_updated}}</em></p>
HTML
            ],

            'terms-and-conditions' => [
                'title' => 'Terms and Conditions',
                'content' => <<<HTML
<h2>1. Introduction</h2>
<p>Welcome to <strong>{{site_name}}</strong>. By accessing and using this website, you agree to comply with these terms and conditions of use. If you do not agree with any of these terms, please do not use our site.</p>

<h2>2. Use of the website</h2>
<p>The content of the pages of this website is for your general information and use only. It is subject to change without notice.</p>
<p>Neither we nor any third parties provide any warranty as to the accuracy, timeliness, performance, completeness, or suitability of the information and materials found or offered on this website for any particular purpose.</p>
<p>When comments are enabled, users must not post unlawful, defamatory, offensive, infringing, or spam content.</p>

<h2>3. Intellectual property</h2>
<p>This website contains material that is owned by or licensed to us. This material includes, but is not limited to, the design, layout, look, appearance, and graphics. Reproduction is prohibited except in accordance with the copyright notice.</p>

<h2>4. Links to other websites</h2>
<p>From time to time, this website may also include links to other websites. These links are provided for your convenience to provide further information. They do not signify that we endorse the website(s). We have no responsibility for the content of the linked website(s).</p>

<h2>5. Limitation of liability</h2>
<p>Your use of any information or materials on this website is entirely at your own risk, for which we shall not be liable. It shall be your own responsibility to ensure that any products, services, or information available through this website meet your specific requirements.</p>

<h2>6. Governing law</h2>
<p>Your use of this website and any dispute arising out of such use of the website is subject to applicable laws.</p>

<h2>7. Contact</h2>
<p>If you have any questions about these terms and conditions, you can contact us at:</p>
<ul>
<li>Email: <a href="mailto:{{contact_email}}">{{contact_email}}</a></li>
</ul>

<p><em>Last updated: {{last_updated}}</em></p>
HTML
            ],

            'aviso-legal' => [
                'title' => 'Legal Notice',
                'content' => <<<HTML
<h2>1. Identifying information</h2>
<p>In compliance with article 10 of Spanish Law 34/2002, of July 11, on Information Society Services and Electronic Commerce (LSSI-CE), users are informed of the data of the owner of this website:</p>
<ul>
<li><strong>Name:</strong> {{legal_name}}</li>
<li><strong>Tax ID:</strong> {{legal_nif}}</li>
<li><strong>Registration:</strong> {{legal_registry_data}}</li>
<li><strong>Address:</strong> {{legal_address}}</li>
<li><strong>Email:</strong> <a href="mailto:{{contact_email}}">{{contact_email}}</a></li>
</ul>

<h2>2. Purpose and scope</h2>
<p>This Legal Notice governs access to and use of the website <strong>{{site_name}}</strong>. Accessing the website implies full and unreserved acceptance of these conditions.</p>

<h2>3. Intellectual and industrial property</h2>
<p>All contents of the website (texts, images, design, source code, logos, trademarks, etc.) are the property of <strong>{{site_name}}</strong> or its content providers, and are protected by applicable intellectual and industrial property legislation.</p>
<p>Reproduction, distribution, public communication or transformation of such content without the express authorisation of the owner is prohibited.</p>

<h2>4. Liability</h2>
<p><strong>{{site_name}}</strong> is not responsible for any damages arising from the use of website content, nor from the lack of availability or continuity of the service. The user is solely responsible for their use of the website.</p>

<h2>5. Links policy</h2>
<p>The website may contain links to third-party websites. <strong>{{site_name}}</strong> does not control such sites and is not responsible for their content. The inclusion of a link does not imply endorsement or recommendation of the linked site.</p>

<h2>6. Applicable law and jurisdiction</h2>
<p>These conditions are governed by applicable Spanish legislation. For the resolution of any dispute arising from access to or use of this website, the parties submit to the competent Courts and Tribunals.</p>

<h2>7. Contact</h2>
<p>For any queries related to this Legal Notice, you can contact us at:</p>
<ul>
<li>Email: <a href="mailto:{{contact_email}}">{{contact_email}}</a></li>
</ul>

<p><em>Last updated: {{last_updated}}</em></p>
HTML
            ],

            'privacy' => [
                'title' => 'Privacy Policy',
                'content' => <<<HTML
<p><strong>Data controller:</strong> {{legal_name}}. <strong>Address:</strong> {{legal_address}}. <strong>Privacy contact:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>1. Information we collect</h2>
<p><strong>{{site_name}}</strong> is committed to protecting your privacy. This privacy policy explains what information we collect, how we use it, and the measures we take to protect it.</p>

<h3>Information you provide to us</h3>
<p>We may collect personal information that you provide to us directly, such as:</p>
<ul>
<li>First and last name</li>
<li>Email address</li>
<li>Phone number</li>
<li>Blog comment data (name, email, optional website, comment content and, automatically, the IP address and browser used to submit it)</li>
<li>Any other information you choose to provide</li>
</ul>
<p>The email address of a comment is used only to moderate it and prevent spam (for example, to recognize commenters who already have approved comments). It is not displayed publicly and is not used to send you communications, unless you subscribe separately through its own form and consent. Comments, whether published or pending, and their associated data (email, IP address and browser) are not deleted unless the person who wrote them expressly requests it (you can ask at any time by writing to the contact address in this policy). We reserve the right to remove comments that break the site's rules, such as spam or unlawful or offensive content.</p>

<h3>Automatically collected information</h3>
<p>When you visit our website, we may automatically collect certain information, including:</p>
<ul>
<li>IP address</li>
<li>Browser and device type</li>
<li>Pages visited and time spent</li>
<li>Cookie information (see our Cookie Policy)</li>
</ul>

<h2>2. How we use your information</h2>
<p>We use the collected information to:</p>
<ul>
<li>Provide and maintain our services</li>
<li>Improve and personalize your experience</li>
<li>Communicate with you about updates or changes</li>
<li>Send you our newsletter, if you subscribe: news, calls for entries, offers and invitations from partner festivals, events, platforms and services (we send them ourselves and never share your email with partners)</li>
<li>Manage and moderate blog comments, including anti-spam and abuse prevention</li>
<li>Comply with legal obligations</li>
</ul>

<h2>3. Sharing information</h2>
<p>We do not sell, rent, or share your personal information with third parties, except:</p>
<ul>
<li>With your express consent</li>
<li>To comply with legal obligations</li>
<li>To protect our rights or those of other users</li>
<!-- advertising-privacy-start -->
<li><strong>Advertising networks (Google AdSense/DoubleClick):</strong> for the management and personalization of ads displayed on our website. Google may collect browsing data through cookies to serve interest-based advertising. See <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Google's Privacy Policy</a>.</li>
<!-- advertising-privacy-end -->
</ul>

<h2>4. Data security</h2>
<p>We implement technical and organizational security measures to protect your personal information against unauthorized access, alteration, disclosure, or destruction.</p>

<h2>5. Your rights</h2>
<p>You have the right to:</p>
<ul>
<li>Access your personal data</li>
<li>Rectify inaccurate data</li>
<li>Request deletion of your data</li>
<li>Object to processing of your data</li>
<li>Request portability of your data</li>
</ul>

<h2>6. Contact</h2>
<p>To exercise your rights or if you have questions about this privacy policy, contact us:</p>
<ul>
<li>Email: <a href="mailto:{{contact_email}}">{{contact_email}}</a></li>
</ul>

<p><em>Last updated: {{last_updated}}</em></p>
HTML
            ],
        ];
    }

    /** Nombre en castellano de los estados de EE. UU. que lo tienen distinto. */
    private static function usStateEs(string $state): string
    {
        $map = [
            'New Mexico' => 'Nuevo México', 'New York' => 'Nueva York', 'New Jersey' => 'Nueva Jersey',
            'North Carolina' => 'Carolina del Norte', 'South Carolina' => 'Carolina del Sur',
            'North Dakota' => 'Dakota del Norte', 'South Dakota' => 'Dakota del Sur',
            'Pennsylvania' => 'Pensilvania', 'Hawaii' => 'Hawái', 'Louisiana' => 'Luisiana',
            'West Virginia' => 'Virginia Occidental', 'New Hampshire' => 'Nuevo Hampshire',
        ];
        return $map[$state] ?? $state;
    }

    /**
     * Plantillas para un titular que es una sociedad de EE. UU. (legal_jurisdiction = US).
     * Ley aplicable: el estado de legal_us_state. El bloque <!-- eu-start/end --> (RGPD para
     * lectores de la UE/Reino Unido) se quita si legal_targets_eu no está activo.
     */
    private static function getUsTemplates(string $locale): array
    {
        if ($locale === 'es') {
            return [
                'aviso-legal' => [
                    'title' => 'Aviso legal',
                    'content' => <<<'HTML'
<h2>1. Titular del sitio</h2>
<p>Este sitio web, <strong>{{site_name}}</strong>, lo publica y gestiona:</p>
<ul>
<li><strong>Titular:</strong> {{legal_name}}, sociedad de responsabilidad limitada (LLC) constituida en el estado de {{us_state}} (EE. UU.)</li>
<li><strong>Dirección:</strong> {{legal_address}}</li>
<li><strong>Correo electrónico:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<h2>2. Responsabilidad editorial</h2>
<p>Los contenidos editoriales de {{site_name}} son responsabilidad de su redacción. Las opiniones firmadas son de sus autores. El contenido patrocinado y la publicidad se identifican siempre como tales.</p>

<h2>3. Propiedad intelectual</h2>
<p>Los textos, fotografías, diseño, logotipos y demás contenidos de este sitio pertenecen a {{legal_name}} o a sus respectivos autores y titulares, y están protegidos por la legislación de propiedad intelectual de EE. UU. y por los tratados internacionales. No se permite reproducirlos ni distribuirlos sin autorización, salvo en los casos que la ley permita (por ejemplo, citas breves con enlace a la fuente).</p>

<h2>4. Responsabilidad</h2>
<p>Ponemos todo el cuidado en la exactitud de lo que publicamos, pero el sitio se ofrece «tal cual». {{legal_name}} no responde de los daños derivados de su uso ni de interrupciones del servicio, en la medida en que la ley lo permita.</p>

<h2>5. Enlaces</h2>
<p>Este sitio contiene enlaces a sitios de terceros. No controlamos esos sitios ni respondemos de su contenido. Un enlace no implica respaldo.</p>

<h2>6. Ley aplicable</h2>
<p>Este aviso se rige por las leyes del estado de {{us_state}} y por las leyes federales de EE. UU. aplicables.</p>

<h2>7. Contacto</h2>
<p>Para cualquier consulta sobre este aviso: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>

<p><em>Última actualización: {{last_updated}}</em></p>
HTML
                ],

                'terms-and-conditions' => [
                    'title' => 'Términos de uso',
                    'content' => <<<'HTML'
<h2>1. Aceptación</h2>
<p>Estos términos regulan el uso de <strong>{{site_name}}</strong>, publicado por {{legal_name}}{{legal_address_parenthetical}}. Al usar el sitio los aceptas. Si no estás de acuerdo, no lo uses.</p>

<h2>2. Uso del sitio</h2>
<p>Puedes leer y compartir nuestros contenidos para uso personal y no comercial, enlazando al original. No puedes usar el sitio para fines ilícitos, intentar acceder a zonas restringidas, interferir en su funcionamiento ni extraer contenidos de forma masiva o automatizada sin autorización.</p>

<h2>3. Comentarios y envíos</h2>
<p>Si el sitio permite comentarios o el envío de textos, imágenes u otros materiales, eres responsable de lo que publiques y garantizas que tienes derecho a hacerlo. No se admiten contenidos ilícitos, difamatorios, ofensivos, que infrinjan derechos de terceros o que sean spam. Podemos moderar o retirar cualquier comentario. Nos concedes una licencia no exclusiva y gratuita para mostrar lo que publiques en el sitio.</p>
<!-- registration-start -->
<h2>Cuentas de colaborador</h2>
<p>Las cuentas se crean por invitación. Eres responsable de custodiar tus credenciales y de la actividad de tu cuenta. Podemos suspender cuentas que incumplan estos términos.</p>
<!-- registration-end -->

<h2>4. Propiedad intelectual y avisos de copyright</h2>
<p>Los contenidos del sitio pertenecen a {{legal_name}} o a sus autores y titulares. Si crees que un contenido publicado aquí infringe tus derechos de autor, escríbenos a <a href="mailto:{{legal_email}}">{{legal_email}}</a> indicando la obra protegida, la URL del contenido, tus datos de contacto, una declaración de buena fe y tu firma. Revisaremos el aviso y, si procede, retiraremos el contenido.</p>

<h2>5. Publicidad y contenido patrocinado</h2>
<p>El sitio puede mostrar publicidad y contenido patrocinado. El contenido patrocinado se etiqueta siempre como tal e identifica al patrocinador. Los enlaces de pago llevan los atributos que exigen los buscadores.</p>

<h2>6. Enlaces a terceros</h2>
<p>No controlamos los sitios de terceros enlazados ni respondemos de su contenido o de sus prácticas.</p>

<h2>7. Exención de garantías</h2>
<p>EL SITIO Y SUS CONTENIDOS SE OFRECEN «TAL CUAL» Y «SEGÚN DISPONIBILIDAD», SIN GARANTÍAS DE NINGÚN TIPO, EXPRESAS O IMPLÍCITAS, EN LA MEDIDA EN QUE LA LEY LO PERMITA.</p>

<h2>8. Limitación de responsabilidad</h2>
<p>EN LA MEDIDA MÁXIMA QUE PERMITA LA LEY, {{legal_name}} NO SERÁ RESPONSABLE DE DAÑOS INDIRECTOS, INCIDENTALES, ESPECIALES O CONSECUENTES DERIVADOS DEL USO DEL SITIO O DE LA IMPOSIBILIDAD DE USARLO.</p>

<h2>9. Ley aplicable y jurisdicción</h2>
<p>Estos términos se rigen por las leyes del estado de {{us_state}} (EE. UU.), sin atender a sus normas sobre conflicto de leyes. Cualquier controversia se someterá a los tribunales estatales o federales competentes del estado de {{us_state}}, salvo que la ley de tu país de residencia te reconozca un derecho irrenunciable a acudir a otros tribunales.</p>

<h2>10. Cambios</h2>
<p>Podemos actualizar estos términos. La versión vigente es la publicada en esta página, con su fecha de actualización.</p>

<h2>11. Contacto</h2>
<p><a href="mailto:{{legal_email}}">{{legal_email}}</a></p>

<p><em>Última actualización: {{last_updated}}</em></p>
HTML
                ],

                'privacy' => [
                    'title' => 'Política de privacidad',
                    'content' => <<<'HTML'
<p><strong>Responsable:</strong> {{legal_name}}, sociedad de responsabilidad limitada de {{us_state}} (EE. UU.). <strong>Dirección:</strong> {{legal_address}}. <strong>Contacto de privacidad:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>

<h2>1. Qué datos recogemos</h2>
<ul>
<li><strong>Datos que nos das:</strong> si nos escribes, envías una propuesta o un formulario, o comentas un artículo, los datos que incluyas (nombre, correo electrónico, mensaje). En los comentarios guardamos también la dirección IP y el navegador para moderarlos y evitar el spam. El correo de un comentario no se muestra en público.</li>
<li><strong>Datos técnicos:</strong> dirección IP, tipo de navegador y dispositivo, páginas visitadas y fecha y hora de la visita, que los servidores registran para el funcionamiento y la seguridad del sitio.</li>
<li><strong>Cookies:</strong> consulta la <a href="/es/cookie-policy">Política de cookies</a>.</li>
</ul>

<h2>2. Para qué los usamos</h2>
<ul>
<li>Publicar el medio y mantener su seguridad.</li>
<li>Responder a tus mensajes y propuestas.</li>
<li>Enviarte la newsletter, si te suscribes: noticias, convocatorias, ofertas e invitaciones de festivales, eventos, plataformas y servicios colaboradores (las enviamos nosotros; nunca cedemos tu email a los colaboradores).</li>
<li>Moderar los comentarios.</li>
<li>Conocer de forma agregada cómo se usa el sitio, para mejorarlo.</li>
<li>Cumplir obligaciones legales.</li>
</ul>

<h2>3. Con quién los compartimos</h2>
<p>No vendemos tus datos personales. Solo los comparten con nosotros los proveedores que nos prestan servicios (alojamiento, red de distribución de contenidos y seguridad, correo electrónico), que los tratan por nuestra cuenta, y las autoridades cuando la ley lo exige.</p>
<!-- advertising-privacy-start -->
<p><strong>Publicidad:</strong> el sitio muestra anuncios de redes publicitarias como Google AdSense, que pueden usar cookies para mostrar anuncios basados en tus intereses, solo si lo aceptas en el aviso de cookies. Consulta la <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">política de privacidad de Google</a>. Puedes retirar tu consentimiento en cualquier momento desde «Configuración de cookies», al pie de la página.</p>
<!-- advertising-privacy-end -->

<h2>4. Dónde se tratan</h2>
<p>Nuestros servidores están en la Unión Europea. Algunos proveedores, como la red de distribución de contenidos, pueden tratar datos en Estados Unidos y en otros países, con las garantías que exige la ley.</p>

<h2>5. Cuánto tiempo los guardamos</h2>
<p>Los mensajes, mientras dure la relación y lo necesario después para atender consultas o reclamaciones. Los comentarios, mientras estén publicados o hasta que pidas que los borremos. Los registros técnicos, durante un tiempo limitado por seguridad.</p>

<h2>6. Tus derechos</h2>
<p>Puedes pedirnos acceder a tus datos, corregirlos o borrarlos escribiendo a <a href="mailto:{{legal_email}}">{{legal_email}}</a>. Responderemos en un plazo razonable y, como máximo, en el que fije la ley que te sea aplicable.</p>
<p><strong>Residentes en estados de EE. UU. con leyes de privacidad</strong> (por ejemplo, California): tienes derecho a saber qué datos tratamos, a corregirlos, a borrarlos y a oponerte a su venta o a su uso compartido para publicidad. No vendemos datos personales. No te discriminaremos por ejercer estos derechos.</p>
<!-- eu-start -->
<p><strong>Lectores de la Unión Europea y del Reino Unido (RGPD):</strong> tratamos tus datos con estas bases legales: tu consentimiento (cookies no necesarias y formularios), nuestro interés legítimo (seguridad del sitio, moderación de comentarios y estadísticas básicas) y el cumplimiento de obligaciones legales. Tienes derecho de acceso, rectificación, supresión, oposición, limitación del tratamiento y portabilidad, y a retirar tu consentimiento en cualquier momento. También puedes reclamar ante la autoridad de protección de datos de tu país.</p>
<!-- eu-end -->

<h2>7. Menores</h2>
<p>Este sitio no está dirigido a menores de 13 años y no recogemos a sabiendas datos de menores de esa edad. Si crees que lo hemos hecho, escríbenos y los borraremos.</p>

<h2>8. Seguridad</h2>
<p>Aplicamos medidas técnicas y organizativas para proteger los datos, como conexiones cifradas (HTTPS), acceso restringido y copias de seguridad.</p>

<h2>9. Cambios</h2>
<p>Si cambiamos esta política, publicaremos aquí la nueva versión con su fecha.</p>

<p><em>Última actualización: {{last_updated}}</em></p>
HTML
                ],
            ];
        }

        return [
            'aviso-legal' => [
                'title' => 'Legal Notice',
                'content' => <<<'HTML'
<h2>1. Website operator</h2>
<p>This website, <strong>{{site_name}}</strong>, is published and operated by:</p>
<ul>
<li><strong>Operator:</strong> {{legal_name}}, a {{us_state}} limited liability company (USA)</li>
<li><strong>Address:</strong> {{legal_address}}</li>
<li><strong>Email:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>

<h2>2. Editorial responsibility</h2>
<p>Editorial content on {{site_name}} is the responsibility of its editorial team. Signed opinion pieces belong to their authors. Sponsored content and advertising are always identified as such.</p>

<h2>3. Intellectual property</h2>
<p>The texts, photographs, design, logos and other content on this website belong to {{legal_name}} or to their respective authors and rights holders, and are protected by U.S. copyright law and international treaties. They may not be reproduced or distributed without permission, except as allowed by law (for example, short quotations with a link to the source).</p>

<h2>4. Liability</h2>
<p>We take great care over the accuracy of what we publish, but the website is provided "as is". To the extent permitted by law, {{legal_name}} is not liable for damages arising from its use or from interruptions of the service.</p>

<h2>5. Links</h2>
<p>This website contains links to third-party websites. We do not control those sites and are not responsible for their content. A link does not imply endorsement.</p>

<h2>6. Governing law</h2>
<p>This notice is governed by the laws of the State of {{us_state}} and applicable U.S. federal law.</p>

<h2>7. Contact</h2>
<p>For any question about this notice: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>

<p><em>Last updated: {{last_updated}}</em></p>
HTML
            ],

            'terms-and-conditions' => [
                'title' => 'Terms of Use',
                'content' => <<<'HTML'
<h2>1. Acceptance</h2>
<p>These terms govern your use of <strong>{{site_name}}</strong>, published by {{legal_name}}{{legal_address_parenthetical}}. By using the website you agree to them. If you do not agree, please do not use it.</p>

<h2>2. Use of the website</h2>
<p>You may read and share our content for personal, non-commercial use, linking to the original. You may not use the website for unlawful purposes, attempt to access restricted areas, interfere with its operation, or scrape content in bulk or by automated means without permission.</p>

<h2>3. Comments and submissions</h2>
<p>If the website allows comments or the submission of texts, images or other materials, you are responsible for what you post and confirm that you have the right to post it. Unlawful, defamatory, offensive, infringing or spam content is not allowed. We may moderate or remove any comment. You grant us a non-exclusive, royalty-free license to display what you post on the website.</p>
<!-- registration-start -->
<h2>Contributor accounts</h2>
<p>Accounts are created by invitation. You are responsible for keeping your credentials safe and for the activity on your account. We may suspend accounts that breach these terms.</p>
<!-- registration-end -->

<h2>4. Intellectual property and copyright notices</h2>
<p>The content on the website belongs to {{legal_name}} or to its authors and rights holders. If you believe content published here infringes your copyright, write to <a href="mailto:{{legal_email}}">{{legal_email}}</a> identifying the copyrighted work, the URL of the material, your contact details, a good-faith statement and your signature. We will review the notice and remove the material where appropriate.</p>

<h2>5. Advertising and sponsored content</h2>
<p>The website may display advertising and sponsored content. Sponsored content is always labeled as such and names the sponsor, in line with the U.S. Federal Trade Commission's disclosure guidelines. Paid links carry the attributes required by search engines.</p>

<h2>6. Third-party links</h2>
<p>We do not control linked third-party websites and are not responsible for their content or practices.</p>

<h2>7. Disclaimer of warranties</h2>
<p>THE WEBSITE AND ITS CONTENT ARE PROVIDED "AS IS" AND "AS AVAILABLE", WITHOUT WARRANTIES OF ANY KIND, EXPRESS OR IMPLIED, TO THE EXTENT PERMITTED BY LAW.</p>

<h2>8. Limitation of liability</h2>
<p>TO THE FULLEST EXTENT PERMITTED BY LAW, {{legal_name}} SHALL NOT BE LIABLE FOR ANY INDIRECT, INCIDENTAL, SPECIAL OR CONSEQUENTIAL DAMAGES ARISING FROM YOUR USE OF, OR INABILITY TO USE, THE WEBSITE.</p>

<h2>9. Governing law and venue</h2>
<p>These terms are governed by the laws of the State of {{us_state}}, USA, without regard to its conflict-of-law rules. Any dispute shall be brought before the competent state or federal courts located in the State of {{us_state}}, unless the law of your country of residence gives you a non-waivable right to bring proceedings elsewhere.</p>

<h2>10. Changes</h2>
<p>We may update these terms. The current version is the one published on this page, with its update date.</p>

<h2>11. Contact</h2>
<p><a href="mailto:{{legal_email}}">{{legal_email}}</a></p>

<p><em>Last updated: {{last_updated}}</em></p>
HTML
            ],

            'privacy' => [
                'title' => 'Privacy Policy',
                'content' => <<<'HTML'
<p><strong>Controller:</strong> {{legal_name}}, a {{us_state}} limited liability company (USA). <strong>Address:</strong> {{legal_address}}. <strong>Privacy contact:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>

<h2>1. Information we collect</h2>
<ul>
<li><strong>Information you give us:</strong> if you write to us, send a pitch or a form, or comment on an article, the information you include (name, email address, message). For comments we also keep the IP address and browser to moderate them and prevent spam. A commenter's email address is never shown publicly.</li>
<li><strong>Technical information:</strong> IP address, browser and device type, pages visited and the date and time of the visit, logged by our servers for the operation and security of the website.</li>
<li><strong>Cookies:</strong> see our <a href="/cookie-policy">Cookie Policy</a>.</li>
</ul>

<h2>2. How we use it</h2>
<ul>
<li>To publish the website and keep it secure.</li>
<li>To answer your messages and pitches.</li>
<li>To send you our newsletter, if you subscribe: news, calls for entries, offers and invitations from partner festivals, events, platforms and services (we send them ourselves and never share your email with partners).</li>
<li>To moderate comments.</li>
<li>To understand, in aggregate, how the website is used so we can improve it.</li>
<li>To comply with legal obligations.</li>
</ul>

<h2>3. Who we share it with</h2>
<p>We do not sell your personal information. It is shared only with providers that serve us (hosting, content delivery and security network, email), which process it on our behalf, and with authorities when the law requires it.</p>
<!-- advertising-privacy-start -->
<p><strong>Advertising:</strong> the website shows ads from advertising networks such as Google AdSense, which may use cookies to show interest-based ads, only if you accept them in the cookie notice. See <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Google's Privacy Policy</a>. You can withdraw your consent at any time from "Cookie Settings" in the footer.</p>
<!-- advertising-privacy-end -->

<h2>4. Where it is processed</h2>
<p>Our servers are located in the European Union. Some providers, such as our content delivery network, may process data in the United States and other countries, with the safeguards required by law.</p>

<h2>5. How long we keep it</h2>
<p>Messages: for as long as the conversation lasts and as needed afterwards to handle questions or claims. Comments: while they are published or until you ask us to delete them. Technical logs: for a limited period, for security.</p>

<h2>6. Your rights</h2>
<p>You can ask us to access, correct or delete your information by writing to <a href="mailto:{{legal_email}}">{{legal_email}}</a>. We will reply within a reasonable time and no later than the deadline set by the law that applies to you.</p>
<p><strong>Residents of U.S. states with privacy laws</strong> (for example, California): you have the right to know what information we process, to correct it, to delete it, and to opt out of its sale or sharing for advertising. We do not sell personal information. We will not discriminate against you for exercising these rights.</p>
<!-- eu-start -->
<p><strong>Readers in the European Union and the United Kingdom (GDPR):</strong> we process your data on these legal bases: your consent (non-essential cookies and forms), our legitimate interest (website security, comment moderation and basic statistics) and compliance with legal obligations. You have the right of access, rectification, erasure, objection, restriction of processing and portability, and you can withdraw your consent at any time. You may also lodge a complaint with the data protection authority of your country.</p>
<!-- eu-end -->

<h2>7. Children</h2>
<p>This website is not directed to children under 13, and we do not knowingly collect information from children under that age. If you believe we have, write to us and we will delete it.</p>

<h2>8. Security</h2>
<p>We use technical and organizational measures to protect information, such as encrypted connections (HTTPS), restricted access and backups.</p>

<h2>9. Changes</h2>
<p>If we change this policy, we will publish the new version here with its date.</p>

<p><em>Last updated: {{last_updated}}</em></p>
HTML
            ],
        ];
    }
}
