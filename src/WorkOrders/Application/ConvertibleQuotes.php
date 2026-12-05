<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Quotes\Domain\QuoteId;

/** Puerto hacia el módulo de cotizaciones: lo que una orden copia de su cotización. */
interface ConvertibleQuotes
{
    /** La cotización vigente, o null si no existe o fue dada de baja. */
    public function find(QuoteId $id): ?QuoteToConvert;
}
