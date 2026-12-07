<?php

declare(strict_types=1);

namespace Workshop\Portal\Domain;

use Workshop\Shared\Domain\InvalidState;

/** Un trabajo cerrado hace más de 30 días: un link nuevo nacería vencido. */
final class PortalJobClosed extends InvalidState
{
    public static function create(): self
    {
        return new self(sprintf(
            'Este trabajo se cerró hace más de %d días: el link ya no le serviría al cliente.',
            PortalLink::DAYS_AFTER_CLOSE,
        ));
    }

    public function errorCode(): string
    {
        return 'PORTAL_JOB_CLOSED';
    }
}
