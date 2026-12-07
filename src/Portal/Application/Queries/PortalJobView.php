<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

use DateTimeImmutable;

/** Todo lo que muestra el portal de un trabajo. */
final readonly class PortalJobView
{
    /** @param  list<PortalPhotoView>  $photos */
    public function __construct(
        public string $customerName,
        public string $vehicleMake,
        public string $vehicleModel,
        public ?int $vehicleYear,
        public ?string $vehicleColor,
        public ?string $vehiclePlate,
        public ?PortalQuoteView $quote,
        public ?PortalOrderView $workOrder,
        public array $photos,
        public ?DateTimeImmutable $expiresAt,
    ) {}
}
