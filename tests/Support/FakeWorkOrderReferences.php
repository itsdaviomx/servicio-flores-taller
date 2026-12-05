<?php

declare(strict_types=1);

namespace Tests\Support;

use Workshop\Catalog\Domain\ServiceId;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\WorkOrders\Application\CatalogServices;
use Workshop\WorkOrders\Application\ConvertibleQuotes;
use Workshop\WorkOrders\Application\QuoteToConvert;
use Workshop\WorkOrders\Application\VehicleOwners;

/** Vehículos con su dueño, servicios vigentes y cotizaciones, para los casos de uso de órdenes. */
final class FakeWorkOrderReferences implements CatalogServices, ConvertibleQuotes, VehicleOwners
{
    /**
     * @param  array<string, string>  $owners  vehículo => cliente
     * @param  list<string>  $services
     * @param  array<string, QuoteToConvert>  $quotes
     */
    public function __construct(
        public array $owners = [],
        public array $services = [],
        public array $quotes = [],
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

    public function find(QuoteId $id): ?QuoteToConvert
    {
        return $this->quotes[$id->toString()] ?? null;
    }
}
