<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use DateTimeImmutable;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Text;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Parte de una orden que se le manda a un colaborador. Mientras está
 * abierta y el trabajo se hace en el taller del maestro, el carro está con
 * él. Termina cuando el carro regresa (o el maestro acaba aquí); si no se
 * hizo, se cancela con motivo. Terminada o cancelada ya no cambia.
 */
final class Assignment
{
    public const CANCELLATION_REASON_MAX = 255;

    private function __construct(
        private readonly AssignmentId $id,
        private readonly WorkOrderId $workOrderId,
        private AssignmentDetails $details,
        private AssignmentStatus $status,
        private ?CalendarDate $finishedOn,
        private ?DateTimeImmutable $cancelledAt,
        private ?string $cancellationReason,
        private readonly int $version,
    ) {}

    public static function send(AssignmentId $id, WorkOrderId $workOrderId, AssignmentDetails $details, CalendarDate $today): self
    {
        AssignmentDetails::checkSentOn($details->sentOn, $today);

        return new self($id, $workOrderId, $details, AssignmentStatus::Open, null, null, null, 1);
    }

    /** Reconstruye una asignación guardada; no vuelve a validar. */
    public static function restore(
        AssignmentId $id,
        WorkOrderId $workOrderId,
        AssignmentDetails $details,
        AssignmentStatus $status,
        ?CalendarDate $finishedOn,
        ?DateTimeImmutable $cancelledAt,
        ?string $cancellationReason,
        int $version,
    ): self {
        return new self($id, $workOrderId, $details, $status, $finishedOn, $cancelledAt, $cancellationReason, $version);
    }

    public static function parseCancellationReason(?string $value): string
    {
        return Text::optional($value, self::CANCELLATION_REASON_MAX, 'el motivo')
            ?? throw InvalidValue::because('Escribe por qué se cancela.');
    }

    /** El día que regresó el carro o acabó el maestro: desde que se mandó y hasta hoy. */
    public function checkFinishedOn(CalendarDate $finishedOn, CalendarDate $today): void
    {
        if ($today->isBefore($finishedOn)) {
            throw InvalidValue::because('La fecha en que terminó no puede ser futura.');
        }

        if ($finishedOn->isBefore($this->details->sentOn)) {
            throw InvalidValue::because('No puede ser antes de la fecha en que se mandó.');
        }
    }

    public function revise(AssignmentDetails $details, CalendarDate $today): void
    {
        $this->ensureOpen();
        AssignmentDetails::checkSentOn($details->sentOn, $today);

        $this->details = $details;
    }

    public function finish(CalendarDate $finishedOn, CalendarDate $today): void
    {
        $this->ensureOpen();
        $this->checkFinishedOn($finishedOn, $today);

        $this->status = AssignmentStatus::Done;
        $this->finishedOn = $finishedOn;
    }

    public function cancel(string $reason, DateTimeImmutable $at): void
    {
        $this->ensureOpen();

        $this->cancellationReason = self::parseCancellationReason($reason);
        $this->cancelledAt = $at;
        $this->status = AssignmentStatus::Cancelled;
    }

    public function ensureOpen(): void
    {
        if ($this->status !== AssignmentStatus::Open) {
            throw AssignmentConflict::closed($this->status);
        }
    }

    public function ensureVersion(int $expected): void
    {
        if ($expected !== $this->version) {
            throw VersionConflict::on('La asignación', $expected, $this->version);
        }
    }

    /** El carro está en el taller del maestro. */
    public function hasVehicle(): bool
    {
        return $this->status === AssignmentStatus::Open && $this->details->vehicleLocation === VehicleLocation::Collaborator;
    }

    public function id(): AssignmentId
    {
        return $this->id;
    }

    public function workOrderId(): WorkOrderId
    {
        return $this->workOrderId;
    }

    public function details(): AssignmentDetails
    {
        return $this->details;
    }

    public function status(): AssignmentStatus
    {
        return $this->status;
    }

    public function finishedOn(): ?CalendarDate
    {
        return $this->finishedOn;
    }

    public function cancelledAt(): ?DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function cancellationReason(): ?string
    {
        return $this->cancellationReason;
    }

    public function version(): int
    {
        return $this->version;
    }
}
