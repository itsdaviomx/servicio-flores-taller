<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Quotes\Application\QuoteNumbers;
use Workshop\Quotes\Domain\QuoteNumber;

/** Folios consecutivos por año, en memoria. */
final class InMemoryQuoteNumbers implements QuoteNumbers
{
    /** @var array<int, int> */
    private array $last = [];

    public function next(int $year): QuoteNumber
    {
        $this->last[$year] = ($this->last[$year] ?? 0) + 1;

        return QuoteNumber::forSequence($year, $this->last[$year]);
    }
}
