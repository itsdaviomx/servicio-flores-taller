<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application\Queries;

use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\VehicleLocation;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;

final readonly class AssignmentSearch
{
    /**
     * @param  bool  $openOnly  solo las abiertas: "¿dónde están los carros?"
     * @param  list<Sort<AssignmentSortField>>  $sorts
     */
    public function __construct(
        public PageRequest $page = new PageRequest,
        public bool $openOnly = false,
        public ?CollaboratorId $collaboratorId = null,
        public ?VehicleLocation $vehicleLocation = null,
        public array $sorts = [],
    ) {}
}
