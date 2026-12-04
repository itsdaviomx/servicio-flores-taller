<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;

/** @extends Factory<VehicleRecord> */
final class VehicleRecordFactory extends Factory
{
    protected $model = VehicleRecord::class;

    private const MODELS = [
        'Nissan' => ['Versa', 'Sentra', 'March', 'NP300'],
        'Volkswagen' => ['Jetta', 'Vento', 'Golf', 'Tiguan'],
        'Chevrolet' => ['Aveo', 'Spark', 'Onix', 'Silverado'],
        'Toyota' => ['Corolla', 'Yaris', 'Hilux', 'RAV4'],
        'Honda' => ['Civic', 'City', 'CR-V', 'HR-V'],
    ];

    public function definition(): array
    {
        $make = array_rand(self::MODELS);
        $models = self::MODELS[$make];

        return [
            'id' => Str::uuid7()->toString(),
            'customer_id' => CustomerRecord::factory(),
            'make' => $make,
            'model' => $models[array_rand($models)],
            'year' => $this->faker->numberBetween(2005, 2026),
            'color' => $this->faker->randomElement(['Blanco', 'Gris plata', 'Negro', 'Rojo', 'Azul']),
            'paint_code' => $this->faker->boolean(60) ? mb_strtoupper($this->faker->bothify('??#')) : null,
            'plate' => mb_strtoupper($this->faker->bothify('???####')),
            'vin' => null,
            'notes' => null,
        ];
    }
}
