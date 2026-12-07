<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Los links que abren un trabajo. Los de una
 * cotización incluyen los de su orden, y al revés: todos muestran lo mismo.
 */
interface PortalLinkQueries
{
    public function find(PortalLinkId $id): ?PortalLinkView;

    /** @return Page<PortalLinkView>|null null si la cotización no existe */
    public function forQuote(QuoteId $id, PageRequest $page, bool $newestFirst = true): ?Page;

    /** @return Page<PortalLinkView>|null null si la orden no existe */
    public function forOrder(WorkOrderId $id, PageRequest $page, bool $newestFirst = true): ?Page;
}
