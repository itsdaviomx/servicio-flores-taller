<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

use DateTimeImmutable;

/** La cotización como la ve el cliente: sin notas internas. */
final readonly class PortalQuoteView
{
    /** @param  list<PortalItemView>  $items */
    public function __construct(
        public string $number,
        public string $status,
        public string $issuedOn,
        public ?string $validUntil,
        public array $items,
        public string $subtotal,
        public string $discount,
        public string $total,
        public ?string $notes,
        public int $version,
        public ?string $decision,
        public ?DateTimeImmutable $decidedAt,
    ) {}
}
