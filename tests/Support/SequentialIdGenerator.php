<?php

declare(strict_types=1);

namespace Tests\Support;

use LogicException;
use Workshop\Shared\Application\IdGenerator;

/** Entrega IDs conocidos, en orden, para poder afirmar sobre ellos. */
final class SequentialIdGenerator implements IdGenerator
{
    /** @var list<string> */
    private array $ids;

    public function __construct(string ...$ids)
    {
        $this->ids = array_values($ids);
    }

    public function next(): string
    {
        return array_shift($this->ids) ?? throw new LogicException('Se acabaron los IDs de prueba.');
    }
}
