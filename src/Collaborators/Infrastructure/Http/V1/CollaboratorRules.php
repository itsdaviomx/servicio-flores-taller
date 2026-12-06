<?php

declare(strict_types=1);

namespace Workshop\Collaborators\Infrastructure\Http\V1;

/** Tipos del cuerpo de un colaborador, compartidos por POST y PATCH. */
final class CollaboratorRules
{
    /** @return array<string, list<string>> */
    public static function forCreate(): array
    {
        $text = ['nullable', 'string'];

        return [
            'contactName' => $text,
            'workshopName' => $text,
            'specialty' => $text,
            'phone' => $text,
            'whatsapp' => $text,
            'address' => $text,
            'mapsUrl' => $text,
            'notes' => $text,
            // Solo true o false: ni null, ni 1, ni "true".
            'active' => ['sometimes', 'boolean:strict'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'phone.string' => 'Envía el teléfono como texto: "2221234567".',
            'whatsapp.string' => 'Envía el teléfono como texto: "2221234567".',
            'active.boolean' => 'Debe ser true o false.',
        ];
    }
}
