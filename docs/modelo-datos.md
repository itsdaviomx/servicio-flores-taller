# Modelo de datos — fase 1

Base MySQL 8 / MariaDB, `utf8mb4`. Tablas y columnas en inglés `snake_case`
(convención de Laravel); la API las expone en `camelCase` (ver
[api.md](api.md)). La interfaz y la documentación van en español.

## Principios

1. **UUID como clave** en lo que se podrá crear offline (fase 1.5): clientes,
   vehículos, cotizaciones, partidas, fotos. Se generan en el dispositivo y
   nunca chocan con el servidor. En Laravel: `HasUuids` (UUID ordenados).
2. **El folio lo asigna el servidor** (`COT-2026-0001`, `ORD-2026-0001`).
3. **Las partidas copian descripción y precio**: cambiar el catálogo no altera
   cotizaciones ni órdenes anteriores.
4. **Dinero en `DECIMAL(10,2)`**, nunca `FLOAT`.
5. **Totales guardados** y recalculados por el backend al cambiar partidas.
6. **`version`** en cotizaciones, órdenes, pagos y asignaciones para concurrencia optimista (`ETag`).
7. **Borrado lógico** (`deleted_at`) en todo lo que tiene historial.
8. **Bitácora** para precios, pagos, decisiones del cliente, lo acordado con
   colaboradores, cancelaciones y bajas.

## Diagrama

```mermaid
erDiagram
    customers ||--o{ vehicles : tiene
    customers ||--o{ quotes : recibe
    vehicles ||--o{ quotes : ""
    quotes ||--|{ quote_items : contiene
    quotes ||--o{ quote_decisions : ""
    quotes ||--o| work_orders : "se convierte en"
    vehicles ||--o{ work_orders : ""
    work_orders ||--|{ work_order_items : contiene
    work_orders ||--o{ work_order_status_changes : historial
    work_orders ||--o{ payments : ""
    work_orders ||--o{ assignments : ""
    collaborators ||--o{ assignments : recibe
    vehicles ||--o{ photos : ""
    services ||--o{ quote_items : "referencia"
    quotes ||--o{ portal_links : ""
    work_orders ||--o{ portal_links : ""
```

## Tablas

### `customers`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| name | varchar(150) | obligatorio |
| phone | varchar(10) null | 10 dígitos, sin formato: así se busca igual como sea que se capture |
| whatsapp | varchar(10) null | igual que `phone`; si falta, WhatsApp usa `phone`. El `52…` de wa.me se arma al enviar |
| email | varchar(150) null | para avisos del portal |
| notes | text null | |
| tax_id | varchar(13) null | RFC; datos fiscales opcionales |
| legal_name | varchar(200) null | razón social |
| tax_regime | char(3) null | clave SAT (ej. 612) |
| tax_zip | char(5) null | CP fiscal |
| cfdi_use | varchar(4) null | clave SAT (ej. G03) |
| timestamps, deleted_at | | |

Índices: `name`, `phone`, `whatsapp`, `tax_id`.

### `vehicles`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| customer_id | uuid FK | dueño actual; `RESTRICT` al borrar (las bajas son lógicas) |
| make | varchar(50) | marca |
| model | varchar(80) | |
| year | smallint unsigned null | 1900–2100 |
| color | varchar(50) null | |
| paint_code | varchar(30) null | clave para igualación de color |
| plate | varchar(10) null | mayúsculas, sin espacios ni guiones |
| vin | char(17) null | número de serie; sin I, O ni Q |
| notes | text null | |
| timestamps, deleted_at | | |

Índices: `plate`, `vin`. Dar de baja un cliente da de baja sus vehículos en
la misma transacción. No se da de baja si tiene órdenes abiertas, a su nombre
o de alguno de sus vehículos: dejaría un carro del taller sin dueño. Tampoco
se da de baja un vehículo con órdenes abiertas. Clientes pregunta a Órdenes
por un puerto (`OpenWorkOrders`), no por su tabla.

### `services` (catálogo)
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | lo genera el servidor (no se crea offline) |
| name | varchar(120) | único entre los vigentes, sin distinguir mayúsculas |
| category | varchar(50) | texto libre: Hojalatería, Pintura, Pulido…; primera letra en mayúscula |
| reference_price | decimal(10,2) null | sugerido, con IVA; editable en cada partida |
| active | boolean | inactivo = existe, pero no se ofrece al cotizar |
| sort_order | smallint unsigned | 0–9999, orden dentro de su categoría |
| timestamps, deleted_at | | |

UUID aunque no se cree offline: así todo el núcleo usa el mismo `Identifier`
y las partidas (que sí se crean offline) siempre referencian UUIDs.

### `quotes`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| number | varchar(20) null, unique | folio del servidor, asignado en el alta |
| customer_id, vehicle_id | uuid FK restrict | cliente copiado del dueño del vehículo al cotizar |
| status | varchar(20), índice | `draft`, `sent`, `accepted`, `rejected`, `expired` (enum de PHP) |
| issued_on | date | |
| valid_until | date null | vale todo ese día; después ya no se acepta ni se rechaza (se compara con la fecha del taller al decidir; el estado no cambia solo) |
| subtotal, discount, total | decimal(10,2) | con IVA; descuento en monto; calculados por el backend |
| notes | text null | visibles al cliente |
| internal_notes | text null | nunca en el portal |
| version | int unsigned | concurrencia optimista: `UPDATE … WHERE version = ?` |
| sent_at, decided_at | datetime null | |
| timestamps, deleted_at | | índice en `created_at` (orden por defecto de la lista) |

### `quote_items`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| quote_id | uuid FK | cascade |
| service_id | uuid FK null | referencia; puede ser partida libre. `set null` si el servicio se borra físicamente |
| description | varchar(255) | **copiada** |
| quantity | decimal(8,2) | |
| unit_price | decimal(10,2) | **copiado** y editable |
| amount | decimal(10,2) | calculado: `quantity × unit_price`, redondeado al centavo (medio hacia arriba) |
| position | smallint unsigned | orden en la cotización; único con `quote_id` |

Sin timestamps ni borrado lógico: las partidas se reemplazan completas
(`PUT /quotes/{id}/items`) y su historia es la `version` de la cotización.

### `quote_decisions` (evidencia)
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| quote_id | uuid FK | restrict: la evidencia no se borra con la cotización |
| quote_version | int unsigned | la versión exacta que se aceptó o rechazó |
| decision | varchar(20) | `accepted`, `rejected` |
| channel | varchar(20) | `in_person`, `portal` |
| reason | varchar(255) null | motivo del rechazo |
| ip, user_agent | varchar(45), varchar(255) null | solo cuando viene del portal |
| decided_at | datetime | UTC; también se copia a `quotes.decided_at` |

Índice (`quote_id`, `decided_at`). Se escribe en la misma transacción que
el cambio de estado de la cotización: no hay decisión sin evidencia.

### `work_orders`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| number | varchar(20) unique | folio |
| quote_id | uuid FK null, unique | una cotización → máximo una orden |
| customer_id, vehicle_id | uuid FK | |
| status | varchar(20) | `received`, `bodywork`, `prep`, `paint`, `finishing`, `ready`, `delivered`, `cancelled` |
| hold_reason | varchar(20) null | `parts`, `authorization`; se combina con el estado |
| received_at | datetime | |
| promised_on | date null | entrega estimada (visible al cliente) |
| delivered_at | datetime null | |
| mileage | int unsigned null | |
| fuel_eighths | tinyint unsigned null | gasolina en octavos, 0–8 |
| existing_damage | text null | daños que ya traía |
| belongings | text null | objetos y accesorios recibidos |
| subtotal, discount, total | decimal(10,2) | |
| notes | text null | |
| version | int unsigned | |
| timestamps | | |

Índices en `status`, `received_at` y `promised_on` (lista de abiertas,
orden por llegada, atrasadas). Sin `deleted_at`: una orden no se borra, se
cancela con motivo, y el historial la conserva.

Al convertir una cotización se **copian** sus partidas y su descuento a
`work_order_items`: durante el trabajo pueden agregarse cosas sin alterar
lo cotizado. El índice único de `quote_id` impide dos órdenes de la misma
cotización aunque lleguen al mismo tiempo.

**Transiciones**: un trabajo no pasa por todas las etapas (un pulido va de
`received` a `finishing`). Se permite avanzar a cualquier etapa posterior;
regresar exige nota (retrabajo), cancelar también. `delivered` y `cancelled`
son finales. Las reglas viven en el enum del dominio, con pruebas
unitarias.

### `work_order_items`
Igual que `quote_items`, con `work_order_id`.

### `work_order_status_changes`
| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| work_order_id | uuid FK | |
| from_status | varchar(20) null | `null` en el primero (al recibir el carro) |
| to_status | varchar(20) | |
| hold_reason | varchar(20) null | espera con la que quedó |
| note | varchar(255) null | obligatoria al regresar, al cancelar y si es visible |
| visible_to_customer | boolean | la nota aparece en el portal |
| created_at | datetime | |

Solo se inserta. El `id` autoincremental da el orden de los pasos (índice
`(work_order_id, id)`). La cancelación también queda en `audit_logs`, con
quién la hizo; los demás pasos no van a la bitácora.

### `collaborators`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| contact_name | varchar(150) | nombre del maestro; índice |
| workshop_name | varchar(150) null | nombre del taller (muchos trabajan solos); índice |
| specialty | varchar(20) | `bodywork`, `paint`, `mechanical`, `upholstery`, `glass`, `other` |
| phone | varchar(10) null | 10 dígitos sin formato, como en `customers` |
| whatsapp | varchar(10) null | igual que `phone`; si falta, WhatsApp usa `phone` |
| address | varchar(255) null | |
| maps_url | varchar(500) null | link para llegar; solo `http`/`https` |
| notes | text null | |
| active | boolean | inactivo: ya no recibe trabajos nuevos |
| timestamps, deleted_at | | |

No se da de baja a quien tiene asignaciones abiertas: podría tener un carro.
Sus asignaciones pasadas lo siguen nombrando aunque esté dado de baja.

### `assignments`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| work_order_id | uuid FK | índice (`work_order_id`, `status`) |
| collaborator_id | uuid FK | índice (`collaborator_id`, `status`) |
| scope | varchar(255) | qué se le mandó a hacer |
| vehicle_location | varchar(20) | `collaborator` (el carro salió a su taller), `shop` (el maestro vino) |
| status | varchar(20) | `open`, `done`, `cancelled`; índice (`status`, `sent_on`) |
| sent_on | date | día en que se mandó, en el calendario del taller; nunca futuro |
| expected_back_on | date null | no antes de `sent_on` |
| finished_on | date null | al terminar: regresó el carro o acabó el maestro |
| agreed_cost | decimal(10,2) null | lo que se le pagará, con IVA (costo interno) |
| notes | text null | |
| cancelled_at | datetime null | |
| cancellation_reason | varchar(255) null | obligatorio al cancelar |
| version | int unsigned | concurrencia optimista |
| timestamps | | |

Fechas sin hora, como `payments.paid_on`: en el taller se piensa en días
("lo mandé el lunes"), y `created_at` guarda el momento exacto.

Sin pivote con `work_order_items`: las partidas de una orden se reemplazan
completas al editarlas (con IDs nuevos), así que la liga se perdería. Qué
cubre la asignación se describe en `scope`.

**Ubicación del vehículo** (derivada, no guardada): si la orden tiene una
asignación `open` con `vehicle_location = collaborator`, el carro está con
ese colaborador; si no, en el taller. Solo puede haber una así por orden (lo
cuida la aplicación) y, mientras siga abierta, la orden no se entrega.

### `payments`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| work_order_id | uuid FK | índice (`work_order_id`, `paid_on`) |
| amount | decimal(10,2) | > 0, con IVA incluido; no cambia después del alta |
| paid_on | date | día en que entró el dinero, en el calendario del taller; nunca futuro. Define el mes del reporte (índice) |
| method | varchar(20) | `cash`, `transfer`, `card` |
| is_deposit | boolean | anticipo |
| invoiced | boolean | para la contadora |
| invoice_number | varchar(40) null | folio o UUID del CFDI; solo si `invoiced` |
| notes | varchar(255) null | |
| cancelled_at | datetime null | cancelado: sigue visible, pero no cuenta |
| cancellation_reason | varchar(255) null | obligatorio al cancelar |
| version | int unsigned | concurrencia optimista |
| timestamps | | |

Un pago no se borra ni cambia de monto: si se capturó mal se **cancela con
motivo** y se registra otro. Así el saldo siempre tiene historia y el
reporte de un mes ya entregado a la contadora solo cambia por una
cancelación visible.

Saldo = `work_orders.total − SUM(payments.amount)` de pagos no cancelados.
Se calcula al leer (subconsulta), no se guarda: no hay un total de pagos que
pueda desincronizarse.

### `photos`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| vehicle_id | uuid FK | siempre ligada al carro |
| work_order_id, quote_id | uuid FK null | exactamente uno de los dos |
| kind | varchar(20) | `intake`, `progress`, `delivery` (orden) o `quote` (cotización) |
| path | varchar(255) | JPEG en el disco privado, fuera de `public/`: `photos/{vehicle_id}/{id}.jpg` |
| thumbnail_path | varchar(255) | miniatura de 480 px: `…/{id}-thumb.jpg` |
| width, height | smallint unsigned | del JPEG guardado (hasta 2048) |
| bytes | int unsigned | |
| visible_to_customer | boolean | por defecto `false` |
| taken_at | datetime | UTC; sin dato, cuando se subió |
| timestamps | | |

Índices: `(work_order_id, taken_at)`, `(quote_id, taken_at)` y
`(vehicle_id, taken_at)`. Una foto se **borra de verdad**, con sus
archivos: no es un dato contable y puede ser algo que no debía tomarse.
Las llaves foráneas son `restrict`: una orden o cotización con fotos no se
borra por accidente.

### `portal_links`
| Columna | Tipo | Notas |
|---|---|---|
| id | uuid PK | |
| token_hash | char(64) unique | SHA-256 del token; el token nunca se guarda |
| quote_id, work_order_id | uuid FK null | exactamente uno (lo garantiza el dominio) |
| created_at | datetime | |
| last_used_at | datetime null | última vez que se abrió |
| revoked_at | datetime null | |

Índices: `(quote_id, created_at)` y `(work_order_id, created_at)`.

No hay `expires_at`: el vencimiento se **calcula** (30 días después de que
el trabajo se cerró: orden entregada o cancelada, cotización rechazada o
vencida). Guardarlo obligaría a que la orden y la cotización actualizaran
los links al cerrarse; calculado, nunca se desfasa.

Si la cotización se convierte en orden, el mismo link muestra la orden; uno
de la orden muestra la cotización de la que salió.

### `audit_logs`
| Columna | Tipo | Notas |
|---|---|---|
| id | bigint PK | da el orden |
| actor | varchar(10) | `user` (alguien del taller), `portal` (el cliente desde su link) o `system` (consola) |
| user_id | bigint FK null | quién, si `actor = user`; `RESTRICT` |
| entity | varchar(40) | `payment`, `quote`, `work_order`, `assignment`, `portal_link`, `photo`, `customer`, `vehicle` |
| entity_id | varchar(36) | |
| action | varchar(40) | `created`, `updated`, `deleted`, `cancelled`, `accepted`, `rejected`, `revoked` |
| subject | varchar(200) null | cómo se llamaba lo que cambió (folio, nombre, vehículo, monto), por si después se borra |
| work_order_id | uuid null | la orden a la que pertenece; sin llave foránea |
| quote_id | uuid null | la cotización a la que pertenece; sin llave foránea |
| changes | json null | `[{"field", "from", "to"}]`, valores como texto |
| correlation_id | char(36) null | el `X-Correlation-Id` de la petición: liga con los logs |
| created_at | datetime | UTC |

Solo se inserta: no hay forma de editar ni borrar un renglón. Cada caso de
uso lo escribe con el puerto `AuditTrail`, en la misma transacción que el
cambio; si la bitácora falla, el cambio tampoco queda. Quién lo hizo y la
petición los pone el adaptador, no el caso de uso.

Qué se anota (el detalle de `changes` está en [api.md](api.md#inicio-reportes-y-bitácora)):
pagos (alta, corrección, cancelación); precio de cotizaciones y órdenes
(partidas, descuento y total: las notas y fechas no); decisiones del cliente,
en persona o desde el portal; altas y cancelación de órdenes; lo acordado con
colaboradores; links del portal generados y revocados; bajas de
cotizaciones, clientes, vehículos y fotos.

`work_order_id` y `quote_id` alimentan la sección "Cambios" de cada ficha.
No tienen llave foránea a propósito: la bitácora no impide borrar y se
conserva aunque lo demás se borre. Índices: `(entity, entity_id, id)`,
`(work_order_id, id)`, `(quote_id, id)` y `created_at` (filtro por fechas).

### `idempotency_keys`
| Columna | Tipo | Notas |
|---|---|---|
| scope | varchar(60) | `user:{id}`; en el portal, `portal:{link_id}` |
| idempotency_key | char(36) | UUID del cliente (`key` es palabra reservada en MySQL) |
| method, path | varchar(10), varchar(255) | |
| request_hash | char(64) | SHA-256 de método, ruta y cuerpo (campos ordenados) |
| response_status | smallint unsigned | solo respuestas exitosas |
| response_headers | text | JSON con `Content-Type`, `ETag` y `Location` |
| response_body | mediumtext | la respuesta tal cual se envió |
| created_at | datetime | con índice; vale 24 h y `idempotency:purge` la borra |

PK compuesta (`scope`, `idempotency_key`).

### `document_sequences`
| Columna | Tipo | Notas |
|---|---|---|
| series | varchar(40) PK | una serie por tipo y año: `quotes-2026`, `work-orders-2026` |
| last_value | int unsigned | último folio entregado |

El siguiente número se toma **dentro de la transacción del alta**: el
`UPDATE … SET last_value = last_value + 1` bloquea la fila hasta el commit,
así dos altas simultáneas no repiten folio, y si el alta falla el número se
libera con el rollback (no hay huecos). El año es el de la fecha del
documento (`issued_on`) en la zona del taller (`WORKSHOP_TIMEZONE`, defecto
`America/Mexico_City`); la aplicación y la base trabajan en UTC.

Más las tablas estándar de Laravel: `users`, `sessions`, `cache`, `jobs`.

## Etiquetas del portal

| Estado interno | Lo que ve el cliente |
|---|---|
| `received` | Recibido |
| `bodywork` | En hojalatería |
| `prep` | En preparación |
| `paint` | En pintura |
| `finishing` | Pulido y detalles |
| `ready` | Listo para entregar |
| `delivered` | Entregado |
| `hold_reason = parts` | Esperando material |
| `hold_reason = authorization` | Esperando tu autorización |
| `cancelled` | Orden cancelada |

Una asignación a un colaborador **no se muestra**: el cliente ve la etapa.

## IVA

**Todos los precios incluyen IVA.** Partidas, totales, pagos y saldos se
capturan y guardan con IVA incluido; es lo que el cliente ve y paga. No hay
columnas de IVA en las tablas.

El desglose se calcula solo donde se necesita (export para la contadora y,
si se pide, la vista impresa de la cotización):

- `base = round(total / (1 + tasa), 2)`
- `iva = total − base` (así base + IVA siempre suman exactamente el total)

La tasa es configuración (`TAX_RATE=0.16`, la general en Puebla), no una
constante en el código. El cálculo vive en el dominio (`Shared`) con `Money`
y tiene pruebas, incluidos los redondeos.

## Export para la contadora

Pagos no cancelados con `paid_on` en el mes, unidos a orden, cliente y
vehículo: fecha, folio, cliente, RFC, vehículo, forma de pago, anticipo,
facturado, folio de factura, monto (con IVA), base e IVA. El IVA se separa
**pago por pago** (lo que efectivamente entró) y los totales suman cada
columna. `GET /api/v1/reports/payments?month=…` con `Accept: text/csv`
(detalle en `docs/api.md`).

## Pendiente

- **Cambio de dueño de un vehículo**: se edita `customer_id`; las cotizaciones
  y órdenes conservan el cliente original.
