<?php

declare(strict_types=1);

use Database\Seeders\DatabaseSeeder;
use Workshop\Quotes\Infrastructure\Persistence\QuoteRecord;

it('llena la base de demostración con cotizaciones válidas y folios en orden', function (): void {
    // Lejos de enero, para que todas caigan en el mismo año.
    $this->travelTo('2026-12-04 18:00:00');

    $this->seed(DatabaseSeeder::class);

    $quotes = QuoteRecord::query()->with('items')->orderBy('number')->get();
    $dates = $quotes->pluck('issued_on')->all();
    $sorted = $dates;
    sort($sorted);

    expect($quotes)->toHaveCount(15)
        ->and($quotes->pluck('number')->all())->toBe(
            array_map(fn (int $sequence): string => sprintf('COT-2026-%04d', $sequence), range(1, 15)),
        )
        ->and($dates)->toBe($sorted);

    $quotes->each(function (QuoteRecord $quote): void {
        expect($quote->items)->not->toBeEmpty()
            ->and((float) $quote->total)->toBeGreaterThan(0);
    });
});
