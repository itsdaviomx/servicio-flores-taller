<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Shared\Domain\InvalidValue;

/**
 * Etapas de una orden, en el orden en que pasa el carro por el taller.
 *
 * No todo trabajo pasa por todas (un pulido va de recibida a acabado): se
 * puede avanzar a cualquier etapa posterior. Regresar es retrabajo y pide
 * el motivo; cancelar también. Entregada y cancelada son finales.
 */
enum WorkOrderStatus: string
{
    case Received = 'received';
    case Bodywork = 'bodywork';
    case Prep = 'prep';
    case Paint = 'paint';
    case Finishing = 'finishing';
    case Ready = 'ready';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public static function fromInput(?string $value): self
    {
        $value = $value === null ? '' : trim($value);

        if ($value === '') {
            throw InvalidValue::because('Falta la etapa.');
        }

        return self::tryFrom($value) ?? throw InvalidValue::because(
            'Usa received, bodywork, prep, paint, finishing, ready, delivered o cancelled.',
        );
    }

    /** @return list<self> las que siguen en el taller */
    public static function open(): array
    {
        return array_values(array_filter(self::cases(), fn (self $status): bool => ! $status->isClosed()));
    }

    /** Entregada o cancelada: la orden ya no cambia. */
    public function isClosed(): bool
    {
        return $this === self::Delivered || $this === self::Cancelled;
    }

    /**
     * Reglas para pasar de esta etapa a otra: regresar y cancelar piden el
     * motivo. Que la orden siga abierta lo revisa la orden.
     */
    public function checkTransition(self $target, ?string $note): void
    {
        if ($note !== null) {
            return;
        }

        if ($target === self::Cancelled) {
            throw InvalidValue::because('Escribe por qué se cancela.');
        }

        if ($target->comesBefore($this)) {
            throw InvalidValue::because(sprintf('Regresar a «%s» es retrabajo: escribe el motivo.', $target->label()));
        }
    }

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Recibida',
            self::Bodywork => 'Hojalatería',
            self::Prep => 'Preparación',
            self::Paint => 'Pintura',
            self::Finishing => 'Acabado',
            self::Ready => 'Lista para entregar',
            self::Delivered => 'Entregada',
            self::Cancelled => 'Cancelada',
        };
    }

    private function comesBefore(self $other): bool
    {
        return array_search($this, self::cases(), true) < array_search($other, self::cases(), true);
    }
}
