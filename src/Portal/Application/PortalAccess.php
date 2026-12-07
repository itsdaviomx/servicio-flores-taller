<?php

declare(strict_types=1);

namespace Workshop\Portal\Application;

use Workshop\Portal\Domain\PortalLink;
use Workshop\Portal\Domain\PortalLinkId;
use Workshop\Portal\Domain\PortalLinkRepository;
use Workshop\Portal\Domain\PortalToken;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Domain\InvalidValue;

/**
 * Quién entra al portal. El cliente cambia el token del link por una
 * sesión (`open`); después la sesión guarda solo el ID del link, que se vuelve a
 * revisar en cada petición (`current`): revocar o vencer corta el acceso
 * al momento.
 */
final readonly class PortalAccess
{
    public function __construct(
        private PortalLinkRepository $links,
        private PortalJobs $jobs,
        private Clock $clock,
    ) {}

    /** El link del token si sirve; null si no existe, se revocó o venció (sin decir cuál). */
    public function open(string $token): ?PortalLinkId
    {
        $token = PortalToken::tryFrom($token);
        $link = $token === null ? null : $this->links->findByTokenHash($token->hash());

        if ($link === null || ! $this->isActive($link)) {
            return null;
        }

        $link->open($this->clock->now());
        $this->links->save($link);

        return $link->id();
    }

    /** El link de la sesión, si sigue sirviendo. */
    public function current(?string $id): ?PortalLink
    {
        if ($id === null) {
            return null;
        }

        try {
            $link = $this->links->find(PortalLinkId::fromString($id));
        } catch (InvalidValue) {
            return null;
        }

        return $link !== null && $this->isActive($link) ? $link : null;
    }

    private function isActive(PortalLink $link): bool
    {
        return $link->isActive($this->jobs->closedAt($link->job()), $this->clock->now());
    }
}
