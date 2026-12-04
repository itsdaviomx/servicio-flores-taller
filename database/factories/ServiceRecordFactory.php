<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Workshop\Catalog\Infrastructure\Persistence\ServiceRecord;

/**
 * Servicios genéricos de hojalatería y pintura con precios inventados.
 * Nunca el catálogo ni los precios reales del taller.
 *
 * @extends Factory<ServiceRecord>
 */
final class ServiceRecordFactory extends Factory
{
    protected $model = ServiceRecord::class;

    /** Categoría => trabajo, combinado con cada pieza: 3 × 10 nombres distintos. */
    private const JOBS = [
        'Hojalatería' => 'Reparación de',
        'Pintura' => 'Pintura de',
        'Pulido' => 'Pulido de',
    ];

    private const PARTS = [
        'defensa delantera', 'defensa trasera', 'cofre', 'cajuela', 'salpicadera',
        'puerta', 'costado', 'toldo', 'espejo lateral', 'faros',
    ];

    public function definition(): array
    {
        $categories = array_keys(self::JOBS);
        $index = $this->faker->unique()->numberBetween(0, count(self::JOBS) * count(self::PARTS) - 1);
        $category = $categories[intdiv($index, count(self::PARTS))];

        return [
            'id' => Str::uuid7()->toString(),
            'name' => self::JOBS[$category].' '.self::PARTS[$index % count(self::PARTS)],
            'category' => $category,
            'reference_price' => $this->faker->boolean(85) ? sprintf('%d.00', $this->faker->numberBetween(3, 60) * 100) : null,
            'active' => true,
            'sort_order' => 0,
        ];
    }

    /** Ya no se ofrece al cotizar. */
    public function inactive(): self
    {
        return $this->state(fn (): array => ['active' => false]);
    }
}
