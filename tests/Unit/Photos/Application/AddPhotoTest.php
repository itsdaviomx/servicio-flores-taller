<?php

declare(strict_types=1);

use Tests\Support\FixedClock;
use Tests\Support\Ids;
use Tests\Support\SequentialIdGenerator;
use Workshop\Customers\Domain\VehicleId;
use Workshop\Photos\Application\AddPhoto;
use Workshop\Photos\Application\PhotoFiles;
use Workshop\Photos\Application\PhotoInput;
use Workshop\Photos\Application\PhotoOwner;
use Workshop\Photos\Application\PhotoOwners;
use Workshop\Photos\Application\PhotoProcessor;
use Workshop\Photos\Application\ProcessedPhoto;
use Workshop\Photos\Domain\Photo;
use Workshop\Photos\Domain\PhotoFile;
use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoKind;
use Workshop\Photos\Domain\PhotoRepository;
use Workshop\Quotes\Domain\QuoteId;
use Workshop\Quotes\Domain\QuoteNotFound;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Archivos guardados en memoria: se puede revisar qué quedó. */
final class MemoryPhotoFiles implements PhotoFiles
{
    /** @var array<string, true> */
    public array $stored = [];

    public function store(PhotoId $id, VehicleId $vehicleId, ProcessedPhoto $photo): PhotoFile
    {
        $file = new PhotoFile("photos/{$id->toString()}.jpg", "photos/{$id->toString()}-thumb.jpg", $photo->width, $photo->height, strlen($photo->image));
        $this->stored[$file->path] = true;

        return $file;
    }

    public function delete(PhotoFile $file): void
    {
        unset($this->stored[$file->path]);
    }
}

final class MemoryPhotoRepository implements PhotoRepository
{
    /** @var array<string, Photo> */
    public array $photos = [];

    public bool $failOnSave = false;

    public function find(PhotoId $id): ?Photo
    {
        return $this->photos[$id->toString()] ?? null;
    }

    public function save(Photo $photo): void
    {
        if ($this->failOnSave) {
            throw new RuntimeException('Se cayó la base.');
        }

        $this->photos[$photo->id()->toString()] = $photo;
    }

    public function delete(PhotoId $id): void
    {
        unset($this->photos[$id->toString()]);
    }
}

function addPhoto(MemoryPhotoRepository $photos, MemoryPhotoFiles $files, bool $imageIsValid = true): AddPhoto
{
    $owners = new class implements PhotoOwners
    {
        public function order(WorkOrderId $id): ?PhotoOwner
        {
            return new PhotoOwner($id, VehicleId::fromString(Ids::VERSA));
        }

        public function quote(QuoteId $id): ?PhotoOwner
        {
            return $id->toString() === Ids::QUOTE ? new PhotoOwner($id, VehicleId::fromString(Ids::VERSA)) : null;
        }
    };

    $processor = new class($imageIsValid) implements PhotoProcessor
    {
        public function __construct(private bool $valid) {}

        public function process(string $path): ProcessedPhoto
        {
            return $this->valid ? new ProcessedPhoto('jpeg', 'thumb', 2048, 1536) : throw InvalidValue::because('No es una imagen.');
        }
    };

    return new AddPhoto($owners, $processor, $files, $photos, new SequentialIdGenerator(Ids::PHOTO), new FixedClock('2026-12-05', '10:30:00'));
}

it('guarda la foto de la orden con el vehículo de la orden', function () {
    $photos = new MemoryPhotoRepository;
    $files = new MemoryPhotoFiles;

    $id = addPhoto($photos, $files)->toOrder(WorkOrderId::fromString(Ids::ORDER), new PhotoInput('/tmp/x', 'intake', true, null));

    $photo = $photos->find($id);
    expect($photo?->vehicleId()->toString())->toBe(Ids::VERSA)
        ->and($photo?->kind())->toBe(PhotoKind::Intake)
        ->and($photo?->isVisibleToCustomer())->toBeTrue()
        ->and($photo?->takenAt()->format(DATE_ATOM))->toBe('2026-12-05T10:30:00-06:00')
        ->and($files->stored)->toHaveKey('photos/'.Ids::PHOTO.'.jpg');
});

it('si los datos no se guardan, borra el archivo que ya había subido', function () {
    $photos = new MemoryPhotoRepository;
    $photos->failOnSave = true;
    $files = new MemoryPhotoFiles;

    expect(fn () => addPhoto($photos, $files)->toOrder(WorkOrderId::fromString(Ids::ORDER), new PhotoInput('/tmp/x', 'intake', false, null)))
        ->toThrow(RuntimeException::class, 'Se cayó la base.')
        ->and($files->stored)->toBe([]);
});

it('junta los errores de tipo, fecha y archivo, y no guarda nada', function () {
    $photos = new MemoryPhotoRepository;
    $files = new MemoryPhotoFiles;

    try {
        addPhoto($photos, $files, imageIsValid: false)
            ->toOrder(WorkOrderId::fromString(Ids::ORDER), new PhotoInput('/tmp/x', null, false, 'ayer'));
        test()->fail('Debió rechazarse.');
    } catch (InvalidInput $error) {
        expect(array_keys($error->errors()))->toBe(['kind', 'takenAt', 'file']);
    }

    expect($files->stored)->toBe([])->and($photos->photos)->toBe([]);
});

it('una cotización que no existe es 404', function () {
    expect(fn () => addPhoto(new MemoryPhotoRepository, new MemoryPhotoFiles)
        ->toQuote(QuoteId::fromString(Ids::OTHER_QUOTE), new PhotoInput('/tmp/x', null, false, null)))
        ->toThrow(QuoteNotFound::class);
});
