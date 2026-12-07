<?php

declare(strict_types=1);

use Tests\Support\FakeOpenWorkOrders;
use Tests\Support\Ids;
use Tests\Support\InMemoryCustomerRepository;
use Tests\Support\InMemoryVehicleRepository;
use Tests\Support\MemoryAuditTrail;
use Tests\Support\RecordingTransactionRunner;
use Tests\Support\SequentialIdGenerator;
use Workshop\Customers\Application\CustomerInput;
use Workshop\Customers\Application\DeleteCustomer;
use Workshop\Customers\Application\PatchCustomer;
use Workshop\Customers\Application\PutCustomer;
use Workshop\Customers\Application\RegisterCustomer;
use Workshop\Customers\Domain\Customer;
use Workshop\Customers\Domain\CustomerConflict;
use Workshop\Customers\Domain\CustomerDetails;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\CustomerNotFound;
use Workshop\Customers\Domain\RecordWasDeleted;
use Workshop\Customers\Domain\Vehicle;
use Workshop\Customers\Domain\VehicleDetails;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Application\AuditEntry;
use Workshop\Shared\Domain\PhoneNumber;

beforeEach(function () {
    $this->customers = new InMemoryCustomerRepository;
    $this->vehicles = new InMemoryVehicleRepository;

    $this->customers->save(Customer::register(
        CustomerId::fromString(Ids::JUAN),
        new CustomerDetails('Juan Pérez', phone: PhoneNumber::fromString('2221234567'), notes: 'Paga en efectivo'),
    ));
});

describe('RegisterCustomer', function () {
    it('da de alta al cliente con el ID generado y los datos normalizados', function () {
        $register = new RegisterCustomer($this->customers, new SequentialIdGenerator(Ids::ANA));

        $id = $register->handle(new CustomerInput(
            name: ' Ana López ',
            phone: '(222) 111-2233',
            email: 'Ana@Example.com',
            taxId: 'lopa800101ab1',
            cfdiUse: 'g03',
        ));

        $details = $this->customers->stored(Ids::ANA)?->details();

        expect($id->toString())->toBe(Ids::ANA)
            ->and($details?->name)->toBe('Ana López')
            ->and($details?->phone?->toString())->toBe('2221112233')
            ->and($details?->email?->toString())->toBe('ana@example.com')
            ->and($details?->taxProfile->taxId?->toString())->toBe('LOPA800101AB1')
            ->and($details?->taxProfile->cfdiUse)->toBe('G03');
    });

    it('reporta todos los campos inválidos juntos y no guarda nada', function () {
        $register = new RegisterCustomer($this->customers, new SequentialIdGenerator(Ids::ANA));

        $errors = validationErrors(fn () => $register->handle(new CustomerInput(
            name: '  ',
            phone: '123',
            taxId: 'XX',
            taxZip: '7258',
        )));

        expect(array_keys($errors))->toBe(['name', 'phone', 'taxId', 'taxZip'])
            ->and($errors['name'])->toBe(['Falta el nombre.'])
            ->and($this->customers->count())->toBe(1);
    });
});

describe('PutCustomer', function () {
    it('crea con el ID del cliente de la API si no existe', function () {
        $created = (new PutCustomer($this->customers))->handle(CustomerId::fromString(Ids::ANA), new CustomerInput(name: 'Ana'));

        expect($created)->toBeTrue()
            ->and($this->customers->stored(Ids::ANA)?->details()->name)->toBe('Ana');
    });

    it('reemplaza la representación completa si ya existe: lo omitido queda vacío', function () {
        $created = (new PutCustomer($this->customers))->handle(CustomerId::fromString(Ids::JUAN), new CustomerInput(name: 'Juan P.'));

        $details = $this->customers->stored(Ids::JUAN)?->details();

        expect($created)->toBeFalse()
            ->and($details?->name)->toBe('Juan P.')
            ->and($details?->phone)->toBeNull()
            ->and($details?->notes)->toBeNull();
    });

    it('es idempotente: repetir la petición deja el mismo resultado', function () {
        $put = new PutCustomer($this->customers);
        $input = new CustomerInput(name: 'Ana', phone: '2221112233');

        $put->handle(CustomerId::fromString(Ids::ANA), $input);
        $first = $this->customers->stored(Ids::ANA)?->details();
        $put->handle(CustomerId::fromString(Ids::ANA), $input);

        expect($this->customers->stored(Ids::ANA)?->details())->toEqual($first)
            ->and($this->customers->count())->toBe(2);
    });

    it('no revive el ID de un cliente dado de baja', function () {
        $this->customers->delete(CustomerId::fromString(Ids::JUAN));

        expect(fn () => (new PutCustomer($this->customers))->handle(CustomerId::fromString(Ids::JUAN), new CustomerInput(name: 'Juan')))
            ->toThrow(fn (RecordWasDeleted $error) => expect($error->errorCode())->toBe('CUSTOMER_DELETED'));
    });
});

describe('PatchCustomer', function () {
    it('aplica JSON Merge Patch: ausente se conserva, null borra', function () {
        (new PatchCustomer($this->customers))->handle(CustomerId::fromString(Ids::JUAN), [
            'email' => 'juan@example.com',
            'notes' => null,
        ]);

        $details = $this->customers->stored(Ids::JUAN)?->details();

        expect($details?->name)->toBe('Juan Pérez')
            ->and($details?->phone?->toString())->toBe('2221234567')
            ->and($details?->email?->toString())->toBe('juan@example.com')
            ->and($details?->notes)->toBeNull();
    });

    it('valida el resultado completo con las reglas del alta', function () {
        $patch = new PatchCustomer($this->customers);

        $errors = validationErrors(fn () => $patch->handle(CustomerId::fromString(Ids::JUAN), ['name' => null, 'phone' => '12']));

        expect(array_keys($errors))->toBe(['name', 'phone'])
            ->and($this->customers->stored(Ids::JUAN)?->details()->name)->toBe('Juan Pérez');
    });

    it('rechaza campos desconocidos y tipos que no son texto', function (array $changes, string $field) {
        $patch = new PatchCustomer($this->customers);

        expect(validationErrors(fn () => $patch->handle(CustomerId::fromString(Ids::JUAN), $changes)))->toHaveKey($field);
    })->with([
        'campo desconocido' => [['nickname' => 'Juanito'], 'nickname'],
        'número en lugar de texto' => [['phone' => 2221234567], 'phone'],
    ]);

    it('avisa si el cliente no existe', function () {
        (new PatchCustomer($this->customers))->handle(CustomerId::fromString(Ids::ANA), ['name' => 'Ana']);
    })->throws(CustomerNotFound::class);
});

describe('DeleteCustomer', function () {
    it('da de baja al cliente y a sus vehículos en una sola transacción', function () {
        $this->customers->save(Customer::register(CustomerId::fromString(Ids::ANA), new CustomerDetails('Ana')));
        $vehicleOf = fn (string $owner, string $id) => $this->vehicles->save(Vehicle::register(
            VehicleId::fromString($id),
            CustomerId::fromString($owner),
            new VehicleDetails('Nissan', 'Versa'),
        ));
        $vehicleOf(Ids::JUAN, Ids::VERSA);
        $vehicleOf(Ids::JUAN, Ids::JETTA);
        $vehicleOf(Ids::ANA, Ids::AVEO);
        $transaction = new RecordingTransactionRunner;
        $audit = new MemoryAuditTrail;

        (new DeleteCustomer($this->customers, $this->vehicles, new FakeOpenWorkOrders, $transaction, $audit))->handle(CustomerId::fromString(Ids::JUAN));

        expect($transaction->runs)->toBe(1)
            ->and($audit->only())->toEqual(new AuditEntry(AuditEntity::Customer, Ids::JUAN, AuditAction::Deleted, subject: 'Juan Pérez'))
            ->and($this->customers->wasDeleted(CustomerId::fromString(Ids::JUAN)))->toBeTrue()
            ->and($this->vehicles->count())->toBe(1)
            ->and($this->vehicles->stored(Ids::AVEO))->not->toBeNull();
    });

    it('con órdenes abiertas responde 409 y no da de baja nada', function (int $open, string $message) {
        $this->vehicles->save(Vehicle::register(VehicleId::fromString(Ids::VERSA), CustomerId::fromString(Ids::JUAN), new VehicleDetails('Nissan', 'Versa')));
        $transaction = new RecordingTransactionRunner;
        $audit = new MemoryAuditTrail;
        $delete = new DeleteCustomer($this->customers, $this->vehicles, new FakeOpenWorkOrders(customers: [Ids::JUAN => $open]), $transaction, $audit);

        try {
            $delete->handle(CustomerId::fromString(Ids::JUAN));
        } catch (CustomerConflict $conflict) {
            expect($conflict->errorCode())->toBe('CUSTOMER_HAS_OPEN_WORK_ORDERS')
                ->and($conflict->getMessage())->toBe($message)
                ->and($transaction->runs)->toBe(0)
                ->and($audit->entries)->toBe([])
                ->and($this->customers->wasDeleted(CustomerId::fromString(Ids::JUAN)))->toBeFalse()
                ->and($this->vehicles->stored(Ids::VERSA))->not->toBeNull();

            return;
        }

        throw new LogicException('Se esperaba CustomerConflict.');
    })->with([
        'una' => [1, 'Tiene 1 orden abierta (suya o de uno de sus vehículos): entrégala o cancélala antes de dar de baja al cliente.'],
        'varias' => [2, 'Tiene 2 órdenes abiertas (suyas o de sus vehículos): entrégalas o cancélalas antes de dar de baja al cliente.'],
    ]);

    it('avisa si el cliente no existe, sin abrir transacción', function () {
        $transaction = new RecordingTransactionRunner;

        expect(fn () => (new DeleteCustomer($this->customers, $this->vehicles, new FakeOpenWorkOrders, $transaction, new MemoryAuditTrail))->handle(CustomerId::fromString(Ids::ANA)))
            ->toThrow(CustomerNotFound::class)
            ->and($transaction->runs)->toBe(0);
    });
});
