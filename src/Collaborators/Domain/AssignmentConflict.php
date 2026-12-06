<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Domain;

use Workshop\Shared\Domain\InvalidState;

/** La asignación o su orden no admiten la operación. HTTP 409. */
final class AssignmentConflict extends InvalidState
{
    private function __construct(string $message, private readonly string $stableCode)
    {
        parent::__construct($message);
    }

    /** Terminada o cancelada: queda como historia. */
    public static function closed(AssignmentStatus $status): self
    {
        return new self(sprintf('Esta asignación ya está %s; no se puede cambiar.', mb_strtolower($status->label())), 'ASSIGNMENT_CLOSED');
    }

    /** @param  string  $status  etapa de la orden, como se muestra ("Entregada") */
    public static function orderClosed(string $orderNumber, string $status): self
    {
        return new self(sprintf('La orden %s ya está %s; no se le mandan trabajos.', $orderNumber, mb_strtolower($status)), 'WORK_ORDER_CLOSED');
    }

    /** Un carro está en un solo lugar: primero regresa, luego sale a otro taller. */
    public static function vehicleAlreadyOut(string $orderNumber, string $collaboratorName): self
    {
        return new self(sprintf(
            'El carro de la orden %s ya está con %s. Registra que regresó antes de mandarlo a otro taller.',
            $orderNumber,
            $collaboratorName,
        ), 'VEHICLE_ALREADY_OUT');
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
