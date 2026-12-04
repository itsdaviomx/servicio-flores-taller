<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use Illuminate\Http\Request;

/**
 * ETag e If-Match para la concurrencia optimista (docs/api.md): el ETag es
 * la versión del recurso, `"v7"`.
 */
final class EntityTag
{
    public static function forVersion(int $version): string
    {
        return sprintf('"v%d"', $version);
    }

    /** Versión que el cliente dice estar editando. Sin If-Match: 428. */
    public static function expectedVersion(Request $request): int
    {
        $header = trim((string) $request->headers->get('If-Match'));

        if ($header === '') {
            throw PreconditionFailure::missing();
        }

        if (preg_match('/^"v(\d{1,9})"$/', $header, $match) !== 1) {
            throw PreconditionFailure::malformed();
        }

        return (int) $match[1];
    }
}
