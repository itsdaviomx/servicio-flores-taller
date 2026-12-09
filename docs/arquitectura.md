# Arquitectura — Sistema del taller

Sistema de gestión para un taller de hojalatería y pintura: clientes, vehículos,
cotizaciones, órdenes de trabajo, colaboradores externos, cobros y un portal
para que el cliente siga su vehículo. Primer cliente real: Servicio Flores.

Toma como referencia de prácticas el proyecto `employee-service` (versionado,
contrato HTTP estricto, idempotencia, correlation ID, OpenAPI, pruebas por
capas, CI, Git Flow), adaptadas a Laravel y a hosting compartido.

## Restricciones

| Restricción | Consecuencia |
|---|---|
| Costo de infraestructura $0 | HostGator (reseller ya pagado): PHP 8.5 + MySQL. Sin Docker ni servicios administrados en producción. |
| Un solo usuario interno, en iPad | Sin roles internos. Interfaz táctil, horizontal, instalable (PWA). |
| Internet del taller inestable; cotizaciones fuera de vez en cuando | v1 en línea. Offline en fase 1.5, ya previsto en IDs y API. |
| Repositorio público de portafolio | Sin secretos ni datos reales en el repo. Nombre y datos del negocio por configuración. |

## Stack

| Capa | Elección |
|---|---|
| Backend | **Laravel 13** (requiere PHP ≥ 8.3; producción en 8.5) |
| Base de datos | MySQL 8.0 (la del hosting), `utf8mb4` |
| Autenticación interna | Laravel Sanctum, modo SPA: cookie de sesión `HttpOnly` + CSRF, mismo dominio |
| Portal del cliente | Link con token en el fragmento (`/portal#token`) → sesión de Laravel acotada a ese trabajo |
| Frontend | React 19 + TypeScript + Tailwind 4 (Vite), servido por Laravel desde el mismo dominio |
| Documentación de API | OpenAPI 3.1 generado desde el código (Scramble) + colección Bruno/Postman |
| Pruebas | Pest (unitarias, de contrato HTTP y de integración con MySQL) |
| Calidad | Laravel Pint (estilo), Larastan/PHPStan (análisis estático), `composer audit`, `npm audit` |
| CI | GitHub Actions con MySQL desechable |
| Despliegue | Build local → FTP con TLS (el hosting no tiene SSH); un cron migra al ver el release nuevo. Raíz del subdominio = `public/` ([guía](despliegue.md)) |

`composer.json` fija `config.platform.php = 8.5` para que las dependencias se
resuelvan para producción aunque el equipo local tenga una versión más nueva.

## Vista general

```mermaid
flowchart LR
    ipad([iPad · app interna]) --> spa[SPA interna]
    cliente([Cliente · celular]) --> portal[Portal del cliente]
    spa -->|/api/v1 · cookie Sanctum| api
    portal -->|/api/v1/portal · sesión del portal| api
    subgraph hosting [HostGator · taller.example.com]
        api[Laravel · API v1] --> db[(MySQL)]
        api --> files[Fotos privadas<br/>fuera de public/]
    end
    db --> backup[Respaldo diario<br/>fuera del hosting]
    files --> backup
```

Una sola aplicación Laravel sirve la API y los archivos estáticos de las dos
interfaces. Al compartir dominio, la autenticación usa cookies (sin tokens en
`localStorage`) y no hace falta CORS.

## Monolito modular, no microservicios

Una sola aplicación desplegable, dividida en **módulos** (bounded contexts)
con fronteras estrictas. Microservicios no aplican aquí:

- El hosting compartido no corre varios servicios, contenedores ni procesos
  permanentes.
- Convertir una cotización en orden guarda la recepción, las partidas y su
  registro de bitácora en una transacción. El anticipo es opcional y se
  registra después, desde la orden, en su propia transacción.
- Cada servicio extra es otro despliegue, otra base y otra red que puede
  fallar, sin beneficio de escala.

Las fronteras se mantienen como si fueran servicios: un módulo solo habla con
otro a través de su capa de aplicación, nunca toca su infraestructura ni sus
tablas. Si un módulo algún día necesita vivir aparte, se extrae sin reescribir
el dominio. Las pruebas de arquitectura lo hacen cumplir.

## Arquitectura hexagonal

Puertos y adaptadores, con POO: entidades y value objects con comportamiento,
casos de uso como clases, dependencias por constructor hacia interfaces.

```text
src/                        Namespace Workshop\ — el núcleo, por módulo
├── Shared/                 Núcleo compartido. Domain: Money, Quantity, Identifier,
│                           CalendarDate, PhoneNumber, TaxRate (desglose de
│                           IVA), errores base (VersionConflict…).
│                           Application: paginación, IdGenerator, Clock,
│                           TransactionRunner, AuditTrail (bitácora).
│                           Infrastructure: Problem Details, listados,
│                           ETag/If-Match, folios (DocumentSequence),
│                           validación de partidas (LineItemRules),
│                           middleware (correlation id, cabeceras, JSON).
├── Customers/              Clientes y vehículos
├── Catalog/                Servicios y precios de referencia
├── Quotes/                 Cotizaciones, partidas, decisiones
├── WorkOrders/             Órdenes, etapas, tablero de Inicio
├── Collaborators/          Colaboradores y asignaciones
├── Payments/               Pagos, saldos, export para la contadora
├── Photos/                 Fotos de órdenes y cotizaciones
├── Portal/                 Links y vista pública del cliente
└── Audit/                  Bitácora: guarda y consulta (el puerto es de Shared)

Cada módulo:
├── Domain/                 PHP puro: entidades, value objects, enums de estado,
│                           reglas e interfaces de repositorio (puertos de salida).
├── Application/            Un caso de uso por clase (CreateQuote, DecideQuote,
│                           ConvertQuoteToWorkOrder, RecordPayment…), comandos
│                           de entrada y DTOs de salida. Solo conoce puertos.
└── Infrastructure/
    ├── Persistence/        Modelos Eloquent + repositorios que implementan los
    │                       puertos + mappers modelo ↔ entidad. Las lecturas
    │                       (listados, detalle) van directo a vistas planas.
    ├── Http/V1/            Controladores delgados, FormRequests (solo tipos) y
    │                       el mapeo a JSON; rutas del módulo.
    └── <Módulo>ServiceProvider  Enlaza puertos con adaptadores y monta las rutas.

app/                        Solo lo que no es del negocio: usuarios, sesión
                            (login), comandos de consola y lo que la PWA pide
                            al servidor (manifest, versión del build).
```

Ejemplo completo, que sirve de plantilla para los demás módulos:
`src/Customers/` (clientes y vehículos), con sus pruebas en
`tests/Unit/Customers/` (dominio y casos de uso con dobles en memoria de
`tests/Support/`) y `tests/Feature/Customers/` (contrato HTTP contra la base).

```mermaid
flowchart LR
    http[Http/V1<br/>controladores] --> app[Application<br/>casos de uso]
    app --> domain[Domain<br/>entidades · reglas]
    app --> port{{Puertos<br/>QuoteRepository<br/>TransactionRunner<br/>Clock}}
    persistence[Persistence<br/>Eloquent] -. implementa .-> port
    persistence --> db[(MySQL)]
```

**Reglas que se comprueban en cada corrida de pruebas** (Pest `arch()`):

- `Domain` no usa Laravel, Eloquent ni otras capas.
- `Application` no usa Laravel ni la infraestructura.
- Un módulo nunca usa la infraestructura de otro. La excepción es `Shared`,
  cuya infraestructura existe para que la usen las demás; aun así, ningún
  `Domain` ni `Application` puede usarla.
- Todo `src/` declara `strict_types`; las clases del dominio son `final`.

**Decisiones:**

- **Escrituras por el dominio, lecturas directas.** Lo que cambia el negocio
  pasa por entidad + caso de uso. Los listados paginados y el dashboard usan
  puertos de consulta que devuelven DTOs de lectura, sin reconstruir entidades
  (CQRS ligero): menos mapeo donde no hay reglas que proteger.
- **La transacción es un puerto** (`TransactionRunner`), como en
  `employee-service`: el caso de uso pide atomicidad sin depender de Laravel.
- **Transiciones de estado en el dominio**: una orden no pasa de `delivered`
  a `paint`; la regla vive en el enum y tiene pruebas unitarias.
- **Importes calculados en el servidor** con `Money` (centavos enteros).
- **Entre módulos, por puertos propios.** Cotizaciones necesita saber de
  quién es un vehículo y si un servicio existe; lo pide con puertos de su
  `Application` (`VehicleOwners`, `CatalogServices`) que su infraestructura
  implementa con los repositorios del **dominio** de Clientes y Catálogo.
  Nunca toca sus modelos Eloquent ni sus tablas para escribir; las lecturas
  planas (lista y detalle) sí hacen `JOIN` con `customers` y `vehicles`.
  Órdenes repite el patrón con sus propios puertos.
- **Convertir una cotización es asunto de Órdenes.** `WorkOrders` lee la
  cotización con su puerto `ConvertibleQuotes` (adaptador sobre el
  `QuoteRepository` del dominio de Cotizaciones) y copia partidas y
  descuento; Cotizaciones no conoce a Órdenes y solo su lectura hace `JOIN`
  con `work_orders` para mostrar a qué orden pasó. "Una orden por
  cotización" se revisa en el caso de uso y lo garantiza el índice único de
  `quote_id`: si dos conversiones chocan, la segunda es `409`.
- **Concurrencia optimista en dos capas.** El caso de uso compara la
  versión de `If-Match` con la leída (`VersionConflict` → `412`), y el
  repositorio guarda con `UPDATE … WHERE version = ?`: si otra petición ganó
  entre la lectura y la escritura, también es `412`, nunca un cambio pisado.
- **Idempotencia como middleware HTTP** (`RequireIdempotencyKey`): guarda
  la respuesta exitosa por usuario y clave, y la repite sin llegar al caso
  de uso. Es un asunto del protocolo, no del dominio; la regla de negocio
  ("se decide una vez") vive en la entidad y la versión la protege en la
  base, así que dos peticiones simultáneas con la misma clave tampoco
  deciden dos veces: una gana y la otra recibe `412`.
  El alta de pagos reserva la clave antes de registrar el pago. La
  reserva, el pago, la bitácora y la respuesta quedan en una transacción
  de MySQL, así que un reintento simultáneo recibe la respuesta original
  al terminar la primera petición exitosa.
- **Pagos: dinero que no se edita.** `Payments` pregunta a Órdenes con su
  puerto `PayableOrders` (adaptador sobre el `WorkOrderRepository`) si la
  orden existe y no está cancelada. Un pago no cambia de monto ni se borra:
  se cancela con motivo y queda a la vista, para que el saldo y el reporte
  ya entregado a la contadora tengan historia. El saldo no se guarda: la
  lectura de órdenes y la de pagos lo suman con una subconsulta sobre
  `payments` (lectura plana entre módulos, como los `JOIN` de arriba).
- **Colaboradores: dónde está el carro.** `Collaborators` pregunta a
  Órdenes con su puerto `AssignableOrders` (adaptador sobre el
  `WorkOrderRepository`) si la orden existe y sigue abierta. La ubicación
  del vehículo no se guarda: es la asignación abierta "fuera del taller"
  más reciente, que la lectura de órdenes trae con una subconsulta sobre
  `assignments`. Para el sentido contrario, Órdenes tiene su propio puerto
  `VehicleWhereabouts` (lectura plana de `assignments`): `ChangeWorkOrderStatus`
  lo consulta para no marcar entregado un carro que sigue con un maestro.
  Así ningún módulo usa el dominio del otro en las dos direcciones.
- **El tablero de Inicio vive en Órdenes.** `GET /dashboard` cuenta
  órdenes, así que su puerto de consulta (`DashboardQueries`) es de
  `WorkOrders`; como el saldo y "dónde está el carro", lee `payments` y
  `assignments` en plano, con las mismas reglas que los filtros del listado
  (atrasada, con saldo, con un colaborador) para que cada número cuadre con
  la lista a la que lleva. Responde solo números: las listas cortas del
  Inicio son los listados de siempre con `perPage` chico. Los saldos se
  suman con `Money`, no en SQL, porque SQLite los sumaría como flotantes.
- **Fotos: un módulo aparte.** Son de una orden o de una cotización, así
  que no caben en ninguno de los dos; `Photos` pregunta por el dueño (y su
  carro) con su puerto `PhotoOwners`, cuyo adaptador usa los repositorios
  de Órdenes y Cotizaciones. El procesamiento y el disco también son
  puertos (`PhotoProcessor`, `PhotoFiles`): el caso de uso se prueba sin GD
  ni archivos, y si guardar en la base falla borra lo que ya escribió.
  `GdPhotoProcessor` usa GD, que trae PHP en el hosting compartido: sin
  Imagick ni programas externos. Toda foto se vuelve a codificar, venga de
  la app o no: un JPEG limpio, enderezado según el EXIF, sin metadatos (el
  GPS de la cámara no se guarda) y con tamaño acotado (2048 px, más una
  miniatura de 480). Los archivos van al disco privado (`storage/app/private`),
  nunca a `public/`, y se sirven por la API con la sesión.
- **Portal: lee en plano, escribe por los dueños.** Lo que ve el cliente
  junta cotización, orden, cliente, vehículo, pagos, etapas y fotos; su
  puerto de consulta (`PortalJobQueries`) lo lee en plano, con las reglas
  de visibilidad en la consulta misma (nada interno sale de la base). Las
  dos escrituras van por puertos: `PortalJobs` manda la cotización al
  generar el link (adaptador sobre el `QuoteRepository`) y
  `PortalQuoteDecisions` decide con el caso de uso `DecideQuote` de
  Cotizaciones, canal `portal` y la evidencia (IP y navegador). Así la
  regla "se decide una vez, sobre la versión que se vio" es la misma en
  persona y desde el celular. El vencimiento del link no se guarda: se
  calcula de cuándo se cerró el trabajo.
- **La bitácora es un puerto de `Shared`** (`AuditTrail`), no eventos ni
  observers de Eloquent. Cada caso de uso que mueve dinero o decide algo
  arma su renglón (qué cambió, antes y después, de qué orden o cotización)
  y lo anota dentro de su misma transacción: si la bitácora falla, el
  cambio no queda, y no hay forma de cambiar un precio sin dejar rastro. El
  adaptador (módulo `Audit`) pone lo que el caso de uso no sabe: quién (el
  usuario, o el cliente si la petición llegó por el portal), el
  `X-Correlation-Id` y la hora. Se anota lo que importa al dinero y a las
  decisiones, no cada campo: notas, fechas y etapas no van (las etapas
  tienen su historial). La consulta (`GET /audit-logs`) es de solo lectura.
- **El IVA se desglosa al reportar, no al guardar.** Los importes se guardan
  con IVA incluido; `TaxRate` (dominio de `Shared`, tasa de `TAX_RATE`)
  separa base e IVA de cada pago en enteros, sin flotantes, y los totales
  suman cada columna. Si la tasa cambiara, se reporta con la nueva: es una
  decisión consciente mientras el IVA general siga en 16 %.
- **"Hoy" es un puerto** (`Clock`), en la zona del taller
  (`WORKSHOP_TIMEZONE`, defecto `America/Mexico_City`): fechas por defecto y
  el año del folio no dependen de que el servidor corra en UTC, y las
  pruebas fijan el día.
- **Costo asumido**: más archivos (mappers, interfaces) que un Laravel
  tradicional, a cambio de un núcleo que se prueba sin framework ni base.

## Interfaz responsiva

Pensada primero para iPad, pero funciona en celular y computadora:

| Pantalla | Navegación | Contenido |
|---|---|---|
| Celular (< 768 px) | Menú fijo abajo | Una columna |
| iPad (768–1279 px) | Barra lateral | Lista y detalle lado a lado en horizontal |
| Computadora (≥ 1280 px) | Barra lateral | Lista y detalle con más espacio |

Botones de al menos 44 px de alto (táctiles) y respeto del área segura del
iPad y del iPhone. El portal del cliente se diseña primero para celular.

## Frontend

**React 19 + TypeScript (modo estricto) + Tailwind CSS 4**, compilado con
Vite y servido por Laravel.

Dos entradas de Vite, para que el cliente no descargue la app interna:

| Entrada | Ruta | Para |
|---|---|---|
| `admin` | `/` | App interna, PWA instalable en iPad |
| `portal` | `/portal` | Cliente desde su celular; ligera, sin login |

### App interna (`resources/js/admin`)

- **Rutas** con React Router (`router.tsx`); Laravel entrega el mismo HTML en
  todas. Sin sesión, `RequireSession` manda a `/login?next=…`, y `next` solo
  acepta rutas del mismo origen.
- **Datos** con TanStack Query. Un `401` en cualquier petición cierra la
  sesión en la app; solo se reintentan fallas de red y `5xx`.
- **Cliente HTTP** propio (`shared/api/client.ts`): CSRF de Sanctum (pide un
  token nuevo ante un `419`) y errores RFC 9457 como `ApiError` con `code`,
  `fieldErrors` y `correlationId`. `api.download` pide archivos con el
  `Accept` que toque (el CSV de pagos) y usa el nombre que propone el
  servidor.
- **Altas con `PUT` y un UUIDv7 generado en el navegador**, uno por
  formulario: repetir "Guardar" no duplica, y es el mismo camino que usa la
  [captura en campo](#captura-en-campo). El catálogo es la excepción: se edita con conexión y sus altas
  usan `POST`, igual que los colaboradores. **Ediciones con `PATCH`** (JSON Merge Patch) solo con lo que
  cambió.
- **Validación en el servidor:** el formulario muestra todos los errores del
  `422` juntos y enfoca el primero.
- Búsqueda, orden y filtros viven en la URL (`?q=`, `?sort=`, `?status=`):
  "atrás" y los enlaces conservan la lista. Los controles son comunes
  (`shared/ui/list.tsx`).
- **Dinero:** la API lo manda como texto decimal y `formatMoney` lo agrupa
  como texto ("1250.00" → "$1,250.00"), sin pasar por `float`. Los totales
  que se ven mientras se captura una cotización se calculan en centavos con
  `BigInt` (`shared/money.ts`) y con el mismo redondeo que el servidor; al
  guardar, el servidor recalcula y su resultado es el que se muestra.
- **Fechas sin hora** (`"2026-12-04"`) con `formatCalendarDate`, que no las
  corre un día por la zona horaria.
- **Cotizaciones:** una sola pantalla para alta y edición. El alta usa `PUT`
  con UUID; la edición manda un solo `PATCH` con las condiciones que
  cambiaron y, si cambiaron, todas las partidas, con `If-Match` de la versión
  que se abrió. En cotizaciones y órdenes, si falla una consulta en segundo
  plano, el formulario conserva los cambios mientras siga abierto. Si llega
  una versión distinta o el servidor responde `412`, se bloquea el guardado
  y se ofrece cargar la versión actual. Esa acción descarta los cambios
  locales una vez recibida la versión del servidor. Los errores
  `items.N.campo` se ubican en la partida que estaba en esa posición al
  enviar, aunque después se quiten partidas. Los servicios se eligen del
  catálogo en un panel (`shared/ui/Sheet.tsx`), varios a la vez.
- **Respuesta del cliente:** en el detalle, "Registrar aceptación" o
  "Registrar rechazo" (con motivo opcional) piden confirmación. Cada intento
  genera su `Idempotency-Key` al abrir el diálogo y la repite si se
  reintenta, así una mala señal no decide dos veces; cambiar el motivo ya es
  otra petición y lleva clave nueva. Pasada la vigencia (con la fecha del
  dispositivo; el servidor decide con la del taller) no se ofrecen: el
  detalle dice cuándo venció, lleva a cambiar la vigencia y no deja generar
  el link.
- **Órdenes:** la lista abre en "En el taller" y filtra atrasadas o por
  etapa. Una orden nace de dos formas: "Recibir el carro" en una cotización
  aceptada (solo se capturan kilometraje, gasolina, daños, objetos y
  entrega estimada; las partidas se copian) o "Nueva orden" con el vehículo
  y sus partidas. Las dos son `POST` con una `Idempotency-Key` por
  formulario. En el detalle, "Pasar a…" propone la etapa siguiente y
  "Cambiar etapa o espera" deja elegir cualquiera; los dos abren el mismo
  diálogo (nota, espera, mostrar al cliente) con `If-Match`. Regresar o
  cancelar piden motivo; lo valida el servidor y el diálogo muestra su
  error en el campo. La lista dice cuánto debe cada orden y filtra "Con
  saldo pendiente" o solo "Entregadas con saldo".
- **Pagos:** en el detalle de la orden, total, pagado y saldo, y cada pago
  con su forma de pago, anticipo y factura. "Registrar pago" abre un panel
  con "Liquidar el saldo" y una vista previa de cómo queda la cuenta; es un
  `POST` con una `Idempotency-Key` por panel abierto. "Corregir" cambia todo
  menos el monto (`PATCH` con `If-Match`); un monto equivocado se cancela
  con motivo y se registra otro. "Pagos" (`/pagos?mes=2026-12`) muestra lo
  cobrado en el mes con base e IVA separados y descarga el CSV para la
  contadora.
- **Colaboradores:** su lista (activos por omisión, por especialidad) y su
  ficha con llamar, WhatsApp, "Cómo llegar" y todo lo que se le ha mandado.
  El trabajo se manda desde la orden, en un panel (`POST` con una
  `Idempotency-Key` por panel abierto) que pide si el carro sale o el
  maestro viene; si el carro ya está con otro, esa opción se bloquea y dice
  con quién. Lo abierto se termina ("Ya regresó" / "Ya terminó", con fecha),
  se corrige o se cancela con motivo, todo con `If-Match`. La orden muestra
  con quién está el carro arriba, en la etapa y en la lista (filtro "Con un
  colaborador"), y al entregar avisa que primero debe regresar. "Trabajos
  abiertos" (`/colaboradores/trabajos`) responde "¿dónde están los
  carros?", con lo atrasado en rojo.
- **Inicio:** el día del taller y tarjetas con lo que hay que atender hoy
  (en el taller y en espera, atrasadas y para hoy, listas para entregar,
  carros con colaboradores y atrasados, por cobrar y cuánto de carros ya
  entregados), los carros por etapa y tres listas cortas: próximas
  entregas, carros con colaboradores y entregadas con saldo. Cada número y
  cada "Ver todas" abre la lista filtrada que lo explica. Se vuelve a pedir
  cada vez que se abre o se regresa a la app (`staleTime: 0`): lo cambian
  órdenes, pagos y colaboradores, también desde otro equipo.
- **Fotos:** en el detalle de la orden y de la cotización. "Agregar fotos"
  abre en el iPad la cámara o la galería y acepta varias; cada una se
  reduce en el navegador (2048 px, JPEG; `createImageBitmap` la endereza) y
  se sube una por una con su propia `Idempotency-Key`, así un reintento no
  la duplica. Las que fallan se quedan en la lista con el motivo para
  reintentar o descartar. En la orden se elige el tipo (recepción, avance,
  entrega); por omisión, el que toca según la etapa. Una orden que salió de
  una cotización muestra arriba las fotos "Al cotizar". El visor deja
  marcar si el cliente la ve, cambiar el tipo y borrar. Las `<img>` van con
  `referrerPolicy="origin"`, como el cliente HTTP, para que Sanctum
  reconozca la sesión.
- **Link para el cliente:** en el detalle de la cotización y de la orden.
  "Generar link" muestra el link una sola vez con "Enviar por WhatsApp" (al
  número del cliente, con el mensaje escrito) y "Copiar"; abajo, cada link
  con cuándo se abrió por última vez, su estado y "Revocar". Una cotización
  sin partidas, rechazada o vencida no deja generar.
- **Bitácora:** "Cambios" al final del detalle de la orden y de la
  cotización (sus pagos, precios, colaboradores, links y fotos), y la
  pantalla Bitácora con filtros por tipo y fechas. Cada renglón dice qué
  pasó, quién y cuándo, y los campos con antes → después en palabras del
  taller ("Forma de pago: Efectivo → Transferencia"); las partidas, antes y
  ahora una debajo de otra. Cualquier cambio que se guarde vuelve a pedir la
  bitácora (un `onSuccess` global en la caché de mutaciones).
- **Según el ancho del contenido**, no de la pantalla (container queries):
  en el iPad vertical la barra lateral deja poco espacio, así que las
  partidas y los pagos del mes se ven como tarjetas y la búsqueda va arriba
  de los filtros; en horizontal, como tabla y en una sola fila.
- **Navegación:** barra lateral en iPad y computadora; en el celular, menú
  inferior con cinco secciones ("Maestros" son los colaboradores). Lo que no
  cabe ahí (el catálogo, los pagos del mes, la bitácora) se abre desde el
  final de Inicio. Desde la ficha del cliente se cotiza cada vehículo y se ven sus
  cotizaciones recientes.

### PWA (app interna)

- **Instalable** en el iPad y el celular ("Agregar a pantalla de inicio").
  El manifest (`/manifest.webmanifest`) lo genera Laravel con
  `WORKSHOP_NAME` y `WORKSHOP_SHORT_NAME` (el nombre bajo el ícono), así el
  repo no trae el nombre del taller. El navegador lo pide sin cookies, así
  que la ruta no abre sesión. El ícono es genérico
  (`resources/icons/icon.svg`; los PNG de `public/app-icons/` salen de ahí), con
  una versión `maskable` para Android.
- **Service worker** (`public/sw.js`, solo con el build de producción):
  guarda la app, nunca respuestas de la API (lo capturado sin conexión lo
  guarda la app en IndexedDB: [captura en campo](#captura-en-campo)). Las
  páginas van primero a la red, y cada respuesta buena se guarda como "la
  app": todas las rutas son el mismo HTML, sin datos del usuario. Sin
  conexión, o si la red tarda más de 4 segundos, se abre esa copia; sin
  copia, `public/offline.html`. Al instalarse ya guarda la página y los
  archivos de `/build/assets/` que carga, así que abre sin red desde la
  primera visita. La copia conserva la cabecera CSP con la que llegó, cuyo
  nonce es el de ese HTML. Los assets llevan huella en el nombre y se sirven
  de la caché. La API, la sesión, las fotos y el portal (sus páginas y los
  archivos que piden) siguen por la red.
- **Un archivo que falta no se guarda.** La ruta general de React no
  contesta por un archivo (`/build/…` ni nada con extensión): un asset que
  aún no se sube da `404`, no la app con `200`. El worker además solo guarda
  un `200` del mismo origen con el tipo que corresponde (`.js` →
  JavaScript, `.css` → CSS, nunca HTML), y lo vuelve a revisar al leerlo: si
  encuentra otra cosa, la borra y va a la red. Su caché es opcional: si
  falla (sin espacio, modo privado), la respuesta de la red se entrega igual.
  Al activarse solo borra sus propias cachés (`shell-vN`, `assets-vN`) de
  versiones anteriores.
- **Versión nueva:** el HTML trae la huella del build publicado
  (`<meta name="app-version">`, de `public/build/manifest.json`) y cada
  respuesta de la API, la del servidor (`X-App-Version`). Si difieren, arriba
  aparece "Hay una versión nueva" con "Actualizar". Recargar lo
  decide el usuario, para no perder un formulario a medias. En desarrollo
  (Vite) no hay versión ni aviso.
- **Sin conexión:** mientras el equipo no tenga red, un aviso arriba dice
  que para guardar cambios hace falta internet y lleva a Captura en campo;
  lo ya abierto se sigue viendo.
- **iOS:** `apple-touch-icon`, barra de estado blanca (`default`) y márgenes
  del área segura en los cuatro lados (`viewport-fit=cover`): con el celular
  en horizontal, la muesca no tapa el menú ni el contenido.
- El portal del cliente no ofrece instalación ni registra su propio worker.

### Captura en campo

Para cotizar donde no hay señal (fase 1.5): en `/campo` se registra un
cliente **nuevo**, su vehículo, una cotización borrador y sus fotos, y todo se
queda en el iPad hasta que haya conexión. Los clientes ya registrados se
buscan en Clientes, con internet: el iPad no guarda copia de la base. Pagos,
órdenes y lo demás siguen siendo en línea. Código en
`resources/js/admin/field/`.

- **IndexedDB** (`taller-campo`): `captures` (lo escrito, tal como lo muestra
  el formulario), `photos` (el JPEG ya reducido, como `ArrayBuffer`) y
  `catalog` (copia de los servicios activos, para elegir partidas sin señal;
  se renueva al abrir una captura con conexión). Se guarda mientras se
  escribe, así que si iOS cierra la app (por ejemplo al abrir la cámara) no
  se pierde nada. Al crear la primera captura se pide `storage.persist()`.
- **Una sola vez.** Los UUIDv7 del cliente, el vehículo y la cotización se
  generan al empezar la captura, y cada foto tiene el suyo como
  `Idempotency-Key`. Al subir: `PUT` del cliente, `PUT` del vehículo, `PUT` de
  la cotización (el servidor le pone el folio) y `POST` de cada foto. Cada
  paso se anota en el iPad al terminar; si se corta la señal, se sigue donde
  se quedó, y repetir un paso no duplica (`PUT` idempotente, la foto con
  `Idempotent-Replayed`). Si la cotización ya existe con otro contenido (`409
  QUOTE_ALREADY_EXISTS`: llegó, pero se perdió la respuesta y después se editó
  aquí) se queda la del servidor. Al terminar, la captura y sus fotos se
  borran del iPad.
- **Cuándo sube:** al abrir la app, al volver la red, al regresar a la app y
  cada minuto, mientras haya sesión. Una pestaña a la vez (Web Locks), y
  nunca la captura que está abierta en el formulario.
- **Errores:** sin red, un `5xx` o un `429` detienen la vuelta y se
  reintenta después; un `401` lleva al login y se sigue al volver. Otro `4xx`
  (un `422`) deja esa captura en "Revisar" con los errores en sus campos, y
  se sigue con las demás. Lo que ya subió (por ejemplo, el cliente) queda en
  solo lectura con un enlace a la app.
- **Sesión sin red:** al iniciar sesión se recuerda el usuario (nombre y
  correo, en `localStorage`); si al abrir la app no hay red, se usa ese.
  Cerrar sesión lo olvida, pero las capturas pendientes se quedan y se suben
  cuando alguien vuelva a entrar con internet (la app avisa antes de salir).
- **Fotos locales** se muestran con URLs `blob:`, permitidas en `img-src`.
- **iOS:** la app se instala en la pantalla de inicio. En Safari, lo que
  guarda un sitio puede borrarse tras 7 días de uso del navegador sin
  abrirlo; la app instalada cuenta solo sus propios días de uso, así que no
  le aplica. El modo avión, la cámara y el cierre de la app por iOS se
  prueban en la tablet real con HTTPS.

### Portal (`resources/js/portal`)

- Una sola página, pensada para el celular y centrada en pantallas
  grandes. Antes de pintar, `main.tsx` lee el token del fragmento y lo
  quita de la barra y del historial (`history.replaceState`); la primera
  consulta lo cambia por la sesión y después pide el trabajo. Recargar usa
  la sesión que ya hay; abrir otro link en la misma pestaña (solo cambia el
  fragmento) se detecta con `hashchange`.
- De arriba abajo: vehículo, etapa con barra de avance y fechas, la cuenta
  (partidas, pagado, por pagar), fotos con visor, historial y contacto
  (WhatsApp y llamar, si hay `WORKSHOP_PHONE`). Sin orden, la cotización
  con "Aceptar" y "Rechazar" (motivo opcional), salvo si ya pasó su
  vigencia: entonces dice cuándo venció; con orden, la cotización queda
  plegada como referencia.
- Decidir pide confirmación y manda `If-Match` de la versión que se ve y
  una `Idempotency-Key` por intento. Un `412` dice que el taller la cambió
  y un `409` (por ejemplo, venció a medianoche con la página abierta) da el
  motivo; los dos ofrecen ver la actual. Un `429` pide que espere o llame.
- Un `401` muestra "Este link ya no sirve" (o, sin link, que abra el que le
  mandaron). Usa el mismo cliente HTTP y componentes de `shared/` que la
  app interna, sin el router: `LinkButton` vive aparte de `Button` para que
  el portal no lo descargue. Las etiquetas para el cliente son propias
  (`portal/labels.ts`).

## Portal del cliente

1. Desde la app interna se genera un link para una cotización u orden. El token
   (256 bits aleatorios) se muestra **una sola vez**; en la base se guarda solo
   su hash SHA-256. Generar el link de un borrador lo marca como enviado.
2. El link es `https://taller.example.com/portal#{token}`. El token
   va en el **fragmento**, que el navegador nunca manda al servidor: no
   queda en logs, en la sesión ni en la vista previa que arma WhatsApp. La
   página lo lee, lo quita de la barra y lo cambia por una sesión
   (`POST /api/v1/portal/session`, que regenera el ID de sesión). La sesión
   guarda solo el ID del link y se revalida en cada petición: revocar o
   vencer corta el acceso de inmediato.
3. El portal muestra etapa, fechas de recepción y entrega estimada, la
   cuenta, la cotización, el historial con las notas marcadas para el
   cliente y las fotos marcadas como visibles.
4. El cliente puede aceptar o rechazar la cotización dentro de su vigencia
   (con la fecha del taller; después, `409 QUOTE_LOCKED`). La decisión
   incluye la versión que vio (`If-Match`): si la cotización cambió mientras
   tanto, se rechaza con `412` y el portal le muestra la versión nueva.
5. Cada decisión guarda fecha, IP y navegador como evidencia, y se ve en la
   app como "Desde el portal". El aviso por correo queda pendiente (SMTP).

**Qué no ve el cliente:** colaboradores externos, costos internos, notas
internas, la bitácora, fotos no marcadas como visibles. El portal traduce los
estados internos a etiquetas públicas ("En hojalatería", "Esperando
material").

Los links se pueden revocar y vencen 30 días después de que el trabajo se
cierra (entregado o cancelado; cotización rechazada o vencida). Límites:
20 entradas por minuto por IP y 10 decisiones por hora por link.

## Colaboradores externos

Otros talleres o maestros a quienes se manda parte de un trabajo. No tienen
acceso al sistema. Una **asignación** registra qué se les mandó, cuánto se
acordó pagarles, cuándo salió el vehículo y cuándo regresó. La app responde
"¿dónde está cada carro?": en el taller o con qué maestro.

- Una asignación dice si **el carro sale** a su taller (`collaborator`) o
  **el maestro viene** (`shop`). Solo la primera mueve el carro, así que
  una orden tiene a lo más una abierta de ese tipo; para mandarlo a otro
  lado, primero se registra que regresó.
- Se **termina** (regresó el carro o acabó el maestro) o se **cancela** con
  motivo; cerrada ya no cambia. Las dos son `POST` con `If-Match`.
- Lo acordado (`agreedCost`) es costo interno, con IVA, para la fase 2
  (pagos a colaboradores y utilidad por trabajo); no toca el saldo del
  cliente.
- Un colaborador inactivo no recibe trabajos nuevos. No se da de baja a
  quien tiene asignaciones abiertas.

## Seguridad

- HTTPS obligatorio (AutoSSL) y HSTS.
- Contraseña con hash (bcrypt/argon2), login con límite de intentos.
- CSRF en todas las peticiones con cookie; `SameSite=Lax`.
- Links del portal con 256 bits aleatorios, guardados como hash y
  llevados en el fragmento de la URL; la página es `no-referrer`.
- Fotos fuera de `public/`, servidas solo tras autorizar (interna o portal),
  re-codificadas en el servidor: nunca se guarda ni se sirve el archivo
  original, ni sus metadatos.
- Cabeceras: `X-Content-Type-Options`, `X-Frame-Options`,
  `Referrer-Policy`, `Cache-Control: no-store` en la API.
- **CSP** (`app/Http/Middleware/ApplyContentSecurityPolicy.php`), en toda
  respuesta de Laravel:
  - Páginas (app interna y portal): `default-src 'self'`; scripts y estilos
    solo del mismo origen o con el nonce de la petición (los `<script>` de
    `@vite` y el meta `csp-nonce`, que Vite usa para lo que inserta); sin
    `eval` ni código en línea; `img-src` del mismo origen y `blob:` (las
    fotos de la captura en campo que aún están en el iPad); `connect-src`
    del mismo origen;
    `object-src 'none'`, `base-uri` y `form-action` `'self'` y
    `frame-ancestors 'none'`.
  - API: `default-src 'none'; frame-ancestors 'none'`.
  - En desarrollo (`public/hot`) se suma el origen del servidor de Vite y
    su websocket. La página de error de Laravel en modo debug va sin CSP
    porque usa scripts en línea; en producción el debug está apagado y las
    páginas de error se ven sin estilos.
  - Los archivos estáticos que sirve Apache (`sw.js`, `offline.html`,
    `build/`) no pasan por Laravel y no la llevan.
- `X-Robots-Tag: noindex` en todo el subdominio.
- Logs sin cuerpos, query strings ni tokens; saltos de línea neutralizados.
- Errores sin detalles internos; el `500` solo da el correlation ID.
- Secretos solo en `.env` del servidor. El repo trae `.env.example`.
- Seeders con datos falsos (Faker); nunca datos reales de clientes en el repo.

## Repositorio y flujo de trabajo

- **Git Flow**: `main` (releases con etiqueta `vX.Y.Z`), `develop`,
  `feature/*`, `release/*`, `hotfix/*`; merge `--no-ff`.
- **Conventional Commits**, commits atómicos.
- **CI** en cada push y PR: Pint, Larastan, `composer audit`, pruebas contra
  MySQL desechable con las migraciones reales, build del frontend.
- **Despliegue** sin SSH ([guía](despliegue.md)): `scripts/deploy/build.sh`
  arma el release en local y `scripts/deploy/upload.sh` lo sube por FTP con
  TLS, con la app en mantenimiento. El cron de `deploy:finish` migra y la saca
  de mantenimiento. Sin SSH no hay CD desde CI.
- **Respaldos** ([guía](respaldos.md)): `backup:create` vuelca MySQL cada
  noche en el hosting, con un manifiesto de filas y huella por tabla;
  `scripts/backup/pull.sh` baja volcados y fotos a otro equipo y
  `scripts/backup/restore-test.sh` los restaura en un MySQL desechable y los
  compara con `backup:verify`.
- **README** con decisiones y limitaciones, como en `employee-service`.

## Fases

| Fase | Alcance |
|---|---|
| 1 | Clientes, vehículos, catálogo, cotizaciones, órdenes con estados, colaboradores y asignaciones, fotos, pagos, portal del cliente (consulta + aceptar/rechazar), export para la contadora, bitácora, PWA instalable |
| 1.5 | Offline en iPad: cliente, vehículo, cotización y fotos en IndexedDB con sincronización ([captura en campo](#captura-en-campo)) |
| 2 | Gastos por trabajo y pagos a colaboradores, agenda, reportes, aseguradoras |

## Pendiente

- SMTP del hosting para los correos de aceptación/rechazo.
