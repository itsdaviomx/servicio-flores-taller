<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

use DateTimeImmutable;
use Workshop\Shared\Domain\CalendarDate;

/** Puerto: la fecha de hoy en la zona horaria del taller (no la del servidor). */
interface Clock
{
    public function today(): CalendarDate;

    /** El instante actual, para registrar cuándo pasó algo. */
    public function now(): DateTimeImmutable;
}
