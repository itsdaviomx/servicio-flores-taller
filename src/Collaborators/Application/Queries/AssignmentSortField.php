<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Application\Queries;

/** Campos por los que se pueden ordenar las asignaciones (`sort`). */
enum AssignmentSortField: string
{
    case SentOn = 'sentOn';
    case ExpectedBackOn = 'expectedBackOn';
}
