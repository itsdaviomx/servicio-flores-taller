<?php

declare(strict_types=1);

use Tests\Support\FakeOpenWorkOrders;
use Tests\Support\Ids;
use Tests\Support\InMemoryCustomerRepository;
use Tests\Support\InMemoryVehicleRepository;
use Tests\Support\MemoryAuditTrail;
use Tests\Support\RecordingTransactionRunner;
use Tests\Support\SequentialIdGenerator;
use Workshop\Customers\Application\DeleteVehicle;
use Workshop\Customers\Application\PatchVehicle;
use Workshop\Customers\Application\PutVehicle;
use Workshop\Customers\Application\RegisterVehicle;
use Workshop\Customers\Application\VehicleInput;
use Workshop\Customers\Domain\Customer;
use Workshop\Customers\Domain\CustomerDetails;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\Plate;
use Workshop\Customers\Domain\RecordWasDeleted;
use Workshop\Customers\Domain\Vehicle;
use Workshop\Customers\Domain\VehicleConflict;
use Workshop\Customers\Domain\VehicleDetails;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleNotFound;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;

beforeEach(function () {
    $this->customers = new InMemoryCustomerRepository;
    $this->vehicles = new InMemoryVehicleRepository;

    foreach ([Ids::JUAN => 'Juan', Ids::ANA => 'Ana'] as $id => $name) {
        $this->customers->save(Customer::register(CustomerId::fromString($id), new CustomerDetails($name)));
    }

    $this->vehicles->save(Vehicle::register(
        VehicleId::fromString(Ids::VERSA),
        CustomerId::fromString(Ids::JUAN),
        new VehicleDetails('Nissan', 'Versa', 2019, plate: Plate::fromString('TNM1234')),
    ));
});

describe('RegisterVehicle', function () {
    it('da de alta el vehículo de un cliente activo', function () {
        $register = new RegisterVehicle($this->vehicles, $this->customers, new SequentialIdGenerator(Ids::JETTA));

        $id = $register->handle(new VehicleInput(customerId: Ids::ANA, make: 'Volkswagen', model: 'Jetta', plate: 'puc-12-34'));

        $vehicle = $this->vehicles->stored(Ids::JETTA);

        expect($id->toString())->toBe(Ids::JETTA)
            ->and($vehicle?->ownerId()->toString())->toBe(Ids::ANA)
            ->and($vehicle?->details()->plate?->toString())->toBe('PUC1234');
    });

    it('no acepta un dueño que no existe o fue dado de baja', function (string $owner) {
        $this->customers->delete(CustomerId::fromString(Ids::ANA));
        $register = new RegisterVehicle($this->vehicles, $this->customers, new SequentialIdGenerator(Ids::JETTA));

        $errors = validationErrors(fn () => $register->handle(new VehicleInput(customerId: $owner, make: 'VW', model: 'Jetta')));

        expect($errors)->toBe(['customerId' => ['El cliente no existe o fue dado de baja.']])
            ->and($this->vehicles->count())->toBe(1);
    })->with(['no existe' => Ids::MISSING, 'dado de baja' => Ids::ANA]);

    it('reporta juntos el dueño faltante y los demás errores', function () {
        $register = new RegisterVehicle($this->vehicles, $this->customers, new SequentialIdGenerator(Ids::JETTA));

        $errors = validationErrors(fn () => $register->handle(new VehicleInput(make: 'VW', model: '', plate: 'X1', vin: 'corto')));

        expect($errors)->toBe([
            'customerId' => ['Falta el cliente.'],
            'model' => ['Falta el modelo.'],
            'plate' => ['Las placas llevan de 5 a 10 letras y números.'],
            'vin' => ['El número de serie (VIN) tiene 17 caracteres, sin I, O ni Q.'],
        ]);
    });
});

describe('PatchVehicle', function () {
    it('cambia solo lo enviado', function () {
        (new PatchVehicle($this->vehicles, $this->customers))->handle(VehicleId::fromString(Ids::VERSA), [
            'color' => 'Rojo',
            'year' => null,
        ]);

        $details = $this->vehicles->stored(Ids::VERSA)?->details();

        expect($details?->color)->toBe('Rojo')
            ->and($details?->year)->toBeNull()
            ->and($details?->model)->toBe('Versa')
            ->and($details?->plate?->toString())->toBe('TNM1234');
    });

    it('transfiere el vehículo a otro cliente', function () {
        (new PatchVehicle($this->vehicles, $this->customers))->handle(VehicleId::fromString(Ids::VERSA), ['customerId' => Ids::ANA]);

        expect($this->vehicles->stored(Ids::VERSA)?->ownerId()->toString())->toBe(Ids::ANA);
    });

    it('no transfiere a un cliente que no existe', function () {
        $patch = new PatchVehicle($this->vehicles, $this->customers);

        expect(validationErrors(fn () => $patch->handle(VehicleId::fromString(Ids::VERSA), ['customerId' => Ids::MISSING])))
            ->toHaveKey('customerId')
            ->and($this->vehicles->stored(Ids::VERSA)?->ownerId()->toString())->toBe(Ids::JUAN);
    });

    it('rechaza un año que no es entero', function (mixed $year) {
        $patch = new PatchVehicle($this->vehicles, $this->customers);

        expect(validationErrors(fn () => $patch->handle(VehicleId::fromString(Ids::VERSA), ['year' => $year])))
            ->toBe(['year' => ['Debe ser un número entero o null.']]);
    })->with(['2019', 2019.5, true]);

    it('avisa si el vehículo no existe', function () {
        (new PatchVehicle($this->vehicles, $this->customers))->handle(VehicleId::fromString(Ids::MISSING), ['color' => 'Rojo']);
    })->throws(VehicleNotFound::class);
});

describe('PutVehicle', function () {
    it('crea si no existe y reemplaza si existe, incluido el dueño', function () {
        $put = new PutVehicle($this->vehicles, $this->customers);

        $created = $put->handle(VehicleId::fromString(Ids::JETTA), new VehicleInput(customerId: Ids::JUAN, make: 'VW', model: 'Jetta'));
        $replaced = $put->handle(VehicleId::fromString(Ids::VERSA), new VehicleInput(customerId: Ids::ANA, make: 'Nissan', model: 'Versa'));

        $versa = $this->vehicles->stored(Ids::VERSA);

        expect($created)->toBeTrue()
            ->and($replaced)->toBeFalse()
            ->and($versa?->ownerId()->toString())->toBe(Ids::ANA)
            ->and($versa?->details()->plate)->toBeNull();
    });

    it('no revive el ID de un vehículo dado de baja', function () {
        $this->vehicles->delete(VehicleId::fromString(Ids::VERSA));

        expect(fn () => (new PutVehicle($this->vehicles, $this->customers))->handle(
            VehicleId::fromString(Ids::VERSA),
            new VehicleInput(customerId: Ids::JUAN, make: 'Nissan', model: 'Versa'),
        ))->toThrow(fn (RecordWasDeleted $error) => expect($error->errorCode())->toBe('VEHICLE_DELETED'));
    });
});

describe('DeleteVehicle', function () {
    it('da de baja el vehículo y lo anota en la bitácora con su descripción', function () {
        $audit = new MemoryAuditTrail;

        (new DeleteVehicle($this->vehicles, new FakeOpenWorkOrders, new RecordingTransactionRunner, $audit))->handle(VehicleId::fromString(Ids::VERSA));

        expect($this->vehicles->wasDeleted(VehicleId::fromString(Ids::VERSA)))->toBeTrue()
            ->and($this->vehicles->count())->toBe(0)
            ->and($audit->only()->entity)->toBe(AuditEntity::Vehicle)
            ->and($audit->only()->action)->toBe(AuditAction::Deleted)
            ->and($audit->only()->subject)->toStartWith('Nissan Versa 2019 · ');
    });

    it('con órdenes abiertas responde 409 y no lo da de baja', function (int $open, string $message) {
        $transaction = new RecordingTransactionRunner;
        $audit = new MemoryAuditTrail;
        $delete = new DeleteVehicle($this->vehicles, new FakeOpenWorkOrders(vehicles: [Ids::VERSA => $open]), $transaction, $audit);

        try {
            $delete->handle(VehicleId::fromString(Ids::VERSA));
        } catch (VehicleConflict $conflict) {
            expect($conflict->errorCode())->toBe('VEHICLE_HAS_OPEN_WORK_ORDERS')
                ->and($conflict->getMessage())->toBe($message)
                ->and($transaction->runs)->toBe(0)
                ->and($audit->entries)->toBe([])
                ->and($this->vehicles->wasDeleted(VehicleId::fromString(Ids::VERSA)))->toBeFalse();

            return;
        }

        throw new LogicException('Se esperaba VehicleConflict.');
    })->with([
        'una' => [1, 'Tiene 1 orden abierta: entrégala o cancélala antes de dar de baja el vehículo.'],
        'varias' => [2, 'Tiene 2 órdenes abiertas: entrégalas o cancélalas antes de dar de baja el vehículo.'],
    ]);

    it('avisa si el vehículo no existe', function () {
        (new DeleteVehicle($this->vehicles, new FakeOpenWorkOrders, new RecordingTransactionRunner, new MemoryAuditTrail))->handle(VehicleId::fromString(Ids::MISSING));
    })->throws(VehicleNotFound::class);
});
