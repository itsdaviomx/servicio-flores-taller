<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

/** Partida tal como llega; importes y cantidad como texto decimal. */
final readonly class QuoteItemInput
{
    public function __construct(
        public ?string $serviceId = null,
        public ?string $description = null,
        public ?string $quantity = null,
        public ?string $unitPrice = null,
    ) {}
}
