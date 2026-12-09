# Taller

[![CI](https://github.com/itsdaviomx/servicio-flores-taller/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/itsdaviomx/servicio-flores-taller/actions/workflows/ci.yml)

Sistema de gestión para un taller de hojalatería y pintura: clientes y sus
vehículos, cotizaciones, órdenes de trabajo, colaboradores externos, cobros y
un portal donde el cliente sigue su vehículo y acepta o rechaza la cotización.

**Stack:** PHP 8.5 · Laravel 13 · MySQL 8.0 · React 19 · TypeScript ·
Tailwind CSS 4 · Vite · Pest · Larastan · Docker.

> En desarrollo. El flujo en línea está disponible en el entorno local, y
> también la captura en campo sin conexión: cliente nuevo, vehículo,
> cotización y fotos se guardan en el iPad y se suben una sola vez al volver
> la señal ([cómo funciona](docs/arquitectura.md#captura-en-campo)). Consulta
> el [estado y próximos pasos](docs/retomar.md) para retomar el trabajo.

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
| `mysql` | MySQL 8.4 con la base `taller` y la de pruebas `taller_testing` (producción y CI usan 8.0) | `127.0.0.1:3307` |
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
| Backend | `composer validate`, `composer audit`, Pint, Larastan (nivel máximo) y todas las pruebas contra **MySQL 8.0**, como producción. Sube el reporte JUnit. |
| Frontend | `npm audit`, TypeScript estricto y build de Vite con Node 24. |

Permisos de solo lectura, una corrida nueva cancela la anterior de la misma
rama, y las acciones de terceros van fijadas a un commit.

## Despliegue

Producción es hosting compartido con cPanel (PHP 8.5 + MySQL 8.0), sin
Docker y **sin SSH**. El release se arma en local (`vendor` sin dependencias
de desarrollo y el frontend compilado) y se sube por FTP con TLS; la raíz del
subdominio apunta a `public/`. Un cron del hosting corre `deploy:finish` cada
minuto: al ver un release nuevo, migra y saca la app del mantenimiento en que
la dejó la subida.

```bash
scripts/deploy/build.sh
scripts/deploy/upload.sh
```

La primera instalación, la plantilla del `.env` de producción y qué hacer si
algo falla están en la [guía de despliegue](docs/despliegue.md).
`composer.json` fija `config.platform.php = 8.5` para que las dependencias
coincidan con producción.

## Respaldos

El hosting no trae respaldos automáticos. Cada noche, `backup:create` vuelca
MySQL en el servidor (en PHP, porque sin SSH no hay `mysqldump`) con un
manifiesto de filas y huella por tabla. Desde tu equipo, `pull.sh` baja los
volcados y las fotos, y `restore-test.sh` restaura el más nuevo en un MySQL
desechable y lo compara con su manifiesto.

```bash
scripts/backup/pull.sh
scripts/backup/restore-test.sh
```

Cómo restaurar en el hosting, en la [guía de respaldos](docs/respaldos.md).
