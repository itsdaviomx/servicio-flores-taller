<?php

declare(strict_types=1);

namespace Tests\Feature\Payments;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;

final class ConcurrentPaymentsApiTest extends TestCase
{
    // Los dos clientes de la base deben poder leer los mismos datos de prueba.
    use DatabaseMigrations;

    protected function beforeRefreshingDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La prueba observa bloqueos de dos conexiones MySQL.');
        }
    }

    public function test_two_overlapping_requests_record_one_payment(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $vehicle = VehicleRecord::factory()->create();
        $order = $this->postJson('/api/v1/work-orders', [
            'vehicleId' => $vehicle->id,
            'items' => [['description' => 'Reparación de cofre', 'unitPrice' => '3500.00']],
        ], ['Idempotency-Key' => Str::uuid7()->toString()])->assertCreated()->json('data.id');

        $uri = "/api/v1/work-orders/{$order}/payments";
        $key = Str::uuid7()->toString();
        $body = ['amount' => '1500.00', 'method' => 'cash'];
        $contender = $this->paymentProcess($user, $uri, $key, $body);

        // Deja la primera operación sin confirmar hasta que la segunda
        // conexión ya esté intentando escribir para la misma clave.
        DB::beginTransaction();

        try {
            $first = $this->postJson($uri, $body, ['Idempotency-Key' => $key])
                ->assertCreated()
                ->assertJsonPath('data.workOrder.balance', '2000.00');

            $contender->start();
            $this->waitForContender($contender);
            DB::commit();

            $this->assertSame(0, $contender->wait(), $contender->getErrorOutput());
            [, $result] = explode("\n", trim($contender->getOutput()), 2);
            $second = json_decode($result, true, flags: JSON_THROW_ON_ERROR);

            $this->assertSame(201, $second['status']);
            $this->assertSame('true', $second['replayed']);
            $this->assertSame($first->headers->get('Location'), $second['location']);
            $this->assertSame($first->headers->get('ETag'), $second['etag']);
            $this->assertSame($first->getContent(), $second['body']);
            $this->assertDatabaseCount('payments', 1);
            $this->assertSame(1, DB::table('audit_logs')->where('entity', 'payment')->count());
            $this->assertSame(1, DB::table('idempotency_keys')->where('idempotency_key', $key)->count());
        } finally {
            $contender->stop(0);

            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
        }
    }

    /** @param  array{amount: string, method: string}  $body */
    private function paymentProcess(User $user, string $uri, string $key, array $body): Process
    {
        $configuration = DB::connection()->getConfig();
        $process = new Process([PHP_BINARY, base_path('tests/Support/send-payment-request.php')], base_path(), [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'mysql',
            'DB_URL' => '',
            'DB_HOST' => $configuration['host'],
            'DB_PORT' => (string) $configuration['port'],
            'DB_SOCKET' => $configuration['unix_socket'] ?? '',
            'DB_DATABASE' => $configuration['database'],
            'DB_USERNAME' => $configuration['username'],
            'DB_PASSWORD' => $configuration['password'],
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
        ], timeout: 20);
        $process->setInput(json_encode([
            'userId' => $user->getKey(), 'uri' => $uri, 'key' => $key, 'body' => $body,
        ], JSON_THROW_ON_ERROR));

        return $process;
    }

    private function waitForContender(Process $contender): void
    {
        $deadline = hrtime(true) + 10_000_000_000;

        while ($contender->isRunning() && hrtime(true) < $deadline) {
            $connectionId = strstr($contender->getOutput(), "\n", before_needle: true);

            if ($connectionId !== false && ctype_digit($connectionId)) {
                foreach (DB::select('SHOW FULL PROCESSLIST') as $connection) {
                    $sql = strtolower($connection->Info ?? '');
                    if ((int) $connection->Id === (int) $connectionId
                        && str_contains($sql, 'idempotency_keys')
                        && (str_starts_with($sql, 'insert') || str_starts_with($sql, 'delete'))) {
                        return;
                    }
                }
            }

            usleep(10_000);
        }

        $this->fail('La segunda conexión no llegó a escribir su clave: '.$contender->getOutput().$contender->getErrorOutput());
    }
}
