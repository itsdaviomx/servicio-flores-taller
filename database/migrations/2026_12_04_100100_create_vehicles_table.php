<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Sin borrado en cascada: las bajas son lógicas y el historial se conserva.
            $table->foreignUuid('customer_id')->constrained()->restrictOnDelete();
            $table->string('make', 50);
            $table->string('model', 80);
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('color', 50)->nullable();
            $table->string('paint_code', 30)->nullable();
            $table->string('plate', 10)->nullable();
            $table->char('vin', 17)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('plate');
            $table->index('vin');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
