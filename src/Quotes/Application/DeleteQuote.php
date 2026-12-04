<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Quotes\Domain\QuoteRepository;

/** Baja lógica de un borrador, en la versión que se vio (If-Match). */
final readonly class DeleteQuote
{
    public function __construct(private QuoteRepository $quotes) {}

    public function handle(QuoteId $id, int $expectedVersion): void
    {
        $quote = $this->quotes->find($id) ?? throw QuoteNotFound::withId($id);
        $quote->ensureVersion($expectedVersion);
        $quote->ensureDeletable();

        $this->quotes->delete($quote);
    }
}
