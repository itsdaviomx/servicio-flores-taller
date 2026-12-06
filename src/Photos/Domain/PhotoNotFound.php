<?php

declare(strict_types=1);

namespace Workshop\Photos\Domain;

use Workshop\Shared\Domain\NotFound;

final class PhotoNotFound extends NotFound
{
    public static function withId(PhotoId $id): self
    {
        return new self(sprintf('No existe la foto %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'PHOTO_NOT_FOUND';
    }
}
