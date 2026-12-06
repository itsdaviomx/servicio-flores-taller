<?php

declare(strict_types=1);

use Tests\Support\Ids;
use Workshop\Collaborators\Domain\Assignment;
use Workshop\Collaborators\Domain\AssignmentConflict;
use Workshop\Collaborators\Domain\AssignmentDetails;
use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentStatus;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\VehicleLocation;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;

function paintJob(string $sentOn = '2026-12-03', VehicleLocation $location = VehicleLocation::Collaborator): AssignmentDetails
{
    return new AssignmentDetails(
        CollaboratorId::fromString(Ids::PAINTER),
        'Pintar cofre y salpicadera',
        $location,
        CalendarDate::fromString($sentOn),
        CalendarDate::fromString('2026-12-08'),
        Money::fromDecimal('2500.00'),
    );
}

function sentAssignment(?AssignmentDetails $details = null): Assignment
{
    return Assignment::send(
        AssignmentId::fromString(Ids::ASSIGNMENT),
        WorkOrderId::fromString(Ids::ORDER),
        $details ?? paintJob(),
        CalendarDate::fromString('2026-12-05'),
    );
}

describe('AssignmentDetails', function () {
    it('exige qué se mandó a hacer y valida lo acordado', function () {
        expect(fn () => AssignmentDetails::scope(' '))->toThrow(InvalidValue::class, 'Escribe qué se le mandó a hacer.')
            ->and(AssignmentDetails::agreedCost(' '))->toBeNull()
            ->and(AssignmentDetails::agreedCost('0')?->toDecimal())->toBe('0.00')
            ->and(fn () => AssignmentDetails::agreedCost('-1'))->toThrow(InvalidValue::class, 'Lo acordado no puede ser negativo.')
            ->and(fn () => AssignmentDetails::agreedCost('100000000'))->toThrow(InvalidValue::class, 'Lo acordado admite hasta 99999999.99.');
    });

    it('no espera el regreso antes de que se mande', function () {
        expect(fn () => new AssignmentDetails(
            CollaboratorId::fromString(Ids::PAINTER),
            'Pintar cofre',
            VehicleLocation::Collaborator,
            CalendarDate::fromString('2026-12-05'),
            CalendarDate::fromString('2026-12-04'),
        ))->toThrow(InvalidValue::class, 'No puede ser antes de la fecha en que se mandó.');
    });
});

describe('Assignment', function () {
    it('se manda abierta, en la versión 1, y el carro queda con el maestro', function () {
        $assignment = sentAssignment();

        expect($assignment->status())->toBe(AssignmentStatus::Open)
            ->and($assignment->version())->toBe(1)
            ->and($assignment->hasVehicle())->toBeTrue()
            ->and(sentAssignment(paintJob(location: VehicleLocation::Shop))->hasVehicle())->toBeFalse();
    });

    it('no se manda con fecha futura', function () {
        expect(fn () => sentAssignment(paintJob('2026-12-06')))
            ->toThrow(InvalidValue::class, 'La fecha en que se mandó no puede ser futura.');
    });

    it('termina el día que regresa, entre el envío y hoy', function () {
        $assignment = sentAssignment();
        $today = CalendarDate::fromString('2026-12-05');

        expect(fn () => $assignment->finish(CalendarDate::fromString('2026-12-02'), $today))
            ->toThrow(InvalidValue::class, 'No puede ser antes de la fecha en que se mandó.')
            ->and(fn () => $assignment->finish(CalendarDate::fromString('2026-12-06'), $today))
            ->toThrow(InvalidValue::class, 'La fecha en que terminó no puede ser futura.');

        $assignment->finish(CalendarDate::fromString('2026-12-04'), $today);

        expect($assignment->status())->toBe(AssignmentStatus::Done)
            ->and($assignment->finishedOn()?->toString())->toBe('2026-12-04')
            ->and($assignment->hasVehicle())->toBeFalse();
    });

    it('se cancela con motivo y ya no cambia', function () {
        $assignment = sentAssignment();
        $at = new DateTimeImmutable('2026-12-05 10:00:00');

        expect(fn () => $assignment->cancel('  ', $at))->toThrow(InvalidValue::class, 'Escribe por qué se cancela.');

        $assignment->cancel(' El maestro no tenía tiempo ', $at);

        expect($assignment->status())->toBe(AssignmentStatus::Cancelled)
            ->and($assignment->cancellationReason())->toBe('El maestro no tenía tiempo')
            ->and($assignment->cancelledAt())->toBe($at)
            ->and(fn () => $assignment->revise(paintJob(), CalendarDate::fromString('2026-12-05')))
            ->toThrow(AssignmentConflict::class, 'Esta asignación ya está cancelada; no se puede cambiar.')
            ->and(fn () => $assignment->finish(CalendarDate::fromString('2026-12-05'), CalendarDate::fromString('2026-12-05')))
            ->toThrow(AssignmentConflict::class);
    });

    it('detecta una versión vieja', function () {
        expect(fn () => sentAssignment()->ensureVersion(2))->toThrow(VersionConflict::class);
    });
});
