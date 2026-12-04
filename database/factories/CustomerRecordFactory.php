<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;

/**
 * Clientes falsos para pruebas y para el entorno local. Nunca datos reales.
 *
 * @extends Factory<CustomerRecord>
 */
final class CustomerRecordFactory extends Factory
{
    protected $model = CustomerRecord::class;

    public function definition(): array
    {
        $phone = '222'.$this->faker->numerify('#######');

        return [
            'id' => Str::uuid7()->toString(),
            'name' => $this->faker->name(),
            'phone' => $phone,
            'whatsapp' => $this->faker->boolean(30) ? '222'.$this->faker->numerify('#######') : null,
            'email' => $this->faker->boolean(50) ? $this->faker->unique()->safeEmail() : null,
            'notes' => null,
        ];
    }

    /** Con datos fiscales completos (persona física, régimen 612). */
    public function withTaxProfile(): self
    {
        return $this->state(fn (): array => [
            'tax_id' => mb_strtoupper($this->faker->lexify('????')).$this->faker->numerify('######').'AB1',
            'legal_name' => $this->faker->name(),
            'tax_regime' => '612',
            'tax_zip' => '72580',
            'cfdi_use' => 'G03',
        ]);
    }
}
