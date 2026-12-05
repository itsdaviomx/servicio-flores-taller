<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

use Workshop\Shared\Domain\InvalidValue;

/** Lo que el cliente decidió sobre una cotización. */
enum DecisionOutcome: string
{
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public static function fromInput(?string $value): self
    {
        $value = $value === null ? '' : trim($value);

        if ($value === '') {
            throw InvalidValue::because('Falta la decisión: usa accepted o rejected.');
        }

        return self::tryFrom($value) ?? throw InvalidValue::because('Usa accepted o rejected.');
    }

    public function status(): QuoteStatus
    {
        return match ($this) {
            self::Accepted => QuoteStatus::Accepted,
            self::Rejected => QuoteStatus::Rejected,
        };
    }
}
