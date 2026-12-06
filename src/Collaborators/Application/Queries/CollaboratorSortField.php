<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application\Queries;

/** Campos por los que se puede ordenar la lista de colaboradores (`sort`). */
enum CollaboratorSortField: string
{
    case Name = 'name';
    case WorkshopName = 'workshopName';
    case CreatedAt = 'createdAt';
}
