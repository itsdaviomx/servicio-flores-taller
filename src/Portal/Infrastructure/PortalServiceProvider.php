<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Workshop\Portal\Application\PortalJobs;
use Workshop\Portal\Application\PortalQuoteDecisions;
use Workshop\Portal\Application\Queries\PortalJobQueries;
use Workshop\Portal\Application\Queries\PortalLinkQueries;
use Workshop\Portal\Domain\PortalLinkRepository;
use Workshop\Portal\Infrastructure\Http\RequirePortalLink;
use Workshop\Portal\Infrastructure\Http\V1\PortalController;
use Workshop\Portal\Infrastructure\Http\V1\PortalSessionController;
use Workshop\Portal\Infrastructure\Persistence\EloquentPortalJobQueries;
use Workshop\Portal\Infrastructure\Persistence\EloquentPortalLinkQueries;
use Workshop\Portal\Infrastructure\Persistence\EloquentPortalLinkRepository;

/**
 * Ensambla el portal del cliente: los links (del lado del taller), la
 * entrada con el token y la API `/api/v1/portal`, con sus límites.
 */
final class PortalServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        PortalLinkRepository::class => EloquentPortalLinkRepository::class,
        PortalLinkQueries::class => EloquentPortalLinkQueries::class,
        PortalJobQueries::class => EloquentPortalJobQueries::class,
        PortalJobs::class => ModulePortalJobs::class,
        PortalQuoteDecisions::class => ModulePortalQuoteDecisions::class,
    ];

    public function register(): void
    {
        $this->app->when(PortalController::class)->needs(Filesystem::class)->give(fn (): Filesystem => Storage::disk('local'));
        $this->app->when(PortalController::class)->needs('$workshop')->give(fn (): array => self::workshop());
    }

    public function boot(): void
    {
        // Abrir links: un token adivinado no tiene caso (256 bits), pero tampoco se deja intentar sin freno.
        RateLimiter::for('portal-entry', fn (Request $request): Limit => Limit::perMinute(20)->by((string) $request->ip()));

        // Aceptar o rechazar: 10 intentos por hora por link.
        RateLimiter::for('portal-decisions', fn (Request $request): Limit => Limit::perHour(10)->by(
            'portal:'.(RequirePortalLink::key($request) ?? $request->ip()),
        ));

        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware(['api', 'auth:sanctum'])
            ->prefix('api/v1')
            ->group(__DIR__.'/Http/V1/routes.php');

        Route::middleware(['api', RequirePortalLink::class])
            ->prefix('api/v1/portal')
            ->group(__DIR__.'/Http/V1/portal-routes.php');

        Route::middleware(['api', 'throttle:portal-entry'])
            ->post('api/v1/portal/session', [PortalSessionController::class, 'store'])
            ->name('api.v1.portal.session.store');
    }

    /** @return array{name: string, phone: string|null} lo que el portal muestra para contactar al taller */
    private static function workshop(): array
    {
        $name = config('workshop.name');
        $phone = config('workshop.phone');
        $phone = is_string($phone) ? preg_replace('/\D/', '', $phone) : null;

        return [
            'name' => is_string($name) && $name !== '' ? $name : 'Taller',
            'phone' => is_string($phone) && strlen($phone) === 10 ? $phone : null,
        ];
    }
}
