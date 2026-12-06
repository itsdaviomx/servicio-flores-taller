<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

use Workshop\Photos\Domain\PhotoId;
use Workshop\Photos\Domain\PhotoNotFound;
use Workshop\Photos\Domain\PhotoRepository;

/** Borra la foto: sus datos y sus archivos. No se puede deshacer. */
final readonly class DeletePhoto
{
    public function __construct(
        private PhotoRepository $photos,
        private PhotoFiles $files,
    ) {}

    public function handle(PhotoId $id): void
    {
        $photo = $this->photos->find($id) ?? throw PhotoNotFound::withId($id);

        $this->photos->delete($id);
        $this->files->delete($photo->file());
    }
}
