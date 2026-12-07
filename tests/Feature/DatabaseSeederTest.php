<?php

declare(strict_types=1);

use Database\Seeders\DatabaseSeeder;
use Workshop\Collaborators\Infrastructure\Persistence\AssignmentRecord;
use Workshop\Collaborators\Infrastructure\Persistence\CollaboratorRecord;
use Workshop\Payments\Infrastructure\Persistence\PaymentRecord;
use Workshop\Quotes\Infrastructure\Persistence\QuoteDecisionRecord;
use Workshop\Quotes\Infrastructure\Persistence\QuoteRecord;
use Workshop\WorkOrders\Infrastructure\Persistence\WorkOrderRecord;

it('llena la base de demostración con cotizaciones válidas y folios en orden', function (): void {
    // Lejos de enero, para que todas caigan en el mismo año.
    $this->travelTo('2026-12-04 18:00:00');

    $this->seed(DatabaseSeeder::class);

    $quotes = QuoteRecord::query()->with('items')->orderBy('number')->get();
    $dates = $quotes->pluck('issued_on')->all();
    $sorted = $dates;
    sort($sorted);

    expect($quotes)->toHaveCount(15)
        ->and($quotes->pluck('number')->all())->toBe(
            array_map(fn (int $sequence): string => sprintf('COT-2026-%04d', $sequence), range(1, 15)),
        )
        ->and($dates)->toBe($sorted)
        // Las cinco más viejas ya tienen respuesta, con su evidencia.
        ->and($quotes->pluck('status')->countBy()->sortKeys()->all())->toBe(['accepted' => 3, 'draft' => 10, 'rejected' => 2])
        ->and($quotes->take(5)->pluck('status')->unique()->values()->all())->not->toContain('draft')
        ->and(QuoteDecisionRecord::query()->count())->toBe(5);

    // Órdenes en varias etapas: dos de cotizaciones aceptadas y dos directas.
    $orders = WorkOrderRecord::query()->orderBy('number')->get();

    expect($orders->pluck('number')->all())->toBe(['ORD-2026-0001', 'ORD-2026-0002', 'ORD-2026-0003', 'ORD-2026-0004'])
        ->and($orders->pluck('status')->all())->toBe(['paint', 'delivered', 'received', 'bodywork'])
        ->and($orders->first()?->hold_reason)->toBe('parts')
        ->and($orders->whereNotNull('quote_id')->count())->toBe(2);

    // La entregada quedó liquidada; la de pintura tiene anticipo y un pago cancelado.
    $payments = PaymentRecord::query()->get()->groupBy('work_order_id');
    $active = fn (string $order) => $payments[$order]->whereNull('cancelled_at');
    [$inPaint, $delivered] = [$orders[0], $orders[1]];

    expect($payments)->toHaveCount(2)
        ->and($active($delivered->id)->sum(fn (PaymentRecord $payment): float => (float) $payment->amount))->toEqualWithDelta((float) $delivered->total, 0.001)
        ->and($active($delivered->id)->where('invoiced', true)->count())->toBe(1)
        ->and($payments[$inPaint->id]->whereNotNull('cancelled_at')->count())->toBe(1)
        ->and($active($inPaint->id)->sole()->is_deposit)->toBeTrue();

    // Maestros externos: el carro en pintura está con el pintor; uno inactivo.
    $assignments = AssignmentRecord::query()->get();

    expect(CollaboratorRecord::query()->count())->toBe(4)
        ->and(CollaboratorRecord::query()->where('active', false)->count())->toBe(1)
        ->and($assignments->pluck('status')->countBy()->sortKeys()->all())->toBe(['cancelled' => 1, 'done' => 1, 'open' => 2])
        ->and($assignments->where('status', 'open')->where('vehicle_location', 'collaborator')->sole()->work_order_id)->toBe($inPaint->id);

    $quotes->each(function (QuoteRecord $quote): void {
        expect($quote->items)->not->toBeEmpty()
            ->and((float) $quote->total)->toBeGreaterThan(0);
    });

    // El cliente respondió dentro de la vigencia, y el reloj volvió a donde estaba.
    $quotes->whereNotNull('decided_at')->each(function (QuoteRecord $quote): void {
        $answeredOn = $quote->decided_at?->setTimezone(config()->string('workshop.timezone'))->toDateString();

        expect($answeredOn >= $quote->issued_on && $answeredOn <= $quote->valid_until)->toBeTrue();
    });
    expect(now()->toDateTimeString())->toBe('2026-12-04 18:00:00');
});
