<?php

declare(strict_types=1);

use Tests\Support\FakeAssignableOrders;
use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\InMemoryAssignmentRepository;
use Tests\Support\InMemoryCollaboratorRepository;
use Tests\Support\MemoryAuditTrail;
use Tests\Support\RecordingTransactionRunner;
use Tests\Support\SequentialIdGenerator;
use Workshop\Collaborators\Application\AssignmentAudit;
use Workshop\Collaborators\Application\AssignmentGuards;
use Workshop\Collaborators\Application\AssignmentInput;
use Workshop\Collaborators\Application\AssignWork;
use Workshop\Collaborators\Application\CancelAssignment;
use Workshop\Collaborators\Application\CollaboratorInput;
use Workshop\Collaborators\Application\DeleteCollaborator;
use Workshop\Collaborators\Application\FinishAssignment;
use Workshop\Collaborators\Application\PatchAssignment;
use Workshop\Collaborators\Application\PatchCollaborator;
use Workshop\Collaborators\Application\RegisterCollaborator;
use Workshop\Collaborators\Domain\AssignmentConflict;
use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentStatus;
use Workshop\Collaborators\Domain\CollaboratorConflict;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\CollaboratorNotFound;
use Workshop\Collaborators\Domain\Specialty;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Domain\VersionConflict;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

function painter(string $name = 'Pedro Ramírez', bool $active = true): CollaboratorInput
{
    return new CollaboratorInput(contactName: $name, workshopName: 'Pinturas Ramírez', specialty: 'paint', phone: '222 555 0101', active: $active);
}

function sendOut(?string $collaborator = Ids::PAINTER, string $location = 'collaborator', ?string $sentOn = null): AssignmentInput
{
    return new AssignmentInput(
        collaboratorId: $collaborator,
        scope: 'Pintar cofre',
        vehicleLocation: $location,
        sentOn: $sentOn,
        expectedBackOn: '2026-12-09',
        agreedCost: '2500',
    );
}

beforeEach(function () {
    $this->collaborators = new InMemoryCollaboratorRepository;
    $this->assignments = new InMemoryAssignmentRepository;
    $this->orders = (new FakeAssignableOrders)
        ->add(Ids::ORDER, 'ORD-2026-0001')
        ->add(Ids::OTHER_ORDER, 'ORD-2026-0002', closedAs: 'Entregada');
    $this->clock = new FixedClock('2026-12-05', '11:00:00');
    $guards = new AssignmentGuards($this->collaborators, $this->assignments);

    (new RegisterCollaborator($this->collaborators, new SequentialIdGenerator(Ids::PAINTER, Ids::UPHOLSTERER)))->handle(painter());
    (new RegisterCollaborator($this->collaborators, new SequentialIdGenerator(Ids::UPHOLSTERER)))->handle(
        new CollaboratorInput(contactName: 'Luis Gómez', specialty: 'upholstery', active: false),
    );

    $this->audit = new MemoryAuditTrail;
    $transaction = new RecordingTransactionRunner;
    $audit = new AssignmentAudit($this->collaborators, $this->audit);
    $this->assign = new AssignWork($this->orders, $this->assignments, $guards, new SequentialIdGenerator(Ids::ASSIGNMENT, Ids::OTHER_ASSIGNMENT), $this->clock, $transaction, $audit);
    $this->patch = new PatchAssignment($this->assignments, $this->orders, $guards, $this->clock, $transaction, $audit);
    $this->finish = new FinishAssignment($this->assignments, $this->clock);
    $this->cancel = new CancelAssignment($this->assignments, $this->clock, $transaction, $audit);
    $this->order = WorkOrderId::fromString(Ids::ORDER);
    $this->id = AssignmentId::fromString(Ids::ASSIGNMENT);
});

describe('Colaboradores', function () {
    it('da de alta con los datos validados y el teléfono normalizado', function () {
        $painter = $this->collaborators->stored(Ids::PAINTER);

        expect($painter?->details()->specialty)->toBe(Specialty::Paint)
            ->and($painter?->details()->phone?->toString())->toBe('2225550101')
            ->and($painter?->isActive())->toBeTrue()
            ->and($this->collaborators->stored(Ids::UPHOLSTERER)?->isActive())->toBeFalse();
    });

    it('reporta todos los errores del alta juntos', function () {
        $register = new RegisterCollaborator($this->collaborators, new SequentialIdGenerator(Ids::MISSING));

        expect(validationErrors(fn () => $register->handle(new CollaboratorInput(phone: '123', mapsUrl: 'javascript:alert(1)'))))->toBe([
            'contactName' => ['Falta el nombre del maestro.'],
            'specialty' => ['Falta la especialidad.'],
            'phone' => ['El teléfono debe tener 10 dígitos.'],
            'mapsUrl' => ['El link del mapa debe empezar con https://, como el que copia Google Maps.'],
        ]);
    });

    it('corrige con Merge Patch y lo desactiva', function () {
        (new PatchCollaborator($this->collaborators))->handle(CollaboratorId::fromString(Ids::PAINTER), ['workshopName' => null, 'active' => false]);
        $painter = $this->collaborators->stored(Ids::PAINTER);

        expect($painter?->details()->workshopName)->toBeNull()
            ->and($painter?->details()->contactName)->toBe('Pedro Ramírez')
            ->and($painter?->isActive())->toBeFalse()
            ->and(validationErrors(fn () => (new PatchCollaborator($this->collaborators))->handle(CollaboratorId::fromString(Ids::PAINTER), ['active' => null])))
            ->toBe(['active' => ['Debe ser true o false.']]);
    });

    it('no da de baja a quien tiene trabajos abiertos', function () {
        $delete = new DeleteCollaborator($this->collaborators, $this->assignments);
        $this->assign->handle($this->order, sendOut());

        expect(fn () => $delete->handle(CollaboratorId::fromString(Ids::PAINTER)))
            ->toThrow(CollaboratorConflict::class, 'Tiene 1 trabajo abierto: termínalo o cancélalo antes de darlo de baja, o márcalo como inactivo.');

        $this->finish->handle($this->id, 1, null);
        $delete->handle(CollaboratorId::fromString(Ids::PAINTER));

        expect($this->collaborators->isDeleted(Ids::PAINTER))->toBeTrue()
            ->and(fn () => $delete->handle(CollaboratorId::fromString(Ids::PAINTER)))->toThrow(CollaboratorNotFound::class);
    });
});

describe('AssignWork', function () {
    it('manda el trabajo hoy si no trae fecha', function () {
        $id = $this->assign->handle($this->order, sendOut());
        $assignment = $this->assignments->stored(Ids::ASSIGNMENT);

        expect($id->toString())->toBe(Ids::ASSIGNMENT)
            ->and($assignment?->details()->sentOn->toString())->toBe('2026-12-05')
            ->and($assignment?->details()->agreedCost?->toDecimal())->toBe('2500.00')
            ->and($assignment?->hasVehicle())->toBeTrue();
    });

    it('pide una orden que exista y siga en el taller', function () {
        expect(fn () => $this->assign->handle(WorkOrderId::fromString(Ids::MISSING), sendOut()))->toThrow(WorkOrderNotFound::class)
            ->and(fn () => $this->assign->handle(WorkOrderId::fromString(Ids::OTHER_ORDER), sendOut()))
            ->toThrow(AssignmentConflict::class, 'La orden ORD-2026-0002 ya está entregada; no se le mandan trabajos.');
    });

    it('reporta todos los errores juntos, incluido un colaborador inactivo', function () {
        expect(validationErrors(fn () => $this->assign->handle($this->order, new AssignmentInput(
            collaboratorId: Ids::UPHOLSTERER,
            vehicleLocation: 'fuera',
            sentOn: '2026-12-06',
            expectedBackOn: '2026-12-01',
            agreedCost: '-5',
        ))))->toBe([
            'collaboratorId' => ['Luis Gómez está inactivo: actívalo para mandarle trabajos.'],
            'scope' => ['Escribe qué se le mandó a hacer.'],
            'vehicleLocation' => ['Usa collaborator (el carro sale) o shop (el maestro viene).'],
            'sentOn' => ['La fecha en que se mandó no puede ser futura.'],
            'agreedCost' => ['Lo acordado no puede ser negativo.'],
        ])->and(validationErrors(fn () => $this->assign->handle($this->order, sendOut(Ids::MISSING, sentOn: '2026-12-04'))))->toBe([
            'collaboratorId' => ['Ese colaborador no existe o fue dado de baja.'],
        ])->and(validationErrors(fn () => $this->assign->handle($this->order, new AssignmentInput(
            collaboratorId: Ids::PAINTER, scope: 'Pintar', vehicleLocation: 'shop', sentOn: '2026-12-05', expectedBackOn: '2026-12-01',
        ))))->toBe([
            'expectedBackOn' => ['No puede ser antes de la fecha en que se mandó.'],
        ]);

        expect($this->assignments->count())->toBe(0);
    });

    it('un carro está en un solo taller; un maestro que viene no lo mueve', function () {
        $this->assign->handle($this->order, sendOut());

        expect(fn () => $this->assign->handle($this->order, sendOut()))
            ->toThrow(AssignmentConflict::class, 'El carro de la orden ORD-2026-0001 ya está con Pinturas Ramírez (Pedro Ramírez). Registra que regresó antes de mandarlo a otro taller.');

        $this->assign->handle($this->order, sendOut(location: 'shop'));

        expect($this->assignments->count())->toBe(2);
    });
});

describe('PatchAssignment', function () {
    it('corrige sobre la versión leída y sube la versión', function () {
        $this->assign->handle($this->order, sendOut());
        $this->patch->handle($this->id, 1, ['scope' => 'Pintar cofre y defensa', 'agreedCost' => null]);
        $assignment = $this->assignments->stored(Ids::ASSIGNMENT);

        expect($assignment?->details()->scope)->toBe('Pintar cofre y defensa')
            ->and($assignment?->details()->agreedCost)->toBeNull()
            ->and($assignment?->version())->toBe(2)
            ->and(fn () => $this->patch->handle($this->id, 1, ['scope' => 'Otra cosa']))->toThrow(VersionConflict::class);
    });

    it('cambiar de colaborador pide uno activo; el de siempre puede estar inactivo', function () {
        $this->assign->handle($this->order, sendOut());
        (new PatchCollaborator($this->collaborators))->handle(CollaboratorId::fromString(Ids::PAINTER), ['active' => false]);

        $this->patch->handle($this->id, 1, ['notes' => 'Lleva la pintura']);

        expect(validationErrors(fn () => $this->patch->handle($this->id, 2, ['collaboratorId' => Ids::UPHOLSTERER])))
            ->toBe(['collaboratorId' => ['Luis Gómez está inactivo: actívalo para mandarle trabajos.']]);
    });

    it('no saca el carro si ya está en otro taller', function () {
        $this->assign->handle($this->order, sendOut());
        $this->assign->handle($this->order, sendOut(location: 'shop'));

        expect(fn () => $this->patch->handle(AssignmentId::fromString(Ids::OTHER_ASSIGNMENT), 1, ['vehicleLocation' => 'collaborator']))
            ->toThrow(AssignmentConflict::class);

        $this->patch->handle($this->id, 1, ['expectedBackOn' => '2026-12-10']);
        expect($this->assignments->stored(Ids::ASSIGNMENT)?->details()->expectedBackOn?->toString())->toBe('2026-12-10');
    });

    it('rechaza campos que no existen', function () {
        $this->assign->handle($this->order, sendOut());

        expect(validationErrors(fn () => $this->patch->handle($this->id, 1, ['status' => 'done'])))
            ->toBe(['status' => ['Este campo no se puede cambiar con PATCH.']]);
    });
});

describe('Terminar y cancelar', function () {
    it('termina hoy si no trae fecha y libera el carro', function () {
        $this->assign->handle($this->order, sendOut(sentOn: '2026-12-02'));

        expect(validationErrors(fn () => $this->finish->handle($this->id, 1, '2026-12-01')))
            ->toBe(['finishedOn' => ['No puede ser antes de la fecha en que se mandó.']]);

        $this->finish->handle($this->id, 1, null);
        $assignment = $this->assignments->stored(Ids::ASSIGNMENT);

        expect($assignment?->status())->toBe(AssignmentStatus::Done)
            ->and($assignment?->finishedOn()?->toString())->toBe('2026-12-05')
            ->and($this->assignments->offsiteFor($this->order))->toBeNull()
            ->and(fn () => $this->finish->handle($this->id, 2, null))->toThrow(AssignmentConflict::class, 'Esta asignación ya está terminada; no se puede cambiar.');
    });

    it('cancela con motivo, a la hora del taller', function () {
        $this->assign->handle($this->order, sendOut());

        expect(validationErrors(fn () => $this->cancel->handle($this->id, 1, '')))->toBe(['reason' => ['Escribe por qué se cancela.']]);

        $this->cancel->handle($this->id, 1, 'El maestro no tenía tiempo');
        $assignment = $this->assignments->stored(Ids::ASSIGNMENT);

        expect($assignment?->status())->toBe(AssignmentStatus::Cancelled)
            ->and($assignment?->cancelledAt()?->format('Y-m-d H:i'))->toBe('2026-12-05 11:00')
            ->and(fn () => $this->cancel->handle($this->id, 2, 'Otra vez'))->toThrow(AssignmentConflict::class);
    });

    it('exige la versión que se veía', function () {
        $this->assign->handle($this->order, sendOut());

        expect(fn () => $this->finish->handle($this->id, 3, null))->toThrow(VersionConflict::class)
            ->and(fn () => $this->cancel->handle($this->id, 3, 'x'))->toThrow(VersionConflict::class);
    });
});

describe('bitácora de trabajos con colaboradores', function () {
    beforeEach(function () {
        $this->assign->handle($this->order, sendOut());
    });

    it('anota lo acordado al mandar el trabajo, con el nombre del colaborador', function () {
        $entry = $this->audit->only();

        expect($entry->entity)->toBe(AuditEntity::Assignment)
            ->and($entry->action)->toBe(AuditAction::Created)
            ->and($entry->subject)->toBe('Pinturas Ramírez (Pedro Ramírez)')
            ->and($entry->workOrderId)->toBe(Ids::ORDER)
            ->and(MemoryAuditTrail::changes($entry))->toBe([
                'collaborator' => [null, 'Pinturas Ramírez (Pedro Ramírez)'],
                'scope' => [null, 'Pintar cofre'],
                'agreedCost' => [null, '2500.00'],
            ]);
    });

    it('anota cambios de lo acordado, no de notas o fechas', function () {
        $this->patch->handle($this->id, 1, ['notes' => 'Lleva la pintura', 'expectedBackOn' => '2026-12-10']);
        $this->patch->handle($this->id, 2, ['agreedCost' => '2800']);

        expect($this->audit->entries)->toHaveCount(2)
            ->and($this->audit->entries[1]->action)->toBe(AuditAction::Updated)
            ->and(MemoryAuditTrail::changes($this->audit->entries[1]))->toBe(['agreedCost' => ['2500.00', '2800.00']]);
    });

    it('anota la cancelación con su motivo', function () {
        $this->cancel->handle($this->id, 1, 'Ya no se pinta');

        expect($this->audit->entries[1]->action)->toBe(AuditAction::Cancelled)
            ->and(MemoryAuditTrail::changes($this->audit->entries[1]))->toBe(['reason' => [null, 'Ya no se pinta']]);
    });
});
