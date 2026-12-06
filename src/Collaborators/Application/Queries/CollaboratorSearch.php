<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application\Queries;

use Workshop\Collaborators\Domain\Specialty;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;

final readonly class CollaboratorSearch
{
    /** @param  list<Sort<CollaboratorSortField>>  $sorts */
    public function __construct(
        public PageRequest $page = new PageRequest,
        public ?string $text = null,
        public ?bool $active = null,
        public ?Specialty $specialty = null,
        public array $sorts = [],
    ) {}
}
