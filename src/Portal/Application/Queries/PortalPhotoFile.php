<?php

declare(strict_types=1);

namespace Workshop\Portal\Application\Queries;

/** Dónde está en el disco una foto que el cliente sí puede ver. */
final readonly class PortalPhotoFile
{
    public function __construct(
        public string $id,
        public string $path,
        public string $thumbnailPath,
    ) {}
}
