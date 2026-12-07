<?php

declare(strict_types=1);

namespace Workshop\Portal\Application;

use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Portal\Domain\PortalLinkNotFound;
use Workshop\Portal\Domain\PortalLinkRepository;
use Workshop\Shared\Application\Clock;

/** El link deja de abrir el portal, también para quien ya lo tiene abierto. */
final readonly class RevokePortalLink
{
    public function __construct(
        private PortalLinkRepository $links,
        private Clock $clock,
    ) {}

    public function handle(PortalLinkId $id): void
    {
        $link = $this->links->find($id) ?? throw PortalLinkNotFound::withId($id);
        $link->revoke($this->clock->now());
        $this->links->save($link);
    }
}
