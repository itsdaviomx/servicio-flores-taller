<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Historial: solo se agregan filas, nunca se cambian.
        Schema::create('work_order_status_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('work_order_id')->constrained()->restrictOnDelete();
            // Null en el primero: al recibir el carro no hay etapa anterior.
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->string('hold_reason', 20)->nullable();
            $table->string('note', 255)->nullable();
            $table->boolean('visible_to_customer');
            $table->dateTime('created_at');

            $table->index(['work_order_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_status_changes');
    }
};
