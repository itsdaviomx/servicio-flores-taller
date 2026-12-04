<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Workshop\Shared\Infrastructure\Http\Middleware\AssignCorrelationId;

/**
 * Respuesta de error en formato Problem Details (RFC 9457).
 * `code` es estable y es lo que el frontend usa para decidir.
 */
final readonly class ProblemDetails
{
    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public int $status,
        public string $code,
        public string $title,
        public ?string $detail = null,
        public array $errors = [],
        public array $headers = [],
    ) {}

    public function toResponse(Request $request): JsonResponse
    {
        $body = [
            'type' => rtrim(config()->string('app.url', ''), '/').'/errors/'.Str::slug(strtolower($this->code)),
            'title' => $this->title,
            'status' => $this->status,
            'code' => $this->code,
        ];

        if ($this->detail !== null) {
            $body['detail'] = $this->detail;
        }

        if ($this->errors !== []) {
            $body['errors'] = $this->errors;
        }

        $correlationId = $request->attributes->get(AssignCorrelationId::ATTRIBUTE);

        if (is_string($correlationId)) {
            $body['correlationId'] = $correlationId;
        }

        return new JsonResponse(
            $body,
            $this->status,
            ['Content-Type' => 'application/problem+json'] + $this->headers,
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        );
    }
}
