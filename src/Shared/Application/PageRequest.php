<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

use Workshop\Shared\Domain\InvalidValue;

/** Página pedida: la primera es la 1; de 1 a 100 elementos por página. */
final readonly class PageRequest
{
    public const DEFAULT_SIZE = 20;

    public const MAX_SIZE = 100;

    public function __construct(
        public int $page = 1,
        public int $perPage = self::DEFAULT_SIZE,
    ) {
        if ($page < 1) {
            throw InvalidValue::because('La página debe ser 1 o mayor.');
        }

        if ($perPage < 1 || $perPage > self::MAX_SIZE) {
            throw InvalidValue::because(sprintf('El tamaño de página va de 1 a %d.', self::MAX_SIZE));
        }
    }

    public function offset(): int
    {
        return ($this->page - 1) * $this->perPage;
    }
}
