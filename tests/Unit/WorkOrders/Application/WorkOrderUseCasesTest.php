<?php

declare(strict_types=1);

use Tests\Support\FakeVehicleWhereabouts;
use Tests\Support\FakeWorkOrderReferences;
use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\InMemoryWorkOrderNumbers;
use Tests\Support\InMemoryWorkOrderRepository;
use Tests\Support\MemoryAuditTrail;
use Tests\Support\RecordingTransactionRunner;
use Tests\Support\SequentialIdGenerator;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Application\ChangeWorkOrderStatus;
use Workshop\WorkOrders\Application\ConvertQuoteToWorkOrder;
use Workshop\WorkOrders\Application\PatchWorkOrder;
use Workshop\WorkOrders\Application\QuoteToConvert;
use Workshop\WorkOrders\Application\RegisterWorkOrder;
use Workshop\WorkOrders\Application\ReplaceWorkOrderItems;
use Workshop\WorkOrders\Application\StatusChangeInput;
use Workshop\WorkOrders\Application\WorkOrderDetailsInput;
use Workshop\WorkOrders\Application\WorkOrderInput;
use Workshop\WorkOrders\Application\WorkOrderItemInput;
use Workshop\WorkOrders\Application\WorkOrderItemsParser;
use Workshop\WorkOrders\Domain\HoldReason;
use Workshop\WorkOrders\Domain\WorkOrderConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderItem;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;
use Workshop\WorkOrders\Domain\WorkOrderStatus;

function orderLine(?string $price = '1000.00', ?string $quantity = null, ?string $description = 'Pintura de cofre', ?string $service = null): WorkOrderItemInput
{
    return new WorkOrderItemInput($service, $description, $quantity, $price);
}

function acceptedQuote(bool $accepted = true, string $vehicle = Ids::VERSA): QuoteToConvert
{
    return new QuoteToConvert(
        id: QuoteId::fromString(Ids::QUOTE),
        accepted: $accepted,
        status: $accepted ? 'Aceptada' : 'Rechazada',
        customerId: CustomerId::fromString(Ids::JUAN),
        vehicleId: VehicleId::fromString($vehicle),
        items: [new WorkOrderItem(null, 'Reparación de cofre', Quantity::one(), Money::fromDecimal('3500'))],
        discount: Money::fromDecimal('200'),
    );
}

beforeEach(function () {
    $this->orders = new InMemoryWorkOrderRepository;
    $this->references = new FakeWorkOrderReferences(
        owners: [Ids::VERSA => Ids::JUAN, Ids::JETTA => Ids::ANA],
        services: [Ids::PULIDO],
        quotes: [Ids::QUOTE => acceptedQuote()],
    );
    $this->clock = new FixedClock('2026-12-05', '10:30:00');
    $this->transaction = new RecordingTransactionRunner;
    $this->audit = new MemoryAuditTrail;
    $this->parser = new WorkOrderItemsParser($this->references);
    $this->register = new RegisterWorkOrder(
        $this->orders, $this->references, $this->parser, new InMemoryWorkOrderNumbers,
        new SequentialIdGenerator(Ids::ORDER, Ids::OTHER_ORDER), $this->clock, $this->transaction, $this->audit,
    );
    $this->convert = new ConvertQuoteToWorkOrder(
        $this->references, $this->orders, $this->references, new InMemoryWorkOrderNumbers,
        new SequentialIdGenerator(Ids::ORDER, Ids::OTHER_ORDER), $this->clock, $this->transaction, $this->audit,
    );
    $this->id = WorkOrderId::fromString(Ids::ORDER);
});

describe('RegisterWorkOrder', function () {
    it('abre la orden recibida, con folio, el dueño del vehículo y la hora de llegada', function () {
        $id = $this->register->handle(new WorkOrderInput(
            Ids::JETTA,
            new WorkOrderDetailsInput(promisedOn: '2026-12-10', mileage: 120300, fuelEighths: 2, discount: '100'),
            [orderLine('1250.00', service: Ids::PULIDO), orderLine('300', '2', 'Pulido de faros')],
        ));

        $order = $this->orders->stored(Ids::ORDER);

        expect($id->toString())->toBe(Ids::ORDER)
            ->and($order?->number()->toString())->toBe('ORD-2026-0001')
            ->and($order?->customerId()->toString())->toBe(Ids::ANA)
            ->and($order?->quoteId())->toBeNull()
            ->and($order?->receivedAt())->toEqual($this->clock->now())
            ->and($order?->details()->mileage)->toBe(120300)
            ->and($order?->totals()->total->toDecimal())->toBe('1750.00')
            ->and($this->orders->history(Ids::ORDER))->toHaveCount(1)
            ->and($this->transaction->runs)->toBe(1);
    });

    it('reporta todos los errores juntos, por campo', function () {
        $errors = validationErrors(fn () => $this->register->handle(new WorkOrderInput(
            Ids::MISSING,
            new WorkOrderDetailsInput(promisedOn: 'mañana', fuelEighths: 10),
            [orderLine('abc'), orderLine('100', service: Ids::COFRE)],
        )));

        expect($errors)->toHaveKeys(['vehicleId', 'promisedOn', 'fuelEighths', 'items.0.unitPrice', 'items.1.serviceId'])
            ->and($errors['vehicleId'])->toBe(['El vehículo no existe o fue dado de baja.'])
            ->and($errors['fuelEighths'])->toBe(['La gasolina va en octavos: de 0 (vacío) a 8 (lleno).'])
            ->and($errors['items.1.serviceId'])->toBe(['El servicio no existe o fue dado de baja.'])
            ->and($this->orders->count())->toBe(0);
    });

    it('el descuento no puede pasar del subtotal', function () {
        expect(validationErrors(fn () => $this->register->handle(new WorkOrderInput(Ids::VERSA, new WorkOrderDetailsInput(discount: '1500'), [orderLine('1000')]))))
            ->toBe(['discount' => ['El descuento (1500.00) no puede ser mayor que el subtotal (1000.00).']]);
    });
});

describe('ConvertQuoteToWorkOrder', function () {
    it('copia cliente, vehículo, partidas y descuento de la cotización aceptada', function () {
        $this->convert->handle(QuoteId::fromString(Ids::QUOTE), new WorkOrderDetailsInput(mileage: 84500, existingDamage: 'Rayón en la puerta'));

        $order = $this->orders->stored(Ids::ORDER);

        expect($order?->quoteId()?->toString())->toBe(Ids::QUOTE)
            ->and($order?->customerId()->toString())->toBe(Ids::JUAN)
            ->and($order?->items()[0]->description)->toBe('Reparación de cofre')
            ->and($order?->totals()->discount->toDecimal())->toBe('200.00')
            ->and($order?->totals()->total->toDecimal())->toBe('3300.00')
            ->and($order?->details()->existingDamage)->toBe('Rayón en la puerta');
    });

    it('una cotización se convierte una sola vez', function () {
        $this->convert->handle(QuoteId::fromString(Ids::QUOTE), new WorkOrderDetailsInput);

        expect(fn () => $this->convert->handle(QuoteId::fromString(Ids::QUOTE), new WorkOrderDetailsInput))
            ->toThrow(WorkOrderConflict::class, 'Esta cotización ya se convirtió en la orden ORD-2026-0001.');
    });

    it('solo convierte cotizaciones aceptadas, existentes y con vehículo vigente', function () {
        $quote = QuoteId::fromString(Ids::QUOTE);

        $this->references->quotes[Ids::QUOTE] = acceptedQuote(accepted: false);
        expect(fn () => $this->convert->handle($quote, new WorkOrderDetailsInput))
            ->toThrow(WorkOrderConflict::class, 'Solo se convierte en orden una cotización aceptada; su estado es «Rechazada».');

        $this->references->quotes[Ids::QUOTE] = acceptedQuote(vehicle: Ids::AVEO);
        expect(fn () => $this->convert->handle($quote, new WorkOrderDetailsInput))
            ->toThrow(WorkOrderConflict::class, 'El vehículo de esta cotización fue dado de baja; no se le puede abrir una orden.');

        expect(fn () => $this->convert->handle(QuoteId::fromString(Ids::MISSING), new WorkOrderDetailsInput))
            ->toThrow(QuoteNotFound::class)
            ->and($this->orders->count())->toBe(0);
    });
});

describe('PatchWorkOrder y ReplaceWorkOrderItems', function () {
    beforeEach(function () {
        $this->register->handle(new WorkOrderInput(Ids::VERSA, new WorkOrderDetailsInput(mileage: 50000), [orderLine('1000')]));
        $this->patch = new PatchWorkOrder($this->orders, $this->parser, $this->transaction, $this->audit);
        $this->replace = new ReplaceWorkOrderItems($this->orders, $this->parser, $this->transaction, $this->audit);
    });

    it('cambia solo lo que llega y sube la versión', function () {
        $this->patch->handle($this->id, 1, ['promisedOn' => '2026-12-12', 'mileage' => null], [orderLine('1000'), orderLine('400', description: 'Faro nuevo')]);

        $order = $this->orders->stored(Ids::ORDER);

        expect($order?->version())->toBe(2)
            ->and($order?->details()->promisedOn?->toString())->toBe('2026-12-12')
            ->and($order?->details()->mileage)->toBeNull()
            ->and($order?->totals()->subtotal->toDecimal())->toBe('1400.00');
    });

    it('rechaza tipos equivocados, versiones viejas y órdenes que no existen', function () {
        expect(validationErrors(fn () => $this->patch->handle($this->id, 1, ['mileage' => '50000'])))
            ->toBe(['mileage' => ['Debe ser un número entero o null.']])
            ->and(fn () => $this->patch->handle($this->id, 7, []))->toThrow(VersionConflict::class)
            ->and(fn () => $this->patch->handle(WorkOrderId::fromString(Ids::MISSING), 1, []))->toThrow(WorkOrderNotFound::class);
    });

    it('si el descuento ya no cabe con las partidas nuevas, el error va en las partidas', function () {
        $this->patch->handle($this->id, 1, ['discount' => '900']);

        expect(validationErrors(fn () => $this->replace->handle($this->id, 2, [orderLine('500')])))
            ->toBe(['items' => ['El descuento (900.00) no puede ser mayor que el subtotal (500.00).']]);
    });
});

describe('ChangeWorkOrderStatus', function () {
    beforeEach(function () {
        $this->register->handle(new WorkOrderInput(Ids::VERSA));
        $this->whereabouts = new FakeVehicleWhereabouts;
        $this->change = new ChangeWorkOrderStatus($this->orders, $this->whereabouts, $this->clock, $this->transaction, $this->audit);
    });

    it('registra la etapa y la espera en el historial', function () {
        $this->change->handle($this->id, 1, new StatusChangeInput('paint', 'parts', 'Esperando la defensa', true));

        $order = $this->orders->stored(Ids::ORDER);
        $last = $this->orders->history(Ids::ORDER)[1];

        expect($order?->status())->toBe(WorkOrderStatus::Paint)
            ->and($order?->holdReason())->toBe(HoldReason::Parts)
            ->and($last->from)->toBe(WorkOrderStatus::Received)
            ->and($last->note)->toBe('Esperando la defensa')
            ->and($last->visibleToCustomer)->toBeTrue()
            ->and($last->at)->toEqual($this->clock->now());
    });

    it('valida etapa, espera y nota con mensajes por campo', function () {
        expect(validationErrors(fn () => $this->change->handle($this->id, 1, new StatusChangeInput('pintura', 'lluvia'))))
            ->toBe([
                'status' => ['Usa received, bodywork, prep, paint, finishing, ready, delivered o cancelled.'],
                'holdReason' => ['Usa parts, authorization o null.'],
            ])
            ->and(validationErrors(fn () => $this->change->handle($this->id, 1, new StatusChangeInput('cancelled', 'parts', visibleToCustomer: true))))
            ->toBe([
                'holdReason' => ['Una orden cancelada no queda en espera.'],
                'note' => ['Escribe por qué se cancela.', 'Escribe la nota que verá el cliente.'],
            ])
            ->and(validationErrors(fn () => $this->change->handle($this->id, 1, new StatusChangeInput('received'))))
            ->toBe(['status' => ['La orden ya está en «Recibida».']])
            ->and(validationErrors(fn () => $this->change->handle($this->id, 1, new StatusChangeInput('paint', note: str_repeat('a', 256)))))
            ->toBe(['note' => ['Máximo 255 caracteres en la nota.']]);
    });

    it('no entrega un carro que sigue con un colaborador; sí lo cancela', function () {
        $this->whereabouts->sendTo(Ids::ORDER, 'Pinturas Ramírez (Pedro Ramírez)');

        expect(fn () => $this->change->handle($this->id, 1, new StatusChangeInput('delivered')))
            ->toThrow(WorkOrderConflict::class, 'El carro sigue con Pinturas Ramírez (Pedro Ramírez). Registra que regresó antes de entregarlo.');

        $this->change->handle($this->id, 1, new StatusChangeInput('cancelled', note: 'El cliente se lo llevó a otro taller'));

        expect($this->orders->stored(Ids::ORDER)?->status())->toBe(WorkOrderStatus::Cancelled);
    });

    it('una orden entregada ya no cambia', function () {
        $this->change->handle($this->id, 1, new StatusChangeInput('delivered'));

        expect($this->orders->stored(Ids::ORDER)?->deliveredAt())->toEqual($this->clock->now())
            ->and(fn () => $this->change->handle($this->id, 2, new StatusChangeInput('ready', note: 'Regresó')))
            ->toThrow(WorkOrderConflict::class, 'La orden ya está entregada; no se puede cambiar.');
    });
});

describe('bitácora de órdenes', function () {
    it('anota el alta de una orden con su precio, con el folio como nombre', function () {
        $this->register->handle(new WorkOrderInput(Ids::JETTA, new WorkOrderDetailsInput(discount: '100'), [orderLine('300', '2', 'Pulido de faros')]));
        $entry = $this->audit->only();

        expect($entry->entity)->toBe(AuditEntity::WorkOrder)
            ->and($entry->action)->toBe(AuditAction::Created)
            ->and($entry->subject)->toBe('ORD-2026-0001')
            ->and($entry->workOrderId)->toBe(Ids::ORDER)
            ->and($entry->quoteId)->toBeNull()
            ->and(MemoryAuditTrail::changes($entry))->toBe([
                'items' => [null, '2 × Pulido de faros: $600.00'],
                'discount' => [null, '100.00'],
                'total' => [null, '500.00'],
            ]);
    });

    it('la orden que sale de una cotización también queda en los cambios de la cotización', function () {
        $this->convert->handle(QuoteId::fromString(Ids::QUOTE), new WorkOrderDetailsInput);

        expect($this->audit->only()->quoteId)->toBe(Ids::QUOTE)
            ->and($this->audit->only()->workOrderId)->toBe(Ids::ORDER);
    });

    it('anota los cambios de partidas, pero no los de fechas o kilometraje', function () {
        $this->register->handle(new WorkOrderInput(Ids::VERSA, items: [orderLine('1000')]));
        (new PatchWorkOrder($this->orders, $this->parser, $this->transaction, $this->audit))->handle($this->id, 1, ['mileage' => 98000]);
        (new ReplaceWorkOrderItems($this->orders, $this->parser, $this->transaction, $this->audit))->handle($this->id, 2, [orderLine('1200')]);

        expect($this->audit->entries)->toHaveCount(2)
            ->and($this->audit->entries[1]->action)->toBe(AuditAction::Updated)
            ->and(MemoryAuditTrail::changes($this->audit->entries[1]))->toBe([
                'items' => ['1 × Pintura de cofre: $1,000.00', '1 × Pintura de cofre: $1,200.00'],
                'total' => ['1000.00', '1200.00'],
            ]);
    });

    it('de los cambios de etapa solo anota la cancelación, con su motivo', function () {
        $this->register->handle(new WorkOrderInput(Ids::VERSA));
        $change = new ChangeWorkOrderStatus($this->orders, new FakeVehicleWhereabouts, $this->clock, $this->transaction, $this->audit);
        $change->handle($this->id, 1, new StatusChangeInput('bodywork'));
        $change->handle($this->id, 2, new StatusChangeInput('cancelled', note: 'Se lo llevó a otro taller'));

        expect($this->audit->entries)->toHaveCount(2)
            ->and($this->audit->entries[1]->action)->toBe(AuditAction::Cancelled)
            ->and(MemoryAuditTrail::changes($this->audit->entries[1]))->toBe([
                'status' => ['bodywork', 'cancelled'],
                'note' => [null, 'Se lo llevó a otro taller'],
            ]);
    });
});
