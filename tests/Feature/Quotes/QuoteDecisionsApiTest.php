<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Support\Ids;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;
use Workshop\Quotes\Infrastructure\Persistence\QuoteDecisionRecord;
use Workshop\Quotes\Infrastructure\Persistence\QuoteRecord;
use Workshop\Shared\Infrastructure\Persistence\IdempotencyStore;

const DECISION_KEY = '0193a6f2-0000-7000-8000-00000000a001';
const OTHER_DECISION_KEY = '0193a6f2-0000-7000-8000-00000000a002';

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);
    // 10:30 en el taller (UTC−6).
    $this->travelTo('2026-12-05 16:30:00');

    CustomerRecord::factory()->create(['id' => Ids::JUAN, 'name' => 'Juan Pérez']);
    VehicleRecord::factory()->create(['id' => Ids::VERSA, 'customer_id' => Ids::JUAN, 'make' => 'Nissan', 'model' => 'Versa']);

    $this->putJson('/api/v1/quotes/'.Ids::QUOTE, [
        'vehicleId' => Ids::VERSA,
        'items' => [['description' => 'Pintura de cofre', 'unitPrice' => '3500']],
    ])->assertCreated();
});

/**
 * @param  array<string, mixed>  $body
 * @param  array<string, string>  $headers
 */
function decide(array $body, ?int $version = 1, ?string $key = DECISION_KEY, array $headers = []): TestResponse
{
    return test()->postJson('/api/v1/quotes/'.Ids::QUOTE.'/decisions', $body, [
        ...($version === null ? [] : ['If-Match' => "\"v{$version}\""]),
        ...($key === null ? [] : ['Idempotency-Key' => $key]),
        ...$headers,
    ]);
}

describe('POST /quotes/{id}/decisions', function () {
    it('registra la aceptación en persona: estado, fecha y evidencia de la versión vista', function () {
        decide(['decision' => 'accepted'])
            ->assertOk()
            ->assertHeader('ETag', '"v2"')
            ->assertHeaderMissing('Idempotent-Replayed')
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.decidedAt', '2026-12-05T16:30:00+00:00')
            ->assertJsonPath('data.decision', [
                'decision' => 'accepted',
                'channel' => 'in_person',
                'reason' => null,
                'quoteVersion' => 1,
                'decidedAt' => '2026-12-05T16:30:00+00:00',
            ]);

        expect(QuoteDecisionRecord::query()->sole()->only(['quote_id', 'quote_version', 'decision', 'channel', 'ip']))->toBe([
            'quote_id' => Ids::QUOTE,
            'quote_version' => 1,
            'decision' => 'accepted',
            'channel' => 'in_person',
            'ip' => null,
        ]);
    });

    it('registra el rechazo con su motivo', function () {
        decide(['decision' => 'rejected', 'reason' => 'Lo hará con su aseguradora'])
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.decision.reason', 'Lo hará con su aseguradora');
    });

    it('exige If-Match antes que nada, e Idempotency-Key como UUID', function () {
        decide(['decision' => 'accepted'], version: null)
            ->assertStatus(428)
            ->assertJsonPath('code', 'PRECONDITION_REQUIRED');

        decide(['decision' => 'accepted'], key: null)
            ->assertBadRequest()
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED');

        decide(['decision' => 'accepted'], key: 'otra-vez')
            ->assertBadRequest()
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REQUIRED')
            ->assertJsonPath('detail', 'Idempotency-Key debe ser un UUID.');

        expect(QuoteDecisionRecord::query()->count())->toBe(0);
    });

    it('repetida con la misma clave devuelve la respuesta original sin decidir dos veces', function () {
        $first = decide(['decision' => 'rejected', 'reason' => 'Caro'])->assertOk();

        // El orden de las llaves no cambia la petición.
        decide(['reason' => 'Caro', 'decision' => 'rejected'])
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertHeader('ETag', '"v2"')
            ->assertExactJson($first->json());

        expect(QuoteDecisionRecord::query()->count())->toBe(1);
    });

    it('la misma clave con otra petición es un error', function () {
        decide(['decision' => 'accepted'])->assertOk();

        decide(['decision' => 'rejected'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'IDEMPOTENCY_KEY_REUSED');
    });

    it('un error no se guarda: se puede reintentar con la misma clave', function () {
        decide(['decision' => 'accepted'], version: 9)->assertStatus(412);
        decide(['decision' => 'aceptada'])->assertUnprocessable();

        decide(['decision' => 'accepted'])->assertOk()->assertHeaderMissing('Idempotent-Replayed');
    });

    it('las claves son de cada usuario', function () {
        decide(['decision' => 'accepted'])->assertOk();

        $this->actingAs(User::factory()->create());

        // No repite la respuesta de otro: decide de nuevo y choca con el estado.
        decide(['decision' => 'accepted'], version: 2)
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_ALREADY_DECIDED');
    });

    it('vence a las 24 horas', function () {
        decide(['decision' => 'accepted'])->assertOk();

        $this->travel(25)->hours();

        // Ya no se repite: se procesa otra vez y choca con el estado.
        decide(['decision' => 'accepted'], version: 2)->assertConflict()->assertJsonPath('code', 'QUOTE_ALREADY_DECIDED');

        expect(app(IdempotencyStore::class)->purgeExpired())->toBe(1);
    });

    it('valida la decisión y el motivo', function () {
        decide(['decision' => null, 'reason' => 5, 'extra' => true])
            ->assertUnprocessable()
            ->assertJsonPath('errors', [
                'reason' => ['Debe ser texto.'],
                'extra' => ['Este campo no existe en este endpoint.'],
            ]);

        decide(['decision' => 'accepted', 'reason' => 'Le urge'])
            ->assertUnprocessable()
            ->assertJsonPath('errors', ['reason' => ['El motivo solo se indica al rechazar.']]);
    });

    it('no acepta una cotización sin partidas', function () {
        $this->patchJson('/api/v1/quotes/'.Ids::QUOTE, ['items' => []], [
            'CONTENT_TYPE' => 'application/merge-patch+json',
            'If-Match' => '"v1"',
        ])->assertOk();

        decide(['decision' => 'accepted'], version: 2)
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_WITHOUT_ITEMS');
    });

    it('pasada la vigencia responde 409 QUOTE_LOCKED y no decide', function () {
        $this->json('PATCH', '/api/v1/quotes/'.Ids::QUOTE, ['issuedOn' => '2026-12-01', 'validUntil' => '2026-12-04'], [
            'CONTENT_TYPE' => 'application/merge-patch+json',
            'If-Match' => '"v1"',
        ])->assertOk();

        decide(['decision' => 'accepted'], version: 2)
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_LOCKED')
            ->assertJsonPath('detail', 'La cotización venció el 04/12/2026; ya no se puede aceptar ni rechazar.');
        decide(['decision' => 'rejected'], version: 2, key: OTHER_DECISION_KEY)
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_LOCKED');

        expect(QuoteDecisionRecord::query()->count())->toBe(0)
            ->and(QuoteRecord::query()->sole()->status)->toBe('draft');
    });

    it('la vigencia se cuenta con el calendario del taller, no con el del servidor', function () {
        $this->json('PATCH', '/api/v1/quotes/'.Ids::QUOTE, ['validUntil' => '2026-12-05'], [
            'CONTENT_TYPE' => 'application/merge-patch+json',
            'If-Match' => '"v1"',
        ])->assertOk();

        // 00:00 del 6 en el taller: ya venció.
        $this->travelTo('2026-12-06 06:00:00');
        decide(['decision' => 'accepted'], version: 2)->assertConflict()->assertJsonPath('code', 'QUOTE_LOCKED');

        // 23:59 del 5 en el taller, aunque en UTC ya sea el 6: todavía vale.
        $this->travelTo('2026-12-06 05:59:00');
        decide(['decision' => 'accepted'], version: 2)->assertOk()->assertJsonPath('data.status', 'accepted');
    });

    it('después de decidir ya no se cambia ni se da de baja', function () {
        decide(['decision' => 'accepted'])->assertOk();

        $this->json('PATCH', '/api/v1/quotes/'.Ids::QUOTE, ['notes' => 'Otra'], [
            'CONTENT_TYPE' => 'application/merge-patch+json',
            'If-Match' => '"v2"',
        ])->assertConflict()->assertJsonPath('code', 'QUOTE_LOCKED');

        $this->deleteJson('/api/v1/quotes/'.Ids::QUOTE, [], ['If-Match' => '"v2"'])
            ->assertConflict()
            ->assertJsonPath('code', 'QUOTE_NOT_DRAFT');

        decide(['decision' => 'rejected'], version: 2, key: OTHER_DECISION_KEY)
            ->assertConflict()
            ->assertJsonPath('detail', 'La cotización ya está aceptada; esa decisión es definitiva.');
    });

    it('la lista filtra por estado decidido', function () {
        decide(['decision' => 'accepted'])->assertOk();

        $this->getJson('/api/v1/quotes?filter[status]=accepted')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.decision');

        expect(QuoteRecord::query()->sole()->status)->toBe('accepted');
    });
});

it('idempotency:purge borra las claves vencidas', function () {
    decide(['decision' => 'accepted'])->assertOk();
    $this->travel(2)->days();

    $this->artisan('idempotency:purge')
        ->expectsOutput('Claves de idempotencia vencidas borradas: 1')
        ->assertSuccessful();
});
