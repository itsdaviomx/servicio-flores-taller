<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Application;

use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\CalendarDate;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Money;
use Workshop\WorkOrders\Domain\WorkOrderDetails;

/** Recepción, entrega estimada, descuento y notas tal como llegan, con los nombres de la API. */
final readonly class WorkOrderDetailsInput
{
    public const FIELDS = ['promisedOn', 'mileage', 'fuelEighths', 'existingDamage', 'belongings', 'notes', 'discount'];

    private const INTEGERS = ['mileage', 'fuelEighths'];

    public function __construct(
        public ?string $promisedOn = null,
        public ?int $mileage = null,
        public ?int $fuelEighths = null,
        public ?string $existingDamage = null,
        public ?string $belongings = null,
        public ?string $notes = null,
        public ?string $discount = null,
    ) {}

    public static function fromDetails(WorkOrderDetails $details): self
    {
        return new self(
            promisedOn: $details->promisedOn?->toString(),
            mileage: $details->mileage,
            fuelEighths: $details->fuelEighths,
            existingDamage: $details->existingDamage,
            belongings: $details->belongings,
            notes: $details->notes,
            discount: $details->discount->toDecimal(),
        );
    }

    /**
     * JSON Merge Patch (RFC 7396): campo ausente = sin cambio, null = borrar.
     *
     * @param  array<string, mixed>  $changes
     */
    public function withChanges(array $changes): self
    {
        foreach ($changes as $field => $value) {
            if (! in_array($field, self::FIELDS, true)) {
                throw InvalidInput::forField($field, 'Este campo no se puede cambiar con PATCH.');
            }

            $integer = in_array($field, self::INTEGERS, true);

            if ($value !== null && ($integer ? ! is_int($value) : ! is_string($value))) {
                throw InvalidInput::forField($field, $integer ? 'Debe ser un número entero o null.' : 'Debe ser texto o null.');
            }
        }

        $pick = fn (string $field, string|int|null $current): mixed => array_key_exists($field, $changes)
            ? $changes[$field]
            : $current;

        return new self(
            promisedOn: self::text($pick('promisedOn', $this->promisedOn)),
            mileage: self::integer($pick('mileage', $this->mileage)),
            fuelEighths: self::integer($pick('fuelEighths', $this->fuelEighths)),
            existingDamage: self::text($pick('existingDamage', $this->existingDamage)),
            belongings: self::text($pick('belongings', $this->belongings)),
            notes: self::text($pick('notes', $this->notes)),
            discount: self::text($pick('discount', $this->discount)),
        );
    }

    /** Valida cada campo (los errores quedan en $fields) y arma las anotaciones si se puede. */
    public function parse(FieldParser $fields): ?WorkOrderDetails
    {
        $promisedOn = $fields->parse('promisedOn', fn (): ?CalendarDate => WorkOrderDetails::promisedOn($this->promisedOn));
        $mileage = $fields->parse('mileage', fn (): ?int => WorkOrderDetails::mileage($this->mileage));
        $fuel = $fields->parse('fuelEighths', fn (): ?int => WorkOrderDetails::fuelEighths($this->fuelEighths));
        $damage = $fields->parse('existingDamage', fn (): ?string => WorkOrderDetails::existingDamage($this->existingDamage));
        $belongings = $fields->parse('belongings', fn (): ?string => WorkOrderDetails::belongings($this->belongings));
        $notes = $fields->parse('notes', fn (): ?string => WorkOrderDetails::notes($this->notes));
        $discount = $fields->parse('discount', fn (): Money => WorkOrderDetails::discount($this->discount));

        // Un campo inválido queda en null aquí y su error en $fields: el caso
        // de uso no guarda nada mientras haya errores.
        return $discount === null
            ? null
            : new WorkOrderDetails($promisedOn, $mileage, $fuel, $damage, $belongings, $notes, $discount);
    }

    /**
     * El descuento, si es válido aunque otro campo no lo sea: así la regla
     * "descuento ≤ subtotal" se reporta junto con los demás errores.
     */
    public function validDiscount(): ?Money
    {
        try {
            return WorkOrderDetails::discount($this->discount);
        } catch (InvalidValue) {
            return null;
        }
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function integer(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }
}
