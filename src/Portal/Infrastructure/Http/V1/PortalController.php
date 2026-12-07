<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Http\V1;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoNotFound;
use Workshop\Portal\Application\DecideFromPortal;
use Workshop\Portal\Application\Queries\PortalJobQueries;
use Workshop\Portal\Domain\PortalLink;
use Workshop\Portal\Infrastructure\Http\RequirePortalLink;
use Workshop\Quotes\Domain\DecisionEvidence;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\EntityTag;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;

/**
 * Lo que pide el portal del cliente. Solo ve el trabajo de su link: no hay
 * IDs de cotización ni de orden en las rutas que se puedan cambiar.
 */
final readonly class PortalController
{
    /** @param  array{name: string, phone: string|null}  $workshop */
    public function __construct(
        private PortalJobQueries $queries,
        private Filesystem $disk,
        private array $workshop,
    ) {}

    public function job(Request $request): JsonResponse
    {
        ApiJson::includes($request, []);

        return $this->respondWith(RequirePortalLink::link($request));
    }

    /** El JPEG de una foto visible del trabajo (`size=thumbnail` para la miniatura). */
    public function photo(Request $request, string $photo): StreamedResponse
    {
        foreach (array_keys($request->query()) as $name) {
            if ($name !== 'size') {
                throw new InvalidQueryParameter((string) $name, sprintf('El parámetro "%s" no existe en este endpoint.', $name));
            }
        }

        $size = $request->query('size', 'full');

        if ($size !== 'full' && $size !== 'thumbnail') {
            throw new InvalidQueryParameter('size', 'Usa size=full o size=thumbnail.');
        }

        $file = $this->queries->visiblePhoto(RequirePortalLink::link($request)->job(), strtolower($photo));
        $path = $file === null ? null : ($size === 'thumbnail' ? $file->thumbnailPath : $file->path);
        $stream = $path !== null && $this->disk->exists($path) ? $this->disk->readStream($path) : null;

        if ($file === null || $path === null || $stream === null) {
            // Igual si no existe que si no es suya o no está marcada: no se distingue.
            throw PhotoNotFound::withId(PhotoId::fromString($photo));
        }

        return new StreamedResponse(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) $this->disk->size($path),
            'Content-Disposition' => sprintf('inline; filename="%s%s.jpg"', $file->id, $size === 'thumbnail' ? '-thumb' : ''),
        ]);
    }

    /** Aceptar o rechazar la versión que vio (`If-Match`); responde el trabajo actualizado. */
    public function decide(PortalDecisionRequest $request, DecideFromPortal $decide): JsonResponse
    {
        $link = RequirePortalLink::link($request);

        $decide->handle(
            $link,
            EntityTag::expectedVersion($request),
            $request->nullableString('decision'),
            $request->nullableString('reason'),
            new DecisionEvidence($request->ip(), $request->userAgent()),
        );

        return $this->respondWith($link);
    }

    private function respondWith(PortalLink $link): JsonResponse
    {
        $job = $this->queries->job($link->job()) ?? throw RequirePortalLink::invalid();

        return ApiJson::data(
            PortalJson::job($job, $this->workshop),
            headers: $job->quote === null ? [] : ['ETag' => EntityTag::forVersion($job->quote->version)],
        );
    }
}
