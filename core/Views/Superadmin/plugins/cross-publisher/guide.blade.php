@extends('layouts.app')

@section('title', 'Cross-Publisher - Guía')

@section('content')
<div class="container-fluid px-4 pt-4"><section class="card"><div class="card-body"><h2 class="h5">{{ __('instruction_groups.help_title') }}</h2><p>{{ __('instruction_groups.help_body') }}</p><p>{{ __('instruction_groups.help_actions') }}</p><a href="/musedock/cross-publisher/instruction-groups">{{ __('instruction_groups.title') }}</a></div></section></div>
<div class="container-fluid px-4 pt-4"><section class="card" id="sources-pending-checks"><div class="card-body"><h2 class="h5">{{ __('post_sources.help_title') }}</h2><p>{{ __('post_sources.help_body') }}</p><a href="/musedock/cross-publisher/pending-checks">{{ __('post_sources.network_title') }}</a></div></section></div>
<style>
    .cp-guide h2 { font-size: 1.15rem; margin-top: 2rem; margin-bottom: .75rem; padding-bottom: .35rem; border-bottom: 1px solid var(--bs-border-color, #dee2e6); }
    .cp-guide h3 { font-size: 1rem; margin-top: 1.25rem; }
    .cp-guide p, .cp-guide li { line-height: 1.6; }
    .cp-guide .cp-toc a { text-decoration: none; }
    .cp-guide .cp-flow { display: flex; flex-wrap: wrap; gap: .5rem; align-items: stretch; }
    .cp-guide .cp-flow .cp-step { flex: 1 1 160px; border: 1px solid var(--bs-border-color, #dee2e6); border-radius: .5rem; padding: .75rem; background: var(--bs-body-bg, #fff); }
    .cp-guide .cp-flow .cp-step strong { display: block; margin-bottom: .25rem; }
    .cp-guide .cp-step .cp-num { display: inline-flex; width: 1.6rem; height: 1.6rem; border-radius: 50%; align-items: center; justify-content: center; background: #0d6efd; color: #fff; font-size: .8rem; margin-bottom: .35rem; }
    .cp-guide pre { background: #f6f8fa; border-radius: .4rem; padding: .75rem 1rem; white-space: pre-wrap; font-size: .85rem; }
    .cp-guide table { font-size: .9rem; }
</style>

<div class="container-fluid p-4 cp-guide">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h1 class="h3 mb-1"><i class="bi bi-book me-2"></i>Guía del Cross-Publisher</h1>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="/musedock/cross-publisher">Cross-Publisher</a></li>
                    <li class="breadcrumb-item active">Guía</li>
                </ol>
            </nav>
        </div>
        <div class="d-flex gap-2">
            <a href="/musedock/cross-publisher/posts" class="btn btn-primary"><i class="bi bi-search me-1"></i>Explorar posts</a>
            <a href="/musedock/cross-publisher/queue" class="btn btn-outline-primary"><i class="bi bi-list-task me-1"></i>Cola</a>
            <a href="/musedock/cross-publisher/settings" class="btn btn-outline-secondary"><i class="bi bi-gear me-1"></i>Configuración</a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-3 order-lg-2">
            <div class="card position-sticky" style="top: 1rem;">
                <div class="card-body cp-toc small">
                    <strong class="d-block mb-2">Contenido</strong>
                    <ol class="ps-3 mb-0">
                        <li><a href="#para-que">Para qué sirve</a></li>
                        <li><a href="#conceptos">Conceptos</a></li>
                        <li><a href="#paso-a-paso">Paso a paso desde el panel</a></li>
                        <li><a href="#ia">Qué escribe la IA</a></li>
                        <li><a href="#citas">Citas fieles</a></li>
                        <li><a href="#idiomas">Medios con varios idiomas</a></li>
                        <li><a href="#sugerencias">Medios sugeridos</a></li>
                        <li><a href="#espera">Espera y «Sin espera»</a></li>
                        <li><a href="#imagenes">Imágenes</a></li>
                        <li><a href="#revision">Revisar y publicar</a></li>
                        <li><a href="#mcp">Uso por MCP (IA)</a></li>
                        <li><a href="#cola">La cola y el cron</a></li>
                        <li><a href="#no-hace">Lo que no hace</a></li>
                        <li><a href="#problemas">Problemas frecuentes</a></li>
                    </ol>
                </div>
            </div>
        </div>

        <div class="col-lg-9 order-lg-1">
            <div class="card"><div class="card-body">

            <h2 id="para-que" class="mt-0">1. Para qué sirve</h2>
            <p>El Cross-Publisher lleva contenido de un sitio de la red a otros sitios (los <strong>medios</strong>) sin crear contenido duplicado que Google penalice.</p>
            <div class="alert alert-primary mb-3">
                <strong>Regla de oro:</strong> cada pieza tiene <strong>un solo original</strong>. La entrevista completa vive en la web del festival; los medios publican <strong>otra cosa</strong> (un artículo propio que la resume y enlaza al original), nunca el mismo texto.
            </div>
            <p class="mb-0">Así el original posiciona, cada medio gana un artículo propio indexable y el entrevistado recibe enlaces desde varios sitios hacia su entrevista.</p>

            <h2 id="conceptos">2. Conceptos</h2>
            <table class="table table-sm align-middle">
                <tbody>
                    <tr><th style="width:28%">Origen</th><td>El sitio donde está el artículo original. Puede ser cualquier sitio activo, también festivales sin grupo.</td></tr>
                    <tr><th>Destino (medio)</th><td>Sitio que recibe la versión. Solo sitios que pertenecen a un <a href="/musedock/cross-publisher/groups">{{ __('instruction_groups.publishing') }}</a>.</td></tr>
                    <tr><th>Resumen editorial</th><td>Modo recomendado. La IA escribe un artículo nuevo para el medio, en su idioma, con citas cortas y enlace al original. <strong>Único modo permitido para entrevistas.</strong></td></tr>
                    <tr><th>Copia</th><td>El mismo texto (o traducido) con crédito al original. Solo para noticias que no sean entrevistas. Si se usa, conviene activar el canonical al original en Configuración.</td></tr>
                    <tr><th>Cola</th><td>Lista de encargos pendientes. El cron la revisa cada minuto.</td></tr>
                    <tr><th>Relación</th><td>Vínculo original ↔ versión que se crea al terminar. Evita repetir el mismo encargo para el mismo medio.</td></tr>
                    <tr><th>Fuente original (<code>source_url</code>)</th><td>Campo del artículo derivado que apunta al original. La web lo declara a Google (<code>isBasedOn</code>). Es lo que marca un artículo como «resumen» y lo protege de sincronizaciones.</td></tr>
                </tbody>
            </table>

            <h2 id="paso-a-paso">3. Paso a paso desde el panel</h2>
            <div class="cp-flow mb-3">
                <div class="cp-step"><span class="cp-num">1</span><strong>Publica el original</strong>La entrevista completa, en la web del festival.</div>
                <div class="cp-step"><span class="cp-num">2</span><strong>Explorar posts</strong>Filtra por el sitio de origen y busca el artículo.</div>
                <div class="cp-step"><span class="cp-num">3</span><strong>Llevar a otros medios</strong>Botón <i class="bi bi-share"></i> de la fila. Elige modo, ángulo y destinos.</div>
                <div class="cp-step"><span class="cp-num">4</span><strong>Cola</strong>Se crea un encargo por medio. Espera {{ $delayHours }} h (o no, con «Sin espera»).</div>
                <div class="cp-step"><span class="cp-num">5</span><strong>Borrador</strong>La IA escribe una versión por medio y la deja en borrador.</div>
                <div class="cp-step"><span class="cp-num">6</span><strong>Revisa y publica</strong>Desde el blog de cada medio.</div>
            </div>
            <h3>En la ventana «Llevar a otros medios»</h3>
            <ul>
                <li><strong>Modo:</strong> «Resumen editorial» (siempre en entrevistas; la copia aparece desactivada) o «Copia».</li>
                <li><strong>Ángulo editorial (opcional):</strong> una instrucción extra para la IA, hasta 600 caracteres. Ejemplos: «céntrate en que es su ópera prima», «destaca la banda sonora», «enfoca desde el público mexicano». Sin ángulo, la IA elige el enfoque más interesante para ese medio.</li>
                <li><strong>Sin espera:</strong> ver <a href="#espera">sección 8</a>.</li>
                <li><strong>Destinos:</strong> marca los medios. Los que salen con la etiqueta <span class="badge bg-success">Sugerido</span> encajan con las reglas de reparto y vienen ya marcados; puedes desmarcarlos o marcar otros.</li>
                <li><strong>Idiomas:</strong> debajo de cada medio con más de un idioma activo sale «Escribir en … y además en:» con sus otros idiomas, marcados. Desmarca los que no quieras (ver <a href="#idiomas">sección 6</a>).</li>
            </ul>
            <p class="mb-0">Al confirmar, cada medio recibe <strong>su propio encargo</strong>: si eliges tres medios, la IA escribirá tres artículos distintos.</p>

            <h2 id="ia">4. Qué escribe la IA</h2>
            <p>Para cada medio, la IA (el proveedor configurado en Configuración) recibe el original y escribe:</p>
            <ul>
                <li>un <strong>título nuevo</strong> y un artículo de <strong>350–600 palabras</strong> en tercera persona, en el <strong>idioma del medio</strong> (idioma por defecto del sitio de destino);</li>
                <li>como mucho <strong>3 citas cortas y fieles</strong> del entrevistado, en <code>blockquote</code> (ver <a href="#citas">sección 5</a>); el resto, en estilo indirecto y sin comillas;</li>
                <li>extracto, título y descripción SEO y palabras clave;</li>
                <li>sin inventar datos (fechas, premios, cifras) que no estén en el original y sin enlaces propios.</li>
            </ul>
            <p>Después, el código (no la IA) añade al final el enlace «Lee la entrevista completa en …» al original, y guarda <code>source_url</code>.</p>
            <h3>Controles automáticos</h3>
            <ul class="mb-0">
                <li>Si el texto cita literalmente <strong>más de 120 palabras</strong> del original, se rechaza (sería casi una copia).</li>
                <li>Si la IA mezcla <strong>otro alfabeto</strong> (chino, cirílico, árabe…) que no estaba en el original, o no respeta las reglas de las citas, se le devuelve el texto diciéndole qué falló y lo repite, hasta 3 intentos; si sigue fallando, el encargo queda como <em>fallido</em>.</li>
                <li>El HTML se limpia antes de guardar.</li>
                <li><strong>Etiquetas:</strong> la IA que escribe (la del CMS o la conectada por MCP) propone 4–8 en el idioma del medio; solo si no llega ninguna se copian las del original.</li>
                <li><strong>Categoría:</strong> cada resumen cae en la categoría fija del medio: los de entrevistas, por defecto en <strong>«Creadores»</strong> en el idioma del medio (sirve para cineastas, compositores, productores o artistas); los de otras piezas, sin categoría fija. Se cambia en <a href="/musedock/cross-publisher/settings">Configuración → Categoría de los resúmenes editoriales</a>, en general o por medio (<code>-</code> = ninguna). Si no existe en el medio, se crea, y la automática recibe una descripción en el idioma del medio (se puede editar en Blog → Categorías). Ponerla en el menú del medio es manual (en los menús del sitio), con el enlace <code>/blog/category/creadores</code>. No se admite «Entrevistas»: el sistema reconoce por ella las entrevistas originales y trataría el resumen como una.</li>
            </ul>

            <h2 id="citas">5. Citas fieles</h2>
            <p>Las citas son palabras del artista y no se pueden cambiar. Eso no queda solo en manos de la IA: <strong>el código lo comprueba</strong> antes de guardar nada.</p>
            <table class="table table-sm align-middle">
                <thead><tr><th style="width:34%">Caso</th><th>Qué se hace</th></tr></thead>
                <tbody>
                    <tr><td>El medio escribe en el idioma del original (p. ej. entrevista en inglés, medio en inglés)</td><td>Cada cita tiene que estar <strong>tal cual</strong> en la entrevista (sin contar mayúsculas y puntuación; un «…» puede saltar un trozo). Si una palabra no coincide, se rechaza.</td></tr>
                    <tr><td>El medio escribe en otro idioma (p. ej. entrevista en inglés, medio en castellano)</td><td>La IA traduce la cita palabra por palabra y entrega <strong>además la frase original</strong> de la que sale; el código comprueba que esa frase existe tal cual en la entrevista. Así la traducción siempre parte de algo que el artista dijo de verdad. Debajo de cada cita sale una nota pequeña: <em>«Traducido del inglés. La cita original está en la entrevista completa.»</em></td></tr>
                    <tr><td>Frases entre comillas dentro de los párrafos</td><td>No se admiten si no son literales del original (en otro idioma, nunca): lo que dijo el artista va en las citas o se cuenta en estilo indirecto («explica que…»). Una palabra o expresión corta entre comillas sí vale.</td></tr>
                    <tr><td>Opiniones</td><td>La IA no puede atribuir al artista opiniones o sentimientos que no estén en la entrevista; las valoraciones son del medio.</td></tr>
                </tbody>
            </table>
            <p class="mb-0">La traducción de una cita es fiel, pero literal no puede ser: <strong>revísala</strong> igualmente al publicar, comparándola con la entrevista si el texto es delicado.</p>

            <h2 id="idiomas">6. Medios con varios idiomas</h2>
            <p>Si el medio tiene activos varios idiomas (Ajustes → Idiomas del sitio), el resumen puede salir en todos ellos <strong>dentro del mismo artículo</strong>:</p>
            <ol>
                <li>La IA escribe el artículo en el <strong>idioma principal</strong> del medio.</li>
                <li>Ese mismo artículo se <strong>traduce fielmente</strong> a cada idioma marcado. No es otro artículo, sino la versión en ese idioma, enlazada con la principal (como /blog/… y /en/blog/…), así que no compite con ella en Google.</li>
                <li>Las citas de cada traducción salen de la <strong>frase original</strong>, no de la versión ya traducida. En el idioma de la entrevista, el código pone la frase original exacta.</li>
                <li>Cada idioma lleva su título, extracto, SEO, URL propia y el enlace final en su idioma («Read the full interview at…»).</li>
            </ol>
            <ul class="mb-0">
                <li><strong>Sitios con el idioma fijado</strong> (ajuste «forzar idioma», p. ej. un medio solo en castellano aunque tenga el inglés activo): solo publican en ese idioma y una ruta /en/… lleva a la versión sin prefijo. Para ellos no se ofrecen traducciones, y por MCP se rechazan explicando por qué. Si quieres que un medio así tenga versión inglesa, primero quita el idioma fijado en sus ajustes.</li>
                <li>Todo queda en <strong>borrador</strong>; las traducciones se revisan en Blog → el artículo → Traducciones.</li>
                <li>Cada idioma es otra llamada a la IA: un resumen con traducción tarda de 2 a 6 minutos. Por eso esos encargos los hace siempre el cron; el botón «Procesar» avisa y lo deja al cron.</li>
                <li>Si se guarda todo junto y algo falla, no queda un artículo a medias: o se crea con todas sus traducciones, o el encargo queda fallido.</li>
                @if (empty($extraLanguagesAvailable))
                    <li class="text-warning-emphasis">En este servidor aún falta la migración <code>2026_11_11_200000_add_extra_languages_to_cross_publish_queue</code>: mientras tanto el resumen sale solo en el idioma principal y no aparecen las casillas de idiomas.</li>
                @endif
            </ul>

            <h2 id="sugerencias">7. Medios sugeridos</h2>
            <p>No lo decide la IA: son <strong>reglas de palabras</strong> que se configuran en <a href="/musedock/cross-publisher/settings">Configuración → Reglas de reparto</a>, una lista por medio.</p>
            <ul>
                <li>Se buscan en las <strong>etiquetas, categorías y título</strong> del original, sin distinguir mayúsculas ni tildes y por palabra completa.</li>
                <li>Si alguna coincide, ese medio sale marcado como <span class="badge bg-success">Sugerido</span> y ordenado primero.</li>
                <li>Ejemplo: un medio dedicado a directoras con la regla <code>women directors, directora, directoras</code> se sugerirá para cualquier entrevista que lleve la etiqueta «Women Directors».</li>
            </ul>
            <p class="mb-0">Consejo: pon las etiquetas con cuidado en el original (país, temática, «Women Directors», «Music Video»…). De ellas depende la sugerencia.</p>

            <h2 id="espera">8. Espera de {{ $delayHours }} h y «Sin espera»</h2>
            <p>Por defecto, el resumen <strong>no se genera hasta {{ $delayHours }} h después de publicarse el original</strong>. Así Google indexa primero el original y lo reconoce como fuente.</p>
            <ul>
                <li><strong>Sin espera:</strong> casilla en la ventana «Llevar a otros medios». Márcala solo si ya has comprobado que Google tiene indexado el original (por ejemplo, en Search Console o buscando <code>site:</code> + la URL). El borrador se genera en 1–2 minutos.</li>
                <li>El original tiene que estar <strong>publicado</strong>; un borrador nunca se resume.</li>
                <li>El botón «Procesar» de la cola también respeta la espera: si aún no toca, avisa de la fecha.</li>
                <li>Por MCP se elige igual, con el parámetro <code>skip_delay</code> (ver <a href="#mcp">sección 11</a>).</li>
            </ul>
            <h3>Cuánto tarda de verdad</h3>
            <table class="table table-sm align-middle">
                <thead><tr><th style="width:38%">Caso</th><th>Tiempo hasta tener el borrador</th></tr></thead>
                <tbody>
                    <tr><td>«Sin espera», un medio, cola vacía</td><td>1–2 minutos: hasta un minuto a que pase el cron y alrededor de un minuto de la IA. Si la IA tiene que repetir por no respetar las citas, algo más.</td></tr>
                    <tr><td>Con traducciones a otros idiomas del medio</td><td>Un par de minutos más por idioma (2–6 minutos en total).</td></tr>
                    <tr><td>«Sin espera», varios medios</td><td>Uno detrás de otro, alrededor de un minuto por medio (tres medios ≈ 3–4 minutos).</td></tr>
                    <tr><td>Ya hay otros encargos listos en la cola</td><td>Van por orden de llegada, hasta 20 por pasada y nunca dos procesos a la vez; el tuyo espera su turno.</td></tr>
                    <tr><td>Sin marcar «Sin espera»</td><td>{{ $delayHours }} h desde la publicación del original (más 1–2 minutos). Mientras espera no ocupa sitio ni retrasa a los demás.</td></tr>
                    <tr><td>Botón «Procesar» en la cola</td><td>En el acto, en esa misma página (si ya ha pasado la espera o es «Sin espera»), salvo que lleve traducciones: esas las hace el cron.</td></tr>
                </tbody>
            </table>
            @if (!$skipDelayAvailable)
                <div class="alert alert-warning mb-0 small">
                    La casilla «Sin espera» aún no está disponible en este servidor: falta ejecutar la migración
                    <code>2026_11_11_140000_add_skip_delay_to_cross_publish_queue</code>. Mientras tanto, todos los resúmenes esperan {{ $delayHours }} h.
                </div>
            @endif

            <h2 id="imagenes">9. Imágenes</h2>
            <ul class="mb-0">
                <li>La <strong>imagen destacada</strong> del original se reutiliza en el resumen (si «Copiar imagen destacada» está activo en Configuración). Es la misma imagen, no una copia: se sirve desde cualquier dominio de la red.</li>
                <li><strong>Imágenes del cuerpo del original</strong> (retrato, fotogramas, obra, laureles): quien escribe (la IA del CMS o la conectada por MCP) recibe la lista numerada con su descripción y puede colocar <strong>un retrato</strong>, que sale flotado a la derecha entre el texto, y <strong>hasta 4 imágenes más</strong> a todo el ancho, cada una con su pie en el idioma del medio. El sistema comprueba que existan en el original y que no se repitan, y monta la figura; se abren en grande al pulsarlas. Son las mismas imágenes del original, no copias.</li>
                <li><strong>Enlaces del artista o de la obra:</strong> si el original tiene enlaces a redes (Instagram, Facebook, X…), tráiler, IMDb o la web oficial, el resumen los muestra al final en un bloque «Enlaces» con botones. Por MCP se pueden añadir otros reales (<code>links</code>: <code>"Etiqueta | https://…"</code>) o quitar los del original (<code>source_links=false</code>). Los enlaces internos del festival no se incluyen.</li>
                <li><strong>Biografía:</strong> al final puede añadir un apartado breve «Sobre …» con los datos de la biografía del original, contados con sus palabras. No se añaden datos de fuera: si quieres ampliarla, hazlo al revisar.</li>
                <li>Por MCP, <code>get_editorial_brief</code> devuelve las imágenes en <code>images</code>; en el texto se colocan con <code>&lt;figure data-image="N"&gt;&lt;figcaption&gt;pie&lt;/figcaption&gt;&lt;/figure&gt;</code>. Las traducciones llevan las mismas imágenes con el pie traducido.</li>
            </ul>

            <h2 id="revision">10. Revisar y publicar</h2>
            <p>Todo resumen se crea en <strong>borrador</strong> en el blog del medio de destino. Ábrelo desde Blog → Artículos de ese sitio y revisa:</p>
            <ol>
                <li>que las citas estén bien atribuidas y, si van traducidas, que la traducción diga lo mismo que el original;</li>
                <li>si tiene traducciones, también cada idioma (Traducciones del artículo);</li>
                <li>que no haya datos inventados ni palabras raras (la IA a veces pega palabras o cuela otro idioma);</li>
                <li>título, extracto y SEO;</li>
                <li>imagen destacada y, si quieres, alguna foto en el cuerpo;</li>
                <li>que el campo <strong>Fuente original</strong> apunte al original (viene puesto) y que <strong>no</strong> tenga canonical.</li>
            </ol>
            <p class="mb-0">Luego publícalo. Sincronizar o «Readaptar con IA» nunca sobrescriben un resumen ya creado: tus correcciones se conservan.</p>

            <h2 id="mcp">11. Uso por MCP (una IA conectada al panel)</h2>
            <p>Lo mismo se puede encargar desde un asistente de IA (Claude u otro) conectado por MCP a la conexión <strong>Cross Publisher</strong> del CMS.</p>
            <h3>Requisitos</h3>
            <ul>
                <li>Conexión activa en <a href="/musedock/settings/mcp?resource=plugin%3Across-publisher">Ajustes → MCP → Cross Publisher</a>, con borradores permitidos.</li>
                <li>Cliente con el permiso «Copiar artículos a otros sitios como borradores y encargar resúmenes editoriales» y con los medios de destino autorizados.</li>
            </ul>
            <h3>Quién escribe: la IA conectada (por defecto) o la del CMS</h3>
            <table class="table table-sm align-middle">
                <thead><tr><th style="width:24%">Modo</th><th>Cómo funciona</th><th style="width:26%">Coste</th></tr></thead>
                <tbody>
                    <tr><td><strong>La IA conectada</strong> (por defecto)</td><td>Claude, ChatGPT o la que use el MCP lee el original con <code>get_editorial_brief</code>, escribe ella el artículo (y las traducciones) y lo entrega con <code>create_editorial_summary</code>. El CMS no escribe nada: <strong>comprueba</strong> citas, longitud, enlaces y alfabeto con las mismas reglas, y si algo falla lo rechaza diciendo qué corregir; la IA lo arregla y lo vuelve a enviar. Si pasa, el borrador se crea al momento.</td><td>Sin gasto de API del servidor: lo paga la suscripción de esa IA.</td></tr>
                    <tr><td><strong>La IA del CMS</strong> (forzado)</td><td>Solo si se lo pides expresamente («que lo escriba la IA del CMS»): <code>queue_editorial_summary</code> lo deja en la cola y lo escribe el proveedor de Configuración (hoy MiniMax), como desde el panel.</td><td>Gasta la API configurada en el CMS.</td></tr>
                </tbody>
            </table>
            <h3>Herramientas</h3>
            <table class="table table-sm align-middle">
                <thead><tr><th style="width:30%">Herramienta</th><th>Qué hace</th></tr></thead>
                <tbody>
                    <tr><td><code>list_sites</code></td><td>Lista los medios autorizados con su <code>site_id</code>.</td></tr>
                    <tr><td><code>get_editorial_brief</code></td><td>Paso 1 del modo por defecto. Devuelve el texto del original, el medio, sus idiomas (<code>languages</code> opcional, p. ej. <code>["all"]</code>), las reglas exactas y si ya han pasado las {{ $delayHours }} h. Solo lectura.</td></tr>
                    <tr><td><code>create_editorial_summary</code></td><td>Paso 2. Entrega título, extracto, <code>content</code> (HTML), SEO, <code>tags</code> (etiquetas en el idioma del medio), opcionalmente <code>category</code> (una categoría más; la fija se pone sola) y, si hay más idiomas, <code>translations</code> = <code>{"en": {title, excerpt, content, …}}</code>. El plan (<code>apply=false</code>) ya hace todas las comprobaciones; con <code>apply=true</code> crea el borrador (con traducciones, enlace al original, etiquetas y relación). Con el original de menos de {{ $delayHours }} h exige <code>skip_delay=true</code>. En la cola aparece como completado, con el ángulo «[MCP] Escrito por la IA conectada» y 0 tokens.</td></tr>
                    <tr><td><code>queue_editorial_summary</code></td><td>Solo para forzar la IA del CMS. Encarga un resumen editorial para <strong>un</strong> medio. Parámetros: <code>site_id</code> (medio de destino), <code>post_id</code> <em>o</em> <code>source_url</code> (URL pública del original), <code>angle</code> (opcional), <code>skip_delay</code> (opcional, solo si el original ya está indexado). Mismas reglas que el panel: destino de un grupo, borrador, espera y sin encargos repetidos.</td></tr>
                    <tr><td><code>copy_draft</code></td><td>Copia literal como borrador. <strong>Rechaza entrevistas</strong>: para ellas usa <code>queue_editorial_summary</code>.</td></tr>
                </tbody>
            </table>
            <h3>Borrador o publicado al momento</h3>
            <ul>
                <li><strong>Por defecto, borrador</strong>, para revisarlo tú.</li>
                <li><strong>Publicar directamente:</strong> si se lo pides a la IA («… y publícalo directamente»), usa <code>publish=true</code> en <code>create_editorial_summary</code> (o en <code>queue_editorial_summary</code>, que lo publica cuando lo escribe). Las traducciones salen publicadas a la vez.</li>
                <li>Requisitos, igual que para publicar cualquier artículo por MCP: en <a href="/musedock/settings/mcp?resource=plugin%3Across-publisher">Ajustes → MCP → Cross Publisher</a>, la conexión con <strong>«Permitir publicar»</strong> activado y el cliente con el permiso de <strong>publicar artículos</strong>. Sin eso se rechaza («Publicación no autorizada») y se puede pedir en borrador.</li>
                <li>Las comprobaciones de citas, enlaces y longitud son las mismas, y la regla de las {{ $delayHours }} h también: publicar al momento solo con el original ya indexado (<code>skip_delay</code>) o pasadas las {{ $delayHours }} h. Lo que nadie revisa es la redacción: úsalo con la IA en la que confíes.</li>
            </ul>
            <h3>Inmediato o con espera de {{ $delayHours }} h</h3>
            <ul>
                <li><strong>Sin <code>skip_delay</code></strong>, o con <code>skip_delay=false</code>: espera {{ $delayHours }} h desde la publicación del original (lo normal).</li>
                <li><strong>Con <code>skip_delay=true</code></strong>: se genera en 1–2 minutos.</li>
                <li>A la IA basta con decírselo en la petición: «… <strong>sin espera</strong>, ya está indexada». La propia herramienta le indica que solo lo use si el usuario confirma que el original ya está indexado en Google.</li>
                <li>El <strong>plan</strong> que devuelve antes de crear el encargo dice cuándo se generará («en 1–2 minutos» o «a partir del día y hora UTC»).</li>
            </ul>
            <p>Como el resto de herramientas MCP que escriben, primero devuelven un <strong>plan</strong> (<code>apply=false</code>); con <code>apply=true</code> crean una solicitud que se aprueba en Ajustes → MCP, salvo que el cliente tenga la aprobación automática de artículos activada.</p>
            <h3>Ejemplo de petición a la IA</h3>
            <pre>Lleva https://festival.example/blog/entrevista-con-la-directora a los medios
de directoras y de cultura en español. Ángulo: su primera película.
Ya está indexada en Google, sin espera.</pre>
            <p>La IA buscará los <code>site_id</code> con <code>list_sites</code> y, por cada medio, pedirá el encargo con <code>get_editorial_brief</code>, escribirá el artículo y la versión inglesa y los entregará con <code>create_editorial_summary</code>. Los borradores aparecen igual que si lo hubieras encargado desde el panel.</p>
            <p class="mb-0">Para que lo escriba la IA del CMS, añade: «… que lo escriba la IA del CMS».</p>

            <h2 id="cola">12. La cola y el cron</h2>
            <ul>
                <li>El cron <code>cli/cron-cross-publisher.php</code> se ejecuta cada minuto y procesa hasta 20 encargos listos; si no hay nada listo termina al instante. Cada resumen tarda alrededor de un minuto en escribirse. El botón «Procesar» de la cola lo lanza en el acto.</li>
                <li><strong>Estados:</strong> <span class="badge bg-warning text-dark">pendiente</span> (esperando su hora o el cron), <span class="badge bg-info text-dark">procesando</span>, <span class="badge bg-success">completado</span> (borrador creado; el ID aparece en la fila), <span class="badge bg-danger">fallido</span> (el motivo aparece en la fila; se puede reintentar).</li>
                <li>Un encargo para el mismo original y el mismo medio no se puede duplicar mientras esté en cola o ya exista la versión.</li>
                <li>El panel <a href="/musedock/cross-publisher/relations">Relaciones</a> muestra qué original tiene versión en qué medio.</li>
            </ul>

            <h2 id="no-hace">13. Lo que no hace</h2>
            <ul class="mb-0">
                <li>No publica solo: todo resumen queda en borrador, salvo que por MCP se pida expresamente publicarlo y la conexión lo permita (<a href="#mcp">sección 11</a>).</li>
                <li>No copia entrevistas enteras a otros medios (ni desde el panel, ni por API, ni por MCP).</li>
                <li>No reescribe con IA una entrevista («Readaptar» está bloqueado para entrevistas).</li>
                <li>No escribe en sitios que no estén en un {{ __('instruction_groups.publishing') }}.</li>
                <li>No publica directamente en la web del festival: el original se crea en su propio blog (a mano, o con el MCP de ese sitio).</li>
            </ul>

            <h2 id="problemas">14. Problemas frecuentes</h2>
            <table class="table table-sm align-middle mb-0">
                <thead><tr><th style="width:38%">Lo que ves</th><th>Por qué y qué hacer</th></tr></thead>
                <tbody>
                    <tr><td>El encargo sigue «pendiente» horas después</td><td>Está esperando las {{ $delayHours }} h desde la publicación del original. Mira la fecha del original; o vuelve a encargarlo con «Sin espera» si ya está indexado.</td></tr>
                    <tr><td>Fallido: «La IA no respetó las reglas tras 3 intentos: …»</td><td>Tras el motivo va lo que falló: una cita que no está así en el original, frases entre comillas que el artista no dijo, una cita traducida sin su frase original u otro alfabeto. Pulsa <i class="bi bi-arrow-clockwise"></i> Reintentar; si se repite, cambia de proveedor de IA en Configuración (unos modelos siguen mejor las reglas que otros).</td></tr>
                    <tr><td>Fallido: «Traducción a …: la IA no respetó las reglas…»</td><td>Lo mismo, en la traducción a otro idioma del medio (p. ej. cambió el número de citas). No se ha creado nada: al reintentar se escribe todo de nuevo.</td></tr>
                    <tr><td>«Rechazado (es): …» al entregar por MCP</td><td>El texto que escribió la IA conectada no cumple una regla (cita no literal, cita traducida sin <code>&lt;original&gt;</code>, comillas inventadas, enlaces, longitud, nº de citas en una traducción). No se ha guardado nada: la IA debe corregir lo que dice el mensaje y volver a enviarlo.</td></tr>
                    <tr><td>«El medio no tiene activo el idioma …» (MCP)</td><td>Se pidió en <code>languages</code> un idioma que el medio no tiene activo. Actívalo en el sitio o quítalo de la petición.</td></tr>
                    <tr><td>Fallido: «La IA mezcló otro alfabeto…» (encargos antiguos)</td><td>La IA mezcló otro idioma dos veces seguidas. Pulsa <i class="bi bi-arrow-clockwise"></i> Reintentar en la cola; si persiste, prueba con un ángulo más concreto o cambia de proveedor de IA en Configuración.</td></tr>
                    <tr><td>Fallido: «El resumen cita demasiado texto literal…»</td><td>La IA copió demasiado texto literal. Reintenta; un ángulo concreto ayuda a que escriba más por su cuenta.</td></tr>
                    <tr><td>«Las entrevistas no se copian enteras»</td><td>Se eligió el modo Copia (o <code>copy_draft</code>) con una entrevista. Usa «Resumen editorial».</td></tr>
                    <tr><td>Fallido: «Error de red (cURL): Operation timed out…»</td><td>La IA tardó demasiado en responder. El cron espera hasta 4 minutos por resumen; el botón «Procesar» de la página, como mucho 100 segundos (la web corta a los 120). Pulsa Reintentar: lo cogerá el cron en el siguiente minuto.</td></tr>
                    <tr><td>Fallido: «No hay proveedor de IA configurado…»</td><td>Elige el proveedor de IA en Configuración.</td></tr>
                    <tr><td>Un medio no aparece como destino</td><td>No está en ningún {{ __('instruction_groups.publishing') }} o no está activo. {{ __('instruction_groups.publishing') }}.</td></tr>
                    <tr><td>No aparece la casilla «Sin espera»</td><td>Falta la migración indicada en la sección 8.</td></tr>
                    <tr><td>No aparecen las casillas de idiomas en un medio</td><td>El medio tiene un solo idioma activo, o falta la migración indicada en la sección 6.</td></tr>
                </tbody>
            </table>

            </div></div>
        </div>
    </div>
</div>
@endsection
