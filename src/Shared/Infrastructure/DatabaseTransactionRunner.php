<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure;

use Illuminate\Database\ConnectionInterface;
use Workshop\Shared\Application\TransactionRunner;

final readonly class DatabaseTransactionRunner implements TransactionRunner
{
    public function __construct(private ConnectionInterface $connection) {}

    public function run(callable $operation): mixed
    {
        return $this->connection->transaction(fn () => $operation());
    }
}
