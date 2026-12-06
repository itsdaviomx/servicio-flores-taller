<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\Assignment;
use Workshop\Collaborators\Domain\AssignmentConflict;
use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentRepository;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\VehicleLocation;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\IdGenerator;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

/**
 * Manda parte de una orden a un colaborador activo. La orden debe seguir
 * en el taller (ni entregada ni cancelada) y, si el carro sale, no estar
 * ya con otro maestro.
 */
final readonly class AssignWork
{
    public function __construct(
        private AssignableOrders $orders,
        private AssignmentRepository $assignments,
        private AssignmentGuards $guards,
        private IdGenerator $ids,
        private Clock $clock,
    ) {}

    public function handle(WorkOrderId $orderId, AssignmentInput $input): AssignmentId
    {
        $order = $this->orders->find($orderId) ?? throw WorkOrderNotFound::withId($orderId);

        if ($order->closed) {
            throw AssignmentConflict::orderClosed($order->number, $order->statusLabel);
        }

        $today = $this->clock->today();
        $fields = new FieldParser;
        $details = $input->orSentOn($today)->parse(
            $fields,
            $today,
            fn (CollaboratorId $id) => $this->guards->ensureAssignable($id),
        );

        $fields->throwIfInvalid();
        assert($details !== null);

        if ($details->vehicleLocation === VehicleLocation::Collaborator) {
            $this->guards->ensureVehicleInShop($order);
        }

        $id = AssignmentId::fromString($this->ids->next());
        $this->assignments->save(Assignment::send($id, $orderId, $details, $today));

        return $id;
    }
}
