<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Folio del servidor (ORD-2026-0001).
            $table->string('number', 20)->unique();
            // Una cotización se convierte en una sola orden.
            $table->foreignUuid('quote_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->foreignUuid('customer_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('vehicle_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->string('hold_reason', 20)->nullable();
            $table->dateTime('received_at');
            $table->date('promised_on')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->unsignedInteger('mileage')->nullable();
            $table->unsignedTinyInteger('fuel_eighths')->nullable();
            $table->text('existing_damage')->nullable();
            $table->text('belongings')->nullable();
            // Calculados por el backend; con IVA incluido.
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount', 10, 2);
            $table->decimal('total', 10, 2);
            $table->text('notes')->nullable();
            $table->unsignedInteger('version');
            $table->timestamps();

            $table->index('status');
            $table->index('received_at');
            $table->index('promised_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_orders');
    }
};
