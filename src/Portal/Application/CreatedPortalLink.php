<?php

declare(strict_types=1);

namespace Workshop\Portal\Application;

use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Portal\Domain\PortalToken;

/** El link recién creado y su token: la única vez que el token existe fuera de la URL. */
final readonly class CreatedPortalLink
{
    public function __construct(
        public PortalLinkId $id,
        public PortalToken $token,
    ) {}
}
