<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Shared\Application\TransactionRunner;

/** Ejecuta la operación en el acto y cuenta cuántas transacciones se pidieron. */
final class RecordingTransactionRunner implements TransactionRunner
{
    public int $runs = 0;

    public function run(callable $operation): mixed
    {
        $this->runs++;

        return $operation();
    }
}
