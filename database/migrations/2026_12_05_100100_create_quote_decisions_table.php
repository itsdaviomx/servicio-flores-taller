<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Evidencia de cada aceptación o rechazo: no se edita ni se borra.
        Schema::create('quote_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('quote_id')->constrained()->restrictOnDelete();
            // La versión exacta que el cliente vio y decidió.
            $table->unsignedInteger('quote_version');
            $table->string('decision', 20);
            $table->string('channel', 20);
            $table->string('reason', 255)->nullable();
            // Solo cuando decide desde el portal.
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->dateTime('decided_at');

            $table->index(['quote_id', 'decided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quote_decisions');
    }
};
