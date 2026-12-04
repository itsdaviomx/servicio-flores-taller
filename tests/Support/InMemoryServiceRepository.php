<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Catalog\Domain\Service;
use Workshop\Catalog\Domain\ServiceId;
use Workshop\Catalog\Domain\ServiceRepository;

/** Doble del puerto: guarda copias, como una base real. */
final class InMemoryServiceRepository implements ServiceRepository
{
    /** @var array<string, Service> */
    private array $active = [];

    /** @var array<string, Service> */
    private array $deleted = [];

    public function find(ServiceId $id): ?Service
    {
        $service = $this->active[$id->toString()] ?? null;

        return $service === null ? null : clone $service;
    }

    public function exists(ServiceId $id): bool
    {
        return isset($this->active[$id->toString()]);
    }

    public function nameTaken(string $name, ?ServiceId $except = null): bool
    {
        foreach ($this->active as $id => $service) {
            if ($except?->toString() !== $id && mb_strtolower($service->details()->name) === mb_strtolower($name)) {
                return true;
            }
        }

        return false;
    }

    public function save(Service $service): void
    {
        $this->active[$service->id()->toString()] = clone $service;
    }

    public function delete(ServiceId $id): void
    {
        $key = $id->toString();

        if (isset($this->active[$key])) {
            $this->deleted[$key] = $this->active[$key];
            unset($this->active[$key]);
        }
    }

    /** Lo guardado, sin pasar por find(): para las aserciones. */
    public function stored(string $id): ?Service
    {
        return $this->active[$id] ?? null;
    }

    public function wasDeleted(string $id): bool
    {
        return isset($this->deleted[$id]);
    }

    public function count(): int
    {
        return count($this->active);
    }
}
