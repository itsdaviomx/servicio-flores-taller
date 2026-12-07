<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\Quote;
use Workshop\Quotes\Domain\QuoteConflict;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\TransactionRunner;
use Workshop\Shared\Domain\InvalidValue;

/**
 * Alta de una cotización (borrador) con el UUID generado en el iPad.
 *
 * Idempotente: repetir el PUT con el mismo contenido devuelve la misma
 * cotización sin cambiarla. Con otro contenido responde 409: los cambios
 * van por PATCH o PUT /items, que exigen If-Match.
 */
final readonly class PutQuote
{
    public function __construct(
        private QuoteRepository $quotes,
        private VehicleOwners $vehicles,
        private QuoteItemsParser $items,
        private QuoteNumbers $numbers,
        private Clock $clock,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    /** @return bool true si se creó; false si ya existía con el mismo contenido */
    public function handle(QuoteId $id, QuoteInput $input): bool
    {
        $existing = $this->quotes->find($id);

        if ($existing === null && $this->quotes->wasDeleted($id)) {
            throw QuoteConflict::deleted($id);
        }

        $fields = new FieldParser;
        $vehicleId = $fields->parse('vehicleId', fn (): VehicleId => VehicleId::fromString(
            $input->vehicleId ?? throw InvalidValue::because('Falta el vehículo.'),
        ));
        // En una repetición, "sin fecha" significa la que se guardó al crearla.
        $terms = $input->terms->parse($fields, $existing?->terms()->issuedOn ?? $this->clock->today());
        $items = $this->items->parse($input->items, $fields, $existing?->serviceIds() ?? []);

        if ($existing !== null) {
            $fields->throwIfInvalid();

            if ($vehicleId !== null && $terms !== null && $items !== null && $existing->matches($vehicleId, $terms, $items)) {
                return false;
            }

            throw QuoteConflict::alreadyExists($id);
        }

        $ownerId = $vehicleId === null ? null : $fields->parse('vehicleId', fn (): CustomerId => $this->vehicles->ownerOf($vehicleId)
            ?? throw InvalidValue::because('El vehículo no existe o fue dado de baja.'));

        $discount = $terms->discount ?? $input->terms->validDiscount();

        if ($discount !== null && $items !== null) {
            QuoteItemsParser::checkTotals($fields, $items, $discount, 'discount');
        }

        $fields->throwIfInvalid();
        assert($vehicleId !== null && $ownerId !== null && $terms !== null && $items !== null);

        $this->transaction->run(function () use ($id, $ownerId, $vehicleId, $terms, $items): void {
            $number = $this->numbers->next($this->clock->today()->year());
            $quote = Quote::draft($id, $number, $ownerId, $vehicleId, $terms, $items);
            $this->quotes->save($quote);
            $this->audit->record(QuoteAudit::entry($quote, AuditAction::Created, AuditChange::initial(QuoteAudit::snapshot($quote))));
        });

        return true;
    }
}
