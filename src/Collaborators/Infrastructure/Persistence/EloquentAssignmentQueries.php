<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Persistence;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Workshop\Collaborators\Application\Queries\AssignmentQueries;
use Workshop\Collaborators\Application\Queries\AssignmentSearch;
use Workshop\Collaborators\Application\Queries\AssignmentSortField;
use Workshop\Collaborators\Application\Queries\AssignmentView;
use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentStatus;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\WorkOrders\Domain\WorkOrderId;

/**
 * Adaptador de lectura. Une orden, cliente, vehículo y colaborador con JOIN
 * sobre sus tablas (sin pasar por los modelos de otros módulos) e incluye
 * los dados de baja: la asignación es historial.
 */
final readonly class EloquentAssignmentQueries implements AssignmentQueries
{
    public function __construct(private ConnectionInterface $connection) {}

    public function search(AssignmentSearch $search): Page
    {
        $query = $this->query();

        if ($search->openOnly) {
            $query->where('assignments.status', AssignmentStatus::Open->value);
        }

        if ($search->collaboratorId !== null) {
            $query->where('assignments.collaborator_id', $search->collaboratorId->toString());
        }

        if ($search->vehicleLocation !== null) {
            $query->where('assignments.vehicle_location', $search->vehicleLocation->value);
        }

        foreach ($search->sorts as $sort) {
            $column = match ($sort->field) {
                AssignmentSortField::SentOn => 'assignments.sent_on',
                AssignmentSortField::ExpectedBackOn => 'assignments.expected_back_on',
            };

            // Sin fecha de regreso, al final en los dos sentidos.
            if ($sort->field === AssignmentSortField::ExpectedBackOn) {
                $query->orderByRaw('assignments.expected_back_on IS NULL');
            }

            $query->orderBy($column, $sort->descending ? 'desc' : 'asc');
        }

        return $this->page($query, $search->page);
    }

    public function forOrder(WorkOrderId $orderId, PageRequest $page, bool $newestFirst = false): ?Page
    {
        if (! $this->connection->table('work_orders')->where('id', $orderId->toString())->exists()) {
            return null;
        }

        $query = $this->query()
            ->where('assignments.work_order_id', $orderId->toString())
            ->orderBy('assignments.sent_on', $newestFirst ? 'desc' : 'asc')
            ->orderBy('assignments.created_at', $newestFirst ? 'desc' : 'asc');

        return $this->page($query, $page);
    }

    public function find(AssignmentId $id): ?AssignmentView
    {
        $record = $this->query()->where('assignments.id', $id->toString())->first();

        return $record === null ? null : self::toView($record);
    }

    /**
     * @param  EloquentBuilder<AssignmentRecord>  $query
     * @return Page<AssignmentView>
     */
    private function page(EloquentBuilder $query, PageRequest $page): Page
    {
        // Desempate estable: la paginación no repite ni salta filas.
        $query->orderBy('assignments.id');

        $paginator = $query->paginate($page->perPage, ['*'], 'page', $page->page);

        return new Page(
            array_values(array_map(self::toView(...), $paginator->items())),
            $paginator->total(),
            $page,
        );
    }

    /** @return EloquentBuilder<AssignmentRecord> */
    private function query(): EloquentBuilder
    {
        return AssignmentRecord::query()
            ->join('work_orders', 'work_orders.id', '=', 'assignments.work_order_id')
            ->join('customers', 'customers.id', '=', 'work_orders.customer_id')
            ->join('vehicles', 'vehicles.id', '=', 'work_orders.vehicle_id')
            ->join('collaborators', 'collaborators.id', '=', 'assignments.collaborator_id')
            ->select([
                'assignments.*',
                'work_orders.number as work_order_number',
                'work_orders.status as work_order_status',
                'customers.name as customer_name',
                'vehicles.make as vehicle_make',
                'vehicles.model as vehicle_model',
                'vehicles.year as vehicle_year',
                'vehicles.plate as vehicle_plate',
                'collaborators.contact_name as collaborator_contact_name',
                'collaborators.workshop_name as collaborator_workshop_name',
                'collaborators.specialty as collaborator_specialty',
                'collaborators.phone as collaborator_phone',
                'collaborators.whatsapp as collaborator_whatsapp',
            ]);
    }

    private static function toView(AssignmentRecord $record): AssignmentView
    {
        return new AssignmentView(
            id: $record->id,
            workOrderId: $record->work_order_id,
            workOrderNumber: $record->work_order_number ?? '',
            workOrderStatus: $record->work_order_status ?? '',
            customerName: $record->customer_name ?? '',
            vehicleMake: $record->vehicle_make ?? '',
            vehicleModel: $record->vehicle_model ?? '',
            vehicleYear: $record->vehicle_year,
            vehiclePlate: $record->vehicle_plate,
            collaboratorId: $record->collaborator_id,
            collaboratorContactName: $record->collaborator_contact_name ?? '',
            collaboratorWorkshopName: $record->collaborator_workshop_name,
            collaboratorSpecialty: $record->collaborator_specialty ?? '',
            collaboratorPhone: $record->collaborator_phone,
            collaboratorWhatsapp: $record->collaborator_whatsapp,
            scope: $record->scope,
            vehicleLocation: $record->vehicle_location,
            status: $record->status,
            sentOn: $record->sent_on,
            expectedBackOn: $record->expected_back_on,
            finishedOn: $record->finished_on,
            agreedCost: $record->agreed_cost,
            notes: $record->notes,
            cancelledAt: $record->cancelled_at?->toDateTimeImmutable(),
            cancellationReason: $record->cancellation_reason,
            version: $record->version,
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
        );
    }
}
