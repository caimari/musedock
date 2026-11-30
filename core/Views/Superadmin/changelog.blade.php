@extends('layouts.app')

@section('title', 'Changelog')

@section('content')
<div class="app-content">
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <div>
                <h2><i class="bi bi-journal-text me-2"></i>Changelog</h2>
                <p class="text-muted mb-0">Historial de cambios de {{ cms_version('name') }}</p>
            </div>
            <span class="badge bg-primary fs-6">v{{ cms_version('version') }}</span>
        </div>

        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">Sin versión — 2026-11-30 · Invitar cuentas a los sitios desde el superadmin y por MCP</h5></div><div class="card-body">
            <p class="text-muted">30 de noviembre de 2026 · guías en <a href="/musedock/docs">Documentación</a>: «Usuarios, roles y colaboradores» y «Crear cuentas en los sitios desde el superadmin»</p>
            <ul class="mb-0">
                <li><strong>Usuarios → Invitar a un sitio</strong> (<code>/musedock/users/invite</code>): da de alta a una persona en el panel de cualquier sitio con los roles de ese sitio (Colaborador, Redactor, Editor, Administrador…) sin entrar en él. Usa la misma invitación que el panel del sitio (<code>PanelAccounts::invite</code>): enlace de un solo uso que caduca a las 72 h y la contraseña la elige la persona; el superadmin no la ve.</li>
                <li>La lista de usuarios marca las cuentas con <strong>Invitación pendiente</strong> y permite <strong>reenviarla</strong> (el enlace anterior deja de valer).</li>
                <li><strong>MCP:</strong> nuevo permiso opcional <strong>Invitar cuentas al panel del sitio</strong> (<code>musedock-cms:users:invite</code>), desmarcado por defecto, en las conexiones de cada sitio y de la red (no en la del CMS principal). Da las herramientas <code>list_panel_roles</code> e <code>invite_panel_user</code>: solo Colaborador, Redactor o Editor (nunca Administrador), sin contraseñas y con aprobación humana obligatoria en Conexiones IA (sin aprobación automática).</li>
                <li>Recordatorio: el correo de una cuenta del panel es único en toda la plataforma; para la misma persona en varios sitios, una dirección por sitio (en Gmail, <code>nombre+sitio@gmail.com</code>).</li>
            </ul>
        </div></div>

        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">Sin versión — 2026-11-30 · Auditoría de seguridad del CMS y de los plugins</h5></div><div class="card-body">
            <p class="text-muted">30 de noviembre de 2026 · informe completo en <code>docs/auditoria-seguridad-cms-20261130.md</code></p>
            <h6 class="text-primary"><i class="bi bi-shield-lock me-1"></i> Ejecución de código y lectura de ficheros</h6>
            <ul>
                <li><strong>Subida de plugins ZIP desde el panel de cada sitio desactivada</strong> (permitía ejecutar código en el servidor). Se reactiva solo con <code>TENANT_PLUGIN_UPLOAD_ENABLED=true</code>; slug validado y comprobado con <code>realpath</code>, sin suplantar plugins compartidos y siempre inactivo al instalarse. Los plugins ya instalados siguen funcionando. Mismo slug seguro en temas.</li>
                <li><strong>Plugin Store del tenant:</strong> ya no instala código en las carpetas compartidas ni ejecuta <code>install.php</code> (se activa con <code>TENANT_PLUGIN_STORE_INSTALL_ENABLED=true</code>).</li>
                <li><strong>Plantilla de página y de entrada:</strong> solo nombres simples (<code>is_safe_template_name()</code>); <code>BladeExtended</code> rechaza rutas con <code>..</code>, que permitían leer ficheros del disco.</li>
                <li><strong>Pool PHP-FPM:</strong> <code>open_basedir</code>, guardián de puntos de entrada (<code>core/Security/fpm_entry_guard.php</code>: un <code>.php</code> que no sea <code>public/index.php</code> da 404) y <code>mail()</code> desactivada (todo el correo sale por SMTP).</li>
                <li>Subidas de imagen OG y branding (Domain Manager) y cabeceras de página: la extensión sale del tipo real de la imagen.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-person-lock me-1"></i> Accesos</h6>
            <ul>
                <li>Superadmin: el 2FA se exige siempre que esté activado; retos con caducidad e intentos; códigos de recuperación de un solo uso; los superadmins que no son root necesitan los permisos concretos.</li>
                <li>Panel de clientes (<code>/customer</code>): el bloqueo por intentos funciona en PostgreSQL; cambiar o restablecer la contraseña cierra las demás sesiones; «olvidé mi contraseña» no revela qué emails existen y tiene límites; enlaces de verificación con caducidad de 48 h. El restablecimiento, que fallaba siempre, vuelve a funcionar.</li>
                <li>Login del panel de cada sitio: mismo mensaje exista o no el email; contraseña mínima de 12 caracteres al restablecer; el login de socios comparte el bloqueo por cuenta de los administradores.</li>
                <li>Cerrar sesión regenera el identificador de sesión.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-globe me-1"></i> Peticiones salientes, redirecciones y CSRF</h6>
            <ul>
                <li>SSRF: logo del importador de festivales y descargas de News Aggregator (RSS y APIs) validan cada redirección, fijan la IP pública y verifican TLS. Importador de WordPress, auditor CSS y caché validados igual.</li>
                <li>Redirecciones abiertas cerradas en el clic de newsletter (enlaces firmados), el selector de idioma y el carrito (helper <code>safe_internal_path()</code>).</li>
                <li>Borrar logo, favicon o clave de IA y limpiar las cachés Blade/OPcache pasan de enlace (GET) a botón con CSRF (POST).</li>
                <li>Las copias de la caché HTML ya no llevan el token CSRF de otro visitante.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-key me-1"></i> Datos y secretos</h6>
            <ul class="mb-0">
                <li>Adjuntos de formularios en almacenamiento privado, con descarga solo desde el panel (permiso de ver envíos).</li>
                <li>Claves de Stripe y de IA cifradas (<code>SettingSecret</code>) y nunca devueltas al formulario; ajustes de la tienda con permiso <code>settings.edit</code>. Tienda: el cupón se aplica en Stripe y solo se marca pagado con <code>payment_status = paid</code>.</li>
                <li>La clave de IA propia de cada sitio no se usaba nunca para imágenes (consulta rota en PostgreSQL); arreglado.</li>
                <li>Elementos, medios por id y proveedores de imágenes ya no cruzan datos entre sitios; SVG y widgets de texto saneados.</li>
                <li>Dependencias actualizadas (<code>symfony/filesystem</code>, <code>symfony/http-client</code>); <code>composer audit</code> sin avisos.</li>
            </ul>
        </div></div>

        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">Sin versión — 2026-11-28 · Formularios, zona horaria en el perfil y visitas en la lista de páginas</h5></div><div class="card-body">
            <p class="text-muted">28 de noviembre de 2026</p>
            <h6 class="text-primary"><i class="bi bi-ui-checks me-1"></i> Formularios y otras listas del panel</h6>
            <ul>
                <li>Arreglado el <strong>error 500 en Formularios</strong> (<code>/admin/custom-forms</code>) cuando un formulario tiene descripción: la vista usaba <code>Str::limit()</code>, una función de Laravel que el CMS no tiene.</li>
                <li>El mismo fallo, que esperaba a saltar, arreglado en la lista de <strong>Elementos</strong> (tenant y superadmin), la <strong>cola y el panel de Cross-Publisher</strong> y el editor de <strong>Widgets</strong> (al añadir uno nuevo). Ya no queda ningún <code>Str::</code> en las vistas.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-inbox me-1"></i> Bandeja de entrada de los formularios</h6>
            <ul>
                <li>El icono de la <strong>bandeja de entrada</strong> de cada formulario daba <strong>404</strong>: el enlace salía sin el número (<code>/admin/custom-forms//submissions</code>). Arreglado en <code>route()</code>: con un único valor, si la ruta no tiene <code>{id}</code> pero sí un único parámetro (p. ej. <code>{formId}</code>), el valor va a ese parámetro. Corrige cualquier otro enlace con el mismo problema.</li>
                <li>Nueva ruta <code>/admin/custom-forms/submissions</code> («Envíos» del menú del módulo, que no existía): con un solo formulario va directo a sus envíos y con varios a la lista.</li>
                <li><strong>Privacidad:</strong> el panel de cada sitio ya no lista ni abre en solo lectura los formularios globales del CMS principal (se veían el del pie de musedock.com, su número de envíos y su email de aviso). Los envíos ya estaban protegidos.</li>
                <li>La lista de envíos daba <strong>error 500</strong>: sus filtros usan <code>request('campo')</code> y el helper devolvía un objeto. <code>request()</code> admite ahora el nombre de un campo y devuelve su valor (GET o POST); sin argumentos sigue devolviendo el objeto.</li>
                <li>Los iconos de acciones (editar, envíos, borrar) van separados en las listas de formularios y de envíos, en el panel de cada sitio y en el superadmin.</li>
                <li>La vista previa de cada envío mostraba «Array | Array | Array» (<code>getFormattedData()</code> da etiqueta y valor por campo y la vista lo imprimía entero); ahora muestra los valores, en tenant y superadmin. La ficha del envío del tenant salía vacía porque el controlador no le pasaba los campos del formulario.</li>
                <li>La fecha de los envíos salía como <strong>1970</strong>: el modelo descartaba <code>created_at</code> al cargar la fila (no está en <code>$fillable</code>). <code>FormSubmission</code> conserva ahora sus fechas sin hacerlas asignables, y las vistas aceptan la fecha como texto u objeto.</li>
                <li>Al pulsar <strong>Responder</strong> en el aviso de un formulario se contesta a quien lo rellenó: <code>Mailer::send()</code> admite un <code>Reply-To</code> concreto (8.º parámetro opcional, validado y sin saltos de línea) y el aviso le pasa el primer campo email del envío.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-clock me-1"></i> Zona horaria en el perfil</h6>
            <ul>
                <li>Nuevo campo <strong>Zona horaria</strong> en Mi perfil (panel de cada sitio y superadmin), columna <code>timezone</code> en <code>admins</code> y <code>super_admins</code> (migración <code>2026_11_28_170000</code>).</li>
                <li>Nuevos helpers <code>display_timezone()</code> (perfil → zona del sitio → UTC) y <code>user_datetime($fecha, $formato)</code>. <code>format_date</code>, <code>format_time</code> y <code>format_datetime</code> usan ya la zona del usuario. Los envíos de formularios se muestran con <code>user_datetime()</code>.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-people me-1"></i> Visitas de páginas</h6>
            <ul class="mb-0">
                <li>La lista de <strong>Páginas del panel de cada sitio</strong> tiene ya la columna <strong>Visitas</strong> (visitantes únicos y cargas de página, solo personas), igual que la del superadmin.</li>
                <li>Las visitas de una página suman también su dirección con barra final (<code>/contacto</code> y <code>/contacto/</code>), que antes no contaban.</li>
            </ul>
        </div></div>

        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">Sin versión — 2026-11-14/15 · Importador de WordPress, formularios por nombre y «no indexar»</h5></div><div class="card-body">
            <p class="text-muted">14 y 15 de noviembre de 2026</p>
            <ul class="mb-0">
                <li><strong>Importador de WordPress 1.3.0:</strong> los menús se importan sin credenciales (se leen de la web pública cuando la API los niega), con submenús a cualquier profundidad; modo suave <code>--delay</code> con reintentos para hostings que bloquean por exceso de peticiones; las imágenes ya importadas se enlazan con su URL pública.</li>
                <li><strong>Formularios:</strong> el shortcode <code>[custom-form slug="…"]</code> encuentra los formularios del propio sitio (antes solo los globales y en las webs de cliente salía vacío).</li>
                <li><strong>«No indexar»</strong> (Ajustes → Lectura): ahora manda sobre la directiva de cada página en el tema por defecto, el <code>robots.txt</code> pasa a <code>Disallow: /</code>, no se publica <code>sitemap.xml</code> y el feed lleva <code>X-Robots-Tag: noindex</code>.</li>
            </ul>
        </div></div>

        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">2026-11-16 · {{ __('roles_catalog.changelog_title') }}</h5></div><div class="card-body"><p class="mb-0">{{ __('roles_catalog.changelog_body') }}</p></div></div>

        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">{{ __('panel.changelog.title') }}</h5></div><div class="card-body"><p>{{ __('panel.changelog.body') }}</p></div></div>

        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">Unreleased — 2026-11-15</h5></div><div class="card-body">
            <p class="mb-0">{{ detectLanguage() === 'en' ? 'New OpenAI-compatible text provider (openai_compatible) for custom endpoints, in the central and tenant panels. Normalizes /v1/chat/completions, requires an endpoint and model, and supports optional Bearer authentication. Tenant endpoints reject local/private IPs and pin validated public IPs during requests. Existing Other providers remain editable.' : 'Nuevo proveedor de texto Compatible con OpenAI (openai_compatible) para endpoints personalizados, en el panel central y en el de cada tenant. Normaliza /v1/chat/completions, exige endpoint y modelo y admite autenticación Bearer opcional. Los endpoints de tenants rechazan IP locales/privadas y fijan las IP públicas validadas durante la petición. Los proveedores Otro existentes siguen siendo editables.' }}</p>
        </div></div>

        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">2026-11-15 · {{ __('blog.taxonomy_translations') }}</h5></div><div class="card-body"><p class="mb-0">{{ __('blog.taxonomy_translation_help') }}</p></div></div>

        <!-- v2.28.0 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.28.0 — Sistema de comentarios del blog: apagado, o apagado por defecto</h5></div><div class="card-body">
            <p class="text-muted">7 de noviembre de 2026</p>
            <h6 class="text-primary"><i class="bi bi-chat-dots me-1"></i> Comentarios</h6>
            <ul class="mb-0">
                <li>Nuevo ajuste <code>blog_comments_mode</code> (Ajustes → Lectura), independiente en el CMS principal y en cada tenant, con tres valores: <strong>Activado</strong> (por defecto, como hasta ahora), <strong>Apagado por defecto</strong> (las entradas nuevas salen con «Permitir comentarios» sin marcar y se pueden activar entrada a entrada) y <strong>Desactivado del todo</strong> (no se muestran ni se aceptan comentarios en ninguna entrada, aunque tenga la casilla marcada; los ya recibidos se conservan).</li>
                <li>La casilla «Permitir comentarios» de una entrada nueva parte del valor del ajuste, en el editor del CMS principal y en el de cada tenant, y avisa debajo cuando el ajuste del sitio la modifica. Las entradas ya creadas no cambian.</li>
                <li>Las entradas creadas por MCP o por la API respetan el mismo valor inicial (antes salían siempre con los comentarios activados).</li>
                <li>El envío de comentarios también se rechaza en el servidor cuando el sistema está desactivado, no solo se oculta el formulario.</li>
            </ul>
        </div></div>

        <!-- v2.27.0 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.27.0 — Dominios nuevos vigilados en minutos, blog por idioma y límite en «olvidé mi contraseña»</h5></div><div class="card-body">
            <p class="text-muted">31 de octubre de 2026</p>
            <h6 class="text-primary"><i class="bi bi-shield-check me-1"></i> Bloqueos Cloudflare</h6>
            <ul class="mb-3">
                <li><strong>Un dominio nuevo se vigila en unos minutos, no en media hora.</strong> Hasta ahora el escudo leía los registros de Cloudflare cada 30 minutos y nada lo avisaba al crear un tenant, un alias o una redirección: si el dominio nacía con el proxy naranja y la IP de Cloudflare estaba bloqueada por las operadoras, la web quedaba caída hasta la siguiente lectura (un subdominio recién creado tardó 21 minutos en cambiarse). Ahora, en cada vuelta del cron (2 minutos), el escudo compara los nombres del CMS con los que ya conocía y, si hay alguno nuevo, lee Cloudflare enseguida y lo deja anotado en el registro de eventos. Los nombres que no están en Cloudflare no provocan lecturas repetidas, y entre dos lecturas pasa al menos un minuto.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-translate me-1"></i> Blog y guías por idioma</h6>
            <ul class="mb-3">
                <li>Nuevo ajuste <code>blog_language_lists</code> (apagado por defecto, cada sitio lo activa): los listados del blog (<code>/blog</code>, categorías, etiquetas, autor e índice de guías) van por idioma. <code>/blog</code> muestra el idioma por defecto y <code>/en/blog</code> el inglés, cada uno solo con sus artículos, títulos traducidos y hreflang. Un contenido es un único artículo con sus traducciones, no dos artículos.</li>
                <li>Categorías con traducción propia (nombre y descripción por idioma), tabla <code>blog_category_translations</code> y servicio <code>CategoryTranslation</code>. Migración nueva: <code>php cli/migrate.php</code>.</li>
                <li>Los enlaces del blog respetan el idioma de la página (<code>blog_url</code>), el sitemap lleva los listados en cada idioma y el título SEO añade el nombre del sitio solo si cabe en 60 caracteres.</li>
                <li>Plantillas del tema musedock (entradas, guías, listados, páginas y producto) con metadatos, JSON-LD y enlaces por idioma.</li>
                <li>MCP del tenant: las instrucciones y las herramientas explican el reparto base/traducción, y piden título SEO de hasta 60 caracteres, descripción de hasta 155 y de 4 a 8 palabras clave. Los límites de longitud cuentan caracteres, no bytes (los acentos ya no restan).</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-lock me-1"></i> Seguridad</h6>
            <ul class="mb-3">
                <li>«Olvidé mi contraseña» (panel superadmin y administración de cada tenant) tiene límite de peticiones: 5 cada 15 minutos por IP, 3 cada hora por correo y 60 cada hora por ámbito. Cada petición cuenta, se envíe o no el correo, y al superar el límite se responde con el mismo mensaje de siempre: no se revela si la cuenta existe ni que hay bloqueo. Evita que el formulario sirva para inundar un buzón o para sondear cuentas.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-wrench me-1"></i> Arreglos</h6>
            <ul class="mb-0">
                <li>Si a un idioma le faltaba una clave de traducción, la página entera pasaba a mostrarse en español. Ahora solo esa clave cae al español y el resto sigue en el idioma pedido.</li>
                <li>Entradas del blog: el JSON-LD fallaba al recibir fechas como objeto (<code>strtotime</code> sobre un <code>DateTime</code>) y la página inglesa salía vacía con un 200.</li>
            </ul>
        </div></div>

        <!-- v2.26.2 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.26.2 — Analítica conforme al RGPD, MySQL/MariaDB y seguridad del instalador</h5></div><div class="card-body">
            <p class="text-muted">19 de octubre de 2026</p>
            <h6 class="text-primary"><i class="bi bi-shield-check me-1"></i> Analítica y RGPD</h6>
            <ul class="mb-3">
                <li><strong>Analítica conforme al RGPD por defecto:</strong> las páginas vistas las cuenta solo el navegador, y solo de quien acepta la analítica en el banner (cada carga suma; el visitante único cuenta una vez cada 24 h). El servidor dejaba de pedir el consentimiento en las páginas de la caché HTML y lo marcaba todo como persona: nuestras sondas (curl) y robots disfrazados sumaban ~48.000 «personas» al día y las páginas con permiso se contaban dos veces. El contador de cada entrada solo sube con consentimiento y si no es un robot. Ajustes → Avanzado → «Exigir el consentimiento de cookies para contar visitas» (activado): desactivarlo solo si el sitio no está sujeto al RGPD. Histórico: 149.490 visitas antiguas de herramientas y robots reclasificadas como robot (no se borran; <code>cli/backfill-web-analytics-bots.php</code>, ahora también para MySQL).</li>
                <li>Analítica: cada visita con cookies aceptadas se registraba dos veces desde el navegador (analytics.js se iniciaba solo y cookie-consent.js lo volvía a iniciar al aplicar las preferencias). Ahora se inicia una sola vez, y el script lleva versión para que los navegadores no usen la copia antigua.</li>
                <li>Listado de páginas: las vistas suman también la dirección con el prefijo histórico <code>/p/</code> (instalaciones cuyas páginas viven en /p/… aunque la configuración del prefijo esté vacía salían a 0).</li>
                <li>Vistas (visitantes únicos y cargas) de páginas y entradas a 0 en instalaciones con MySQL/MariaDB: la consulta usaba <code>VALUES … ::text</code> y <code>split_part</code>, solo de PostgreSQL, y el error se callaba. Ahora cada motor usa su sintaxis.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-database me-1"></i> Instalaciones con MySQL/MariaDB y actualizaciones</h6>
            <ul class="mb-3">
                <li>«Verificar actualizaciones» (Ajustes → Avanzado) decía «Actualizado» en instalaciones antiguas: comparaba con las etiquetas de GitHub, donde solo existe v1.0.0, y las versiones se publican en composer.json. Ahora la primera fuente es el composer.json de la rama main (descargado con curl: con los streams de PHP la conexión por IPv6 a raw.githubusercontent.com se quedaba esperando).</li>
                <li><code>php cli/migrate.php</code> ejecuta también las migraciones pendientes de los módulos (custom-forms, elements, image-gallery, instagram-gallery, react-sliders, search-console); antes solo con <code>--module=…</code>, y una instalación actualizada se quedaba sin sus tablas (Search Console daba 500 por falta de <code>gsc_domain_expiry</code>).</li>
                <li>Migraciones que fallaban en MySQL/MariaDB: el cambio de <code>permissions.scope</code> a «superadmin/tenant» (se cerraba el ENUM antes de convertir los valores «global» y MySQL los recortaba) y la documentación de DNS multi-proveedor (<code>"order"</code> entre comillas dobles, solo válido en PostgreSQL).</li>
                <li>Instalaciones con MySQL/MariaDB: las tareas programadas fallaban al bloquearse y al anotar la próxima ejecución (usaban <code>NOW() + INTERVAL 'N seconds'</code>, solo de PostgreSQL). Ahora cada motor usa su sintaxis.</li>
                <li>Esquema: columnas que el código usa y que ninguna migración creaba (en musedock.com se habían añadido por otro camino): <code>blog_posts.post_type</code> y las de Facebook, <code>api_keys.auth_type</code>/<code>oauth_client_id</code>, las DNS de tenants, alias, pedidos y redirecciones, <code>show_in_dashboard</code>, <code>tenants.group_id</code>/<code>is_client_domain</code>/<code>label_color</code> y <code>web_analytics.bot_kind</code>/<code>bot_name</code>. Una migración las añade solo si faltan; sin ella, en instalaciones antiguas o nuevas /blog daba 500.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-wrench me-1"></i> Seguridad y arreglos</h6>
            <ul class="mb-0">
                <li>Reparador de rutas de Caddy (<code>cli/repair-caddy-routes.php</code>, cada 5 minutos): un tenant sin <code>caddy_route_id</code> no se encontraba nunca y se le añadía otra copia de su ruta en cada pasada (1.832 rutas repetidas en tres días con dos sitios). Ahora usa el nombre de siempre (<code>route_dominio</code>). Además, la ruta de un tenant con un alias que todavía sirve otra web (p. ej. el hosting del panel con el WordPress antiguo) se pone delante de esa ruta y no al final, donde quedaba tapada; las redirecciones siguen delante.</li>
                <li>Bloqueos de Cloudflare (Ajustes → Bloqueos de Cloudflare): cada sitio se trata como una unidad. Al bloquearse <code>ejemplo.com</code> se quitaba el proxy solo a ese nombre y <code>www.ejemplo.com</code>, que redirige a él, seguía en Cloudflare: el visitante volvía a la IP bloqueada. Ahora dominio y www pasan juntos a conexión directa y vuelven juntos al proxy cuando todas las IPs del sitio están estables. Las demás redirecciones que conservan la ruta (p. ej. <code>ejemplo.musedock.com</code> → <code>ejemplo.com</code>, se comprueban de verdad en cada inventario) van en un solo sentido: si se bloquea el destino, el origen también pasa a directo; si solo se bloquea el origen, el destino no se toca.</li>
                <li>Caché HTML del blog sin prefijo (las entradas en <code>/slug</code>, como musedock.com o cualquier sitio con ese formato): <code>/blog</code> y <code>/en/blog</code> se guardaban como página normal y no se borraban al publicar una entrada (desde el panel o por MCP), así que la entrada nueva no salía en el listado hasta que la copia caducaba. Ahora se marcan como listado del blog y se refrescan al momento; borradas las 21 copias mal marcadas.</li>
                <li>Search Console ya no aparece duplicado en el menú: solo en Módulos (se quitó el acceso directo de Ajustes).</li>
                <li>Vaciado automático de la papelera (TRASH_RETENTION_DAYS, 30 días) y limpieza de revisiones antiguas: usaban SQL solo de MySQL (DATE_SUB, DATE_FORMAT, comillas invertidas) y nunca habían funcionado en PostgreSQL. Primera pasada: 3 elementos de la papelera y 101 revisiones antiguas eliminados (se conservan las 5 últimas, una por mes del último año y una por año de los últimos 3).</li>
                <li>Changelog de los tenants puesto al día (v2.22.0 a v2.26.1), solo con lo que les afecta.</li>
                <li>Seguridad del instalador: dejaba <code>public/install/install.log</code> descargable desde la web y lo volvía a crear en cada visita a /install/ aunque el CMS ya estuviera instalado (escribía antes de comprobarlo). Ahora el log va a <code>storage/logs/install.log</code>, con el CMS instalado no se escribe nada, los restos en public/ se borran solos, la descarga del log tras un fallo pasa por el instalador y <code>.htaccess</code> bloquea los .log.</li>
            </ul>
        </div></div>

        <!-- v2.26.1 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.26.1 — Arreglos: comentarios, tareas programadas y etiquetas del panel</h5></div><div class="card-body">
            <p class="text-muted">19 de octubre de 2026</p>
            <ul class="mb-0">
                <li>La lista de comentarios del blog (superadmin y tenants) daba error 500 en cuanto había comentarios: las fechas llegan como DateTime y la vista las convertía con (string).</li>
                <li>Tareas programadas: la duración se guardaba con decimales en una columna de enteros y PostgreSQL la rechazaba; cada tarea (envío del newsletter, agregador de noticias…) fallaba al anotar su resultado y se quedaba como «en ejecución». La columna admite ya decimales.</li>
                <li>Etiquetas (badge) informativas y de aviso del panel con fondo suave y texto oscuro del mismo tono, en vez de letra negra sobre turquesa o amarillo fuerte.</li>
            </ul>
        </div></div>

        <!-- v2.26.0 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.26.0 — Lista de espera del alta, SEO entre dominio y alias más claro, y guardar sin romper enlaces</h5></div><div class="card-body">
            <p class="text-muted">18 de octubre de 2026</p>
            <h6 class="text-primary"><i class="bi bi-hourglass-split me-1"></i> Lista de espera del alta</h6>
            <ul class="mb-3">
                <li>Con el alta de sitios cerrada, <code>/register</code> muestra una <strong>lista de espera</strong> (nombre, email y consentimiento, con doble confirmación) en vez del formulario desactivado; el botón de la página del CMS pasa a «Avísame cuando abra». Al abrir el alta todo vuelve solo.</li>
                <li>Correo de confirmación y página de «confirmado» propios de la lista de espera («te avisaremos en cuanto abra el alta»).</li>
                <li>Baja del newsletter en dos pasos: abrir el enlace del correo solo pregunta («¿Darte de baja?» / «¿Salir de la lista de espera?») y la baja se hace al pulsar el botón; un clic sin querer o el antivirus del correo ya no dan de baja a nadie.</li>
                <li>Nuevo tipo en <strong>Ajustes → Avisos</strong>: «Lista de espera», cuando alguien se apunta y confirma su email.</li>
                <li>Newsletter: etiqueta «Lista de espera» y filtro por origen en el listado; las campañas eligen destinatarios (todos, solo la lista de espera o solo el newsletter).</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-signpost-split me-1"></i> Search Console: mover el SEO entre dominio y alias</h6>
            <ul class="mb-3">
                <li>Cada nombre indica si es subdominio de la plataforma o dominio propio y su tráfico en Google, con «★ más tráfico»; los botones masivos dicen la columna de destino y el diálogo lista cada «origen → destino».</li>
                <li>Mandar el SEO hacia el nombre con menos tráfico exige una confirmación extra; las redirecciones ya activas en ese sentido salen en rojo.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-wrench me-1"></i> Arreglos</h6>
            <ul class="mb-0">
                <li>Guardar una entrada ya no cambia su URL: se conserva el prefijo que tenía (antes el superadmin ponía «blog» y daba 404) y no se borran los slugs traducidos (antes /en/… daba 404).</li>
                <li>Portada del tema musedock: precios de dominios actualizados.</li>
                <li>Rendimiento: una sola conexión a la base de datos por petición (la caché HTML, la redirección www y la CSP abrían cada una la suya; cada conexión cuesta ~28 ms de autenticación).</li>
            </ul>
        </div></div>

        <!-- v2.25.0 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.25.0 — Avisos centralizados en español e inglés</h5></div><div class="card-body">
            <p class="text-muted">17 de octubre de 2026</p>
            <h6 class="text-primary"><i class="bi bi-bell me-1"></i> Ajustes → Avisos</h6>
            <ul class="mb-3">
                <li>Nueva pantalla <strong>Ajustes → Avisos</strong>: un solo sitio para decidir quién recibe los avisos de la plataforma y en qué idioma. Destinatarios propios con su idioma (español o inglés), cada tipo de aviso se puede silenciar o enviar solo a algunos, botón de prueba por tipo y registro de los últimos envíos (90 días).</li>
                <li>Sin destinatarios propios, los avisos van a los superadmins, cada uno en el idioma elegido en <strong>Mi perfil → Idioma de los avisos</strong>.</li>
                <li>Pasan por aquí: bloqueos de Cloudflare, caducidad de dominios, caídas de SEO y ataques de fuerza bruta (antes solo al superadmin root). Los módulos y plugins pueden registrar sus propios tipos con <code>NotificationCenter::register()</code>.</li>
                <li>El campo «Enviar los avisos a» de Bloqueos Cloudflare se sustituye por esta pantalla; las direcciones que tuviera se importan solas.</li>
                <li>Los correos a clientes y usuarios (activaciones, contraseñas, pedidos) no cambian.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-wrench me-1"></i> Arreglos</h6>
            <ul class="mb-0">
                <li>Bloqueos Cloudflare: la sonda ya no confunde una web colgada detrás de Cloudflare con una IP bloqueada (basta con completar la conexión cifrada).</li>
                <li>Bloqueos Cloudflare: los dominios de la lista se abren en una pestaña nueva.</li>
                <li>Alerta de fuerza bruta: el email objetivo y las IPs se escapan en el HTML del correo.</li>
            </ul>
            <h6 class="text-primary mt-3"><i class="bi bi-journal-richtext me-1"></i> Blog y guías</h6>
            <ul class="mb-0">
                <li>Entradas del blog: los «Posts relacionados» ya no mezclan guías (enlazaban mal, sin <code>/docs/</code>); nuevo bloque <strong>Guías relacionadas</strong> sin imagen, con enlaces a <code>/docs/…</code> o <code>/en/docs/…</code> según el idioma.</li>
                <li>Categorías y etiquetas de guías: miga de pan como en las docs (Docs / Producto / Sección), imagen, título y «Leer más» enlazan a la guía, y portada por producto (MuseDock CMS, Panel o Portal) cuando la guía no tiene imagen.</li>
                <li>Enlaces dentro del texto de las entradas en azul suave (antes salían en negro) y separación entre imagen y texto en los relacionados.</li>
                <li>Nueva opción por entrada <strong>Mostrar el número de visitas</strong>, desactivada por defecto: las entradas ya no enseñan «N Vistas» salvo que se active en cada una.</li>
            </ul>
        </div></div>

        <!-- v2.24.0 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.24.0 — Conmutación automática ante bloqueos de Cloudflare, visitantes únicos y cargas</h5></div><div class="card-body">
            <p class="text-muted">17 de octubre de 2026</p>
            <h6 class="text-primary"><i class="bi bi-shield-exclamation me-1"></i> Bloqueos de Cloudflare (LaLiga y caídas)</h6>
            <ul class="mb-3">
                <li>Nueva pantalla <strong>Ajustes → Bloqueos Cloudflare</strong>, de serie en el núcleo (no es un módulo). Unas <strong>sondas</strong> en conexiones reales (p. ej. una máquina en España con dos operadoras) prueban cada minuto si llegan a las IPs de Cloudflare de los dominios del CMS. Si una IP deja de responder y el servidor responde directo con certificado válido, se quita la nube naranja solo de los dominios afectados; cuando la IP lleva un rato estable, se vuelve a poner.</li>
                <li>Reglas: solo toca lo que tenía el proxy; al volver, solo si el registro sigue como lo dejó (los cambios manuales se respetan); sin sondas no cambia nada; modos Apagado / Simulación / Automático; aviso por correo de cada paso. No es un escudo: ir sin proxy expone la IP del servidor, por eso dura lo que dura el bloqueo.</li>
                <li>Las sondas resuelven el DNS desde su país: Cloudflare da IPs distintas según dónde se pregunte (en España, 188.114.96.5/.97.5 en vez de .2/.3), y se vigilan todas antes de volver a poner el proxy.</li>
                <li>Configuración original editable por dominio (con contraseña) y consciente del bloqueo: pasar a «con proxy» durante un bloqueo lo deja pendiente hasta que acabe.</li>
                <li>Inicio y fin de cada bloqueo por IP (por operadora), horas en hora local y UTC, estado en directo, registro y botón para vaciarlo.</li>
                <li>API de sondas <code>/api/v1/edge-guard/{targets,report}</code> con token propio (solo se guarda su huella; no da acceso a nada más) y cliente de sonda descargable (Python 3 + curl, sin datos de la instalación). Guías públicas: <a href="/docs/escudo-bloqueos-cloudflare">bloqueos de Cloudflare</a> y <a href="/docs/conectar-sonda-cms-wireguard">conectar la sonda por WireGuard</a>.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-people me-1"></i> Visitantes únicos y cargas de página</h6>
            <ul class="mb-3">
                <li>Analytics, Search Console (tarjeta de visitas del CMS), listado de páginas y listados del blog muestran <strong>visitantes únicos</strong> (personas distintas por día) y <strong>cargas de página</strong> (incluidas recargas), con un botón (i) que explica la diferencia.</li>
                <li>El contador de vistas de cada entrada ya no suma robots.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-wrench me-1"></i> Arreglos</h6>
            <ul class="mb-0">
                <li>Entradas traducidas (<code>/en/…</code>): el título SEO, la meta descripción y og:title salen en el idioma de la traducción.</li>
                <li>Iconos del tema musedock con sintaxis de Font Awesome 5 (<code>far</code>/<code>fas</code>/<code>fab</code>) que salían como cuadrados en el blog y el panel de clientes.</li>
                <li>Avisos (<code>.alert</code>) del panel de administración con fondo, borde de color y separación (la hoja base no los traía).</li>
            </ul>
        </div></div>

        <!-- v2.23.0 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.23.0 — Search Console completo, caché HTML segura, URLs por idioma y cuentas DNS</h5></div><div class="card-body">
            <p class="text-muted">16 de octubre de 2026</p>
            <h6 class="text-primary"><i class="bi bi-robot me-1"></i> Web Analytics: visitas reales y robots</h6>
            <ul class="mb-3">
                <li>El panel <code>/musedock/analytics</code> cuenta solo <strong>visitas reales</strong> (personas). Los robots se guardan igual, con su tipo, y se enseñan aparte en «Tráfico de robots»: IA (entrenamiento y asistentes), buscadores, herramientas SEO, redes sociales, monitorización, scripts (curl, python…) y navegadores sospechosos.</li>
                <li><strong>RGPD</strong>: el registro de visitas desde el servidor ya no asume consentimiento: solo se guarda (y solo se crea la cookie de visitante) si el visitante aceptó el banner con la analítica activada, igual que el endpoint de seguimiento. Las cifras de visitas pasan a ser las de quienes aceptan.</li>
                <li>Los escáneres que simulan un referrer desde <code>pages.dev</code>/<code>workers.dev</code> se marcan como robot, las visitas que llegan desde el propio sitio cuentan como navegación interna, los visitantes únicos se cuentan por día sin cookies y las rutas de escaneo codificadas (<code>/%2eenv</code>) no se registran.</li>
                <li>Detección por user-agent (<code>BotClassifier</code>); un robot que se hace pasar por un navegador completo no se distingue. Las visitas ya guardadas se reclasificaron (631.611 de 1,39 millones eran de robots). Hasta ahora los robots declarados (Googlebot, GPTBot…) se descartaban al guardar, así que su histórico empieza desde hoy.</li>
            </ul>
            <h6 class="text-primary"><i class="bi bi-graph-up-arrow me-1"></i> Search Console</h6>
            <ul class="mb-3">
                <li>Descarga automática de datos de Google (clics, impresiones, CTR y posición; sitio, países, dispositivos, páginas y consultas) cada ~12 h, con el cron cada 5 minutos. Informe por dominio con comparación frente al periodo anterior, gráfico, periodos de 7 a 365 días, tablas ordenables, enlaces reales en las páginas y un botón «¿Qué significan los datos?».</li>
                <li><strong>Detector de oportunidades SEO</strong>: CTR bajo para su posición, a punto de despegar, lejos con demanda, caídas y ascensos, con una frase de qué hacer. Reglas fijas, sin IA.</li>
                <li><strong>Autorización por el master</strong>: el superadmin autoriza (con contraseña) dominios de clientes para que los lea la cuenta de la plataforma; el cliente ve su SEO sin configurar nada. Retirar la autorización borra los datos.</li>
                <li><strong>Subdominios por tenant</strong>: cada subdominio tiene su propiedad con datos exactos (filtro de página sobre el dominio) y cada tenant solo ve la suya. En la tabla van plegados bajo su dominio.</li>
                <li><strong>Alias de dominio</strong> del Domain Manager en su propia tarjeta, con «Dar de alta en SEO» y «Dar de alta todos» (cola en el servidor: progreso en vivo, parar/reanudar, reintentos espaciados para el TXT y continúa aunque cierres la página).</li>
                <li><strong>Dar de baja sin borrar datos</strong> (con contraseña) y reactivar.</li>
                <li><strong>Caducidad de dominios</strong>: vigilancia diaria por RDAP/whois de los dominios propios y sus alias, con avisos por correo a los 60, 30, 15 y 7 días y cuando están caducados, en redención o sin registrar.</li>
                <li><strong>Mover el SEO entre un dominio y su alias</strong>: redirección 301 que conserva la ruta, en los dos sentidos, uno a uno o varios a la vez, con contraseña. Se inserta al principio de las rutas de Caddy (antes del comodín), se verifica con una petición real y se deshace sola si falla. No toca DNS ni Google, y no borra nada.</li>
                <li>Buscador en cada tarjeta y orden por columna en todas las tablas. Documentación pública actualizada (es/en).</li>
                <li><strong>Avisar a los buscadores</strong>: enviar el sitemap a Google (a mano, al dar de alta un dominio y al mover el SEO), inspeccionar una URL (¿indexada?, último rastreo, canonical elegido por Google) e <strong>IndexNow</strong> automático para Bing y Yandex con lo nuevo o modificado.</li>
                <li><strong>Detector de oportunidades 2.0</strong>: agrupa las variantes de una misma URL (www, #ancla, utm_*), excluye páginas legales, clasifica los avisos en prioridad alta, media o exploración, detecta páginas que compiten por la misma búsqueda y propone mejoras de título, descripción y enlaces internos por reglas. «Esta semana merece tu tiempo» resume lo de más impacto de todos los dominios.</li>
                <li><strong>Búsquedas parecidas a tu marca</strong>: detecta consultas que se escriben casi como tu marca sin serlo (otra empresa o un error de escritura), las separa por su CTR frente al de tu marca y te deja etiquetarlas; las coincidencias inesperadas ya no cuentan como pérdida propia. Cada prioridad explica por qué se asignó.</li>
                <li><strong>Seguimiento de optimizaciones</strong>: registras qué cambiaste en una página y cuándo, y el módulo compara 28 días antes con 28 días después (y con el sitio entero) con un veredicto prudente. El plan semanal se guarda en la base de datos y las prioridades se calculan en segundo plano, no en cada carga.</li>
                <li><strong>Prioridades más fiables</strong>: «Esta semana merece tu tiempo» ordena por impacto estimado × confianza × objetivo del dominio (tráfico, captar clientes, reputación editorial o difusión cultural), con plan semanal marcable y copiable. Las páginas de ediciones pasadas pasan a «Archivo» y la edición vigente sube de prioridad.</li>
                <li><strong>Seguridad y rendimiento</strong>: los sondeos de escáneres a rutas sensibles (<code>/.env</code>, <code>/.git/</code>, <code>/config/secrets/…</code>, <code>*.tfvars</code>, <code>wp-login.php</code>…) reciben un 404 inmediato antes de cargar el framework (de ~1 s y una página completa a ~0,2 s y 9 bytes). La caché de menús de módulos se invalida al instalar, activar, desactivar o actualizar un módulo.</li>
                <li><strong>Rendimiento</strong>: el registro de menús de los módulos hacía ~40 UPDATE por segundo en cada petición; ahora se registra una vez por hora.</li>
                <li><strong>Exportar a CSV</strong> (tabla de dominios y cada tabla del informe), <strong>contenido del CMS en el informe</strong> (cada URL con su título y enlace «Editar») y <strong>aviso por correo de caídas de SEO</strong>.</li>
                <li><strong>Descargar datos ahora</strong> como cola con barra de progreso y parar, y cuidado del servidor: espera si hay mucha carga de CPU, pausa entre dominios, prioridad baja y memoria limitada.</li>
            </ul>
            <h6 class="text-success"><i class="bi bi-speedometer2 me-1"></i> Rendimiento, caché y URLs por idioma</h6>
            <ul class="mb-3">
                <li><strong>Caché HTML reactivada de forma segura</strong> en todos los sitios: solo se sirve y se guarda para visitantes anónimos. Cualquier sesión con admin, usuario, cliente, carrito o avisos pendientes recibe la página generada al momento, con <code>no-store</code>. Las URLs con parámetros (<code>?page=2</code>, <code>?q=…</code>) no se cachean, salvo los de campañas (<code>utm_*</code>, <code>gclid</code>…). Respuesta del servidor de ~1,8 s a ~0,2 s. Las visitas servidas desde caché se registran en la analítica y en el contador de las entradas del blog después de entregar la página (antes no contaban), sin añadir espera. Una copia por dirección (<code>ejemplo.es</code>, <code>www.ejemplo.es</code>, alias…): servir la copia de un host en otro cargaba las fuentes de iconos desde otro dominio, el navegador las bloqueaba por CORS y salían cuadraditos.</li>
                <li><strong>Sliders</strong>: imágenes en WebP (variante nueva de 1600 px para los de ancho completo), Swiper cargado una sola vez por página aunque haya varios sliders, y espacio reservado antes de arrancar para que la página no salte. En un sitio de producción la portada ha pasado de 2,7 MB a 1,1 MB y los saltos (CLS) de 0,50 a 0,04.</li>
                <li><strong>Media Manager 1.1.0</strong>: las variantes WebP que faltan (imágenes importadas o anteriores) se generan automáticamente la primera vez que se piden; un PNG de 847 KB pasa a 80 KB. Los logos del Media Manager usan su variante WebP.</li>
                <li><strong>URL propia para cada idioma</strong>: el idioma por defecto en la URL limpia y las traducciones con prefijo y slug traducido (<code>/en/docs/search-console-guide</code>). Cada URL muestra siempre un solo idioma; <code>hreflang</code> y canonical apuntan a las URLs nuevas.</li>
                <li>Redirecciones 301 desde <code>?lang=xx</code>, desde el slug sin traducir y desde <code>/es/</code>. <code>/en/</code> solo existe para contenidos traducidos (sin copias duplicadas). Si el visitante eligió otro idioma, se le lleva a su versión.</li>
                <li><strong>Panel de clientes rediseñado</strong> (<code>/customer</code>): barra lateral clara con acceso rápido, cabecera con «Nuevo +» y menú de cuenta, tarjetas redondeadas, y un inicio con bienvenida, cifras en bloques de color, accesos rápidos, sitios y dominios. Barra lateral con «Mis sitios» (las webs, con subdominio de la plataforma o dominio propio; hijo: Administradores) y «Mis dominios» (los nombres registrados o transferidos; hijo: Contactos), cada una con su página. El login entra directo al panel, sin ventana intermedia, y tiene un botón para ver la contraseña. Los colores siguen el tema elegido en Ajustes de Cloud, y las acciones y la lógica no cambian.</li>
                <li><strong>Prefijos de URL</strong>: el sitio principal ignoraba su configuración y ponía <code>/p/</code> en las páginas y <code>/blog/</code> en las entradas aunque los tuviera vacíos. El enlace «Ver página» llevaba a <code>/p/precios</code>, que daba 404. Ahora se respeta la configuración, y las URLs antiguas con un prefijo equivocado redirigen con 301 a la buena. Las páginas van sin prefijo por defecto en las instalaciones nuevas.</li>
                <li><strong>Listados del superadmin</strong>: entradas y páginas muestran 25 por página por defecto (sin la opción de 10). Las páginas tienen columna de <strong>Vistas</strong> ordenable, con visitas de personas según la analítica del sitio, que también cuenta las servidas desde caché. Fuera la píldora gris vacía de «comentarios desactivados».</li>
                <li><strong>Una sola dirección por sitio</strong>: <code>www.&lt;dominio&gt;</code> redirige con 301 a <code>&lt;dominio&gt;</code> (conservando ruta y parámetros) en todos los tenants y alias. Antes respondían igual con y sin www: Google veía dos copias de cada página y la caché guardaba dos. Solo GET/HEAD, para no perder formularios enviados.</li>
                <li><strong>Sitemap</strong>: los posts y docs salen con su URL real (los docs aparecían como <code>/blog/…</code>), con las versiones traducidas y sus enlaces <code>xhtml:link</code>.</li>
                <li><strong>Fail2Ban para el CMS</strong>: los logins fallidos (superadmin, admins de tenant, clientes y códigos 2FA) y los sondeos de escáneres (<code>/.env</code>, <code>/.git</code>, <code>*.php</code> sueltos…) se anotan en <code>storage/logs/security-events.log</code> con la IP real ya validada, sin emails ni contraseñas. Nunca se anotan IPs de Cloudflare, privadas ni de loopback, y no se pueden inyectar líneas falsas. El panel (1.0.364) las convierte en bloqueos en el cortafuegos y en Caddy, también detrás de Cloudflare. Las imágenes de antiguos WordPress (<code>/wp-content/uploads/</code>) dan 404 pero no cuentan, para no banear a lectores de páginas viejas.</li>
            </ul>
            <h6 class="text-info"><i class="bi bi-cloud me-1"></i> Cuentas DNS y diálogos</h6>
            <ul class="mb-3">
                <li>Registro único de <strong>cuentas DNS</strong> en el core (Ajustes → Cuentas DNS): un solo sitio, cifrado, para los tokens de Cloudflare y otros proveedores, que usan el Domain Manager, Cloud y Search Console.</li>
                <li>Los diálogos de confirmación del navegador se sustituyen por ventanas propias (con contraseña en las acciones delicadas).</li>
                <li>Analytics del superadmin con caché de 10 minutos, calentada por el cron.</li>
            </ul>
            <h6 class="text-warning"><i class="bi bi-wrench me-1"></i> Domain Manager y servidor</h6>
            <ul class="mb-0">
                <li>No se puede borrar un sitio que tiene alias, ni un sitio o alias implicado en una redirección activa: se quitan antes. Evita perder un dominio por error.</li>
                <li><code>repair-caddy-routes</code> repone las redirecciones sobre hosts de tenants al principio de la lista de rutas (antes iban al final y no se aplicaban).</li>
                <li>Corregidos varios fallos de la primera versión: <code>gsc_query_daily.page</code> no admitía nulos, importaciones que faltaban en un controlador y pruebas que dependían de qué dominios estuvieran ya dados de alta.</li>
            </ul>
        </div></div>

        <!-- v2.22.0 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.22.0 — Search Console y rendimiento</h5></div><div class="card-body">
            <p class="text-muted">15 de octubre de 2026</p>
            <h6 class="text-primary"><i class="bi bi-graph-up-arrow me-1"></i> Nuevo módulo Search Console</h6>
            <ul class="mb-3">
                <li>Conexión con Google mediante cuenta de servicio, guardada cifrada. No se vuelve a mostrar y no requiere librerías nuevas.</li>
                <li>Vista agrupada del SEO de los dominios propios, con filtros por dominio, color y estado y suma de lo filtrado. Accesible desde Tenants y Domain Manager.</li>
                <li>Los dominios de clientes son privados. Cada cliente conecta su propia cuenta de Google desde su panel y la cuenta de la plataforma nunca lee sus datos. Si un dominio pasa a ser de cliente, se borra lo que la plataforma tuviera de él.</li>
                <li>Alta automática de dominios en Search Console: verificación por TXT en Cloudflare y alta de la propiedad, sin cambiar los propietarios actuales.</li>
                <li>«Otros dominios de Search Console»: los dominios de tu cuenta que no son ningún sitio del CMS, visibles solo para el superadmin.</li>
                <li>Permisos nuevos: «Ver Search Console» y «Gestionar Search Console».</li>
            </ul>
            <h6 class="text-success"><i class="bi bi-speedometer2 me-1"></i> Rendimiento y accesibilidad (PageSpeed)</h6>
            <ul class="mb-3">
                <li>Tema de musedock.com: CSS depurado y minificado, imágenes en WebP al tamaño mostrado y carga diferida del slider. Contraste y orden de títulos corregidos: accesibilidad 100.</li>
                <li>Tema de los tenants:
                    <ul>
                        <li>imagen destacada del blog en WebP con prioridad alta y <code>srcset</code> en las demás;</li>
                        <li>fuentes de Google sin bloquear la carga;</li>
                        <li>Modernizr retirado;</li>
                        <li>Swiper solo cuando hay un carrusel.</li>
                    </ul>
                    En un sitio de producción, PageSpeed en móvil ha pasado de 49 a 84.</li>
                <li>Logos de todos los tenants en WebP al doble de la altura mostrada: en un sitio de producción han pasado de 282 KB a 22 KB.</li>
                <li>Versiones de CSS por fecha del fichero (antes cambiaban en cada carga e impedían la caché) y botones de cookies con contraste suficiente.</li>
            </ul>
            <h6 class="text-info"><i class="bi bi-translate me-1"></i> SEO multi-idioma</h6>
            <ul class="mb-3">
                <li>Los artículos y docs con traducción publican <code>hreflang</code> (es, en, x-default), canonical propio para cada idioma y <code>&lt;html lang&gt;</code> con el idioma real.</li>
                <li>La plantilla de documentación muestra la traducción: título, contenido, SEO y menú lateral, con los textos de la interfaz en el idioma de la página.</li>
                <li>El selector de idioma recuerda la elección en una cookie.</li>
                <li>Primer documento bilingüe: «Search Console: el SEO de todos tus dominios».</li>
            </ul>
            <h6 class="text-warning"><i class="bi bi-wrench me-1"></i> Correcciones</h6>
            <ul class="mb-0">
                <li>Caché HTML por idioma: solo guarda la versión en el idioma por defecto y no la sirve a quien pide otro idioma (antes podía servir una página en el idioma equivocado).</li>
                <li>Política de seguridad (CSP) en dominios alias: buscaba una columna que no existía, así que los scripts externos del <code>custom.js</code> se bloqueaban al entrar por un alias.</li>
            </ul>
        </div></div>

        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">Mejoras de gestión de tenants — 11 de octubre de 2026</h5></div><div class="card-body"><ul>
            <li>Búsqueda por nombre o dominio, filtro de dominios propios y subdominios del CMS, columnas ordenables y paginación de 100 por defecto.</li>
            <li>Tarjeta para identificar dominios de clientes, paleta de colores por tenant y filtros de clasificación y color.</li>
            <li>Selección por filas y acciones masivas para color, clasificación de cliente e instalación o activación de plugins compartidos, con confirmación y resumen de resultados.</li>
            <li>Acceso a la web en una pestaña nueva, mejoras visuales de edición y almacenamiento y gestión de plugins compartidos por dominio.</li>
        </ul></div></div>
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">Sitemaps automáticos — 17 de octubre de 2026</h5></div><div class="card-body"><ul>
            <li>Actualización del sitemap al guardar artículos o páginas, tanto desde MCP como desde el editor.</li>
            <li>Control central por dominio cada ocho horas: solo se avisa a Google si cambian las URL públicas, sus fechas reales o imágenes.</li>
            <li>Sin reenvíos para sitios sin novedades; errores conservados para reintento y estado visible en Search Console del CMS principal.</li>
        </ul></div></div>
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">Taxonomías editoriales por MCP — 17 de octubre de 2026</h5></div><div class="card-body"><ul>
            <li>Aprobación automática independiente de categorías y etiquetas, sin reconectar OAuth.</li>
            <li>Creación y actualización por nombres en la misma operación del artículo, conservando las asignaciones existentes por defecto.</li>
            <li>Reutilización de términos por mayúsculas y acentos, equivalencias configurables y políticas por sitio con límites y listas permitidas.</li>
            <li>Resultados verificables con términos asignados y auditoría, sin regenerar imágenes al editar solo taxonomías.</li>
        </ul></div></div>
        <!-- v2.21.0 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.21.0 — Editor completo por MCP</h5></div><div class="card-body">
            <p class="text-muted">11 de octubre de 2026</p>
            <ul><li>Editor de artículos con visibilidad, imágenes, plantilla, SEO y opciones de publicación.</li>
            <li>Publicación y programación reales, con permiso específico. Los artículos programados permanecen en borrador hasta su fecha.</li>
            <li>Categorías, etiquetas, comentarios, traducciones e imágenes desde conexiones autorizadas.</li>
            <li>Aprobación desde MCP opcional, desactivada por defecto y limitada a las solicitudes del propio cliente.</li>
            <li>Información de cada conexión en un modal; los plugins inactivos no aparecen como pestañas.</li>
            <li>Nombre actualizado a (MCP) Conexiones IA. Protección de artículos privados y con contraseña, sin caché pública.</li></ul>
        </div></div>

        <!-- v2.20.0 -->
        <div class="card mb-4"><div class="card-header"><h5 class="mb-0">v2.20.0 — MCP autónomo del CMS</h5></div><div class="card-body">
            <p class="text-muted">11 de octubre de 2026</p>
            <ul><li>Conexiones OAuth independientes para dominio principal, tenants y plugins editoriales, sin dependencias de MuseDock Panel.</li>
            <li>Clientes manuales, PKCE S256, tokens vinculados al recurso, revocación y permisos explícitos.</li>
            <li>Lectura y solicitudes de borradores con aprobación privada, caducidad y comprobación de cambios.</li>
            <li>Cross Publisher: copias en borrador entre sitios propios autorizados. News Aggregator: conversión a borrador sin llamadas de IA.</li>
            <li>Aislamiento de posts REST por grupo y revalidación de trabajos API al ejecutar Cross Publisher.</li>
            <li>Conexión directa desactivada por defecto. Túnel y publicación por MCP no incluidos.</li></ul>
        </div></div>

        <!-- v2.19.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.19.0</h5>
                <span class="badge bg-secondary">Anterior</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 28 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-book me-1"></i> Sistema de Documentacion (Docs)</h6>
                <ul class="mb-3">
                    <li><strong>Navegacion por producto:</strong> la documentacion se separa por CMS, Panel y Portal con sidebar independiente por producto</li>
                    <li><strong>Slug y rutas docs:</strong> corregida la resolucion de slugs en <code>/docs/{slug}</code> para evitar 404 en articulos existentes</li>
                    <li><strong>Migas de pan mejoradas:</strong> breadcrumbs clicables en todos los niveles, sin prefijo innecesario, y resaltado visual del producto activo</li>
                    <li><strong>Entrada al producto:</strong> al abrir una card de docs se redirige al primer articulo de la seccion (priorizando "Getting Started/Presentacion" cuando existe)</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-envelope me-1"></i> Email, Formularios y Newsletter</h6>
                <ul class="mb-3">
                    <li><strong>SMTP centralizado:</strong> formularios publicos migrados para enviar usando el mailer SMTP del sistema (ya no dependen de <code>mail()</code>)</li>
                    <li><strong>Ajustes de email:</strong> nueva gestion desde <code>/musedock/settings/email</code> para driver, host, puerto, cifrado y remitente</li>
                    <li><strong>Modelo global/tenant:</strong> soporte para usar SMTP global por defecto y permitir override por tenant cuando se habilita</li>
                    <li><strong>Newsletter con doble opt-in:</strong> alta con confirmacion por email antes de activar la suscripcion (cumplimiento RGPD)</li>
                    <li><strong>Seguridad anti abuso:</strong> suscripcion no confirmada no entra en lista activa ni recibe envios de campanas</li>
                </ul>

                <h6 class="text-warning"><i class="bi bi-shield-check me-1"></i> Estabilidad y Permisos</h6>
                <ul class="mb-0">
                    <li><strong>PostgreSQL fix:</strong> corregidas consultas SQL en Custom Forms para compatibilidad completa (eliminando sintaxis no valida)</li>
                    <li><strong>Errores 500 resueltos:</strong> arregladas pantallas de submissions y edicion de formularios en Custom Forms</li>
                    <li><strong>ACL de Newsletter:</strong> configurados permisos de acceso para evitar bloqueos por ruta sin permisos definidos</li>
                    <li><strong>Settings UI unificada:</strong> panel lateral derecho compartido en secciones de ajustes (General, Email, SEO, Lectura, Cookies, Storage, Avanzado, API Keys, Backups)</li>
                </ul>
            </div>
        </div>

        <!-- v2.18.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.18.0</h5>
                <span class="badge bg-secondary">Previous</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 27 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-hdd-network me-1"></i> DNS multi-proveedor</h6>
                <ul class="mb-3">
                    <li><strong>Nueva pantalla:</strong> <code>/musedock/plugins/caddy-domain-manager/dns-accounts</code> para guardar cuentas DNS no Cloudflare con credenciales cifradas</li>
                    <li><strong>Proveedores preparados:</strong> DigitalOcean, Route53, Hetzner, OVH, Vultr, Linode, Porkbun, Namecheap, Gandi, PowerDNS y RFC2136</li>
                    <li><strong>Aprovisionamiento automatico:</strong> creacion de registros <code>A</code> y <code>CNAME</code> para DigitalOcean, Hetzner, Vultr, Linode, Porkbun y PowerDNS cuando hay cuenta activa por defecto</li>
                    <li><strong>Por dominio:</strong> tenants, alias y redirecciones guardan su proveedor DNS sin modificar dominios existentes</li>
                </ul>

                <h6 class="text-warning"><i class="bi bi-cloud-fill me-1"></i> Compatibilidad Cloudflare</h6>
                <ul class="mb-3">
                    <li><strong>Sin ruptura:</strong> Cloudflare conserva su pantalla de cuentas, flujo de zonas, proxy, CNAMEs y Email Routing</li>
                    <li><strong>Selector seguro:</strong> el proveedor por defecto y el proveedor por hosting no cambian configuraciones anteriores</li>
                    <li><strong>Diagnostico claro:</strong> si un proveedor no tiene cuenta o no soporta creacion de registros en este release, el panel lo guarda y muestra el siguiente paso</li>
                </ul>

                <h6 class="text-info"><i class="bi bi-check2-circle me-1"></i> Validacion</h6>
                <ul class="mb-0">
                    <li><strong>Smoke tests:</strong> ampliada la cobertura para selector multi-provider, campos de credenciales y proveedores con provisioning automatico</li>
                    <li><strong>Version plugin:</strong> Caddy Domain Manager actualizado a <code>1.3.0</code></li>
                </ul>
            </div>
        </div>

        <!-- v2.17.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.17.0</h5>
                <span class="badge bg-secondary">Previous</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 21 de Abril de 2026</p>

                <h6 class="text-success"><i class="bi bi-check2-circle me-1"></i> Cierre de Fases (i18n)</h6>
                <ul class="mb-3">
                    <li><strong>Fase 0 cerrada:</strong> Infraestructura de traducciones (JSON + BD), migracion y editor de overrides en CMS principal</li>
                    <li><strong>Fase 1 cerrada:</strong> Modulo <code>Pages</code> (CMS + Tenant) traducido en vistas, JS/modales, revisiones, papelera, bulk edit y controladores</li>
                    <li><strong>Paridad validada:</strong> Claves <code>pages/common</code> sincronizadas en <code>lang/superadmin</code> y <code>lang/tenant</code> para <code>es/en</code></li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-translate me-1"></i> Motor de Traducciones con Overrides</h6>
                <ul class="mb-3">
                    <li><strong>Nuevo almacenamiento en base de datos:</strong> Tabla <code>translation_overrides</code> para personalizar textos sin editar archivos JSON</li>
                    <li><strong>Resolucion hibrida:</strong> El sistema ahora combina <em>JSON base + overrides BD por clave</em>. Solo las claves modificadas en BD reemplazan al JSON</li>
                    <li><strong>Fallback conservado:</strong> Si falta una clave en el idioma actual, sigue aplicando fallback a <code>es</code></li>
                    <li><strong>Migracion incluida:</strong> <code>2026_04_21_000001_create_translation_overrides_table</code></li>
                </ul>

                <h6 class="text-info"><i class="bi bi-sliders me-1"></i> Editor de Traducciones en CMS Principal</h6>
                <ul class="mb-3">
                    <li><strong>Nueva pantalla:</strong> <code>/musedock/languages/translations</code> con filtros por contexto, idioma y buscador por clave/texto</li>
                    <li><strong>Acciones por clave:</strong> Guardar override, restablecer a valor base, y visualizacion del estado (Base / Override activo)</li>
                    <li><strong>Ayuda en UI:</strong> Bloque <em>Como funciona</em> explicando el flujo de guardado, aplicacion y restauracion</li>
                </ul>

                <h6 class="text-warning"><i class="bi bi-diagram-3 me-1"></i> Overrides por Tenant desde Superadmin</h6>
                <ul class="mb-3">
                    <li><strong>Nuevo ambito:</strong> Selector Global o Tenant especifico en el editor</li>
                    <li><strong>Guardado por scope:</strong> Los overrides se registran con <code>tenant_id=0</code> (global) o <code>tenant_id=&gt;0</code> (tenant)</li>
                    <li><strong>Badge contextual:</strong> Indicador visual de ambito activo (Global / Tenant seleccionado)</li>
                </ul>

                <h6 class="text-secondary"><i class="bi bi-arrow-repeat me-1"></i> Ajustes de Idioma en Tenant</h6>
                <ul class="mb-0">
                    <li><strong>Ruta de cambio de idioma corregida:</strong> El switcher tenant ya usa <code>admin_path</code> dinamico y evita hardcode <code>/admin</code></li>
                    <li><strong>Redirect seguro:</strong> Fallback a <code>admin_url('dashboard')</code> si la redireccion no es valida</li>
                </ul>
            </div>
        </div>

        <!-- v2.16.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.16.0</h5>
                <span class="badge bg-secondary">Previous</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 12 de Abril de 2026</p>

                <h6 class="text-danger"><i class="bi bi-megaphone me-1"></i> Social Publisher (ex Instagram Gallery)</h6>
                <ul class="mb-3">
                    <li><strong>Renombrado:</strong> Modulo «Instagram Gallery» ahora se llama <strong>Social Publisher</strong>. URLs migradas de <code>/admin/instagram</code> y <code>/musedock/instagram</code> a <code>/admin/social-publisher</code> y <code>/musedock/social-publisher</code>. Los callbacks OAuth legacy (<code>/instagram/callback</code>) siguen funcionando porque son los registrados en Meta</li>
                    <li><strong>Migracion a la nueva API de Instagram:</strong> Adaptado a «Instagram API con inicio de sesion para empresas de Instagram» (la que sustituyo a la deprecada Basic Display API en dic-2024)</li>
                    <li><strong>Publicacion en Facebook:</strong> Nueva vinculacion de Pagina de Facebook a cada cuenta IG mediante OAuth separado (scopes <code>pages_show_list</code>, <code>pages_manage_posts</code>, <code>pages_read_engagement</code>). Los posts se publican en ambas redes a la vez si se marcan ambos checkboxes</li>
                    <li><strong>Caption inteligente:</strong> Si el post no tiene excerpt, se genera un teaser con los H2 del contenido (sin desvelar el cuerpo). Facebook recibe el link como campo aparte (preview automatico); Instagram lo lleva en texto plano con emoji</li>
                    <li><strong>Hashtags predefinidos por cuenta:</strong> Cada cuenta tiene su propio set de hashtags de marca. Al publicar, se combinan con los dinamicos (categorias + tags del post). Cap a 30 (limite IG) priorizando los preset</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-newspaper me-1"></i> Compartir posts del blog</h6>
                <ul class="mb-3">
                    <li><strong>Boton «Compartir» en listado de posts:</strong> Aparece en <code>/admin/blog/posts</code> y <code>/musedock/blog/posts</code> cuando el tenant tiene Social Publisher activo, hay conexion valida y el post tiene imagen destacada</li>
                    <li><strong>Modal SweetAlert2:</strong> Preview de imagen + selector de cuenta + checkboxes IG/FB + caption editable con contador 0/2200. Permite publicar en una red, otra o ambas</li>
                    <li><strong>Badges de tracking:</strong> IG (gradiente rosa) y FB (azul) junto al titulo del post si se publico en cada red, con link al permalink publicado</li>
                    <li><strong>URL correcta del tenant:</strong> Al publicar, el link del post usa el dominio real del tenant y su blog_url_prefix configurado (antes metia siempre <code>musedock.com/blog/</code>)</li>
                </ul>

                <h6 class="text-info"><i class="bi bi-diagram-3 me-1"></i> Superadmin y multi-tenant</h6>
                <ul class="mb-3">
                    <li><strong>Seccion Instagram en Domain Manager:</strong> Nueva seccion desplegable en <code>/musedock/domain-manager/{id}/edit</code> con tabla de cuentas conectadas del tenant (IG + Facebook) y link al panel del tenant para la gestion completa</li>
                    <li><strong>Panel superadmin propio:</strong> <code>/musedock/social-publisher</code> gestiona las cuentas del CMS principal (<code>tenant_id=NULL</code>), separado de las de cada tenant. Misma UI moderna que el panel del tenant</li>
                    <li><strong>Arquitectura DRY:</strong> El controller Superadmin hereda del Tenant y solo sobreescribe el scope (basePath + tenantId), reutilizando toda la logica OAuth/credenciales/hashtags/Facebook</li>
                    <li><strong>Modulo activo por defecto:</strong> Los nuevos tenants tienen Social Publisher activado de serie (id=8 en <code>default_modules</code>)</li>
                </ul>

                <h6 class="text-warning"><i class="bi bi-ui-radios me-1"></i> Blog mosaico y UX</h6>
                <ul class="mb-3">
                    <li><strong>Tarjeta hero con categorias:</strong> La card grande del layout mosaico del blog ahora muestra chips de categoria/tag encima del titulo, igual que las pequeñas</li>
                    <li><strong>Chips clicables:</strong> Las etiquetas del mosaico llevan al listado filtrado de esa categoria/tag. Color blanco forzado en <code>:link/:visited/:hover</code> para que el tema no rompa la estetica</li>
                    <li><strong>Fallback de categorias:</strong> Si un post no tiene categoria, se usan sus tags (hasta 2) como chips. Evita cards sin etiqueta</li>
                </ul>

                <h6 class="text-secondary"><i class="bi bi-list me-1"></i> Header y menu</h6>
                <ul class="mb-0">
                    <li><strong>Hamburguesa inteligente:</strong> El boton de menu movil deja de aparecer si el menu «nav» esta vacio. Implementado en todos los layouts del tema default</li>
                    <li><strong>Limpieza de menu lateral:</strong> Eliminado item duplicado «Instagram Gallery» del sidebar, sustituido por «Social Publisher»</li>
                </ul>
            </div>
        </div>

        <!-- v2.15.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.15.0</h5>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 12 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-chat-left-text me-1"></i> Blog Comments System</h6>
                <ul class="mb-3">
                    <li><strong>Comentarios publicos en frontend:</strong> Formulario completo en la plantilla default con nombre, email, web opcional y contenido</li>
                    <li><strong>Moderacion en panel:</strong> Nuevo modulo de comentarios para Superadmin y Tenant con filtros por estado, aprobar, marcar spam y eliminar</li>
                    <li><strong>Sidebar:</strong> Entrada <code>Comentarios</code> como hijo de <code>Blog</code> en ambos paneles</li>
                    <li><strong>Contador sincronizado:</strong> El <code>comment_count</code> del post se recalcula automaticamente al aprobar, mover a spam o eliminar</li>
                </ul>

                <h6 class="text-info"><i class="bi bi-bell me-1"></i> Notifications</h6>
                <ul class="mb-3">
                    <li><strong>Campana en header:</strong> Avisos de comentario pendiente visibles en dashboard</li>
                    <li><strong>Doble destino:</strong> Se notifica al panel principal (superadmins) y al panel del tenant propietario del post</li>
                    <li><strong>Tipo de notificacion:</strong> Nuevo evento <code>blog_comment_pending</code> con icono y color dedicados</li>
                </ul>

                <h6 class="text-warning"><i class="bi bi-shield-check me-1"></i> Anti-Spam & Moderation</h6>
                <ul class="mb-3">
                    <li><strong>Modo de aprobacion configurable:</strong> Manual, autoaprobar todos, o autoaprobar solo autores ya aprobados (por defecto recomendado)</li>
                    <li><strong>Ajustes en Lectura:</strong> Nueva seccion de comentarios en <code>/musedock/settings/reading</code> y tenant equivalente</li>
                    <li><strong>Heuristica de enlaces:</strong> Umbral configurable para marcar comentarios como spam</li>
                    <li><strong>CAPTCHA adaptativo:</strong> Se activa solo cuando hay picos de spam (toggle + umbral de 24h)</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-shield-lock me-1"></i> RGPD & Legal</h6>
                <ul class="mb-0">
                    <li><strong>Consentimiento explicito:</strong> Checkbox obligatorio en el formulario de comentario con enlaces dinamicos a Privacidad y Terminos</li>
                    <li><strong>Evidencia legal:</strong> Se registra en BD si acepto y la fecha/hora del consentimiento por comentario</li>
                    <li><strong>Auditoria en moderacion:</strong> Nueva columna RGPD en listados de comentarios</li>
                    <li><strong>Textos legales dinamicos:</strong> Privacidad y Terminos actualizados para incluir tratamiento de datos en comentarios y normas de uso</li>
                </ul>
            </div>
        </div>

        <!-- v2.14.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.14.0</h5>
                <span class="badge bg-secondary">Previous</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 6 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-shield-check me-1"></i> Legal Templates Engine</h6>
                <ul class="mb-3">
                    <li><strong>Datos legales en Settings:</strong> Nueva seccion completa con jurisdiccion (ES/EU/US/BR/MX/AR), tipo de titular (personal/autonomo/empresa), NIF/CIF, email legal, domicilio, datos registrales y autoridad de control</li>
                    <li><strong>Aviso Legal dinamico:</strong> Genera automaticamente con <code>@{{legal_name}}</code> vs <code>@{{site_name}}</code>, datos registrales condicionales, LSSI solo para ES, proteccion de consumidores</li>
                    <li><strong>Politica de Privacidad RGPD:</strong> Responsable del tratamiento, bases legales (art. 6), plazos de conservacion (art. 13.2.a), categorias de destinatarios, transferencias internacionales, derechos completos incl. limitacion y retirada del consentimiento</li>
                    <li><strong>Politica de Cookies condicional:</strong> Toggle <code>site_uses_analytics_cookies</code> — si inactivo, solo declara cookies tecnicas. Si activo, tabla completa de cookies GA con transferencias internacionales</li>
                    <li><strong>Terminos y Condiciones:</strong> Secciones condicionales para registro (<code>site_has_user_registration</code>) y pagos (<code>site_has_paid_services</code>) con derecho de desistimiento art. 103.m RDL 1/2007. Numeracion automatica via CSS counters</li>
                    <li><strong>Cadena de fallback:</strong> <code>legal_email</code> → <code>contact_email</code> → default. Datos legales independientes de contacto publico</li>
                    <li><strong>Multi-jurisdiccion:</strong> Labels adaptativos por pais (NIF/CNPJ/EIN/RFC), autoridad de control auto-completada (AEPD/ANPD/INAI/CNIL), LSSI solo para ES, LGPD para BR</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-book me-1"></i> Documentation System</h6>
                <ul class="mb-3">
                    <li><strong>Template de documentacion:</strong> <code>single-docs.blade.php</code> con sidebar de navegacion, Table of Contents auto-generado desde H2/H3, breadcrumbs, prev/next, scroll-spy</li>
                    <li><strong>post_type = docs:</strong> Selector "Documentacion" en el formulario de creacion. El prefix <code>/docs/</code> se asigna automaticamente</li>
                    <li><strong>URL preview dinamica:</strong> Al seleccionar tipo "Documentacion", la URL preview cambia de <code>/blog/</code> a <code>/docs/</code></li>
                    <li><strong>Code blocks:</strong> Boton "Copiar" automatico en todos los bloques de codigo, estilo dark con syntax highlighting</li>
                    <li><strong>Disponible para tenants:</strong> Cualquier tenant puede crear documentacion tecnica con su propio <code>/docs/</code></li>
                </ul>

                <h6 class="text-info"><i class="bi bi-palette me-1"></i> Frontend & UX</h6>
                <ul class="mb-3">
                    <li><strong>Header responsive mobile:</strong> Logo izquierda + hamburguesa derecha en todos los layouts (logo-above-left, play-bootstrap)</li>
                    <li><strong>Container responsive:</strong> Eliminado <code>width:450px</code> fijo en 480-767px, ahora fluido al 100%</li>
                    <li><strong>Categorias/tags en portada:</strong> Limitadas a 3 aleatorias por post en layouts newspaper, grid, etc. Una sola linea sin overflow</li>
                    <li><strong>Busqueda modal overlay:</strong> Lupa en header con opcion modal/pagina configurable en theme.json. Implementado en temas default y play-bootstrap</li>
                    <li><strong>Espaciado blog single:</strong> Titulo mas pegado al header, sidebar con separacion independiente, ajuste con/sin titulo oculto</li>
                    <li><strong>Paginas legales:</strong> Titulo H1 con subrayado de color del tema, <code>display:inline-block</code>, menos espacio header-contenido</li>
                    <li><strong>Candado SEO:</strong> Lock/unlock en secciones SEO y Twitter Cards para evitar autocomplete de Chrome. En blog posts y paginas, superadmin y tenant</li>
                </ul>

                <h6 class="text-warning"><i class="bi bi-pencil-square me-1"></i> Blog Post Editing</h6>
                <ul class="mb-3">
                    <li><strong>Prompt editorial:</strong> Prompt completo para generar articulos con diseño premium (hero, callouts, tablas, comparativas, pasos, takeaway) con estilos inline</li>
                </ul>
            </div>
        </div>

        <!-- v2.13.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.13.0</h5>
                <span class="badge bg-secondary">Previous</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 6 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Menus inteligentes y URLs limpias</h6>
                <ul class="mb-3">
                    <li><strong>Auto-sync menu links:</strong> Al cambiar prefijos de URL en Ajustes > Lectura, los links de los menus se actualizan automaticamente (PostgreSQL + MySQL)</li>
                    <li><strong>Homepage detection:</strong> Los menus detectan la pagina de inicio y enlazan a <code>/</code> en vez del slug. Redirect 301 al acceder al slug directo de la homepage</li>
                    <li><strong>Sin prefijo por defecto:</strong> Los nuevos tenants se crean sin prefijo <code>/p/</code> — URLs limpias tipo <code>/nosotros</code></li>
                    <li><strong>Redirect 301 legacy WordPress:</strong> URLs tipo <code>/index.php/2026/01/25/slug</code>, <code>/index.php/tag/slug</code> y <code>/index.php/category/slug</code> redirigen a la URL actual correcta</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Diseño admin unificado</h6>
                <ul class="mb-3">
                    <li><strong>Cabecera estandar:</strong> Nuevo patron de diseño para todas las paginas admin — icono degradado 48x48 + titulo bold + subtitulo + stat-badges</li>
                    <li><strong>Aplicado a:</strong> Modulos, Plugin Store, Plugins, AI Image, AI Writer, Instagram Gallery y sus sub-paginas (superadmin + tenant)</li>
                    <li><strong>Toggle switches:</strong> Botones activar/desactivar reemplazados por toggle switches estilo iOS en Modulos y Plugins</li>
                    <li><strong>Empty states:</strong> Paginas vacias con icono grande, texto descriptivo y CTA contextual</li>
                    <li><strong>Visitar sitio:</strong> Enlace "Visitar sitio" en el dropdown del usuario (target blank) para superadmin y tenants</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Dashboard y accesos directos</h6>
                <ul class="mb-3">
                    <li><strong>Accesos directos:</strong> Seccion "Accesos directos" en el dashboard del superadmin con cards de plugins y modulos activos</li>
                    <li><strong>Toggle Dashboard:</strong> Cada plugin y modulo tiene un toggle para controlar si aparece como acceso directo en el dashboard</li>
                    <li><strong>Cards de gestion:</strong> Tenants, Modulos y Plugins como cards clickeables con iconos degradados</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Gestion de modulos y plugins (superadmin)</h6>
                <ul class="mb-3">
                    <li><strong>3 toggles por modulo:</strong> Dashboard (naranja), Tenants (azul), CMS (verde) — controlan visibilidad, disponibilidad para tenants y estado activo</li>
                    <li><strong>Modulos como hijos de sidebar:</strong> Los modulos activos con admin_url aparecen como hijos del menu "Modulos" automaticamente</li>
                    <li><strong>Instagram Gallery:</strong> Movido como hijo de Modulos (via <code>register_module_admin_menu</code> con <code>parent_slug</code>)</li>
                    <li><strong>IA reorganizada:</strong> AI Writer y AI Image como hijos del grupo "IA" en el sidebar (superadmin + tenant)</li>
                    <li><strong>Eliminado Hello World:</strong> Modulo de ejemplo eliminado del sistema</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-instagram me-1"></i> Instagram Gallery: oEmbed + Widget</h6>
                <ul class="mb-3">
                    <li><strong>oEmbed (sin API):</strong> Nuevo shortcode <code>[instagram-post url="..."]</code> para insertar cualquier post publico de Instagram sin configurar credenciales</li>
                    <li><strong>Fallback inteligente:</strong> Si hay credenciales API usa el endpoint oEmbed oficial de Meta. Si no, usa el embed nativo de Instagram via blockquote + embed.js</li>
                    <li><strong>Cache 24h:</strong> Los embeds oEmbed se cachean para evitar llamadas repetidas</li>
                    <li><strong>Selector de modo:</strong> Nueva card "Modo de funcionamiento" en Settings — Graph API, oEmbed, o Ambos</li>
                    <li><strong>Widget Instagram Feed:</strong> Nuevo widget disponible en Apariencia > Widgets con modo Feed (Graph API) u oEmbed (post individual)</li>
                    <li><strong>Generador de shortcodes:</strong> Seccion interactiva en la pagina principal del modulo — pegar URL o seleccionar cuenta + layout + columnas + limite. Copia al portapapeles</li>
                    <li><strong>Credenciales bloqueadas:</strong> Los inputs de API credentials se muestran deshabilitados si ya estan configurados. Boton "Desbloquear para editar"</li>
                    <li><strong>Redirect URI auto:</strong> Se pre-rellena con el dominio real del sitio + boton copiar</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> SEO y lectura</h6>
                <ul class="mb-3">
                    <li><strong>Posts por pagina:</strong> Default 9 (grid simetrico 3x3) para todos los tenants existentes y nuevos</li>
                    <li><strong>Nota feed RSS:</strong> Texto explicativo en Ajustes > Lectura aclarando que el feed RSS no afecta al sitemap ni SEO</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Sidebar UX</h6>
                <ul class="mb-3">
                    <li><strong>Auto-scroll:</strong> Al cargar una pagina del admin, la pagina scrollea automaticamente a la posicion del item activo en el sidebar</li>
                </ul>
            </div>
        </div>

        <!-- v2.12.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.12.0</h5>
                <span class="badge bg-secondary">Previous</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 5 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> API REST v1</h6>
                <ul class="mb-3">
                    <li><strong>API REST completa:</strong> Nuevos endpoints <code>/api/v1/</code> para gestionar posts, paginas, categorias y tags via HTTP con autenticacion Bearer token</li>
                    <li><strong>CRUD completo:</strong> Create, Read, Update, Delete para posts, paginas, categorias, tags. Creacion automatica de categorias/tags al publicar posts</li>
                    <li><strong>Descarga de imagenes:</strong> Al crear un post con <code>featured_image_url</code>, la imagen se descarga y almacena automaticamente en el Media Manager</li>
                    <li><strong>Cross-publish via API:</strong> Endpoint <code>/api/v1/posts/{id}/cross-publish</code> para publicar en otros tenants del grupo editorial</li>
                    <li><strong>OpenAPI schema:</strong> Endpoint <code>/api/v1/openapi.yaml</code> para configurar ChatGPT Custom GPTs (Actions)</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> API Keys y Autenticacion</h6>
                <ul class="mb-3">
                    <li><strong>Sistema de API Keys:</strong> Generacion de keys con prefijo <code>mdk_</code>, hash SHA-256, se muestra una sola vez al crearla</li>
                    <li><strong>Permisos granulares:</strong> 17 permisos individuales por recurso y accion (ej: <code>posts.create</code>, <code>pages.delete</code>, <code>tags.read</code>)</li>
                    <li><strong>Keys de tenant:</strong> Cada tenant puede crear sus propias API keys desde Ajustes > API Keys, limitadas a su sitio</li>
                    <li><strong>Keys de superadmin:</strong> Pueden limitarse a un grupo editorial del Cross-Publisher o a un tenant individual</li>
                    <li><strong>Confirmacion de acciones peligrosas:</strong> Los endpoints de eliminacion y cross-publish requieren <code>"confirm": true</code> en el body (HTTP 428)</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Rate Limiting y Logging</h6>
                <ul class="mb-3">
                    <li><strong>Rate limit global:</strong> Configurable por key (default 60 req/min)</li>
                    <li><strong>Rate limit por tool:</strong> Limites especificos para acciones destructivas (<code>delete_post</code>: 5/min, <code>create_post</code>: 15/min)</li>
                    <li><strong>Respuestas con retry_after:</strong> Las respuestas 429 incluyen campo <code>retry_after</code> para que los clientes se adapten</li>
                    <li><strong>Logging completo:</strong> Tabla <code>api_tool_logs</code> registra cada llamada con tool, input, status, duracion, IP y tenant</li>
                    <li><strong>Metricas:</strong> Endpoint <code>/api/v1/stats</code> con uso por tool, por tenant, por key y tendencia diaria</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> MCP Server (Claude Code / Desktop)</h6>
                <ul class="mb-3">
                    <li><strong>MCP Server dinamico:</strong> Servidor MCP en <code>core/MCP/server.js</code> que auto-descubre los tools disponibles via <code>/api/v1/tools</code></li>
                    <li><strong>Auto-discovery:</strong> Cuando un plugin se activa/desactiva, sus tools API aparecen o desaparecen automaticamente del MCP Server</li>
                    <li><strong>Plugins extensibles:</strong> Cualquier plugin puede registrar tools API creando un archivo <code>api_tools.php</code> o <code>api_tools.json</code></li>
                    <li><strong>Confirmacion inteligente:</strong> El MCP Server muestra warnings de confirmacion antes de ejecutar acciones destructivas</li>
                    <li><strong>Compatible con:</strong> Claude Code, Claude Desktop, Cursor, y cualquier cliente MCP</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Arquitectura modular de la API</h6>
                <ul class="mb-3">
                    <li><strong>Core vs Modulos:</strong> Las rutas API de posts/categorias/tags solo se cargan si el modulo Blog esta activo. Paginas y tenants son siempre core</li>
                    <li><strong>Discovery respeta plugins activos:</strong> Solo se escanean tools de modulos/plugins con estado activo en la BD</li>
                    <li><strong>CSRF excluido:</strong> Los endpoints <code>/api/v1/</code> usan Bearer token, no sesiones — excluidos del middleware CSRF</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Panel de gestion</h6>
                <ul class="mb-3">
                    <li><strong>Ajustes > API Keys:</strong> Nueva seccion en el panel de superadmin y tenant para crear, activar/desactivar y eliminar API keys</li>
                    <li><strong>URLs por sitio:</strong> Las cards informativas muestran la URL completa de la API del sitio actual</li>
                    <li><strong>SweetAlert2:</strong> Formularios de creacion y eliminacion usan SweetAlert2 en vez de modales Bootstrap</li>
                    <li><strong>Menu sidebar:</strong> Entrada "API Keys" añadida automaticamente bajo Ajustes para todos los tenants</li>
                </ul>
            </div>
        </div>

        <!-- v2.11.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.11.0</h5>
                <span class="badge bg-secondary">5 Abr 2026</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 5 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Rendimiento movil</h6>
                <ul class="mb-3">
                    <li><strong>CSS diferido:</strong> 11 archivos CSS no criticos cargados con <code>media="print" onload</code> (slicknav, animate, magnific-popup, Swiper, Slick, Owl Carousel, cookie-consent, nice-select2)</li>
                    <li><strong>Google Fonts:</strong> Carga async con <code>media="print"</code> + fallback <code>&lt;noscript&gt;</code></li>
                    <li><strong>CSS critico:</strong> Solo 6 archivos bloqueantes (Bootstrap, FontAwesome, Themify, style, responsive, template/custom)</li>
                    <li><strong>Ahorro estimado:</strong> ~1800ms de tiempo de bloqueo eliminado en movil</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Accesibilidad</h6>
                <ul class="mb-3">
                    <li><strong>aria-label:</strong> Añadido a todos los iconos sociales del footer (Facebook, Instagram, Twitter, etc.) en los 3 layouts de footer</li>
                    <li><strong>aria-label:</strong> Añadido a selectores de idioma (footer, mobile menu, sidebar)</li>
                    <li><strong>Areas tactiles:</strong> Iconos sociales del footer con minimo 44x44px para cumplir requisitos moviles</li>
                    <li><strong>Encabezados semanticos:</strong> Footer <code>&lt;h4&gt;</code> reemplazados por <code>&lt;div class="footer-heading"&gt;</code> para evitar saltos de jerarquia</li>
                    <li><strong>rel="noopener":</strong> Añadido a todos los enlaces sociales <code>target="_blank"</code></li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> SEO</h6>
                <ul class="mb-3">
                    <li><strong>Enlaces rastreables:</strong> Enlace de cookies cambiado de <code>&lt;a href="javascript:void(0)"&gt;</code> a <code>&lt;button&gt;</code> en los 3 layouts de footer</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> TinyMCE: Codesample</h6>
                <ul class="mb-3">
                    <li><strong>Proteccion de codigo:</strong> Handler BeforeSetContent que preserva entidades HTML dentro de bloques <code>&lt;pre&gt;&lt;code&gt;</code> al editar</li>
                    <li><strong>Doble clic:</strong> Doble clic en bloques de codigo abre el dialogo de edicion de codesample</li>
                    <li><strong>valid_children:</strong> Configuracion <code>+pre[code]</code> y <code>pre/code</code> en extended_valid_elements</li>
                    <li><strong>Lenguajes:</strong> 8 lenguajes configurados (HTML/XML, CSS, JavaScript, PHP, Bash, SQL, JSON, Python)</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Frontend: Syntax Highlighting</h6>
                <ul class="mb-3">
                    <li><strong>Prism.js:</strong> Syntax highlighting en el frontend para bloques de codigo insertados con codesample</li>
                    <li><strong>Tema Tomorrow:</strong> Tema oscuro para bloques de codigo</li>
                    <li><strong>Carga condicional:</strong> JS solo se carga si la pagina contiene bloques <code>&lt;pre&gt;&lt;code class="language-*"&gt;</code></li>
                    <li><strong>8 lenguajes:</strong> markup, CSS, JavaScript, PHP, Bash, SQL, JSON, Python</li>
                </ul>
            </div>
        </div>

        <!-- v2.10.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.10.0</h5>
                <span class="badge bg-secondary">5 Abr 2026</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 5 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> SEO: Structured Data (JSON-LD)</h6>
                <ul class="mb-3">
                    <li><strong>Article schema:</strong> Blog posts now include <code>application/ld+json</code> with headline, author, datePublished, dateModified, publisher, and image. Enables rich snippets in Google results</li>
                    <li><strong>WebSite schema:</strong> All pages include WebSite schema with SearchAction for Google Sitelinks search box</li>
                    <li><strong>Publisher logo:</strong> Organization logo automatically included when site_logo is configured</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> SEO: hreflang for Multilingual Tenants</h6>
                <ul class="mb-3">
                    <li><strong>Automatic hreflang tags:</strong> When a tenant has multilang enabled with active languages, hreflang alternate links are generated for each language plus x-default</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> SEO: Meta Tags Improvements</h6>
                <ul class="mb-3">
                    <li><strong>Description auto-fallback:</strong> If no site_description is set, generates <code>site_name — site_subtitle</code> automatically. Pages extract from content, blog index from site subtitle</li>
                    <li><strong>Robots tag always present:</strong> <code>index, follow</code> by default on all pages</li>
                    <li><strong>og:description + twitter:description:</strong> Always populated with fallback to meta description</li>
                    <li><strong>HTML cache awareness:</strong> Fixed issue where html-cache served stale meta tags after updates</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Cross-Publisher: Canonical Fix</h6>
                <ul class="mb-3">
                    <li><strong>No more cross-domain canonical:</strong> Cross-Publisher no longer inserts canonical URL pointing to the source domain by default. Each tenant is treated as independent for Google indexing</li>
                    <li><strong>Existing posts cleaned:</strong> 8 syndicated posts had their cross-domain canonical_url removed</li>
                    <li><strong>Setting default changed:</strong> <code>add_canonical_link</code> now defaults to <code>false</code></li>
                </ul>
            </div>
        </div>

        <!-- v2.9.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.9.0</h5>
                <span class="badge bg-secondary">Previous</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 3 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> CSS Image System Overhaul</h6>
                <ul class="mb-3">
                    <li><strong>Responsive images fix:</strong> Removed <code>width: auto !important</code> from responsive.css media queries — HTML width attributes are now respected</li>
                    <li><strong>WordPress alignment classes:</strong> Added <code>.aligncenter</code>, <code>.alignnone</code>, <code>.alignleft</code>, <code>.alignright</code> with correct cascade order and <code>!important</code> on size classes</li>
                    <li><strong>Lightbox wrapper fix:</strong> Lightbox JS now inherits image display mode (block/inline) instead of forcing inline-block, preventing centered images from jumping left</li>
                    <li><strong>Paragraph overflow fix:</strong> Replaced <code>overflow-x: hidden</code> on paragraphs with <code>overflow-wrap: break-word</code> — inline images no longer get crushed</li>
                    <li><strong>Spacing paragraph fix:</strong> JS that preserves TinyMCE spacing now skips paragraphs containing images, videos, or iframes</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Tenant CSS Architecture Refactor</h6>
                <ul class="mb-3">
                    <li><strong>Tenant CSS generation:</strong> ThemeAppearanceController no longer copies entire template.css — generates only <code>:root</code> variables + custom CSS</li>
                    <li><strong>Dual template.css sync:</strong> Public and source template.css are now kept in sync</li>
                    <li><strong>Footer minimal:</strong> Copyright bar now shows site name + year (left) and social icons (right)</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> WP Importer Improvements</h6>
                <ul class="mb-3">
                    <li><strong>Protocol-relative URLs:</strong> All <code>//domain</code> URLs normalized to <code>https://domain</code> across sliders, galleries, content replacement, and logo detection</li>
                    <li><strong>Smart Slider 3:</strong> Fixed regex to capture slider block by id/class instead of broken lookahead</li>
                    <li><strong>Hero background-image:</strong> New detector for CSS background-image heroes in slider/banner sections</li>
                    <li><strong>WP Logo Showcase:</strong> New detector for wpls-logo-cnt plugin grids — imports as logo carousel</li>
                    <li><strong>Logo detection:</strong> Supports both src-before-class and class-before-src attribute orders, multiline regex, header fallback</li>
                    <li><strong>Inline gallery detection:</strong> Detects paragraphs with 3+ consecutive images as potential galleries</li>
                    <li><strong>Lightbox links:</strong> Content URLs normalized before replacement — lightbox now opens full-size images instead of thumbnails</li>
                    <li><strong>Page slug prefix fix:</strong> Imported pages now always use <code>prefix = NULL</code> — menus no longer 404</li>
                    <li><strong>Hide title on import:</strong> Pages and posts imported with <code>hide_title = true</code> by default</li>
                    <li><strong>Logo text disabled:</strong> When logo image is imported, <code>show_title</code> is set to 0 to avoid double logo</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Header & Layout</h6>
                <ul class="mb-3">
                    <li><strong>Classic header layout:</strong> New "Clasico" layout — dark topbar with menu + social icons, logo bar below</li>
                    <li><strong>Image link styling:</strong> Links wrapping images no longer show underline or visited color</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Multi-tenant Fixes</h6>
                <ul class="mb-3">
                    <li><strong>WWW tenant resolution:</strong> HtmlCacheMiddleware and TenantService now normalize www prefix — <code>www.domain.com</code> resolves to the correct tenant instead of showing the master site</li>
                    <li><strong>Page delete route:</strong> Added POST route for <code>/admin/pages/{id}/delete</code> to fix 404 on page deletion</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Web Updater</h6>
                <ul class="mb-3">
                    <li><strong>One-click updates:</strong> New "Actualizar ahora" button in Settings > Advanced — pulls from GitHub, runs migrations, clears cache, all from the web panel</li>
                    <li><strong>CmsUpdateService:</strong> Version comparison against GitHub raw composer.json with 6-hour cache</li>
                    <li><strong>Live update log:</strong> Real-time polling shows update.sh output in the browser</li>
                </ul>
            </div>
        </div>

        <!-- v2.8.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.8.0</h5>
                <span class="badge bg-secondary">Previous</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 1 de Abril de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Plugin Store</h6>
                <ul class="mb-3">
                    <li><strong>Catalogo de productos:</strong> Nueva pantalla Plugin Store accesible desde Plugins y Modulos. Muestra plugins y modulos premium disponibles con precios, versiones y estado de instalacion</li>
                    <li><strong>Verificacion de licencias:</strong> Sistema de activacion por clave (MDCK-XXXX-XXXX-XXXX) con vinculacion a dominio. Modal SweetAlert2 para introducir y verificar licencias</li>
                    <li><strong>Descarga e instalacion:</strong> Descarga automatica del ZIP desde el License Server, extraccion en la ruta correcta (plugins o modulos) y ejecucion de install.php si existe</li>
                    <li><strong>Acceso dual:</strong> Plugin Store disponible tanto para superadmin (/musedock/plugin-store) como para tenants (/admin/plugin-store)</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Soporte de modulos premium</h6>
                <ul class="mb-3">
                    <li><strong>Ruta externa de modulos:</strong> Nueva variable PRIVATE_MODULES_PATH en .env para modulos premium en repo privado separado (musedock-modules)</li>
                    <li><strong>modules_loader.php ampliado:</strong> Escanea modulos en APP_ROOT/modules/ (gratuitos) y PRIVATE_MODULES_PATH/ (premium). Registro de namespaces PSR-4 y carga de archivos en ambas rutas</li>
                    <li><strong>Tres repos independientes:</strong> musedock (publico MIT), musedock-plugins (privado), musedock-modules (privado)</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> LicenseClient service</h6>
                <ul class="mb-3">
                    <li><strong>Cliente HTTP:</strong> Servicio LicenseClient para comunicacion con el License Server (getCatalog, verifyLicense, activateLicense, downloadProduct)</li>
                    <li><strong>Almacenamiento local:</strong> Licencias premium almacenadas en storage/premium-licenses.json como cache local</li>
                    <li><strong>Verificacion diaria:</strong> Cron verify-premium-licenses.php que verifica todas las licencias contra el servidor y marca las expiradas</li>
                </ul>
            </div>
        </div>

        <!-- v2.7.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.7.0</h5>
                <span class="badge bg-secondary">Previous</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 31 de Marzo de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> HTML Static Cache (ISR)</h6>
                <ul class="mb-3">
                    <li><strong>Cache hibrido por URL:</strong> Sistema de cache HTML estatico tipo ISR (Incremental Static Regeneration). Las paginas publicas se sirven como archivos .html pre-renderizados, eliminando el bootstrap PHP en cada peticion (~3x mas rapido)</li>
                    <li><strong>Early-exit middleware:</strong> Insercion ultra-temprana en index.php. Si existe cache en disco, se sirve con readfile() + exit antes de cargar sesion, base de datos, modulos o rutas</li>
                    <li><strong>Escritura atomica:</strong> flock() + rename() para evitar race conditions. Dos visitantes simultaneos a la misma URL sin cache no generan conflictos ni archivos corruptos</li>
                    <li><strong>Multi-tenant aislado:</strong> Cache separado por tenant en /storage/html-cache/_tenant_{id}/ con resolucion ligera del tenant desde dominio (sin bootstrap completo)</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Invalidacion inteligente</h6>
                <ul class="mb-3">
                    <li><strong>Por eventos:</strong> Al crear/editar/eliminar paginas o posts, se invalida y regenera automaticamente la pagina afectada, el listado del blog y la homepage</li>
                    <li><strong>Por tags:</strong> Sistema de meta-archivos (.meta.json) por pagina cacheada con tags (blog, pages, home, blog-list) para invalidacion selectiva sin escanear todo el disco</li>
                    <li><strong>Cambio de prefijos:</strong> Al modificar blog_url_prefix o page_url_prefix en Settings > Reading, se purga todo el cache del tenant y se regenera con las nuevas URLs</li>
                    <li><strong>Cambio de tema:</strong> Al activar un tema diferente (custom o global), se purga todo el cache del tenant automaticamente</li>
                    <li><strong>Taxonomias:</strong> Al crear/editar/eliminar categorias o tags del blog, se invalidan los listados relacionados</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Exclusiones de seguridad</h6>
                <ul class="mb-3">
                    <li><strong>Sesiones admin:</strong> Visitantes con cookie de sesion PHP nunca reciben cache (siempre contenido dinamico fresco)</li>
                    <li><strong>Rutas protegidas:</strong> /admin, /musedock, /api, /ajax, /media, /storage, /login, /search excluidos permanentemente</li>
                    <li><strong>Solo GET + HTML 200:</strong> Solo se cachean respuestas exitosas (HTTP 200) de tipo text/html en peticiones GET</li>
                    <li><strong>TTL 24h:</strong> Safety net automatico: cache expira tras 24 horas aunque no se invalide manualmente</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> CLI de gestion</h6>
                <ul class="mb-3">
                    <li><strong>cache:warm:</strong> Pre-genera cache de homepage, blog y paginas para todos los tenants o uno especifico (--tenant=ID, --only=home,blog,pages, --limit=N)</li>
                    <li><strong>cache:purge:</strong> Elimina todo el cache o solo el de un tenant especifico</li>
                    <li><strong>cache:status:</strong> Muestra estadisticas: archivos, tamano, antigueedad por tenant</li>
                    <li><strong>cache:enable / cache:disable:</strong> Activa o desactiva el sistema desde .env (HTML_CACHE_ENABLED)</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Paginacion con URLs limpias</h6>
                <ul class="mb-3">
                    <li><strong>Rutas /prefix/page/N:</strong> Nueva ruta /{prefix}/page/{num} para paginacion del blog sin query strings (?page=), compatible con el sistema de cache estatico</li>
                </ul>
            </div>
        </div>

        <!-- v2.6.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.6.0</h5>
                <span class="badge bg-secondary">31 Mar 2026</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 31 de Marzo de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Sistema de tipografia del contenido</h6>
                <ul class="mb-3">
                    <li><strong>Panel de apariencia:</strong> Nueva seccion "Tipografia del contenido" con selector de fuentes para titulos (h1-h6) y texto, 3 escalas tipograficas (compacta/normal/grande), colores de texto, titulos y enlaces</li>
                    <li><strong>CSS Variables dinamicas:</strong> 13 nuevas variables CSS (--content-heading-font, --content-body-font, --content-h1-size a h6, --content-text-color, etc.) generadas automaticamente desde el panel</li>
                    <li><strong>TinyMCE WYSIWYG:</strong> content_css dinamico que sincroniza el editor con el frontend: las fuentes, tamanos y colores del tema se reflejan en tiempo real en el editor</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Selector de fuentes en TinyMCE</h6>
                <ul class="mb-3">
                    <li><strong>23 Google Fonts curadas:</strong> Desplegable de fuentes en el editor con Sans-serif, Serif, Monospace y Display. Las fuentes del tenant aparecen primero marcadas con estrella</li>
                    <li><strong>Selector de tamano:</strong> Desplegable de tamanos de fuente (12px a 48px) en la toolbar</li>
                    <li><strong>Carga automatica en frontend:</strong> Las Google Fonts usadas en el contenido se detectan automaticamente y se cargan solo en las paginas que las necesitan (zero overhead en paginas sin fuentes custom)</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Mejoras de TinyMCE</h6>
                <ul class="mb-3">
                    <li><strong>Tablas avanzadas:</strong> Boton de tabla en toolbar, propiedades avanzadas (color de fondo, bordes, ancho) por tabla, fila y celda. Tablas nuevas con width 100% por defecto</li>
                    <li><strong>Lightbox configurable:</strong> Toggle en panel de apariencia "Lightbox automatico en imagenes" (on/off). Las imagenes pequenas (<400px) ya no se amplian</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Nuevos layouts de cabecera</h6>
                <ul class="mb-3">
                    <li><strong>Logo + Tabs:</strong> Logo arriba + menu en pestañas (tabs de pagina con pestaña activa)</li>
                    <li><strong>Paper Card:</strong> Header flotante con efecto hojas apiladas, CTA prominente y alineacion de footer</li>
                    <li><strong>Classic:</strong> Menu arriba + logo debajo</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-bug me-1"></i> Correcciones</h6>
                <ul class="mb-3">
                    <li><strong>Slug doble barra:</strong> Corregido URL preview en creacion de paginas que mostraba doble barra (//) cuando el prefix estaba vacio</li>
                    <li><strong>Pagina de inicio:</strong> Corregido bug donde marcar una pagina como inicio desde el editor no actualizaba los settings de lectura (is_homepage se perdia en el ORM update)</li>
                    <li><strong>Imagenes centradas:</strong> Corregido centrado de imagenes display:block dentro de parrafos con text-align:center (patron TinyMCE)</li>
                    <li><strong>Tablas responsive:</strong> Tablas del contenido ahora ocupan 100% del ancho con columnas fluidas. Eliminado display:block que rompia el layout. Scroll horizontal en movil</li>
                    <li><strong>Tablas Google Sheets:</strong> Override de col width fijos para que las columnas se distribuyan proporcionalmente</li>
                    <li><strong>Lightbox PNG transparente:</strong> Eliminado fondo gris (#444) en Magnific Popup para imagenes con transparencia</li>
                </ul>

                <h6 class="text-info"><i class="bi bi-hdd-rack me-1"></i> Panel (v1.0.31)</h6>
                <ul class="mb-3">
                    <li><strong>Migracion WordPress:</strong> Verificacion post-migracion de archivos core (index.php, wp-load.php, wp-includes/) con reparacion automatica descargando WP latest</li>
                    <li><strong>Migracion tar:</strong> Logging mejorado de errores de permisos en el tar remoto (Permission denied con conteo y detalle)</li>
                    <li><strong>Creacion de hosting:</strong> Modal de progreso con SSE en tiempo real (7 pasos: usuario, directorios, PHP-FPM, Caddy, permisos, BD). Reconexion automatica si se recarga la pagina</li>
                </ul>
            </div>
        </div>

        <!-- v2.5.0 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.5.0</h5>
                <span class="badge bg-secondary">29 Mar 2026</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 29 de Marzo de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Arquitectura de temas</h6>
                <ul class="mb-3">
                    <li><strong>Estructura de pagina:</strong> Nueva jerarquia Tema > Estructura > Skin. Selector entre Clasica (cabecera + pie modulares) y Sidebar lateral (autocontenido)</li>
                    <li><strong>Estructura Sidebar:</strong> Opciones propias (idioma, redes, buscador, CTA). Fuerza ancho completo en posts/paginas con nota informativa</li>
                    <li><strong>Dependencias de seccion:</strong> Secciones completas se ocultan/muestran segun estructura elegida</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> AI Skin Generator (nuevo plugin)</h6>
                <ul class="mb-3">
                    <li><strong>Generacion con IA:</strong> Skins completos con descripcion de estilo. Conoce todos los layouts y sus combinaciones</li>
                    <li><strong>Consultor de proyecto:</strong> La IA analiza tu proyecto y recomienda sector, publico y estilo visual</li>
                    <li><strong>Skin aleatorio:</strong> 15 paletas mezclables + layouts al azar, sin consumir tokens</li>
                    <li><strong>Fijar estructura:</strong> 10 plantillas base que fijan layouts y solo varian colores/tipografias</li>
                    <li><strong>Vista previa dinamica:</strong> Refleja cada layout real de header, blog y footer</li>
                    <li><strong>Validacion:</strong> Correccion automatica de contraste, valores invalidos y normalizacion</li>
                    <li><strong>20 prompts de ejemplo</strong> y color pickers nativos</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Gestion de skins y presets</h6>
                <ul class="mb-3">
                    <li><strong>Domain Manager:</strong> Selector rapido de skin + gestion de presets por tenant</li>
                    <li><strong>Temas:</strong> Activar/desactivar y eliminar skins desde el listado</li>
                    <li><strong>Cookie banner:</strong> Colores se adaptan automaticamente al skin aplicado</li>
                </ul>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Header, Topbar y Blog</h6>
                <ul class="mb-3">
                    <li><strong>Header modular:</strong> Redes sociales, fecha/reloj y buscador como opciones independientes</li>
                    <li><strong>Topbar:</strong> Ticker inline, toggle redes, opciones de reloj reubicadas</li>
                    <li><strong>Ticker:</strong> 7 opciones de color personalizables</li>
                    <li><strong>Newspaper overlay:</strong> Texto sobre imagen en posts destacados</li>
                    <li><strong>Plantilla de post:</strong> Funcional: Sidebar Derecha, Ancho Completo, Sidebar Izquierda</li>
                    <li><strong>Cards categorias:</strong> Nuevo diseno con imagen, contador y hover</li>
                    <li><strong>Footer minimal:</strong> Nuevo layout copyright + enlaces legales</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-bug me-1"></i> Correcciones</h6>
                <ul class="mb-3">
                    <li>Presets PostgreSQL (ON CONFLICT), select idiomas sin naranja hardcodeado, Cross-Publisher estado publicado, traducciones search, footer boxed minimal, depends_on con valor</li>
                </ul>
            </div>
        </div>

        <!-- v2.4.2 -->
        <div class="card mb-4">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.4.2</h5>
                <span class="badge bg-secondary">26 Mar 2026</span>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 26 de Marzo de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Nuevas funcionalidades</h6>
                <ul class="mb-3">
                    <li><strong>Domain Manager:</strong> Gestion de Cloudflare API Token con interfaz SweetAlert2: verificar permisos, guardar y aplicar token, guia paso a paso</li>
                    <li><strong>Domain Manager:</strong> Card de estado Cloudflare Proxy en edicion de tenant: muestra el estado real (nube naranja/gris) de todos los dominios (principal + alias) consultando la API de CF en tiempo real</li>
                    <li><strong>Domain Manager:</strong> Toggle individual de proxy Cloudflare para cada dominio (principal y alias) con modal de confirmacion</li>
                    <li><strong>Domain Manager:</strong> Estado de proxy Cloudflare en vista de edicion del alias con toggle integrado</li>
                    <li><strong>Domain Manager:</strong> Boton "Recrear ruta Caddy" en la edicion de alias para reparar rutas perdidas tras reinicios de Caddy</li>
                    <li><strong>Domain Manager:</strong> Automatizacion de certificados SSL via DNS-01 para dominios con proxy Cloudflare (nube naranja)</li>
                    <li><strong>Cookies:</strong> 3 variantes de diseño del banner de cookies (tarjeta flotante, barra inferior, modal centrado) con selector visual</li>
                    <li><strong>Cookies:</strong> Personalizacion de colores del banner de cookies (fondo, texto, boton aceptar, boton rechazar)</li>
                    <li><strong>Cookies:</strong> Toggle para mostrar/ocultar icono de cookies en el footer</li>
                    <li><strong>Instagram Gallery:</strong> Panel de configuracion (Settings) para tenants con credenciales API, opciones de visualizacion y cache</li>
                    <li><strong>Instagram Gallery:</strong> Instrucciones paso a paso integradas en la pagina principal del modulo (configurar API, conectar cuenta, sincronizar, shortcodes)</li>
                    <li><strong>Instagram Gallery:</strong> Boton de shortcode/galeria en la tarjeta de cada conexion para generar shortcodes rapidamente</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-bug me-1"></i> Correcciones</h6>
                <ul class="mb-3">
                    <li><strong>Instagram Gallery:</strong> Corregido enlace "Configuracion" del panel tenant que daba 404 (faltaban rutas y controlador de Settings para tenant)</li>
                    <li><strong>Instagram Gallery:</strong> Corregidos todos los enlaces hardcodeados <code>/admin/</code> en vistas y controladores del tenant para usar <code>admin_path()</code> dinamico</li>
                    <li><strong>Domain Manager:</strong> Corregido boton "Añadir alias" que se quedaba en blanco (response.json() fallaba con errores PHP en HTML)</li>
                    <li><strong>Domain Manager:</strong> Corregido error 522 en dominios alias con proxy Cloudflare (CNAME apuntaba al servidor incorrecto)</li>
                    <li><strong>Domain Manager:</strong> Corregido ExecReload de Caddy que solo ejecutaba el script PHP de reparacion sin hacer el reload real</li>
                    <li><strong>Domain Manager:</strong> Corregido script repair-caddy-routes.php que fallaba al cargar la clase Env del panel (autoloader + try-catch)</li>
                    <li><strong>Temas:</strong> Corregido boton "Widgets" que daba 404 (faltaba slug del tema en la URL)</li>
                    <li><strong>Temas:</strong> Corregido breadcrumb en pagina de apariencia que se partia en dos lineas</li>
                </ul>

                <h6 class="text-info"><i class="bi bi-arrow-repeat me-1"></i> Mejoras</h6>
                <ul class="mb-0">
                    <li><strong>Domain Manager:</strong> Dialog de eliminacion de alias ahora muestra exactamente que se borrara y permite elegir si eliminar de Cloudflare (con aviso de peligro para zonas completas)</li>
                    <li><strong>Domain Manager:</strong> Modal de progreso al añadir alias con fases visuales (validar, DB, Cloudflare, Caddy, completado)</li>
                    <li><strong>Domain Manager:</strong> Guia completa en modal explicando tokens CF, por que DNS-01, diferencia entre tokens principal y custom domains</li>
                    <li><strong>Domain Manager:</strong> Helper script + sudoers para actualizar token de Caddy desde PHP de forma segura</li>
                    <li><strong>Core:</strong> Metodo <code>Env::reload()</code> para forzar recarga de variables de entorno</li>
                    <li><strong>Temas:</strong> Borde del tema activo cambiado de verde grueso a azul fino</li>
                </ul>
            </div>
        </div>

        <!-- v2.4.1 -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.4.1</h5>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 26 de Marzo de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Nuevas funcionalidades</h6>
                <ul class="mb-3">
                    <li><strong>Apariencia:</strong> Opciones de cookies en la seccion "Pie de pagina": toggle para mostrar/ocultar el enlace de configuracion de cookies en el footer</li>
                    <li><strong>Apariencia:</strong> Selector de icono de cookies con 6 opciones (emoji, cookie, cookie mordida, escudo, engranaje, sin icono)</li>
                    <li><strong>Apariencia:</strong> Selector de diseño del banner de cookies (tarjeta flotante, barra inferior, modal centrado) integrado en la pantalla de apariencia del tema</li>
                    <li><strong>Apariencia:</strong> Enlace directo a "Configuracion avanzada de cookies" desde la seccion de pie de pagina</li>
                    <li><strong>Apariencia:</strong> Nuevo tipo de opcion <code>link</code> en theme.json para enlazar a otras secciones del panel</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-bug me-1"></i> Correcciones</h6>
                <ul class="mb-3">
                    <li><strong>Cookies:</strong> Corregido banner de cookies en layout modal que no se cerraba al pulsar "Aceptar todas" o "Rechazar todo" (el <code>display: flex !important</code> del CSS sobreescribia el <code>display: none</code> del JS)</li>
                </ul>

                <h6 class="text-info"><i class="bi bi-arrow-repeat me-1"></i> Mejoras</h6>
                <ul class="mb-0">
                    <li><strong>Cookies:</strong> Banner de cookies con resolucion inteligente de URLs legales: busca paginas publicadas del tenant por multiples slugs candidatos (igual que el footer), con fallback al setting del usuario</li>
                    <li><strong>Cookies:</strong> URLs de fallback del banner y footer ahora respetan el prefijo de paginas configurado (<code>page_url_prefix</code>) en vez de usar <code>/p/</code> hardcodeado</li>
                </ul>
            </div>
        </div>

        <!-- v2.4.0 -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.4.0</h5>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 25 de Marzo de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Nuevas funcionalidades</h6>
                <ul class="mb-3">
                    <li><strong>WP Importer:</strong> Opcion "Importar como Briefs" para importar posts de WordPress como noticias breves (sin imagenes, con categoria "Brief" automatica)</li>
                    <li><strong>WP Importer:</strong> Fallback automatico a <code>?rest_route=</code> cuando la API REST de WordPress (<code>/wp-json/</code>) devuelve 404</li>
                    <li><strong>Blog:</strong> Nuevo tipo de post <code>post_type</code> (post/brief) con columna en blog_posts</li>
                    <li><strong>Blog:</strong> Seccion lateral de "Noticias Breves" configurable en blog e inicio (toggle + cantidad)</li>
                    <li><strong>Blog:</strong> Paginacion inteligente con elipsis para blogs con muchas paginas (sustituye listado completo)</li>
                    <li><strong>Blog:</strong> Traducciones i18n para seccion de briefs (es/en)</li>
                    <li><strong>Domain Manager:</strong> Configuracion de briefs (mostrar/cantidad) en la pagina de edicion del tenant</li>
                    <li><strong>AI Auto-Tagger:</strong> Boton de cancelar con temporizador visual durante el proceso de auto-etiquetado</li>
                    <li><strong>WP Importer:</strong> Deteccion mejorada de colores: resolucion de CSS variables <code>var()</code>, shorthand <code>background</code>, inline styles, WordPress block presets (<code>has-*-background-color</code>)</li>
                    <li><strong>WP Importer:</strong> Soporte ampliado de named colors CSS (30+ colores adicionales: navy, gray, teal, etc.)</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-bug me-1"></i> Correcciones</h6>
                <ul class="mb-3">
                    <li><strong>Media:</strong> Corregida perdida de transparencia en PNGs durante compresion (se convertian a JPEG perdiendo canal alpha)</li>
                    <li><strong>Media:</strong> Corregidos 71 seo_filenames rotos y 24 paths incorrectos en base de datos para archivos con puntos en el nombre original</li>
                    <li><strong>Lightbox:</strong> Corregido lightbox mostrando imagenes en miniatura (150x150) en vez del original</li>
                    <li><strong>Lightbox:</strong> Corregido funcionamiento del lightbox en todas las paginas (antes estaba hardcodeado para una sola pagina)</li>
                    <li><strong>AI Auto-Tagger:</strong> Corregido desbordamiento de context window de MiniMax con procesamiento por lotes (25 posts por batch)</li>
                    <li><strong>Theme:</strong> Corregido <code>&lt;p&gt;</code> que envolvia shortcodes de slider generando espacio extra entre slider y contenido</li>
                    <li><strong>Theme:</strong> Corregida regla CSS generica <code>main { padding-top: 0 }</code> que eliminaba espacio entre header y contenido en todos los tenants</li>
                </ul>

                <h6 class="text-info"><i class="bi bi-arrow-repeat me-1"></i> Mejoras</h6>
                <ul class="mb-0">
                    <li><strong>Theme:</strong> Altura de sliders responsive en movil (220px en &lt;768px, 280px en tablets) para mejor proporcion visual</li>
                    <li><strong>Theme:</strong> Flechas de navegacion del slider dual-view reposicionadas en movil para evitar solapamiento con header</li>
                    <li><strong>Theme:</strong> Espacio optimizado entre header y contenido en movil (1rem) para mejor uso del espacio en pantalla</li>
                    <li><strong>Theme:</strong> Imagenes de contenido limitadas a max-width 100% para evitar desbordamiento</li>
                    <li><strong>Blog:</strong> Posts de tipo "brief" ocultan imagen destacada en todos los layouts (grid, list, magazine, newspaper, fashion)</li>
                    <li><strong>Blog:</strong> Estilos mejorados para boton "Ver todas" de briefs (pill-style sutil)</li>
                </ul>
            </div>
        </div>

        <!-- v2.3.0 -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.3.0</h5>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 23 de Marzo de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Nuevas funcionalidades</h6>
                <ul class="mb-3">
                    <li><strong>Settings (Superadmin):</strong> Configuracion de prefijos de URL para blog y paginas en la seccion de Lectura (nivel global)</li>
                    <li><strong>WP Importer:</strong> Deteccion automatica de estructura de URLs de WordPress (sin prefijos) y ajuste automatico de prefijos en tenant_settings</li>
                    <li><strong>WP Importer:</strong> Progreso visual mejorado: spinner animado en la fase activa, reloj en fases pendientes, fondo destacado en fase actual</li>
                    <li><strong>WP Importer:</strong> Boton "Ver sitio" (target blank) en pantalla de resultado final</li>
                    <li><strong>Media Manager:</strong> Navegacion estilo Plesk con breadcrumbs y boton de volver atras en carpetas</li>
                    <li><strong>Media Manager:</strong> Toggle de vista cuadricula/lista con persistencia en localStorage</li>
                    <li><strong>Media Manager:</strong> Boton "Seleccionar todo" para acciones masivas</li>
                    <li><strong>Media Manager:</strong> Boton "Vaciar carpeta" para eliminar todos los archivos de una carpeta en una sola accion</li>
                    <li><strong>Theme:</strong> Header a ancho completo cuando el topbar esta desactivado</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-bug me-1"></i> Correcciones</h6>
                <ul class="mb-3">
                    <li><strong>Core:</strong> Corregido Page::updateSlug() que guardaba tenant_id como NULL en slugs, causando 404 en paginas importadas por tenant</li>
                    <li><strong>Core:</strong> SlugRouter ahora busca prefix IS NULL y prefix vacio para URLs sin prefijo</li>
                    <li><strong>Media Manager:</strong> Corregida paginacion error 500 por diferencia de keys entre QueryBuilder (current) y frontend (current_page)</li>
                    <li><strong>Media Manager:</strong> Pagina activa del paginador ahora se resalta correctamente</li>
                    <li><strong>Media Manager:</strong> Carpetas de tenant con parent_id NULL ahora se muestran correctamente en el arbol</li>
                    <li><strong>Media Manager:</strong> getFolderStructure() incluye root folder global para contexto tenant</li>
                    <li><strong>WP Importer:</strong> Carpeta de importacion ahora se vincula correctamente al root folder (parent_id correcto)</li>
                    <li><strong>WP Importer:</strong> Las imagenes importadas ahora se asocian correctamente a la carpeta "Import"</li>
                    <li><strong>Footer:</strong> Links legales ahora detectan paginas importadas de WordPress (politica-de-privacidad, terminos-y-condiciones-de-uso)</li>
                </ul>

                <h6 class="text-info"><i class="bi bi-arrow-repeat me-1"></i> Mejoras</h6>
                <ul class="mb-0">
                    <li><strong>WP Importer:</strong> Carpeta de importacion renombrada de "WordPress Import" a "Import"</li>
                    <li><strong>WP Importer:</strong> No se crea carpeta vacia si no hay media para importar</li>
                    <li><strong>Footer:</strong> Query de paginas legales sin LIMIT 1 para respetar prioridad de slugs candidatos</li>
                </ul>
            </div>
        </div>

        <!-- v2.2.1 -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.2.1</h5>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 22 de Marzo de 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Nuevas funcionalidades</h6>
                <ul class="mb-3">
                    <li><strong>Domain Manager:</strong> Toggle de Cloudflare Proxy (nube naranja/gris) desde la pagina de edicion del tenant</li>
                    <li><strong>Domain Manager:</strong> Columna de email del admin en el listado de tenants</li>
                    <li><strong>Domain Manager:</strong> Cambio de contraseña del admin del tenant desde la pagina de edicion</li>
                    <li><strong>WP Importer:</strong> Importacion de menus de WordPress con jerarquia, asignacion automatica a location 'nav' y vinculacion de page_id</li>
                    <li><strong>WP Importer:</strong> Deteccion automatica de homepage de WordPress (show_on_front/page_on_front) y configuracion en tenant_settings</li>
                    <li><strong>Core:</strong> Pagina de Changelog accesible desde el footer</li>
                </ul>

                <h6 class="text-success"><i class="bi bi-bug me-1"></i> Correcciones</h6>
                <ul class="mb-3">
                    <li><strong>Core:</strong> ErrorHandler y Route devuelven JSON para peticiones AJAX en lugar de HTML</li>
                    <li><strong>Core:</strong> Module loader corregido para cargar modulos cms_enabled en contexto superadmin bajo multi-tenancy</li>
                    <li><strong>WP Importer:</strong> Corregido TypeError en metodos findExisting* (ORM vs PDO)</li>
                    <li><strong>WP Importer:</strong> Corregido "items is not iterable" en preview de conflictos</li>
                    <li><strong>WP Importer:</strong> Corregido PDOStatement usado como array en resolveFeaturedImage()</li>
                </ul>

                <h6 class="text-info"><i class="bi bi-arrow-repeat me-1"></i> Mejoras</h6>
                <ul class="mb-0">
                    <li><strong>Domain Manager:</strong> Sistema completo de Alias y Redirects con soporte Cloudflare y Caddy</li>
                </ul>
            </div>
        </div>

        <!-- v2.2.0 -->
        <div class="card mb-4">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-tag me-2"></i>v2.2.0</h5>
            </div>
            <div class="card-body">
                <p class="text-muted mb-3"><i class="bi bi-calendar3 me-1"></i> 2026</p>

                <h6 class="text-primary"><i class="bi bi-stars me-1"></i> Nuevas funcionalidades</h6>
                <ul class="mb-3">
                    <li><strong>Domain Manager:</strong> Gestion completa de dominios con Caddy + Cloudflare</li>
                    <li><strong>Domain Manager:</strong> Email Routing via Cloudflare</li>
                    <li><strong>Domain Manager:</strong> Registro y transferencia de dominios (OpenProvider)</li>
                    <li><strong>Domain Manager:</strong> DNS Manager para clientes</li>
                    <li><strong>Domain Manager:</strong> Panel de clientes con auto-registro</li>
                    <li><strong>WP Importer:</strong> Importador de WordPress via REST API (posts, paginas, categorias, tags, media, estilos)</li>
                    <li><strong>Core:</strong> Sistema multi-tenant con aislamiento completo</li>
                    <li><strong>Core:</strong> Cross-Publisher entre grupos editoriales</li>
                </ul>
            </div>
        </div>

    </div>
</div>
@endsection
