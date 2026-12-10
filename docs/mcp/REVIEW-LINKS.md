# Enlaces de vista previa de borradores por MCP

Permiten enseñar un artículo a su autor **tal como se verá en la web, sin publicarlo**. Reutilizan el sistema de vista previa que ya tiene el editor del CMS (`BlogPreview`, tarjeta «Vista previa»): no hay un mecanismo paralelo.

## Qué es el enlace

- Dirección: `https://{dominio del sitio}/preview/{token}` (y `/preview/{token}/{idioma}` para cada traducción).
- El artículo **no cambia de estado**: sigue en borrador o pendiente.
- La página sale con `noindex,nofollow,noarchive` y sin Referer; no aparece en listados, RSS ni sitemaps.
- Caduca a los 7, 15 o 30 días (por defecto 15). Se desactiva solo al publicar el artículo o enviarlo a la papelera.
- Actualizar el borrador **conserva el mismo enlace**; renovar emite otro y el anterior deja de abrirse.
- Solo borradores y pendientes.

## Herramientas

| Herramienta | Tipo | Parámetros | Resultado |
|---|---|---|---|
| `get_review_link` | lectura | `post_id`, `site_id` (si la conexión es de red) | `status` (`none`, `active`, `expired`, `revoked`), caducidad, veces abierto, última apertura y `urls` (una por idioma) cuando está activo |
| `create_review_link` | escritura | `post_id`, `days` (7, 15 o 30), `site_id`, `apply` | Crea o renueva el enlace. No publica |
| `revoke_review_link` | escritura | `post_id`, `site_id`, `apply` | Desactiva el enlace al momento |

- `apply=false` devuelve el plan sin tocar nada. `apply=true` crea una solicitud.
- La URL **solo la devuelve `get_review_link`**: el resultado de la solicitud no la repite, para que el secreto no quede copiado en la cola ni en el historial.

### Flujo habitual

1. Crear el borrador (`create_draft` o `create_post` con `status=draft`).
2. `create_review_link` con `apply=true`.
3. Cuando la solicitud esté completada, `get_review_link` y enviar la URL al autor.
4. Si pide cambios: `update_draft` (el enlace no cambia) y avisarle.
5. Publicar solo cuando el usuario lo ordene.

## Permisos y aprobación

- Permiso propio en cada acceso: **«Enlaces de vista previa de borradores»** (`musedock-cms:posts:review-link`). No sale marcado por defecto y no modifica los accesos existentes.
- Casilla **«Aprobar automáticamente los enlaces de vista previa»** (`auto_approve_review`): si está activa, crear, renovar y revocar no esperan a una persona. Es independiente de las demás casillas y no autoriza a publicar.
- Casilla **«Aprobar automáticamente las subidas de imágenes»** (`auto_approve_uploads`): cubre `upload_image` (base64 o URL). Desactivada por defecto.
- Sin esas casillas, las solicitudes las aprueba una persona en Ajustes → MCP → Solicitudes.
- Aislamiento: el artículo debe pertenecer al sitio indicado y autorizado en la conexión.

## Errores habituales

| Mensaje | Causa |
|---|---|
| Artículo no encontrado en este sitio | El `post_id` no existe o es de otro sitio |
| Solo un artículo en borrador o pendiente… | El artículo ya está publicado o en la papelera |
| Los días de validez son 7, 15 o 30 | `days` fuera de la lista |
| Este artículo no tiene un enlace… activo que revocar | No hay enlace activo |
| Los enlaces de vista previa no están disponibles | Falta la tabla de vistas previas o la clave de la aplicación |
