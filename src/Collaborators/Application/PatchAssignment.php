<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application;

use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentNotFound;
use Workshop\Collaborators\Domain\AssignmentRepository;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\VehicleLocation;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

/**
 * Corrige una asignación abierta sobre la versión que se veía (If-Match).
 * Cambiar de colaborador exige que el nuevo esté activo; el de siempre
 * puede estar inactivo y la asignación se sigue corrigiendo.
 */
final readonly class PatchAssignment
{
    public function __construct(
        private AssignmentRepository $assignments,
        private AssignableOrders $orders,
        private AssignmentGuards $guards,
        private Clock $clock,
    ) {}

    /** @param  array<string, mixed>  $changes  JSON Merge Patch */
    public function handle(AssignmentId $id, int $expectedVersion, array $changes): void
    {
        $assignment = $this->assignments->find($id) ?? throw AssignmentNotFound::withId($id);
        $assignment->ensureVersion($expectedVersion);
        $assignment->ensureOpen();

        $current = $assignment->details();
        $today = $this->clock->today();
        $fields = new FieldParser;
        $details = AssignmentInput::fromDetails($current)->withChanges($changes)->parse(
            $fields,
            $today,
            function (CollaboratorId $collaborator) use ($current): void {
                if (! $collaborator->equals($current->collaboratorId)) {
                    $this->guards->ensureAssignable($collaborator);
                }
            },
        );

        $fields->throwIfInvalid();
        assert($details !== null);

        if ($details->vehicleLocation === VehicleLocation::Collaborator) {
            $order = $this->orders->find($assignment->workOrderId()) ?? throw WorkOrderNotFound::withId($assignment->workOrderId());
            $this->guards->ensureVehicleInShop($order, except: $id);
        }

        $assignment->revise($details, $today);
        $this->assignments->save($assignment);
    }
}
