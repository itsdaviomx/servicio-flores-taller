<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure;

use DateTimeImmutable;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Domain\CalendarDate;

/**
 * Reloj del sistema en la zona del taller. Usa now() de Laravel, así las
 * pruebas pueden fijar la fecha con travelTo().
 */
final readonly class SystemClock implements Clock
{
    public function __construct(private string $timezone) {}

    public function today(): CalendarDate
    {
        return CalendarDate::fromDateTime(now($this->timezone));
    }

    public function now(): DateTimeImmutable
    {
        return now()->toDateTimeImmutable();
    }
}
