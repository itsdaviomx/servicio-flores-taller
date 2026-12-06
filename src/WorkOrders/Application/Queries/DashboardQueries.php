<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

use Workshop\Shared\Domain\CalendarDate;

/** Puerto de lectura del tablero de Inicio. */
interface DashboardQueries
{
    /** Cómo está el taller ese día: carros por etapa, atrasos, carros fuera y lo que falta cobrar. */
    public function summary(CalendarDate $today): DashboardView;
}
