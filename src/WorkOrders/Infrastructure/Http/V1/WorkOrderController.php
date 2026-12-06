<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\Identifier;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\EntityTag;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;
use Workshop\WorkOrders\Application\ChangeWorkOrderStatus;
use Workshop\WorkOrders\Application\ConvertQuoteToWorkOrder;
use Workshop\WorkOrders\Application\PatchWorkOrder;
use Workshop\WorkOrders\Application\Queries\StatusChangeSortField;
use Workshop\WorkOrders\Application\Queries\WorkOrderQueries;
use Workshop\WorkOrders\Application\Queries\WorkOrderSearch;
use Workshop\WorkOrders\Application\Queries\WorkOrderSortField;
use Workshop\WorkOrders\Application\RegisterWorkOrder;
use Workshop\WorkOrders\Application\ReplaceWorkOrderItems;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;
use Workshop\WorkOrders\Domain\WorkOrderStatus;

/**
 * Adaptador de entrada HTTP de órdenes. Toda respuesta con una orden lleva
 * su ETag; los cambios exigen If-Match (RequireIfMatch) y las altas,
 * Idempotency-Key.
 */
final readonly class WorkOrderController
{
    public function __construct(
        private WorkOrderQueries $queries,
        private Clock $clock,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $list = ListQuery::fromRequest(
            $request,
            WorkOrderSortField::class,
            allowedFilters: ['status', 'customerId', 'vehicleId', 'overdue', 'owing', 'location'],
            defaultSort: [new Sort(WorkOrderSortField::ReceivedAt, descending: true)],
        );

        $filters = $list->filters;

        $page = $this->queries->search(new WorkOrderSearch(
            page: $list->page,
            text: $list->search,
            statuses: isset($filters['status']) ? self::statusFilter($filters['status']) : [],
            customerId: isset($filters['customerId']) ? self::idFilter(CustomerId::class, 'customerId', $filters['customerId']) : null,
            vehicleId: isset($filters['vehicleId']) ? self::idFilter(VehicleId::class, 'vehicleId', $filters['vehicleId']) : null,
            overdueOn: isset($filters['overdue']) ? $this->overdueFilter($filters['overdue']) : null,
            owing: isset($filters['owing']) && self::owingFilter($filters['owing']),
            sorts: $list->sorts,
            atCollaborator: isset($filters['location']) && self::locationFilter($filters['location']),
        ));

        return PaginatedResponse::make($page, $request, WorkOrdersJson::workOrder(...));
    }

    public function store(WorkOrderRequest $request, RegisterWorkOrder $register): JsonResponse
    {
        $id = $register->handle($request->toInput());

        return $this->respondWith($id, 201, ['Location' => $this->location($id)]);
    }

    /** El carro de una cotización aceptada llega: se abre su orden. */
    public function convertQuote(QuoteConversionRequest $request, string $quote, ConvertQuoteToWorkOrder $convert): JsonResponse
    {
        $id = $convert->handle(QuoteId::fromString($quote), $request->toInput());

        return $this->respondWith($id, 201, ['Location' => $this->location($id)]);
    }

    public function show(Request $request, string $workOrder): JsonResponse
    {
        ApiJson::includes($request, []);

        return $this->respondWith(WorkOrderId::fromString($workOrder));
    }

    public function patch(WorkOrderPatchRequest $request, string $workOrder, PatchWorkOrder $patch): JsonResponse
    {
        $id = WorkOrderId::fromString($workOrder);
        $patch->handle($id, EntityTag::expectedVersion($request), $request->changes(), $request->items());

        return $this->respondWith($id);
    }

    public function replaceItems(WorkOrderItemsRequest $request, string $workOrder, ReplaceWorkOrderItems $replace): JsonResponse
    {
        $id = WorkOrderId::fromString($workOrder);
        $replace->handle($id, EntityTag::expectedVersion($request), $request->toItems());

        return $this->respondWith($id);
    }

    /** Nueva etapa o espera: responde la orden ya cambiada. */
    public function changeStatus(StatusChangeRequest $request, string $workOrder, ChangeWorkOrderStatus $change): JsonResponse
    {
        $id = WorkOrderId::fromString($workOrder);
        $change->handle($id, EntityTag::expectedVersion($request), $request->toInput());

        return $this->respondWith($id);
    }

    public function statusChanges(Request $request, string $workOrder): JsonResponse
    {
        $id = WorkOrderId::fromString($workOrder);
        $list = ListQuery::fromRequest(
            $request,
            StatusChangeSortField::class,
            defaultSort: [new Sort(StatusChangeSortField::ChangedAt, descending: true)],
            searchable: false,
        );
        $oldestFirst = ! ($list->sorts[0]->descending ?? true);

        $page = $this->queries->statusChanges($id, $list->page, $oldestFirst) ?? throw WorkOrderNotFound::withId($id);

        return PaginatedResponse::make($page, $request, WorkOrdersJson::statusChange(...));
    }

    /** @param  array<string, string>  $headers */
    private function respondWith(WorkOrderId $id, int $status = 200, array $headers = []): JsonResponse
    {
        $view = $this->queries->find($id) ?? throw WorkOrderNotFound::withId($id);

        return ApiJson::data(WorkOrdersJson::workOrder($view), $status, ['ETag' => EntityTag::forVersion($view->version), ...$headers]);
    }

    private function location(WorkOrderId $id): string
    {
        return route('api.v1.work-orders.show', ['workOrder' => $id->toString()]);
    }

    /** @return list<WorkOrderStatus> `open` = las que siguen en el taller */
    private static function statusFilter(string $value): array
    {
        if ($value === 'open') {
            return WorkOrderStatus::open();
        }

        $status = WorkOrderStatus::tryFrom($value)
            ?? throw new InvalidQueryParameter('filter[status]', 'Usa open, received, bodywork, prep, paint, finishing, ready, delivered o cancelled.');

        return [$status];
    }

    private function overdueFilter(string $value): CalendarDate
    {
        return $value === 'true'
            ? $this->clock->today()
            : throw new InvalidQueryParameter('filter[overdue]', 'Usa filter[overdue]=true.');
    }

    private static function owingFilter(string $value): bool
    {
        return $value === 'true' ?: throw new InvalidQueryParameter('filter[owing]', 'Usa filter[owing]=true.');
    }

    /** `collaborator`: los carros que están en el taller de un colaborador. */
    private static function locationFilter(string $value): bool
    {
        return $value === 'collaborator' ?: throw new InvalidQueryParameter('filter[location]', 'Usa filter[location]=collaborator.');
    }

    /**
     * @template T of Identifier
     *
     * @param  class-string<T>  $type
     * @return T
     */
    private static function idFilter(string $type, string $name, string $value): Identifier
    {
        try {
            return $type::fromString($value);
        } catch (InvalidValue $error) {
            throw new InvalidQueryParameter("filter[{$name}]", $error->getMessage());
        }
    }
}
