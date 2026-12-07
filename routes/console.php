<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Workshop\Shared\Infrastructure\Persistence\IdempotencyStore;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Las respuestas guardadas por Idempotency-Key valen 24 h.
Artisan::command('idempotency:purge', function (IdempotencyStore $store): void {
    $this->info(sprintf('Claves de idempotencia vencidas borradas: %d', $store->purgeExpired()));
})->purpose('Borra las claves de idempotencia de más de 24 horas');

Schedule::command('idempotency:purge')->daily();

// Respaldo de la base cada noche, con el taller cerrado (docs/respaldos.md).
Schedule::command('backup:create')
    ->dailyAt('03:00')
    ->timezone(config()->string('workshop.timezone'))
    ->withoutOverlapping();
