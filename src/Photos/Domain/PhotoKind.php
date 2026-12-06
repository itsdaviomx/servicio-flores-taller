<?php

declare(strict_types=1);

namespace Workshop\Photos\Domain;

use Workshop\Shared\Domain\InvalidValue;

/**
 * Para qué se tomó la foto. Las de una cotización documentan el daño al
 * cotizar; las de una orden, cómo llegó el carro, cómo va y cómo se entregó.
 */
enum PhotoKind: string
{
    case Quote = 'quote';
    case Intake = 'intake';
    case Progress = 'progress';
    case Delivery = 'delivery';

    /** Tipo de una foto de orden: recepción, avance o entrega. */
    public static function forOrder(?string $value): self
    {
        $value = $value === null ? '' : trim($value);

        if ($value === '') {
            throw InvalidValue::because('Falta el tipo de foto.');
        }

        $kind = self::tryFrom($value);

        return $kind !== null && $kind->belongsToOrders()
            ? $kind
            : throw InvalidValue::because('En una orden usa intake (recepción), progress (avance) o delivery (entrega).');
    }

    /** Tipo de una foto de cotización: siempre `quote`, se envíe o no. */
    public static function forQuote(?string $value): self
    {
        $value = $value === null ? '' : trim($value);

        return $value === '' || $value === self::Quote->value
            ? self::Quote
            : throw InvalidValue::because('Las fotos de una cotización son de tipo quote.');
    }

    public function belongsToOrders(): bool
    {
        return $this !== self::Quote;
    }

    public function label(): string
    {
        return match ($this) {
            self::Quote => 'Al cotizar',
            self::Intake => 'Recepción',
            self::Progress => 'Avance',
            self::Delivery => 'Entrega',
        };
    }
}
