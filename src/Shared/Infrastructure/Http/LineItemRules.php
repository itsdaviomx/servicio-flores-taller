<?php

declare(strict_types=1);

namespace Workshop\Shared\Infrastructure\Http;

use Illuminate\Validation\Validator;

/**
 * Forma de las partidas en el JSON, igual en cotizaciones y órdenes:
 * `{"serviceId", "description", "quantity", "unitPrice"}`, todo texto o
 * null. Lo obligatorio, formatos y rangos los valida el dominio de cada
 * módulo.
 */
final class LineItemRules
{
    private const FIELDS = ['serviceId', 'description', 'quantity', 'unitPrice'];

    /** @return array<string, list<string>> */
    public static function rules(bool $required): array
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
            'items.*.array' => 'Cada partida debe ser un objeto.',
            'items.*.quantity.string' => 'Envía la cantidad como texto, por ejemplo "1" o "1.5".',
            'items.*.unitPrice.string' => 'Envía el importe como texto, por ejemplo "1250.00".',
        ];
    }

    /** Un campo que no existe dentro de una partida se rechaza, no se ignora. */
    public static function rejectUnknownFields(mixed $items, Validator $validator): void
    {
        if (! is_array($items)) {
            return;
        }

        foreach ($items as $position => $item) {
            if (! is_array($item)) {
                continue;
            }

            foreach (array_keys($item) as $field) {
                if (! in_array($field, self::FIELDS, true)) {
                    $validator->errors()->add("items.{$position}.{$field}", 'Este campo no existe en una partida.');
                }
            }
        }
    }

    /**
     * Las partidas ya validadas, en su posición.
     *
     * @return list<array{serviceId: ?string, description: ?string, quantity: ?string, unitPrice: ?string}>
     */
    public static function lines(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        // validated() arma las partidas regla por regla: si solo la segunda
        // trae serviceId, la llave 1 queda antes que la 0. La posición manda.
        ksort($items);

        $text = fn (mixed $item, string $field): ?string => is_array($item) && isset($item[$field]) && is_string($item[$field])
            ? $item[$field]
            : null;

        return array_values(array_map(fn (mixed $item): array => [
            'serviceId' => $text($item, 'serviceId'),
            'description' => $text($item, 'description'),
            'quantity' => $text($item, 'quantity'),
            'unitPrice' => $text($item, 'unitPrice'),
        ], $items));
    }
}
