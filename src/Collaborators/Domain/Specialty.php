<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use Workshop\Shared\Domain\InvalidValue;

/** El oficio del maestro: sirve para encontrar a quién mandarle cada trabajo. */
enum Specialty: string
{
    case Bodywork = 'bodywork';
    case Paint = 'paint';
    case Mechanical = 'mechanical';
    case Upholstery = 'upholstery';
    case Glass = 'glass';
    case Other = 'other';

    public static function fromInput(?string $value): self
    {
        if ($value === null || trim($value) === '') {
            throw InvalidValue::because('Falta la especialidad.');
        }

        return self::tryFrom($value)
            ?? throw InvalidValue::because('Usa bodywork, paint, mechanical, upholstery, glass u other.');
    }
}
