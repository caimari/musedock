# `upload_image`: fotos originales por URL, optimización, créditos y trazabilidad

Todos los parámetros nuevos son **opcionales**: una llamada antigua (`url` o `base64` + `filename` + `alt_text`) funciona igual.

## Formato

Llamada (MCP `tools/call`, argumentos):

```json
{
  "site_id": 74,
  "url": "https://muserelay.com/dl/abc123?token=…",
  "filename": "Garry_Samunjan_Thoth_Portrait.jpg",
  "alt_text": "Retrato en blanco y negro de Garry Samunjan, con gafas, de frente.",
  "sha256": "c491515cfa1ddec402e6a8852018c08cfb6eea04bc1a2f327cf7fb9f152d5967",
  "caption": "Garry Samunjan, en su estudio.",
  "credit_author": "Irina Bondareva",
  "credit_holder": "Irina Bondareva",
  "credit_license": "Uso editorial autorizado por el artista",
  "usage": "featured",
  "origin": { "system": "muserelay", "message_id": "<abc@mail>", "attachment_index": 0, "sha256": "c491515c…" },
  "idempotency_key": "muserelay:abc@mail:0",
  "apply": true
}
```

| Parámetro | Tipo | Descripción |
|---|---|---|
| `site_id` | entero | Sitio (obligatorio si la conexión es de red). |
| `url` | texto (≤ 2000) | URL **HTTPS** de la imagen. Alternativa a `base64`. |
| `base64` | texto (≤ 2,8 M car.) | Imagen en base64, hasta 2 MB. Para fotos grandes usa `url`. |
| `filename`, `alt_text` | texto | Nombre y texto alternativo (**describe la imagen**, sin el crédito). |
| `sha256` | 64 hex | Huella esperada del archivo original: si no coincide, se rechaza. |
| `caption` | ≤ 500 | Pie de foto (campo propio). |
| `credit_author`, `credit_holder`, `credit_license` | ≤ 250 | Autor/fotógrafo, titular de derechos y licencia (campos propios). |
| `use_embedded_credits` | booleano | Si la foto trae esos datos en IPTC/XMP y no los indicas, se usan. Sin esto solo se **proponen**. |
| `usage` | `featured` \| `content` | `featured`: el HTML devuelto va sin `loading="lazy"` y con `fetchpriority="high"`. Por defecto `content`. |
| `origin` | objeto | `{system, message_id, attachment_index, sha256[, conversation_id, received_at]}`. |
| `idempotency_key` | 8–128 | Reintentar con la misma clave no sube otra imagen. |
| `apply` | booleano | `false` (por defecto): solo plan, **no descarga nada**. `true`: crea la solicitud de aprobación. |

## Qué pasa con la URL (puede ser un secreto)

- Con `apply=false` no se descarga nada y la respuesta solo muestra el dominio (`source_host`).
- Con `apply=true` el CMS descarga la imagen **una sola vez**, en ese momento, a un fichero privado (`storage/mcp-staging`, permisos 0700/0600). La solicitud guarda solo un identificador interno: **la URL no queda en la cola, ni en el historial, ni en los mensajes de error**.
- Solo HTTPS, sin credenciales; el dominio debe resolver a IPs públicas (protección SSRF con la IP fijada). Se permiten redirecciones **solo dentro del mismo dominio**; una a otro dominio se rechaza.
- El tipo se toma del **contenido** (JPEG, PNG, WebP o GIF), nunca de lo que diga el servidor.
- El fichero preparado se borra al ejecutar la solicitud y, si nadie la aprueba, a los 30 minutos.

Límites (ajustes globales del CMS, tabla `settings`):

| Ajuste | Por defecto | Rango |
|---|---|---|
| `mcp_image_max_mb` | 40 | 1–200 MB |
| `mcp_image_max_megapixels` | 40 | 4–100 MP |

## Optimización

La foto se guarda como **WebP** de hasta **1920 px de ancho**, sin ampliar nunca una imagen pequeña, con la **orientación EXIF corregida** y conservando la transparencia. Se generan variantes de **320, 640 y 960 px** (solo las más estrechas que la imagen). El **original no se conserva**. Si la versión de publicación no pesa menos y no hay que girarla, se guarda lo recibido tal cual. GIF y SVG no se tocan.

Política por sitio (tabla `tenant_settings`; sin ellos, valores por defecto):

| Ajuste | Por defecto | Rango |
|---|---|---|
| `img_opt_enabled` | 1 | 0/1 |
| `img_max_width` | 1920 | 640–4096 |
| `img_webp_quality` | 82 | 60–95 |
| `img_variant_widths` | `320,640,960` | de `320,480,640,800,960,1280,1600` |

GD no gestiona perfiles de color ICC: si el original traía uno distinto de sRGB se avisa en `optimization.color_profile_warning` y no se convierte.

Las variantes se piden con `?size=w320`, `?size=w640`… sobre la URL de la imagen (`/media/p/…/webp?size=w640`). Si falta una, se crea la primera vez que se pide.

## Respuesta (`get_request_status` → `result`)

```json
{
  "id": 6304, "site_id": 74, "status": "saved", "duplicate": false,
  "media": {
    "id": 6304, "filename": "Garry_Samunjan_Thoth_Portrait.webp", "mime_type": "image/webp",
    "alt_text": "Retrato en blanco y negro…", "caption": "Garry Samunjan, en su estudio.",
    "url": "/media/p/…/webp",
    "variants": [ {"width": 320, "height": 213, "bytes": 9400, "mime": "image/webp", "url": "/media/p/…/webp?size=w320"}, … ],
    "optimization": {"format": "webp", "quality": 82, "width": 1920, "height": 1281, "bytes": 244000, "original_bytes": 9000000, "reduction_percent": 97, "orientation_fixed": false, "processing": "done"},
    "credits": {"author": "Irina Bondareva", "holder": "Irina Bondareva", "license": "Uso editorial autorizado por el artista"},
    "embedded_credits": {"author": "…"},
    "source": {"sha256": "c491515c…", "bytes": 9000000, "mime": "image/jpeg", "width": 6000, "height": 4004, "via": "url", "host": "muserelay.com", "imported_at": "2026-12-10T…Z"},
    "origin": {"system": "muserelay", "message_id": "<abc@mail>", "attachment_index": 0, "sha256": "c491515c…"}
  },
  "html": "<figure><img src=\"…\" alt=\"…\" width=\"1920\" height=\"1281\" srcset=\"…?size=w320 320w, …, … 1920w\" sizes=\"(min-width: 1200px) 1200px, 100vw\" fetchpriority=\"high\" decoding=\"async\"><figcaption>Garry Samunjan, en su estudio. · Foto: Irina Bondareva</figcaption></figure>"
}
```

El plan (`apply=false` o `pending_approval`) incluye `sha256`, `bytes`, `width`, `height`, `mime_type`, `source`/`source_host`, los créditos indicados, `embedded_credits` (propuesta) y `duplicate_of` si el mismo archivo ya está importado.

## Duplicados e idempotencia

- **Mismo archivo** (huella del original recibido) ya importado en el sitio: el plan trae `duplicate_of` y, al ejecutar, devuelve la imagen existente (`duplicate: true`) sin subir otra ni modificarla.
- **`idempotency_key`** (o, sin clave, `origin.message_id` + adjunto): repetir la petición devuelve la solicitud ya registrada (`duplicate_request: true`, con su `status` y `result`). Si la clave se reutiliza con otro sitio o título, se rechaza. Tras un fallo o rechazo se usa otra clave.
- `create_draft` y `create_post` aceptan los mismos `idempotency_key` y `origin`; el origen de un borrador queda en el plan y el registro de la solicitud (la tabla de artículos no tiene campo para ello).

## Aprobación

La casilla **«Aprobar automáticamente las subidas de imágenes»** (`auto_approve_uploads`) del acceso la hace automática; sin ella, la aprueba una persona en Ajustes → MCP → Solicitudes, donde se ve una miniatura de la imagen ya descargada.

## Errores habituales

| Mensaje | Causa |
|---|---|
| La URL de la imagen debe ser HTTPS, sin credenciales ni espacios | URL no válida |
| La dirección de la imagen no es accesible o no es pública | SSRF / DNS |
| La imagen redirige a otro dominio: no se sigue | Redirección a otro host |
| La imagen supera el tamaño permitido (N MB) | Pasa de `mcp_image_max_mb` |
| La imagen supera la resolución permitida (N megapíxeles) | Pasa de `mcp_image_max_megapixels` |
| La huella SHA-256 … no coincide | `sha256` esperado distinto |
| La imagen preparada ya no está disponible | Caducó (30 min) o ya se usó: repetir con `apply=true` |
| Clave reutilizada con otros argumentos | Misma `idempotency_key`, otro sitio o título |
