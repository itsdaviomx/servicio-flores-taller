<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure;

use Illuminate\Support\Str;
use Workshop\Shared\Application\IdGenerator;

/** UUID v7: ordenados por tiempo, así el índice de la clave primaria no se fragmenta. */
final class UuidV7Generator implements IdGenerator
{
    public function next(): string
    {
        return Str::uuid7()->toString();
    }
}
