<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

/**
 * Ciclo de una cotización. Se edita mientras es borrador o está enviada
 * (cada cambio sube la versión: el cliente acepta exactamente lo que vio);
 * aceptada, rechazada o vencida ya no cambia.
 */
enum QuoteStatus: string
{
    case Draft = 'draft';
    case Sent = 'sent';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';

    public function allowsChanges(): bool
    {
        return $this === self::Draft || $this === self::Sent;
    }

    /** Aceptar o rechazar: lo mismo que admite cambios (borrador o enviada). */
    public function allowsDecision(): bool
    {
        return $this->allowsChanges();
    }

    public function isDecided(): bool
    {
        return $this === self::Accepted || $this === self::Rejected;
    }

    /** Solo un borrador se da de baja: lo enviado ya lo vio el cliente. */
    public function allowsDeletion(): bool
    {
        return $this === self::Draft;
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Borrador',
            self::Sent => 'Enviada',
            self::Accepted => 'Aceptada',
            self::Rejected => 'Rechazada',
            self::Expired => 'Vencida',
        };
    }
}
