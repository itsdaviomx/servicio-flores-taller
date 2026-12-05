<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('work_order_id')->constrained()->restrictOnDelete();
            // Con IVA incluido, mayor que 0. No cambia: un error se cancela.
            $table->decimal('amount', 10, 2);
            // Día en que entró el dinero (calendario del taller): define el mes del reporte.
            $table->date('paid_on');
            $table->string('method', 20);
            $table->boolean('is_deposit');
            $table->boolean('invoiced');
            $table->string('invoice_number', 40)->nullable();
            $table->string('notes', 255)->nullable();
            // Cancelado: sigue a la vista, pero ya no cuenta en el saldo ni en el reporte.
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->unsignedInteger('version');
            $table->timestamps();

            $table->index(['work_order_id', 'paid_on']);
            $table->index('paid_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
