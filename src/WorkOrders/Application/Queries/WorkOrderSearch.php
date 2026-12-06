<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application\Queries;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Shared\Application\PageRequest;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\WorkOrders\Domain\WorkOrderStatus;

final readonly class WorkOrderSearch
{
    /**
     * @param  list<WorkOrderStatus>  $statuses  vacía = todas
     * @param  CalendarDate|null  $overdueOn  solo abiertas con entrega estimada antes de esta fecha
     * @param  bool  $owing  solo las no canceladas con saldo pendiente
     * @param  bool  $atCollaborator  solo aquellas cuyo carro está con un colaborador
     * @param  list<Sort<WorkOrderSortField>>  $sorts
     */
    public function __construct(
        public PageRequest $page = new PageRequest,
        public ?string $text = null,
        public array $statuses = [],
        public ?CustomerId $customerId = null,
        public ?VehicleId $vehicleId = null,
        public ?CalendarDate $overdueOn = null,
        public bool $owing = false,
        public array $sorts = [],
        public bool $atCollaborator = false,
    ) {}
}
