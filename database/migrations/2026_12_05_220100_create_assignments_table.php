<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assignments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('work_order_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('collaborator_id')->constrained()->restrictOnDelete();
            $table->string('scope', 255);
            // collaborator: el carro salió al taller del maestro; shop: el maestro vino.
            $table->string('vehicle_location', 20);
            // open, done o cancelled. Abierta + collaborator = el carro está fuera.
            $table->string('status', 20);
            $table->date('sent_on');
            $table->date('expected_back_on')->nullable();
            $table->date('finished_on')->nullable();
            // Costo interno con IVA: lo que se le pagará al maestro. El cliente no lo ve.
            $table->decimal('agreed_cost', 10, 2)->nullable();
            $table->text('notes')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->string('cancellation_reason', 255)->nullable();
            $table->unsignedInteger('version');
            $table->timestamps();

            // Dónde está el carro de cada orden y qué trae cada maestro.
            $table->index(['work_order_id', 'status']);
            $table->index(['collaborator_id', 'status']);
            $table->index(['status', 'sent_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assignments');
    }
};
