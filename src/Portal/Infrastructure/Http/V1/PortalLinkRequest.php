<?php

declare(strict_types=1);

namespace Workshop\Portal\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;

/** Generar un link no lleva datos: el cuerpo es `{}`. */
final class PortalLinkRequest extends ApiRequest
{
    public function rules(): array
    {
        return [];
    }
}
