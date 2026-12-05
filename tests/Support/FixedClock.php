<?php

declare(strict_types=1);

namespace Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Domain\CalendarDate;

/** Reloj fijo: ese día, a la hora indicada en la zona del taller. */
final readonly class FixedClock implements Clock
{
    public function __construct(
        private string $today,
        private string $time = '12:00:00',
    ) {}

    public function today(): CalendarDate
    {
        return CalendarDate::fromString($this->today);
    }

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable("{$this->today} {$this->time}", new DateTimeZone('America/Mexico_City'));
    }
}
