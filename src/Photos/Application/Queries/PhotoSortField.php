<?php

declare(strict_types=1);

namespace Workshop\Photos\Application\Queries;

/** Campos de orden de las fotos (`?sort=`). */
enum PhotoSortField: string
{
    case TakenAt = 'takenAt';
}
