<?php

declare(strict_types=1);

namespace Workshop\Photos\Infrastructure;

use Illuminate\Contracts\Filesystem\Filesystem;
use RuntimeException;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Photos\Application\PhotoFiles;
use Workshop\Photos\Application\ProcessedPhoto;
use Workshop\Photos\Domain\PhotoFile;
use Workshop\Photos\Domain\PhotoId;

/**
 * Guarda las fotos en el disco privado de Laravel (`storage/app/private`),
 * una carpeta por vehículo: `photos/{vehículo}/{foto}.jpg` y su miniatura
 * `{foto}-thumb.jpg`. Nada de esto queda bajo `public/`: se sirven solo por
 * la API, con sesión.
 */
final readonly class StoragePhotoFiles implements PhotoFiles
{
    public function __construct(private Filesystem $disk) {}

    public function store(PhotoId $id, VehicleId $vehicleId, ProcessedPhoto $photo): PhotoFile
    {
        $folder = 'photos/'.$vehicleId->toString();
        $path = "{$folder}/{$id->toString()}.jpg";
        $thumbnailPath = "{$folder}/{$id->toString()}-thumb.jpg";

        if (! $this->disk->put($path, $photo->image) || ! $this->disk->put($thumbnailPath, $photo->thumbnail)) {
            $this->disk->delete([$path, $thumbnailPath]);

            throw new RuntimeException("No se pudo guardar la foto {$path}.");
        }

        return new PhotoFile($path, $thumbnailPath, $photo->width, $photo->height, strlen($photo->image));
    }

    public function delete(PhotoFile $file): void
    {
        $this->disk->delete([$file->path, $file->thumbnailPath]);
    }
}
