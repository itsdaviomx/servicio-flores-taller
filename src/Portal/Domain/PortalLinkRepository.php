<?php

declare(strict_types=1);

namespace Workshop\Portal\Domain;

interface PortalLinkRepository
{
    public function find(PortalLinkId $id): ?PortalLink;

    public function findByTokenHash(string $tokenHash): ?PortalLink;

    public function save(PortalLink $link): void;
}
