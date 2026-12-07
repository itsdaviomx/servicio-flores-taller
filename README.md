# Taller

[![CI](https://github.com/itsdaviomx/servicio-flores-taller/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/itsdaviomx/servicio-flores-taller/actions/workflows/ci.yml)

Sistema de gestión para un taller de hojalatería y pintura: clientes y sus
vehículos, cotizaciones, órdenes de trabajo, colaboradores externos, cobros y
un portal donde el cliente sigue su vehículo y acepta o rechaza la cotización.

**Stack:** PHP 8.5 · Laravel 13 · MySQL 8.4 · React 19 · TypeScript ·
Tailwind CSS 4 · Vite · Pest · Larastan · Docker.

> En desarrollo. El flujo en línea está disponible en el entorno local. La
> captura sin conexión sigue en el plan. Consulta el [estado y próximos
> pasos](docs/retomar.md) para retomar el trabajo.

## Arquitectura

Monolito modular con arquitectura hexagonal. El núcleo vive en `src/`
(namespace `Workshop\`), un módulo por área del negocio con tres capas:
`Domain` (PHP puro), `Application` (casos de uso) e `Infrastructure`
(Eloquent, HTTP). Pruebas de arquitectura impiden que el dominio dependa de
Laravel o que un módulo use la infraestructura de otro.

- [Arquitectura y decisiones](docs/arquitectura.md)
- [API v1: convenciones y endpoints](docs/api.md)
- [Modelo de datos](docs/modelo-datos.md)

## Ejecución con Docker

Requiere Docker Desktop.

```bash
cp .env.example .env
```

Define `DB_PASSWORD` en `.env` (sin `$`, `\` ni comillas) y levanta los
servicios:

```bash
docker compose up -d --build --wait
```
```bash
docker compose exec app composer install
```
```bash
docker compose exec app php artisan key:generate
```
```bash
docker compose exec app php artisan migrate
```

| Servicio | Qué es | Dirección |
|---|---|---|
| `app` | PHP 8.5 + Apache con `.htaccess`, igual que el hosting | http://localhost:8000 (portal: `/portal`) |
| `mysql` | MySQL 8.4 con la base `taller` y la de pruebas `taller_testing` | `127.0.0.1:3307` |
| `vite` | Servidor de desarrollo de React con recarga en caliente | http://localhost:5173 |

Los puertos solo escuchan en `127.0.0.1`. `docker compose down` detiene todo;
`docker compose down -v` borra también la base.

## Calidad

```bash
composer check      # Pint + Larastan (nivel máximo) + pruebas
npm run build       # TypeScript estricto + build de Vite
```

Las pruebas corren por defecto en SQLite en memoria. Contra MySQL, dentro de
Docker (las dos variables: sin `DB_CONNECTION`, `phpunit.xml` usa SQLite):

```bash
docker compose exec -e DB_CONNECTION=mysql -e DB_DATABASE=taller_testing app php artisan test
```

## Integración continua

GitHub Actions ([`ci.yml`](.github/workflows/ci.yml)) corre en cada push a
`main`, `develop`, `feature/**`, `release/**` y `hotfix/**`, y en los pull
requests hacia `main` y `develop`:

| Job | Qué revisa |
|---|---|
| Backend | `composer validate`, `composer audit`, Pint, Larastan (nivel máximo) y todas las pruebas contra **MySQL 8.4**, como producción. Sube el reporte JUnit. |
| Frontend | `npm audit`, TypeScript estricto y build de Vite con Node 24. |

Permisos de solo lectura, una corrida nueva cancela la anterior de la misma
rama, y las acciones de terceros van fijadas a un commit.

## Despliegue

Producción es hosting compartido (PHP 8.5 + MySQL), sin Docker: el código y
los assets compilados se suben por SFTP y la raíz del subdominio apunta a
`public/`. `composer.json` fija `config.platform.php = 8.5` para que las
dependencias coincidan con producción.

Al publicar el frontend, sube `public/build/assets/` **antes** que
`public/build/manifest.json`: el manifest decide qué archivos pide la página.
Si se sube primero, durante unos segundos la app pide archivos que todavía
no existen (responden `404` y se recuperan al terminar la subida).

Tareas programadas: un cron del hosting (cPanel) que corre el scheduler de
Laravel cada minuto. Hoy solo borra las claves de idempotencia vencidas
(`idempotency:purge`, diaria).

```bash
* * * * * cd /ruta/al/taller && php artisan schedule:run >> /dev/null 2>&1
```
