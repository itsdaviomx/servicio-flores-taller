<?php

declare(strict_types=1);

namespace Workshop\Quotes\Application;

use Workshop\Quotes\Domain\QuoteId;
use Workshop\Shared\Application\IdGenerator;

/** Alta con ID del servidor (POST): la misma alta que el PUT, con un UUID nuevo. */
final readonly class RegisterQuote
{
    public function __construct(
        private PutQuote $put,
        private IdGenerator $ids,
    ) {}

    public function handle(QuoteInput $input): QuoteId
    {
        $id = QuoteId::fromString($this->ids->next());
        $this->put->handle($id, $input);

        return $id;
    }
}
