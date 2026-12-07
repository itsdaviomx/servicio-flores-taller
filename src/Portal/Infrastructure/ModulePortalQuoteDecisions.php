<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure;

use Workshop\Portal\Application\PortalQuoteDecisions;
use Workshop\Quotes\Application\DecideQuote;
use Workshop\Quotes\Application\DecisionInput;
use Workshop\Quotes\Domain\DecisionChannel;
use Workshop\Quotes\Domain\DecisionEvidence;
use Workshop\Quotes\Domain\QuoteId;

/** Adaptador: la decisión pasa por el caso de uso de Cotizaciones, con el canal portal. */
final readonly class ModulePortalQuoteDecisions implements PortalQuoteDecisions
{
    public function __construct(private DecideQuote $decide) {}

    public function decide(QuoteId $quote, int $expectedVersion, ?string $decision, ?string $reason, DecisionEvidence $evidence): void
    {
        $this->decide->handle($quote, $expectedVersion, new DecisionInput($decision, $reason), DecisionChannel::Portal, $evidence);
    }
}
