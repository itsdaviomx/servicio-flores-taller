<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\QuoteNumber;

/** Puerto: siguiente folio del año, sin repetir ni saltar números. */
interface QuoteNumbers
{
    public function next(int $year): QuoteNumber;
}
