# API v1 — Convenciones y endpoints

Contrato HTTP del sistema del taller. Las mismas convenciones aplican a la app
interna, al portal del cliente y a la sincronización offline (fase 1.5).

## Convenciones

### Base y versionado

- Base: `https://taller.example.com/api/v1` (dominio de ejemplo; el real sale
  de `APP_URL`, igual que el `type` de los errores).
- El prefijo `/v1` es la **versión mayor** del contrato. Agregar campos o
  endpoints no cambia la versión; quitar o cambiar el significado de algo sí
  (`/v2`, conviviendo con `/v1` mientras se migra).
- Un endpoint que se va a retirar responde con las cabeceras `Deprecation` y
  `Sunset` (RFC 9745 / RFC 8594) antes de desaparecer.

### Formato

- Peticiones y respuestas en JSON (`application/json`), UTF-8. `PATCH` usa
  `application/merge-patch+json`; subir una foto, `multipart/form-data`.
  Otro `Content-Type` → `415` con la cabecera `Accept` indicando el
  esperado; un cuerpo que no es un objeto JSON → `400`.
- **Campos en `camelCase`** en el JSON; `snake_case` en la base. La traducción
  vive en el adaptador HTTP de cada módulo (p. ej. `CustomersJson`).
- Identificadores: UUID en texto. Fechas: `YYYY-MM-DD`. Fechas con hora:
  ISO-8601 con zona (`2026-12-03T10:30:00-06:00`).
- **Dinero como string decimal** (`"1250.00"`), nunca número flotante.
- Recurso individual: `{ "data": { … } }`.
- Colección: `{ "data": [ … ], "meta": { … }, "links": { … } }`.

### Métodos HTTP

| Método | Uso | Éxito |
|---|---|---|
| `GET` | Leer; nunca cambia estado | `200` |
| `POST` | Crear con ID del servidor, o ejecutar un caso de uso modelado como recurso | `201` + `Location`, o `200` |
| `PUT` | Crear o reemplazar **con ID generado por el cliente** (UUID), o reemplazar una lista completa (partidas) | `201` si se creó, `200` si se reemplazó |
| `PATCH` | Actualización parcial con JSON Merge Patch (RFC 7396, `application/merge-patch+json`): campo omitido = sin cambio; `null` = borrar | `200` |
| `DELETE` | Baja (lógica en la base) | `204`; una segunda vez, `404` |

Los cambios de estado no son verbos en la URL: se modelan como **recursos que se
crean**. Por ejemplo, avanzar una orden es
`POST /work-orders/{id}/status-changes`, que además queda como historial.

### Paginación, filtros y orden

- Toda colección está paginada: `?page=1&perPage=20`. La única excepción es
  un reporte de un periodo cerrado (`/reports/payments`: un mes completo). La primera página es `1`;
  `perPage` va de 1 a 100 (por defecto 20). Fuera de rango → `400`.
- `meta`: `currentPage`, `perPage`, `total`, `lastPage`.
  `links`: `first`, `prev`, `next`, `last`.
- Filtros con `filter[campo]=valor` (ej. `filter[status]=ready`); búsqueda de
  texto con `q` (hasta 100 caracteres; `%` y `_` se buscan literalmente).
- Orden con `sort`, `-` para descendente, campos en lista blanca:
  `sort=-promisedOn,createdAt`. Siempre se desempata por `id`, así la
  paginación no repite ni salta filas.
- Relaciones opcionales con `include` en lista blanca: `include=vehicle,items`.
- **Lista blanca estricta:** un parámetro, filtro, campo de orden o `include`
  que el endpoint no documenta → `400 INVALID_PARAMETER`, en lugar de
  ignorarse en silencio.
- Los `links` conservan los parámetros de la petición (filtros, orden, `q`).

### Idempotencia

Lo que la red puede repetir (iPad con mala señal, sincronización offline) no
debe duplicarse:

- **Altas con UUID del cliente** (`PUT /customers/{id}`, `/vehicles/{id}`,
  `/quotes/{id}`): repetir la petición con los mismos datos devuelve el mismo
  recurso (`200`). Es idempotente por definición de `PUT`.
- **`POST` que crean algo o tienen efectos económicos** (alta de orden,
  conversión de cotización a orden, decisiones, pagos, mandar trabajo a un
  colaborador, subir fotos) exigen la cabecera
  `Idempotency-Key` (UUID). La misma clave con la misma
  petición (método, ruta y cuerpo; el orden de los campos no importa; en
  `multipart/form-data`, los campos y el SHA-256 de cada archivo)
  devuelve la respuesta original durante 24 h y la marca
  `Idempotent-Replayed: true`; con otra petición →
  `422 IDEMPOTENCY_KEY_REUSED`. Sin la cabecera, o si no es UUID → `400`.
- Las claves son **de cada usuario** (en el portal, de cada link): la misma
  clave de otra persona es otra petición.
- En el alta de pagos, dos peticiones simultáneas con la misma clave se
  resuelven en orden. El pago y su respuesta se guardan juntos. Si el
  primer intento falla, el siguiente puede registrar el pago.
- Solo se guardan las respuestas **exitosas**: después de un `412`, `409` o
  `422` se puede corregir y reintentar con la misma clave.
- La repetición se reconoce **antes** de comprobar la versión: si la
  decisión sí se guardó pero la respuesta se perdió en la red, el reintento
  recibe la respuesta original y no un `412`.
- Las claves de más de 24 h se borran con `php artisan idempotency:purge`
  (tarea programada diaria; ver README).

### Concurrencia optimista

- Cotizaciones, órdenes, pagos y asignaciones tienen `version`. Su `GET`
  devuelve `ETag: "v7"`.
- `PATCH`, `PUT /items`, `DELETE`, las decisiones (en persona y del
  portal), los cambios de etapa, la cancelación de un pago y terminar o
  cancelar una asignación llevan
  `If-Match: "v7"`. Si alguien cambió el recurso mientras tanto → `412`.
  Sin `If-Match` en esos endpoints → `428`.
- Es lo que garantiza que el cliente acepta **exactamente** la cotización que
  vio.

### Errores

Formato Problem Details (RFC 9457), `Content-Type: application/problem+json`:

```json
{
  "type": "https://taller.example.com/errors/validation-failed",
  "title": "La petición tiene datos inválidos",
  "status": 422,
  "code": "VALIDATION_FAILED",
  "detail": "2 campos no cumplen sus reglas.",
  "errors": { "items.0.unitPrice": ["Debe ser mayor o igual a 0."] },
  "correlationId": "5f0c2b1e-…"
}
```

`code` es estable y es lo que el frontend usa para decidir; `title` y
`detail` son para personas. Los errores de negocio usan un `code` propio del
recurso (`CUSTOMER_NOT_FOUND`, `VEHICLE_DELETED`…); el estado HTTP dice la
categoría.

**Validación en dos pasos**, ambos `422 VALIDATION_FAILED` con `errors` por
campo:

1. Forma: tipos (`"Debe ser texto."`) y campos que el endpoint no conoce
   (`"Este campo no existe en este endpoint."`; nunca se ignoran).
2. Reglas del negocio, en el dominio: obligatorios, formatos (teléfono, RFC,
   placas, VIN) y longitudes. Se reportan **todos juntos**, para corregir el
   formulario de una vez.

| HTTP | `code` | Cuándo |
|---|---|---|
| `400` | `INVALID_PARAMETER` | Paginación, filtro u orden inválido |
| `400` | `MALFORMED_REQUEST` | JSON ilegible |
| `400` | `IDEMPOTENCY_KEY_REQUIRED` | Falta `Idempotency-Key` donde se exige, o no es UUID |
| `401` | `UNAUTHENTICATED` | Sin sesión o sesión vencida |
| `401` | `PORTAL_LINK_INVALID` | Portal: token desconocido, link revocado o vencido, o sin sesión del portal |
| `403` | `FORBIDDEN` | Autenticado, pero sin permiso |
| `404` | `NOT_FOUND` | La ruta no existe (incluye un ID que no es UUID) |
| `404` | `CUSTOMER_NOT_FOUND`, `VEHICLE_NOT_FOUND`, `SERVICE_NOT_FOUND`, `QUOTE_NOT_FOUND`, `WORK_ORDER_NOT_FOUND`, `PAYMENT_NOT_FOUND`, `COLLABORATOR_NOT_FOUND`, `ASSIGNMENT_NOT_FOUND`, `PHOTO_NOT_FOUND`, `PORTAL_LINK_NOT_FOUND` | El recurso no existe o fue dado de baja |
| `405` | `METHOD_NOT_ALLOWED` | Con cabecera `Allow` |
| `406` | `NOT_ACCEPTABLE` | El reporte de pagos se pidió en un formato que no es JSON ni CSV |
| `409` | `CUSTOMER_DELETED`, `VEHICLE_DELETED`, `QUOTE_DELETED` | `PUT` con el ID de un registro dado de baja: no se revive |
| `409` | `QUOTE_ALREADY_EXISTS` | `PUT` de alta repetido con otro contenido |
| `409` | `QUOTE_LOCKED`, `QUOTE_NOT_DRAFT` | Cambiar una cotización ya decidida; decidir una vencida; dar de baja una que no es borrador |
| `409` | `QUOTE_ALREADY_DECIDED`, `QUOTE_WITHOUT_ITEMS` | Decidir una cotización ya aceptada o rechazada; aceptar una sin partidas o mandársela al cliente |
| `409` | `PORTAL_JOB_CLOSED`, `PORTAL_WITHOUT_QUOTE` | Generar un link de un trabajo cerrado hace más de 30 días; decidir desde el portal una orden sin cotización |
| `409` | `QUOTE_NOT_ACCEPTED`, `QUOTE_ALREADY_CONVERTED`, `VEHICLE_DELETED` | Convertir en orden una cotización que no está aceptada, que ya se convirtió o cuyo vehículo se dio de baja |
| `409` | `WORK_ORDER_CLOSED` | Cambiar una orden entregada o cancelada, o mandarle trabajo a un colaborador |
| `409` | `VEHICLE_AT_COLLABORATOR` | Entregar una orden cuyo carro sigue en el taller de un colaborador |
| `409` | `WORK_ORDER_CANCELLED` | Registrar un pago en una orden cancelada |
| `409` | `PAYMENT_CANCELLED` | Corregir o volver a cancelar un pago cancelado |
| `409` | `VEHICLE_ALREADY_OUT` | Mandar el carro a un colaborador cuando ya está con otro |
| `409` | `ASSIGNMENT_CLOSED` | Corregir, terminar o cancelar una asignación terminada o cancelada |
| `409` | `COLLABORATOR_HAS_OPEN_ASSIGNMENTS` | Dar de baja a un colaborador con trabajos abiertos |
| `409` | `CUSTOMER_HAS_OPEN_WORK_ORDERS` | Dar de baja a un cliente con órdenes abiertas, suyas o de sus vehículos |
| `409` | `VEHICLE_HAS_OPEN_WORK_ORDERS` | Dar de baja un vehículo con órdenes abiertas |
| `409` | (propio de cada caso) | La operación no aplica en el estado actual (ej. borrar una cotización aceptada, convertir dos veces) |
| `412` | `PRECONDITION_FAILED` | `If-Match` mal formado o ya no coincide |
| `413` | `PAYLOAD_TOO_LARGE` | Cuerpo o foto demasiado grande |
| `415` | `UNSUPPORTED_MEDIA_TYPE` | `Content-Type` distinto del esperado; con cabecera `Accept` |
| `419` | `CSRF_TOKEN_MISMATCH` | Token CSRF vencido: recargar la página |
| `422` | `VALIDATION_FAILED` | Campos que no cumplen sus reglas (detalle en `errors`) |
| `422` | `IDEMPOTENCY_KEY_REUSED` | Misma clave, cuerpo distinto |
| `428` | `PRECONDITION_REQUIRED` | Falta `If-Match` |
| `429` | `TOO_MANY_REQUESTS` | Límite de peticiones; con `Retry-After` |
| `500` | `INTERNAL_ERROR` | Sin detalles; buscar el `correlationId` en el log |
| `503` | `SERVICE_UNAVAILABLE` | Base de datos caída |

### Cabeceras

- `X-Correlation-Id`: se reutiliza el del cliente si es un UUID válido, o se
  genera; vuelve en la respuesta y aparece en cada línea de log.
- `Cache-Control: no-store` en toda la API (trae datos personales).
- `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'` en
  toda la API: sus respuestas son datos y archivos, no páginas.
- `X-Content-Type-Options`, `X-Frame-Options: DENY`,
  `Referrer-Policy: no-referrer` y `X-Robots-Tag: noindex` en todo el
  subdominio.
- `X-RateLimit-Limit` / `X-RateLimit-Remaining` en endpoints con límite
  (login y portal); `Retry-After` en el `429`.
- `X-App-Version` en toda respuesta de la API, errores incluidos: la huella
  del frontend publicado. La app interna la compara con la suya para avisar
  que hay una versión nueva. En desarrollo (servidor de Vite) no se manda.

### Negociación de contenido

El reporte de pagos responde JSON o CSV según `Accept`
(`application/json` o `text/csv`; sin `Accept` o con `*/*`, JSON) y lo
avisa con `Vary: Accept`. Otro `Accept` → `406 NOT_ACCEPTABLE`.

## Autenticación

| Quién | Cómo |
|---|---|
| App interna | Sanctum SPA: `GET /sanctum/csrf-cookie`, luego `POST /api/v1/session` con `email` y `password`. Cookie `HttpOnly` + `X-XSRF-TOKEN`. Sanctum solo usa la sesión si la petición trae `Origin` o `Referer`; como las páginas son `no-referrer`, el cliente pide cada llamada con `referrerPolicy: 'origin'` (un GET al mismo origen no lleva `Origin`). Credenciales incorrectas → `422` con el error en `email` y el mismo mensaje para correo o contraseña (no revela cuál falló). |
| Cliente (portal) | El link es `/portal#{token}`: el token va en el fragmento, que el navegador nunca manda al servidor (no queda en logs, en la sesión ni en la vista previa de WhatsApp). La página lo lee, lo quita de la barra y del historial, y lo cambia por una sesión con `POST /api/v1/portal/session`. La sesión guarda solo el ID del link y se revalida en cada petición. Los endpoints `/api/v1/portal/*` solo ven ese trabajo. Ver [Portal del cliente](#portal-del-cliente). |

## Endpoints

### Sesión
| Método | Ruta | Descripción |
|---|---|---|
| `POST` | `/session` | Iniciar sesión (límite: 5 intentos/min) |
| `GET` | `/session` | Usuario actual |
| `DELETE` | `/session` | Cerrar sesión |

### Clientes y vehículos
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/customers` | Lista con `vehicleCount`. `q` busca en nombre, correo, RFC y teléfonos (con o sin formato: `123-45` encuentra `2221234567`). `sort`: `name` (defecto), `createdAt` |
| `POST` | `/customers` | Alta con ID del servidor |
| `PUT` | `/customers/{id}` | Alta o reemplazo con UUID del cliente (offline). Lo omitido queda vacío. ID de un cliente dado de baja → `409 CUSTOMER_DELETED` |
| `GET` | `/customers/{id}` | Detalle; `include=vehicles` |
| `PATCH` | `/customers/{id}` | Merge Patch; el resultado se valida como un alta |
| `DELETE` | `/customers/{id}` | Baja lógica del cliente **y sus vehículos**, en una transacción. Con órdenes abiertas a su nombre o de alguno de sus vehículos (uno que compró con la orden a nombre del dueño anterior) → `409 CUSTOMER_HAS_OPEN_WORK_ORDERS`, y no se da de baja nada |
| `GET` | `/vehicles` | Lista con `customerName`. `filter[customerId]`; `q` busca placas y VIN (`tnm-12` encuentra `TNM1234`), marca, modelo y clave de pintura. `sort`: `make`, `year`, `createdAt` (defecto `-createdAt`) |
| `POST` · `PUT` | `/vehicles` · `/vehicles/{id}` | Alta; el dueño (`customerId`) debe ser un cliente activo |
| `GET` · `PATCH` · `DELETE` | `/vehicles/{id}` | Detalle, actualización, baja. Cambiar `customerId` transfiere el vehículo con su historial. Con órdenes abiertas (a nombre de quien sea) la baja → `409 VEHICLE_HAS_OPEN_WORK_ORDERS` |

El servidor normaliza lo que se captura: teléfonos a 10 dígitos (acepta
`+52`, espacios, guiones y paréntesis), correo en minúsculas, RFC, placas, VIN
y clave de pintura en mayúsculas y sin separadores.

```json
{
  "data": {
    "id": "0193a6f0-…",
    "name": "Ana López",
    "phone": "2221112233",
    "whatsapp": null,
    "email": "ana@example.com",
    "notes": null,
    "taxId": "LOPA800101AB1",
    "legalName": "Ana López",
    "taxRegime": "612",
    "taxZip": "72580",
    "cfdiUse": "G03",
    "vehicleCount": 1,
    "createdAt": "2026-12-03T10:30:00-06:00",
    "updatedAt": "2026-12-03T10:30:00-06:00",
    "vehicles": [
      {
        "id": "0193a6f1-…",
        "customerId": "0193a6f0-…",
        "customerName": "Ana López",
        "make": "Nissan",
        "model": "Versa",
        "year": 2019,
        "color": "Gris",
        "paintCode": "KAD",
        "plate": "TNM1234",
        "vin": null,
        "notes": null,
        "createdAt": "2026-12-03T10:31:00-06:00",
        "updatedAt": "2026-12-03T10:31:00-06:00"
      }
    ]
  }
}
```

`vehicles` solo aparece con `include=vehicles`. Los datos fiscales van planos
(`taxId`, `legalName`, `taxRegime`, `taxZip`, `cfdiUse`) y son opcionales: se
completan cuando el cliente pide factura.

### Catálogo
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/services` | Lista. `q` busca en nombre y categoría; `filter[active]=true\|false`. `sort`: `category`, `sortOrder`, `name`, `createdAt` (defecto `category,sortOrder,name`, como se ofrece al cotizar) |
| `POST` | `/services` | Alta con ID del servidor; `active` es opcional (defecto `true`). Sin `PUT`: no se crean offline |
| `GET` | `/services/{id}` | Detalle |
| `PATCH` | `/services/{id}` | Actualización parcial; `active: false` lo deja de ofrecer sin darlo de baja |
| `DELETE` | `/services/{id}` | Baja; las cotizaciones copian descripción y precio, así que no cambian |

Campos: `name` (obligatorio, hasta 120, único entre los vigentes sin distinguir
mayúsculas), `category` (obligatoria, hasta 50), `referencePrice` (texto
decimal con IVA, `"1250.00"`, o `null`; de 0 a 99999999.99), `sortOrder`
(entero de 0 a 9999, defecto 0) y `active` (solo `true` o `false`).

### Cotizaciones
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/quotes` | Lista sin partidas. `q` busca en folio, nombre del cliente y placas (`tnm-12` encuentra `TNM1234`); `filter[status]`, `filter[customerId]`, `filter[vehicleId]`. `sort`: `createdAt`, `issuedOn`, `number`, `total` (defecto `-createdAt`) |
| `POST` | `/quotes` | Alta con ID del servidor: borrador con folio. `201` + `Location` + `ETag` |
| `PUT` | `/quotes/{id}` | Alta con UUID del iPad (offline): `201` la primera vez. Repetida con el mismo contenido → `200` sin cambios; con otro contenido → `409 QUOTE_ALREADY_EXISTS` (los cambios van por `PATCH`); ID de una cotización dada de baja → `409 QUOTE_DELETED` |
| `GET` | `/quotes/{id}` | Detalle con partidas; devuelve `ETag` |
| `PATCH` | `/quotes/{id}` | Merge Patch de fecha, vigencia, descuento y notas (`If-Match`). Con `items` (la lista completa; en Merge Patch un arreglo se reemplaza entero) cambia también las partidas en el mismo guardado, y los totales se validan con el resultado: es lo que usa la pantalla de edición |
| `PUT` | `/quotes/{id}/items` | Cuerpo `{"items": [...]}`: reemplaza todas las partidas y recalcula totales (`If-Match`) |
| `DELETE` | `/quotes/{id}` | Baja lógica, solo de borradores (`If-Match`); si no → `409 QUOTE_NOT_DRAFT` |
| `POST` | `/quotes/{id}/decisions` | Respuesta del cliente en persona: `{"decision": "accepted"}` o `{"decision": "rejected", "reason": "…"}`. Exige `If-Match` (la versión que el cliente vio) e `Idempotency-Key`; `200` con la cotización y su `ETag` |
| `POST` | `/quotes/{id}/work-order` | Convierte una cotización aceptada en orden (`Idempotency-Key`); ver [Órdenes de trabajo](#órdenes-de-trabajo) |
| `GET` | `/quotes/{id}/links` | Links del portal de la cotización y de su orden, paginado; `sort=createdAt` o `-createdAt` (defecto) |
| `POST` | `/quotes/{id}/links` | Genera un link del portal (cuerpo `{}`); un borrador queda enviado. Ver [Portal del cliente](#portal-del-cliente) |
| `GET` | `/portal-links/{id}` | Un link (sin token) |
| `DELETE` | `/portal-links/{id}` | Revoca el link; revocarlo otra vez no cambia la fecha. `204` |

Campos de escritura (todos texto o `null`):

- `vehicleId` (obligatorio en el alta, no cambia después): un vehículo
  activo. El cliente se copia de su dueño en ese momento; si el vehículo
  cambia de dueño, la cotización conserva a quien se le hizo.
- `issuedOn` (`AAAA-MM-DD`, defecto: hoy en la zona del taller) y
  `validUntil` (opcional, no anterior a `issuedOn`).
- `discount`: importe con IVA (`"250.00"`), defecto `"0.00"`; no puede ser
  mayor que el subtotal.
- `notes` (las ve el cliente) e `internalNotes` (solo el taller), hasta 2000.
- `items` (en el alta es opcional; defecto `[]`), hasta 100 partidas:
  `description` (obligatoria, hasta 255), `quantity` (defecto `"1"`, hasta
  dos decimales), `unitPrice` (obligatorio, con IVA) y `serviceId`
  (opcional). Con `serviceId` el servicio debe existir al capturarlo, pero
  la partida **copia** descripción y precio: cambiar o dar de baja el
  servicio después no altera la cotización. Los errores se reportan por
  posición (`items.2.unitPrice`).

`subtotal`, `discount`, `total` y el `amount` de cada partida los calcula el
servidor (dinero como texto decimal, con IVA incluido; ver modelo de datos).
Ningún total puede pasar de `99999999.99`.

**Folio.** `COT-AAAA-NNNN`, consecutivo por año de `issuedOn` y asignado en
la misma transacción que el alta, así que no se salta números. Una
cotización creada offline no tiene folio hasta que llega al servidor.

**Estados.** `draft` → `sent` → `accepted` | `rejected` | `expired`. Solo
`draft` y `sent` admiten cambios (si no → `409 QUOTE_LOCKED`); solo `draft`
se da de baja. Toda cotización nace en `draft` y pasa a `sent` (con
`sentAt`) al generar su primer link del portal.

**Decisiones.** Una cotización en `draft` o `sent` se acepta o se rechaza
(`decision`: `accepted` o `rejected`; `reason`, hasta 255, solo al rechazar:
con `accepted` → `422`). Es definitivo: decidir otra vez →
`409 QUOTE_ALREADY_DECIDED`, y después ya no se cambia
(`409 QUOTE_LOCKED`) ni se da de baja (`409 QUOTE_NOT_DRAFT`). Una vencida →
`409 QUOTE_LOCKED`, desde la app o el portal; aceptar una sin partidas →
`409 QUOTE_WITHOUT_ITEMS`. Vencida es `expired` o con `validUntil` anterior
a hoy en el calendario del taller (vale todo ese día). Nada cambia el estado
al pasar la fecha: sigue `sent`, admite cambios, y extender `validUntil` la
deja decidir otra vez. Se guarda como evidencia la versión que se
decidió, el canal (`in_person` o `portal`; desde el portal, también IP y
navegador) y la fecha; la cotización toma el estado y `decidedAt`.

**Versión.** Cada cambio guardado sube `version`; `GET`, `POST`, `PUT`,
`PATCH`, `PUT /items` y las decisiones responden `ETag: "v{version}"`.
`PATCH`, `PUT /items`, `DELETE` y las decisiones exigen `If-Match` con ese
valor: sin él → `428` (antes de validar
el cuerpo); con un formato que no es `"vN"` o una versión que ya cambió →
`412 PRECONDITION_FAILED`. La comprobación se repite en la base de datos
(`UPDATE … WHERE version = ?`), así que dos guardados simultáneos no se
pisan.

```json
{
  "data": {
    "id": "0193a6f2-…",
    "number": "COT-2026-0042",
    "status": "draft",
    "customerId": "0193a6f0-…",
    "customerName": "Ana López",
    "vehicleId": "0193a6f1-…",
    "vehicle": { "make": "Nissan", "model": "Versa", "year": 2019, "plate": "TNM1234" },
    "issuedOn": "2026-12-04",
    "validUntil": "2026-12-19",
    "subtotal": "3700.00",
    "discount": "200.00",
    "total": "3500.00",
    "notes": "Tiempo estimado: 3 días hábiles.",
    "internalNotes": null,
    "version": 3,
    "sentAt": null,
    "decidedAt": null,
    "createdAt": "2026-12-04T16:30:00+00:00",
    "updatedAt": "2026-12-04T17:05:00+00:00",
    "items": [
      {
        "serviceId": "0193a6e0-…",
        "description": "Pintura de defensa delantera",
        "quantity": "1.00",
        "unitPrice": "2500.00",
        "amount": "2500.00"
      },
      {
        "serviceId": null,
        "description": "Material de igualado de color",
        "quantity": "2.00",
        "unitPrice": "600.00",
        "amount": "1200.00"
      }
    ],
    "decision": null,
    "workOrder": null
  }
}
```

`items`, `decision` y `workOrder` solo aparecen en el detalle (y en las
respuestas de escritura); la lista no los trae. `workOrder` es `null` hasta
que la cotización se convierte en orden; después, `{"id", "number"}`. `decision` es `null` mientras el cliente
no responde; después:

```json
"decision": {
  "decision": "rejected",
  "channel": "in_person",
  "reason": "Lo hará con su aseguradora",
  "quoteVersion": 3,
  "decidedAt": "2026-12-05T16:30:00+00:00"
}
```

Fechas con hora en UTC (ISO 8601); las fechas sin hora (`issuedOn`,
`validUntil`) son del calendario del taller.

### Órdenes de trabajo
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/work-orders` | Lista sin partidas. `q` busca en folio, nombre del cliente y placas; `filter[status]` (una etapa, u `open` = las que siguen en el taller), `filter[customerId]`, `filter[vehicleId]`, `filter[overdue]=true` (abiertas con entrega estimada antes de hoy), `filter[owing]=true` (no canceladas con saldo pendiente, entregadas incluidas), `filter[location]=collaborator` (el carro está en el taller de un colaborador). `sort`: `receivedAt`, `promisedOn` (las que no tienen fecha van al final), `number`, `total` (defecto `-receivedAt`) |
| `POST` | `/work-orders` | Orden sin cotización previa (`Idempotency-Key`): `201` + `Location` + `ETag` |
| `POST` | `/quotes/{id}/work-order` | El carro de una cotización aceptada llega (`Idempotency-Key`): copia cliente, vehículo, partidas y descuento; el cuerpo trae solo la recepción. `201` + `Location` + `ETag` |
| `GET` | `/work-orders/{id}` | Detalle con partidas; `ETag` |
| `PATCH` | `/work-orders/{id}` | Merge Patch de recepción, entrega estimada, descuento y notas, y opcionalmente `items` con la lista completa (`If-Match`) |
| `PUT` | `/work-orders/{id}/items` | Cuerpo `{"items": [...]}`: reemplaza las partidas y recalcula (`If-Match`) |
| `GET` | `/work-orders/{id}/status-changes` | Historial de etapas, paginado; `sort=changedAt` del primero al último (defecto `-changedAt`) |
| `POST` | `/work-orders/{id}/status-changes` | Nueva etapa o espera (`If-Match`); `200` con la orden |
| `GET` | `/work-orders/{id}/links` | Links del portal de la orden y de su cotización, paginado |
| `POST` | `/work-orders/{id}/links` | Genera un link del portal (cuerpo `{}`); sirve también para una orden sin cotización |

Campos de escritura:

- `vehicleId` (obligatorio en el alta directa, no cambia después): un
  vehículo activo; el cliente es su dueño actual. Al convertir, cliente y
  vehículo son los de la cotización.
- **Recepción**: `mileage` (entero, 0 a 9999999), `fuelEighths` (entero:
  gasolina en octavos, 0 vacío a 8 lleno), `existingDamage` y `belongings`
  (texto, hasta 2000: daños que ya traía y objetos que se quedan en el
  carro). Todo opcional.
- `promisedOn` (`AAAA-MM-DD`, opcional): entrega estimada; es lo único de la
  recepción que verá el cliente en el portal.
- `notes` (hasta 2000): solo el taller.
- `discount` e `items`: igual que en cotizaciones. Al convertir no se
  envían: se copian de la cotización (y después se pueden cambiar sin
  alterar lo cotizado).

`receivedAt` (llegada) lo pone el servidor; `deliveredAt`, al entregar.
`paid` (suma de los pagos no cancelados) y `balance` (`total − paid`;
negativo si se pagó de más) se calculan al leer: ver [Pagos](#pagos).
`atCollaborator` dice con quién está el carro si salió del taller (`null`
si está aquí): ver [Colaboradores y asignaciones](#colaboradores-y-asignaciones).

**Folio.** `ORD-AAAA-NNNN`, consecutivo por año, con las mismas reglas que
el de cotización.

**Etapas.** `received` → `bodywork` → `prep` → `paint` → `finishing` →
`ready` → `delivered`, más `cancelled`. No todo trabajo pasa por todas: se
puede avanzar a cualquier etapa posterior. Regresar es retrabajo y exige
`note`; cancelar también. `delivered` y `cancelled` son finales: después ya
no cambian ni etapa ni datos (`409 WORK_ORDER_CLOSED`). No se entrega un
carro que sigue en el taller de un colaborador (`409
VEHICLE_AT_COLLABORATOR`): primero se registra que regresó.

**Espera.** `holdReason` (`parts`: refacciones; `authorization`:
autorización del cliente o la aseguradora) se combina con la etapa: "en
pintura, esperando refacciones". Cuerpo del cambio:

```json
{ "status": "paint", "holdReason": "parts", "note": "Esperando la defensa", "visibleToCustomer": true }
```

- `status` es obligatorio; puede ser la misma etapa si solo cambia la
  espera. Sin `holdReason` (o `null`) la orden sale de la espera.
- Misma etapa y misma espera → `422` en `status`. Una orden entregada o
  cancelada no queda en espera (`422` en `holdReason`).
- `note` hasta 255; `visibleToCustomer` (defecto `false`) la mostrará en el
  portal y exige nota.

Cada cambio queda en el historial (`fromStatus`, `toStatus`, `holdReason`,
`note`, `visibleToCustomer`, `changedAt`); el primero, al recibir el carro,
tiene `fromStatus: null`. Las órdenes no se borran: se cancelan con motivo.

```json
{
  "data": {
    "id": "0193a6f3-…",
    "number": "ORD-2026-0007",
    "status": "paint",
    "holdReason": "parts",
    "quoteId": "0193a6f2-…",
    "quoteNumber": "COT-2026-0042",
    "customerId": "0193a6f0-…",
    "customerName": "Ana López",
    "vehicleId": "0193a6f1-…",
    "vehicle": { "make": "Nissan", "model": "Versa", "year": 2019, "plate": "TNM1234" },
    "receivedAt": "2026-12-05T16:30:00+00:00",
    "promisedOn": "2026-12-12",
    "deliveredAt": null,
    "mileage": 84500,
    "fuelEighths": 4,
    "existingDamage": "Rayón en la puerta trasera",
    "belongings": "Gato y llanta de refacción",
    "subtotal": "3700.00",
    "discount": "200.00",
    "total": "3500.00",
    "paid": "1500.00",
    "balance": "2000.00",
    "atCollaborator": {
      "assignmentId": "0193a6f5-…",
      "collaboratorId": "0193a6f4-…",
      "contactName": "Pedro Ramírez",
      "workshopName": "Pinturas del Valle",
      "sentOn": "2026-12-06",
      "expectedBackOn": "2026-12-09"
    },
    "notes": null,
    "version": 3,
    "createdAt": "2026-12-05T16:30:00+00:00",
    "updatedAt": "2026-12-06T15:10:00+00:00",
    "items": [
      {
        "serviceId": "0193a6e0-…",
        "description": "Pintura de defensa delantera",
        "quantity": "1.00",
        "unitPrice": "2500.00",
        "amount": "2500.00"
      }
    ]
  }
}
```

### Colaboradores y asignaciones
Otros talleres o maestros a quienes se manda parte de un trabajo. No entran
al sistema y el cliente no los ve.

| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/collaborators` | Lista. `q` busca en nombre del maestro, del taller y teléfonos (por dígitos); `filter[active]=true\|false`, `filter[specialty]`. `sort`: `name`, `workshopName` (sin taller al final), `createdAt` (defecto `name`) |
| `POST` | `/collaborators` | Alta con ID del servidor; `active` opcional (defecto `true`). Sin `PUT`: no se crean offline |
| `GET` | `/collaborators/{id}` | Detalle |
| `PATCH` | `/collaborators/{id}` | Merge Patch; `active: false` deja de ofrecerlo para trabajos nuevos sin tocar los que tiene |
| `DELETE` | `/collaborators/{id}` | Baja lógica; con trabajos abiertos → `409 COLLABORATOR_HAS_OPEN_ASSIGNMENTS` (se marca inactivo) |
| `GET` | `/assignments` | Lista sin `q`. `filter[open]=true` = "¿dónde están los carros?", `filter[collaboratorId]`, `filter[vehicleLocation]`. `sort`: `sentOn`, `expectedBackOn` (sin fecha al final) (defecto `-sentOn`) |
| `GET` | `/work-orders/{id}/assignments` | Las de la orden, terminadas y canceladas incluidas; `sort=sentOn` del primero al último (defecto) o `-sentOn` |
| `POST` | `/work-orders/{id}/assignments` | Mandar trabajo a un colaborador (`Idempotency-Key`): `201` + `Location` + `ETag` |
| `GET` | `/assignments/{id}` | Detalle; `ETag` |
| `PATCH` | `/assignments/{id}` | Merge Patch de lo acordado mientras está abierta (`If-Match`) |
| `POST` | `/assignments/{id}/completion` | El carro regresó o el maestro acabó (`If-Match`); cuerpo opcional `{ "finishedOn": "2026-12-08" }` (defecto: hoy). `200` con la asignación |
| `POST` | `/assignments/{id}/cancellation` | No se hizo: `{ "reason": "…" }` obligatorio, hasta 255 (`If-Match`). `200` con la asignación |

Campos del colaborador: `contactName` (obligatorio, hasta 150: el maestro),
`workshopName` (hasta 150), `specialty` (obligatorio: `bodywork`, `paint`,
`mechanical`, `upholstery`, `glass`, `other`), `phone` y `whatsapp` (10
dígitos, como en clientes), `address` (hasta 255), `mapsUrl` (hasta 500,
solo `http`/`https`: la app lo abre como enlace), `notes` (hasta 2000) y
`active`. Cada uno trae `openAssignments`: cuántos trabajos tiene abiertos.

Campos de la asignación (todos texto o `null`):

- `collaboratorId` (obligatorio): un colaborador vigente y activo. Al
  corregir, el de siempre puede estar inactivo; cambiarlo exige uno activo.
- `scope` (obligatorio, hasta 255): qué se le mandó a hacer.
- `vehicleLocation` (obligatorio): `collaborator` (el carro sale a su
  taller) o `shop` (el maestro viene).
- `sentOn` (`AAAA-MM-DD`, defecto hoy; nunca futuro) y `expectedBackOn`
  (opcional, no antes de `sentOn`).
- `agreedCost` (`"2500.00"`, de 0 a `99999999.99`): lo que se le pagará,
  con IVA. Costo interno: no sale en el portal.
- `notes` (hasta 2000).

**Qué órdenes reciben asignaciones.** Las que existen (`404
WORK_ORDER_NOT_FOUND`) y siguen en el taller: ni entregadas ni canceladas
(`409 WORK_ORDER_CLOSED`).

**El carro está en un solo lugar.** Mientras una asignación con
`vehicleLocation: collaborator` está abierta, el carro está con ese maestro:
otra que lo saque responde `409 VEHICLE_ALREADY_OUT`, y la orden no se
entrega (`409 VEHICLE_AT_COLLABORATOR`). Un maestro que viene (`shop`) no
mueve el carro y puede haber varios a la vez.

**Estados.** `open` → `done` (con `finishedOn`, entre `sentOn` y hoy) o
`cancelled` (con `cancelledAt` y `cancellationReason`). Terminada o
cancelada ya no cambia (`409 ASSIGNMENT_CLOSED`).

```json
{
  "data": {
    "id": "0193a6f5-…",
    "workOrder": { "id": "0193a6f3-…", "number": "ORD-2026-0007", "status": "paint" },
    "customerName": "Ana López",
    "vehicle": { "make": "Nissan", "model": "Versa", "year": 2019, "plate": "TNM1234" },
    "collaborator": {
      "id": "0193a6f4-…",
      "contactName": "Pedro Ramírez",
      "workshopName": "Pinturas del Valle",
      "specialty": "paint",
      "phone": "5551230101",
      "whatsapp": null
    },
    "scope": "Pintar cofre y salpicadera derecha",
    "vehicleLocation": "collaborator",
    "status": "open",
    "sentOn": "2026-12-06",
    "expectedBackOn": "2026-12-09",
    "finishedOn": null,
    "agreedCost": "3500.00",
    "notes": "Se llevó el código de color",
    "cancelledAt": null,
    "cancellationReason": null,
    "version": 1,
    "createdAt": "2026-12-06T15:00:00+00:00",
    "updatedAt": "2026-12-06T15:00:00+00:00"
  }
}
```

### Pagos
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/work-orders/{id}/payments` | Pagos de la orden, cancelados incluidos, paginados; `sort=paidOn` del primero al último (defecto) o `-paidOn` |
| `POST` | `/work-orders/{id}/payments` | Registrar anticipo, abono o liquidación (`Idempotency-Key`): `201` + `Location` + `ETag`, con el saldo nuevo de la orden |
| `GET` | `/payments/{id}` | Detalle; `ETag` |
| `PATCH` | `/payments/{id}` | Merge Patch de fecha, forma de pago, anticipo, factura y notas (`If-Match`) |
| `POST` | `/payments/{id}/cancellation` | Cancelar con motivo (`If-Match`); `200` con el pago cancelado |

Campos de escritura:

- `amount` (obligatorio en el alta, texto: `"1500.00"`): mayor que 0, hasta
  `99999999.99`, con IVA incluido. **No cambia**: un pago mal capturado se
  cancela y se registra otro (`PATCH` con `amount` → `422`), así el saldo
  siempre tiene historia.
- `paidOn` (`AAAA-MM-DD`): el día en que entró el dinero. Sin él, hoy en el
  calendario del taller. Puede ser atrasado, nunca futuro.
- `method` (obligatorio): `cash`, `transfer` o `card`.
- `isDeposit` (defecto `false`): anticipo.
- `invoiced` (defecto `false`) e `invoiceNumber` (hasta 40: folio o UUID del
  CFDI): el folio solo existe si el pago se facturó; quitar la factura
  exige quitar también el folio.
- `notes` (hasta 255).

**Qué órdenes reciben pagos.** Cualquiera que exista (`404
WORK_ORDER_NOT_FOUND`) y no esté cancelada (`409 WORK_ORDER_CANCELLED`).
Una entregada sí: el carro se fue a crédito. Pagar de más se permite y se ve
como saldo negativo.

**Cancelar.** Cuerpo `{ "reason": "Se capturó dos veces" }` (obligatorio,
hasta 255). El pago queda visible con `cancelledAt` y
`cancellationReason`, deja de contar en el saldo y en el reporte, y ya no
cambia (`409 PAYMENT_CANCELLED`).

Cada pago trae la cuenta de su orden después de todos los pagos vigentes:

```json
{
  "data": {
    "id": "0193a6f4-…",
    "workOrder": { "id": "0193a6f3-…", "number": "ORD-2026-0007", "total": "3500.00", "paid": "1500.00", "balance": "2000.00" },
    "amount": "1500.00",
    "paidOn": "2026-12-05",
    "method": "cash",
    "isDeposit": true,
    "invoiced": false,
    "invoiceNumber": null,
    "notes": "Para refacciones",
    "cancelledAt": null,
    "cancellationReason": null,
    "version": 1,
    "createdAt": "2026-12-05T16:30:00+00:00",
    "updatedAt": "2026-12-05T16:30:00+00:00"
  }
}
```

**Reporte para la contadora.** `GET /reports/payments?month=2026-12` (sin
`month`, el mes en curso del taller; mal escrito → `400`): pagos no
cancelados con `paidOn` dentro del mes, por fecha, con su orden, cliente
(nombre y RFC) y vehículo. Cada pago se separa en `base` e `tax` (IVA) con
la tasa configurada; los totales suman cada columna, así cuadran con la
hoja centavo por centavo.

```json
{
  "data": {
    "month": "2026-12",
    "taxRate": "0.16",
    "count": 1,
    "total": "1000.00",
    "base": "862.07",
    "tax": "137.93",
    "payments": [
      {
        "id": "0193a6f4-…",
        "paidOn": "2026-12-01",
        "workOrderId": "0193a6f3-…",
        "workOrderNumber": "ORD-2026-0007",
        "customerName": "Ana López",
        "customerTaxId": "LOAA800101AB1",
        "vehicle": { "make": "Nissan", "model": "Versa", "year": 2019, "plate": "TNM1234" },
        "method": "cash",
        "isDeposit": true,
        "invoiced": false,
        "invoiceNumber": null,
        "amount": "1000.00",
        "base": "862.07",
        "tax": "137.93"
      }
    ]
  }
}
```

Con `Accept: text/csv` llega como archivo `pagos-2026-12.csv` para Excel:
UTF-8 con BOM, separado por comas, una fila por pago y sin fila de totales.
Columnas: Fecha, Folio, Cliente, RFC, Vehículo, Forma de pago, Anticipo,
Facturado, Folio de factura, Monto, Base, IVA. Un texto capturado que
empieza como fórmula (`=`, `+`, `-`, `@`) sale con un apóstrofo delante
para que Excel no lo ejecute.

### Fotos
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/work-orders/{id}/photos` | Fotos de la orden, paginadas; `sort=takenAt` de la primera a la última (defecto) o `-takenAt` |
| `POST` | `/work-orders/{id}/photos` | Subir una foto (`multipart/form-data` + `Idempotency-Key`): `201` + `Location` |
| `GET` | `/quotes/{id}/photos` | Fotos de la cotización; mismos parámetros |
| `POST` | `/quotes/{id}/photos` | Subir una foto a la cotización; igual que en la orden |
| `GET` | `/photos/{id}` | Detalle |
| `GET` | `/photos/{id}/file` | El JPEG; `?size=thumbnail` para la miniatura. Solo con sesión |
| `PATCH` | `/photos/{id}` | Merge Patch de `kind` y `visibleToCustomer` |
| `DELETE` | `/photos/{id}` | Borra la foto y sus archivos: `204` |

Una foto es del carro y de **una sola** orden o cotización. Una orden que
salió de una cotización no copia sus fotos: la app muestra las dos listas.

Campos de la subida (una foto por petición):

- `file` (obligatorio): JPG, PNG o WebP de hasta 5 MB y 30 megapíxeles.
  Otro formato, un archivo dañado o algo que no es imagen → `422` en `file`.
  Un cuerpo mayor de lo que acepta PHP no llega a validarse →
  `413 PAYLOAD_TOO_LARGE`.
- `kind`: en una orden es obligatorio, `intake` (recepción), `progress`
  (avance) o `delivery` (entrega). En una cotización solo `quote`, que es el
  valor por omisión.
- `visibleToCustomer` (`true` o `false`; defecto `false`): si el cliente la
  ve en el portal.
- `takenAt` (ISO-8601 con zona): cuándo se tomó. Sin él, ahora. No puede ser
  futuro (con una hora de tolerancia por relojes desfasados).

**Lo que se guarda.** El servidor vuelve a codificar toda foto como JPEG
progresivo de hasta 2048 px por lado, más una miniatura de 480 px:
endereza la foto según la cámara (EXIF) y descarta los metadatos, GPS
incluido. `width`, `height` y `bytes` son los del JPEG guardado. La app ya
la reduce en el iPad antes de subirla, así sube rápido con mala señal.

**El archivo.** `GET /photos/{id}/file` responde `image/jpeg` con la sesión
de la app, como el resto de la API (`Cache-Control: no-store`). Un `<img>`
lo pide con `referrerpolicy="origin"`: Sanctum reconoce la sesión por el
origen. El cliente verá en el portal solo las marcadas como visibles.

**Cambios.** `kind` respeta el dueño: una foto de orden solo cambia entre
`intake`, `progress` y `delivery`; la de una cotización siempre es `quote`.
Sin `version` ni `If-Match`: marcarla o cambiarle el tipo no choca con
nada.

```json
{
  "data": {
    "id": "0193a6f5-…",
    "vehicleId": "0193a6f1-…",
    "workOrderId": "0193a6f3-…",
    "quoteId": null,
    "kind": "intake",
    "width": 2048,
    "height": 1536,
    "bytes": 412345,
    "visibleToCustomer": false,
    "takenAt": "2026-12-05T16:25:00+00:00",
    "createdAt": "2026-12-05T16:30:00+00:00"
  }
}
```

### Inicio, reportes y bitácora
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/dashboard` | Los números del Inicio, calculados para hoy en el taller (ver abajo) |
| `GET` | `/reports/payments?month=2026-12` | Ingresos del mes con IVA desglosado; JSON o CSV según `Accept` (ver [Pagos](#pagos)) |
| `GET` | `/audit-logs` | Bitácora, de la más reciente a la más vieja (ver abajo) |

**Tablero de Inicio.** `GET /dashboard` responde solo números, con el día
del taller (`America/Mexico_City`) en `date`; las listas del Inicio se piden
a los listados de siempre (próximas entregas: `/work-orders` con
`filter[status]=open&sort=promisedOn`; carros fuera: `/assignments` con
`filter[open]=true&filter[vehicleLocation]=collaborator`; entregadas con
saldo: `filter[status]=delivered&filter[owing]=true`).

- `inShop` y `byStatus`: órdenes abiertas, en total y por etapa (vienen
  todas las etapas abiertas, aunque estén en 0). `onHold`: de esas, las que
  esperan refacciones o autorización.
- `overdue` y `dueToday`: abiertas con entrega estimada antes de hoy y para
  hoy; lo mismo que `filter[overdue]=true` cuenta como atrasadas.
- `atCollaborators.vehicles`: carros en el taller de un colaborador (una
  asignación abierta con `vehicleLocation=collaborator`), como
  `filter[location]=collaborator`; `late`: de esos, los que ya debían haber
  regresado. Un maestro que trabaja en el taller no cuenta: el carro no salió.
- `receivable`: suma de saldos de las órdenes no canceladas que deben (las
  de `filter[owing]=true`) y cuántas son; una orden pagada de más no
  descuenta lo que deben las demás. `deliveredOwing`: la parte de carros ya
  entregados.

```json
{
  "data": {
    "date": "2026-12-05",
    "inShop": 7,
    "byStatus": { "received": 2, "bodywork": 1, "prep": 0, "paint": 2, "finishing": 1, "ready": 1 },
    "onHold": 1,
    "overdue": 2,
    "dueToday": 1,
    "atCollaborators": { "vehicles": 2, "late": 1 },
    "receivable": { "amount": "18450.00", "orders": 5 },
    "deliveredOwing": { "amount": "1500.00", "orders": 1 }
  }
}
```

**Bitácora.** `GET /audit-logs` es de solo lectura: los renglones los deja
cada caso de uso dentro de la misma transacción que el cambio (si no se
puede anotar, el cambio tampoco se guarda). Se anota lo que mueve dinero o
decide algo:

| `entity` | `action` | Qué guarda en `changes` |
|---|---|---|
| `payment` | `created`, `updated`, `cancelled` | Monto, fecha, forma de pago, anticipo, factura y notas; al cancelar, `reason` |
| `quote` | `created`, `updated`, `accepted`, `rejected`, `deleted` | Partidas, descuento y total (las condiciones y notas no cuentan); la decisión, con `channel`, `total` y `reason` |
| `work_order` | `created`, `updated`, `cancelled` | Partidas, descuento y total; al cancelar, `status` y `note`. Los demás cambios de etapa están en `/status-changes` |
| `assignment` | `created`, `updated`, `cancelled` | Lo acordado: `collaborator` (nombre), `scope` y `agreedCost`; al cancelar, `reason` |
| `portal_link` | `created`, `revoked` | — |
| `photo` | `deleted` | `kind` |
| `customer`, `vehicle` | `deleted` | — (el nombre va en `subject`) |

Filtros (todos opcionales, se suman):

- `filter[entity]`: uno o varios, separados por coma (`customer,vehicle`).
- `filter[entityId]`, `filter[workOrderId]`, `filter[quoteId]`: UUID. Los
  de orden y cotización traen todo lo que les pasó, también a sus pagos,
  colaboradores, links y fotos; una orden que salió de una cotización
  aparece también en la de la cotización.
- `filter[from]` y `filter[to]` (`AAAA-MM-DD`, incluidos): días del taller
  (`America/Mexico_City`), no de UTC. `to` antes que `from` → `400`.

`sort=createdAt` o `-createdAt` (defecto). Sin `q`.

- `actor.type`: `user` (alguien del taller; `name` es su nombre), `portal`
  (el cliente desde su link, sin nombre) o `system` (consola).
- `subject`: cómo se llamaba lo que cambió, para leerlo aunque después se
  borre: folio, nombre del cliente, vehículo, colaborador o el monto del pago.
- `changes`: los campos que cambiaron, como texto. Dinero en decimal
  (`"1500.00"`), fechas `AAAA-MM-DD`, sí/no como `"true"`/`"false"`, catálogos
  con su valor de la API (`cash`, `in_person`). Las partidas van legibles, una
  por renglón (`"2 × Pintar cofre: $3,000.00"`). `from: null` es un alta o
  un campo vacío; `to: null`, una baja o un campo que se quitó.
- `correlationId`: el `X-Correlation-Id` de la petición que hizo el cambio,
  para buscarla en el log.

```json
{
  "data": [
    {
      "id": 42,
      "entity": "payment",
      "entityId": "0193a6f3-6b1e-7c2d-9a4f-2b7c8d9e0f1a",
      "action": "updated",
      "subject": "$1,500.00",
      "actor": { "type": "user", "name": "Rosa Díaz" },
      "workOrder": { "id": "0193a6f2-1c3d-7e4f-8a9b-0c1d2e3f4a5b", "number": "ORD-2026-0001" },
      "quote": null,
      "changes": [
        { "field": "method", "from": "cash", "to": "transfer" },
        { "field": "invoiceNumber", "from": null, "to": "F-88" }
      ],
      "correlationId": "0193a6f3-7d2e-7f3a-8b4c-5d6e7f8a9b0c",
      "createdAt": "2026-12-05T16:30:00+00:00"
    }
  ],
  "meta": { "currentPage": 1, "perPage": 20, "total": 1, "lastPage": 1 },
  "links": { "first": "…", "prev": null, "next": null, "last": "…" }
}
```

### Portal del cliente

**Links (app interna).** Se generan desde la cotización o la orden (rutas
arriba) y responden:

```json
{
  "data": {
    "id": "0193a6f7-…",
    "quoteId": "0193a6f7-…",
    "workOrderId": null,
    "active": true,
    "createdAt": "2026-12-05T16:30:00+00:00",
    "lastUsedAt": null,
    "revokedAt": null,
    "expiresAt": null,
    "url": "https://taller.example.com/portal#Xq3…"
  }
}
```

- `url` (con el token) sale **solo** en el `201` del alta: en la base queda
  el SHA-256 del token y nadie lo vuelve a ver, ni el taller. Si se pierde,
  se revoca y se genera otro.
- El alta **no lleva `Idempotency-Key`**, a propósito: la respuesta con el
  token no se guarda en ningún lado. Un reintento crea otro link, que se
  puede revocar.
- Un link de cotización muestra la orden en cuanto se convierte; uno de
  orden muestra la cotización de la que salió. Por eso las dos listas traen
  los links de ambos.
- `expiresAt` es `null` mientras el trabajo sigue abierto. Vence 30 días
  después de cerrarse: orden entregada o cancelada, o cotización rechazada o
  vencida. Un trabajo cerrado hace más de 30 días ya no admite links
  (`409 PORTAL_JOB_CLOSED`); una cotización sin partidas tampoco
  (`409 QUOTE_WITHOUT_ITEMS`).

**Lado del cliente.** Sin login: la sesión del portal sale del link.

| Método | Ruta | Descripción |
|---|---|---|
| `POST` | `/portal/session` | `{"token": "…"}` → `204` y sesión del portal acotada a ese trabajo (cambia el ID de sesión). Límite 20/min por IP |
| `GET` | `/portal/job` | El trabajo del link; `ETag` de la cotización, si hay |
| `GET` | `/portal/photos/{id}/file` | JPEG de una foto marcada como visible (`size=thumbnail` para la miniatura). Cualquier otra → `404`, igual que si no existiera |
| `POST` | `/portal/quote/decisions` | `{"decision": "accepted"}` o `{"decision": "rejected", "reason": "…"}` con `If-Match` (la versión que vio) e `Idempotency-Key`; `200` con el trabajo. Límite 10/h por link. Orden sin cotización → `409 PORTAL_WITHOUT_QUOTE` |

- Token desconocido, link revocado o vencido, o petición sin sesión del
  portal → `401 PORTAL_LINK_INVALID` ("Este link ya no sirve"). La sesión
  se revalida en cada petición: revocar corta el acceso de inmediato.
- La decisión guarda fecha, IP y navegador (`quote_decisions`) con canal
  `portal`. El aviso por correo al taller queda pendiente (falta SMTP).

```json
{
  "data": {
    "workshop": { "name": "Hojalatería Ejemplo", "phone": "5551230101" },
    "customerName": "Juan Pérez",
    "vehicle": { "make": "Nissan", "model": "Versa", "year": 2019, "color": "Gris", "plate": "TNM1234" },
    "quote": {
      "number": "COT-2026-0001",
      "status": "sent",
      "issuedOn": "2026-12-05",
      "validUntil": null,
      "items": [{ "description": "Reparación de cofre", "quantity": "1.00", "unitPrice": "3500.00", "amount": "3500.00" }],
      "subtotal": "3500.00",
      "discount": "0.00",
      "total": "3500.00",
      "notes": null,
      "version": 2,
      "decision": null,
      "decidedAt": null
    },
    "workOrder": null,
    "photos": [],
    "expiresAt": null
  }
}
```

- `workOrder` trae `number`, `status`, `holdReason`, `receivedAt`,
  `promisedOn`, `deliveredAt`, las partidas, totales, `paid` y `balance`
  (pagos no cancelados) y `history`: cada cambio de etapa con `status`,
  `holdReason`, `at` y la `note` solo si el taller la marcó para el cliente.
- `photos`: `id`, `kind`, `width`, `height`, `takenAt` de las visibles.
- `workshop` sale de `WORKSHOP_NAME` y `WORKSHOP_PHONE` (10 dígitos; si no,
  `null` y el portal no muestra los botones de contacto).
- **No sale:** notas internas, colaboradores y lo acordado con ellos, datos
  de recepción (kilometraje, gasolina, daños, objetos), pagos cancelados,
  notas de etapa no marcadas, fotos no visibles.

### Salud
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/up` | Liveness (Laravel) |
| `GET` | `/api/v1/health/ready` | Readiness: incluye la base; `503` si no responde |

## Documentación viva

- OpenAPI 3.1 generado desde el código con Scramble en `/docs/api`
  (protegido con sesión en producción).
- Colección Bruno/Postman en `docs/api/` con pruebas, ejecutable desde CI.
