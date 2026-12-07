<?php

declare(strict_types=1);

namespace Workshop\Portal\Domain;

use Workshop\Shared\Domain\NotFound;

final class PortalLinkNotFound extends NotFound
{
    public static function withId(PortalLinkId $id): self
    {
        return new self(sprintf('No existe el link %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'PORTAL_LINK_NOT_FOUND';
    }
}
