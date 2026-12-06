<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Persistence;

use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Workshop\Collaborators\Application\Queries\CollaboratorQueries;
use Workshop\Collaborators\Application\Queries\CollaboratorSearch;
use Workshop\Collaborators\Application\Queries\CollaboratorSortField;
use Workshop\Collaborators\Application\Queries\CollaboratorView;
use Workshop\Collaborators\Domain\AssignmentStatus;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Infrastructure\Persistence\LikePattern;

/** Adaptador de lectura de colaboradores, con sus trabajos abiertos. */
final class EloquentCollaboratorQueries implements CollaboratorQueries
{
    public function search(CollaboratorSearch $search): Page
    {
        $query = $this->query();

        if ($search->text !== null) {
            $text = $search->text;
            $digits = preg_replace('/\D/', '', $text) ?? '';

            $query->where(function (Builder $where) use ($text, $digits): void {
                LikePattern::orWhereContains($where, 'contact_name', $text);
                LikePattern::orWhereContains($where, 'workshop_name', $text);

                // Como en clientes: "222 123" encuentra 2221234567.
                if (strlen($digits) >= 3) {
                    LikePattern::orWhereContains($where, 'phone', $digits);
                    LikePattern::orWhereContains($where, 'whatsapp', $digits);
                }
            });
        }

        if ($search->active !== null) {
            $query->where('active', $search->active);
        }

        if ($search->specialty !== null) {
            $query->where('specialty', $search->specialty->value);
        }

        foreach ($search->sorts as $sort) {
            $column = match ($sort->field) {
                CollaboratorSortField::Name => 'contact_name',
                CollaboratorSortField::WorkshopName => 'workshop_name',
                CollaboratorSortField::CreatedAt => 'created_at',
            };

            // Sin taller, al final en los dos sentidos.
            if ($sort->field === CollaboratorSortField::WorkshopName) {
                $query->orderByRaw('workshop_name IS NULL');
            }

            $query->orderBy($column, $sort->descending ? 'desc' : 'asc');
        }

        // Desempate estable: la paginación no repite ni salta filas.
        $query->orderBy('collaborators.id');

        $paginator = $query->paginate($search->page->perPage, ['*'], 'page', $search->page->page);

        return new Page(
            array_values(array_map(self::toView(...), $paginator->items())),
            $paginator->total(),
            $search->page,
        );
    }

    public function find(CollaboratorId $id): ?CollaboratorView
    {
        $record = $this->query()->where('collaborators.id', $id->toString())->first();

        return $record === null ? null : self::toView($record);
    }

    /** @return EloquentBuilder<CollaboratorRecord> */
    private function query(): EloquentBuilder
    {
        return CollaboratorRecord::query()
            ->select('collaborators.*')
            ->selectSub(
                AssignmentRecord::query()
                    ->selectRaw('count(*)')
                    ->whereColumn('assignments.collaborator_id', 'collaborators.id')
                    ->where('assignments.status', AssignmentStatus::Open->value)
                    ->toBase(),
                'open_assignments',
            );
    }

    private static function toView(CollaboratorRecord $record): CollaboratorView
    {
        return new CollaboratorView(
            id: $record->id,
            contactName: $record->contact_name,
            workshopName: $record->workshop_name,
            specialty: $record->specialty,
            phone: $record->phone,
            whatsapp: $record->whatsapp,
            address: $record->address,
            mapsUrl: $record->maps_url,
            notes: $record->notes,
            active: $record->active,
            openAssignments: $record->open_assignments ?? 0,
            createdAt: $record->created_at->toDateTimeImmutable(),
            updatedAt: $record->updated_at->toDateTimeImmutable(),
        );
    }
}
