<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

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

    public static function notDraft(QuoteStatus $status): self
    {
        return new self(sprintf(
            'Solo se dan de baja los borradores; esta cotización ya está %s.',
            mb_strtolower($status->label()),
        ), 'QUOTE_NOT_DRAFT');
    }

    public function errorCode(): string
    {
        return $this->stableCode;
    }
}
