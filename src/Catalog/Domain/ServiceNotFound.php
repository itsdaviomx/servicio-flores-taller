<?php

declare(strict_types=1);

namespace Workshop\Catalog\Domain;

use Workshop\Shared\Domain\NotFound;

final class ServiceNotFound extends NotFound
{
    public static function withId(ServiceId $id): self
    {
        return new self(sprintf('No existe el servicio %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'SERVICE_NOT_FOUND';
    }
}
