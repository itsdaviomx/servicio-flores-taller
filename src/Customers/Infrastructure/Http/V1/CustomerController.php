<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Workshop\Customers\Application\DeleteCustomer;
use Workshop\Customers\Application\PatchCustomer;
use Workshop\Customers\Application\PutCustomer;
use Workshop\Customers\Application\Queries\CustomerQueries;
use Workshop\Customers\Application\Queries\CustomerSearch;
use Workshop\Customers\Application\Queries\CustomerSortField;
use Workshop\Customers\Application\RegisterCustomer;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\CustomerNotFound;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;

/**
 * Adaptador de entrada HTTP. Delgado a propósito: traduce HTTP ↔ caso de
 * uso y no toma decisiones de negocio.
 */
final readonly class CustomerController
{
    public function __construct(private CustomerQueries $queries) {}

    public function index(Request $request): JsonResponse
    {
        $list = ListQuery::fromRequest(
            $request,
            CustomerSortField::class,
            defaultSort: [new Sort(CustomerSortField::Name)],
        );

        $page = $this->queries->search(new CustomerSearch($list->page, $list->search, $list->sorts));

        return PaginatedResponse::make($page, $request, CustomersJson::customer(...));
    }

    public function store(CustomerRequest $request, RegisterCustomer $register): JsonResponse
    {
        $id = $register->handle($request->toInput());

        return $this->respondWith($id, 201, ['Location' => $this->location($id)]);
    }

    public function show(Request $request, string $customer): JsonResponse
    {
        $includes = ApiJson::includes($request, ['vehicles']);
        $id = CustomerId::fromString($customer);
        $view = $this->queries->find($id, in_array('vehicles', $includes, true))
            ?? throw CustomerNotFound::withId($id);

        return ApiJson::data(CustomersJson::customer($view));
    }

    public function put(CustomerRequest $request, string $customer, PutCustomer $put): JsonResponse
    {
        $id = CustomerId::fromString($customer);
        $created = $put->handle($id, $request->toInput());

        return $created
            ? $this->respondWith($id, 201, ['Location' => $this->location($id)])
            : $this->respondWith($id);
    }

    public function patch(CustomerPatchRequest $request, string $customer, PatchCustomer $patch): JsonResponse
    {
        $id = CustomerId::fromString($customer);
        $patch->handle($id, $request->changes());

        return $this->respondWith($id);
    }

    public function destroy(string $customer, DeleteCustomer $delete): Response
    {
        $delete->handle(CustomerId::fromString($customer));

        return response()->noContent();
    }

    /** @param  array<string, string>  $headers */
    private function respondWith(CustomerId $id, int $status = 200, array $headers = []): JsonResponse
    {
        $view = $this->queries->find($id) ?? throw CustomerNotFound::withId($id);

        return ApiJson::data(CustomersJson::customer($view), $status, $headers);
    }

    private function location(CustomerId $id): string
    {
        return route('api.v1.customers.show', ['customer' => $id->toString()]);
    }
}
