<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Workshop\Collaborators\Application\AssignWork;
use Workshop\Collaborators\Application\CancelAssignment;
use Workshop\Collaborators\Application\FinishAssignment;
use Workshop\Collaborators\Application\PatchAssignment;
use Workshop\Collaborators\Application\Queries\AssignmentQueries;
use Workshop\Collaborators\Application\Queries\AssignmentSearch;
use Workshop\Collaborators\Application\Queries\AssignmentSortField;
use Workshop\Collaborators\Domain\AssignmentId;
use Workshop\Collaborators\Domain\AssignmentNotFound;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\VehicleLocation;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\EntityTag;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

/**
 * Adaptador de entrada HTTP de asignaciones. Toda respuesta con una
 * asignación lleva su ETag; el alta exige Idempotency-Key y los cambios,
 * If-Match.
 */
final readonly class AssignmentController
{
    public function __construct(private AssignmentQueries $queries) {}

    /** `filter[open]=true` responde "¿dónde están los carros?". */
    public function index(Request $request): JsonResponse
    {
        $list = ListQuery::fromRequest(
            $request,
            AssignmentSortField::class,
            allowedFilters: ['open', 'collaboratorId', 'vehicleLocation'],
            defaultSort: [new Sort(AssignmentSortField::SentOn, descending: true)],
            searchable: false,
        );

        $filters = $list->filters;
        $page = $this->queries->search(new AssignmentSearch(
            page: $list->page,
            openOnly: isset($filters['open']) && self::openFilter($filters['open']),
            collaboratorId: isset($filters['collaboratorId']) ? self::collaboratorFilter($filters['collaboratorId']) : null,
            vehicleLocation: isset($filters['vehicleLocation']) ? self::locationFilter($filters['vehicleLocation']) : null,
            sorts: $list->sorts,
        ));

        return PaginatedResponse::make($page, $request, CollaboratorsJson::assignment(...));
    }

    /** Las de una orden, de la primera a la última (defecto) o al revés. */
    public function forOrder(Request $request, string $workOrder): JsonResponse
    {
        $id = WorkOrderId::fromString($workOrder);
        $list = ListQuery::fromRequest(
            $request,
            AssignmentSortField::class,
            defaultSort: [new Sort(AssignmentSortField::SentOn)],
            searchable: false,
        );
        $sort = $list->sorts[0] ?? null;

        if ($sort !== null && $sort->field !== AssignmentSortField::SentOn) {
            throw new InvalidQueryParameter('sort', 'Usa sentOn o -sentOn.');
        }

        $page = $this->queries->forOrder($id, $list->page, $sort->descending ?? false) ?? throw WorkOrderNotFound::withId($id);

        return PaginatedResponse::make($page, $request, CollaboratorsJson::assignment(...));
    }

    public function store(AssignmentRequest $request, string $workOrder, AssignWork $assign): JsonResponse
    {
        $id = $assign->handle(WorkOrderId::fromString($workOrder), $request->toInput());

        return $this->respondWith($id, 201, ['Location' => route('api.v1.assignments.show', ['assignment' => $id->toString()])]);
    }

    public function show(Request $request, string $assignment): JsonResponse
    {
        ApiJson::includes($request, []);

        return $this->respondWith(AssignmentId::fromString($assignment));
    }

    public function patch(AssignmentPatchRequest $request, string $assignment, PatchAssignment $patch): JsonResponse
    {
        $id = AssignmentId::fromString($assignment);
        $patch->handle($id, EntityTag::expectedVersion($request), $request->changes());

        return $this->respondWith($id);
    }

    /** El carro regresó o el maestro acabó: responde la asignación terminada. */
    public function finish(AssignmentCompletionRequest $request, string $assignment, FinishAssignment $finish): JsonResponse
    {
        $id = AssignmentId::fromString($assignment);
        $finish->handle($id, EntityTag::expectedVersion($request), $request->finishedOn());

        return $this->respondWith($id);
    }

    public function cancel(AssignmentCancellationRequest $request, string $assignment, CancelAssignment $cancel): JsonResponse
    {
        $id = AssignmentId::fromString($assignment);
        $cancel->handle($id, EntityTag::expectedVersion($request), $request->reason());

        return $this->respondWith($id);
    }

    private static function openFilter(string $value): bool
    {
        return $value === 'true' ?: throw new InvalidQueryParameter('filter[open]', 'Usa filter[open]=true.');
    }

    private static function collaboratorFilter(string $value): CollaboratorId
    {
        try {
            return CollaboratorId::fromString($value);
        } catch (InvalidValue $error) {
            throw new InvalidQueryParameter('filter[collaboratorId]', $error->getMessage());
        }
    }

    private static function locationFilter(string $value): VehicleLocation
    {
        return VehicleLocation::tryFrom($value)
            ?? throw new InvalidQueryParameter('filter[vehicleLocation]', 'Usa collaborator o shop.');
    }

    /** @param  array<string, string>  $headers */
    private function respondWith(AssignmentId $id, int $status = 200, array $headers = []): JsonResponse
    {
        $view = $this->queries->find($id) ?? throw AssignmentNotFound::withId($id);

        return ApiJson::data(CollaboratorsJson::assignment($view), $status, ['ETag' => EntityTag::forVersion($view->version), ...$headers]);
    }
}
