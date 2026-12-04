<?php

declare(strict_types=1);

namespace Workshop\Catalog\Application;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Catalog\Domain\ServiceNotFound;
use Workshop\Catalog\Domain\ServiceRepository;

/**
 * Baja lógica de un servicio. Las cotizaciones copian descripción y precio
 * de cada partida, así que no cambian.
 */
final readonly class DeleteService
{
    public function __construct(private ServiceRepository $services) {}

    public function handle(ServiceId $id): void
    {
        if (! $this->services->exists($id)) {
            throw ServiceNotFound::withId($id);
        }

        $this->services->delete($id);
    }
}
