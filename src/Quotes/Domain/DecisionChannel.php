<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

/** Dónde decidió el cliente: en el taller (lo registra el personal) o en el portal. */
enum DecisionChannel: string
{
    case InPerson = 'in_person';
    case Portal = 'portal';

    public function label(): string
    {
        return match ($this) {
            self::InPerson => 'En persona',
            self::Portal => 'Desde el portal',
        };
    }
}
