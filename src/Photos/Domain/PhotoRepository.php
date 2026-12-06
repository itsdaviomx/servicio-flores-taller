<?php

declare(strict_types=1);

namespace Workshop\Photos\Domain;

/** Puerto de salida: dónde viven los datos de las fotos (no sus archivos). */
interface PhotoRepository
{
    public function find(PhotoId $id): ?Photo;

    /** Alta o actualización. */
    public function save(Photo $photo): void;

    /** Baja definitiva: una foto borrada no es historial que haya que conservar. */
    public function delete(PhotoId $id): void;
}
