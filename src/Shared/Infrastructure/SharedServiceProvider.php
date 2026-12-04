<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure;

use Illuminate\Support\ServiceProvider;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\IdGenerator;
use Workshop\Shared\Application\TransactionRunner;

/** Enlaza los puertos compartidos con sus adaptadores. */
final class SharedServiceProvider extends ServiceProvider
{
    /** @var array<class-string, class-string> */
    public array $singletons = [
        IdGenerator::class => UuidV7Generator::class,
        TransactionRunner::class => DatabaseTransactionRunner::class,
    ];

    public function register(): void
    {
        $this->app->singleton(Clock::class, fn (): Clock => new SystemClock(config()->string('workshop.timezone')));
    }
}
