<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

use Workshop\Customers\Domain\VehicleId;
use Workshop\Photos\Domain\PhotoFile;
use Workshop\Photos\Domain\PhotoId;

/** Puerto: dónde se guardan los archivos de las fotos, fuera de `public/`. */
interface PhotoFiles
{
    public function store(PhotoId $id, VehicleId $vehicleId, ProcessedPhoto $photo): PhotoFile;

    /** Borra la foto y su miniatura; si ya no estaban, no pasa nada. */
    public function delete(PhotoFile $file): void;
}
