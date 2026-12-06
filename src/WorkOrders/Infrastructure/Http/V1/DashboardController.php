<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\WorkOrders\Application\Queries\DashboardQueries;

/** GET /dashboard: los números del Inicio, calculados para hoy en el taller. */
final readonly class DashboardController
{
    public function __construct(
        private DashboardQueries $queries,
        private Clock $clock,
    ) {}

    public function __invoke(): JsonResponse
    {
        return ApiJson::data(WorkOrdersJson::dashboard($this->queries->summary($this->clock->today())));
    }
}
