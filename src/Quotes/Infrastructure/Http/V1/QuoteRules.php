<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Http\V1;

use Illuminate\Validation\Validator;
use Workshop\Quotes\Application\QuoteItemInput;
use Workshop\Shared\Infrastructure\Http\LineItemRules;

/**
 * Tipos de los cuerpos de cotizaciones. Importes, cantidades y fechas van
 * como texto ("1250.00", "1.5", "2026-12-04"); lo obligatorio, formatos y
 * rangos los valida el dominio.
 */
final class QuoteRules
{
    /** @return array<string, list<string>> */
    public static function terms(bool $partial = false): array
    {
        $rule = $partial ? ['sometimes', 'nullable', 'string'] : ['nullable', 'string'];

        return [
            'issuedOn' => $rule,
            'validUntil' => $rule,
            'discount' => $rule,
            'notes' => $rule,
            'internalNotes' => $rule,
        ];
    }

    /** @return array<string, list<string>> */
    public static function items(bool $required): array
    {
        return LineItemRules::rules($required);
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'discount.string' => 'Envía el importe como texto, por ejemplo "250.00".',
            ...LineItemRules::messages(),
        ];
    }

    /** Un campo que no existe dentro de una partida se rechaza, no se ignora. */
    public static function rejectUnknownItemFields(mixed $items, Validator $validator): void
    {
        LineItemRules::rejectUnknownFields($items, $validator);
    }

    /** @return list<QuoteItemInput> */
    public static function itemInputs(mixed $items): array
    {
        return array_map(fn (array $line): QuoteItemInput => new QuoteItemInput(...$line), LineItemRules::lines($items));
    }
}
