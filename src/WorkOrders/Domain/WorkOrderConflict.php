<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Domain;

use Workshop\Shared\Domain\InvalidState;

/** La operación no aplica a la orden (o a la cotización que se convierte). HTTP 409. */
final class WorkOrderConflict extends InvalidState
{
    private function __construct(string $message, private readonly string $stableCode)
    {
        parent::__construct($message);
    }

    /** Entregada o cancelada: ya no cambia ni de datos ni de etapa. */
    public static function closed(WorkOrderStatus $status): self
    {
        return new self(sprintf('La orden ya está %s; no se puede cambiar.', mb_strtolower($status->label())), 'WORK_ORDER_CLOSED');
    }

    /** No se entrega un carro que no está: primero regresa del taller del colaborador. */
    public static function vehicleAtCollaborator(string $collaborator): self
    {
        return new self(sprintf(
            'El carro sigue con %s. Registra que regresó antes de entregarlo.',
            $collaborator,
        ), 'VEHICLE_AT_COLLABORATOR');
    }

    /** @param  string  $status  estado de la cotización, como se muestra ("Borrador") */
    public static function quoteNotAccepted(string $status): self
    {
        return new self(sprintf(
            'Solo se convierte en orden una cotización aceptada; su estado es «%s».',
            $status,
        ), 'QUOTE_NOT_ACCEPTED');
    }

    /** Una cotización se convierte en una sola orden. */
    public static function quoteAlreadyConverted(WorkOrderNumber $number): self
    {
        return new self(sprintf('Esta cotización ya se convirtió en la orden %s.', $number->toString()), 'QUOTE_ALREADY_CONVERTED');
    }

    public static function vehicleDeleted(): self
    {
        return new self('El vehículo de esta cotización fue dado de baja; no se le puede abrir una orden.', 'VEHICLE_DELETED');
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
