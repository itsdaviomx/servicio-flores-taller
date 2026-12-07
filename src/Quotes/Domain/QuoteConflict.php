<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidState;

/** La operación no aplica a la cotización en su estado actual. HTTP 409. */
final class QuoteConflict extends InvalidState
{
    private function __construct(string $message, private readonly string $stableCode)
    {
        parent::__construct($message);
    }

    /** Un PUT con el ID de una cotización dada de baja no la revive. */
    public static function deleted(QuoteId $id): self
    {
        return new self(sprintf('La cotización %s fue dada de baja; su ID no se puede reutilizar.', $id->toString()), 'QUOTE_DELETED');
    }

    /** PUT repetido con otros datos: el alta no reemplaza en silencio. */
    public static function alreadyExists(QuoteId $id): self
    {
        return new self(sprintf(
            'La cotización %s ya existe con otros datos. Para cambiarla usa PATCH o PUT /items con If-Match.',
            $id->toString(),
        ), 'QUOTE_ALREADY_EXISTS');
    }

    public static function locked(QuoteStatus $status): self
    {
        return new self(sprintf('La cotización ya está %s; no se puede cambiar.', mb_strtolower($status->label())), 'QUOTE_LOCKED');
    }

    /** Pasó su vigencia: el mismo código que una marcada como vencida. */
    public static function expired(CalendarDate $validUntil): self
    {
        // 2026-12-05 → 05/12/2026: el mensaje también lo lee el cliente en el portal.
        $date = implode('/', array_reverse(explode('-', $validUntil->toString())));

        return new self(sprintf('La cotización venció el %s; ya no se puede aceptar ni rechazar.', $date), 'QUOTE_LOCKED');
    }

    public static function notDraft(QuoteStatus $status): self
    {
        return new self(sprintf(
            'Solo se dan de baja los borradores; esta cotización ya está %s.',
            mb_strtolower($status->label()),
        ), 'QUOTE_NOT_DRAFT');
    }

    /** Aceptada o rechazada es definitivo: la decisión no se cambia ni se repite. */
    public static function alreadyDecided(QuoteStatus $status): self
    {
        return new self(sprintf(
            'La cotización ya está %s; esa decisión es definitiva.',
            mb_strtolower($status->label()),
        ), 'QUOTE_ALREADY_DECIDED');
    }

    public static function withoutItems(): self
    {
        return new self('Una cotización sin partidas no se puede aceptar.', 'QUOTE_WITHOUT_ITEMS');
    }

    /** El cliente no debe recibir una cotización vacía. */
    public static function emptyToSend(): self
    {
        return new self('Agrega al menos una partida antes de mandarle la cotización al cliente.', 'QUOTE_WITHOUT_ITEMS');
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
