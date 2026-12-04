<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Domain\Text;

/** Datos de un vehículo, ya validados. */
final readonly class VehicleDetails
{
    private const MIN_YEAR = 1900;

    private const MAX_YEAR = 2100;

    public string $make;

    public string $model;

    public ?int $year;

    public ?string $color;

    public ?string $paintCode;

    public ?string $notes;

    public function __construct(
        string $make,
        string $model,
        ?int $year = null,
        ?string $color = null,
        ?string $paintCode = null,
        public ?Plate $plate = null,
        public ?Vin $vin = null,
        ?string $notes = null,
    ) {
        $this->make = self::make($make);
        $this->model = self::model($model);
        $this->year = self::year($year);
        $this->color = self::color($color);
        $this->paintCode = self::paintCode($paintCode);
        $this->notes = self::notes($notes);
    }

    public static function make(?string $value): string
    {
        return Text::required($value, 50, 'la marca');
    }

    public static function model(?string $value): string
    {
        return Text::required($value, 80, 'el modelo');
    }

    public static function year(?int $value): ?int
    {
        if ($value !== null && ($value < self::MIN_YEAR || $value > self::MAX_YEAR)) {
            throw InvalidValue::because(sprintf('El año debe estar entre %d y %d.', self::MIN_YEAR, self::MAX_YEAR));
        }

        return $value;
    }

    public static function color(?string $value): ?string
    {
        return Text::optional($value, 50, 'el color');
    }

    /** Clave de pintura de fábrica: la base de la igualación de color. */
    public static function paintCode(?string $value): ?string
    {
        $code = Text::optional($value, 30, 'la clave de pintura');

        return $code === null ? null : mb_strtoupper($code);
    }

    public static function notes(?string $value): ?string
    {
        return Text::optional($value, 2000, 'las notas');
    }
}
