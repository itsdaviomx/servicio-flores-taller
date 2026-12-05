<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * Respuestas de las operaciones con Idempotency-Key, por 24 horas. Una
 * clave pertenece a quien la usó (`scope`): la de otro usuario no choca.
 */
final readonly class IdempotencyStore
{
    public const TTL_HOURS = 24;

    public function __construct(private ConnectionInterface $connection) {}

    public function find(string $scope, string $key): ?StoredResponse
    {
        $row = $this->connection->table('idempotency_keys')
            ->where('scope', $scope)
            ->where('idempotency_key', $key)
            ->where('created_at', '>=', $this->expiry())
            ->first();

        if ($row === null) {
            return null;
        }

        /** @var array{request_hash: string, response_status: int|string, response_headers: string, response_body: string} $data */
        $data = (array) $row;
        $decoded = json_decode($data['response_headers'], true);
        $headers = [];

        foreach (is_array($decoded) ? $decoded : [] as $name => $value) {
            if (is_string($value)) {
                $headers[(string) $name] = $value;
            }
        }

        return new StoredResponse($data['request_hash'], (int) $data['response_status'], $headers, $data['response_body']);
    }

    /**
     * Si dos peticiones con la misma clave terminan a la vez, se queda la
     * primera; la segunda ya chocó con la versión (If-Match) o el estado.
     */
    public function remember(string $scope, string $key, string $method, string $path, StoredResponse $response): void
    {
        $this->connection->table('idempotency_keys')->where('scope', $scope)->where('idempotency_key', $key)
            ->where('created_at', '<', $this->expiry())
            ->delete();

        $this->connection->table('idempotency_keys')->insertOrIgnore([
            'scope' => $scope,
            'idempotency_key' => $key,
            'method' => $method,
            'path' => mb_substr($path, 0, 255),
            'request_hash' => $response->fingerprint,
            'response_status' => $response->status,
            'response_headers' => json_encode($response->headers, JSON_THROW_ON_ERROR),
            'response_body' => $response->body,
            'created_at' => now(),
        ]);
    }

    /** Borra las vencidas (tarea programada diaria). Devuelve cuántas. */
    public function purgeExpired(): int
    {
        return $this->connection->table('idempotency_keys')->where('created_at', '<', $this->expiry())->delete();
    }

    private function expiry(): Carbon
    {
        return now()->subHours(self::TTL_HOURS);
    }
}
