<?php

declare(strict_types=1);

namespace Workshop\Portal\Domain;

use Workshop\Shared\Domain\InvalidState;

/** Una orden que no salió de una cotización no tiene nada que aceptar. */
final class PortalJobWithoutQuote extends InvalidState
{
    public static function create(): self
    {
        return new self('Este trabajo no tiene una cotización que aceptar o rechazar.');
    }

    public function errorCode(): string
    {
        return 'PORTAL_WITHOUT_QUOTE';
    }
}
