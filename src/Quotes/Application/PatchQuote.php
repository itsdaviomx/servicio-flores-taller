<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Shared\Application\FieldParser;

/**
 * Cambia condiciones y, si llegan, todas las partidas de la versión que se
 * editó (If-Match), en un solo guardado: la pantalla de edición manda todo
 * junto y no queda guardado a medias.
 */
final readonly class PatchQuote
{
    public function __construct(
        private QuoteRepository $quotes,
        private QuoteItemsParser $parser,
    ) {}

    /**
     * @param  array<string, mixed>  $changes  condiciones (JSON Merge Patch)
     * @param  list<QuoteItemInput>|null  $itemInputs  la lista completa, o null si no cambia
     */
    public function handle(QuoteId $id, int $expectedVersion, array $changes, ?array $itemInputs = null): void
    {
        $quote = $this->quotes->find($id) ?? throw QuoteNotFound::withId($id);
        $quote->ensureVersion($expectedVersion);
        $quote->ensureChangesAllowed();

        $fields = new FieldParser;
        $input = QuoteTermsInput::fromTerms($quote->terms())->withChanges($changes);
        $terms = $input->parse($fields);
        $items = $itemInputs === null ? $quote->items() : $this->parser->parse($itemInputs, $fields, $quote->serviceIds());
        $discount = $terms->discount ?? $input->validDiscount();

        if ($discount !== null && $items !== null) {
            // Si el descuento no cambió, lo que ya no cabe son las partidas.
            $field = $itemInputs !== null && ! array_key_exists('discount', $changes) ? 'items' : 'discount';
            QuoteItemsParser::checkTotals($fields, $items, $discount, $field);
        }

        $fields->throwIfInvalid();
        assert($terms !== null && $items !== null);

        $quote->revise($terms, $items);
        $this->quotes->save($quote);
    }
}
