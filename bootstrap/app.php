<?php

declare(strict_types=1);

use App\Http\Middleware\AdvertiseAppVersion;
use App\Http\Middleware\ApplyContentSecurityPolicy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\DomainError;
use Workshop\Shared\Infrastructure\Http\AccessFailure;
use Workshop\Shared\Infrastructure\Http\ApiExceptionRenderer;
use Workshop\Shared\Infrastructure\Http\IdempotencyFailure;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;
use Workshop\Shared\Infrastructure\Http\InvalidRequestBody;
use Workshop\Shared\Infrastructure\Http\Middleware\AddSecurityHeaders;
use Workshop\Shared\Infrastructure\Http\Middleware\AssignCorrelationId;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireJsonBody;
use Workshop\Shared\Infrastructure\Http\PreconditionFailure;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(AssignCorrelationId::class);
        $middleware->append(AddSecurityHeaders::class);
        // Global y no en el grupo api: así también va en los 401 y 404.
        $middleware->append(AdvertiseAppVersion::class);
        $middleware->append(ApplyContentSecurityPolicy::class);

        // Las SPA del mismo dominio se autentican con la cookie de sesión.
        $middleware->statefulApi();
        // Laravel redirige por omisión a la ruta `login`, que no existe (el
        // login es de React): sin esto, abrir la API desde la barra del
        // navegador daba 500. La API responde 401 de todos modos.
        $middleware->redirectGuestsTo('/login');
        $middleware->api(append: [RequireJsonBody::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Errores esperados: son respuestas normales, no fallas del servidor.
        $exceptions->dontReport([
            DomainError::class,
            InvalidInput::class,
            InvalidQueryParameter::class,
            InvalidRequestBody::class,
            PreconditionFailure::class,
            IdempotencyFailure::class,
            AccessFailure::class,
        ]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(
            fn (Throwable $error, Request $request) => $request->is('api/*')
                ? app(ApiExceptionRenderer::class)->render($error, $request)
                : null,
        );
    })->create();
