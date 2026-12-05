<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application\Queries;

use DateTimeImmutable;

/** La decisión del cliente para mostrar: qué, por dónde, sobre qué versión y cuándo. */
final readonly class QuoteDecisionView
{
    public function __construct(
        public string $decision,
        public string $channel,
        public ?string $reason,
        public int $quoteVersion,
        public DateTimeImmutable $decidedAt,
    ) {}
}
