<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Shared\Application\AuditAction;
use Workshop\Shared\Application\AuditChange;
use Workshop\Shared\Application\AuditTrail;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\TransactionRunner;

/** Reemplaza todas las partidas de la versión que se editó y recalcula totales. */
final readonly class ReplaceQuoteItems
{
    public function __construct(
        private QuoteRepository $quotes,
        private QuoteItemsParser $parser,
        private TransactionRunner $transaction,
        private AuditTrail $audit,
    ) {}

    /** @param  list<QuoteItemInput>  $inputs */
    public function handle(QuoteId $id, int $expectedVersion, array $inputs): void
    {
        $quote = $this->quotes->find($id) ?? throw QuoteNotFound::withId($id);
        $quote->ensureVersion($expectedVersion);
        $quote->ensureChangesAllowed();

        $fields = new FieldParser;
        $items = $this->parser->parse($inputs, $fields, $quote->serviceIds());

        if ($items !== null) {
            // El descuento no se toca aquí: si ya no cabe, el error va en las partidas.
            QuoteItemsParser::checkTotals($fields, $items, $quote->terms()->discount, 'items');
        }

        $fields->throwIfInvalid();
        assert($items !== null);

        $before = QuoteAudit::snapshot($quote);
        $quote->replaceItems($items);
        $diff = AuditChange::between($before, QuoteAudit::snapshot($quote));

        $this->transaction->run(function () use ($quote, $diff): void {
            $this->quotes->save($quote);

            // Las mismas partidas de nuevo no dejan renglón.
            if ($diff !== []) {
                $this->audit->record(QuoteAudit::entry($quote, AuditAction::Updated, $diff));
            }
        });
    }
}
