<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Workshop\Collaborators\Application\DeleteCollaborator;
use Workshop\Collaborators\Application\PatchCollaborator;
use Workshop\Collaborators\Application\Queries\CollaboratorQueries;
use Workshop\Collaborators\Application\Queries\CollaboratorSearch;
use Workshop\Collaborators\Application\Queries\CollaboratorSortField;
use Workshop\Collaborators\Application\RegisterCollaborator;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\CollaboratorNotFound;
use Workshop\Collaborators\Domain\Specialty;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;

/** Adaptador de entrada HTTP de colaboradores: traduce HTTP ↔ caso de uso. */
final readonly class CollaboratorController
{
    public function __construct(private CollaboratorQueries $queries) {}

    public function index(Request $request): JsonResponse
    {
        $list = ListQuery::fromRequest(
            $request,
            CollaboratorSortField::class,
            allowedFilters: ['active', 'specialty'],
            defaultSort: [new Sort(CollaboratorSortField::Name)],
        );

        $filters = $list->filters;
        $page = $this->queries->search(new CollaboratorSearch(
            page: $list->page,
            text: $list->search,
            active: isset($filters['active']) ? self::booleanFilter('active', $filters['active']) : null,
            specialty: isset($filters['specialty']) ? self::specialtyFilter($filters['specialty']) : null,
            sorts: $list->sorts,
        ));

        return PaginatedResponse::make($page, $request, CollaboratorsJson::collaborator(...));
    }

    public function store(CollaboratorRequest $request, RegisterCollaborator $register): JsonResponse
    {
        $id = $register->handle($request->toInput());

        return $this->respondWith($id, 201, [
            'Location' => route('api.v1.collaborators.show', ['collaborator' => $id->toString()]),
        ]);
    }

    public function show(Request $request, string $collaborator): JsonResponse
    {
        ApiJson::includes($request, []);

        return $this->respondWith(CollaboratorId::fromString($collaborator));
    }

    public function patch(CollaboratorPatchRequest $request, string $collaborator, PatchCollaborator $patch): JsonResponse
    {
        $id = CollaboratorId::fromString($collaborator);
        $patch->handle($id, $request->changes());

        return $this->respondWith($id);
    }

    public function destroy(string $collaborator, DeleteCollaborator $delete): Response
    {
        $delete->handle(CollaboratorId::fromString($collaborator));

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

    private static function specialtyFilter(string $value): Specialty
    {
        return Specialty::tryFrom($value)
            ?? throw new InvalidQueryParameter('filter[specialty]', 'Usa bodywork, paint, mechanical, upholstery, glass u other.');
    }

    /** @param  array<string, string>  $headers */
    private function respondWith(CollaboratorId $id, int $status = 200, array $headers = []): JsonResponse
    {
        $view = $this->queries->find($id) ?? throw CollaboratorNotFound::withId($id);

        return ApiJson::data(CollaboratorsJson::collaborator($view), $status, $headers);
    }
}
