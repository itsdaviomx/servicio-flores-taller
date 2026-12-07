<?php

declare(strict_types=1);

use Tests\Support\Ids;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\DecisionChannel;
use Workshop\Quotes\Domain\DecisionEvidence;
use Workshop\Quotes\Domain\DecisionOutcome;
use Workshop\Quotes\Domain\Quote;
use Workshop\Quotes\Domain\QuoteConflict;
use Workshop\Quotes\Domain\QuoteDecision;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteItem;
use Workshop\Quotes\Domain\QuoteNumber;
use Workshop\Quotes\Domain\QuoteStatus;
use Workshop\Quotes\Domain\QuoteTerms;
use Workshop\Quotes\Domain\QuoteTotals;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\Shared\Domain\Quantity;
use Workshop\Shared\Domain\VersionConflict;

function item(string $price, string $quantity = '1', string $description = 'Pintura de cofre', ?string $service = null): QuoteItem
{
    return new QuoteItem(
        $service === null ? null : ServiceId::fromString($service),
        $description,
        Quantity::fromDecimal($quantity),
        Money::fromDecimal($price),
    );
}

function terms(string $discount = '0', string $issuedOn = '2026-12-04', ?string $validUntil = null): QuoteTerms
{
    return new QuoteTerms(
        CalendarDate::fromString($issuedOn),
        $validUntil === null ? null : CalendarDate::fromString($validUntil),
        Money::fromDecimal($discount),
    );
}

/** @param  list<QuoteItem>  $items */
function draftQuote(array $items = [], ?QuoteTerms $terms = null): Quote
{
    return Quote::draft(
        QuoteId::fromString(Ids::QUOTE),
        QuoteNumber::forSequence(2026, 1),
        CustomerId::fromString(Ids::JUAN),
        VehicleId::fromString(Ids::VERSA),
        $terms ?? terms(),
        $items,
    );
}

/** @param  list<QuoteItem>  $items */
function quoteIn(QuoteStatus $status, array $items = [], ?QuoteTerms $terms = null): Quote
{
    return Quote::restore(
        QuoteId::fromString(Ids::QUOTE),
        QuoteNumber::forSequence(2026, 1),
        CustomerId::fromString(Ids::JUAN),
        VehicleId::fromString(Ids::VERSA),
        $status,
        $terms ?? terms(),
        $items,
        3,
    );
}

describe('partidas', function () {
    it('calculan su importe: precio × cantidad, redondeado al centavo', function (string $price, string $quantity, string $amount) {
        expect(item($price, $quantity)->amount->toDecimal())->toBe($amount);
    })->with([
        ['1250.00', '1', '1250.00'],
        ['850.00', '2', '1700.00'],
        ['333.33', '1.5', '500.00'],
        ['0.00', '3', '0.00'],
    ]);

    it('sin cantidad cuentan 1 y exigen descripción y precio', function () {
        expect(QuoteItem::quantity(null)->toDecimal())->toBe('1.00')
            ->and(QuoteItem::quantity(' ')->toDecimal())->toBe('1.00')
            ->and(fn () => QuoteItem::description('  '))->toThrow(InvalidValue::class, 'Falta la descripción.')
            ->and(fn () => QuoteItem::unitPrice(''))->toThrow(InvalidValue::class, 'Falta el precio.');
    });

    it('rechazan precios negativos y importes que no caben en la columna', function () {
        expect(fn () => item('-1'))->toThrow(InvalidValue::class, 'El precio no puede ser negativo.')
            ->and(fn () => item('99999999.99', '2'))->toThrow(InvalidValue::class, 'El importe (precio × cantidad) supera 99999999.99.')
            ->and(fn () => QuoteItem::unitPrice('100000000.00'))->toThrow(InvalidValue::class, 'El precio admite hasta 99999999.99.');
    });

    it('se comparan por servicio, descripción, cantidad y precio', function () {
        expect(item('100', '1')->equals(item('100.00', '1.00')))->toBeTrue()
            ->and(item('100')->equals(item('100', service: Ids::PULIDO)))->toBeFalse()
            ->and(item('100')->equals(item('100', '2')))->toBeFalse()
            ->and(item('100')->equals(item('100', description: 'Otra')))->toBeFalse();
    });
});

describe('condiciones', function () {
    it('la vigencia no puede ser anterior a la fecha', function () {
        expect(fn () => terms(issuedOn: '2026-12-04', validUntil: '2026-12-03'))
            ->toThrow(InvalidValue::class, 'La vigencia no puede ser anterior a la fecha de la cotización.')
            ->and(terms(issuedOn: '2026-12-04', validUntil: '2026-12-04')->validUntil?->toString())->toBe('2026-12-04');
    });

    it('el descuento es un monto no negativo; sin descuento, 0', function () {
        expect(QuoteTerms::discount(null)->toDecimal())->toBe('0.00')
            ->and(fn () => QuoteTerms::discount('-1'))->toThrow(InvalidValue::class, 'El descuento no puede ser negativo.');
    });
});

describe('totales', function () {
    it('el subtotal suma las partidas y el total resta el descuento', function () {
        $quote = draftQuote([item('1250.00'), item('850.00', '2')], terms(discount: '200'));

        expect($quote->totals()->subtotal->toDecimal())->toBe('2950.00')
            ->and($quote->totals()->discount->toDecimal())->toBe('200.00')
            ->and($quote->totals()->total->toDecimal())->toBe('2750.00');
    });

    it('el descuento no puede rebasar el subtotal', function () {
        expect(fn () => draftQuote([item('100')], terms(discount: '100.01')))
            ->toThrow(InvalidValue::class, 'El descuento (100.01) no puede ser mayor que el subtotal (100.00).');
    });

    it('la suma de las partidas debe caber en la columna', function () {
        expect(fn () => QuoteTotals::subtotalOf([item('99999999.99'), item('0.01')]))
            ->toThrow(InvalidValue::class, 'La suma de las partidas supera 99999999.99.');
    });
});

describe('ciclo de la cotización', function () {
    it('nace como borrador en la versión 1, con su folio', function () {
        $quote = draftQuote();

        expect($quote->status())->toBe(QuoteStatus::Draft)
            ->and($quote->version())->toBe(1)
            ->and($quote->number()->toString())->toBe('COT-2026-0001');
    });

    it('admite hasta 100 partidas', function () {
        expect(fn () => draftQuote(array_fill(0, 101, item('1'))))
            ->toThrow(InvalidValue::class, 'Una cotización admite hasta 100 partidas.');
    });

    it('cambia condiciones y partidas recalculando los totales', function () {
        $quote = draftQuote([item('1000')]);
        $quote->replaceItems([item('500'), item('250')]);
        $quote->changeTerms(terms(discount: '50'));

        expect($quote->totals()->total->toDecimal())->toBe('700.00');
    });

    it('enviada todavía se puede cambiar; aceptada, rechazada o vencida, no', function (QuoteStatus $status, bool $changes) {
        $quote = quoteIn($status, [item('100')]);

        $change = fn () => $quote->replaceItems([item('200')]);

        $changes ? expect($change)->not->toThrow(QuoteConflict::class) : expect($change)->toThrow(QuoteConflict::class);
    })->with([
        'borrador' => [QuoteStatus::Draft, true],
        'enviada' => [QuoteStatus::Sent, true],
        'aceptada' => [QuoteStatus::Accepted, false],
        'rechazada' => [QuoteStatus::Rejected, false],
        'vencida' => [QuoteStatus::Expired, false],
    ]);

    it('dice en qué estado está cuando ya no se puede cambiar', function () {
        expect(fn () => quoteIn(QuoteStatus::Accepted)->changeTerms(terms()))
            ->toThrow(QuoteConflict::class, 'La cotización ya está aceptada; no se puede cambiar.');
    });

    it('solo un borrador se da de baja', function () {
        expect(fn () => quoteIn(QuoteStatus::Draft)->ensureDeletable())->not->toThrow(QuoteConflict::class)
            ->and(fn () => quoteIn(QuoteStatus::Sent)->ensureDeletable())
            ->toThrow(QuoteConflict::class, 'Solo se dan de baja los borradores; esta cotización ya está enviada.');
    });

    it('rechaza una versión vieja', function () {
        expect(fn () => quoteIn(QuoteStatus::Draft)->ensureVersion(2))
            ->toThrow(VersionConflict::class, 'La cotización cambió mientras lo editabas (tenías la versión 2; ahora es la 3). Vuelve a cargar la versión actual.');
    });

    it('reconoce el mismo contenido de un alta repetida', function () {
        $quote = draftQuote([item('100', service: Ids::PULIDO)], terms(discount: '10'));
        $vehicle = VehicleId::fromString(Ids::VERSA);

        expect($quote->matches($vehicle, terms(discount: '10.00'), [item('100.00', service: Ids::PULIDO)]))->toBeTrue()
            ->and($quote->matches($vehicle, terms(discount: '10'), [item('100')]))->toBeFalse()
            ->and($quote->matches($vehicle, terms(discount: '10'), []))->toBeFalse()
            ->and($quote->matches(VehicleId::fromString(Ids::JETTA), terms(discount: '10'), [item('100', service: Ids::PULIDO)]))->toBeFalse();
    });

    it('lista los servicios que referencian sus partidas', function () {
        $quote = draftQuote([item('1', service: Ids::PULIDO), item('2'), item('3', service: Ids::COFRE)]);

        expect(array_map(fn (ServiceId $id): string => $id->toString(), $quote->serviceIds()))->toBe([Ids::PULIDO, Ids::COFRE]);
    });
});

describe('decisión del cliente', function () {
    beforeEach(function () {
        $this->at = new DateTimeImmutable('2026-12-05 10:30:00');
        $this->today = CalendarDate::fromString('2026-12-05');
    });

    it('al aceptar queda la evidencia de la versión que vio', function (QuoteStatus $status) {
        $quote = quoteIn($status, [item('100')]);
        $quote->decide(DecisionOutcome::Accepted, DecisionChannel::InPerson, null, $this->at, $this->today);

        expect($quote->status())->toBe(QuoteStatus::Accepted)
            ->and($quote->newDecision())->toEqual(new QuoteDecision(DecisionOutcome::Accepted, DecisionChannel::InPerson, null, 3, $this->at));
    })->with([QuoteStatus::Draft, QuoteStatus::Sent]);

    it('al rechazar guarda el motivo; sin partidas también se puede rechazar', function () {
        $quote = quoteIn(QuoteStatus::Sent);
        $quote->decide(DecisionOutcome::Rejected, DecisionChannel::InPerson, 'Le pareció caro', $this->at, $this->today);

        expect($quote->status())->toBe(QuoteStatus::Rejected)
            ->and($quote->newDecision()?->reason)->toBe('Le pareció caro');
    });

    it('no acepta una cotización sin partidas', function () {
        expect(fn () => quoteIn(QuoteStatus::Draft)->decide(DecisionOutcome::Accepted, DecisionChannel::InPerson, null, $this->at, $this->today))
            ->toThrow(QuoteConflict::class, 'Una cotización sin partidas no se puede aceptar.');
    });

    it('la decisión es definitiva y una vencida ya no se decide', function (QuoteStatus $status, string $code) {
        try {
            quoteIn($status, [item('100')])->decide(DecisionOutcome::Rejected, DecisionChannel::InPerson, null, $this->at, $this->today);
        } catch (QuoteConflict $conflict) {
            expect($conflict->errorCode())->toBe($code);

            return;
        }

        throw new LogicException('Se esperaba QuoteConflict.');
    })->with([
        [QuoteStatus::Accepted, 'QUOTE_ALREADY_DECIDED'],
        [QuoteStatus::Rejected, 'QUOTE_ALREADY_DECIDED'],
        [QuoteStatus::Expired, 'QUOTE_LOCKED'],
    ]);

    it('se decide hasta el último día de su vigencia, inclusive', function () {
        $quote = quoteIn(QuoteStatus::Sent, [item('100')], terms(validUntil: '2026-12-05'));
        $quote->decide(DecisionOutcome::Accepted, DecisionChannel::Portal, null, $this->at, $this->today);

        expect($quote->status())->toBe(QuoteStatus::Accepted);
    });

    it('pasada la vigencia ya no se acepta ni se rechaza, aunque siga como enviada', function (QuoteStatus $status, DecisionOutcome $outcome) {
        $quote = quoteIn($status, [item('100')], terms(validUntil: '2026-12-04'));

        try {
            $quote->decide($outcome, DecisionChannel::Portal, null, $this->at, $this->today);
        } catch (QuoteConflict $conflict) {
            expect($conflict->errorCode())->toBe('QUOTE_LOCKED')
                ->and($conflict->getMessage())->toBe('La cotización venció el 04/12/2026; ya no se puede aceptar ni rechazar.')
                ->and($quote->status())->toBe($status)
                ->and($quote->newDecision())->toBeNull();

            return;
        }

        throw new LogicException('Se esperaba QuoteConflict.');
    })->with([QuoteStatus::Draft, QuoteStatus::Sent])->with([DecisionOutcome::Accepted, DecisionOutcome::Rejected]);

    it('con la vigencia extendida se vuelve a poder decidir', function () {
        $quote = quoteIn(QuoteStatus::Sent, [item('100')], terms(validUntil: '2026-12-04'));
        $quote->changeTerms(terms(validUntil: '2026-12-19'));
        $quote->decide(DecisionOutcome::Accepted, DecisionChannel::InPerson, null, $this->at, $this->today);

        expect($quote->status())->toBe(QuoteStatus::Accepted);
    });

    it('una cotización ya decidida no cambia', function () {
        $quote = quoteIn(QuoteStatus::Draft, [item('100')]);
        $quote->decide(DecisionOutcome::Accepted, DecisionChannel::InPerson, null, $this->at, $this->today);

        expect(fn () => $quote->replaceItems([item('1')]))->toThrow(QuoteConflict::class, 'La cotización ya está aceptada; no se puede cambiar.');
    });

    it('el motivo es solo del rechazo y admite hasta 255 caracteres', function () {
        expect(QuoteDecision::reason('  '))->toBeNull()
            ->and(QuoteDecision::reason(' Lo hará en otro lado '))->toBe('Lo hará en otro lado')
            ->and(fn () => QuoteDecision::reason(str_repeat('a', 256)))->toThrow(InvalidValue::class, 'El motivo admite hasta 255 caracteres.')
            ->and(fn () => new QuoteDecision(DecisionOutcome::Accepted, DecisionChannel::InPerson, 'Sí', 1, $this->at))
            ->toThrow(InvalidValue::class, 'El motivo solo se indica al rechazar.');
    });

    it('lee la decisión enviada', function () {
        expect(DecisionOutcome::fromInput(' rejected '))->toBe(DecisionOutcome::Rejected)
            ->and(fn () => DecisionOutcome::fromInput(null))->toThrow(InvalidValue::class, 'Falta la decisión: usa accepted o rejected.')
            ->and(fn () => DecisionOutcome::fromInput('aceptada'))->toThrow(InvalidValue::class, 'Usa accepted o rejected.');
    });
});

describe('envío al cliente', function () {
    beforeEach(function () {
        $this->at = new DateTimeImmutable('2026-12-05 10:30:00');
        $this->today = CalendarDate::fromString('2026-12-05');
    });

    it('un borrador pasa a enviada y anota cuándo', function () {
        $quote = quoteIn(QuoteStatus::Draft, [item('100')]);

        expect($quote->send($this->at))->toBeTrue()
            ->and($quote->status())->toBe(QuoteStatus::Sent)
            ->and($quote->sentNow())->toBe($this->at);
    });

    it('en cualquier otro estado no cambia nada', function (QuoteStatus $status) {
        $quote = quoteIn($status, [item('100')]);

        expect($quote->send($this->at))->toBeFalse()
            ->and($quote->status())->toBe($status)
            ->and($quote->sentNow())->toBeNull();
    })->with([QuoteStatus::Sent, QuoteStatus::Accepted, QuoteStatus::Rejected, QuoteStatus::Expired]);

    it('no manda un borrador vacío', function () {
        expect(fn () => quoteIn(QuoteStatus::Draft)->send($this->at))
            ->toThrow(QuoteConflict::class, 'Agrega al menos una partida antes de mandarle la cotización al cliente.');
    });

    it('la decisión desde el portal guarda la IP y el navegador, recortados a sus columnas', function () {
        $quote = quoteIn(QuoteStatus::Sent, [item('100')]);
        $evidence = new DecisionEvidence(' 203.0.113.7 ', str_repeat('M', 300));
        $quote->decide(DecisionOutcome::Accepted, DecisionChannel::Portal, null, $this->at, $this->today, $evidence);

        expect($quote->newDecision()?->evidence?->ip)->toBe('203.0.113.7')
            ->and(mb_strlen((string) $quote->newDecision()?->evidence?->userAgent))->toBe(255)
            ->and((new DecisionEvidence('', null))->ip)->toBeNull();
    });
});
