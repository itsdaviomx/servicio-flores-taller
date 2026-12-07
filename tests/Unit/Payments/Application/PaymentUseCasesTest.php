<?php

declare(strict_types=1);

use Tests\Support\FakePayableOrders;
use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\InMemoryPaymentRepository;
use Tests\Support\MemoryAuditTrail;
use Tests\Support\RecordingTransactionRunner;
use Tests\Support\SequentialIdGenerator;
use Workshop\Payments\Application\CancelPayment;
use Workshop\Payments\Application\PatchPayment;
use Workshop\Payments\Application\PaymentDetailsInput;
use Workshop\Payments\Application\PaymentInput;
use Workshop\Payments\Application\Queries\MonthlyPaymentReport;
use Workshop\Payments\Application\Queries\PaymentQueries;
use Workshop\Payments\Application\Queries\ReportedPayment;
use Workshop\Payments\Application\Queries\ReportMonth;
use Workshop\Payments\Application\RecordPayment;
use Workshop\Payments\Domain\PaymentConflict;
use Workshop\Payments\Domain\PaymentId;
use Workshop\Payments\Domain\PaymentMethod;
use Workshop\Payments\Domain\PaymentNotFound;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\TaxRate;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

function cashDeposit(string $amount = '1500.00', ?string $paidOn = null): PaymentInput
{
    return new PaymentInput($amount, new PaymentDetailsInput(paidOn: $paidOn, method: 'cash', isDeposit: true));
}

function reportedPayment(string $amount, string $paidOn = '2026-12-05'): ReportedPayment
{
    return new ReportedPayment(
        id: Ids::PAYMENT,
        paidOn: $paidOn,
        workOrderId: Ids::ORDER,
        workOrderNumber: 'ORD-2026-0001',
        customerName: 'Juan Pérez',
        customerTaxId: null,
        vehicleMake: 'Nissan',
        vehicleModel: 'Versa',
        vehicleYear: 2019,
        vehiclePlate: 'TNM1234',
        method: 'cash',
        amount: $amount,
        isDeposit: false,
        invoiced: false,
        invoiceNumber: null,
    );
}

beforeEach(function () {
    $this->payments = new InMemoryPaymentRepository;
    $this->payableOrders = (new FakePayableOrders)
        ->add(Ids::ORDER, 'ORD-2026-0001')
        ->add(Ids::OTHER_ORDER, 'ORD-2026-0002', cancelled: true);
    $this->clock = new FixedClock('2026-12-05', '17:45:00');
    $this->audit = new MemoryAuditTrail;
    $transaction = new RecordingTransactionRunner;
    $this->record = new RecordPayment($this->payableOrders, $this->payments, new SequentialIdGenerator(Ids::PAYMENT, Ids::OTHER_PAYMENT), $this->clock, $transaction, $this->audit);
    $this->patch = new PatchPayment($this->payments, $this->clock, $transaction, $this->audit);
    $this->cancel = new CancelPayment($this->payments, $this->clock, $transaction, $this->audit);
    $this->order = WorkOrderId::fromString(Ids::ORDER);
    $this->id = PaymentId::fromString(Ids::PAYMENT);
});

describe('RecordPayment', function () {
    it('registra el pago de hoy si no trae fecha', function () {
        $id = $this->record->handle($this->order, cashDeposit(' 1500 '));
        $payment = $this->payments->stored(Ids::PAYMENT);

        expect($id->toString())->toBe(Ids::PAYMENT)
            ->and($payment?->workOrderId()->toString())->toBe(Ids::ORDER)
            ->and($payment?->amount()->toDecimal())->toBe('1500.00')
            ->and($payment?->details()->paidOn->toString())->toBe('2026-12-05')
            ->and($payment?->details()->isDeposit)->toBeTrue()
            ->and($payment?->version())->toBe(1);
    });

    it('acepta pagos atrasados y facturados', function () {
        $this->record->handle($this->order, new PaymentInput('3000', new PaymentDetailsInput(
            paidOn: '2026-11-30', method: 'transfer', invoiced: true, invoiceNumber: ' A-1234 ', notes: 'Liquidación',
        )));
        $details = $this->payments->stored(Ids::PAYMENT)?->details();

        expect($details?->paidOn->toString())->toBe('2026-11-30')
            ->and($details?->method)->toBe(PaymentMethod::Transfer)
            ->and($details?->invoiceNumber)->toBe('A-1234')
            ->and($details?->notes)->toBe('Liquidación');
    });

    it('reporta todos los errores juntos, por campo', function () {
        $errors = validationErrors(fn () => $this->record->handle($this->order, new PaymentInput('0', new PaymentDetailsInput(
            paidOn: '2026-12-06', method: 'cheque', invoiceNumber: 'A-1', notes: str_repeat('x', 256),
        ))));

        expect($errors)->toBe([
            'amount' => ['El monto debe ser mayor que 0.'],
            'paidOn' => ['La fecha del pago no puede ser futura.'],
            'method' => ['Usa cash, transfer o card.'],
            'invoiceNumber' => ['Un pago sin facturar no lleva folio de factura: márcalo como facturado o quita el folio.'],
            'notes' => ['Máximo 255 caracteres en las notas.'],
        ])->and($this->payments->count())->toBe(0);
    });

    it('pide monto, forma de pago y una fecha válida', function () {
        expect(validationErrors(fn () => $this->record->handle($this->order, new PaymentInput(null, new PaymentDetailsInput(paidOn: '5/12/2026')))))
            ->toBe([
                'amount' => ['Falta el monto.'],
                'paidOn' => ['"5/12/2026" no es una fecha válida: usa AAAA-MM-DD.'],
                'method' => ['Falta la forma de pago.'],
            ]);
    });

    it('no recibe pagos de una orden que no existe o está cancelada', function () {
        expect(fn () => $this->record->handle(WorkOrderId::fromString(Ids::MISSING), cashDeposit()))
            ->toThrow(WorkOrderNotFound::class)
            ->and(fn () => $this->record->handle(WorkOrderId::fromString(Ids::OTHER_ORDER), cashDeposit()))
            ->toThrow(PaymentConflict::class, 'La orden ORD-2026-0002 está cancelada; no recibe pagos.')
            ->and($this->payments->count())->toBe(0);
    });
});

describe('PatchPayment', function () {
    beforeEach(function () {
        $this->record->handle($this->order, cashDeposit());
    });

    it('marca el pago como facturado sin tocar lo demás', function () {
        $this->patch->handle($this->id, 1, ['invoiced' => true, 'invoiceNumber' => 'F-88']);
        $payment = $this->payments->stored(Ids::PAYMENT);

        expect($payment?->details()->invoiced)->toBeTrue()
            ->and($payment?->details()->invoiceNumber)->toBe('F-88')
            ->and($payment?->details()->method)->toBe(PaymentMethod::Cash)
            ->and($payment?->details()->isDeposit)->toBeTrue()
            ->and($payment?->version())->toBe(2);
    });

    it('null borra: sin fecha o sin forma de pago no queda', function () {
        expect(validationErrors(fn () => $this->patch->handle($this->id, 1, ['paidOn' => null, 'method' => null, 'notes' => null])))
            ->toBe(['paidOn' => ['Falta la fecha del pago.'], 'method' => ['Falta la forma de pago.']]);
    });

    it('quitar la factura exige quitar también el folio', function () {
        $this->patch->handle($this->id, 1, ['invoiced' => true, 'invoiceNumber' => 'F-88']);

        expect(validationErrors(fn () => $this->patch->handle($this->id, 2, ['invoiced' => false])))
            ->toHaveKey('invoiceNumber');

        $this->patch->handle($this->id, 2, ['invoiced' => false, 'invoiceNumber' => null]);

        expect($this->payments->stored(Ids::PAYMENT)?->details()->invoiced)->toBeFalse();
    });

    it('el monto no se corrige: se cancela y se registra otro', function () {
        expect(validationErrors(fn () => $this->patch->handle($this->id, 1, ['amount' => '1200.00'])))
            ->toBe(['amount' => ['El monto no se cambia: cancela este pago y registra uno nuevo.']]);
    });

    it('revisa los tipos de cada campo', function (string $field, mixed $value, string $message) {
        expect(validationErrors(fn () => $this->patch->handle($this->id, 1, [$field => $value])))->toBe([$field => [$message]]);
    })->with([
        ['isDeposit', null, 'Debe ser true o false.'],
        ['invoiced', 'sí', 'Debe ser true o false.'],
        ['method', 3, 'Debe ser texto o null.'],
        ['workOrderId', Ids::OTHER_ORDER, 'Este campo no se puede cambiar con PATCH.'],
    ]);

    it('exige la versión actual, un pago que exista y que no esté cancelado', function () {
        expect(fn () => $this->patch->handle($this->id, 2, ['notes' => 'x']))->toThrow(VersionConflict::class)
            ->and(fn () => $this->patch->handle(PaymentId::fromString(Ids::OTHER_PAYMENT), 1, []))->toThrow(PaymentNotFound::class);

        $this->cancel->handle($this->id, 1, 'Duplicado');

        expect(fn () => $this->patch->handle($this->id, 2, ['notes' => 'x']))->toThrow(PaymentConflict::class, 'ya está cancelado');
    });
});

describe('CancelPayment', function () {
    beforeEach(function () {
        $this->record->handle($this->order, cashDeposit());
    });

    it('cancela con motivo y la hora del taller', function () {
        $this->cancel->handle($this->id, 1, ' Se capturó dos veces ');
        $payment = $this->payments->stored(Ids::PAYMENT);

        expect($payment?->cancelledAt())->toEqual($this->clock->now())
            ->and($payment?->cancellationReason())->toBe('Se capturó dos veces')
            ->and($payment?->version())->toBe(2);
    });

    it('pide el motivo', function (?string $reason) {
        expect(validationErrors(fn () => $this->cancel->handle($this->id, 1, $reason)))
            ->toBe(['reason' => ['Escribe por qué se cancela el pago.']]);
    })->with([null, '   ']);

    it('no cancela dos veces ni sobre una versión vieja', function () {
        expect(fn () => $this->cancel->handle($this->id, 3, 'x'))->toThrow(VersionConflict::class);

        $this->cancel->handle($this->id, 1, 'Duplicado');

        expect(fn () => $this->cancel->handle($this->id, 2, 'Otra vez'))->toThrow(PaymentConflict::class, 'ya está cancelado');
    });
});

describe('MonthlyPaymentReport', function () {
    it('desglosa base e IVA por pago y suma cada columna', function () {
        $queries = new class implements PaymentQueries
        {
            public ?string $month = null;

            public function find(PaymentId $id): never
            {
                throw new LogicException('No se usa.');
            }

            public function forOrder(WorkOrderId $id, PageRequest $page, bool $newestFirst = false): ?Page
            {
                return null;
            }

            public function paidIn(ReportMonth $month): array
            {
                $this->month = $month->toString();

                return [reportedPayment('100.00', '2026-12-01'), reportedPayment('100.00', '2026-12-02'), reportedPayment('116.00', '2026-12-03')];
            }
        };

        $report = (new MonthlyPaymentReport($queries, TaxRate::fromString('0.16')))->handle(ReportMonth::fromString('2026-12'));

        expect($queries->month)->toBe('2026-12')
            ->and($report->lines)->toHaveCount(3)
            ->and($report->lines[0]->base->toDecimal())->toBe('86.21')
            ->and($report->lines[0]->tax->toDecimal())->toBe('13.79')
            ->and($report->total->toDecimal())->toBe('316.00')
            // La suma de las bases redondeadas, no la base del total (272.41).
            ->and($report->base->toDecimal())->toBe('272.42')
            ->and($report->tax->toDecimal())->toBe('43.58')
            ->and($report->taxRate->toString())->toBe('0.16');
    });
});

describe('ReportMonth', function () {
    it('conoce su primer y último día', function (string $month, string $last) {
        $report = ReportMonth::fromString($month);

        expect($report->firstDay()->toString())->toBe("{$month}-01")
            ->and($report->lastDay()->toString())->toBe($last)
            ->and($report->toString())->toBe($month);
    })->with([
        ['2026-12', '2026-12-31'],
        ['2027-02', '2027-02-28'],
        ['2028-02', '2028-02-29'],
        ['2026-04', '2026-04-30'],
    ]);

    it('sale de una fecha', function () {
        expect(ReportMonth::of(CalendarDate::fromString('2026-12-05'))->toString())->toBe('2026-12');
    });

    it('rechaza meses mal escritos', function (string $value) {
        ReportMonth::fromString($value);
    })->throws(InvalidValue::class, 'Usa el mes como AAAA-MM')->with(['2026-13', '2026-00', '2026-1', '12-2026', '1999-12', '2026-12-01', '']);
});

describe('bitácora de pagos', function () {
    it('anota el alta con todo lo capturado, en la orden y con el monto como nombre', function () {
        $this->record->handle($this->order, cashDeposit(paidOn: '2026-12-04'));
        $entry = $this->audit->only();

        expect($entry->entity)->toBe(AuditEntity::Payment)
            ->and($entry->entityId)->toBe(Ids::PAYMENT)
            ->and($entry->action)->toBe(AuditAction::Created)
            ->and($entry->subject)->toBe('$1,500.00')
            ->and($entry->workOrderId)->toBe(Ids::ORDER)
            ->and(MemoryAuditTrail::changes($entry))->toBe([
                'amount' => [null, '1500.00'],
                'paidOn' => [null, '2026-12-04'],
                'method' => [null, 'cash'],
                'isDeposit' => [null, 'true'],
                'invoiced' => [null, 'false'],
            ]);
    });

    it('anota solo los campos que cambió la corrección', function () {
        $this->record->handle($this->order, cashDeposit());
        $this->patch->handle($this->id, 1, ['method' => 'transfer', 'invoiced' => true, 'invoiceNumber' => 'F-88']);

        expect($this->audit->entries)->toHaveCount(2)
            ->and($this->audit->entries[1]->action)->toBe(AuditAction::Updated)
            ->and(MemoryAuditTrail::changes($this->audit->entries[1]))->toBe([
                'method' => ['cash', 'transfer'],
                'invoiced' => ['false', 'true'],
                'invoiceNumber' => [null, 'F-88'],
            ]);
    });

    it('no anota una corrección que no cambia nada', function () {
        $this->record->handle($this->order, cashDeposit());
        $this->patch->handle($this->id, 1, ['method' => 'cash']);

        expect($this->audit->entries)->toHaveCount(1);
    });

    it('anota la cancelación con su motivo', function () {
        $this->record->handle($this->order, cashDeposit());
        $this->cancel->handle($this->id, 1, 'Se capturó dos veces');

        expect($this->audit->entries[1]->action)->toBe(AuditAction::Cancelled)
            ->and(MemoryAuditTrail::changes($this->audit->entries[1]))->toBe(['reason' => [null, 'Se capturó dos veces']]);
    });

    it('no anota nada si el pago no pasa la validación', function () {
        expect(fn () => $this->record->handle($this->order, cashDeposit(amount: '0')))->toThrow(InvalidInput::class)
            ->and($this->audit->entries)->toBe([]);
    });
});
