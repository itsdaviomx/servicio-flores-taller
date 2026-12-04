<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Persistence;

use Workshop\Quotes\Application\QuoteNumbers;
use Workshop\Quotes\Domain\QuoteNumber;
use Workshop\Shared\Infrastructure\Persistence\DocumentSequence;

/** Folios de cotización con la serie "quotes-AAAA" (reinicia cada año). */
final readonly class DatabaseQuoteNumbers implements QuoteNumbers
{
    public function __construct(private DocumentSequence $sequence) {}

    public function next(int $year): QuoteNumber
    {
        return QuoteNumber::forSequence($year, $this->sequence->next("quotes-{$year}"));
    }
}
