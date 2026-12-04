<?php

declare(strict_types=1);

namespace Workshop\Customers\Application;

use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\Plate;
use Workshop\Customers\Domain\Vehicle;
use Workshop\Customers\Domain\VehicleDetails;
use Workshop\Customers\Domain\Vin;
use Workshop\Shared\Application\FieldParser;
use Workshop\Shared\Application\InvalidInput;
use Workshop\Shared\Domain\InvalidValue;

/** Datos de un vehículo tal como llegan, con los nombres de la API. */
final readonly class VehicleInput
{
    public const FIELDS = [
        'customerId', 'make', 'model', 'year', 'color',
        'paintCode', 'plate', 'vin', 'notes',
    ];

    public function __construct(
        public ?string $customerId = null,
        public ?string $make = null,
        public ?string $model = null,
        public ?int $year = null,
        public ?string $color = null,
        public ?string $paintCode = null,
        public ?string $plate = null,
        public ?string $vin = null,
        public ?string $notes = null,
    ) {}

    public static function fromVehicle(Vehicle $vehicle): self
    {
        $details = $vehicle->details();

        return new self(
            customerId: $vehicle->ownerId()->toString(),
            make: $details->make,
            model: $details->model,
            year: $details->year,
            color: $details->color,
            paintCode: $details->paintCode,
            plate: $details->plate?->toString(),
            vin: $details->vin?->toString(),
            notes: $details->notes,
        );
    }

    /**
     * JSON Merge Patch (RFC 7396): campo ausente = sin cambio, null = borrar.
     *
     * @param  array<string, mixed>  $changes
     */
    public function withChanges(array $changes): self
    {
        foreach (array_keys($changes) as $field) {
            if (! in_array($field, self::FIELDS, true)) {
                throw InvalidInput::forField($field, 'Este campo no existe en el vehículo.');
            }
        }

        $year = $this->year;

        if (array_key_exists('year', $changes)) {
            $year = $changes['year'];

            if ($year !== null && ! is_int($year)) {
                throw InvalidInput::forField('year', 'Debe ser un número entero o null.');
            }
        }

        return new self(
            customerId: self::pick($changes, 'customerId', $this->customerId),
            make: self::pick($changes, 'make', $this->make),
            model: self::pick($changes, 'model', $this->model),
            year: $year,
            color: self::pick($changes, 'color', $this->color),
            paintCode: self::pick($changes, 'paintCode', $this->paintCode),
            plate: self::pick($changes, 'plate', $this->plate),
            vin: self::pick($changes, 'vin', $this->vin),
            notes: self::pick($changes, 'notes', $this->notes),
        );
    }

    /**
     * Valida todos los campos y reporta todos los errores juntos.
     *
     * @return array{CustomerId, VehicleDetails}
     */
    public function parse(): array
    {
        $fields = new FieldParser;

        $ownerId = $fields->parse('customerId', fn (): CustomerId => CustomerId::fromString(
            $this->customerId ?? throw InvalidValue::because('Falta el cliente.'),
        ));
        $make = $fields->parse('make', fn (): string => VehicleDetails::make($this->make));
        $model = $fields->parse('model', fn (): string => VehicleDetails::model($this->model));
        $year = $fields->parse('year', fn (): ?int => VehicleDetails::year($this->year));
        $color = $fields->parse('color', fn (): ?string => VehicleDetails::color($this->color));
        $paintCode = $fields->parse('paintCode', fn (): ?string => VehicleDetails::paintCode($this->paintCode));
        $plate = $fields->parse('plate', fn (): ?Plate => Plate::fromNullable($this->plate));
        $vin = $fields->parse('vin', fn (): ?Vin => Vin::fromNullable($this->vin));
        $notes = $fields->parse('notes', fn (): ?string => VehicleDetails::notes($this->notes));

        $fields->throwIfInvalid();

        return [
            $ownerId ?? throw InvalidInput::forField('customerId', 'Falta el cliente.'),
            new VehicleDetails((string) $make, (string) $model, $year, $color, $paintCode, $plate, $vin, $notes),
        ];
    }

    /** @param  array<string, mixed>  $changes */
    private static function pick(array $changes, string $field, ?string $current): ?string
    {
        if (! array_key_exists($field, $changes)) {
            return $current;
        }

        $value = $changes[$field];

        if ($value !== null && ! is_string($value)) {
            throw InvalidInput::forField($field, 'Debe ser texto o null.');
        }

        return $value;
    }
}
