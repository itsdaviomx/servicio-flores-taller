<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;
use Workshop\Catalog\Infrastructure\Persistence\ServiceRecord;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;

/**
 * Datos falsos para desarrollo local. Credenciales de prueba:
 * demo@taller.test / password. En producción el usuario se crea con
 * `php artisan user:create`.
 */
final class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('El seeder de demostración solo corre en local.');
        }

        User::factory()->create([
            'name' => 'Usuario de prueba',
            'email' => 'demo@taller.test',
        ]);

        CustomerRecord::factory()
            ->count(30)
            ->create()
            ->each(function (CustomerRecord $customer): void {
                VehicleRecord::factory()
                    ->count(random_int(1, 3))
                    ->create(['customer_id' => $customer->id]);
            });

        CustomerRecord::factory()->count(5)->withTaxProfile()->create();

        ServiceRecord::factory()->count(18)->create();
        ServiceRecord::factory()->count(2)->inactive()->create();
    }
}
