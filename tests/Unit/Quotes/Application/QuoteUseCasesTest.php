<?php

declare(strict_types=1);

use Tests\Support\FakeQuoteReferences;
use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\InMemoryQuoteNumbers;
use Tests\Support\InMemoryQuoteRepository;
use Tests\Support\MemoryAuditTrail;
use Tests\Support\RecordingTransactionRunner;
use Tests\Support\SequentialIdGenerator;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Application\DecideQuote;
use Workshop\Quotes\Application\DecisionInput;
use Workshop\Quotes\Application\DeleteQuote;
use Workshop\Quotes\Application\PatchQuote;
use Workshop\Quotes\Application\PutQuote;
use Workshop\Quotes\Application\QuoteInput;
use Workshop\Quotes\Application\QuoteItemInput;
use Workshop\Quotes\Application\QuoteItemsParser;
use Workshop\Quotes\Application\QuoteTermsInput;
use Workshop\Quotes\Application\RegisterQuote;
use Workshop\Quotes\Application\ReplaceQuoteItems;
use Workshop\Quotes\Domain\DecisionChannel;
use Workshop\Quotes\Domain\DecisionOutcome;
use Workshop\Quotes\Domain\Quote;
use Workshop\Quotes\Domain\QuoteConflict;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteStatus;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditEntity;
use Workshop\Shared\Domain\VersionConflict;

/** @param  list<QuoteItemInput>  $items */
function quoteInput(?string $vehicleId = Ids::VERSA, array $items = [], QuoteTermsInput $terms = new QuoteTermsInput): QuoteInput
{
    return new QuoteInput($vehicleId, $terms, $items);
}

function line(?string $price = '1000.00', ?string $quantity = null, ?string $description = 'Pintura de cofre', ?string $service = null): QuoteItemInput
{
    return new QuoteItemInput($service, $description, $quantity, $price);
}

beforeEach(function () {
    $this->quotes = new InMemoryQuoteRepository;
    $this->references = new FakeQuoteReferences(
        owners: [Ids::VERSA => Ids::JUAN, Ids::JETTA => Ids::ANA],
        services: [Ids::PULIDO, Ids::COFRE],
    );
    $this->transaction = new RecordingTransactionRunner;
    $this->audit = new MemoryAuditTrail;
    $this->put = new PutQuote(
        $this->quotes,
        $this->references,
        new QuoteItemsParser($this->references),
        new InMemoryQuoteNumbers,
        new FixedClock('2026-12-04'),
        $this->transaction,
        $this->audit,
    );
    $this->id = QuoteId::fromString(Ids::QUOTE);
});

describe('PutQuote', function () {
    it('crea un borrador con folio, el dueño del vehículo y la fecha de hoy', function () {
        $created = $this->put->handle($this->id, quoteInput(items: [
            line('1250.00', service: Ids::PULIDO),
            line('850', '2', 'Reparación de defensa'),
        ]));

        $quote = $this->quotes->stored(Ids::QUOTE);

        expect($created)->toBeTrue()
            ->and($quote?->number()->toString())->toBe('COT-2026-0001')
            ->and($quote?->status())->toBe(QuoteStatus::Draft)
            ->and($quote?->customerId()->toString())->toBe(Ids::JUAN)
            ->and($quote?->terms()->issuedOn->toString())->toBe('2026-12-04')
            ->and($quote?->totals()->subtotal->toDecimal())->toBe('2950.00')
            ->and($quote?->items()[0]->serviceId?->toString())->toBe(Ids::PULIDO)
            ->and($this->transaction->runs)->toBe(1);
    });

    it('numera consecutivo', function () {
        $this->put->handle($this->id, quoteInput());
        $this->put->handle(QuoteId::fromString(Ids::OTHER_QUOTE), quoteInput(Ids::JETTA));

        expect($this->quotes->stored(Ids::OTHER_QUOTE)?->number()->toString())->toBe('COT-2026-0002')
            ->and($this->quotes->stored(Ids::OTHER_QUOTE)?->customerId()->toString())->toBe(Ids::ANA);
    });

    it('repetido con el mismo contenido no cambia nada', function () {
        $input = quoteInput(items: [line('1250', service: Ids::PULIDO)], terms: new QuoteTermsInput(discount: '50'));
        $this->put->handle($this->id, $input);

        expect($this->put->handle($this->id, $input))->toBeFalse()
            ->and($this->quotes->stored(Ids::QUOTE)?->number()->toString())->toBe('COT-2026-0001')
            ->and($this->transaction->runs)->toBe(1);
    });

    it('repetido otro día sin fecha conserva la fecha original', function () {
        $this->put->handle($this->id, quoteInput());

        $tomorrow = new PutQuote(
            $this->quotes,
            $this->references,
            new QuoteItemsParser($this->references),
            new InMemoryQuoteNumbers,
            new FixedClock('2026-12-05'),
            $this->transaction,
            $this->audit,
        );

        expect($tomorrow->handle($this->id, quoteInput()))->toBeFalse();
    });

    it('repetido con otro contenido responde 409 en lugar de reemplazar', function () {
        $this->put->handle($this->id, quoteInput(items: [line('1000')]));

        expect(fn () => $this->put->handle($this->id, quoteInput(items: [line('1200')])))
            ->toThrow(QuoteConflict::class, 'La cotización '.Ids::QUOTE.' ya existe con otros datos. Para cambiarla usa PATCH o PUT /items con If-Match.');
    });

    it('no revive el ID de una cotización dada de baja', function () {
        $this->put->handle($this->id, quoteInput());
        (new DeleteQuote($this->quotes, $this->transaction, $this->audit))->handle($this->id, 1);

        expect(fn () => $this->put->handle($this->id, quoteInput()))->toThrow(QuoteConflict::class);
    });

    it('reporta todos los errores juntos, con la posición de cada partida', function () {
        $errors = validationErrors(fn () => $this->put->handle($this->id, quoteInput(
            vehicleId: null,
            items: [
                line('100'),
                line(price: null, description: ' '),
                line('abc', quantity: '0', service: Ids::MISSING),
            ],
            terms: new QuoteTermsInput(issuedOn: '04/12/2026', validUntil: '2026-13-01', notes: str_repeat('a', 2001)),
        )));

        expect($errors)->toBe([
            'vehicleId' => ['Falta el vehículo.'],
            'issuedOn' => ['"04/12/2026" no es una fecha válida: usa AAAA-MM-DD.'],
            'validUntil' => ['"2026-13-01" no es una fecha válida: usa AAAA-MM-DD.'],
            'notes' => ['Máximo 2000 caracteres en las notas.'],
            'items.1.description' => ['Falta la descripción.'],
            'items.1.unitPrice' => ['Falta el precio.'],
            'items.2.serviceId' => ['El servicio no existe o fue dado de baja.'],
            'items.2.quantity' => ['"0" no es una cantidad válida: debe ser mayor que 0, con hasta 2 decimales.'],
            'items.2.unitPrice' => ['"abc" no es un importe válido: usa hasta 10 enteros y 2 decimales.'],
        ])->and($this->quotes->count())->toBe(0);
    });

    it('exige un vehículo vigente', function () {
        $errors = validationErrors(fn () => $this->put->handle($this->id, quoteInput(Ids::AVEO)));

        expect($errors)->toBe(['vehicleId' => ['El vehículo no existe o fue dado de baja.']]);
    });

    it('marca el descuento que rebasa el subtotal y la vigencia anterior a la fecha', function () {
        $errors = validationErrors(fn () => $this->put->handle($this->id, quoteInput(
            items: [line('100')],
            terms: new QuoteTermsInput(issuedOn: '2026-12-04', validUntil: '2026-12-01', discount: '150'),
        )));

        expect($errors)->toBe([
            'validUntil' => ['La vigencia no puede ser anterior a la fecha de la cotización.'],
            'discount' => ['El descuento (150.00) no puede ser mayor que el subtotal (100.00).'],
        ]);
    });

    it('acepta hasta 100 partidas', function () {
        $errors = validationErrors(fn () => $this->put->handle($this->id, quoteInput(items: array_fill(0, 101, line()))));

        expect($errors)->toBe(['items' => ['Una cotización admite hasta 100 partidas.']]);
    });
});

it('RegisterQuote crea con un ID del servidor', function () {
    $register = new RegisterQuote($this->put, new SequentialIdGenerator(Ids::OTHER_QUOTE));

    expect($register->handle(quoteInput())->toString())->toBe(Ids::OTHER_QUOTE)
        ->and($this->quotes->stored(Ids::OTHER_QUOTE))->not->toBeNull();
});

describe('cambios con versión', function () {
    beforeEach(function () {
        $this->put->handle($this->id, quoteInput(
            items: [line('1000', service: Ids::PULIDO), line('500')],
            terms: new QuoteTermsInput(validUntil: '2026-12-19', discount: '100', notes: 'Incluye pulido'),
        ));
        $this->patch = new PatchQuote($this->quotes, new QuoteItemsParser($this->references), $this->transaction, $this->audit);
        $this->replace = new ReplaceQuoteItems($this->quotes, new QuoteItemsParser($this->references), $this->transaction, $this->audit);
    });

    it('PatchQuote cambia solo lo enviado, recalcula y sube la versión', function () {
        $this->patch->handle($this->id, 1, ['discount' => '250', 'notes' => null]);

        $quote = $this->quotes->stored(Ids::QUOTE);

        expect($quote?->version())->toBe(2)
            ->and($quote?->terms()->discount->toDecimal())->toBe('250.00')
            ->and($quote?->terms()->notes)->toBeNull()
            ->and($quote?->terms()->validUntil?->toString())->toBe('2026-12-19')
            ->and($quote?->totals()->total->toDecimal())->toBe('1250.00');
    });

    it('PatchQuote rechaza una versión vieja antes de validar', function () {
        $this->patch->handle($this->id, 1, ['notes' => 'Primera']);

        expect(fn () => $this->patch->handle($this->id, 1, ['discount' => 'mucho']))
            ->toThrow(VersionConflict::class, 'La cotización cambió mientras lo editabas (tenías la versión 1; ahora es la 2). Vuelve a cargar la versión actual.');
    });

    it('PatchQuote valida el resultado: fecha obligatoria, vigencia y descuento', function () {
        $errors = validationErrors(fn () => $this->patch->handle($this->id, 1, [
            'issuedOn' => null,
            'discount' => '1500.01',
        ]));

        expect($errors)->toBe([
            'issuedOn' => ['Falta la fecha.'],
            'discount' => ['El descuento (1500.01) no puede ser mayor que el subtotal (1500.00).'],
        ])->and($this->quotes->stored(Ids::QUOTE)?->version())->toBe(1);
    });

    it('PatchQuote no cambia una cotización aceptada', function () {
        $this->quotes->put(Quote::restore(
            $this->id,
            $this->quotes->stored(Ids::QUOTE)->number(),
            $this->quotes->stored(Ids::QUOTE)->customerId(),
            VehicleId::fromString(Ids::VERSA),
            QuoteStatus::Accepted,
            $this->quotes->stored(Ids::QUOTE)->terms(),
            $this->quotes->stored(Ids::QUOTE)->items(),
            1,
        ));

        expect(fn () => $this->patch->handle($this->id, 1, ['notes' => 'Otra']))->toThrow(QuoteConflict::class);
    });

    it('PatchQuote cambia condiciones y partidas juntas, validando solo el resultado', function () {
        // Por separado no cabría: con 50 de subtotal, el descuento actual (100) es mayor.
        $this->patch->handle($this->id, 1, ['discount' => '20'], [line('50', description: 'Pulido de faros')]);

        $quote = $this->quotes->stored(Ids::QUOTE);

        expect($quote?->version())->toBe(2)
            ->and(count($quote?->items() ?? []))->toBe(1)
            ->and($quote?->terms()->notes)->toBe('Incluye pulido')
            ->and($quote?->totals()->total->toDecimal())->toBe('30.00');
    });

    it('PatchQuote reporta juntos los errores de condiciones y partidas', function () {
        $errors = validationErrors(fn () => $this->patch->handle($this->id, 1, ['issuedOn' => 'mañana'], [
            line(null),
            line('10', service: Ids::OTHER_QUOTE),
        ]));

        expect($errors)->toBe([
            'issuedOn' => ['"mañana" no es una fecha válida: usa AAAA-MM-DD.'],
            'items.0.unitPrice' => ['Falta el precio.'],
            'items.1.serviceId' => ['El servicio no existe o fue dado de baja.'],
        ])->and($this->quotes->stored(Ids::QUOTE)?->version())->toBe(1);
    });

    it('PatchQuote avisa en las partidas si el descuento sin cambios ya no cabe', function () {
        $errors = validationErrors(fn () => $this->patch->handle($this->id, 1, ['notes' => 'Otra'], [line('50')]));

        expect($errors)->toBe(['items' => ['El descuento (100.00) no puede ser mayor que el subtotal (50.00).']]);
    });

    it('ReplaceQuoteItems reemplaza todas las partidas y recalcula', function () {
        $this->replace->handle($this->id, 1, [line('300', '3', 'Pulido de faros'), line('200', service: Ids::COFRE)]);

        $quote = $this->quotes->stored(Ids::QUOTE);

        expect($quote?->version())->toBe(2)
            ->and(count($quote?->items() ?? []))->toBe(2)
            ->and($quote?->totals()->subtotal->toDecimal())->toBe('1100.00')
            ->and($quote?->totals()->total->toDecimal())->toBe('1000.00');
    });

    it('ReplaceQuoteItems conserva la referencia a un servicio que hoy ya no existe', function () {
        $this->references->services = [];

        $this->replace->handle($this->id, 1, [line('1100', service: Ids::PULIDO)]);

        expect($this->quotes->stored(Ids::QUOTE)?->serviceIds()[0]->toString())->toBe(Ids::PULIDO);
    });

    it('ReplaceQuoteItems avisa en las partidas si el descuento ya no cabe', function () {
        $errors = validationErrors(fn () => $this->replace->handle($this->id, 1, [line('50')]));

        expect($errors)->toBe(['items' => ['El descuento (100.00) no puede ser mayor que el subtotal (50.00).']]);
    });

    it('DeleteQuote da de baja el borrador en la versión vista', function () {
        expect(fn () => (new DeleteQuote($this->quotes, $this->transaction, $this->audit))->handle($this->id, 7))->toThrow(VersionConflict::class);

        (new DeleteQuote($this->quotes, $this->transaction, $this->audit))->handle($this->id, 1);

        expect($this->quotes->wasDeleted($this->id))->toBeTrue()
            ->and(fn () => (new DeleteQuote($this->quotes, $this->transaction, $this->audit))->handle($this->id, 1))
            ->toThrow(QuoteNotFound::class, 'No existe la cotización '.Ids::QUOTE.'.');
    });
});

describe('DecideQuote', function () {
    beforeEach(function () {
        $this->put->handle($this->id, quoteInput(items: [line('1000')]));
        $this->decide = new DecideQuote($this->quotes, new FixedClock('2026-12-05', '10:30:00'), $this->transaction, $this->audit);
    });

    it('registra la aceptación en persona sobre la versión vista', function () {
        $this->decide->handle($this->id, 1, new DecisionInput('accepted'), DecisionChannel::InPerson);

        $decisions = $this->quotes->decisions(Ids::QUOTE);

        expect($this->quotes->stored(Ids::QUOTE)?->status())->toBe(QuoteStatus::Accepted)
            ->and($this->quotes->stored(Ids::QUOTE)?->version())->toBe(2)
            ->and($decisions)->toHaveCount(1)
            ->and($decisions[0]->outcome)->toBe(DecisionOutcome::Accepted)
            ->and($decisions[0]->quoteVersion)->toBe(1)
            ->and($decisions[0]->decidedAt->format(DATE_ATOM))->toBe('2026-12-05T10:30:00-06:00');
    });

    it('rechaza con motivo', function () {
        $this->decide->handle($this->id, 1, new DecisionInput('rejected', ' Le pareció caro '), DecisionChannel::InPerson);

        expect($this->quotes->decisions(Ids::QUOTE)[0]->reason)->toBe('Le pareció caro');
    });

    it('revisa versión y estado antes de validar', function () {
        expect(fn () => $this->decide->handle($this->id, 7, new DecisionInput, DecisionChannel::InPerson))
            ->toThrow(VersionConflict::class);

        $this->decide->handle($this->id, 1, new DecisionInput('rejected'), DecisionChannel::InPerson);

        expect(fn () => $this->decide->handle($this->id, 2, new DecisionInput, DecisionChannel::InPerson))
            ->toThrow(QuoteConflict::class, 'La cotización ya está rechazada; esa decisión es definitiva.');
    });

    it('pasada la vigencia responde QUOTE_LOCKED antes de validar, sin guardar nada', function () {
        (new PatchQuote($this->quotes, new QuoteItemsParser($this->references), $this->transaction, $this->audit))
            ->handle($this->id, 1, ['validUntil' => '2026-12-04']);

        expect(fn () => $this->decide->handle($this->id, 2, new DecisionInput, DecisionChannel::Portal))
            ->toThrow(QuoteConflict::class, 'La cotización venció el 04/12/2026; ya no se puede aceptar ni rechazar.')
            ->and($this->quotes->stored(Ids::QUOTE)?->status())->toBe(QuoteStatus::Draft)
            ->and($this->quotes->decisions(Ids::QUOTE))->toBe([]);
    });

    it('el último día de la vigencia todavía se acepta', function () {
        (new PatchQuote($this->quotes, new QuoteItemsParser($this->references), $this->transaction, $this->audit))
            ->handle($this->id, 1, ['validUntil' => '2026-12-05']);
        $this->decide->handle($this->id, 2, new DecisionInput('accepted'), DecisionChannel::Portal);

        expect($this->quotes->stored(Ids::QUOTE)?->status())->toBe(QuoteStatus::Accepted);
    });

    it('valida la decisión y el motivo', function (DecisionInput $input, array $expected) {
        expect(validationErrors(fn () => $this->decide->handle($this->id, 1, $input, DecisionChannel::InPerson)))->toBe($expected)
            ->and($this->quotes->stored(Ids::QUOTE)?->status())->toBe(QuoteStatus::Draft);
    })->with([
        'sin decisión' => [new DecisionInput, ['decision' => ['Falta la decisión: usa accepted o rejected.']]],
        'desconocida' => [new DecisionInput('maybe', str_repeat('x', 256)), [
            'decision' => ['Usa accepted o rejected.'],
            'reason' => ['El motivo admite hasta 255 caracteres.'],
        ]],
        'motivo al aceptar' => [new DecisionInput('accepted', 'Le urge'), ['reason' => ['El motivo solo se indica al rechazar.']]],
    ]);
});

describe('bitácora de cotizaciones', function () {
    beforeEach(function () {
        $this->put->handle($this->id, quoteInput(
            items: [line('1000', quantity: '2'), line('500', description: 'Pulido')],
            terms: new QuoteTermsInput(discount: '100'),
        ));
        $this->patch = new PatchQuote($this->quotes, new QuoteItemsParser($this->references), $this->transaction, $this->audit);
    });

    it('anota el alta con partidas, descuento y total, con el folio como nombre', function () {
        $entry = $this->audit->only();

        expect($entry->entity)->toBe(AuditEntity::Quote)
            ->and($entry->action)->toBe(AuditAction::Created)
            ->and($entry->subject)->toBe('COT-2026-0001')
            ->and($entry->quoteId)->toBe(Ids::QUOTE)
            ->and($entry->workOrderId)->toBeNull()
            ->and(MemoryAuditTrail::changes($entry))->toBe([
                'items' => [null, "2 × Pintura de cofre: \$2,000.00\n1 × Pulido: \$500.00"],
                'discount' => [null, '100.00'],
                'total' => [null, '2400.00'],
            ]);
    });

    it('anota los cambios de precio, pero no los de condiciones o notas', function () {
        $this->patch->handle($this->id, 1, ['notes' => 'Incluye pulido']);
        $this->patch->handle($this->id, 2, ['discount' => '0']);

        expect($this->audit->entries)->toHaveCount(2)
            ->and($this->audit->entries[1]->action)->toBe(AuditAction::Updated)
            ->and(MemoryAuditTrail::changes($this->audit->entries[1]))->toBe([
                'discount' => ['100.00', '0.00'],
                'total' => ['2400.00', '2500.00'],
            ]);
    });

    it('anota la decisión con el canal y el total que se aceptó o rechazó', function () {
        $decide = new DecideQuote($this->quotes, new FixedClock('2026-12-05', '10:30:00'), $this->transaction, $this->audit);
        $decide->handle($this->id, 1, new DecisionInput('rejected', 'Le pareció caro'), DecisionChannel::Portal);

        expect($this->audit->entries[1]->action)->toBe(AuditAction::Rejected)
            ->and(MemoryAuditTrail::changes($this->audit->entries[1]))->toBe([
                'channel' => [null, 'portal'],
                'total' => [null, '2400.00'],
                'reason' => [null, 'Le pareció caro'],
            ]);
    });

    it('anota la baja con lo que tenía', function () {
        (new DeleteQuote($this->quotes, $this->transaction, $this->audit))->handle($this->id, 1);

        expect($this->audit->entries[1]->action)->toBe(AuditAction::Deleted)
            ->and($this->audit->entries[1]->subject)->toBe('COT-2026-0001')
            ->and(MemoryAuditTrail::changes($this->audit->entries[1])['total'])->toBe(['2400.00', null]);
    });
});
