<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

use Workshop\Shared\Domain\CalendarDate;

/** Puerto: la fecha de hoy en la zona horaria del taller (no la del servidor). */
interface Clock
{
    public function today(): CalendarDate;
}
