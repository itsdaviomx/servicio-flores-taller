<?php

declare(strict_types=1);

namespace Workshop\Quotes\Domain;

use Workshop\Shared\Domain\NotFound;

final class QuoteNotFound extends NotFound
{
    public static function withId(QuoteId $id): self
    {
        return new self(sprintf('No existe la cotización %s.', $id->toString()));
    }

    public function errorCode(): string
    {
        return 'QUOTE_NOT_FOUND';
    }
}
