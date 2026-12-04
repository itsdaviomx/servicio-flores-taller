<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Application\CatalogServices;
use Workshop\Quotes\Application\VehicleOwners;

/** Vehículos con su dueño y servicios vigentes, para los casos de uso de cotizaciones. */
final class FakeQuoteReferences implements CatalogServices, VehicleOwners
{
    /**
     * @param  array<string, string>  $owners  vehículo => cliente
     * @param  list<string>  $services
     */
    public function __construct(
        public array $owners = [],
        public array $services = [],
    ) {}

    public function ownerOf(VehicleId $vehicle): ?CustomerId
    {
        $owner = $this->owners[$vehicle->toString()] ?? null;

        return $owner === null ? null : CustomerId::fromString($owner);
    }

    public function exists(ServiceId $id): bool
    {
        return in_array($id->toString(), $this->services, true);
    }
}
