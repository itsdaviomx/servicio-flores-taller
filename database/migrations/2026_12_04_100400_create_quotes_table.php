<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Folio del servidor (COT-2026-0001).
            $table->string('number', 20)->nullable()->unique();
            // Cliente copiado del dueño del vehículo al cotizar. Sin cascada:
            // las bajas son lógicas y la cotización es historial.
            $table->foreignUuid('customer_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('vehicle_id')->constrained()->restrictOnDelete();
            $table->string('status', 20);
            $table->date('issued_on');
            $table->date('valid_until')->nullable();
            // Calculados por el backend; con IVA incluido.
            $table->decimal('subtotal', 10, 2);
            $table->decimal('discount', 10, 2);
            $table->decimal('total', 10, 2);
            $table->text('notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->unsignedInteger('version');
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotes');
    }
};
