<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La bitácora: solo se agregan renglones, nunca se cambian ni se borran.
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            // user: alguien del taller; portal: el cliente desde su link; system: sin sesión (consola).
            $table->string('actor', 10);
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('entity', 40);
            $table->string('entity_id', 36);
            $table->string('action', 40);
            // Cómo se llamaba lo que cambió, por si después se borra.
            $table->string('subject', 200)->nullable();
            // Para la sección "Cambios" de la orden y de la cotización. Sin
            // llave foránea: la bitácora no estorba ni se pierde al borrar.
            $table->uuid('work_order_id')->nullable();
            $table->uuid('quote_id')->nullable();
            // [{"field": "amount", "from": "1500.00", "to": null}, …]
            $table->json('changes')->nullable();
            $table->uuid('correlation_id')->nullable();
            $table->dateTime('created_at');

            $table->index(['entity', 'entity_id', 'id']);
            $table->index(['work_order_id', 'id']);
            $table->index(['quote_id', 'id']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
