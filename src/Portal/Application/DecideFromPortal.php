<?php

declare(strict_types=1);

namespace Workshop\Portal\Application;

use Workshop\Portal\Domain\PortalJobWithoutQuote;
use Workshop\Portal\Domain\PortalLink;
use Workshop\Quotes\Domain\DecisionEvidence;

/**
 * El cliente acepta o rechaza en el portal la cotización de su trabajo, la
 * versión que vio. Las reglas son las de Cotizaciones; el portal agrega la
 * IP y el navegador como evidencia.
 */
final readonly class DecideFromPortal
{
    public function __construct(
        private PortalJobs $jobs,
        private PortalQuoteDecisions $decisions,
    ) {}

    public function handle(PortalLink $link, int $expectedVersion, ?string $decision, ?string $reason, DecisionEvidence $evidence): void
    {
        $quote = $this->jobs->quoteOf($link->job()) ?? throw PortalJobWithoutQuote::create();

        $this->decisions->decide($quote, $expectedVersion, $decision, $reason, $evidence);
    }
}
