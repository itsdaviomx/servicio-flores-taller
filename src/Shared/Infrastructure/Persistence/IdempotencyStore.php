<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Persistence;

use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;

/**
 * Respuestas de las operaciones con Idempotency-Key, por 24 horas. Una
 * clave pertenece a quien la usó (`scope`): la de otro usuario no choca.
 */
final readonly class IdempotencyStore
{
    public const TTL_HOURS = 24;

    public function __construct(private ConnectionInterface $connection) {}

    public function find(string $scope, string $key, bool $locked = false): ?StoredResponse
    {
        $query = $this->key($scope, $key)
            ->where('response_status', '>', 0)
            ->where('created_at', '>=', $this->expiry());
        $row = ($locked ? $query->lockForUpdate() : $query)->first();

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
     * Bloquea la clave antes de ejecutar la operación. El UPSERT no cambia
     * una respuesta existente y toma el bloqueo exclusivo de la clave en
     * MySQL. La reserva se reemplaza al guardar la respuesta o se revierte
     * con toda la operación si falla.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function withReservation(string $scope, string $key, Closure $operation): mixed
    {
        return $this->connection->transaction(function () use ($scope, $key, $operation): mixed {
            $this->connection->table('idempotency_keys')->upsert([
                'scope' => $scope,
                'idempotency_key' => $key,
                'method' => '',
                'path' => '',
                'request_hash' => '',
                'response_status' => 0,
                'response_headers' => '{}',
                'response_body' => '',
                'created_at' => now(),
            ], ['scope', 'idempotency_key'], ['idempotency_key']);

            return $operation();
        });
    }

    public function remember(string $scope, string $key, string $method, string $path, StoredResponse $response, bool $reserved = false): void
    {
        $values = [
            'method' => $method,
            'path' => mb_substr($path, 0, 255),
            'request_hash' => $response->fingerprint,
            'response_status' => $response->status,
            'response_headers' => json_encode($response->headers, JSON_THROW_ON_ERROR),
            'response_body' => $response->body,
            'created_at' => now(),
        ];

        if ($reserved) {
            $this->key($scope, $key)->update($values);

            return;
        }

        $this->key($scope, $key)->where('created_at', '<', $this->expiry())->delete();
        $this->connection->table('idempotency_keys')->insertOrIgnore([
            'scope' => $scope,
            'idempotency_key' => $key,
            ...$values,
        ]);
    }

    /** Borra las vencidas (tarea programada diaria). Devuelve cuántas. */
    public function purgeExpired(): int
    {
        return $this->connection->table('idempotency_keys')->where('created_at', '<', $this->expiry())->delete();
    }

    private function key(string $scope, string $key): Builder
    {
        return $this->connection->table('idempotency_keys')->where('scope', $scope)->where('idempotency_key', $key);
    }

    private function expiry(): Carbon
    {
        return now()->subHours(self::TTL_HOURS);
    }
}
