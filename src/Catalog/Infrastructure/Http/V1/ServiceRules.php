<?php

declare(strict_types=1);

namespace Workshop\Catalog\Infrastructure\Http\V1;

/** Tipos del cuerpo de un servicio, compartidos por POST y PATCH. */
final class ServiceRules
{
    /** @return array<string, list<string>> */
    public static function forCreate(): array
    {
        return [
            'name' => ['nullable', 'string'],
            'category' => ['nullable', 'string'],
            // Dinero como texto decimal (docs/api.md): un número flotante se rechaza.
            'referencePrice' => ['nullable', 'string'],
            'sortOrder' => ['nullable', 'integer:strict'],
            // Solo true o false: ni null, ni 1, ni "true".
            'active' => ['sometimes', 'boolean:strict'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'referencePrice.string' => 'Envía el importe como texto, por ejemplo "1250.00".',
            'active.boolean' => 'Debe ser true o false.',
        ];
    }
}
