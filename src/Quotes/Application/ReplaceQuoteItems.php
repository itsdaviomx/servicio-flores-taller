<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Shared\Application\FieldParser;

/** Reemplaza todas las partidas de la versión que se editó y recalcula totales. */
final readonly class ReplaceQuoteItems
{
    public function __construct(
        private QuoteRepository $quotes,
        private QuoteItemsParser $parser,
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

        $quote->replaceItems($items);
        $this->quotes->save($quote);
    }
}
