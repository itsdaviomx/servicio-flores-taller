<?php

declare(strict_types=1);

namespace Workshop\Customers\Application\Queries;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;

final readonly class VehicleSearch
{
    /** @param  list<Sort<VehicleSortField>>  $sorts */
    public function __construct(
        public PageRequest $page = new PageRequest,
        public ?string $text = null,
        public ?CustomerId $customerId = null,
        public array $sorts = [],
    ) {}
}
