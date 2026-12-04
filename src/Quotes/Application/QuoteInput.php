<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

/** Alta de una cotización: vehículo, condiciones y, opcionalmente, partidas. */
final readonly class QuoteInput
{
    /** @param  list<QuoteItemInput>  $items */
    public function __construct(
        public ?string $vehicleId = null,
        public QuoteTermsInput $terms = new QuoteTermsInput,
        public array $items = [],
    ) {}
}
