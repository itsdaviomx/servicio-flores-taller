<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Shared\Application\Clock;
use Workshop\Shared\Domain\CalendarDate;

final readonly class FixedClock implements Clock
{
    public function __construct(private string $today) {}

    public function today(): CalendarDate
    {
        return CalendarDate::fromString($this->today);
    }
}
