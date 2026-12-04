<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Workshop\Customers\Application\DeleteVehicle;
use Workshop\Customers\Application\PatchVehicle;
use Workshop\Customers\Application\PutVehicle;
use Workshop\Customers\Application\Queries\VehicleQueries;
use Workshop\Customers\Application\Queries\VehicleSearch;
use Workshop\Customers\Application\Queries\VehicleSortField;
use Workshop\Customers\Application\RegisterVehicle;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Customers\Domain\VehicleNotFound;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;

/** Adaptador de entrada HTTP de vehículos. */
final readonly class VehicleController
{
    public function __construct(private VehicleQueries $queries) {}

    public function index(Request $request): JsonResponse
    {
        $list = ListQuery::fromRequest(
            $request,
            VehicleSortField::class,
            allowedFilters: ['customerId'],
            defaultSort: [new Sort(VehicleSortField::CreatedAt, descending: true)],
        );

        $customerId = null;

        if (isset($list->filters['customerId'])) {
            try {
                $customerId = CustomerId::fromString($list->filters['customerId']);
            } catch (InvalidValue $error) {
                throw new InvalidQueryParameter('filter[customerId]', $error->getMessage());
            }
        }

        $page = $this->queries->search(new VehicleSearch($list->page, $list->search, $customerId, $list->sorts));

        return PaginatedResponse::make($page, $request, CustomersJson::vehicle(...));
    }

    public function store(VehicleRequest $request, RegisterVehicle $register): JsonResponse
    {
        $id = $register->handle($request->toInput());

        return $this->respondWith($id, 201, ['Location' => $this->location($id)]);
    }

    public function show(Request $request, string $vehicle): JsonResponse
    {
        ApiJson::includes($request, []);
        $id = VehicleId::fromString($vehicle);
        $view = $this->queries->find($id) ?? throw VehicleNotFound::withId($id);

        return ApiJson::data(CustomersJson::vehicle($view));
    }

    public function put(VehicleRequest $request, string $vehicle, PutVehicle $put): JsonResponse
    {
        $id = VehicleId::fromString($vehicle);
        $created = $put->handle($id, $request->toInput());

        return $created
            ? $this->respondWith($id, 201, ['Location' => $this->location($id)])
            : $this->respondWith($id);
    }

    public function patch(VehiclePatchRequest $request, string $vehicle, PatchVehicle $patch): JsonResponse
    {
        $id = VehicleId::fromString($vehicle);
        $patch->handle($id, $request->changes());

        return $this->respondWith($id);
    }

    public function destroy(string $vehicle, DeleteVehicle $delete): Response
    {
        $delete->handle(VehicleId::fromString($vehicle));

        return response()->noContent();
    }

    /** @param  array<string, string>  $headers */
    private function respondWith(VehicleId $id, int $status = 200, array $headers = []): JsonResponse
    {
        $view = $this->queries->find($id) ?? throw VehicleNotFound::withId($id);

        return ApiJson::data(CustomersJson::vehicle($view), $status, $headers);
    }

    private function location(VehicleId $id): string
    {
        return route('api.v1.vehicles.show', ['vehicle' => $id->toString()]);
    }
}
