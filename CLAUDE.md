# Sistema del taller

Gestión para un taller de hojalatería y pintura: clientes, vehículos,
cotizaciones, órdenes, colaboradores externos, pagos y portal del cliente.
Laravel 13 (API v1) + React 19/TypeScript, arquitectura hexagonal en un
monolito modular. Repositorio público de portafolio.

Antes de cambiar algo, lee lo que aplique:

- [docs/retomar.md](docs/retomar.md): estado de la rama, cambios verificados y siguiente tarea.
- [docs/arquitectura.md](docs/arquitectura.md): capas, módulos, decisiones.
- [docs/api.md](docs/api.md): convenciones HTTP y endpoints. Todo endpoint
  nuevo las sigue.
- [docs/modelo-datos.md](docs/modelo-datos.md): tablas y reglas.

## Reglas

- **Hexagonal.** El núcleo vive en `src/` (namespace `Workshop\`), un módulo
  por carpeta con `Domain/`, `Application/`, `Infrastructure/`. `Domain` y
  `Application` no usan Laravel. `app/` es solo pegamento del framework.
  Las pruebas en `tests/Arch` lo hacen cumplir: no las debilites.
- **POO:** entidades y value objects con comportamiento, `final readonly`
  cuando aplique; un caso de uso por clase; dependencias por constructor
  hacia interfaces.
- **Dinero** siempre con `Workshop\Shared\Domain\Money`; nunca `float`.
- **API:** `/api/v1`, JSON en `camelCase`, errores RFC 9457, paginación
  obligatoria, `If-Match` e `Idempotency-Key` donde `docs/api.md` lo pide.
- **Sin secretos ni datos reales** en el repo: `.env` fuera de Git, seeders
  con datos falsos.
- **Responsivo:** iPad primero, también celular y computadora.
- Código, tablas y JSON en inglés; interfaz, mensajes y documentación en
  español.

## Comandos

Entorno local con Docker (`compose.yaml`): app en http://localhost:8000,
MySQL en `127.0.0.1:3307`, Vite en el puerto 5173. Ver README.

```bash
composer check      # Pint + Larastan (nivel máximo) + pruebas
composer test       # solo pruebas (Unit, Feature, Arch)
npm run typecheck   # TypeScript estricto
npm run build       # typecheck + build de Vite
```

## Git

Git Flow (`main`, `develop`, `feature/*`, `release/*`, `hotfix/*`, merge
`--no-ff`) y Conventional Commits. Producción: HostGator con PHP 8.5
(`config.platform.php` fijado en `composer.json`) y MySQL 8.0, sin SSH: se
despliega por FTP con `scripts/deploy/` ([docs/despliegue.md](docs/despliegue.md));
los respaldos, en [docs/respaldos.md](docs/respaldos.md).
