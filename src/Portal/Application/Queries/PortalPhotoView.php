<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

use DateTimeImmutable;

final readonly class PortalPhotoView
{
    public function __construct(
        public string $id,
        public string $kind,
        public int $width,
        public int $height,
        public DateTimeImmutable $takenAt,
    ) {}
}
