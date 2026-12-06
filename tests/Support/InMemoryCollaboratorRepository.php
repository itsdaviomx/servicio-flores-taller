<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Collaborators\Domain\Collaborator;
use Workshop\Collaborators\Domain\CollaboratorId;
use Workshop\Collaborators\Domain\CollaboratorRepository;

/** Doble en memoria de CollaboratorRepository; la baja es lógica, como en la base. */
final class InMemoryCollaboratorRepository implements CollaboratorRepository
{
    /** @var array<string, Collaborator> */
    private array $collaborators = [];

    /** @var array<string, true> */
    private array $deleted = [];

    public function find(CollaboratorId $id): ?Collaborator
    {
        $key = $id->toString();

        return isset($this->deleted[$key]) ? null : (isset($this->collaborators[$key]) ? clone $this->collaborators[$key] : null);
    }

    public function save(Collaborator $collaborator): void
    {
        $this->collaborators[$collaborator->id()->toString()] = clone $collaborator;
    }

    public function delete(CollaboratorId $id): void
    {
        $this->deleted[$id->toString()] = true;
    }

    public function stored(string $id): ?Collaborator
    {
        return $this->collaborators[$id] ?? null;
    }

    public function isDeleted(string $id): bool
    {
        return isset($this->deleted[$id]);
    }
}
