<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

/**
 * Puerto: ejecuta una operación de forma atómica. El caso de uso pide
 * atomicidad sin saber qué base de datos ni qué framework hay detrás.
 */
interface TransactionRunner
{
    /**
     * @template T
     *
     * @param  callable(): T  $operation
     * @return T
     */
    public function run(callable $operation): mixed;
}
