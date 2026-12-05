<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;
use Workshop\Shared\Infrastructure\Http\LineItemRules;
use Workshop\WorkOrders\Application\WorkOrderDetailsInput;
use Workshop\WorkOrders\Application\WorkOrderItemInput;

/**
 * Tipos de los cuerpos de órdenes. Importes y fechas van como texto
 * ("1250.00", "2026-12-12"); kilometraje y gasolina, como enteros. Lo
 * obligatorio, formatos y rangos los valida el dominio.
 */
final class WorkOrderRules
{
    /** @return array<string, list<string>> */
    public static function details(bool $partial = false, bool $withDiscount = true): array
    {
        $prefix = $partial ? ['sometimes'] : [];
        $text = [...$prefix, 'nullable', 'string'];
        $integer = [...$prefix, 'nullable', 'integer:strict'];

        return [
            'promisedOn' => $text,
            'mileage' => $integer,
            'fuelEighths' => $integer,
            'existingDamage' => $text,
            'belongings' => $text,
            'notes' => $text,
            ...($withDiscount ? ['discount' => $text] : []),
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'discount.string' => 'Envía el importe como texto, por ejemplo "250.00".',
            ...LineItemRules::messages(),
        ];
    }

    public static function detailsInput(ApiRequest $request): WorkOrderDetailsInput
    {
        return new WorkOrderDetailsInput(
            promisedOn: $request->nullableString('promisedOn'),
            mileage: $request->nullableInt('mileage'),
            fuelEighths: $request->nullableInt('fuelEighths'),
            existingDamage: $request->nullableString('existingDamage'),
            belongings: $request->nullableString('belongings'),
            notes: $request->nullableString('notes'),
            discount: $request->nullableString('discount'),
        );
    }

    /** @return list<WorkOrderItemInput> */
    public static function itemInputs(mixed $items): array
    {
        return array_map(fn (array $line): WorkOrderItemInput => new WorkOrderItemInput(...$line), LineItemRules::lines($items));
    }
}
