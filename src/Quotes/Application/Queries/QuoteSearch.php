<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application\Queries;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteStatus;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;

final readonly class QuoteSearch
{
    /** @param  list<Sort<QuoteSortField>>  $sorts */
    public function __construct(
        public PageRequest $page = new PageRequest,
        public ?string $text = null,
        public ?QuoteStatus $status = null,
        public ?CustomerId $customerId = null,
        public ?VehicleId $vehicleId = null,
        public array $sorts = [],
    ) {}
}
