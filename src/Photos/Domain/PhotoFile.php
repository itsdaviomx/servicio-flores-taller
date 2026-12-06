<?php

declare(strict_types=1);

namespace Workshop\Photos\Domain;

/**
 * El archivo ya comprimido de una foto y su miniatura, guardados fuera de
 * `public/`. Las rutas son relativas al almacenamiento privado.
 */
final readonly class PhotoFile
{
    public function __construct(
        public string $path,
        public string $thumbnailPath,
        public int $width,
        public int $height,
        public int $bytes,
    ) {}
}
