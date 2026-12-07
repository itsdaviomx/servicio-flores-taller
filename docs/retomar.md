# Retomar el sistema del taller

Actualizado el 7 de diciembre de 2026.

## Punto de partida

La rama local `feature/pwa` sale de `develop` en `e1ee8ce` y ya tiene en commits la PWA, la CSP y las correcciones descritas abajo. Todavía no se integra a `develop` ni se publica. Revisa `git log --oneline develop..feature/pwa` al retomar. En ese corte, `main` seguía en el esqueleto inicial (`4158f65`).

El flujo en línea ya cubre clientes, vehículos, cotizaciones de precio libre, órdenes, fotos, cobros y CSV mensual para la contadora. La PWA se puede instalar y muestra «Sin conexión» al navegar sin red. Los borradores persistentes y la sincronización de campo siguen en fase 1.5. El destino previsto es un subdominio en el hosting compartido actual, con Laravel, React y MySQL. La configuración de HostGator y el uso en la tablet física están pendientes de comprobar.

## Correcciones ya verificadas

| Área | Comportamiento y evidencia |
|---|---|
| Alta de pagos | La ruta activa la reserva transaccional de `Idempotency-Key`. La reserva, el pago, la bitácora y la respuesta quedan en la misma transacción. Con la misma clave y cuerpo, dos solicitudes simultáneas recibieron la misma respuesta y quedó un solo abono de $1,500. Al desactivar la protección en la copia de prueba quedaron dos. También se comprobó que un fallo al guardar la respuesta revierte el abono y permite reintentar. La ventana de repetición sigue siendo de 24 horas y esta protección transaccional está activada para el alta de pagos. [Ruta](../src/Payments/Infrastructure/Http/V1/routes.php) · [Prueba MySQL](../tests/Feature/Payments/ConcurrentPaymentsApiTest.php) |
| Edición de cotizaciones y órdenes | Cada formulario usa la versión con la que empezó a editar. Si falla una consulta en segundo plano, conserva notas y partidas mientras siga abierto. Una versión nueva o un `412` bloquea el guardado. «Descartar y cargar versión actual» reemplaza los cambios locales solo cuando llega la versión del servidor. Se comprobaron ambos formularios en Chrome con el frontend compilado y una API de prueba, incluyendo carga fallida, carga exitosa y `If-Match` de la versión original. [Cotizaciones](../resources/js/admin/quotes/QuoteFormPage.tsx) · [Órdenes](../resources/js/admin/orders/OrderFormPage.tsx) |
| CSP | Toda respuesta de Laravel lleva `Content-Security-Policy`: las páginas solo cargan del mismo origen y los scripts y estilos con el nonce de la petición; la API, `default-src 'none'`. En desarrollo se suma el servidor de Vite. Se comprobó en Chrome, con el build de producción y con Vite: la app interna (fotos, CSV) y el portal sin violaciones, el service worker y «Sin conexión» funcionando, y un script en línea o código evaluado bloqueados. [Middleware](../app/Http/Middleware/ApplyContentSecurityPolicy.php) · [Prueba](../tests/Feature/ContentSecurityPolicyTest.php) |
| API abierta en el navegador | Abrir una URL de la API desde la barra (por ejemplo, el archivo de una foto) daba `500`: sin Referer, Sanctum no usa la sesión y Laravel buscaba una ruta `login` que no existe. Ahora responde `401 UNAUTHENTICATED`. [Prueba](../tests/Feature/ApiContractTest.php) |
| Caché de la PWA | Un archivo que falta en `/build/assets/` (o cualquier ruta con extensión) responde `404` en lugar de la app con `200`. El worker solo guarda un `200` del mismo origen con el tipo de la extensión, revisa lo guardado al leerlo y borra lo que no es el archivo; si la caché falla, entrega la respuesta de la red. Al activarse borra solo sus cachés anteriores (`shell-vN`, `assets-vN`), y no guarda los archivos que pide el portal. Se comprobó en Chrome con el build de producción en Apache: un asset ausente dio `404` y no se guardó; al publicarlo se guardó como JavaScript y se sirvió de la caché; HTML guardado como JS en `assets-v1` se borró al activar la versión 2 y, dentro de la caché actual, se reemplazó al pedirlo; con `cache.put` o `caches.open` fallando, los assets cargaron de la red; un caché ajeno sobrevivió; «Sin conexión» siguió funcionando. [Rutas](../routes/web.php) · [Worker](../public/sw.js) · [Prueba](../tests/Feature/InstallableAppTest.php) |

Después del arreglo de pagos pasaron **851 pruebas** contra PHP 8.5 y MySQL 8.4 en un entorno aislado, además de Pint y Larastan. Tras el cambio de formularios pasaron TypeScript, el build de Vite y las pruebas dirigidas en Chrome. Con la caché de la PWA, la CSP y el `401` pasaron **869 pruebas** en MySQL 8.4 (868 en SQLite, donde se omite la de pagos simultáneos), Pint, Larastan y el build.

Para repetir las verificaciones principales, ejecuta la prueba de pagos en la base de pruebas de Docker y compila el frontend.

```bash
docker compose exec -e DB_CONNECTION=mysql -e DB_DATABASE=taller_testing app php artisan test --filter=ConcurrentPaymentsApiTest
npm run build
```

## Orden para continuar

1. **Cerrar lo necesario para un piloto con datos reales.** Verificar que el portal bloquee aceptar una cotización vencida según la vigencia pactada, y que dar de baja a un cliente con una orden abierta devuelva el `409` documentado. Confirmar PHP, HTTPS, raíz `public/` y acceso para migraciones. Guardar una copia de MySQL y de las fotos privadas fuera de la cuenta del hosting y probar su restauración. El comando de alta inicial ya existe en [`user:create`](../app/Console/Commands/CreateUser.php).
2. **Construir la captura offline de campo.** Guardar clientes nuevos, vehículos, borradores y fotos en IndexedDB. La tablet debe poder cerrar y reabrir la app en modo avión manteniendo lo pendiente, y sincronizarlo una sola vez al recuperar la señal. El servidor asigna el folio definitivo. Los pagos y el cierre de órdenes se mantienen en línea. Probar en la tablet real con el build de producción y HTTPS.

La revisión cruzada original, con las reproducciones y los detalles de cada hallazgo, se guarda fuera del repositorio (`.agents/`, ignorada por Git). Usa este documento para saber qué ya se corrigió. El contrato y las decisiones vigentes siguen en [API](api.md), [arquitectura](arquitectura.md) y [modelo de datos](modelo-datos.md).
