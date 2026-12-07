<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

use DateTimeImmutable;

/**
 * La orden como la ve el cliente: etapa, fechas, partidas, cuenta e
 * historial. Sin colaboradores, notas internas ni datos de recepción.
 */
final readonly class PortalOrderView
{
    /**
     * @param  list<PortalItemView>  $items
     * @param  list<PortalStageView>  $history
     */
    public function __construct(
        public string $number,
        public string $status,
        public ?string $holdReason,
        public DateTimeImmutable $receivedAt,
        public ?string $promisedOn,
        public ?DateTimeImmutable $deliveredAt,
        public array $items,
        public string $subtotal,
        public string $discount,
        public string $total,
        public string $paid,
        public string $balance,
        public array $history,
    ) {}
}
