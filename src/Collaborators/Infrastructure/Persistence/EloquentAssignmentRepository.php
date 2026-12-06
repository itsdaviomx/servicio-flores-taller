<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Persistence;

use Carbon\CarbonImmutable;
use Workshop\Collaborators\Domain\Assignment;
use Workshop\Collaborators\Domain\AssignmentDetails;
use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentNotFound;
use Workshop\Collaborators\Domain\AssignmentRepository;
use Workshop\Collaborators\Domain\AssignmentStatus;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\VehicleLocation;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Adaptador: implementa AssignmentRepository con Eloquent. La concurrencia
 * optimista se resuelve en la base (`UPDATE … WHERE version = leída`).
 */
final readonly class EloquentAssignmentRepository implements AssignmentRepository
{
    public function find(AssignmentId $id): ?Assignment
    {
        $record = AssignmentRecord::query()->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function offsiteFor(WorkOrderId $orderId): ?Assignment
    {
        $record = AssignmentRecord::query()
            ->where('work_order_id', $orderId->toString())
            ->where('status', AssignmentStatus::Open->value)
            ->where('vehicle_location', VehicleLocation::Collaborator->value)
            ->orderByDesc('sent_on')
            ->orderByDesc('id')
            ->first();

        return $record === null ? null : $this->toDomain($record);
    }

    public function countOpenFor(CollaboratorId $collaboratorId): int
    {
        return AssignmentRecord::query()
            ->where('collaborator_id', $collaboratorId->toString())
            ->where('status', AssignmentStatus::Open->value)
            ->count();
    }

    public function save(Assignment $assignment): void
    {
        $id = $assignment->id()->toString();

        if (! AssignmentRecord::query()->whereKey($id)->exists()) {
            $record = new AssignmentRecord;
            $record->forceFill([
                'id' => $id,
                'work_order_id' => $assignment->workOrderId()->toString(),
                'version' => $assignment->version(),
                ...$this->columns($assignment),
            ]);
            $record->save();

            return;
        }

        $updated = AssignmentRecord::query()
            ->whereKey($id)
            ->where('version', $assignment->version())
            ->update([...$this->columns($assignment), 'version' => $assignment->version() + 1]);

        if ($updated === 0) {
            $current = AssignmentRecord::query()->find($id);

            throw $current === null
                ? AssignmentNotFound::withId($assignment->id())
                : VersionConflict::on('La asignación', $assignment->version(), $current->version);
        }
    }

    /** @return array<string, string|CarbonImmutable|null> lo que puede cambiar después del alta */
    private function columns(Assignment $assignment): array
    {
        $details = $assignment->details();
        $cancelledAt = $assignment->cancelledAt();

        return [
            'collaborator_id' => $details->collaboratorId->toString(),
            'scope' => $details->scope,
            'vehicle_location' => $details->vehicleLocation->value,
            'status' => $assignment->status()->value,
            'sent_on' => $details->sentOn->toString(),
            'expected_back_on' => $details->expectedBackOn?->toString(),
            'finished_on' => $assignment->finishedOn()?->toString(),
            'agreed_cost' => $details->agreedCost?->toDecimal(),
            'notes' => $details->notes,
            // La base guarda en UTC, como la aplicación.
            'cancelled_at' => $cancelledAt === null ? null : CarbonImmutable::instance($cancelledAt)->utc(),
            'cancellation_reason' => $assignment->cancellationReason(),
        ];
    }

    private function toDomain(AssignmentRecord $record): Assignment
    {
        return Assignment::restore(
            AssignmentId::fromString($record->id),
            WorkOrderId::fromString($record->work_order_id),
            new AssignmentDetails(
                collaboratorId: CollaboratorId::fromString($record->collaborator_id),
                scope: $record->scope,
                vehicleLocation: VehicleLocation::from($record->vehicle_location),
                sentOn: CalendarDate::fromString($record->sent_on),
                expectedBackOn: $record->expected_back_on === null ? null : CalendarDate::fromString($record->expected_back_on),
                agreedCost: $record->agreed_cost === null ? null : Money::fromDecimal($record->agreed_cost),
                notes: $record->notes,
            ),
            AssignmentStatus::from($record->status),
            $record->finished_on === null ? null : CalendarDate::fromString($record->finished_on),
            $record->cancelled_at?->toDateTimeImmutable(),
            $record->cancellation_reason,
            $record->version,
        );
    }
}
