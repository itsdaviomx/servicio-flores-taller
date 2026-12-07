<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

use DateTimeImmutable;
use Workshop\Shared\Domain\InvalidValue;

/**
 * Evidencia de una decisión: qué se decidió, por qué canal, cuándo y sobre
 * qué versión exacta de la cotización (la que el cliente vio).
 */
final readonly class QuoteDecision
{
    public const REASON_MAX = 255;

    public function __construct(
        public DecisionOutcome $outcome,
        public DecisionChannel $channel,
        public ?string $reason,
        public int $quoteVersion,
        public DateTimeImmutable $decidedAt,
        /** IP y navegador, cuando decidió en el portal. */
        public ?DecisionEvidence $evidence = null,
    ) {
        if ($outcome === DecisionOutcome::Accepted && $reason !== null) {
            throw InvalidValue::because('El motivo solo se indica al rechazar.');
        }
    }

    /** Motivo del rechazo: opcional, hasta 255 caracteres. */
    public static function reason(?string $value): ?string
    {
        $value = $value === null ? '' : trim($value);

        if (mb_strlen($value) > self::REASON_MAX) {
            throw InvalidValue::because(sprintf('El motivo admite hasta %d caracteres.', self::REASON_MAX));
        }

        return $value === '' ? null : $value;
    }
}
