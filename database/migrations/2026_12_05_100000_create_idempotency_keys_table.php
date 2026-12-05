<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table): void {
            // Quién usó la clave ("user:1"; después, la sesión del portal).
            $table->string('scope', 60);
            $table->char('idempotency_key', 36);
            $table->string('method', 10);
            $table->string('path', 255);
            // SHA-256 de método, ruta y cuerpo: la misma clave con otra petición es un error.
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('response_status');
            $table->text('response_headers');
            $table->mediumText('response_body');
            // Se purga a las 24 h (tarea programada).
            $table->dateTime('created_at')->index();

            $table->primary(['scope', 'idempotency_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
