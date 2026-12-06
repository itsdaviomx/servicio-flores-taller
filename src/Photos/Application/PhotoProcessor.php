<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

use Workshop\Shared\Domain\InvalidValue;

/**
 * Puerto: convierte lo que se subió en una foto segura y ligera. La vuelve
 * a codificar (sin metadatos: ni ubicación ni modelo del teléfono),
 * endereza la orientación de la cámara y la reduce, con su miniatura.
 */
interface PhotoProcessor
{
    /** @throws InvalidValue si no es una imagen que se pueda usar */
    public function process(string $path): ProcessedPhoto;
}
