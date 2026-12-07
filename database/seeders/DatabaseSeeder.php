<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Date;
use RuntimeException;
use Workshop\Catalog\Infrastructure\Persistence\ServiceRecord;
use Workshop\Collaborators\Application\AssignmentInput;
use Workshop\Collaborators\Application\AssignWork;
use Workshop\Collaborators\Application\CancelAssignment;
use Workshop\Collaborators\Application\FinishAssignment;
use Workshop\Collaborators\Infrastructure\Persistence\CollaboratorRecord;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;
use Workshop\Payments\Application\CancelPayment;
use Workshop\Payments\Application\PaymentDetailsInput;
use Workshop\Payments\Application\PaymentInput;
use Workshop\Payments\Application\RecordPayment;
use Workshop\Quotes\Application\DecideQuote;
use Workshop\Quotes\Application\DecisionInput;
use Workshop\Quotes\Application\QuoteInput;
use Workshop\Quotes\Application\QuoteItemInput;
use Workshop\Quotes\Application\QuoteTermsInput;
use Workshop\Quotes\Application\RegisterQuote;
use Workshop\Quotes\Domain\DecisionChannel;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Domain\Money;
use Workshop\WorkOrders\Application\ChangeWorkOrderStatus;
use Workshop\WorkOrders\Application\ConvertQuoteToWorkOrder;
use Workshop\WorkOrders\Application\RegisterWorkOrder;
use Workshop\WorkOrders\Application\StatusChangeInput;
use Workshop\WorkOrders\Application\WorkOrderDetailsInput;
use Workshop\WorkOrders\Application\WorkOrderInput;
use Workshop\WorkOrders\Application\WorkOrderItemInput;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderRepository;

/**
 * Datos falsos para desarrollo local. Credenciales de prueba:
 * demo@taller.test / password. En producción el usuario se crea con
 * `php artisan user:create`.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('El seeder de demostración solo corre en local.');
        }

        User::factory()->create([
            'name' => 'Usuario de prueba',
            'email' => 'demo@taller.test',
        ]);

        CustomerRecord::factory()
            ->count(30)
            ->create()
            ->each(function (CustomerRecord $customer): void {
                VehicleRecord::factory()
                    ->count(random_int(1, 3))
                    ->create(['customer_id' => $customer->id]);
            });

        CustomerRecord::factory()->count(5)->withTaxProfile()->create();

        ServiceRecord::factory()->count(18)->create();
        ServiceRecord::factory()->count(2)->inactive()->create();

        $accepted = $this->seedQuotes(app(RegisterQuote::class), app(DecideQuote::class));
        [$inPaint, $delivered, $direct] = $this->seedWorkOrders($accepted, app(ConvertQuoteToWorkOrder::class), app(RegisterWorkOrder::class), app(ChangeWorkOrderStatus::class));
        $this->seedPayments($inPaint, $delivered, app(RecordPayment::class), app(CancelPayment::class), app(WorkOrderRepository::class));
        $this->seedAssignments($inPaint, $direct, app(AssignWork::class), app(FinishAssignment::class), app(CancelAssignment::class));
    }

    /**
     * Borradores de las últimas semanas, por el caso de uso: así reciben
     * folio y totales igual que desde la API.
     */
    /** @return list<QuoteId> las aceptadas, de la más vieja a la más nueva */
    private function seedQuotes(RegisterQuote $register, DecideQuote $decide): array
    {
        $accepted = [];

        $services = ServiceRecord::query()->where('active', true)->get();
        $vehicles = VehicleRecord::query()->inRandomOrder()->limit(15)->get();
        $today = now(config()->string('workshop.timezone'))->startOfDay();

        // Fechas en orden para que los folios crezcan con ellas.
        $daysAgo = array_map(fn (): int => random_int(0, 45), range(1, $vehicles->count()));
        rsort($daysAgo);

        foreach ($vehicles->values() as $index => $vehicle) {
            $issuedOn = $today->copy()->subDays($daysAgo[$index]);

            $items = [];

            foreach ($services->random(random_int(1, 4)) as $service) {
                $items[] = new QuoteItemInput(
                    serviceId: $service->id,
                    description: $service->name,
                    quantity: '1',
                    unitPrice: $service->reference_price ?? sprintf('%d.00', random_int(3, 30) * 100),
                );
            }

            if (random_int(1, 3) === 1) {
                $items[] = new QuoteItemInput(description: 'Material de igualado de color', quantity: '2', unitPrice: '180.00');
            }

            $id = $register->handle(new QuoteInput(
                vehicleId: $vehicle->id,
                terms: new QuoteTermsInput(
                    issuedOn: $issuedOn->toDateString(),
                    validUntil: $issuedOn->copy()->addDays(15)->toDateString(),
                    discount: random_int(1, 4) === 1 ? '200.00' : null,
                    notes: 'Precios con IVA incluido. Tiempo estimado: 3 a 5 días hábiles.',
                ),
                items: $items,
            ));

            // Las más viejas ya tienen respuesta del cliente.
            $decision = match ($index) {
                0, 1, 3 => new DecisionInput('accepted'),
                2 => new DecisionInput('rejected', 'Lo hará con su aseguradora'),
                4 => new DecisionInput('rejected'),
                default => null,
            };

            if ($decision !== null) {
                // Respondió a los pocos días, dentro de la vigencia: después ya no se decide.
                $answeredAt = $issuedOn->copy()->addDays(random_int(1, 5))->setTime(11, 30)->min();
                $this->asOf($answeredAt, fn () => $decide->handle($id, 1, $decision, DecisionChannel::InPerson));
            }

            if ($decision?->decision === 'accepted') {
                $accepted[] = $id;
            }
        }

        return $accepted;
    }

    /** Corre la acción con el reloj en ese momento (fecha de la decisión y su bitácora). */
    private function asOf(DateTimeInterface $moment, Closure $action): void
    {
        $previous = Date::getTestNow();
        Date::setTestNow($moment);

        try {
            $action();
        } finally {
            Date::setTestNow($previous);
        }
    }

    /**
     * Órdenes en distintas etapas, por los casos de uso: dos salen de
     * cotizaciones aceptadas (una sigue esperando el carro) y dos se abren
     * sin cotización; una ya pasó su entrega estimada.
     *
     * @param  list<QuoteId>  $accepted
     * @return array{WorkOrderId, WorkOrderId, WorkOrderId} la que está en pintura, la entregada y la directa atrasada
     */
    private function seedWorkOrders(array $accepted, ConvertQuoteToWorkOrder $convert, RegisterWorkOrder $register, ChangeWorkOrderStatus $change): array
    {
        $today = now(config()->string('workshop.timezone'))->startOfDay();
        $promised = fn (int $days): string => $today->copy()->addDays($days)->toDateString();

        $inPaint = $convert->handle($accepted[0], new WorkOrderDetailsInput(
            promisedOn: $promised(3),
            mileage: random_int(20_000, 180_000),
            fuelEighths: 4,
            existingDamage: 'Rayones leves en la defensa trasera',
        ));
        $change->handle($inPaint, 1, new StatusChangeInput('bodywork'));
        $change->handle($inPaint, 2, new StatusChangeInput('paint', 'parts', 'Esperando la defensa nueva', visibleToCustomer: true));

        $delivered = $convert->handle($accepted[1], new WorkOrderDetailsInput(
            mileage: random_int(20_000, 180_000),
            fuelEighths: 6,
            belongings: 'Silla para bebé',
        ));

        foreach (['finishing', 'ready', 'delivered'] as $step => $status) {
            $change->handle($delivered, $step + 1, new StatusChangeInput($status));
        }

        $direct = null;

        foreach (VehicleRecord::query()->inRandomOrder()->limit(2)->get()->values() as $index => $vehicle) {
            $id = $register->handle(new WorkOrderInput(
                vehicleId: $vehicle->id,
                details: new WorkOrderDetailsInput(promisedOn: $promised($index === 0 ? -1 : 5), mileage: random_int(20_000, 180_000), fuelEighths: 2),
                items: [new WorkOrderItemInput(description: 'Pulido general', unitPrice: '1200.00')],
            ));

            if ($index === 0) {
                $direct = $id;
            } else {
                $change->handle($id, 1, new StatusChangeInput('bodywork'));
            }
        }

        return [$inPaint, $delivered, $direct ?? throw new RuntimeException('Faltan vehículos para las órdenes directas.')];
    }

    /**
     * Pagos de hoy: la orden entregada quedó liquidada (anticipo por
     * transferencia y liquidación con tarjeta, facturada); la que está en
     * pintura tiene su anticipo y un pago capturado dos veces, ya cancelado.
     * Las órdenes directas todavía deben todo.
     */
    private function seedPayments(WorkOrderId $inPaint, WorkOrderId $delivered, RecordPayment $record, CancelPayment $cancel, WorkOrderRepository $orders): void
    {
        // La mitad del total en pesos cerrados, y lo que falta.
        $split = function (WorkOrderId $id) use ($orders): array {
            $total = ($orders->find($id) ?? throw new RuntimeException('Falta la orden.'))->totals()->total;
            $deposit = Money::fromCents(intdiv($total->cents(), 200) * 100);

            return [$deposit->toDecimal(), $total->subtract($deposit)->toDecimal()];
        };

        [$deposit] = $split($inPaint);
        $record->handle($inPaint, new PaymentInput($deposit, new PaymentDetailsInput(method: 'cash', isDeposit: true)));
        $twice = $record->handle($inPaint, new PaymentInput($deposit, new PaymentDetailsInput(method: 'cash', isDeposit: true)));
        $cancel->handle($twice, 1, 'Se capturó dos veces');

        [$deposit, $rest] = $split($delivered);
        $record->handle($delivered, new PaymentInput($deposit, new PaymentDetailsInput(method: 'transfer', isDeposit: true)));
        $record->handle($delivered, new PaymentInput($rest, new PaymentDetailsInput(
            method: 'card',
            invoiced: true,
            invoiceNumber: 'A-1001',
            notes: 'Liquidación al entregar',
        )));
    }

    /**
     * Maestros externos y sus trabajos de hoy (las órdenes llegaron hoy):
     * el carro en pintura está en el taller del pintor (antes lo revisó el
     * mecánico, que vino aquí); a la orden atrasada le tapiza un asiento el
     * tapicero, en el taller, y se canceló un trabajo que el cliente hará en
     * su agencia. Hay un maestro inactivo.
     */
    private function seedAssignments(WorkOrderId $inPaint, WorkOrderId $direct, AssignWork $assign, FinishAssignment $finish, CancelAssignment $cancel): void
    {
        $today = now(config()->string('workshop.timezone'))->startOfDay();
        $day = fn (int $days): string => $today->copy()->addDays($days)->toDateString();

        $painter = CollaboratorRecord::factory()->create(['specialty' => 'paint', 'workshop_name' => 'Pinturas del Valle']);
        $mechanic = CollaboratorRecord::factory()->create(['specialty' => 'mechanical', 'workshop_name' => null]);
        $upholsterer = CollaboratorRecord::factory()->create(['specialty' => 'upholstery']);
        CollaboratorRecord::factory()->inactive()->create(['specialty' => 'glass']);

        $checked = $assign->handle($inPaint, new AssignmentInput(
            collaboratorId: $mechanic->id,
            scope: 'Revisar la suspensión delantera',
            vehicleLocation: 'shop',
            sentOn: $day(0),
            agreedCost: '600.00',
        ));
        $finish->handle($checked, 1, $day(0));

        $assign->handle($inPaint, new AssignmentInput(
            collaboratorId: $painter->id,
            scope: 'Pintar cofre y salpicadera derecha',
            vehicleLocation: 'collaborator',
            sentOn: $day(0),
            expectedBackOn: $day(3),
            agreedCost: '3500.00',
            notes: 'Se llevó el código de color',
        ));

        $assign->handle($direct, new AssignmentInput(
            collaboratorId: $upholsterer->id,
            scope: 'Tapizar el asiento del conductor',
            vehicleLocation: 'shop',
            sentOn: $day(0),
            expectedBackOn: $day(1),
        ));

        $brakes = $assign->handle($direct, new AssignmentInput(
            collaboratorId: $mechanic->id,
            scope: 'Cambiar balatas',
            vehicleLocation: 'shop',
            sentOn: $day(0),
        ));
        $cancel->handle($brakes, 1, 'El cliente lo hará en su agencia');
    }
}
