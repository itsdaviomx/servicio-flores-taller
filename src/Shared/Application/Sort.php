<?php

declare(strict_types=1);

namespace Workshop\Shared\Application;

use BackedEnum;

/**
 * Un criterio de orden: campo (enum del módulo) y dirección.
 *
 * @template-covariant TField of BackedEnum
 */
final readonly class Sort
{
    /** @param  TField  $field */
    public function __construct(
        public BackedEnum $field,
        public bool $descending = false,
    ) {}
}
