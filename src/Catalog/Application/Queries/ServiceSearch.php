<?php

declare(strict_types=1);

namespace Workshop\Catalog\Application\Queries;

use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;

final readonly class ServiceSearch
{
    /** @param  list<Sort<ServiceSortField>>  $sorts */
    public function __construct(
        public PageRequest $page = new PageRequest,
        public ?string $text = null,
        public ?bool $active = null,
        public array $sorts = [],
    ) {}
}
