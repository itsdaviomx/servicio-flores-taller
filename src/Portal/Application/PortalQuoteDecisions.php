<?php

declare(strict_types=1);

namespace Workshop\Portal\Application;

use Workshop\Quotes\Domain\DecisionEvidence;
use Workshop\Quotes\Domain\QuoteId;

/** Puerto: la decisión del cliente la registra Cotizaciones, con el canal portal. */
interface PortalQuoteDecisions
{
    public function decide(QuoteId $quote, int $expectedVersion, ?string $decision, ?string $reason, DecisionEvidence $evidence): void;
}
