<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\TransactionRunner;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\WorkOrders\Domain\HoldReason;
use Workshop\WorkOrders\Domain\StatusChange;
use Workshop\WorkOrders\Domain\WorkOrder;
use Workshop\WorkOrders\Domain\WorkOrderConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;
use Workshop\WorkOrders\Domain\WorkOrderRepository;
use Workshop\WorkOrders\Domain\WorkOrderStatus;

/**
 * Nueva etapa o espera sobre la versión que se veía (If-Match). Queda en el
 * historial con su nota; regresar y cancelar la piden. No se entrega un
 * carro que sigue en el taller de un colaborador.
 */
final readonly class ChangeWorkOrderStatus
{
    public function __construct(
        private WorkOrderRepository $orders,
        private VehicleWhereabouts $whereabouts,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    public function handle(WorkOrderId $id, int $expectedVersion, StatusChangeInput $input): void
    {
        $order = $this->orders->find($id) ?? throw WorkOrderNotFound::withId($id);
        $order->ensureVersion($expectedVersion);
        $order->ensureOpen();

        $fields = new FieldParser;
        $status = $fields->parse('status', fn (): WorkOrderStatus => WorkOrderStatus::fromInput($input->status));
        $hold = $fields->parse('holdReason', fn (): ?HoldReason => HoldReason::fromInput($input->holdReason));
        $note = $fields->parse('note', fn (): ?string => StatusChange::note($input->note));
        // null también es un valor válido: sin espera, sin nota.
        $holdIsValid = $hold !== null || self::isBlank($input->holdReason);
        $noteIsValid = $note !== null || self::isBlank($input->note);

        if ($status !== null && $holdIsValid) {
            $fields->parse('holdReason', fn () => WorkOrder::checkHold($status, $hold));
            $fields->parse('status', fn () => $order->checkIsChange($status, $hold));

            if ($noteIsValid) {
                $fields->parse('note', fn () => $order->status()->checkTransition($status, $note));
            }
        }

        if ($input->visibleToCustomer && $noteIsValid && $note === null) {
            $fields->parse('note', fn () => throw InvalidValue::because('Escribe la nota que verá el cliente.'));
        }

        $fields->throwIfInvalid();
        assert($status !== null);

        if ($status === WorkOrderStatus::Delivered) {
            $holder = $this->whereabouts->collaboratorHolding($id);

            if ($holder !== null) {
                throw WorkOrderConflict::vehicleAtCollaborator($holder);
            }
        }

        $previous = $order->status();
        $order->changeStatus($status, $hold, $note, $input->visibleToCustomer, $this->clock->now());

        $this->transaction->run(function () use ($order, $previous, $status, $note): void {
            $this->orders->save($order);

            // Los cambios de etapa ya tienen su historial; a la bitácora solo va la cancelación.
            if ($status === WorkOrderStatus::Cancelled) {
                $this->audit->record(WorkOrderAudit::entry($order, AuditAction::Cancelled, AuditChange::between(
                    ['status' => $previous->value],
                    ['status' => $status->value, 'note' => $note],
                )));
            }
        });
    }

    private static function isBlank(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }
}
