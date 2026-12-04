<?php

declare(strict_types=1);

namespace Workshop\Catalog\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Workshop\Catalog\Application\DeleteService;
use Workshop\Catalog\Application\PatchService;
use Workshop\Catalog\Application\Queries\ServiceQueries;
use Workshop\Catalog\Application\Queries\ServiceSearch;
use Workshop\Catalog\Application\Queries\ServiceSortField;
use Workshop\Catalog\Application\RegisterService;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Catalog\Domain\ServiceNotFound;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;

/** Adaptador de entrada HTTP del catálogo: traduce HTTP ↔ caso de uso. */
final readonly class ServiceController
{
    public function __construct(private ServiceQueries $queries) {}

    public function index(Request $request): JsonResponse
    {
        $list = ListQuery::fromRequest(
            $request,
            ServiceSortField::class,
            allowedFilters: ['active'],
            // Como se ofrece al cotizar: por categoría y, dentro de ella, por orden.
            defaultSort: [
                new Sort(ServiceSortField::Category),
                new Sort(ServiceSortField::SortOrder),
                new Sort(ServiceSortField::Name),
            ],
        );

        $active = isset($list->filters['active']) ? self::booleanFilter('active', $list->filters['active']) : null;
        $page = $this->queries->search(new ServiceSearch($list->page, $list->search, $active, $list->sorts));

        return PaginatedResponse::make($page, $request, CatalogJson::service(...));
    }

    public function store(ServiceRequest $request, RegisterService $register): JsonResponse
    {
        $id = $register->handle($request->toInput());

        return $this->respondWith($id, 201, ['Location' => $this->location($id)]);
    }

    public function show(Request $request, string $service): JsonResponse
    {
        ApiJson::includes($request, []);

        return $this->respondWith(ServiceId::fromString($service));
    }

    public function patch(ServicePatchRequest $request, string $service, PatchService $patch): JsonResponse
    {
        $id = ServiceId::fromString($service);
        $patch->handle($id, $request->changes());

        return $this->respondWith($id);
    }

    public function destroy(string $service, DeleteService $delete): Response
    {
        $delete->handle(ServiceId::fromString($service));

        return response()->noContent();
    }

    private static function booleanFilter(string $name, string $value): bool
    {
        return match ($value) {
            'true' => true,
            'false' => false,
            default => throw new InvalidQueryParameter("filter[{$name}]", 'Usa true o false.'),
        };
    }

    /** @param  array<string, string>  $headers */
    private function respondWith(ServiceId $id, int $status = 200, array $headers = []): JsonResponse
    {
        $view = $this->queries->find($id) ?? throw ServiceNotFound::withId($id);

        return ApiJson::data(CatalogJson::service($view), $status, $headers);
    }

    private function location(ServiceId $id): string
    {
        return route('api.v1.services.show', ['service' => $id->toString()]);
    }
}
