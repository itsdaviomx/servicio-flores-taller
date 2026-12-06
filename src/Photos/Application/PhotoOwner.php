<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

use DateTimeImmutable;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Photos\Domain\Photo;
use Workshop\Photos\Domain\PhotoFile;
use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoKind;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** De quién es la foto: una orden o una cotización, y de qué vehículo. */
final readonly class PhotoOwner
{
    public function __construct(
        public WorkOrderId|QuoteId $id,
        public VehicleId $vehicleId,
    ) {}

    /** El tipo enviado, según el dueño: recepción, avance o entrega en una orden; `quote` en una cotización. */
    public function kindFrom(?string $value): PhotoKind
    {
        return $this->id instanceof WorkOrderId ? PhotoKind::forOrder($value) : PhotoKind::forQuote($value);
    }

    public function newPhoto(PhotoId $id, PhotoKind $kind, PhotoFile $file, bool $visibleToCustomer, DateTimeImmutable $takenAt): Photo
    {
        return $this->id instanceof WorkOrderId
            ? Photo::ofOrder($id, $this->vehicleId, $this->id, $kind, $file, $visibleToCustomer, $takenAt)
            : Photo::ofQuote($id, $this->vehicleId, $this->id, $file, $visibleToCustomer, $takenAt);
    }
}
