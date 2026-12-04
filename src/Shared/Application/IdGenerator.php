<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

/** Puerto: genera identificadores UUID para altas hechas en el servidor. */
interface IdGenerator
{
    public function next(): string;
}
