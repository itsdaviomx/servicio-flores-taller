<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteItem;
use Workshop\Quotes\Domain\QuoteRepository;
use Workshop\Quotes\Domain\QuoteStatus;
use Workshop\WorkOrders\Application\ConvertibleQuotes;
use Workshop\WorkOrders\Application\QuoteToConvert;
use Workshop\WorkOrders\Domain\WorkOrderItem;

/**
 * Adaptador: lee la cotización con el repositorio del módulo de
 * cotizaciones (no con sus tablas) y la traduce a partidas de orden.
 */
final readonly class ModuleConvertibleQuotes implements ConvertibleQuotes
{
    public function __construct(private QuoteRepository $quotes) {}

    public function find(QuoteId $id): ?QuoteToConvert
    {
        $quote = $this->quotes->find($id);

        if ($quote === null) {
            return null;
        }

        return new QuoteToConvert(
            id: $quote->id(),
            accepted: $quote->status() === QuoteStatus::Accepted,
            status: $quote->status()->label(),
            customerId: $quote->customerId(),
            vehicleId: $quote->vehicleId(),
            items: array_map(
                fn (QuoteItem $item): WorkOrderItem => new WorkOrderItem($item->serviceId, $item->description, $item->quantity, $item->unitPrice),
                $quote->items(),
            ),
            discount: $quote->totals()->discount,
        );
    }
}
