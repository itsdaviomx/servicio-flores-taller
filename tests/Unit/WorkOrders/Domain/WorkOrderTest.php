<?php

declare(strict_types=1);

use Tests\Support\Ids;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\HoldReason;
use Workshop\WorkOrders\Domain\StatusChange;
use Workshop\WorkOrders\Domain\WorkOrder;
use Workshop\WorkOrders\Domain\WorkOrderConflict;
use Workshop\WorkOrders\Domain\WorkOrderDetails;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderItem;
use Workshop\WorkOrders\Domain\WorkOrderNumber;
use Workshop\WorkOrders\Domain\WorkOrderStatus;

function orderItem(string $price, string $quantity = '1', string $description = 'Pintura de cofre'): WorkOrderItem
{
    return new WorkOrderItem(null, $description, Quantity::fromDecimal($quantity), Money::fromDecimal($price));
}

function orderTime(string $time = '2026-12-05 10:30:00'): DateTimeImmutable
{
    return new DateTimeImmutable($time, new DateTimeZone('America/Mexico_City'));
}

/** @param  list<WorkOrderItem>  $items */
function receivedOrder(array $items = [], WorkOrderDetails $details = new WorkOrderDetails, ?string $quote = null): WorkOrder
{
    return WorkOrder::receive(
        WorkOrderId::fromString(Ids::ORDER),
        WorkOrderNumber::forSequence(2026, 1),
        $quote === null ? null : QuoteId::fromString($quote),
        CustomerId::fromString(Ids::JUAN),
        VehicleId::fromString(Ids::VERSA),
        $details,
        $items,
        orderTime(),
    );
}

function orderIn(WorkOrderStatus $status, ?HoldReason $hold = null): WorkOrder
{
    return WorkOrder::restore(
        WorkOrderId::fromString(Ids::ORDER),
        WorkOrderNumber::forSequence(2026, 1),
        null,
        CustomerId::fromString(Ids::JUAN),
        VehicleId::fromString(Ids::VERSA),
        $status,
        $hold,
        orderTime('2026-12-01 09:00:00'),
        null,
        new WorkOrderDetails,
        [orderItem('1000')],
        3,
    );
}

describe('recepción', function () {
    it('nace recibida, en la versión 1, con su primer paso en el historial', function () {
        $order = receivedOrder([orderItem('1250'), orderItem('850', '2')], new WorkOrderDetails(discount: Money::fromDecimal('50')));

        expect($order->status())->toBe(WorkOrderStatus::Received)
            ->and($order->holdReason())->toBeNull()
            ->and($order->version())->toBe(1)
            ->and($order->receivedAt())->toEqual(orderTime())
            ->and($order->totals()->subtotal->toDecimal())->toBe('2950.00')
            ->and($order->totals()->total->toDecimal())->toBe('2900.00')
            ->and($order->newStatusChanges())->toEqual([
                new StatusChange(null, WorkOrderStatus::Received, null, null, false, orderTime()),
            ]);
    });

    it('anota kilometraje, gasolina, daños y pertenencias, y los valida', function () {
        $details = new WorkOrderDetails(
            CalendarDate::fromString('2026-12-12'),
            mileage: 84500,
            fuelEighths: 4,
            existingDamage: '  Rayón en puerta trasera  ',
            belongings: 'Gato y llanta de refacción',
        );

        expect($details->mileage)->toBe(84500)
            ->and($details->existingDamage)->toBe('Rayón en puerta trasera')
            ->and($details->discount->toDecimal())->toBe('0.00')
            ->and(fn () => new WorkOrderDetails(fuelEighths: 9))->toThrow(InvalidValue::class, 'La gasolina va en octavos: de 0 (vacío) a 8 (lleno).')
            ->and(fn () => new WorkOrderDetails(mileage: -1))->toThrow(InvalidValue::class, 'El kilometraje va de 0 a 9999999.')
            ->and(fn () => new WorkOrderDetails(discount: Money::fromDecimal('-1')))->toThrow(InvalidValue::class, 'El descuento no puede ser negativo.');
    });

    it('no acepta un descuento mayor que el subtotal ni más de 100 partidas', function () {
        expect(fn () => receivedOrder([orderItem('100')], new WorkOrderDetails(discount: Money::fromDecimal('100.01'))))
            ->toThrow(InvalidValue::class, 'El descuento (100.01) no puede ser mayor que el subtotal (100.00).')
            ->and(fn () => receivedOrder(array_fill(0, 101, orderItem('1'))))
            ->toThrow(InvalidValue::class, 'Una orden admite hasta 100 partidas.');
    });
});

describe('etapas', function () {
    it('avanza a cualquier etapa posterior sin nota', function () {
        $order = orderIn(WorkOrderStatus::Received);

        $order->changeStatus(WorkOrderStatus::Finishing, null, null, false, orderTime());

        expect($order->status())->toBe(WorkOrderStatus::Finishing)
            ->and($order->newStatusChanges()[0]->from)->toBe(WorkOrderStatus::Received)
            ->and($order->newStatusChanges()[0]->to)->toBe(WorkOrderStatus::Finishing);
    });

    it('regresar es retrabajo: pide el motivo', function () {
        $order = orderIn(WorkOrderStatus::Ready);

        expect(fn () => $order->changeStatus(WorkOrderStatus::Paint, null, null, false, orderTime()))
            ->toThrow(InvalidValue::class, 'Regresar a «Pintura» es retrabajo: escribe el motivo.');

        $order->changeStatus(WorkOrderStatus::Paint, null, 'Burbuja en la pintura del cofre', false, orderTime());

        expect($order->status())->toBe(WorkOrderStatus::Paint)
            ->and($order->newStatusChanges()[0]->note)->toBe('Burbuja en la pintura del cofre');
    });

    it('cancelar pide el motivo', function () {
        expect(fn () => orderIn(WorkOrderStatus::Bodywork)->changeStatus(WorkOrderStatus::Cancelled, null, null, false, orderTime()))
            ->toThrow(InvalidValue::class, 'Escribe por qué se cancela.');
    });

    it('la espera se combina con la etapa y se quita sin cambiar de etapa', function () {
        $order = orderIn(WorkOrderStatus::Paint);

        $order->changeStatus(WorkOrderStatus::Paint, HoldReason::Parts, null, false, orderTime());
        expect($order->holdReason())->toBe(HoldReason::Parts);

        $order->changeStatus(WorkOrderStatus::Paint, null, null, false, orderTime());
        expect($order->holdReason())->toBeNull()
            ->and($order->newStatusChanges())->toHaveCount(2);
    });

    it('sin cambio de etapa ni de espera no hay nada que registrar', function () {
        expect(fn () => orderIn(WorkOrderStatus::Paint, HoldReason::Parts)->changeStatus(WorkOrderStatus::Paint, HoldReason::Parts, null, false, orderTime()))
            ->toThrow(InvalidValue::class, 'La orden ya está en «Pintura» (esperando refacciones).');
    });

    it('entregar registra la fecha y cierra la orden; no queda en espera', function () {
        $order = orderIn(WorkOrderStatus::Ready);

        expect(fn () => $order->changeStatus(WorkOrderStatus::Delivered, HoldReason::Authorization, null, false, orderTime()))
            ->toThrow(InvalidValue::class, 'Una orden entregada no queda en espera.');

        $order->changeStatus(WorkOrderStatus::Delivered, null, null, false, orderTime('2026-12-06 17:00:00'));

        expect($order->deliveredAt())->toEqual(orderTime('2026-12-06 17:00:00'))
            ->and(fn () => $order->changeStatus(WorkOrderStatus::Ready, null, 'Regresó', false, orderTime()))
            ->toThrow(WorkOrderConflict::class, 'La orden ya está entregada; no se puede cambiar.')
            ->and(fn () => $order->revise(new WorkOrderDetails, []))
            ->toThrow(WorkOrderConflict::class, 'La orden ya está entregada; no se puede cambiar.');
    });

    it('una nota visible para el cliente necesita texto', function () {
        expect(fn () => orderIn(WorkOrderStatus::Received)->changeStatus(WorkOrderStatus::Bodywork, null, null, true, orderTime()))
            ->toThrow(InvalidValue::class, 'Escribe la nota que verá el cliente.');
    });

    it('abiertas son todas menos entregada y cancelada', function () {
        expect(WorkOrderStatus::open())->not->toContain(WorkOrderStatus::Delivered, WorkOrderStatus::Cancelled)
            ->and(WorkOrderStatus::open())->toHaveCount(6)
            ->and(fn () => WorkOrderStatus::fromInput('pintura'))->toThrow(InvalidValue::class);
    });
});

describe('cambios', function () {
    it('revisa anotaciones y partidas juntas y recalcula', function () {
        $order = orderIn(WorkOrderStatus::Bodywork);

        $order->revise(new WorkOrderDetails(notes: 'Cliente pidió revisar luces', discount: Money::fromDecimal('100')), [orderItem('1000'), orderItem('500')]);

        expect($order->totals()->total->toDecimal())->toBe('1400.00')
            ->and($order->details()->notes)->toBe('Cliente pidió revisar luces');
    });

    it('exige la versión que se leyó', function () {
        expect(fn () => orderIn(WorkOrderStatus::Paint)->ensureVersion(2))
            ->toThrow(VersionConflict::class, 'La orden cambió mientras lo editabas (tenías la versión 2; ahora es la 3). Vuelve a cargar la versión actual.');
    });

    it('el folio tiene la forma ORD-AAAA-NNNN', function () {
        expect(WorkOrderNumber::forSequence(2026, 7)->toString())->toBe('ORD-2026-0007')
            ->and(fn () => WorkOrderNumber::fromString('COT-2026-0007'))->toThrow(InvalidValue::class);
    });
});
