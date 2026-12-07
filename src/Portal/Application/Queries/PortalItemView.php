<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

/** Una partida, con importes en texto decimal (con IVA). */
final readonly class PortalItemView
{
    public function __construct(
        public string $description,
        public string $quantity,
        public string $unitPrice,
        public string $amount,
    ) {}
}
