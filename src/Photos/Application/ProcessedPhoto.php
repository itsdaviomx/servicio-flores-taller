<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

/** La foto ya lista para guardar: JPEG reducido, su miniatura y medidas. */
final readonly class ProcessedPhoto
{
    public function __construct(
        public string $image,
        public string $thumbnail,
        public int $width,
        public int $height,
    ) {}
}
