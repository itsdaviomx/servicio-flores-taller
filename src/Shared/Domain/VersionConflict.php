<?php

declare(strict_types=1);

namespace Workshop\Shared\Domain;

/**
 * Concurrencia optimista: alguien cambió el recurso desde que se leyó la
 * versión que se quiere modificar. HTTP 412: hay que volver a cargarlo.
 */
final class VersionConflict extends DomainError
{
    /** @param  string  $resource  con artículo y en mayúscula: "La cotización" */
    public static function on(string $resource, int $expected, int $current): self
    {
        return new self(sprintf(
            // Sin "la/lo abriste": sirve igual para "La orden" que para "El pago".
            '%s cambió mientras lo editabas (tenías la versión %d; ahora es la %d). Vuelve a cargar la versión actual.',
            $resource,
            $expected,
            $current,
        ));
    }

    public function errorCode(): string
    {
        return 'PRECONDITION_FAILED';
    }
}
