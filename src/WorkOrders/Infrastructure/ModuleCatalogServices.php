<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Catalog\Domain\ServiceRepository;
use Workshop\WorkOrders\Application\CatalogServices;

/** Adaptador: pregunta al catálogo por su puerto, no por sus tablas. */
final readonly class ModuleCatalogServices implements CatalogServices
{
    public function __construct(private ServiceRepository $services) {}

    public function exists(ServiceId $id): bool
    {
        return $this->services->exists($id);
    }
}
