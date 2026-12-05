<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;
use Workshop\Catalog\Infrastructure\Persistence\ServiceRecord;
use Workshop\Customers\Infrastructure\Persistence\CustomerRecord;
use Workshop\Customers\Infrastructure\Persistence\VehicleRecord;
use Workshop\Quotes\Application\DecideQuote;
use Workshop\Quotes\Application\DecisionInput;
use Workshop\Quotes\Application\QuoteInput;
use Workshop\Quotes\Application\QuoteItemInput;
use Workshop\Quotes\Application\QuoteTermsInput;
use Workshop\Quotes\Application\RegisterQuote;
use Workshop\Quotes\Domain\DecisionChannel;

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

        $this->seedQuotes(app(RegisterQuote::class), app(DecideQuote::class));
    }

    /**
     * Borradores de las últimas semanas, por el caso de uso: así reciben
     * folio y totales igual que desde la API.
     */
    private function seedQuotes(RegisterQuote $register, DecideQuote $decide): void
    {
        $services = ServiceRecord::query()->where('active', true)->get();
        $vehicles = VehicleRecord::query()->inRandomOrder()->limit(15)->get();
        $today = now(config()->string('workshop.timezone'))->startOfDay();

        // Fechas en orden para que los folios crezcan con ellas.
        $daysAgo = array_map(fn (): int => random_int(0, 45), range(1, $vehicles->count()));
        rsort($daysAgo);

        foreach ($vehicles->values() as $index => $vehicle) {
            $issuedOn = $today->copy()->subDays($daysAgo[$index]);

            $items = [];

            foreach ($services->random(random_int(1, 4)) as $service) {
                $items[] = new QuoteItemInput(
                    serviceId: $service->id,
                    description: $service->name,
                    quantity: '1',
                    unitPrice: $service->reference_price ?? sprintf('%d.00', random_int(3, 30) * 100),
                );
            }

            if (random_int(1, 3) === 1) {
                $items[] = new QuoteItemInput(description: 'Material de igualado de color', quantity: '2', unitPrice: '180.00');
            }

            $id = $register->handle(new QuoteInput(
                vehicleId: $vehicle->id,
                terms: new QuoteTermsInput(
                    issuedOn: $issuedOn->toDateString(),
                    validUntil: $issuedOn->copy()->addDays(15)->toDateString(),
                    discount: random_int(1, 4) === 1 ? '200.00' : null,
                    notes: 'Precios con IVA incluido. Tiempo estimado: 3 a 5 días hábiles.',
                ),
                items: $items,
            ));

            // Las más viejas ya tienen respuesta del cliente.
            $decision = match ($index) {
                0, 1, 3 => new DecisionInput('accepted'),
                2 => new DecisionInput('rejected', 'Lo hará con su aseguradora'),
                4 => new DecisionInput('rejected'),
                default => null,
            };

            if ($decision !== null) {
                $decide->handle($id, 1, $decision, DecisionChannel::InPerson);
            }
        }
    }
}
