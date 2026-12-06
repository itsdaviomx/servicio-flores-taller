<?php

declare(strict_types=1);

namespace Workshop\Photos\Application\Queries;

use DateTimeImmutable;

/** Lectura plana de una foto. Las rutas de los archivos no salen en la API. */
final readonly class PhotoView
{
    public function __construct(
        public string $id,
        public string $vehicleId,
        public ?string $workOrderId,
        public ?string $quoteId,
        public string $kind,
        public int $width,
        public int $height,
        public int $bytes,
        public bool $visibleToCustomer,
        public DateTimeImmutable $takenAt,
        public DateTimeImmutable $createdAt,
        public string $path,
        public string $thumbnailPath,
    ) {}
}
