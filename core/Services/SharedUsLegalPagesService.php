<?php

namespace Screenart\Musedock\Services;

/**
 * Opt-in US website notices. Service-specific contracts and event rules remain separate.
 * DefaultLegalPagesService supplies the verified operator details and feature toggles.
 * An unset/unknown profile preserves the existing templates of other CMS customers.
 */
final class SharedUsLegalPagesService
{
    public const PROFILES = ['corporate', 'editorial', 'event', 'platform'];

    public static function getTemplates(string $locale, string $profile): array
    {
        if (!in_array($profile, self::PROFILES, true)) {
            return [];
        }

        // Francés, alemán, italiano y griego: ficheros aparte. Un perfil sin traducir cae en inglés, como hasta ahora.
        $lang = strtolower(substr($locale, 0, 2));
        if (in_array($lang, ['fr', 'de', 'it', 'el'], true)) {
            $file = __DIR__ . '/LegalTemplates/us-' . $lang . '.php';
            $all = is_file($file) ? require $file : [];
            if (isset($all[$profile])) {
                return $all[$profile];
            }
        }

        return $locale === 'es' ? self::spanish($profile) : self::english($profile);
    }

    private static function english(string $profile): array
    {
        $description = [
            'corporate' => 'This website presents our activities, projects and services. Contacting us or sending a proposal does not by itself create a service agreement.',
            'editorial' => 'This website publishes editorial content. Signed opinions belong to their authors. Advertising and sponsored content must be clearly identified.',
            'event' => 'This website provides information about an event or awards programme. Eligibility, deadlines, fees, judging and the use of submitted works are governed by the published entry rules and the conditions shown during registration.',
            'platform' => 'This website provides information about a digital platform and access to its services. The conditions presented for each service, account or purchase apply in addition to these website terms.',
        ][$profile];
        $submissions = [
            'corporate' => 'Sending a film, portfolio or proposal does not transfer its copyright to us or authorise its public distribution. Any representation, distribution or other commercial use requires the applicable agreement.',
            'editorial' => 'Sending a pitch or material does not guarantee publication or transfer its copyright. Any permission to publish must follow the agreed editorial conditions. You must hold the rights needed for the material you submit.',
            'event' => 'An entry does not transfer ownership of your work. The permissions needed for judging, promotion or screenings are those set out in the entry rules you accept. These website terms do not add a separate licence or additional entry fees.',
            'platform' => 'You retain your rights in material you upload. The permissions needed to provide the service are defined in the applicable service agreement; these website terms do not grant an additional blanket licence over your work.',
        ][$profile];
        $eventData = $profile === 'event' ? '<li><strong>Entries:</strong> the work, viewing or listening links, credits, section, eligibility information and entry/payment status that you provide during registration. When entry management uses Festgate or another platform, the registration page identifies that platform and its account and privacy conditions.</li>' : '';

        return [
            'aviso-legal' => ['title' => 'Legal Notice', 'content' => <<<HTML
<h2>1. Website operator</h2>
<p><strong>{{site_name}}</strong> is operated by:</p>
<ul>
<li><strong>Legal name:</strong> {{legal_name}}</li>
<li><strong>Company jurisdiction:</strong> {{us_state}}, United States</li>
<li><strong>State registration:</strong> {{legal_registry_data}}</li>
<li><strong>Address:</strong> {{legal_address}}</li>
<li><strong>Contact:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>
<h2>2. About this website</h2>
<p>{$description}</p>
<h2>3. Intellectual property</h2>
<p>The website's texts, images, films, music, logos and design belong to {{legal_name}} or their respective rights holders. Access to the website does not transfer ownership or grant permission to reproduce or distribute protected material, except as permitted by law or by the rights holder.</p>
<h2>4. Website information and third-party links</h2>
<p>We aim to keep information accurate and current. Availability and content may change. Linked websites are operated by their own providers and have their own conditions and privacy practices.</p>
<h2>5. Applicable law</h2>
<p>This notice is governed by the applicable laws of {{us_state}} and United States federal law. This does not exclude mandatory consumer or data-protection rights that apply to you.</p>
<h2>6. Contact</h2>
<p>For questions about the operator or this notice, write to <a href="mailto:{{legal_email}}">{{legal_email}}</a>. Information about personal data is in our <a href="/privacy">Privacy Policy</a>.</p>
<p><em>Last updated: {{last_updated}}</em></p>
HTML],
            'terms-and-conditions' => ['title' => 'Terms of Use', 'content' => <<<HTML
<h2>1. Scope</h2>
<p>These terms cover the use of <strong>{{site_name}}</strong>, operated by {{legal_name}}{{legal_address_parenthetical}}. {$description}</p>
<h2>2. Responsible use</h2>
<p>Do not use the website for unlawful purposes, infringe others' rights, submit misleading information, attempt unauthorised access or interfere with the service. Links and short quotations must respect the applicable copyright rules.</p>
<h2>3. Materials and proposals</h2>
<p>{$submissions}</p>
<!-- registration-start -->
<h2>Accounts</h2>
<p>Where account registration is available, provide accurate information and keep your credentials secure. The registration process identifies any account platform used and the applicable account conditions. We may restrict misuse in accordance with those conditions and applicable law.</p>
<!-- registration-end -->
<!-- paid-services-start -->
<h2>Purchases and paid entries</h2>
<p>The price, currency, scope of service and applicable cancellation or refund conditions must be available before payment. The specific terms accepted for the purchase or entry govern that transaction. These general website terms do not change published fees, entry rules or existing contracts.</p>
<!-- paid-services-end -->
<h2>4. Personal data and cookies</h2>
<p>See our <a href="/privacy">Privacy Policy</a> and <a href="/cookie-policy">Cookie Policy</a> for information about data processing and your choices.</p>
<h2>5. Availability and responsibility</h2>
<p>We may maintain, update or temporarily interrupt the website. Nothing in these terms excludes liability that cannot lawfully be excluded or limits your mandatory consumer rights. Any service-specific commitments remain governed by the applicable agreement.</p>
<h2>6. Applicable law</h2>
<p>These website terms are governed by the applicable laws of {{us_state}} and United States federal law, without depriving you of mandatory rights or access to courts available under applicable law.</p>
<h2>7. Changes and contact</h2>
<p>Updates to these website terms will be published here. Changes do not retrospectively alter an accepted entry or service contract. Questions: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<p><em>Last updated: {{last_updated}}</em></p>
HTML],
            'privacy' => ['title' => 'Privacy Policy', 'content' => <<<HTML
<p><strong>Website:</strong> {{site_name}}. <strong>Data controller:</strong> {{legal_name}}, {{us_state}}, United States. <strong>Address:</strong> {{legal_address}}. <strong>Privacy contact:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>1. Information we process</h2>
<ul>
<li><strong>Messages and forms:</strong> the name, email, message, attachments and other information you choose to send us. If you send a proposal, we use the information needed to review and answer it.</li>
<li><strong>Technical information:</strong> IP address, browser/device information, requested pages, dates and security logs necessary to operate and protect the website.</li>
<li><strong>Optional features:</strong> when available and used, newsletter subscriptions, comments or other submissions, together with the information needed to manage them and record your preferences.</li>
{$eventData}
<!-- registration-start -->
<li><strong>Accounts:</strong> the account and profile information you provide, authentication and service activity needed to manage your access.</li>
<!-- registration-end -->
<!-- paid-services-start -->
<li><strong>Transactions:</strong> the order or entry, billing information, amount, payment reference and status needed to provide the service and keep required records. Payments are handled by the provider identified at checkout, under its own privacy notice.</li>
<!-- paid-services-end -->
</ul>
<h2>2. Purposes and choices</h2>
<p>We use information to answer requests, provide the services you ask for, review proposals or entries, manage optional subscriptions, keep the website secure and meet applicable legal obligations. Marketing subscriptions and optional cookies are managed through the choices presented to you; they are not required simply to contact us.</p>
<!-- eu-start -->
<p>Where EU or UK data-protection law applies, the relevant bases are consent for optional cookies and subscriptions; steps you request before a contract and performance of a contract; legitimate interests such as security and responding to enquiries; and applicable legal obligations. You may withdraw consent without affecting prior lawful processing.</p>
<!-- eu-end -->
<h2>3. Providers and disclosures</h2>
<p>Information is processed by the providers needed to operate the website and the requested service, such as hosting, security, email and, where used, registration and payment platforms. We may disclose information when legally required or necessary to protect rights. A third-party link alone does not subscribe you to that provider.</p>
<!-- advertising-privacy-start -->
<p>Where advertising is displayed, advertising providers such as Google may receive browsing and device information through optional advertising technologies. See <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener noreferrer">Google's advertising information</a> and the choices in Cookie Settings.</p>
<!-- advertising-privacy-end -->
<h2>4. Location and retention</h2>
<p>Information may be processed in the United States, the European Union and countries where our service providers operate. International processing remains subject to applicable data-protection requirements. We retain information for the purpose for which it was collected and applicable accounting, security or claims requirements; retention depends on the type of information. You can request deletion, subject to legally necessary records.</p>
<h2>5. Your rights and contact</h2>
<p>Write to <a href="mailto:{{legal_email}}">{{legal_email}}</a> to ask about your information or request access, correction or deletion. Depending on the applicable law, you may also have rights to object, restrict processing, obtain a portable copy or opt out of certain advertising uses. We may request proportionate information to verify your identity and will respond within the applicable legal deadline. We will not discriminate against you for exercising protected rights.</p>
<!-- eu-start -->
<p>Where EU or UK data-protection law applies, you may also complain to the competent data-protection authority.</p>
<!-- eu-end -->
<h2>6. Cookies and browser signals</h2>
<p>Our <a href="/cookie-policy">Cookie Policy</a> explains browser storage and optional analytics. You can review or withdraw optional cookie choices through Cookie Settings. This website does not currently change its cookie settings in response to the browser's Do Not Track signal.</p>
<h2>7. Children</h2>
<p>The website is not directed to children under 13. If you believe a child has provided information without the necessary authorisation, contact us so that we can review and address it. Any age or guardian requirements for a particular activity are stated in its own rules.</p>
<h2>8. Security and updates</h2>
<p>We use access controls and other technical and organisational measures appropriate to the service. No transmission or storage method is entirely risk free. Updates to this policy will be published here.</p>
<p><em>Last updated: {{last_updated}}</em></p>
HTML],
            'cookie-policy' => ['title' => 'Cookie Policy', 'content' => <<<HTML
<h2>1. Operator and purpose</h2>
<p>{{legal_name}} operates <strong>{{site_name}}</strong>. Cookies and similar browser storage keep the site functional, remember preferences and, if enabled and accepted, measure use or support advertising. Contact: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>2. Necessary storage</h2>
<p>Necessary storage supports the requested service, security and your preferences. Its presence depends on the pages and functions you use.</p>
<ul>
<li><code>PHPSESSID</code>: server session, normally for the session.</li>
<li><code>lang</code>: selected language, up to one year; <code>locale</code>: language preference, up to 30 days.</li>
<li><code>musedock_cookies_accepted</code> and <code>musedock_cookie_*</code>: cookie choices, up to one year.</li>
<li><code>cookie_consent_preferences</code> and <code>cookie_consent_given</code>: cookie choices in local storage, until you change them or clear browser storage.</li>
</ul>
<!-- analytics-cookies-start -->
<h2>3. Optional analytics</h2>
<p>MuseDock analytics measures pages visited, referral information, device/browser information and visit activity. Optional analytics is activated through the site's cookie consent controls.</p>
<ul>
<li><code>musedock_visitor</code> and <code>musedock_visitor_returning</code>: browser and returning-visit identifiers, up to one year.</li>
<li><code>musedock_session</code>, <code>musedock_session_start</code> and <code>musedock_bounce</code>: analytics session and interaction information in session storage, for the browser tab session.</li>
<li><code>_musedock_vid</code>: a server-side visitor identifier, where used, up to two years.</li>
</ul>
<p>These are first-party analytics identifiers. Google Analytics cookies are not implied by the use of MuseDock analytics.</p>
<!-- analytics-cookies-end -->
<!-- no-analytics-notice-start -->
<h2>3. Analytics</h2>
<p>Optional analytics cookies are not enabled in the current website configuration. Technical server logs used for operation and security are separate from optional analytics cookies.</p>
<!-- no-analytics-notice-end -->
<!-- advertising-cookies-start -->
<h2>4. Advertising and third parties</h2>
<p>Advertising services may use optional third-party storage to measure or personalise ads when you allow that category. For Google advertising, see <a href="https://policies.google.com/technologies/cookies" target="_blank" rel="noopener noreferrer">Google's cookie information</a>. Third-party names and storage periods depend on the provider and your choices.</p>
<!-- advertising-cookies-end -->
<h2>5. Manage your choices</h2>
<p>You can accept or reject optional cookies in the cookie notice and change or withdraw your choice through Cookie Settings in the footer. You can also remove browser cookies and session storage in your browser settings. Blocking necessary storage can affect the functions you request. Embedded content and external account or payment platforms have their own notices.</p>
<p>For information about personal data and your rights, see our <a href="/privacy">Privacy Policy</a>.</p>
<p><em>Last updated: {{last_updated}}</em></p>
HTML],
        ];
    }

    private static function spanish(string $profile): array
    {
        $description = [
            'corporate' => 'Esta web presenta nuestras actividades, proyectos y servicios. Contactarnos o enviarnos una propuesta no crea por sí solo un contrato de servicios.',
            'editorial' => 'Esta web publica contenidos editoriales. Las opiniones firmadas pertenecen a sus autores. La publicidad y el contenido patrocinado deben identificarse claramente.',
            'event' => 'Esta web informa sobre un evento o certamen. La participación, los plazos, las tarifas, la evaluación y el uso de las obras se rigen por las bases publicadas y las condiciones mostradas durante la inscripción.',
            'platform' => 'Esta web informa sobre una plataforma digital y permite acceder a sus servicios. Las condiciones presentadas para cada servicio, cuenta o compra se aplican además de estas condiciones de uso de la web.',
        ][$profile];
        $submissions = [
            'corporate' => 'Enviar una película, un portfolio o una propuesta no nos transfiere sus derechos de autor ni autoriza su distribución pública. Cualquier representación, distribución u otro uso comercial requiere el acuerdo correspondiente.',
            'editorial' => 'Enviar una propuesta o material no garantiza su publicación ni transfiere sus derechos de autor. Cualquier permiso de publicación debe seguir las condiciones editoriales acordadas. Debes disponer de los derechos necesarios sobre el material que envías.',
            'event' => 'Inscribir una obra no transfiere su propiedad. Los permisos necesarios para su evaluación, promoción o proyección son los que establecen las bases que aceptas. Estas condiciones de la web no añaden otra licencia ni tarifas adicionales de inscripción.',
            'platform' => 'Conservas tus derechos sobre el material que subes. Los permisos necesarios para prestar el servicio se definen en el contrato correspondiente; estas condiciones de la web no conceden una licencia general adicional sobre tus obras.',
        ][$profile];
        $eventData = $profile === 'event' ? '<li><strong>Inscripciones:</strong> la obra, los enlaces de visionado o escucha, los créditos, la sección, los datos de participación y el estado de inscripción y pago que aportes. Cuando se utiliza Festgate u otra plataforma para gestionarlas, la página de inscripción identifica esa plataforma y sus condiciones de cuenta y privacidad.</li>' : '';

        return [
            'aviso-legal' => ['title' => 'Aviso legal', 'content' => <<<HTML
<h2>1. Titular de la web</h2>
<p><strong>{{site_name}}</strong> está gestionada por:</p>
<ul>
<li><strong>Razón social:</strong> {{legal_name}}</li>
<li><strong>Jurisdicción de la sociedad:</strong> {{us_state}}, Estados Unidos</li>
<li><strong>Registro estatal:</strong> {{legal_registry_data}}</li>
<li><strong>Dirección:</strong> {{legal_address}}</li>
<li><strong>Contacto:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a></li>
</ul>
<h2>2. Sobre esta web</h2>
<p>{$description}</p>
<h2>3. Propiedad intelectual</h2>
<p>Los textos, imágenes, películas, música, logotipos y diseño de la web pertenecen a {{legal_name}} o a sus respectivos titulares. Acceder a la web no transfiere su propiedad ni autoriza la reproducción o distribución de material protegido, salvo lo permitido por la ley o por su titular.</p>
<h2>4. Información y enlaces a terceros</h2>
<p>Procuramos mantener la información exacta y actualizada. La disponibilidad y los contenidos pueden cambiar. Las webs enlazadas las gestionan sus propios proveedores y tienen sus propias condiciones y prácticas de privacidad.</p>
<h2>5. Legislación aplicable</h2>
<p>Este aviso se rige por las leyes aplicables de {{us_state}} y por la legislación federal de Estados Unidos. Esto no excluye los derechos irrenunciables de consumidores o de protección de datos que te correspondan.</p>
<h2>6. Contacto</h2>
<p>Para consultas sobre el titular o este aviso, escribe a <a href="mailto:{{legal_email}}">{{legal_email}}</a>. La información sobre datos personales está en nuestra <a href="/privacy">Política de privacidad</a>.</p>
<p><em>Última actualización: {{last_updated}}</em></p>
HTML],
            'terms-and-conditions' => ['title' => 'Condiciones de uso', 'content' => <<<HTML
<h2>1. Ámbito</h2>
<p>Estas condiciones regulan el uso de <strong>{{site_name}}</strong>, gestionada por {{legal_name}}{{legal_address_parenthetical}}. {$description}</p>
<h2>2. Uso responsable</h2>
<p>No uses la web para fines ilícitos, infringir derechos de terceros, aportar información engañosa, intentar accesos no autorizados o interferir en el servicio. Los enlaces y citas breves deben respetar las normas de propiedad intelectual aplicables.</p>
<h2>3. Materiales y propuestas</h2>
<p>{$submissions}</p>
<!-- registration-start -->
<h2>Cuentas</h2>
<p>Cuando se permita crear una cuenta, aporta datos correctos y protege tus credenciales. El proceso de registro identifica la plataforma de cuentas utilizada y sus condiciones. Podemos restringir usos indebidos conforme a esas condiciones y a la legislación aplicable.</p>
<!-- registration-end -->
<!-- paid-services-start -->
<h2>Compras e inscripciones de pago</h2>
<p>El precio, la moneda, el alcance del servicio y las condiciones de cancelación o devolución deben estar disponibles antes del pago. La operación se rige por las condiciones específicas aceptadas para esa compra o inscripción. Estas condiciones generales de la web no modifican las tarifas publicadas, las bases ni los contratos existentes.</p>
<!-- paid-services-end -->
<h2>4. Datos personales y cookies</h2>
<p>Consulta nuestra <a href="/privacy">Política de privacidad</a> y nuestra <a href="/cookie-policy">Política de cookies</a> para conocer el tratamiento de datos y tus opciones.</p>
<h2>5. Disponibilidad y responsabilidad</h2>
<p>Podemos mantener, actualizar o interrumpir temporalmente la web. Estas condiciones no excluyen responsabilidades que legalmente no puedan excluirse ni limitan tus derechos irrenunciables como consumidor. Los compromisos de cada servicio siguen sujetos al acuerdo correspondiente.</p>
<h2>6. Legislación aplicable</h2>
<p>Estas condiciones se rigen por las leyes aplicables de {{us_state}} y la legislación federal de Estados Unidos, sin privarte de los derechos irrenunciables ni del acceso a tribunales que reconozca la legislación aplicable.</p>
<h2>7. Cambios y contacto</h2>
<p>Publicaremos aquí las actualizaciones. Los cambios no modifican retroactivamente una inscripción o un contrato de servicios ya aceptado. Consultas: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<p><em>Última actualización: {{last_updated}}</em></p>
HTML],
            'privacy' => ['title' => 'Política de privacidad', 'content' => <<<HTML
<p><strong>Web:</strong> {{site_name}}. <strong>Responsable del tratamiento:</strong> {{legal_name}}, {{us_state}}, Estados Unidos. <strong>Dirección:</strong> {{legal_address}}. <strong>Contacto de privacidad:</strong> <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>1. Datos que tratamos</h2>
<ul>
<li><strong>Mensajes y formularios:</strong> nombre, correo, mensaje, archivos adjuntos y demás información que elijas enviarnos. Si envías una propuesta, usamos los datos necesarios para estudiarla y responderla.</li>
<li><strong>Información técnica:</strong> dirección IP, navegador y dispositivo, páginas solicitadas, fechas y registros de seguridad necesarios para operar y proteger la web.</li>
<li><strong>Funciones opcionales:</strong> si están disponibles y las utilizas, suscripciones a newsletters, comentarios u otros envíos, junto con la información necesaria para gestionarlos y registrar tus preferencias.</li>
{$eventData}
<!-- registration-start -->
<li><strong>Cuentas:</strong> los datos de cuenta y perfil que aportes, la autenticación y la actividad del servicio necesaria para gestionar tu acceso.</li>
<!-- registration-end -->
<!-- paid-services-start -->
<li><strong>Operaciones:</strong> el pedido o la inscripción, datos de facturación, importe, referencia y estado de pago necesarios para prestar el servicio y conservar los registros exigidos. Los pagos los tramita el proveedor identificado en el proceso de pago, con su propio aviso de privacidad.</li>
<!-- paid-services-end -->
</ul>
<h2>2. Finalidades y opciones</h2>
<p>Usamos los datos para responder solicitudes, prestar los servicios que pidas, revisar propuestas o inscripciones, gestionar suscripciones opcionales, proteger la web y cumplir las obligaciones legales aplicables. Las suscripciones comerciales y las cookies opcionales se gestionan mediante las opciones que se te presentan; no se exigen por el mero hecho de contactarnos.</p>
<!-- eu-start -->
<p>Cuando se aplique la normativa de protección de datos de la UE o del Reino Unido, las bases pertinentes son el consentimiento para cookies y suscripciones opcionales; las medidas que solicites antes de un contrato y su ejecución; intereses legítimos como la seguridad y la respuesta a consultas; y las obligaciones legales aplicables. Puedes retirar tu consentimiento sin afectar al tratamiento lícito anterior.</p>
<!-- eu-end -->
<h2>3. Proveedores y comunicaciones</h2>
<p>Los datos los tratan los proveedores necesarios para operar la web y prestar el servicio solicitado, como alojamiento, seguridad, correo y, cuando se utilicen, plataformas de inscripción y pago. Podemos comunicarlos cuando lo exija la ley o sea necesario para proteger derechos. Un enlace externo no te suscribe por sí solo a ese proveedor.</p>
<!-- advertising-privacy-start -->
<p>Cuando se muestre publicidad, proveedores como Google pueden recibir información de navegación y dispositivo mediante tecnologías publicitarias opcionales. Consulta la <a href="https://policies.google.com/technologies/ads" target="_blank" rel="noopener noreferrer">información publicitaria de Google</a> y las opciones de Configuración de cookies.</p>
<!-- advertising-privacy-end -->
<h2>4. Ubicación y conservación</h2>
<p>Los datos pueden tratarse en Estados Unidos, en la Unión Europea y en los países donde operan nuestros proveedores. El tratamiento internacional sigue sujeto a las exigencias de protección de datos aplicables. Conservamos los datos para la finalidad para la que se recogen y las necesidades contables, de seguridad o reclamaciones que correspondan; el plazo depende del tipo de información. Puedes solicitar su supresión, salvo los registros legalmente necesarios.</p>
<h2>5. Derechos y contacto</h2>
<p>Escribe a <a href="mailto:{{legal_email}}">{{legal_email}}</a> para consultar tus datos o solicitar acceso, corrección o supresión. Según la legislación aplicable, también puedes tener derechos de oposición, limitación, portabilidad u oposición a determinados usos publicitarios. Podemos pedir información proporcionada para verificar tu identidad y responderemos en el plazo legal correspondiente. No te discriminaremos por ejercer derechos protegidos.</p>
<!-- eu-start -->
<p>Cuando se aplique la normativa de la UE o del Reino Unido, también puedes reclamar ante la autoridad de protección de datos competente.</p>
<!-- eu-end -->
<h2>6. Cookies y señales del navegador</h2>
<p>Nuestra <a href="/cookie-policy">Política de cookies</a> explica el almacenamiento del navegador y la analítica opcional. Puedes revisar o retirar tus elecciones sobre cookies opcionales desde Configuración de cookies. Esta web no modifica actualmente sus opciones de cookies en respuesta a la señal Do Not Track del navegador.</p>
<h2>7. Menores</h2>
<p>La web no está dirigida a menores de 13 años. Si crees que un menor ha aportado información sin la autorización necesaria, contacta para que podamos revisarlo y actuar. Los requisitos de edad o autorización para una actividad concreta figuran en sus propias bases.</p>
<h2>8. Seguridad y actualizaciones</h2>
<p>Usamos controles de acceso y otras medidas técnicas y organizativas adecuadas al servicio. Ningún método de transmisión o almacenamiento carece por completo de riesgos. Publicaremos aquí las actualizaciones de esta política.</p>
<p><em>Última actualización: {{last_updated}}</em></p>
HTML],
            'cookie-policy' => ['title' => 'Política de cookies', 'content' => <<<HTML
<h2>1. Titular y finalidad</h2>
<p>{{legal_name}} gestiona <strong>{{site_name}}</strong>. Las cookies y otras formas de almacenamiento permiten el funcionamiento de la web, recuerdan preferencias y, si están habilitadas y las aceptas, miden su uso o permiten publicidad. Contacto: <a href="mailto:{{legal_email}}">{{legal_email}}</a>.</p>
<h2>2. Almacenamiento necesario</h2>
<p>El almacenamiento necesario permite prestar el servicio solicitado, mantener la seguridad y recordar tus preferencias. Su presencia depende de las páginas y funciones que utilices.</p>
<ul>
<li><code>PHPSESSID</code>: sesión del servidor, normalmente durante la sesión.</li>
<li><code>lang</code>: idioma elegido, hasta un año; <code>locale</code>: preferencia de idioma, hasta 30 días.</li>
<li><code>musedock_cookies_accepted</code> y <code>musedock_cookie_*</code>: opciones de cookies, hasta un año.</li>
<li><code>cookie_consent_preferences</code> y <code>cookie_consent_given</code>: opciones de cookies en el almacenamiento local, hasta que las cambies o borres el almacenamiento del navegador.</li>
</ul>
<!-- analytics-cookies-start -->
<h2>3. Analítica opcional</h2>
<p>La analítica de MuseDock mide las páginas visitadas, la procedencia de la visita, información del dispositivo y navegador y la actividad de navegación. La analítica opcional se activa mediante los controles de consentimiento de cookies de la web.</p>
<ul>
<li><code>musedock_visitor</code> y <code>musedock_visitor_returning</code>: identificadores del navegador y de visitas recurrentes, hasta un año.</li>
<li><code>musedock_session</code>, <code>musedock_session_start</code> y <code>musedock_bounce</code>: información de sesión e interacción analítica en el almacenamiento de sesión, durante la sesión de la pestaña.</li>
<li><code>_musedock_vid</code>: identificador de visita del servidor, cuando se utilice, hasta dos años.</li>
</ul>
<p>Son identificadores de analítica propia. El uso de la analítica de MuseDock no implica que se utilicen cookies de Google Analytics.</p>
<!-- analytics-cookies-end -->
<!-- no-analytics-notice-start -->
<h2>3. Analítica</h2>
<p>La configuración actual de la web no habilita cookies opcionales de analítica. Los registros técnicos del servidor para funcionamiento y seguridad son distintos de las cookies opcionales de analítica.</p>
<!-- no-analytics-notice-end -->
<!-- advertising-cookies-start -->
<h2>4. Publicidad y terceros</h2>
<p>Los servicios publicitarios pueden utilizar almacenamiento opcional de terceros para medir o personalizar anuncios cuando permites esa categoría. Para la publicidad de Google, consulta su <a href="https://policies.google.com/technologies/cookies" target="_blank" rel="noopener noreferrer">información sobre cookies</a>. Los nombres y plazos de almacenamiento dependen del proveedor y de tus elecciones.</p>
<!-- advertising-cookies-end -->
<h2>5. Gestionar tus opciones</h2>
<p>Puedes aceptar o rechazar cookies opcionales en el aviso de cookies y cambiar o retirar tu elección desde Configuración de cookies, en el pie. También puedes eliminar las cookies y el almacenamiento de sesión desde los ajustes del navegador. Bloquear almacenamiento necesario puede afectar a las funciones solicitadas. Los contenidos incrustados y las plataformas externas de cuentas o pago tienen sus propios avisos.</p>
<p>Para conocer el tratamiento de datos personales y tus derechos, consulta nuestra <a href="/privacy">Política de privacidad</a>.</p>
<p><em>Última actualización: {{last_updated}}</em></p>
HTML],
        ];
    }
}
