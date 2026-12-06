<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Collaborators\Domain\Assignment;
use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentRepository;
use Workshop\Collaborators\Domain\AssignmentStatus;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Doble en memoria de AssignmentRepository, con el mismo control de versión
 * que la base: guardar sube la versión y rechaza una versión vieja.
 */
final class InMemoryAssignmentRepository implements AssignmentRepository
{
    /** @var array<string, Assignment> */
    private array $assignments = [];

    public function find(AssignmentId $id): ?Assignment
    {
        $assignment = $this->assignments[$id->toString()] ?? null;

        return $assignment === null ? null : clone $assignment;
    }

    public function offsiteFor(WorkOrderId $orderId): ?Assignment
    {
        foreach ($this->assignments as $assignment) {
            if ($assignment->workOrderId()->equals($orderId) && $assignment->hasVehicle()) {
                return clone $assignment;
            }
        }

        return null;
    }

    public function countOpenFor(CollaboratorId $collaboratorId): int
    {
        return count(array_filter(
            $this->assignments,
            fn (Assignment $assignment): bool => $assignment->status() === AssignmentStatus::Open
                && $assignment->details()->collaboratorId->equals($collaboratorId),
        ));
    }

    public function save(Assignment $assignment): void
    {
        $key = $assignment->id()->toString();
        $stored = $this->assignments[$key] ?? null;

        if ($stored !== null && $stored->version() !== $assignment->version()) {
            throw VersionConflict::on('La asignación', $assignment->version(), $stored->version());
        }

        $this->assignments[$key] = Assignment::restore(
            $assignment->id(),
            $assignment->workOrderId(),
            $assignment->details(),
            $assignment->status(),
            $assignment->finishedOn(),
            $assignment->cancelledAt(),
            $assignment->cancellationReason(),
            $stored === null ? $assignment->version() : $assignment->version() + 1,
        );
    }

    public function stored(string $id): ?Assignment
    {
        return $this->assignments[$id] ?? null;
    }

    public function count(): int
    {
        return count($this->assignments);
    }
}
