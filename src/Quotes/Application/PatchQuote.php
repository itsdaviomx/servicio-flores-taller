<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Shared\Application\FieldParser;

/** Cambia fechas, descuento o notas de la versión que se editó (If-Match). */
final readonly class PatchQuote
{
    public function __construct(private QuoteRepository $quotes) {}

    /** @param  array<string, mixed>  $changes */
    public function handle(QuoteId $id, int $expectedVersion, array $changes): void
    {
        $quote = $this->quotes->find($id) ?? throw QuoteNotFound::withId($id);
        $quote->ensureVersion($expectedVersion);
        $quote->ensureChangesAllowed();

        $fields = new FieldParser;
        $input = QuoteTermsInput::fromTerms($quote->terms())->withChanges($changes);
        $terms = $input->parse($fields);
        $discount = $terms->discount ?? $input->validDiscount();

        if ($discount !== null) {
            QuoteItemsParser::checkTotals($fields, $quote->items(), $discount, 'discount');
        }

        $fields->throwIfInvalid();
        assert($terms !== null);

        $quote->changeTerms($terms);
        $this->quotes->save($quote);
    }
}
