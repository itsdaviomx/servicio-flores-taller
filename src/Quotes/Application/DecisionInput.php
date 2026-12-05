<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

/** Decisión tal como llega: `accepted` o `rejected`, y el motivo opcional del rechazo. */
final readonly class DecisionInput
{
    public function __construct(
        public ?string $decision = null,
        public ?string $reason = null,
    ) {}
}
