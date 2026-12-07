<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Http;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Workshop\Portal\Application\PortalAccess;
use Workshop\Portal\Domain\PortalLink;
use Workshop\Shared\Infrastructure\Http\AccessFailure;
use Workshop\Shared\Infrastructure\Http\Middleware\RequireIdempotencyKey;

/**
 * Las rutas del portal piden un link vigente en la sesión. Se revisa en
 * cada petición: revocar el link o que venza corta el acceso al momento.
 * La sesión de la app interna no sirve aquí, ni la del portal allá.
 */
final readonly class RequirePortalLink
{
    /** Lo único que guarda la sesión del portal: el ID del link, nunca el token. */
    public const SESSION_KEY = 'portal.link';

    private const ATTRIBUTE = 'portal.link';

    public function __construct(private PortalAccess $access) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        $link = $this->access->current(is_string($id) ? $id : null) ?? throw self::invalid();

        $request->attributes->set(self::ATTRIBUTE, $link);
        // Las claves de idempotencia de un link no repiten respuestas de otro.
        $request->attributes->set(RequireIdempotencyKey::SCOPE, 'portal:'.$link->id()->toString());

        return $next($request);
    }

    public static function link(Request $request): PortalLink
    {
        $link = $request->attributes->get(self::ATTRIBUTE);

        return $link instanceof PortalLink ? $link : throw self::invalid();
    }

    /** El ID del link de la petición, para los límites de peticiones. */
    public static function key(Request $request): ?string
    {
        $link = $request->attributes->get(self::ATTRIBUTE);

        return $link instanceof PortalLink ? $link->id()->toString() : null;
    }

    public static function invalid(): AccessFailure
    {
        return new AccessFailure(
            'PORTAL_LINK_INVALID',
            'Este link ya no sirve',
            'Puede que haya vencido o que el taller lo haya cambiado. Pídele al taller un link nuevo.',
        );
    }
}
