<?php

declare(strict_types=1);

namespace Workshop\Photos\Application;

/**
 * Lo que llega al subir una foto: el archivo temporal y sus datos tal como
 * se enviaron; el caso de uso los valida.
 */
final readonly class PhotoInput
{
    public function __construct(
        public string $filePath,
        public ?string $kind,
        public bool $visibleToCustomer,
        public ?string $takenAt,
    ) {}
}
