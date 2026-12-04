<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application\Queries;

/** Partida para mostrar; cantidad e importes como texto decimal. */
final readonly class QuoteItemView
{
    public function __construct(
        public ?string $serviceId,
        public string $description,
        public string $quantity,
        public string $unitPrice,
        public string $amount,
    ) {}
}
