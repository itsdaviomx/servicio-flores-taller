<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

/** Una asignación está abierta mientras el maestro trabaja; terminada o cancelada ya no cambia. */
enum AssignmentStatus: string
{
    case Open = 'open';
    case Done = 'done';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Abierta',
            self::Done => 'Terminada',
            self::Cancelled => 'Cancelada',
        };
    }
}
