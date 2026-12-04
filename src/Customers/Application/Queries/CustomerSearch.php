<?php

declare(strict_types=1);

namespace Workshop\Customers\Application\Queries;

use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;

final readonly class CustomerSearch
{
    /** @param  list<Sort<CustomerSortField>>  $sorts */
    public function __construct(
        public PageRequest $page = new PageRequest,
        public ?string $text = null,
        public array $sorts = [],
    ) {}
}
