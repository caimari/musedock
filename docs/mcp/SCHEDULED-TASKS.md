# MCP del CMS y tareas programadas (sin nadie delante)

Qué hace el servidor MCP del CMS (`/mcp/cms`, `/mcp/cross-publisher`, `/mcp/news-aggregator`) para que ChatGPT, Claude u otra extensión lo usen en segundo plano.

## Sesión y tokens

- **Sin sesión**: no hay `Mcp-Session-Id`, ni SSE ni cookies; cada petición `POST` lleva su `Authorization: Bearer`. El `GET` devuelve 405.
- **Token de acceso**: 1 hora. **Token de refresco**: 30 días, de un solo uso, y cada refresco emite uno nuevo con otros 30 días.
- **Margen de gracia de 45 s**: si el cliente repite un refresco ya usado (se perdió la respuesta, reintento por red cortada) el CMS entrega un **par nuevo equivalente** sin revocar nada, hasta 3 veces (evento `token.refresh_replayed`). Pasado el margen, o con el refresco caducado, reutilizarlo **revoca toda la familia** y desactiva la conexión.
- No hay caducidad por inactividad: la conexión vive mientras se refresque al menos una vez cada 30 días.

## Límites

- **60 peticiones por minuto por conexión** (ventana fija). Al pasarse: HTTP `429`, cabecera `Retry-After: 60` y `{"error":"rate_limited"}`.
- Máximo **20 solicitudes pendientes** por conexión; petición ≤ 3 MB y respuesta ≤ 1 MB. No hay tope de llamadas simultáneas.

## Registro (auditoría)

- **`mcp.call`** por cada llamada autenticada: `client`, `method`, `tool` (si es `tools/call`), `result` (`ok`, `error` o `accepted`) y `ua` (User-Agent recortado a 120 caracteres y sin caracteres de control). **Nunca se guarda la IP.** Sirve para demostrar que una tarea se ejecutó sola y a qué hora.
- Otros eventos: `request.created`, `request.auto_approved`, `request.completed`, `tool.failed`, `catalog.served`, `connection.died`, `connection.notice_sent`, `client.auto_approval.updated`…
- **Conservación: 12 meses** (`MCP_EVENTS_RETENTION_MONTHS`, de 1 a 60). El cron de aprobaciones borra a diario lo anterior y deja un evento `events.purged`.
- **Último uso** y total de llamadas de cada conexión: Ajustes → MCP → Accesos.

## Solicitudes de escritura (`apply=true`)

- Caducan a los **10 minutos** si nadie las aprueba (salvo aprobación automática del acceso). `get_request_status` devuelve **`expired`** (con una nota) en vez de `pending`; una solicitud completada sigue `completed`.
- `get_request_status` busca por solicitud y conexión, no por sesión: una tarea puede pedir y otra consultar después, **con la misma conexión**.
- **`idempotency_key`** (8–128 caracteres, opcional salvo en páginas, colecciones y `create_and_publish_article`): repetir la misma petición devuelve la solicitud ya registrada (`duplicate_request: true`). Disponible en `create_draft`, `create_post`, `update_post`, `set_featured_image`, `save_translation` y `upload_image`. Reutilizarla con otro sitio, artículo, imagen, idioma o título se rechaza; si la solicitud caducó, usa otra clave. `publish_post` no la lleva.

## Marcas de las herramientas

Todas las herramientas llevan `readOnlyHint`, `destructiveHint`, `idempotentHint` y `openWorldHint`. Las `list_*`, `get_*` y `preview_*` son `readOnlyHint: true`; una prueba (`tests/mcp/annotations_checks.php`) falla si una herramienta nueva de lectura sale sin ella.

## Avisos cuando una conexión muere

Cuando una conexión deja de funcionar (refresco reutilizado pasado el margen, cambio de contraseña o de correo de la cuenta que la autorizó, o permiso retirado a esa cuenta) se registra `connection.died` y el cron envía un correo **al administrador que la autorizó** (como mucho uno cada 24 h por conexión). Explica el motivo y qué hacer; no lleva ningún secreto.

## Aprobación automática en tareas desatendidas

- Casillas **«vistas previas»** y **«subidas de imágenes»**: no permiten publicar.
- La casilla antigua de **artículos** sí cubre `publish_post` y `schedule_post`: no la marques en una conexión de tareas programadas salvo que quieras que publique sola.
- Recomendado para empezar: una conexión **solo de lectura** y sin casillas automáticas.
