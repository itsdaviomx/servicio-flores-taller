<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photos', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Siempre del carro; además, de una orden o de una cotización (una de las dos).
            $table->foreignUuid('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('work_order_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignUuid('quote_id')->nullable()->constrained()->restrictOnDelete();
            // quote, intake, progress o delivery.
            $table->string('kind', 20);
            // Relativas al almacenamiento privado (storage/app/private), fuera de public/.
            $table->string('path', 255);
            $table->string('thumbnail_path', 255);
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('bytes');
            $table->boolean('visible_to_customer')->default(false);
            $table->dateTime('taken_at');
            $table->timestamps();

            $table->index(['work_order_id', 'taken_at']);
            $table->index(['quote_id', 'taken_at']);
            $table->index(['vehicle_id', 'taken_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('photos');
    }
};
