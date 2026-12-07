<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Workshop\Shared\Infrastructure\Http\IdempotencyFailure;
use Workshop\Shared\Infrastructure\Persistence\IdempotencyStore;
use Workshop\Shared\Infrastructure\Persistence\StoredResponse;

/**
 * Operaciones que la red no debe duplicar (decisiones, pagos, conversión a
 * orden): exigen `Idempotency-Key`. La misma clave con la misma petición
 * devuelve la respuesta original (`Idempotent-Replayed: true`) durante 24 h;
 * con otra petición → 422. Solo se guardan las respuestas exitosas: un
 * error se puede reintentar con la misma clave.
 */
final readonly class RequireIdempotencyKey
{
    /** Para operaciones cuyos efectos se guardan en la misma conexión de base de datos. */
    public const TRANSACTIONAL = self::class.':transactional';

    /**
     * Atributo de la petición con el dueño de las claves cuando no es un
     * usuario de la app (el portal pone el link): las claves de uno no
     * repiten respuestas de otro.
     */
    public const SCOPE = 'idempotency.scope';

    /** Cabeceras de la respuesta original que vuelven al repetirla. */
    private const REPLAYED_HEADERS = ['Content-Type', 'ETag', 'Location'];

    public function __construct(private IdempotencyStore $store) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next, ?string $mode = null): Response
    {
        $key = $request->headers->get('Idempotency-Key');

        if ($key === null || trim($key) === '') {
            throw IdempotencyFailure::missing();
        }

        if (! Str::isUuid($key)) {
            throw IdempotencyFailure::malformed();
        }

        $key = strtolower($key);
        $scope = $this->scope($request);
        $fingerprint = $this->fingerprint($request);

        if ($mode !== 'transactional') {
            return $this->process($request, $next, $scope, $key, $fingerprint, reserved: false);
        }

        try {
            return $this->store->withReservation($scope, $key, fn (): Response => $this->process(
                $request, $next, $scope, $key, $fingerprint, reserved: true,
            ));
        } catch (HttpResponseException $error) {
            return $error->getResponse();
        }
    }

    /** @param  Closure(Request): Response  $next */
    private function process(Request $request, Closure $next, string $scope, string $key, string $fingerprint, bool $reserved): Response
    {
        $stored = $this->store->find($scope, $key, locked: $reserved);

        if ($stored !== null) {
            if (! hash_equals($stored->fingerprint, $fingerprint)) {
                throw IdempotencyFailure::reused();
            }

            return new Response($stored->body, $stored->status, [...$stored->headers, 'Idempotent-Replayed' => 'true']);
        }

        $response = $next($request);

        // Laravel convierte errores del controlador en respuestas. La
        // excepción revierte la reserva y los efectos antes de devolverla.
        if ($reserved && ! $response->isSuccessful()) {
            throw new HttpResponseException($response);
        }

        if ($response->isSuccessful()) {
            $this->store->remember($scope, $key, $request->method(), $request->path(), new StoredResponse(
                $fingerprint,
                $response->getStatusCode(),
                $this->replayedHeaders($response),
                (string) $response->getContent(),
            ), reserved: $reserved);
        }

        return $response;
    }

    private function scope(Request $request): string
    {
        $scope = $request->attributes->get(self::SCOPE);

        if (is_string($scope) && $scope !== '') {
            return $scope;
        }

        $user = $request->user()?->getAuthIdentifier();

        return 'user:'.(is_scalar($user) ? (string) $user : 'guest');
    }

    /**
     * Método, ruta y cuerpo con las llaves ordenadas (el orden no cambia la
     * petición). En un formulario con archivos (fotos), los campos y el
     * SHA-256 de cada archivo: otra foto con la misma clave es otra petición.
     */
    private function fingerprint(Request $request): string
    {
        $body = $request->isJson()
            ? $request->json()->all()
            : [...$request->request->all(), ...self::fileHashes($request->allFiles())];

        return hash('sha256', $request->method().' '.$request->path()."\n".json_encode(self::sorted($body), JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<array-key, mixed>  $files
     * @return array<array-key, mixed>
     */
    private static function fileHashes(array $files): array
    {
        return array_map(
            fn (mixed $file): mixed => match (true) {
                $file instanceof UploadedFile => 'sha256:'.(hash_file('sha256', $file->getPathname()) ?: ''),
                is_array($file) => self::fileHashes($file),
                default => null,
            },
            $files,
        );
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }

    /** @return array<string, string> */
    private function replayedHeaders(Response $response): array
    {
        $headers = [];

        foreach (self::REPLAYED_HEADERS as $name) {
            $value = $response->headers->get($name);

            if ($value !== null) {
                $headers[$name] = $value;
            }
        }

        return $headers;
    }
}
