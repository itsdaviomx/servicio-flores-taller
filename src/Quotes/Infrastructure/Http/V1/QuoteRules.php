<?php

declare(strict_types=1);

namespace Workshop\Quotes\Infrastructure\Http\V1;

use Illuminate\Validation\Validator;
use Workshop\Quotes\Application\QuoteItemInput;

/**
 * Tipos de los cuerpos de cotizaciones. Importes, cantidades y fechas van
 * como texto ("1250.00", "1.5", "2026-12-04"); lo obligatorio, formatos y
 * rangos los valida el dominio.
 */
final class QuoteRules
{
    private const ITEM_FIELDS = ['serviceId', 'description', 'quantity', 'unitPrice'];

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
        return [
            // Un arreglo JSON (lista): un objeto con llaves no es una lista de partidas.
            'items' => [$required ? 'present' : 'sometimes', 'array', 'list'],
            'items.*' => ['array'],
            'items.*.serviceId' => ['nullable', 'string'],
            'items.*.description' => ['nullable', 'string'],
            'items.*.quantity' => ['nullable', 'string'],
            'items.*.unitPrice' => ['nullable', 'string'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'discount.string' => 'Envía el importe como texto, por ejemplo "250.00".',
            'items.*.array' => 'Cada partida debe ser un objeto.',
            'items.*.quantity.string' => 'Envía la cantidad como texto, por ejemplo "1" o "1.5".',
            'items.*.unitPrice.string' => 'Envía el importe como texto, por ejemplo "1250.00".',
        ];
    }

    /** Un campo que no existe dentro de una partida se rechaza, no se ignora. */
    public static function rejectUnknownItemFields(mixed $items, Validator $validator): void
    {
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $position => $item) {
            if (! is_array($item)) {
                continue;
            }

            foreach (array_keys($item) as $field) {
                if (! in_array($field, self::ITEM_FIELDS, true)) {
                    $validator->errors()->add("items.{$position}.{$field}", 'Este campo no existe en una partida.');
                }
            }
        }
    }

    /** @return list<QuoteItemInput> */
    public static function itemInputs(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        // validated() arma las partidas regla por regla: si solo la segunda
        // trae serviceId, la llave 1 queda antes que la 0. La posición manda.
        ksort($items);

        $text = fn (array $item, string $field): ?string => isset($item[$field]) && is_string($item[$field]) ? $item[$field] : null;

        return array_values(array_map(
            fn (mixed $item): QuoteItemInput => is_array($item)
                ? new QuoteItemInput(
                    serviceId: $text($item, 'serviceId'),
                    description: $text($item, 'description'),
                    quantity: $text($item, 'quantity'),
                    unitPrice: $text($item, 'unitPrice'),
                )
                : new QuoteItemInput,
            $items,
        ));
    }
}
