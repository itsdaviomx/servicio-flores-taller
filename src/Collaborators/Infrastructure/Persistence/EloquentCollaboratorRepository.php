<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Persistence;

use Workshop\Collaborators\Domain\Collaborator;
use Workshop\Collaborators\Domain\CollaboratorDetails;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\CollaboratorRepository;
use Workshop\Collaborators\Domain\Specialty;
use Workshop\Shared\Domain\PhoneNumber;

/** Adaptador: implementa CollaboratorRepository con Eloquent. */
final class EloquentCollaboratorRepository implements CollaboratorRepository
{
    public function find(CollaboratorId $id): ?Collaborator
    {
        $record = CollaboratorRecord::query()->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function save(Collaborator $collaborator): void
    {
        $record = CollaboratorRecord::query()->find($collaborator->id()->toString()) ?? new CollaboratorRecord;
        $details = $collaborator->details();

        $record->id = $collaborator->id()->toString();
        $record->contact_name = $details->contactName;
        $record->workshop_name = $details->workshopName;
        $record->specialty = $details->specialty->value;
        $record->phone = $details->phone?->toString();
        $record->whatsapp = $details->whatsapp?->toString();
        $record->address = $details->address;
        $record->maps_url = $details->mapsUrl;
        $record->notes = $details->notes;
        $record->active = $collaborator->isActive();
        $record->save();
    }

    public function delete(CollaboratorId $id): void
    {
        CollaboratorRecord::query()->whereKey($id->toString())->delete();
    }

    private function toDomain(CollaboratorRecord $record): Collaborator
    {
        return Collaborator::restore(
            CollaboratorId::fromString($record->id),
            new CollaboratorDetails(
                contactName: $record->contact_name,
                specialty: Specialty::from($record->specialty),
                workshopName: $record->workshop_name,
                phone: PhoneNumber::fromNullable($record->phone),
                whatsapp: PhoneNumber::fromNullable($record->whatsapp),
                address: $record->address,
                mapsUrl: $record->maps_url,
                notes: $record->notes,
            ),
            $record->active,
        );
    }
}
