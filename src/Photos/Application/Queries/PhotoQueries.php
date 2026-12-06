<?php

declare(strict_types=1);

namespace Workshop\Photos\Application\Queries;

use Workshop\Photos\Domain\PhotoId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Puerto de lectura de fotos. */
interface PhotoQueries
{
    public function find(PhotoId $id): ?PhotoView;

    /**
     * Fotos de la orden, de la más vieja a la más nueva (o al revés); null
     * si la orden no existe.
     *
     * @return Page<PhotoView>|null
     */
    public function forOrder(WorkOrderId $id, PageRequest $page, bool $newestFirst = false): ?Page;

    /**
     * Fotos de la cotización; null si no existe o se borró.
     *
     * @return Page<PhotoView>|null
     */
    public function forQuote(QuoteId $id, PageRequest $page, bool $newestFirst = false): ?Page;
}
