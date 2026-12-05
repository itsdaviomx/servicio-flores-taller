<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use DateTimeImmutable;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Text;

/**
 * Un paso en el historial de la orden: de qué etapa a cuál, si quedó en
 * espera y por qué. La nota puede ser visible para el cliente en el portal.
 * El primero (al recibir el carro) no tiene etapa anterior.
 */
final readonly class StatusChange
{
    public const MAX_NOTE = 255;

    public function __construct(
        public ?WorkOrderStatus $from,
        public WorkOrderStatus $to,
        public ?HoldReason $holdReason,
        public ?string $note,
        public bool $visibleToCustomer,
        public DateTimeImmutable $at,
    ) {
        if ($visibleToCustomer && $note === null) {
            throw InvalidValue::because('Escribe la nota que verá el cliente.');
        }
    }

    public static function note(?string $value): ?string
    {
        return Text::optional($value, self::MAX_NOTE, 'la nota');
    }
}
