<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Workshop\Collaborators\Infrastructure\Persistence\CollaboratorRecord;

/**
 * Maestros falsos para pruebas y para el entorno local. Nunca datos reales:
 * los teléfonos empiezan con 555.
 *
 * @extends Factory<CollaboratorRecord>
 */
final class CollaboratorRecordFactory extends Factory
{
    protected $model = CollaboratorRecord::class;

    public function definition(): array
    {
        return [
            'id' => Str::uuid7()->toString(),
            'contact_name' => $this->faker->name(),
            'workshop_name' => $this->faker->boolean(60) ? 'Taller '.$this->faker->lastName() : null,
            'specialty' => $this->faker->randomElement(['bodywork', 'paint', 'mechanical', 'upholstery', 'glass']),
            'phone' => '555'.$this->faker->numerify('#######'),
            'whatsapp' => null,
            'address' => null,
            'maps_url' => null,
            'notes' => null,
            'active' => true,
        ];
    }

    public function inactive(): self
    {
        return $this->state(fn (): array => ['active' => false]);
    }
}
