# API v1 — Convenciones y endpoints

Contrato HTTP del sistema del taller. Las mismas convenciones aplican a la app
interna, al portal del cliente y a la sincronización offline (fase 1.5).

## Convenciones

### Base y versionado

- Base: `https://taller.servicioflores.com/api/v1`.
- El prefijo `/v1` es la **versión mayor** del contrato. Agregar campos o
  endpoints no cambia la versión; quitar o cambiar el significado de algo sí
  (`/v2`, conviviendo con `/v1` mientras se migra).
- Un endpoint que se va a retirar responde con las cabeceras `Deprecation` y
  `Sunset` (RFC 9745 / RFC 8594) antes de desaparecer.

### Formato

- Peticiones y respuestas en JSON (`application/json`), UTF-8.
- **Campos en `camelCase`** en el JSON; `snake_case` en la base. La traducción
  vive en los API Resources.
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

- Toda colección está paginada: `?page=1&perPage=20`. La primera página es `1`;
  `perPage` va de 1 a 100 (por defecto 20). Fuera de rango → `400`.
- `meta`: `currentPage`, `perPage`, `total`, `lastPage`.
  `links`: `first`, `prev`, `next`, `last`.
- Filtros con `filter[campo]=valor` (ej. `filter[status]=ready`); búsqueda de
  texto con `q`. Solo se aceptan filtros documentados; uno desconocido → `400`.
- Orden con `sort`, `-` para descendente, campos en lista blanca:
  `sort=-promisedOn,createdAt`.
- Relaciones opcionales con `include` en lista blanca: `include=vehicle,items`.

### Idempotencia

Lo que la red puede repetir (iPad con mala señal, sincronización offline) no
debe duplicarse:

- **Altas con UUID del cliente** (`PUT /customers/{id}`, `/vehicles/{id}`,
  `/quotes/{id}`): repetir la petición con los mismos datos devuelve el mismo
  recurso (`200`). Es idempotente por definición de `PUT`.
- **`POST` con efectos económicos** (pagos, decisiones, conversión a orden)
  exigen la cabecera `Idempotency-Key` (UUID). La misma clave con el mismo
  cuerpo devuelve la respuesta original durante 24 h y la marca
  `Idempotent-Replayed: true`; con otro cuerpo → `422 IDEMPOTENCY_KEY_REUSED`.
  Sin la cabecera → `400`.

### Concurrencia optimista

- Cotizaciones y órdenes tienen `version`. Su `GET` devuelve `ETag: "v7"`.
- `PATCH`, `PUT /items`, `DELETE` y las decisiones del portal llevan
  `If-Match: "v7"`. Si alguien cambió el recurso mientras tanto → `412`.
  Sin `If-Match` en esos endpoints → `428`.
- Es lo que garantiza que el cliente acepta **exactamente** la cotización que
  vio.

### Errores

Formato Problem Details (RFC 9457), `Content-Type: application/problem+json`:

```json
{
  "type": "https://taller.servicioflores.com/errors/validation-failed",
  "title": "La petición tiene datos inválidos",
  "status": 422,
  "code": "VALIDATION_FAILED",
  "detail": "2 campos no cumplen sus reglas",
  "errors": { "items.0.unitPrice": ["Debe ser mayor o igual a 0."] },
  "correlationId": "5f0c2b1e-…"
}
```

`code` es estable y es lo que el frontend usa para decidir; `title` y
`detail` son para personas.

| HTTP | `code` | Cuándo |
|---|---|---|
| `400` | `INVALID_PARAMETER` | Paginación, filtro u orden inválido |
| `400` | `MALFORMED_REQUEST` | JSON ilegible |
| `400` | `IDEMPOTENCY_KEY_REQUIRED` | Falta `Idempotency-Key` donde se exige |
| `401` | `UNAUTHENTICATED` | Sin sesión o sesión vencida |
| `403` | `FORBIDDEN` | Autenticado, pero sin permiso (ej. portal fuera de su trabajo) |
| `404` | `NOT_FOUND` | El recurso o la ruta no existe |
| `405` | `METHOD_NOT_ALLOWED` | Con cabecera `Allow` |
| `409` | `INVALID_STATE` | La operación no aplica en el estado actual (ej. borrar una cotización aceptada, convertir dos veces) |
| `412` | `PRECONDITION_FAILED` | `If-Match` ya no coincide |
| `413` | `PAYLOAD_TOO_LARGE` | Cuerpo o foto demasiado grande |
| `415` | `UNSUPPORTED_MEDIA_TYPE` | Tipo de contenido no admitido |
| `422` | `VALIDATION_FAILED` | Campos que no cumplen sus reglas (detalle en `errors`) |
| `422` | `IDEMPOTENCY_KEY_REUSED` | Misma clave, cuerpo distinto |
| `428` | `PRECONDITION_REQUIRED` | Falta `If-Match` |
| `429` | `TOO_MANY_REQUESTS` | Límite de peticiones; con `Retry-After` |
| `500` | `INTERNAL_ERROR` | Sin detalles; buscar el `correlationId` en el log |
| `503` | `SERVICE_UNAVAILABLE` | Base de datos caída |

### Cabeceras

- `X-Correlation-Id`: se reutiliza el del cliente si es un UUID válido, o se
  genera; vuelve en la respuesta y aparece en cada línea de log.
- `Cache-Control: no-store` en toda la API.
- `RateLimit-*` (borrador IETF) en endpoints con límite: login y portal.

### Negociación de contenido

El reporte de pagos responde JSON o CSV según `Accept`
(`application/json` o `text/csv`). Otro `Accept` → `406`.

## Autenticación

| Quién | Cómo |
|---|---|
| App interna | Sanctum SPA: `GET /sanctum/csrf-cookie`, luego `POST /api/v1/session` con email y contraseña. Cookie `HttpOnly` + `X-XSRF-TOKEN`. |
| Cliente (portal) | `GET /p/{token}` (ruta web) valida el link y crea una sesión de portal acotada a ese trabajo. Los endpoints `/api/v1/portal/*` solo ven ese trabajo. |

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
| `GET` | `/customers` | Lista; `q` busca en nombre, teléfono y RFC |
| `POST` | `/customers` | Alta con ID del servidor |
| `PUT` | `/customers/{id}` | Alta con UUID del cliente (offline) |
| `GET` | `/customers/{id}` | Detalle; `include=vehicles` |
| `PATCH` | `/customers/{id}` | Actualización parcial |
| `DELETE` | `/customers/{id}` | Baja; `409` si tiene órdenes abiertas |
| `GET` | `/vehicles` | Lista; `filter[customerId]`, `q` busca placas, VIN, marca/modelo |
| `POST` · `PUT` | `/vehicles` · `/vehicles/{id}` | Alta |
| `GET` · `PATCH` · `DELETE` | `/vehicles/{id}` | Detalle, actualización, baja |

### Catálogo
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/services` | Lista; `filter[active]` |
| `POST` | `/services` | Alta |
| `PATCH` · `DELETE` | `/services/{id}` | Actualización, baja |

### Cotizaciones
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/quotes` | Lista; `filter[status]`, `filter[customerId]`, `filter[vehicleId]` |
| `POST` · `PUT` | `/quotes` · `/quotes/{id}` | Alta (borrador; sin folio hasta guardarse en el servidor) |
| `GET` | `/quotes/{id}` | Detalle con partidas; devuelve `ETag` |
| `PATCH` | `/quotes/{id}` | Fechas, descuento, notas (`If-Match`) |
| `PUT` | `/quotes/{id}/items` | Reemplaza todas las partidas; recalcula totales (`If-Match`) |
| `DELETE` | `/quotes/{id}` | Solo borradores; si no, `409` |
| `POST` | `/quotes/{id}/decisions` | Aceptada o rechazada en persona (`Idempotency-Key`) |
| `POST` | `/quotes/{id}/work-order` | Convierte en orden; `201` + `Location`; `409` si ya existe (`Idempotency-Key`) |
| `POST` | `/quotes/{id}/links` | Genera link del portal; marca la cotización como enviada. El token solo viene en esta respuesta |
| `DELETE` | `/portal-links/{id}` | Revoca un link |

### Órdenes de trabajo
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/work-orders` | Lista; `filter[status]`, `filter[location]=collaborator`, `filter[overdue]=true` |
| `POST` | `/work-orders` | Orden sin cotización previa |
| `GET` | `/work-orders/{id}` | Detalle: partidas, saldo, ubicación actual; `ETag` |
| `PATCH` | `/work-orders/{id}` | Fechas, kilometraje, daños previos, notas (`If-Match`) |
| `PUT` | `/work-orders/{id}/items` | Reemplaza partidas (`If-Match`) |
| `GET` | `/work-orders/{id}/status-changes` | Historial de etapas |
| `POST` | `/work-orders/{id}/status-changes` | Nueva etapa o espera; `409` si la transición no está permitida |
| `POST` | `/work-orders/{id}/links` | Link del portal para una orden sin cotización |

### Colaboradores y asignaciones
| Método | Ruta | Descripción |
|---|---|---|
| `GET` · `POST` | `/collaborators` | Lista (`filter[active]`, `q`), alta |
| `GET` · `PATCH` · `DELETE` | `/collaborators/{id}` | Detalle, actualización, baja |
| `GET` | `/assignments` | Lista; `filter[open]=true` = "¿dónde están los carros?" |
| `POST` | `/work-orders/{id}/assignments` | Mandar trabajo a un colaborador |
| `PATCH` | `/assignments/{id}` | Registrar regreso, terminar o cancelar |

### Pagos
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/work-orders/{id}/payments` | Pagos de una orden |
| `POST` | `/work-orders/{id}/payments` | Registrar pago (`Idempotency-Key`); responde con el saldo nuevo |
| `PATCH` | `/payments/{id}` | Marcar facturado y folio de factura |
| `DELETE` | `/payments/{id}` | Cancelar pago (queda en bitácora) |

### Fotos
| Método | Ruta | Descripción |
|---|---|---|
| `POST` | `/vehicles/{id}/photos` | Subida `multipart/form-data`; máx. 5 MB; se comprime en el servidor |
| `GET` | `/photos/{id}/file` | Archivo; solo con sesión |
| `PATCH` | `/photos/{id}` | `visibleToCustomer`, tipo |
| `DELETE` | `/photos/{id}` | Baja |

### Inicio, reportes y bitácora
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/dashboard` | Carros en proceso, entregas próximas, con colaboradores, saldos pendientes |
| `GET` | `/reports/payments?month=2026-12` | Ingresos del mes; JSON o CSV según `Accept` |
| `GET` | `/audit-logs` | Bitácora; `filter[entity]`, `filter[entityId]` |

### Portal del cliente
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/portal/job` | Vehículo, etapa pública, fechas, cotización, historial visible |
| `GET` | `/portal/photos/{id}/file` | Solo fotos marcadas como visibles |
| `POST` | `/portal/quote/decisions` | Aceptar o rechazar (`If-Match` + `Idempotency-Key`; límite 10/h) |

### Salud
| Método | Ruta | Descripción |
|---|---|---|
| `GET` | `/up` | Liveness (Laravel) |
| `GET` | `/api/v1/health/ready` | Readiness: incluye la base; `503` si no responde |

## Documentación viva

- OpenAPI 3.1 generado desde el código con Scramble en `/docs/api`
  (protegido con sesión en producción).
- Colección Bruno/Postman en `docs/api/` con pruebas, ejecutable desde CI.
