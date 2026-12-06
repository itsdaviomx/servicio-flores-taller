<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use Workshop\Shared\Domain\InvalidValue;

/** Dónde se hace el trabajo: el carro sale al taller del maestro, o el maestro viene. */
enum VehicleLocation: string
{
    case Collaborator = 'collaborator';
    case Shop = 'shop';

    public static function fromInput(?string $value): self
    {
        if ($value === null || trim($value) === '') {
            throw InvalidValue::because('Falta dónde se hace el trabajo.');
        }

        return self::tryFrom($value) ?? throw InvalidValue::because('Usa collaborator (el carro sale) o shop (el maestro viene).');
    }
}
